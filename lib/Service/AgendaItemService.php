<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItem;
use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\ItemAccessMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\PoliticalCase;
use OCA\OpenAgenda\Db\PoliticalCaseMapper;
use OCA\OpenAgenda\Db\TreatmentMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\AgendaItemStatus;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Enum\PoliticalCaseStatus;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\InvalidTransitionException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterInterface;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

/**
 * Use cases for agenda items: create/edit/delete, submit/approve/reject, reorder.
 */
class AgendaItemService {
	use TTransactional;

	private const TEXT_MAX = 100000;

	public function __construct(
		private AgendaItemMapper $items,
		private MeetingMapper $meetings,
		private PoliticalCaseMapper $politicalCases,
		private TreatmentMapper $treatments,
		private OpenCaseAdapterInterface $openCase,
		private AuthorizationService $auth,
		private AuditService $audit,
		private ITimeFactory $timeFactory,
		private IDBConnection $db,
		private ItemAccessResolver $access,
		private ItemAccessMapper $itemAccess,
		private NotificationService $notifications,
		private ItemNumberingService $numbering,
	) {
	}

	/**
	 * Items of a meeting the actor may read, in agenda order.
	 *
	 * @return list<AgendaItem>
	 */
	public function listForMeeting(Actor $actor, Meeting $meeting): array {
		$this->auth->requireAppAccess($actor);
		$status = MeetingStatus::from($meeting->getStatus());
		$items = $this->items->findByMeeting($meeting->getId());
		$this->access->prime($actor, $items);
		return array_values(array_filter(
			$items,
			fn (AgendaItem $item) => $this->canRead($actor, $item, $status),
		));
	}

	/**
	 * Items across meetings for the item overview: "awaiting" (submitted items, for
	 * those who review them) or "mine" (the actor's own items, optionally by status).
	 *
	 * @return list<AgendaItem> most recently updated first
	 */
	public function overview(Actor $actor, string $filter, ?string $status = null): array {
		$this->auth->requireAppAccess($actor);
		$itemStatus = null;
		if ($status !== null && $status !== '') {
			$itemStatus = AgendaItemStatus::tryFrom($status) ?? throw new ValidationException(['status' => L10n::t('Unknown item status.')]);
		}
		$items = match ($filter) {
			'awaiting' => $this->auth->policy()->canReviewItem($actor)
				? $this->items->findByStatus(AgendaItemStatus::Submitted->value, 200)
				: throw new ForbiddenException(L10n::t('Only the secretariat can approve agenda items.')),
			'mine' => $this->items->findByCreatorAndStatus($actor->requireUserId(), $itemStatus?->value),
			default => throw new ValidationException(['filter' => L10n::t('Unknown filter.')]),
		};
		$meetings = $this->meetings->findByIds(array_map(static fn (AgendaItem $i) => $i->getMeetingId(), $items));
		return array_values(array_filter(
			$items,
			fn (AgendaItem $item) => $this->canRead($actor, $item, MeetingStatus::from($meetings[$item->getMeetingId()]->getStatus()))
				&& ($filter !== 'awaiting' || $this->auth->managesCommittee($actor, $meetings[$item->getMeetingId()]->getCommitteeId())),
		));
	}

	/** @throws NotFoundException when the item does not exist or is not readable (no existence leak). */
	public function get(Actor $actor, string $uuid): AgendaItem {
		$this->auth->requireAppAccess($actor);
		$item = $this->items->findByUuid($uuid);
		$meeting = $this->meetings->findById($item->getMeetingId());
		if (!$this->canRead($actor, $item, MeetingStatus::from($meeting->getStatus()))) {
			throw new NotFoundException(L10n::t('The agenda item was not found.'));
		}
		return $item;
	}

	public function canRead(Actor $actor, AgendaItem $item, MeetingStatus $meetingStatus): bool {
		$actor = $this->auth->inCommittee($actor, $this->access->committeeOfMeeting($item->getMeetingId()));
		return $this->auth->policy()->canReadItem(
			$actor,
			$item->getCreatedBy(),
			$item->getIsPublic(),
			AgendaItemStatus::from($item->getStatus()),
			$meetingStatus,
			$this->access->contextFor($actor, $item),
		);
	}

	public function create(Actor $actor, array $data): AgendaItem {
		$this->auth->requireAppAccess($actor);
		$in = new Input($data);
		$meetingUuid = $in->requiredString('meetingId', L10n::t('Meeting'), 36);
		$in->validate();
		try {
			$meeting = $this->meetings->findByUuid($meetingUuid);
		} catch (NotFoundException) {
			throw new ValidationException(['meetingId' => L10n::t('The meeting does not exist.')]);
		}
		$actor = $this->auth->inMeeting($actor, $meeting);
		$this->auth->require(
			$this->auth->policy()->canCreateItem($actor, MeetingStatus::from($meeting->getStatus())),
			L10n::t('You cannot create items on this meeting (the agenda is locked, or you lack permission).'),
		);
		$userId = $actor->requireUserId();

		return $this->atomic(function () use ($actor, $data, $meeting, $userId): AgendaItem {
			$item = new AgendaItem();
			$item->setUuid(Uuid::v4());
			$item->setMeetingId($meeting->getId());
			$item->setStatus(AgendaItemStatus::Draft->value);
			$item->setCreatedBy($userId);
			$item->setSortOrder($this->items->maxSortOrder($meeting->getId()) + 1);
			$this->applyContent($actor, $item, $data, true);
			$now = $this->timeFactory->getTime();
			$item->setCreatedAt($now);
			$item->setUpdatedAt($now);
			$item = $this->items->insert($item);
			$this->audit->record($actor, 'agenda_item.created', 'agenda_item', $item->getUuid(), $meeting->getUuid(), [
				'politicalCaseId' => $item->getPoliticalCaseId(),
				'isPublic' => $item->getIsPublic(),
			]);
			return $item;
		}, $this->db);
	}

	public function update(Actor $actor, string $uuid, array $data): AgendaItem {
		$item = $this->get($actor, $uuid);
		$meeting = $this->meetings->findById($item->getMeetingId());
		$actor = $this->auth->inMeeting($actor, $meeting);
		$status = AgendaItemStatus::from($item->getStatus());
		$this->auth->require(
			$this->auth->policy()->canEditItem($actor, $item->getCreatedBy(), $status, MeetingStatus::from($meeting->getStatus())),
			L10n::t('You cannot edit this item in its current status.'),
		);

		return $this->atomic(function () use ($actor, $item, $data, $meeting, $status): AgendaItem {
			if (array_key_exists('meetingId', $data) && $data['meetingId'] !== $meeting->getUuid()) {
				$this->moveToMeeting($actor, $item, (string)$data['meetingId'], $status);
			}
			$this->applyContent($actor, $item, $data, false);
			$changed = array_keys($item->getUpdatedFields());
			$item->setUpdatedBy($actor->userId);
			$item->setUpdatedAt($this->timeFactory->getTime());
			$item = $this->items->update($item);
			$this->audit->record($actor, 'agenda_item.updated', 'agenda_item', $item->getUuid(), $meeting->getUuid(), [
				'fields' => array_values(array_diff($changed, ['updatedBy', 'updatedAt'])),
				'correctionAfterPublish' => $status === AgendaItemStatus::Published,
			]);
			return $item;
		}, $this->db);
	}

	public function delete(Actor $actor, string $uuid): void {
		$item = $this->get($actor, $uuid);
		$meeting = $this->meetings->findById($item->getMeetingId());
		$actor = $this->auth->inMeeting($actor, $meeting);
		$this->auth->require($this->auth->policy()->canDeleteItem(
			$actor,
			$item->getCreatedBy(),
			AgendaItemStatus::from($item->getStatus()),
			MeetingStatus::from($meeting->getStatus()),
		), L10n::t('You cannot delete this item.'));
		if ($this->treatments->findByItem($item->getId()) !== null) {
			throw new ConflictException(L10n::t('The item has a political treatment and cannot be deleted.'));
		}
		foreach ($this->itemAccess->findByItem($item->getId()) as $rule) {
			$this->itemAccess->delete($rule);
		}
		$this->items->delete($item);
		$this->audit->record($actor, 'agenda_item.deleted', 'agenda_item', $uuid, $meeting->getUuid(), ['title' => $item->getTitle()]);
		$this->notifications->itemDeleted($uuid);
	}

	public function submit(Actor $actor, string $uuid): AgendaItem {
		$item = $this->get($actor, $uuid);
		$actor = $this->inItem($actor, $item);
		$status = AgendaItemStatus::from($item->getStatus());
		$this->auth->require($this->auth->policy()->canSubmitItem($actor, $item->getCreatedBy(), $status), L10n::t('You cannot submit this item.'));
		$this->assertCompleteForSubmission($item);
		$item->setRejectionReason(null);
		$item = $this->transition($actor, $item, AgendaItemStatus::Submitted, 'agenda_item.submitted');
		$this->notifications->itemSubmitted($actor, $item, $this->meetings->findById($item->getMeetingId()));
		return $item;
	}

	public function approve(Actor $actor, string $uuid): AgendaItem {
		$item = $this->get($actor, $uuid);
		$actor = $this->inItem($actor, $item);
		$this->auth->require($this->auth->policy()->canReviewItem($actor), L10n::t('Only the secretariat can approve items.'));
		if (AgendaItemStatus::from($item->getStatus()) !== AgendaItemStatus::Submitted) {
			throw new InvalidTransitionException(L10n::t('Only submitted items can be approved.'));
		}
		$item = $this->transition($actor, $item, AgendaItemStatus::Approved, 'agenda_item.approved');
		$this->notifications->itemApproved($actor, $item, $this->meetings->findById($item->getMeetingId()));
		return $item;
	}

	public function reject(Actor $actor, string $uuid, ?string $reason): AgendaItem {
		$item = $this->get($actor, $uuid);
		$actor = $this->inItem($actor, $item);
		$this->auth->require($this->auth->policy()->canReviewItem($actor), L10n::t('Only the secretariat can reject items.'));
		$reason = $reason !== null ? trim($reason) : '';
		if ($reason === '') {
			throw new ValidationException(['reason' => L10n::t('Enter a reason for the rejection.')]);
		}
		if (mb_strlen($reason) > 4000) {
			throw new ValidationException(['reason' => L10n::t('The reason must be at most 4000 characters.')]);
		}
		$item->setRejectionReason($reason);
		$item = $this->transition($actor, $item, AgendaItemStatus::Draft, 'agenda_item.rejected');
		$this->notifications->itemRejected($actor, $item, $this->meetings->findById($item->getMeetingId()));
		return $item;
	}

	/**
	 * Change the position of an item on the agenda, either one step ("up"/"down")
	 * or to an exact 1-based position (drag-and-drop).
	 *
	 * @return list<AgendaItem> the meeting's items in the new order
	 */
	public function move(Actor $actor, string $uuid, string $direction = '', ?int $position = null): array {
		$item = $this->get($actor, $uuid);
		$actor = $this->inItem($actor, $item);
		$this->auth->require($this->auth->policy()->canReorderItems($actor), L10n::t('Only the secretariat can change the order.'));
		if ($position === null && !in_array($direction, ['up', 'down'], true)) {
			throw new ValidationException(['direction' => L10n::t('Direction must be "up" or "down".')]);
		}
		$meeting = $this->meetings->findById($item->getMeetingId());
		$meetingStatus = MeetingStatus::from($meeting->getStatus());
		if ($meetingStatus === MeetingStatus::InProgress || $meetingStatus === MeetingStatus::Completed) {
			throw new ConflictException(L10n::t('The order cannot be changed once the meeting has started.'));
		}

		return $this->atomic(function () use ($actor, $item, $direction, $position, $meeting): array {
			$all = $this->items->findByMeeting($meeting->getId());
			$index = null;
			foreach ($all as $i => $entry) {
				if ($entry->getId() === $item->getId()) {
					$index = $i;
				}
			}
			if ($index === null) {
				return $all;
			}
			$target = $position !== null ? $position - 1 : ($direction === 'up' ? $index - 1 : $index + 1);
			if ($position !== null) {
				$target = max(0, min(count($all) - 1, $target));
			}
			if ($target === $index || $target < 0 || $target >= count($all)) {
				return $all;
			}
			$moved = array_splice($all, $index, 1);
			array_splice($all, $target, 0, $moved);
			// Renumber every item so the order is always well defined.
			foreach ($all as $i => $entry) {
				if ($entry->getSortOrder() !== $i + 1) {
					$entry->setSortOrder($i + 1);
					$this->items->update($entry);
				}
			}
			// Items sent out keep their numbers, handed out again in the new order.
			$this->numbering->renumber($meeting, $all);
			$details = ['position' => $target + 1];
			if ($position === null) {
				$details['direction'] = $direction;
			}
			$this->audit->record($actor, 'agenda_item.reordered', 'agenda_item', $item->getUuid(), $meeting->getUuid(), $details);
			return $this->items->findByMeeting($meeting->getId());
		}, $this->db);
	}

	/**
	 * Find the open political case for an OpenCase case or create one.
	 * OpenAgenda never copies the case itself – only a reference plus a cached display title.
	 */
	public function findOrCreatePoliticalCase(Actor $actor, string $opencaseCaseId): PoliticalCase {
		$case = $this->openCase->getCase($opencaseCaseId, $actor->userId);
		if ($case === null) {
			throw new ValidationException(['opencaseCaseId' => L10n::t('The case does not exist in OpenCase, or you do not have access to it.')]);
		}
		$existing = $this->politicalCases->findOpenByOpenCaseId($case->id);
		if ($existing !== null) {
			return $existing;
		}
		$pc = new PoliticalCase();
		$pc->setUuid(Uuid::v4());
		$pc->setOpencaseCaseId($case->id);
		$pc->setCaseNumber($case->caseNumber);
		$pc->setTitle(mb_substr($case->title, 0, 255));
		$pc->setStatus(PoliticalCaseStatus::Open->value);
		$pc->setCreatedBy($actor->requireUserId());
		$now = $this->timeFactory->getTime();
		$pc->setCreatedAt($now);
		$pc->setUpdatedAt($now);
		$pc = $this->politicalCases->insert($pc);
		$this->audit->record($actor, 'political_case.created', 'political_case', $pc->getUuid(), null, ['caseNumber' => $pc->getCaseNumber()]);
		return $pc;
	}

	private function transition(Actor $actor, AgendaItem $item, AgendaItemStatus $target, string $action): AgendaItem {
		$current = AgendaItemStatus::from($item->getStatus());
		if (!$current->canTransitionTo($target)) {
			throw new InvalidTransitionException(L10n::t('The item cannot change from "%1$s" to "%2$s".', [$current->label(), $target->label()]));
		}
		$meeting = $this->meetings->findById($item->getMeetingId());
		$item->setStatus($target->value);
		$item->setUpdatedBy($actor->userId);
		$item->setUpdatedAt($this->timeFactory->getTime());
		$item = $this->items->update($item);
		$metadata = ['from' => $current->value, 'to' => $target->value];
		if ($action === 'agenda_item.rejected') {
			$metadata['hasReason'] = true;
		}
		$this->audit->record($actor, $action, 'agenda_item', $item->getUuid(), $meeting->getUuid(), $metadata);
		return $item;
	}

	private function assertCompleteForSubmission(AgendaItem $item): void {
		$errors = [];
		if ($item->getPresentation() === null) {
			$errors['presentation'] = L10n::t('Presentation must be filled in before the item is submitted.');
		}
		if ($item->getRecommendation() === null) {
			$errors['recommendation'] = L10n::t('Recommendation must be filled in before the item is submitted.');
		}
		if ($errors !== []) {
			throw new ValidationException($errors, L10n::t('The item is not ready to be submitted.'));
		}
	}

	/** The actor with secretariat privileges only if they are secretary of the item's committee. */
	private function inItem(Actor $actor, AgendaItem $item): Actor {
		return $this->auth->inCommittee($actor, $this->access->committeeOfMeeting($item->getMeetingId()));
	}

	private function moveToMeeting(Actor $actor, AgendaItem $item, string $meetingUuid, AgendaItemStatus $status): void {
		if ($status === AgendaItemStatus::Published) {
			throw new ConflictException(L10n::t('A published item cannot be moved to another meeting.'));
		}
		try {
			$target = $this->meetings->findByUuid($meetingUuid);
		} catch (NotFoundException) {
			throw new ValidationException(['meetingId' => L10n::t('The meeting does not exist.')]);
		}
		if ($this->treatments->findByItem($item->getId()) !== null) {
			throw new ConflictException(L10n::t('The item has a treatment and cannot be moved.'));
		}
		$this->auth->require(
			$this->auth->policy()->canCreateItem($this->auth->inMeeting($actor, $target), MeetingStatus::from($target->getStatus())),
			L10n::t('The item cannot be moved to the selected meeting.'),
		);
		$item->setMeetingId($target->getId());
		$item->setSortOrder($this->items->maxSortOrder($target->getId()) + 1);
	}

	private function applyContent(Actor $actor, AgendaItem $item, array $data, bool $isNew): void {
		$in = new Input($data);
		if ($isNew || $in->has('title')) {
			$item->setTitle($in->requiredString('title', L10n::t('Title')));
		}
		$texts = [
			'summary' => [L10n::t('Summary'), 'setSummary'],
			'presentation' => [L10n::t('Presentation'), 'setPresentation'],
			'recommendation' => [L10n::t('Recommendation'), 'setRecommendation'],
			'legalBasis' => [L10n::t('Legal basis'), 'setLegalBasis'],
			'financialImpact' => [L10n::t('Financial impact'), 'setFinancialImpact'],
		];
		foreach ($texts as $key => [$label, $setter]) {
			if ($isNew || $in->has($key)) {
				$item->$setter($in->optionalString($key, $label, self::TEXT_MAX));
			}
		}
		if ($isNew || $in->has('isPublic')) {
			$item->setIsPublic($in->bool('isPublic', true));
		}

		$caseChanged = false;
		if ($in->has('opencaseCaseId')) {
			$caseId = $in->optionalString('opencaseCaseId', L10n::t('OpenCase case'), 128);
			$currentCase = $item->getPoliticalCaseId() !== null ? $this->politicalCases->findById($item->getPoliticalCaseId()) : null;
			if ($caseId !== ($currentCase?->getOpencaseCaseId())) {
				if (!$isNew && AgendaItemStatus::from($item->getStatus()) !== AgendaItemStatus::Draft) {
					$in->addError('opencaseCaseId', L10n::t('The case reference can only be changed while the item is a draft.'));
				} elseif (!$isNew && $item->getForwardedFromItemId() !== null) {
					$in->addError('opencaseCaseId', L10n::t('The case reference of a forwarded item cannot be changed.'));
				} elseif ($caseId === null) {
					$item->setPoliticalCaseId(null);
					$caseChanged = true;
				} else {
					try {
						$item->setPoliticalCaseId($this->findOrCreatePoliticalCase($actor, $caseId)->getId());
						$caseChanged = true;
					} catch (ValidationException $e) {
						foreach ($e->getErrors() as $field => $message) {
							$in->addError($field, $message);
						}
					}
				}
			}
		}

		if ($in->has('attachments') || ($caseChanged && !$isNew)) {
			$raw = $in->has('attachments') ? $in->raw('attachments') : [];
			$attachments = $this->validateAttachments($actor, $item, is_array($raw) ? $raw : null, $in);
			if ($attachments !== null) {
				$item->setAttachmentList($attachments);
			}
		} elseif ($isNew) {
			$item->setAttachmentList([]);
		}
		$in->validate();
	}

	/**
	 * Attachments are references to OpenCase documents on the item's case. The
	 * adapter decides whether the user may access each document.
	 *
	 * @return list<array{documentId: string, title: string}>|null
	 */
	private function validateAttachments(Actor $actor, AgendaItem $item, ?array $raw, Input $in): ?array {
		if ($raw === null) {
			$in->addError('attachments', L10n::t('Attachments must be given as a list.'));
			return null;
		}
		if ($raw === []) {
			return [];
		}
		if ($item->getPoliticalCaseId() === null) {
			$in->addError('attachments', L10n::t('Attachments require a linked OpenCase case.'));
			return null;
		}
		$caseId = $this->politicalCases->findById($item->getPoliticalCaseId())->getOpencaseCaseId();
		$result = [];
		$seen = [];
		foreach ($raw as $entry) {
			$documentId = is_array($entry) ? ($entry['documentId'] ?? null) : $entry;
			if (!is_string($documentId) || $documentId === '' || isset($seen[$documentId])) {
				continue;
			}
			$seen[$documentId] = true;
			if (!$this->openCase->canAccessDocument($actor->userId, $documentId)) {
				$in->addError('attachments', L10n::t('You do not have access to one or more of the selected documents in OpenCase.'));
				return null;
			}
			$document = $this->openCase->getDocument($documentId, $actor->userId);
			if ($document === null || $document->caseId !== $caseId) {
				$in->addError('attachments', L10n::t('One or more attachments do not belong to the selected case.'));
				return null;
			}
			$result[] = ['documentId' => $document->id, 'title' => $document->title];
		}
		return $result;
	}
}
