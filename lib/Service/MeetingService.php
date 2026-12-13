<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\DecisionMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\TreatmentMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\AgendaItemStatus;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\InvalidTransitionException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Utility\ITimeFactory;

class MeetingService {
	public function __construct(
		private MeetingMapper $meetings,
		private CommitteeMapper $committees,
		private AgendaItemMapper $items,
		private TreatmentMapper $treatments,
		private DecisionMapper $decisions,
		private AuthorizationService $auth,
		private AuditService $audit,
		private ITimeFactory $timeFactory,
		private NotificationService $notifications,
	) {
	}

	/**
	 * @param array{committeeId?: ?string, status?: ?string, from?: ?int, to?: ?int, order?: string, limit?: ?int} $filters
	 * @return list<Meeting>
	 */
	public function list(Actor $actor, array $filters = []): array {
		$this->auth->requireAppAccess($actor);
		$committeeId = null;
		$committeeUuid = $filters['committeeId'] ?? null;
		if ($committeeUuid !== null && $committeeUuid !== '') {
			$committeeId = $this->committees->findByUuid($committeeUuid)->getId();
		}
		$statuses = [];
		$statusFilter = $filters['status'] ?? null;
		if ($statusFilter !== null && $statusFilter !== '') {
			foreach (explode(',', $statusFilter) as $s) {
				$status = MeetingStatus::tryFrom(trim($s));
				if ($status === null) {
					throw new ValidationException(['status' => L10n::t('Unknown meeting status.')]);
				}
				$statuses[] = $status->value;
			}
		}
		return $this->meetings->findFiltered($committeeId, $statuses, $filters['from'] ?? null, $filters['to'] ?? null, $filters['order'] ?? 'ASC', $filters['limit'] ?? null);
	}

	public function get(Actor $actor, string $uuid): Meeting {
		$this->auth->requireAppAccess($actor);
		return $this->meetings->findByUuid($uuid);
	}

	public function create(Actor $actor, array $data): Meeting {
		$this->auth->require($this->auth->policy()->canManageMeetings($actor));
		$meeting = new Meeting();
		$meeting->setUuid(Uuid::v4());
		$meeting->setStatus(MeetingStatus::Planned->value);
		$meeting->setCreatedBy($actor->requireUserId());
		$this->apply($meeting, $data, true);
		$this->requireManages($actor, $meeting->getCommitteeId());
		$now = $this->timeFactory->getTime();
		$meeting->setCreatedAt($now);
		$meeting->setUpdatedAt($now);
		$meeting = $this->meetings->insert($meeting);
		$this->audit->record($actor, 'meeting.created', 'meeting', $meeting->getUuid(), $meeting->getUuid(), ['title' => $meeting->getTitle()]);
		return $meeting;
	}

	public function update(Actor $actor, string $uuid, array $data): Meeting {
		$this->auth->require($this->auth->policy()->canManageMeetings($actor));
		$meeting = $this->meetings->findByUuid($uuid);
		$this->requireManages($actor, $meeting->getCommitteeId());
		if (!MeetingStatus::from($meeting->getStatus())->isEditable()) {
			throw new ConflictException(L10n::t('A completed meeting cannot be edited.'));
		}
		if (array_key_exists('committeeId', $data) && MeetingStatus::from($meeting->getStatus()) !== MeetingStatus::Planned) {
			$current = $this->committees->findById($meeting->getCommitteeId());
			if ($data['committeeId'] !== $current->getUuid()) {
				throw new ConflictException(L10n::t('The committee can only be changed while the meeting is planned.'));
			}
		}
		$this->apply($meeting, $data, false);
		// Moving the meeting to another committee requires the secretariat of both.
		$this->requireManages($actor, $meeting->getCommitteeId());
		$changed = array_keys($meeting->getUpdatedFields());
		$meeting->setUpdatedAt($this->timeFactory->getTime());
		$meeting = $this->meetings->update($meeting);
		$this->audit->record($actor, 'meeting.updated', 'meeting', $meeting->getUuid(), $meeting->getUuid(), ['fields' => $changed]);
		$this->notifications->meetingChanged($actor, $meeting, $changed);
		return $meeting;
	}

	public function delete(Actor $actor, string $uuid): void {
		$this->auth->require($this->auth->policy()->canManageMeetings($actor));
		$meeting = $this->meetings->findByUuid($uuid);
		$this->requireManages($actor, $meeting->getCommitteeId());
		if (MeetingStatus::from($meeting->getStatus()) !== MeetingStatus::Planned) {
			throw new ConflictException(L10n::t('Only planned meetings can be deleted.'));
		}
		if ($this->items->findByMeeting($meeting->getId()) !== []) {
			throw new ConflictException(L10n::t('The meeting has agenda items and cannot be deleted.'));
		}
		$this->meetings->delete($meeting);
		$this->audit->record($actor, 'meeting.deleted', 'meeting', $uuid, $uuid, ['title' => $meeting->getTitle()]);
	}

	/**
	 * Generic status change. Publishing the agenda is a separate use case
	 * (AgendaService::publish) because it must create a snapshot.
	 */
	public function changeStatus(Actor $actor, string $uuid, string $targetValue): Meeting {
		$this->auth->require($this->auth->policy()->canManageMeetings($actor));
		$meeting = $this->meetings->findByUuid($uuid);
		$this->requireManages($actor, $meeting->getCommitteeId());
		$current = MeetingStatus::from($meeting->getStatus());
		$target = MeetingStatus::tryFrom($targetValue);
		if ($target === null) {
			throw new ValidationException(['status' => L10n::t('Unknown meeting status.')]);
		}
		if ($target === MeetingStatus::AgendaPublished) {
			throw new InvalidTransitionException(L10n::t('Use "Approve and publish agenda" to publish the agenda.'));
		}
		if (!$current->canTransitionManuallyTo($target)) {
			throw new InvalidTransitionException(L10n::t('The meeting cannot change from "%1$s" to "%2$s".', [$current->label(), $target->label()]));
		}
		if ($target === MeetingStatus::Completed) {
			$this->assertAllItemsTreated($meeting);
		}
		$meeting->setStatus($target->value);
		$meeting->setUpdatedAt($this->timeFactory->getTime());
		$meeting = $this->meetings->update($meeting);
		$this->audit->record($actor, 'meeting.status_changed', 'meeting', $meeting->getUuid(), $meeting->getUuid(), ['from' => $current->value, 'to' => $target->value]);
		return $meeting;
	}

	private function assertAllItemsTreated(Meeting $meeting): void {
		$published = array_values(array_filter(
			$this->items->findByMeeting($meeting->getId()),
			static fn ($i) => $i->getStatus() === AgendaItemStatus::Published->value,
		));
		$treatments = $this->treatments->findByItems(array_map(static fn ($i) => $i->getId(), $published));
		$decisions = $this->decisions->findByTreatments(array_map(static fn ($t) => $t->getId(), array_values($treatments)));
		$missing = [];
		foreach ($published as $item) {
			$treatment = $treatments[$item->getId()] ?? null;
			if ($treatment === null || !isset($decisions[$treatment->getId()])) {
				$missing[] = $item->getTitle();
			}
		}
		if ($missing !== []) {
			throw new ConflictException(L10n::t('The meeting cannot be completed until a decision has been registered on all items. Missing: %s', [implode(', ', $missing)]));
		}
	}

	private function apply(Meeting $meeting, array $data, bool $isNew): void {
		$in = new Input($data);
		if ($isNew || $in->has('committeeId')) {
			$committeeUuid = $in->requiredString('committeeId', L10n::t('Committee'), 36);
			if ($committeeUuid !== '') {
				try {
					$committee = $this->committees->findByUuid($committeeUuid);
					if (!$committee->getActive() && $committee->getId() !== $meeting->getCommitteeId()) {
						$in->addError('committeeId', L10n::t('The committee is not active.'));
					}
					$meeting->setCommitteeId($committee->getId());
				} catch (\OCA\OpenAgenda\Domain\Exception\NotFoundException) {
					$in->addError('committeeId', L10n::t('The committee does not exist.'));
				}
			}
		}
		if ($isNew || $in->has('title')) {
			$meeting->setTitle($in->requiredString('title', L10n::t('Title')));
		}
		if ($isNew || $in->has('startsAt')) {
			$startsAt = $in->timestamp('startsAt', L10n::t('Meeting time'));
			if ($startsAt !== null) {
				$meeting->setStartsAt($startsAt);
			}
		}
		if ($isNew || $in->has('endsAt')) {
			$meeting->setEndsAt($in->timestamp('endsAt', L10n::t('End time'), false));
		}
		if ($isNew || $in->has('location')) {
			$meeting->setLocation($in->optionalString('location', L10n::t('Location'), 255));
		}
		if ($meeting->getEndsAt() !== null && $meeting->getEndsAt() <= $meeting->getStartsAt()) {
			$in->addError('endsAt', L10n::t('The end time must be after the start time.'));
		}
		$in->validate();
	}

	/** Meetings are managed by the committee's secretariat. */
	private function requireManages(Actor $actor, int $committeeId): void {
		$this->auth->require(
			$this->auth->policy()->canManageMeetings($this->auth->inCommittee($actor, $committeeId)),
			L10n::t('Only the secretariat of the committee can do this.'),
		);
	}
}
