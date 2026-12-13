<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItem;
use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\AgendaSnapshotMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\DecisionMapper;
use OCA\OpenAgenda\Db\JournalizationMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\ProtocolMapper;
use OCA\OpenAgenda\Db\PublicationMapper;
use OCA\OpenAgenda\Db\TreatmentMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\AgendaItemStatus;
use OCA\OpenAgenda\Domain\Enum\DecisionType;
use OCA\OpenAgenda\Domain\Enum\JournalizationStatus;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Enum\ProtocolStatus;
use OCA\OpenAgenda\Domain\LocalDate;
use OCA\OpenAgenda\Domain\Role;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterFactory;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterInterface;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The front page as a work dashboard: key figures, upcoming meetings and the tasks
 * that need the user's attention. What is shown depends on the user's roles; a user
 * with several roles gets one combined dashboard (each task appears once).
 * Everything is filtered by the same read rules as the rest of the API.
 */
class DashboardService {
	private const DAY = 86400;
	/** Assumed length of a meeting without an end time. */
	private const DEFAULT_DURATION = 4 * 3600;
	/** A deadline counts as "approaching" within this many days. */
	private const SOON_DAYS = 3;
	/** Agendas sent out within this period count as new for politicians. */
	private const NEW_AGENDA_DAYS = 7;
	/** Completed meetings this old or newer are checked for protocol work. */
	private const PROTOCOL_LOOKBACK_DAYS = 90;
	/** Meetings this far ahead are considered upcoming. */
	private const HORIZON_DAYS = 365;

	private const TONE_ORDER = ['danger' => 0, 'warning' => 1, 'info' => 2, 'success' => 3];

	/** @var list<int>|null committees with secretariat tasks for the actor being built (null = all) */
	private ?array $managedIds = null;

	public function __construct(
		private MeetingMapper $meetings,
		private AgendaItemMapper $items,
		private TreatmentMapper $treatments,
		private DecisionMapper $decisions,
		private AgendaSnapshotMapper $snapshots,
		private ProtocolMapper $protocols,
		private PublicationMapper $publications,
		private JournalizationMapper $journalizations,
		private CommitteeMemberMapper $members,
		private AgendaItemService $itemService,
		private AgendaService $agenda,
		private AuthorizationService $auth,
		private SettingsService $settings,
		private OpenCaseAdapterFactory $adapterFactory,
		private OpenCaseAdapterInterface $openCase,
		private ViewBuilder $view,
		private ITimeFactory $timeFactory,
		private FollowUpService $followUps,
		private ProtocolSignatureService $signing,
	) {
	}

	public function build(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		$now = $this->timeFactory->getTime();
		$policy = $this->auth->policy();
		$scope = $this->scope($actor, $now);
		$upcoming = $scope[0];
		$myItems = $this->myItems($actor);
		$tasks = $this->collectTasks($actor, $now, $scope, $myItems);
		$system = $actor->has(Role::Admin) ? $this->systemStatus($tasks) : null;
		$tasks = $this->sortTasks($tasks);

		$isPreparation = static fn (Meeting $m): bool => in_array($m->getStatus(), [MeetingStatus::Planned->value, MeetingStatus::AgendaPreparation->value], true);
		$kpis = [['id' => 'upcoming', 'count' => count($upcoming)]];
		if ($actor->isSecretariat() || $actor->has(Role::Caseworker)) {
			$kpis[] = ['id' => 'preparation', 'count' => count(array_filter($upcoming, $isPreparation))];
		} else {
			$kpis[] = ['id' => 'published', 'count' => count(array_filter($upcoming, static fn (Meeting $m) => $m->getStatus() === MeetingStatus::AgendaPublished->value))];
		}
		if ($policy->canReviewItem($actor)) {
			$kpis[] = ['id' => 'awaiting', 'count' => $this->items->countByStatus(AgendaItemStatus::Submitted->value)];
		}
		if ($actor->has(Role::Caseworker) || $myItems !== []) {
			$kpis[] = ['id' => 'drafts', 'count' => count(array_filter($myItems, static fn (AgendaItem $i) => $i->getStatus() === AgendaItemStatus::Draft->value))];
		}

		if ($actor->userId !== null) {
			$followUps = $this->followUps->countsFor($actor);
			if ($followUps['overdue'] !== null) {
				$kpis[] = ['id' => 'overdueFollowUps', 'count' => $followUps['overdue']];
			}
			if ($followUps['mine'] > 0) {
				$kpis[] = ['id' => 'myFollowUps', 'count' => $followUps['mine'], 'overdue' => $followUps['mineOverdue']];
			}
		}

		return [
			'now' => $now,
			'kpis' => $kpis,
			'upcomingMeetings' => $this->view->meetings(array_slice($upcoming, 0, 30)),
			'attention' => $tasks,
			'myItems' => $this->view->itemSummaries(array_slice($myItems, 0, 5)),
			'myItemsTotal' => count($myItems),
			'recentDecisions' => $this->recentDecisions($actor, 5),
			'system' => $system,
		];
	}

	/**
	 * Upcoming meetings relevant to the actor (held meetings excluded), soonest first.
	 *
	 * @return list<Meeting>
	 */
	public function upcomingMeetings(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		return $this->scope($actor, $this->timeFactory->getTime())[0];
	}

	/**
	 * Tasks that need the actor's attention, most urgent first.
	 *
	 * @return list<array>
	 */
	public function tasks(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		$now = $this->timeFactory->getTime();
		$tasks = $this->collectTasks($actor, $now, $this->scope($actor, $now), $this->myItems($actor));
		if ($actor->has(Role::Admin)) {
			$this->systemStatus($tasks);
		}
		return $this->sortTasks($tasks);
	}

	/**
	 * The actor's own agenda items, most recently changed first.
	 *
	 * @return list<AgendaItem>
	 */
	public function myItems(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		return $actor->userId !== null ? $this->items->findByCreatorAndStatus($actor->userId, null, 100) : [];
	}

	/**
	 * Open meetings split into upcoming and held-but-not-completed, plus the
	 * committees the actor is a politician member of.
	 *
	 * @return array{0: list<Meeting>, 1: list<Meeting>, 2: list<int>}
	 */
	private function scope(Actor $actor, int $now): array {
		// Open meetings from the recent past to the horizon: upcoming ones are listed,
		// past ones that were never completed become tasks.
		$open = $this->meetings->findFiltered(null, [
			MeetingStatus::Planned->value,
			MeetingStatus::AgendaPreparation->value,
			MeetingStatus::AgendaPublished->value,
			MeetingStatus::InProgress->value,
		], $now - self::PROTOCOL_LOOKBACK_DAYS * self::DAY, $now + self::HORIZON_DAYS * self::DAY);
		$upcoming = array_values(array_filter($open, fn (Meeting $m) => !$this->isPast($m, $now)));
		$overdue = array_values(array_filter($open, fn (Meeting $m) => $this->isPast($m, $now)));

		// Politicians (without other duties) see the meetings of their own committees.
		$memberCommittees = $actor->userId !== null && $actor->has(Role::Politician) ? $this->members->committeeIdsForUser($actor->userId, LocalDate::fromTimestamp($now)) : [];
		if (!$actor->isSecretariat() && !$actor->has(Role::Caseworker) && $memberCommittees !== []) {
			$upcoming = array_values(array_filter($upcoming, static fn (Meeting $m) => in_array($m->getCommitteeId(), $memberCommittees, true)));
		}
		return [$upcoming, $overdue, $memberCommittees];
	}

	/**
	 * @param array{0: list<Meeting>, 1: list<Meeting>, 2: list<int>} $scope
	 * @param list<AgendaItem> $myItems
	 * @return array<string, array>
	 */
	private function collectTasks(Actor $actor, int $now, array $scope, array $myItems): array {
		[$upcoming, $overdue, $memberCommittees] = $scope;
		$policy = $this->auth->policy();
		$tasks = [];
		// Secretariat tasks only for the committees the actor is secretary of.
		$this->managedIds = $this->auth->managedCommitteeIds($actor);
		$ownUpcoming = array_values(array_filter($upcoming, fn (Meeting $m): bool => $this->manages($m->getCommitteeId())));
		if ($policy->canManageMeetings($actor)) {
			foreach (array_filter($overdue, fn (Meeting $m): bool => $this->manages($m->getCommitteeId())) as $meeting) {
				$this->addTask($tasks, 'meeting_not_completed:' . $meeting->getUuid(), 'meeting_not_completed', 'danger', $meeting, ['dueAt' => $meeting->getStartsAt()]);
			}
		}
		if ($policy->canPublishAgenda($actor)) {
			$this->sendOutTasks($tasks, $ownUpcoming, $now);
		}
		if ($policy->canReviewItem($actor)) {
			$this->approvalTasks($tasks);
		}
		if ($policy->canManageProtocol($actor) || $policy->canPublishPublicly($actor) || $policy->canJournalize($actor)) {
			$this->protocolTasks($tasks, $actor, $now);
		}
		$this->signatureTasks($tasks, $actor, $now);
		$this->ownItemTasks($tasks, $myItems, $now);
		if ($actor->has(Role::Politician) && $memberCommittees !== []) {
			$this->newAgendaTasks($tasks, $upcoming, $memberCommittees, $now);
		}
		return $tasks;
	}

	private function manages(int $committeeId): bool {
		return $this->managedIds === null || in_array($committeeId, $this->managedIds, true);
	}

	/**
	 * @param array<string, array> $tasks
	 * @return list<array>
	 */
	private function sortTasks(array $tasks): array {
		$tasks = array_values($tasks);
		usort($tasks, static fn (array $a, array $b) => [self::TONE_ORDER[$a['tone']], $a['dueAt'] ?? PHP_INT_MAX] <=> [self::TONE_ORDER[$b['tone']], $b['dueAt'] ?? PHP_INT_MAX]);
		return $tasks;
	}

	/** The meeting should be over: its end (or assumed end) has passed. */
	private function isPast(Meeting $meeting, int $now): bool {
		return ($meeting->getEndsAt() ?? $meeting->getStartsAt() + self::DEFAULT_DURATION) < $now;
	}

	/**
	 * @param array<string, array> $tasks
	 * @param array<string, mixed> $extra
	 */
	private function addTask(array &$tasks, string $key, string $kind, string $tone, ?Meeting $meeting, array $extra = []): void {
		if (isset($tasks[$key])) {
			return;
		}
		$tasks[$key] = array_merge([
			'id' => $key,
			'kind' => $kind,
			'tone' => $tone,
			'dueAt' => null,
			'meeting' => $meeting === null ? null : $this->meetingRef($meeting),
		], $extra);
	}

	private function meetingRef(Meeting $meeting): array {
		$view = $this->view->meeting($meeting);
		return [
			'id' => $view['id'],
			'title' => $view['title'],
			'committeeName' => $view['committee']['name'],
			'startsAt' => $view['startsAt'],
		];
	}

	/**
	 * Agendas that should be sent out (deadline before the meeting) and sent-out
	 * agendas with changes that have not been sent out yet.
	 *
	 * @param array<string, array> $tasks
	 * @param list<Meeting> $upcoming
	 */
	private function sendOutTasks(array &$tasks, array $upcoming, int $now): void {
		$days = $this->settings->getSendOutDeadlineDays();
		foreach ($upcoming as $meeting) {
			$status = MeetingStatus::from($meeting->getStatus());
			if ($status === MeetingStatus::AgendaPublished) {
				if ($this->agenda->hasUnpublishedChanges($meeting)) {
					$this->addTask($tasks, 'agenda_changed:' . $meeting->getUuid(), 'agenda_changed', 'warning', $meeting, ['dueAt' => $meeting->getStartsAt()]);
				}
				continue;
			}
			if (!$status->isOpenForSubmissions() || $days === 0) {
				continue;
			}
			$deadline = $meeting->getStartsAt() - $days * self::DAY;
			if ($deadline < $now) {
				$this->addTask($tasks, 'send_out:' . $meeting->getUuid(), 'send_out_overdue', 'danger', $meeting, ['dueAt' => $deadline]);
			} elseif ($deadline < $now + self::SOON_DAYS * self::DAY) {
				$this->addTask($tasks, 'send_out:' . $meeting->getUuid(), 'send_out_due', 'warning', $meeting, ['dueAt' => $deadline]);
			}
		}
	}

	/**
	 * Submitted items, one task per meeting.
	 *
	 * @param array<string, array> $tasks
	 */
	private function approvalTasks(array &$tasks): void {
		$byMeeting = [];
		foreach ($this->items->findByStatus(AgendaItemStatus::Submitted->value, 500) as $item) {
			$byMeeting[$item->getMeetingId()] = ($byMeeting[$item->getMeetingId()] ?? 0) + 1;
		}
		foreach ($this->meetings->findByIds(array_keys($byMeeting)) as $id => $meeting) {
			if (!$this->manages($meeting->getCommitteeId())) {
				continue;
			}
			$this->addTask($tasks, 'awaiting_approval:' . $meeting->getUuid(), 'items_awaiting_approval', 'info', $meeting, [
				'count' => $byMeeting[$id],
				'dueAt' => $meeting->getStartsAt(),
			]);
		}
	}

	/**
	 * Completed meetings whose protocol is missing or not approved, approved protocols
	 * that have not been made public, and failed journalizations.
	 *
	 * @param array<string, array> $tasks
	 */
	private function protocolTasks(array &$tasks, Actor $actor, int $now): void {
		$policy = $this->auth->policy();
		$completed = $this->meetings->findFiltered(null, [MeetingStatus::Completed->value], $now - self::PROTOCOL_LOOKBACK_DAYS * self::DAY, $now, 'DESC', 50);
		foreach ($completed as $meeting) {
			if (!$this->manages($meeting->getCommitteeId())) {
				continue;
			}
			$protocol = $this->protocols->findLatest($meeting->getId());
			$approved = $protocol !== null && $protocol->getStatus() === ProtocolStatus::Approved->value;
			if (!$approved && $policy->canManageProtocol($actor)) {
				$this->addTask($tasks, 'protocol:' . $meeting->getUuid(), 'protocol_not_approved', 'info', $meeting, [
					'protocolExists' => $protocol !== null,
					'dueAt' => $meeting->getStartsAt(),
				]);
			} elseif ($approved && $policy->canPublishPublicly($actor) && $this->publications->findActiveByMeeting($meeting->getId()) === null) {
				$this->addTask($tasks, 'publicize:' . $meeting->getUuid(), 'ready_to_publicize', 'success', $meeting, ['dueAt' => $meeting->getStartsAt()]);
			}
		}
		if ($policy->canJournalize($actor)) {
			$failed = [];
			foreach ($this->journalizations->findByStatus(JournalizationStatus::Failed->value, 100) as $journalization) {
				$failed[$journalization->getProtocolId()] = ($failed[$journalization->getProtocolId()] ?? 0) + 1;
			}
			foreach ($this->protocols->findByIds(array_keys($failed)) as $protocolId => $protocol) {
				$meeting = $this->meetings->findById($protocol->getMeetingId());
				if (!$this->manages($meeting->getCommitteeId())) {
					continue;
				}
				$this->addTask($tasks, 'journalization:' . $meeting->getUuid(), 'journalization_failed', 'danger', $meeting, ['count' => $failed[$protocolId]]);
			}
		}
	}

	/**
	 * Approved protocols of the user's committees that the user has not signed yet.
	 *
	 * @param array<string, array> $tasks
	 */
	private function signatureTasks(array &$tasks, Actor $actor, int $now): void {
		foreach ($this->signing->pendingFor($actor, $now - self::PROTOCOL_LOOKBACK_DAYS * self::DAY) as $pending) {
			$this->addTask($tasks, 'sign:' . $pending['meeting']->getUuid(), 'protocol_signature', 'warning', $pending['meeting'], [
				'version' => $pending['protocol']->getVersion(),
				'approvedAt' => $pending['protocol']->getApprovedAt(),
			]);
		}
	}

	/**
	 * The user's own drafts: items sent back by the secretariat, and drafts whose
	 * submission deadline is approaching or has passed.
	 *
	 * @param array<string, array> $tasks
	 * @param list<AgendaItem> $myItems
	 */
	private function ownItemTasks(array &$tasks, array $myItems, int $now): void {
		$drafts = array_values(array_filter($myItems, static fn (AgendaItem $i) => $i->getStatus() === AgendaItemStatus::Draft->value));
		if ($drafts === []) {
			return;
		}
		$days = $this->settings->getSubmissionDeadlineDays();
		$meetings = $this->meetings->findByIds(array_map(static fn (AgendaItem $i) => $i->getMeetingId(), $drafts));
		$summaries = $this->view->itemSummaries($drafts);
		foreach ($drafts as $index => $item) {
			$meeting = $meetings[$item->getMeetingId()];
			if (!MeetingStatus::from($meeting->getStatus())->isOpenForSubmissions() && $item->getRejectionReason() === null) {
				continue;
			}
			$extra = ['item' => ['id' => $summaries[$index]['id'], 'title' => $summaries[$index]['title']]];
			if ($item->getRejectionReason() !== null && $item->getRejectionReason() !== '') {
				$this->addTask($tasks, 'returned:' . $item->getUuid(), 'item_returned', 'danger', $meeting, $extra + ['reason' => $item->getRejectionReason()]);
				continue;
			}
			if ($days === 0) {
				continue;
			}
			$deadline = $meeting->getStartsAt() - $days * self::DAY;
			if ($deadline < $now) {
				$this->addTask($tasks, 'submit:' . $item->getUuid(), 'submission_overdue', 'danger', $meeting, $extra + ['dueAt' => $deadline]);
			} elseif ($deadline < $now + self::SOON_DAYS * self::DAY) {
				$this->addTask($tasks, 'submit:' . $item->getUuid(), 'submission_due', 'warning', $meeting, $extra + ['dueAt' => $deadline]);
			}
		}
	}

	/**
	 * New and changed agendas for the committees the politician is a member of.
	 *
	 * @param array<string, array> $tasks
	 * @param list<Meeting> $upcoming
	 * @param list<int> $memberCommittees
	 */
	private function newAgendaTasks(array &$tasks, array $upcoming, array $memberCommittees, int $now): void {
		foreach ($upcoming as $meeting) {
			if (!in_array($meeting->getCommitteeId(), $memberCommittees, true)
				|| !MeetingStatus::from($meeting->getStatus())->isAgendaPublished()) {
				continue;
			}
			$latest = $this->snapshots->findLatest($meeting->getId());
			if ($latest === null || $latest->getCreatedAt() < $now - self::NEW_AGENDA_DAYS * self::DAY) {
				continue;
			}
			$this->addTask($tasks, 'new_agenda:' . $meeting->getUuid(), $latest->getVersion() > 1 ? 'agenda_updated' : 'agenda_new', 'info', $meeting, [
				'version' => $latest->getVersion(),
				'dueAt' => $meeting->getStartsAt(),
			]);
		}
	}

	/**
	 * Integration status for administrators; problems also become tasks.
	 *
	 * @param array<string, array> $tasks
	 */
	private function systemStatus(array &$tasks): array {
		$configured = $this->adapterFactory->configured();
		$available = $configured !== OpenCaseAdapterFactory::ADAPTER_OPENCASE || $this->adapterFactory->isOpenCaseAvailable();
		if (!$available) {
			$this->addTask($tasks, 'opencase_unavailable', 'opencase_unavailable', 'danger', null);
		}
		$failed = count($this->journalizations->findByStatus(JournalizationStatus::Failed->value, 100));
		return [
			'openCaseAdapter' => $this->openCase->getName(),
			'openCaseSimulated' => $this->openCase->isSimulated(),
			'openCaseAvailable' => $available,
			'openCaseVersion' => $this->adapterFactory->openCaseVersion(),
			'failedJournalizations' => $failed,
		];
	}

	private function recentDecisions(Actor $actor, int $limit): array {
		$result = [];
		foreach ($this->decisions->findRecent(25) as $decision) {
			if (count($result) >= $limit) {
				break;
			}
			$treatment = $this->treatments->findById($decision->getTreatmentId());
			$item = $this->items->findById($treatment->getAgendaItemId());
			$meeting = $this->meetings->findById($item->getMeetingId());
			if (!$this->itemService->canRead($actor, $item, MeetingStatus::from($meeting->getStatus()))) {
				continue;
			}
			$type = DecisionType::from($decision->getDecisionType());
			$result[] = [
				'itemId' => $item->getUuid(),
				'itemTitle' => $item->getTitle(),
				'meeting' => $this->meetingRef($meeting),
				'decision' => ['type' => $type->value, 'label' => $type->label(), 'decidedAt' => $decision->getDecidedAt()],
			];
		}
		return $result;
	}
}
