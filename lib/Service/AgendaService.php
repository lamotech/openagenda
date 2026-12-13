<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItem;
use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\AgendaSnapshot;
use OCA\OpenAgenda\Db\AgendaSnapshotMapper;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\PoliticalCaseMapper;
use OCA\OpenAgenda\Db\Treatment;
use OCA\OpenAgenda\Db\TreatmentMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\ContentHasher;
use OCA\OpenAgenda\Domain\Enum\AgendaItemStatus;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Enum\TreatmentStatus;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseDocument;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterInterface;
use OCA\OpenAgenda\OpenCase\OpenCaseException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

/**
 * Approval and sending out ("udsendelse") of agendas with immutable, versioned snapshots.
 */
class AgendaService {
	use TTransactional;

	public const SNAPSHOT_SCHEMA = 1;
	/** The long text fields are Markdown (v0.8). Older snapshots have no marker and plain text. */
	public const TEXT_FORMAT = 'markdown';

	public function __construct(
		private MeetingMapper $meetings,
		private CommitteeMapper $committees,
		private AgendaItemMapper $items,
		private PoliticalCaseMapper $politicalCases,
		private TreatmentMapper $treatments,
		private AgendaSnapshotMapper $snapshots,
		private CaseHistoryService $history,
		private OpenCaseAdapterInterface $openCase,
		private SettingsService $settings,
		private AuthorizationService $auth,
		private AuditService $audit,
		private ITimeFactory $timeFactory,
		private IDBConnection $db,
		private ItemAccessResolver $access,
		private NotificationService $notifications,
		private ItemNumberingService $numbering,
	) {
	}

	/**
	 * Approve (optionally) and send out the agenda: publishes all approved items,
	 * creates treatments and stores a new immutable snapshot version.
	 * Calling it again while the agenda is published creates a corrected version.
	 */
	public function publish(Actor $actor, string $meetingUuid, bool $approveSubmitted): AgendaSnapshot {
		$meeting = $this->meetings->findByUuid($meetingUuid);
		$actor = $this->auth->inMeeting($actor, $meeting);
		$this->auth->require($this->auth->policy()->canPublishAgenda($actor), L10n::t('Only the secretariat can publish agendas.'));
		$userId = $actor->requireUserId();
		$status = MeetingStatus::from($meeting->getStatus());
		if ($status !== MeetingStatus::AgendaPublished && !$status->canTransitionTo(MeetingStatus::AgendaPublished)) {
			throw new ConflictException(L10n::t('The agenda cannot be published while the meeting is "%s".', [$status->label()]));
		}

		$approvedNow = [];
		try {
			$snapshot = $this->atomic(function () use ($actor, $userId, $meeting, $status, $approveSubmitted, &$approvedNow): AgendaSnapshot {
				$items = $this->items->findByMeeting($meeting->getId());
				$included = [];
				foreach ($items as $item) {
					$itemStatus = AgendaItemStatus::from($item->getStatus());
					if ($approveSubmitted && $itemStatus === AgendaItemStatus::Submitted) {
						$this->setItemStatus($actor, $item, $meeting, AgendaItemStatus::Approved, 'agenda_item.approved');
						$itemStatus = AgendaItemStatus::Approved;
						$approvedNow[] = $item;
					}
					if ($itemStatus->isReadyForAgenda()) {
						$included[] = $item;
					}
				}
				if ($included === []) {
					throw new ValidationException(['items' => L10n::t('There are no approved items on the agenda.')], L10n::t('The agenda cannot be published.'));
				}

				foreach ($included as $item) {
					if (AgendaItemStatus::from($item->getStatus()) === AgendaItemStatus::Approved) {
						$this->setItemStatus($actor, $item, $meeting, AgendaItemStatus::Published, 'agenda_item.published');
					}
					$this->ensureTreatment($item);
				}
				$this->numbering->renumber($meeting, $items);

				$latest = $this->snapshots->findLatest($meeting->getId());
				$version = $latest === null ? 1 : $latest->getVersion() + 1;
				$now = $this->timeFactory->getTime();
				$content = $this->buildContent($meeting, $included, $version, $now, $userId);

				$snapshot = new AgendaSnapshot();
				$snapshot->setUuid(Uuid::v4());
				$snapshot->setMeetingId($meeting->getId());
				$snapshot->setVersion($version);
				$snapshot->setContent(ContentHasher::canonicalJson($content));
				$snapshot->setContentHash(ContentHasher::hash($content));
				$snapshot->setCreatedBy($userId);
				$snapshot->setCreatedAt($now);
				$snapshot = $this->snapshots->insert($snapshot);

				if ($status !== MeetingStatus::AgendaPublished) {
					$meeting->setStatus(MeetingStatus::AgendaPublished->value);
					$meeting->setUpdatedAt($now);
					$this->meetings->update($meeting);
				}
				$this->audit->record($actor, 'agenda.published', 'meeting', $meeting->getUuid(), $meeting->getUuid(), [
					'snapshotVersion' => $version,
					'itemCount' => count($included),
					'contentHash' => $snapshot->getContentHash(),
				]);
				return $snapshot;
			}, $this->db);
		} catch (OpenCaseException $e) {
			throw new ConflictException(L10n::t('Document versions could not be retrieved from OpenCase: %s', [$e->getMessage()]));
		}
		$meeting = $this->meetings->findById($meeting->getId());
		foreach ($approvedNow as $item) {
			$this->notifications->itemApproved($actor, $item, $meeting);
		}
		$this->notifications->agendaPublished($actor, $meeting, $snapshot->getVersion());
		return $snapshot;
	}

	/** @return list<AgendaSnapshot> newest first */
	/**
	 * Whether the live agenda differs from the latest sent-out version: approved items
	 * waiting to be sent out, or corrections to the meeting or the sent-out items
	 * (order, titles, texts, case references, attachments). Attachment versions in
	 * OpenCase are not compared. False when the agenda has never been sent out.
	 * Looks at all items of the meeting regardless of who asks, so only expose it
	 * to users who may send out the agenda.
	 */
	public function hasUnpublishedChanges(Meeting $meeting): bool {
		$latest = $this->snapshots->findLatest($meeting->getId());
		if ($latest === null) {
			return false;
		}
		$content = $latest->getContentArray();
		$sentMeeting = $content['meeting'] ?? [];
		if (($sentMeeting['title'] ?? null) !== $meeting->getTitle()
			|| self::intOrNull($sentMeeting['startsAt'] ?? null) !== self::intOrNull($meeting->getStartsAt())
			|| self::intOrNull($sentMeeting['endsAt'] ?? null) !== self::intOrNull($meeting->getEndsAt())
			|| ($sentMeeting['location'] ?? null) !== $meeting->getLocation()) {
			return true;
		}

		$ready = [];
		foreach ($this->items->findByMeeting($meeting->getId()) as $item) {
			$status = AgendaItemStatus::from($item->getStatus());
			if ($status === AgendaItemStatus::Approved) {
				return true;
			}
			if ($status === AgendaItemStatus::Published) {
				$ready[] = $item;
			}
		}
		$sentItems = $content['items'] ?? [];
		if (count($sentItems) !== count($ready)) {
			return true;
		}
		$cases = $this->politicalCases->findByIds(array_map(static fn (AgendaItem $i) => $i->getPoliticalCaseId(), $ready));
		foreach (array_values($ready) as $index => $item) {
			$sent = $sentItems[$index];
			$case = $item->getPoliticalCaseId() !== null ? ($cases[$item->getPoliticalCaseId()] ?? null) : null;
			$sentDocuments = array_map(static fn (array $a) => (string)$a['documentId'], $sent['attachments'] ?? []);
			$documents = array_map(static fn (array $a) => (string)$a['documentId'], $item->getAttachmentList());
			if (($sent['uuid'] ?? null) !== $item->getUuid()
				|| ($sent['title'] ?? null) !== $item->getTitle()
				|| (bool)($sent['isPublic'] ?? true) !== (bool)$item->getIsPublic()
				|| ($sent['summary'] ?? null) !== $item->getSummary()
				|| ($sent['presentation'] ?? null) !== $item->getPresentation()
				|| ($sent['recommendation'] ?? null) !== $item->getRecommendation()
				|| ($sent['legalBasis'] ?? null) !== $item->getLegalBasis()
				|| ($sent['financialImpact'] ?? null) !== $item->getFinancialImpact()
				|| ($sent['caseReference']['politicalCaseUuid'] ?? null) !== $case?->getUuid()
				|| $sentDocuments !== $documents) {
				return true;
			}
		}
		return false;
	}

	private static function intOrNull(mixed $value): ?int {
		return $value === null ? null : (int)$value;
	}

	public function listSnapshots(Actor $actor, Meeting $meeting): array {
		$this->auth->require($this->auth->policy()->canReadSnapshots($actor));
		return $this->snapshots->findByMeeting($meeting->getId());
	}

	/**
	 * Snapshot content as visible to the actor. Closed items the actor may not read
	 * are replaced by a placeholder.
	 *
	 * @return array{snapshot: AgendaSnapshot, content: array, verified: bool}
	 */
	public function getSnapshot(Actor $actor, string $uuid): array {
		$this->auth->require($this->auth->policy()->canReadSnapshots($actor));
		$snapshot = $this->snapshots->findByUuid($uuid);
		$content = $snapshot->getContentArray();
		$verified = ContentHasher::verify($content, $snapshot->getContentHash());
		$actor = $this->auth->inCommittee($actor, $this->access->committeeOfMeeting($snapshot->getMeetingId()));

		if (!$actor->isSecretariat()) {
			$sourceItems = [];
			foreach ($this->items->findByMeeting($snapshot->getMeetingId()) as $item) {
				$sourceItems[$item->getUuid()] = $item;
			}
			$this->access->prime($actor, array_values($sourceItems));
			$meeting = $this->meetings->findById($snapshot->getMeetingId());
			foreach ($content['items'] as $i => $entry) {
				// The snapshot's own public/closed flag applies; ownership and
				// membership/grants/exclusions come from the live item.
				$source = $sourceItems[$entry['uuid']] ?? null;
				$readable = $this->auth->policy()->canReadItem(
					$actor,
					$source?->getCreatedBy(),
					(bool)$entry['isPublic'],
					AgendaItemStatus::Published,
					MeetingStatus::from($meeting->getStatus()),
					$source === null ? null : $this->access->contextFor($actor, $source),
				);
				if (!$readable) {
					$content['items'][$i] = ['uuid' => $entry['uuid'], 'number' => $entry['number'], 'isPublic' => false, 'restricted' => true, 'title' => L10n::t('Closed item')];
				}
			}
		}
		return ['snapshot' => $snapshot, 'content' => $content, 'verified' => $verified];
	}

	private function setItemStatus(Actor $actor, AgendaItem $item, Meeting $meeting, AgendaItemStatus $target, string $action): void {
		$from = $item->getStatus();
		$item->setStatus($target->value);
		$item->setUpdatedBy($actor->userId);
		$item->setUpdatedAt($this->timeFactory->getTime());
		$this->items->update($item);
		$this->audit->record($actor, $action, 'agenda_item', $item->getUuid(), $meeting->getUuid(), ['from' => $from, 'to' => $target->value]);
	}

	private function ensureTreatment(AgendaItem $item): void {
		$treatment = $this->treatments->findByItem($item->getId());
		$now = $this->timeFactory->getTime();
		if ($treatment === null) {
			$treatment = new Treatment();
			$treatment->setUuid(Uuid::v4());
			$treatment->setPoliticalCaseId($item->getPoliticalCaseId());
			$treatment->setMeetingId($item->getMeetingId());
			$treatment->setAgendaItemId($item->getId());
			$treatment->setRecommendation($item->getRecommendation());
			$treatment->setStatus(TreatmentStatus::Pending->value);
			$treatment->setCreatedAt($now);
			$treatment->setUpdatedAt($now);
			$this->treatments->insert($treatment);
			return;
		}
		if ($treatment->getStatus() === TreatmentStatus::Pending->value && $treatment->getRecommendation() !== $item->getRecommendation()) {
			$treatment->setRecommendation($item->getRecommendation());
			$treatment->setUpdatedAt($now);
			$this->treatments->update($treatment);
		}
	}

	/**
	 * @param list<AgendaItem> $items
	 */
	private function buildContent(Meeting $meeting, array $items, int $version, int $now, string $userId): array {
		$committee = $this->committees->findById($meeting->getCommitteeId());
		$entries = [];
		foreach (array_values($items) as $index => $item) {
			$case = $item->getPoliticalCaseId() !== null ? $this->politicalCases->findById($item->getPoliticalCaseId()) : null;
			$entries[] = [
				'uuid' => $item->getUuid(),
				'number' => $item->getItemNumber() ?? $index + 1,
				'title' => $item->getTitle(),
				'isPublic' => $item->getIsPublic(),
				'caseReference' => $case === null ? null : [
					'politicalCaseUuid' => $case->getUuid(),
					'opencaseCaseId' => $case->getOpencaseCaseId(),
					'caseNumber' => $case->getCaseNumber(),
				],
				'summary' => $item->getSummary(),
				'presentation' => $item->getPresentation(),
				'recommendation' => $item->getRecommendation(),
				'legalBasis' => $item->getLegalBasis(),
				'financialImpact' => $item->getFinancialImpact(),
				'attachments' => $this->resolveAttachmentVersions($item, $userId),
				'previousTreatments' => $this->history->previousTreatmentsSummary($item),
			];
		}
		return [
			'schema' => self::SNAPSHOT_SCHEMA,
			'textFormat' => self::TEXT_FORMAT,
			'version' => $version,
			'createdAt' => $now,
			'municipality' => $this->settings->getMunicipalityName(),
			'committee' => [
				'uuid' => $committee->getUuid(),
				'name' => $committee->getName(),
				'type' => $committee->getType(),
			],
			'meeting' => [
				'uuid' => $meeting->getUuid(),
				'title' => $meeting->getTitle(),
				'startsAt' => $meeting->getStartsAt(),
				'endsAt' => $meeting->getEndsAt(),
				'location' => $meeting->getLocation(),
			],
			'items' => $entries,
		];
	}

	/**
	 * Pin the current OpenCase document version for each attachment, as seen by the
	 * publishing user. Documents the publisher cannot read are kept with an unknown
	 * version and treated as confidential.
	 *
	 * @return list<array{documentId: string, title: string, versionId: ?string, versionNumber: ?int, accessLevel: string}>
	 */
	private function resolveAttachmentVersions(AgendaItem $item, string $userId): array {
		$result = [];
		foreach ($item->getAttachmentList() as $attachment) {
			$document = $this->openCase->getDocument((string)$attachment['documentId'], $userId);
			$result[] = [
				'documentId' => (string)$attachment['documentId'],
				'title' => $document?->title ?? (string)($attachment['title'] ?? ''),
				'versionId' => $document?->latestVersion?->versionId,
				'versionNumber' => $document?->latestVersion?->versionNumber,
				// Unknown documents are never treated as public.
				'accessLevel' => $document?->accessLevel ?? OpenCaseDocument::ACCESS_CONFIDENTIAL,
			];
		}
		return $result;
	}

}
