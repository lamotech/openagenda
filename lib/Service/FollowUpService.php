<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItem;
use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\DecisionMapper;
use OCA\OpenAgenda\Db\FollowUp;
use OCA\OpenAgenda\Db\FollowUpMapper;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\TreatmentMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\DecisionType;
use OCA\OpenAgenda\Domain\Enum\FollowUpStatus;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Exception\InvalidTransitionException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;

/**
 * Follow-up of decisions ("beslutningsopfølgning"): tasks with a responsible
 * user, a due date and a status, attached to a decided agenda item.
 *
 * - The secretariat creates, edits and deletes follow-ups.
 * - The responsible user may update the status and the status note.
 * - Follow-ups are visible to users who may read the item, and to the
 *   responsible user (who was deliberately given the task).
 */
class FollowUpService {
	public const FILTER_MINE = 'mine';
	public const FILTER_ACTIVE = 'active';
	public const FILTER_OVERDUE = 'overdue';
	public const FILTER_CLOSED = 'closed';
	public const FILTER_ALL = 'all';

	public function __construct(
		private FollowUpMapper $followUps,
		private AgendaItemMapper $items,
		private AgendaItemService $itemService,
		private MeetingMapper $meetings,
		private CommitteeMapper $committees,
		private TreatmentMapper $treatments,
		private DecisionMapper $decisions,
		private AuthorizationService $auth,
		private AuditService $audit,
		private NotificationService $notifications,
		private IUserManager $userManager,
		private ITimeFactory $timeFactory,
	) {
	}

	/** @return list<FollowUp> */
	public function listForItem(Actor $actor, string $itemUuid): array {
		$item = $this->itemService->get($actor, $itemUuid);
		return $this->followUps->findByItem($item->getId());
	}

	public function create(Actor $actor, string $itemUuid, array $data): FollowUp {
		$this->auth->require($this->auth->policy()->canManageFollowUps($actor), L10n::t('Only the secretariat can create follow-ups.'));
		$userId = $actor->requireUserId();
		$item = $this->itemService->get($actor, $itemUuid);
		$actor = $this->inItem($actor, $item);
		$this->auth->require($this->auth->policy()->canManageFollowUps($actor), L10n::t('Only the secretariat can create follow-ups.'));
		if ($this->decisionType($item) === null) {
			throw new InvalidTransitionException(L10n::t('Follow-up can only be added once a decision has been registered on the item.'));
		}
		$in = new Input($data);
		$title = $in->requiredString('title', L10n::t('Title'), 255);
		$description = $in->optionalString('description', L10n::t('Description'));
		$responsible = $this->responsible($in);
		$dueDate = $this->dueDate($in);
		$in->validate();

		$now = $this->timeFactory->getTime();
		$followUp = new FollowUp();
		$followUp->setUuid(Uuid::v4());
		$followUp->setAgendaItemId($item->getId());
		$followUp->setTitle($title);
		$followUp->setDescription($description);
		$followUp->setResponsibleUserId($responsible);
		$followUp->setDueDate($dueDate);
		$followUp->setStatus(FollowUpStatus::Open->value);
		$followUp->setCreatedBy($userId);
		$followUp->setCreatedAt($now);
		$followUp->setUpdatedAt($now);
		$followUp = $this->followUps->insert($followUp);
		$meeting = $this->meetings->findById($item->getMeetingId());
		$this->audit->record($actor, 'follow_up.created', 'agenda_item', $item->getUuid(), $meeting->getUuid(), [
			'followUpId' => $followUp->getUuid(),
			'title' => $title,
			'responsible' => $responsible,
			'dueDate' => $dueDate,
		]);
		if ($responsible !== null) {
			$this->notifications->followUpAssigned($actor, $followUp, $item, $meeting);
		}
		return $followUp;
	}

	/**
	 * Secretariat: all fields. Responsible user: status and statusNote only.
	 */
	public function update(Actor $actor, string $uuid, array $data): FollowUp {
		$userId = $actor->requireUserId();
		$followUp = $this->followUps->findByUuid($uuid);
		$item = $this->items->findById($followUp->getAgendaItemId());
		$actor = $this->inItem($actor, $item);
		$manager = $this->auth->policy()->canManageFollowUps($actor);
		if ($manager) {
			$this->itemService->get($actor, $item->getUuid()); // the secretariat must still be able to read the item
		} elseif (!$this->isResponsible($actor, $followUp)) {
			throw new NotFoundException(L10n::t('The follow-up was not found.'));
		}
		$restricted = array_diff(array_keys($data), ['status', 'statusNote']);
		$this->auth->require($manager || $restricted === [], L10n::t('Only the secretariat can change the task, the responsible user and the due date.'));

		$in = new Input($data);
		$changes = [];
		$previousResponsible = $followUp->getResponsibleUserId();
		if ($in->has('title')) {
			$followUp->setTitle($in->requiredString('title', L10n::t('Title'), 255));
			$changes[] = 'title';
		}
		if ($in->has('description')) {
			$followUp->setDescription($in->optionalString('description', L10n::t('Description')));
			$changes[] = 'description';
		}
		if ($in->has('responsibleUserId')) {
			$followUp->setResponsibleUserId($this->responsible($in));
			$changes[] = 'responsible';
		}
		if ($in->has('dueDate')) {
			$followUp->setDueDate($this->dueDate($in));
			$changes[] = 'dueDate';
		}
		if ($in->has('statusNote')) {
			$followUp->setStatusNote($in->optionalString('statusNote', L10n::t('Status note')));
			$changes[] = 'statusNote';
		}
		$previousStatus = FollowUpStatus::from($followUp->getStatus());
		$status = $in->has('status') ? $in->enum('status', FollowUpStatus::class, L10n::t('Status')) : null;
		$in->validate();

		if ($status instanceof FollowUpStatus && $status !== $previousStatus) {
			if ($status === FollowUpStatus::Cancelled && !$manager) {
				throw new ValidationException(['status' => L10n::t('Only the secretariat can cancel a follow-up.')]);
			}
			$followUp->setStatus($status->value);
			$done = $status === FollowUpStatus::Done;
			$followUp->setCompletedAt($done ? $this->timeFactory->getTime() : null);
			$followUp->setCompletedBy($done ? $userId : null);
			$changes[] = 'status';
		}
		if ($changes === []) {
			return $followUp;
		}
		$followUp->setUpdatedAt($this->timeFactory->getTime());
		$followUp = $this->followUps->update($followUp);
		$meeting = $this->meetings->findById($item->getMeetingId());
		$this->audit->record($actor, in_array('status', $changes, true) ? 'follow_up.status_changed' : 'follow_up.updated', 'agenda_item', $item->getUuid(), $meeting->getUuid(), [
			'followUpId' => $followUp->getUuid(),
			'title' => $followUp->getTitle(),
			'changes' => $changes,
			'status' => $followUp->getStatus(),
		]);
		if ($followUp->getResponsibleUserId() !== null && $followUp->getResponsibleUserId() !== $previousResponsible) {
			$this->notifications->followUpAssigned($actor, $followUp, $item, $meeting);
		}
		return $followUp;
	}

	public function delete(Actor $actor, string $uuid): void {
		$this->auth->require($this->auth->policy()->canManageFollowUps($actor), L10n::t('Only the secretariat can delete follow-ups.'));
		$followUp = $this->followUps->findByUuid($uuid);
		$item = $this->items->findById($followUp->getAgendaItemId());
		$this->itemService->get($actor, $item->getUuid());
		$actor = $this->inItem($actor, $item);
		$this->auth->require($this->auth->policy()->canManageFollowUps($actor), L10n::t('Only the secretariat can delete follow-ups.'));
		$this->followUps->delete($followUp);
		$meeting = $this->meetings->findById($item->getMeetingId());
		$this->audit->record($actor, 'follow_up.deleted', 'agenda_item', $item->getUuid(), $meeting->getUuid(), [
			'followUpId' => $followUp->getUuid(),
			'title' => $followUp->getTitle(),
		]);
		$this->notifications->followUpDeleted($followUp->getUuid());
	}

	/**
	 * Follow-ups across meetings with item, meeting, committee and decision, for
	 * the overview page. Only follow-ups the actor may see.
	 *
	 * @return list<array{followUp: FollowUp, item: AgendaItem, canReadItem: bool, meeting: \OCA\OpenAgenda\Db\Meeting, committeeName: string, decisionLabel: ?string}>
	 */
	public function overview(Actor $actor, string $filter, ?string $committeeUuid = null): array {
		$this->auth->requireAppAccess($actor);
		$userId = $actor->requireUserId();
		[$statuses, $responsible, $dueBefore] = match ($filter) {
			self::FILTER_MINE => [FollowUpStatus::active(), $userId, null],
			self::FILTER_ACTIVE => [FollowUpStatus::active(), null, null],
			self::FILTER_OVERDUE => [FollowUpStatus::active(), null, $this->today()],
			self::FILTER_CLOSED => [[FollowUpStatus::Done->value, FollowUpStatus::Cancelled->value], null, null],
			self::FILTER_ALL => [[], null, null],
			default => throw new ValidationException(['filter' => L10n::t('Unknown filter.')]),
		};
		$followUps = $this->followUps->findFiltered($statuses, $responsible, $dueBefore);
		$items = $this->items->findByIds(array_map(static fn (FollowUp $f) => $f->getAgendaItemId(), $followUps));
		$meetings = $this->meetings->findByIds(array_map(static fn (AgendaItem $i) => $i->getMeetingId(), array_values($items)));
		$committees = $this->committees->findByIds(array_map(static fn ($m) => $m->getCommitteeId(), array_values($meetings)));
		$treatments = $this->treatments->findByItems(array_keys($items));
		$decisions = $this->decisions->findByTreatments(array_map(static fn ($t) => $t->getId(), array_values($treatments)));

		$rows = [];
		foreach ($followUps as $followUp) {
			$item = $items[$followUp->getAgendaItemId()] ?? null;
			$meeting = $item === null ? null : ($meetings[$item->getMeetingId()] ?? null);
			if ($item === null || $meeting === null) {
				continue;
			}
			$committee = $committees[$meeting->getCommitteeId()] ?? null;
			if ($committeeUuid !== null && $committee?->getUuid() !== $committeeUuid) {
				continue;
			}
			$canRead = $this->itemService->canRead($actor, $item, MeetingStatus::from($meeting->getStatus()));
			if (!$canRead && !$this->isResponsible($actor, $followUp)) {
				continue;
			}
			$treatment = $treatments[$item->getId()] ?? null;
			$decision = $treatment === null ? null : ($decisions[$treatment->getId()] ?? null);
			$rows[] = [
				'followUp' => $followUp,
				'item' => $item,
				'canReadItem' => $canRead,
				'meeting' => $meeting,
				'committeeName' => $committee?->getName() ?? '',
				'decisionLabel' => $decision === null ? null : DecisionType::from($decision->getDecisionType())->label(),
			];
		}
		return $rows;
	}

	/** Active follow-ups of the user, and how many are overdue (dashboard). */
	public function countsFor(Actor $actor): array {
		$userId = $actor->requireUserId();
		$mine = $this->followUps->findFiltered(FollowUpStatus::active(), $userId, null);
		$today = $this->today();
		return [
			'mine' => count($mine),
			'mineOverdue' => count(array_filter($mine, static fn (FollowUp $f) => $f->getDueDate() !== null && $f->getDueDate() < $today)),
			'overdue' => $this->auth->policy()->canManageFollowUps($actor)
				? count($this->inManagedCommittees($actor, $this->followUps->findFiltered(FollowUpStatus::active(), null, $today)))
				: null,
		];
	}

	/**
	 * @param list<FollowUp> $followUps
	 * @return list<FollowUp> those of committees the actor is secretary of
	 */
	private function inManagedCommittees(Actor $actor, array $followUps): array {
		$managed = $this->auth->managedCommitteeIds($actor);
		if ($managed === null || $followUps === []) {
			return $followUps;
		}
		$items = $this->items->findByIds(array_map(static fn (FollowUp $f) => $f->getAgendaItemId(), $followUps));
		$meetings = $this->meetings->findByIds(array_map(static fn (AgendaItem $i) => $i->getMeetingId(), array_values($items)));
		return array_values(array_filter($followUps, static function (FollowUp $f) use ($items, $meetings, $managed): bool {
			$item = $items[$f->getAgendaItemId()] ?? null;
			$meeting = $item === null ? null : ($meetings[$item->getMeetingId()] ?? null);
			return $meeting !== null && in_array($meeting->getCommitteeId(), $managed, true);
		}));
	}

	private function inItem(Actor $actor, AgendaItem $item): Actor {
		return $this->auth->inMeeting($actor, $this->meetings->findById($item->getMeetingId()));
	}

	public function isResponsible(Actor $actor, FollowUp $followUp): bool {
		return $actor->userId !== null && $followUp->getResponsibleUserId() === $actor->userId;
	}

	public function isOverdue(FollowUp $followUp): bool {
		return FollowUpStatus::from($followUp->getStatus())->isActive()
			&& $followUp->getDueDate() !== null
			&& $followUp->getDueDate() < $this->today();
	}

	/** Today's date in Danish time, YYYY-MM-DD. */
	public function today(): string {
		return (new \DateTimeImmutable('@' . $this->timeFactory->getTime()))
			->setTimezone(new \DateTimeZone('Europe/Copenhagen'))
			->format('Y-m-d');
	}

	private function decisionType(AgendaItem $item): ?string {
		$treatment = $this->treatments->findByItems([$item->getId()])[$item->getId()] ?? null;
		if ($treatment === null) {
			return null;
		}
		return ($this->decisions->findByTreatments([$treatment->getId()])[$treatment->getId()] ?? null)?->getDecisionType();
	}

	private function responsible(Input $in): ?string {
		$value = $in->optionalString('responsibleUserId', L10n::t('Responsible'), 64);
		if ($value !== null && !$this->userManager->userExists($value)) {
			$in->addError('responsibleUserId', L10n::t('The user does not exist.'));
			return null;
		}
		return $value;
	}

	private function dueDate(Input $in): ?string {
		$value = $in->optionalString('dueDate', L10n::t('Due date'), 10);
		if ($value === null) {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		if ($date === false || $date->format('Y-m-d') !== $value) {
			$in->addError('dueDate', L10n::t('Enter the date as YYYY-MM-DD.'));
			return null;
		}
		return $value;
	}
}
