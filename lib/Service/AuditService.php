<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AuditEvent;
use OCA\OpenAgenda\Db\AuditEventMapper;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Uuid;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Writes append-only audit events. Metadata must not contain document content
 * or personal data beyond user ids; callers pass field names and status changes.
 */
class AuditService {
	public function __construct(
		private AuditEventMapper $mapper,
		private ITimeFactory $timeFactory,
		private MeetingMapper $meetings,
		private CommitteeMapper $committees,
	) {
	}

	/**
	 * @param array<string, scalar|null|array> $metadata
	 */
	public function record(Actor $actor, string $action, string $objectType, string $objectId, ?string $meetingUuid = null, array $metadata = []): AuditEvent {
		$event = new AuditEvent();
		$event->setUuid(Uuid::v4());
		$event->setOccurredAt($this->timeFactory->getTime());
		$event->setUserId($actor->userId);
		$event->setAction($action);
		$event->setObjectType($objectType);
		$event->setObjectId($objectId);
		$event->setMeetingUuid($meetingUuid);
		$event->setMetadata($metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
		return $this->mapper->insert($event);
	}

	/** @return list<AuditEvent> */
	public function find(?string $objectType, ?string $objectId, ?string $meetingUuid, int $limit = 100): array {
		return $this->mapper->findFiltered($objectType, $objectId, $meetingUuid, $limit);
	}

	/**
	 * Events visible to a secretary whose secretariat covers only some committees:
	 * events of meetings and committees outside it are left out.
	 *
	 * @param list<int>|null $managedCommitteeIds null = all committees
	 * @return list<AuditEvent>
	 */
	public function findForCommittees(?array $managedCommitteeIds, ?string $objectType, ?string $objectId, ?string $meetingUuid, int $limit = 100): array {
		if ($managedCommitteeIds === null) {
			return $this->find($objectType, $objectId, $meetingUuid, $limit);
		}
		$managedMeetings = [];
		$managedCommitteeUuids = [];
		foreach ($this->committees->findByIds($managedCommitteeIds) as $committee) {
			$managedCommitteeUuids[$committee->getUuid()] = true;
			foreach ($this->meetings->findFiltered($committee->getId()) as $meeting) {
				$managedMeetings[$meeting->getUuid()] = true;
			}
		}
		$visible = static fn (AuditEvent $e): bool => $e->getMeetingUuid() !== null
			? isset($managedMeetings[$e->getMeetingUuid()])
			: ($e->getObjectType() !== 'committee' || isset($managedCommitteeUuids[$e->getObjectId()]));
		// Over-fetch, as some events are filtered out.
		return array_slice(array_values(array_filter($this->find($objectType, $objectId, $meetingUuid, $limit * 5), $visible)), 0, $limit);
	}
}
