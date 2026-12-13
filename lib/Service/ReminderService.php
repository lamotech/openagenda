<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\FollowUpMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\ProtocolMapper;
use OCA\OpenAgenda\Db\ProtocolSignatureMapper;
use OCA\OpenAgenda\Db\ReminderLogMapper;
use OCA\OpenAgenda\Domain\ContentHasher;
use OCA\OpenAgenda\Domain\Enum\AgendaItemStatus;
use OCA\OpenAgenda\Domain\Enum\FollowUpStatus;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use Psr\Log\LoggerInterface;

/**
 * Sends reminders as Nextcloud notifications (and so, depending on the user's
 * settings, as push and e-mail through the notifications app). Run by
 * ReminderJob every hour; every reminder is sent once (ReminderLogMapper).
 *
 *  - meeting:    committee members, `meetingDays` before a meeting whose agenda is out
 *  - submission: authors of drafts, `deadlineDays` before the submission deadline
 *  - send_out:   the secretariat, `deadlineDays` before the send-out deadline
 *  - signature:  committee members who have not signed, `signatureDays` after approval
 *  - follow_up:  the responsible user, `deadlineDays` before the due date and once when overdue
 *
 * A reminder about a changed date (meeting moved, new due date) is sent again.
 * Content rule as for other notifications: meeting reminders carry no item content.
 */
class ReminderService {
	public const KIND_MEETING = 'meeting';
	public const KIND_SUBMISSION = 'submission';
	public const KIND_SEND_OUT = 'send_out';
	public const KIND_SIGNATURE = 'signature';
	public const KIND_FOLLOW_UP = 'follow_up';

	private const DAY = 86400;
	/** Protocols approved longer ago than this are not reminded about. */
	private const SIGNATURE_LOOKBACK_DAYS = 30;
	/** Overdue follow-ups are reminded about only if they became overdue recently. */
	private const OVERDUE_LOOKBACK_DAYS = 7;
	/** The log only has to outlive the windows above. */
	private const LOG_RETENTION_DAYS = 400;

	public function __construct(
		private MeetingMapper $meetings,
		private AgendaItemMapper $items,
		private CommitteeMemberMapper $members,
		private ProtocolMapper $protocols,
		private ProtocolSignatureMapper $signatures,
		private FollowUpMapper $followUps,
		private ReminderLogMapper $log,
		private NotificationService $notifications,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param list<int>|null $committeeIds only these committees (tests, occ --committee); null = all
	 * @return array<string, int> number of reminders sent per kind
	 */
	public function run(int $now, ?array $committeeIds = null): array {
		$days = $this->settings->getReminderDays();
		$sent = array_fill_keys([self::KIND_MEETING, self::KIND_SUBMISSION, self::KIND_SEND_OUT, self::KIND_SIGNATURE, self::KIND_FOLLOW_UP], 0);
		$steps = [
			self::KIND_MEETING => fn (): int => $days['meetingDays'] > 0 ? $this->meetingReminders($now, $days['meetingDays'], $committeeIds) : 0,
			self::KIND_SUBMISSION => fn (): int => $days['deadlineDays'] > 0 ? $this->submissionReminders($now, $days['deadlineDays'], $committeeIds) : 0,
			self::KIND_SEND_OUT => fn (): int => $days['deadlineDays'] > 0 ? $this->sendOutReminders($now, $days['deadlineDays'], $committeeIds) : 0,
			self::KIND_SIGNATURE => fn (): int => $days['signatureDays'] > 0 ? $this->signatureReminders($now, $days['signatureDays'], $committeeIds) : 0,
			self::KIND_FOLLOW_UP => fn (): int => $days['deadlineDays'] > 0 ? $this->followUpReminders($now, $days['deadlineDays'], $committeeIds) : 0,
		];
		foreach ($steps as $kind => $step) {
			// One failing kind must not stop the others.
			try {
				$sent[$kind] = $step();
			} catch (\Throwable $e) {
				$this->logger->error('OpenAgenda: sending "' . $kind . '" reminders failed', ['exception' => $e]);
			}
		}
		if ($committeeIds === null) {
			$this->log->purgeBefore($now - self::LOG_RETENTION_DAYS * self::DAY);
		}
		return $sent;
	}

	/**
	 * Meetings with the agenda sent out that start within the next $days days.
	 *
	 * @param list<int>|null $committeeIds
	 */
	private function meetingReminders(int $now, int $days, ?array $committeeIds): int {
		$count = 0;
		foreach ($this->meetingsIn([MeetingStatus::AgendaPublished], $now, $now + $days * self::DAY, $committeeIds) as $meeting) {
			$params = $this->notifications->meetingParameters($meeting);
			foreach ($this->memberIds($meeting) as $userId) {
				$count += $this->send(self::KIND_MEETING, NotificationService::SUBJECT_REMINDER_MEETING, 'meeting', $meeting->getUuid(), (string)$meeting->getStartsAt(), $userId, $now, $params);
			}
		}
		return $count;
	}

	/**
	 * Drafts on meetings whose submission deadline is within the next $days days.
	 *
	 * @param list<int>|null $committeeIds
	 */
	private function submissionReminders(int $now, int $days, ?array $committeeIds): int {
		$deadlineDays = $this->settings->getSubmissionDeadlineDays();
		if ($deadlineDays === 0) {
			return 0;
		}
		$count = 0;
		$open = [MeetingStatus::Planned, MeetingStatus::AgendaPreparation];
		foreach ($this->meetingsIn($open, $now + $deadlineDays * self::DAY, $now + ($deadlineDays + $days) * self::DAY, $committeeIds) as $meeting) {
			$deadline = (int)$meeting->getStartsAt() - $deadlineDays * self::DAY;
			foreach ($this->items->findByMeeting($meeting->getId()) as $item) {
				$author = $item->getCreatedBy();
				if ($item->getStatus() !== AgendaItemStatus::Draft->value || $author === null || $author === '') {
					continue;
				}
				$params = $this->notifications->meetingParameters($meeting) + ['itemUuid' => $item->getUuid(), 'itemTitle' => $item->getTitle(), 'deadline' => $deadline];
				$count += $this->send(self::KIND_SUBMISSION, NotificationService::SUBJECT_REMINDER_SUBMISSION, 'agenda_item', $item->getUuid(), (string)$deadline, $author, $now, $params);
			}
		}
		return $count;
	}

	/**
	 * Agendas not sent out yet whose send-out deadline is within the next $days days.
	 *
	 * @param list<int>|null $committeeIds
	 */
	private function sendOutReminders(int $now, int $days, ?array $committeeIds): int {
		$deadlineDays = $this->settings->getSendOutDeadlineDays();
		if ($deadlineDays === 0) {
			return 0;
		}
		$open = [MeetingStatus::Planned, MeetingStatus::AgendaPreparation];
		$meetings = $this->meetingsIn($open, $now + $deadlineDays * self::DAY, $now + ($deadlineDays + $days) * self::DAY, $committeeIds);
		if ($meetings === []) {
			return 0;
		}
		$count = 0;
		foreach ($meetings as $meeting) {
			$secretariat = $this->notifications->secretariatUserIds($meeting->getCommitteeId());
			$deadline = (int)$meeting->getStartsAt() - $deadlineDays * self::DAY;
			$params = $this->notifications->meetingParameters($meeting) + ['deadline' => $deadline];
			foreach ($secretariat as $userId) {
				$count += $this->send(self::KIND_SEND_OUT, NotificationService::SUBJECT_REMINDER_SEND_OUT, 'meeting', $meeting->getUuid(), (string)$deadline, $userId, $now, $params);
			}
		}
		return $count;
	}

	/**
	 * Members who have not signed the latest approved protocol $days days after approval.
	 *
	 * @param list<int>|null $committeeIds
	 */
	private function signatureReminders(int $now, int $days, ?array $committeeIds): int {
		$count = 0;
		// Completed meetings may have a start time in the future (completed early), so no upper bound.
		$completed = $this->meetingsIn([MeetingStatus::Completed], $now - self::LOG_RETENTION_DAYS * self::DAY, null, $committeeIds);
		foreach ($completed as $meeting) {
			$protocol = $this->protocols->findLatestApproved($meeting->getId());
			$approvedAt = $protocol?->getApprovedAt();
			if ($protocol === null || $approvedAt === null
				|| $approvedAt > $now - $days * self::DAY
				|| $approvedAt < $now - self::SIGNATURE_LOOKBACK_DAYS * self::DAY
				|| !ContentHasher::verify($protocol->getContentArray(), $protocol->getContentHash())) {
				continue;
			}
			$params = $this->notifications->meetingParameters($meeting) + ['version' => $protocol->getVersion()];
			foreach ($this->memberIds($meeting) as $userId) {
				if ($this->signatures->findForUser($protocol->getId(), $userId) !== null) {
					continue;
				}
				$count += $this->send(self::KIND_SIGNATURE, NotificationService::SUBJECT_REMINDER_SIGNATURE, 'meeting', $meeting->getUuid(), $protocol->getUuid(), $userId, $now, $params);
			}
		}
		return $count;
	}

	/**
	 * Active follow-ups due within $days days, and once more when overdue.
	 *
	 * @param list<int>|null $committeeIds
	 */
	private function followUpReminders(int $now, int $days, ?array $committeeIds): int {
		$tz = new \DateTimeZone('Europe/Copenhagen');
		$today = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
		$todayDate = $today->format('Y-m-d');
		$dueBefore = $today->add(new \DateInterval('P' . ($days + 1) . 'D'))->format('Y-m-d');
		$overdueFrom = $today->sub(new \DateInterval('P' . self::OVERDUE_LOOKBACK_DAYS . 'D'))->format('Y-m-d');
		$active = array_map(static fn (FollowUpStatus $s): string => $s->value, [FollowUpStatus::Open, FollowUpStatus::InProgress]);
		$count = 0;
		foreach ($this->followUps->findFiltered($active, null, $dueBefore) as $followUp) {
			$due = (string)$followUp->getDueDate();
			$responsible = $followUp->getResponsibleUserId();
			if ($responsible === null || $responsible === '' || $due < $overdueFrom) {
				continue;
			}
			$item = $this->items->findById($followUp->getAgendaItemId());
			$meeting = $this->meetings->findById($item->getMeetingId());
			if ($committeeIds !== null && !in_array($meeting->getCommitteeId(), $committeeIds, true)) {
				continue;
			}
			$overdue = $due < $todayDate;
			$params = $this->notifications->meetingParameters($meeting) + [
				'itemUuid' => $item->getUuid(),
				'itemTitle' => $item->getTitle(),
				'followUpUuid' => $followUp->getUuid(),
				'overdue' => $overdue,
			];
			$stage = $due . ($overdue ? ':overdue' : ':due');
			$count += $this->send(self::KIND_FOLLOW_UP, NotificationService::SUBJECT_REMINDER_FOLLOW_UP, 'follow_up', $followUp->getUuid(), $stage, $responsible, $now, $params);
		}
		return $count;
	}

	/**
	 * @param list<MeetingStatus> $statuses
	 * @param list<int>|null $committeeIds
	 * @return list<Meeting>
	 */
	private function meetingsIn(array $statuses, ?int $from, ?int $to, ?array $committeeIds): array {
		$values = array_map(static fn (MeetingStatus $s): string => $s->value, $statuses);
		if ($committeeIds === null) {
			return $this->meetings->findFiltered(null, $values, $from, $to, 'ASC', 1000);
		}
		$result = [];
		foreach ($committeeIds as $committeeId) {
			array_push($result, ...$this->meetings->findFiltered($committeeId, $values, $from, $to, 'ASC', 1000));
		}
		return $result;
	}

	/** @return list<string> */
	private function memberIds(Meeting $meeting): array {
		return array_values(array_unique(array_map(static fn ($m): string => (string)$m->getUserId(), $this->members->findActiveOn($meeting->getCommitteeId(), $meeting->localDate()))));
	}

	/** @return int 1 if sent, 0 if it had been sent before */
	private function send(string $kind, string $subject, string $objectType, string $objectUuid, string $stage, string $userId, int $now, array $params): int {
		if (!$this->log->claim($kind, $objectUuid, $stage, $userId, $now)) {
			return 0;
		}
		$this->notifications->remind($subject, $userId, $objectType, $objectUuid, $params);
		return 1;
	}
}
