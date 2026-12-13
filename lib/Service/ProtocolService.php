<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\DecisionMapper;
use OCA\OpenAgenda\Db\ItemAccessMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\PoliticalCaseMapper;
use OCA\OpenAgenda\Db\Protocol;
use OCA\OpenAgenda\Db\ProtocolMapper;
use OCA\OpenAgenda\Db\TreatmentMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\ContentHasher;
use OCA\OpenAgenda\Domain\Enum\AgendaItemStatus;
use OCA\OpenAgenda\Domain\Enum\DecisionType;
use OCA\OpenAgenda\Domain\Enum\ItemAccessType;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Enum\ProtocolStatus;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\InvalidTransitionException;
use OCA\OpenAgenda\Domain\LocalDate;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IUserManager;

/**
 * Decision protocol ("beslutningsprotokol"): generation, approval and versioning.
 */
class ProtocolService {
	use TTransactional;

	public const SCHEMA = 1;

	public function __construct(
		private ProtocolMapper $protocols,
		private MeetingMapper $meetings,
		private CommitteeMapper $committees,
		private AgendaItemMapper $items,
		private TreatmentMapper $treatments,
		private DecisionMapper $decisions,
		private PoliticalCaseMapper $politicalCases,
		private CaseHistoryService $history,
		private ProtocolRenderer $renderer,
		private SettingsService $settings,
		private AuthorizationService $auth,
		private AuditService $audit,
		private ITimeFactory $timeFactory,
		private IDBConnection $db,
		private ItemAccessMapper $itemAccess,
		private CommitteeMemberMapper $members,
		private AgendaItemService $itemService,
		private IUserManager $userManager,
		private NotificationService $notifications,
		private ProtocolPdfRenderer $pdfRenderer,
	) {
	}

	/**
	 * Generate (or regenerate) the draft protocol. If the latest version is approved,
	 * a new version is created; an approved version is never touched.
	 */
	public function generate(Actor $actor, string $meetingUuid): Protocol {
		$meeting = $this->meetings->findByUuid($meetingUuid);
		$actor = $this->auth->inMeeting($actor, $meeting);
		$this->auth->require($this->auth->policy()->canManageProtocol($actor), L10n::t('Only the secretariat can generate protocols.'));
		$userId = $actor->requireUserId();
		$status = MeetingStatus::from($meeting->getStatus());
		if ($status !== MeetingStatus::InProgress && $status !== MeetingStatus::Completed) {
			throw new InvalidTransitionException(L10n::t('The protocol can only be generated once the meeting has started.'));
		}

		return $this->atomic(function () use ($actor, $userId, $meeting): Protocol {
			$latest = $this->protocols->findLatest($meeting->getId());
			$now = $this->timeFactory->getTime();
			if ($latest !== null && $latest->getStatus() === ProtocolStatus::Draft->value) {
				$protocol = $latest;
			} else {
				$protocol = new Protocol();
				$protocol->setUuid(Uuid::v4());
				$protocol->setMeetingId($meeting->getId());
				$protocol->setVersion($latest === null ? 1 : $latest->getVersion() + 1);
				$protocol->setStatus(ProtocolStatus::Draft->value);
			}
			$content = $this->buildContent($meeting, $protocol->getVersion(), ProtocolStatus::Draft);
			$protocol->setContent(ContentHasher::canonicalJson($content));
			$protocol->setHtml($this->renderer->render($content));
			$protocol->setContentHash(ContentHasher::hash($content));
			$protocol->setGeneratedBy($userId);
			$protocol->setGeneratedAt($now);
			$protocol = $protocol->getId() === null ? $this->protocols->insert($protocol) : $this->protocols->update($protocol);
			$this->audit->record($actor, 'protocol.generated', 'protocol', $protocol->getUuid(), $meeting->getUuid(), ['version' => $protocol->getVersion()]);
			return $protocol;
		}, $this->db);
	}

	/**
	 * Approve a draft protocol. The stored content must match the current decisions;
	 * otherwise the draft is stale and must be regenerated first.
	 */
	public function approve(Actor $actor, string $protocolUuid): Protocol {
		$protocol = $this->protocols->findByUuid($protocolUuid);
		$meeting = $this->meetings->findById($protocol->getMeetingId());
		$actor = $this->auth->inMeeting($actor, $meeting);
		$this->auth->require($this->auth->policy()->canManageProtocol($actor), L10n::t('Only the secretariat can approve protocols.'));
		$userId = $actor->requireUserId();
		if ($protocol->getStatus() !== ProtocolStatus::Draft->value) {
			throw new ConflictException(L10n::t('The protocol has already been approved.'));
		}
		if (MeetingStatus::from($meeting->getStatus()) !== MeetingStatus::Completed) {
			throw new InvalidTransitionException(L10n::t('The meeting must be completed before the protocol can be approved.'));
		}
		$current = $this->buildContent($meeting, $protocol->getVersion(), ProtocolStatus::Draft);
		if (!ContentHasher::verify($current, $protocol->getContentHash())) {
			throw new ConflictException(L10n::t('The protocol draft is outdated. Generate the protocol again before approving it.'));
		}

		$protocol = $this->atomic(function () use ($actor, $userId, $protocol, $meeting): Protocol {
			$now = $this->timeFactory->getTime();
			$content = $this->buildContent($meeting, $protocol->getVersion(), ProtocolStatus::Approved);
			$content['approvedAt'] = $now;
			$content['approvedBy'] = $userId;
			$protocol->setContent(ContentHasher::canonicalJson($content));
			$protocol->setHtml($this->renderer->render($content));
			$protocol->setContentHash(ContentHasher::hash($content));
			$protocol->setStatus(ProtocolStatus::Approved->value);
			$protocol->setApprovedBy($userId);
			$protocol->setApprovedAt($now);
			$protocol = $this->protocols->update($protocol);
			$this->audit->record($actor, 'protocol.approved', 'protocol', $protocol->getUuid(), $meeting->getUuid(), [
				'version' => $protocol->getVersion(),
				'contentHash' => $protocol->getContentHash(),
			]);
			return $protocol;
		}, $this->db);
		$this->notifications->protocolApproved($actor, $meeting, $protocol->getVersion());
		return $protocol;
	}

	/** @return list<Protocol> */
	public function listForMeeting(Actor $actor, Meeting $meeting): array {
		$this->auth->require($this->auth->policy()->canReadProtocol($this->auth->inMeeting($actor, $meeting)), L10n::t('You do not have access to protocols.'));
		return $this->protocols->findByMeeting($meeting->getId());
	}

	public function get(Actor $actor, string $uuid): Protocol {
		$protocol = $this->protocols->findByUuid($uuid);
		$actor = $this->auth->inMeeting($actor, $this->meetings->findById($protocol->getMeetingId()));
		$this->auth->require($this->auth->policy()->canReadProtocol($actor), L10n::t('You do not have access to protocols.'));
		return $protocol;
	}

	/**
	 * The protocol HTML as the actor may see it. The secretariat gets the stored
	 * (official) document; other readers get a rendering of the stored content in
	 * which items they may not read (closed items of other committees, items they
	 * are excluded from) are replaced by a placeholder.
	 *
	 * @return array{html: string, filtered: bool}
	 */
	public function htmlFor(Actor $actor, Protocol $protocol): array {
		['content' => $content, 'filtered' => $filtered] = $this->contentFor($actor, $protocol);
		return ['html' => $filtered ? $this->renderer->render($content) : $protocol->getHtml(), 'filtered' => $filtered];
	}

	/**
	 * The protocol as PDF, filtered like htmlFor(), with the signatures.
	 *
	 * @param list<array{name: string, signedAt: int, method?: string, valid: bool}> $signatures
	 * @return array{pdf: string, filename: string, filtered: bool}
	 */
	public function pdfFor(Actor $actor, Protocol $protocol, array $signatures): array {
		['content' => $content, 'filtered' => $filtered] = $this->contentFor($actor, $protocol);
		return [
			'pdf' => $this->pdfRenderer->render($content, $signatures, $protocol->getContentHash()),
			'filename' => $this->filename($protocol, 'pdf'),
			'filtered' => $filtered,
		];
	}

	/**
	 * The official (unfiltered) protocol as PDF, e.g. for journalization.
	 *
	 * @param list<array{name: string, signedAt: int, method?: string, valid: bool}> $signatures
	 */
	public function officialPdf(Protocol $protocol, array $signatures): string {
		return $this->pdfRenderer->render($protocol->getContentArray(), $signatures, $protocol->getContentHash());
	}

	/** "beslutningsprotokol-<committee>-<date>-v<version>.<extension>" (ASCII). */
	public function filename(Protocol $protocol, string $extension): string {
		$content = $protocol->getContentArray();
		$slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)($content['committee']['name'] ?? '')) ?: '')), '-');
		$date = isset($content['meeting']['startsAt']) ? (new \DateTimeImmutable('@' . (int)$content['meeting']['startsAt']))->setTimezone(new \DateTimeZone('Europe/Copenhagen'))->format('Y-m-d') : '';
		return implode('-', array_filter(['beslutningsprotokol', $slug, $date, 'v' . $protocol->getVersion()], static fn ($p) => $p !== '')) . '.' . $extension;
	}

	/**
	 * Protocol content as the actor may see it (see htmlFor()).
	 *
	 * @return array{content: array, filtered: bool}
	 */
	private function contentFor(Actor $actor, Protocol $protocol): array {
		$meeting = $this->meetings->findById($protocol->getMeetingId());
		$actor = $this->auth->inMeeting($actor, $meeting);
		if ($actor->isSecretariat()) {
			return ['content' => $protocol->getContentArray(), 'filtered' => false];
		}
		$meetingStatus = MeetingStatus::from($meeting->getStatus());
		$items = [];
		foreach ($this->items->findByMeeting($meeting->getId()) as $item) {
			$items[$item->getUuid()] = $item;
		}
		$content = $protocol->getContentArray();
		$filtered = false;
		foreach ($content['items'] as $i => $entry) {
			$item = $items[$entry['uuid']] ?? null;
			if ($item === null || !$this->itemService->canRead($actor, $item, $meetingStatus)) {
				$content['items'][$i] = ['number' => $entry['number'], 'restricted' => true];
				$filtered = true;
			}
		}
		if (!$filtered) {
			return ['content' => $protocol->getContentArray(), 'filtered' => false];
		}
		$content['viewFiltered'] = true;
		return ['content' => $content, 'filtered' => true];
	}

	public function verify(Protocol $protocol): bool {
		return ContentHasher::verify($protocol->getContentArray(), $protocol->getContentHash());
	}

	/**
	 * Committee members excluded from an item (inhabilitet), by display name.
	 * The reason is deliberately not part of the protocol.
	 *
	 * @return list<string>
	 */
	private function disqualifiedMembers(int $itemId, Meeting $meeting): array {
		$names = [];
		$date = LocalDate::fromTimestamp((int)$meeting->getStartsAt());
		foreach ($this->itemAccess->findByItem($itemId) as $rule) {
			if ($rule->getAccessType() === ItemAccessType::Exclude->value
				&& $this->members->isMemberOn($meeting->getCommitteeId(), $rule->getUserId(), $date)) {
				$names[] = $this->userManager->getDisplayName($rule->getUserId()) ?? $rule->getUserId();
			}
		}
		sort($names);
		return $names;
	}

	private function buildContent(Meeting $meeting, int $version, ProtocolStatus $status): array {
		$committee = $this->committees->findById($meeting->getCommitteeId());
		$items = array_values(array_filter(
			$this->items->findByMeeting($meeting->getId()),
			static fn ($i) => $i->getStatus() === AgendaItemStatus::Published->value,
		));
		$treatments = $this->treatments->findByItems(array_map(static fn ($i) => $i->getId(), $items));
		$decisions = $this->decisions->findByTreatments(array_map(static fn ($t) => $t->getId(), array_values($treatments)));

		$entries = [];
		foreach ($items as $index => $item) {
			$treatment = $treatments[$item->getId()] ?? null;
			$decision = $treatment !== null ? ($decisions[$treatment->getId()] ?? null) : null;
			$case = $item->getPoliticalCaseId() !== null ? $this->politicalCases->findById($item->getPoliticalCaseId()) : null;
			$entries[] = [
				'uuid' => $item->getUuid(),
				'number' => $item->getItemNumber() ?? $index + 1,
				'title' => $item->getTitle(),
				'isPublic' => $item->getIsPublic(),
				'caseNumber' => $case?->getCaseNumber(),
				'opencaseCaseId' => $case?->getOpencaseCaseId(),
				'recommendation' => $treatment?->getRecommendation() ?? $item->getRecommendation(),
				'decision' => $decision === null ? null : [
					'type' => $decision->getDecisionType(),
					'label' => DecisionType::from($decision->getDecisionType())->label(L10n::records()),
					'text' => $decision->getDecisionText(),
					'decidedAt' => $decision->getDecidedAt(),
				],
				'previousTreatments' => $this->history->previousTreatmentsSummary($item),
			];
			$disqualified = $this->disqualifiedMembers($item->getId(), $meeting);
			if ($disqualified !== []) {
				$entries[count($entries) - 1]['disqualified'] = $disqualified;
			}
		}
		return [
			'schema' => self::SCHEMA,
			'textFormat' => AgendaService::TEXT_FORMAT,
			'version' => $version,
			'status' => $status->value,
			'municipality' => $this->settings->getMunicipalityName(),
			'committee' => ['uuid' => $committee->getUuid(), 'name' => $committee->getName(), 'type' => $committee->getType()],
			'meeting' => [
				'uuid' => $meeting->getUuid(),
				'title' => $meeting->getTitle(),
				'startsAt' => $meeting->getStartsAt(),
				'location' => $meeting->getLocation(),
			],
			'items' => $entries,
		];
	}
}
