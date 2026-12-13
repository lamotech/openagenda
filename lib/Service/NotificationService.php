<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\BackgroundJob\SendMeetingMailJob;
use OCA\OpenAgenda\Db\AgendaItem;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Role;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;

/**
 * Notifications to the people affected by a change: Nextcloud notifications
 * (bell icon, push, the notifications app's e-mail digest) and, if enabled in
 * the settings, a direct e-mail with a calendar attachment to committee members.
 *
 * Notifications are a side effect: they are sent after the use case has been
 * committed, and a failure is logged but never undoes or blocks the use case.
 *
 * Content rule: notifications about meetings carry no agenda item content.
 * Notifications about an item go only to its author (who may read it) or to
 * the secretariat.
 */
class NotificationService {
	public const SUBJECT_AGENDA_PUBLISHED = 'agenda_published';
	public const SUBJECT_MEETING_CHANGED = 'meeting_changed';
	public const SUBJECT_PROTOCOL_APPROVED = 'protocol_approved';
	public const SUBJECT_ITEM_SUBMITTED = 'item_submitted';
	public const SUBJECT_ITEM_APPROVED = 'item_approved';
	public const SUBJECT_ITEM_REJECTED = 'item_rejected';
	public const SUBJECT_DECISION_REGISTERED = 'decision_registered';
	public const SUBJECT_FOLLOW_UP_ASSIGNED = 'follow_up_assigned';
	// Reminders (ReminderService). The notifier drops them once they are no longer relevant.
	public const SUBJECT_REMINDER_MEETING = 'reminder_meeting';
	public const SUBJECT_REMINDER_SUBMISSION = 'reminder_submission';
	public const SUBJECT_REMINDER_SEND_OUT = 'reminder_send_out';
	public const SUBJECT_REMINDER_SIGNATURE = 'reminder_signature';
	public const SUBJECT_REMINDER_FOLLOW_UP = 'reminder_follow_up';

	/** Changes of these meeting fields are announced once the agenda is out. */
	public const ANNOUNCED_MEETING_FIELDS = ['startsAt', 'endsAt', 'location'];

	public function __construct(
		private IManager $manager,
		private CommitteeMapper $committees,
		private CommitteeMemberMapper $members,
		private IGroupManager $groupManager,
		private SettingsService $settings,
		private IJobList $jobList,
		private ITimeFactory $timeFactory,
		private LoggerInterface $logger,
		private AuthorizationService $auth,
	) {
	}

	/** Agenda sent out (version 1) or corrected (version > 1): committee members. */
	public function agendaPublished(Actor $actor, Meeting $meeting, int $version): void {
		$this->safely(function () use ($actor, $meeting, $version): void {
			// Only the latest version is relevant; older agenda notifications are removed.
			$this->dismiss(self::SUBJECT_AGENDA_PUBLISHED, 'meeting', $meeting->getUuid());
			$this->dismiss(self::SUBJECT_MEETING_CHANGED, 'meeting', $meeting->getUuid());
			$this->dismiss(self::SUBJECT_REMINDER_SEND_OUT, 'meeting', $meeting->getUuid());
			$recipients = $this->committeeMembers($meeting, $actor);
			$this->notifyAll($recipients, self::SUBJECT_AGENDA_PUBLISHED, 'meeting', $meeting->getUuid(), $this->meetingParams($meeting) + ['version' => $version]);
			$this->queueMail(self::SUBJECT_AGENDA_PUBLISHED, $meeting, $recipients, $actor, $version);
		});
	}

	/**
	 * Time or place changed after the agenda was sent out: committee members.
	 *
	 * @param list<string> $changedFields entity field names
	 */
	public function meetingChanged(Actor $actor, Meeting $meeting, array $changedFields): void {
		$announced = array_values(array_intersect(self::ANNOUNCED_MEETING_FIELDS, $changedFields));
		$status = MeetingStatus::from($meeting->getStatus());
		if ($announced === [] || !$status->isAgendaPublished() || $status === MeetingStatus::Completed) {
			return;
		}
		$this->safely(function () use ($actor, $meeting, $announced): void {
			$this->dismiss(self::SUBJECT_MEETING_CHANGED, 'meeting', $meeting->getUuid());
			$recipients = $this->committeeMembers($meeting, $actor);
			$this->notifyAll($recipients, self::SUBJECT_MEETING_CHANGED, 'meeting', $meeting->getUuid(), $this->meetingParams($meeting) + ['fields' => $announced]);
			$this->queueMail(self::SUBJECT_MEETING_CHANGED, $meeting, $recipients, $actor, null);
		});
	}

	/** Decision protocol approved: committee members. */
	public function protocolApproved(Actor $actor, Meeting $meeting, int $version): void {
		$this->safely(function () use ($actor, $meeting, $version): void {
			$recipients = $this->committeeMembers($meeting, $actor);
			$this->notifyAll($recipients, self::SUBJECT_PROTOCOL_APPROVED, 'meeting', $meeting->getUuid(), $this->meetingParams($meeting) + ['version' => $version]);
			$this->queueMail(self::SUBJECT_PROTOCOL_APPROVED, $meeting, $recipients, $actor, $version);
		});
	}

	/** The user has signed the protocol: their "approved" notification is done. */
	public function protocolSigned(string $userId, Meeting $meeting): void {
		$this->safely(function () use ($userId, $meeting): void {
			foreach ([self::SUBJECT_PROTOCOL_APPROVED, self::SUBJECT_REMINDER_SIGNATURE] as $subject) {
				$notification = $this->manager->createNotification();
				$notification->setApp(Application::APP_ID)
					->setUser($userId)
					->setObject('meeting', $meeting->getUuid())
					->setSubject($subject);
				$this->manager->markProcessed($notification);
			}
		});
	}

	/** Item submitted for approval: the secretariat. */
	public function itemSubmitted(Actor $actor, AgendaItem $item, Meeting $meeting): void {
		$this->safely(function () use ($actor, $item, $meeting): void {
			$this->dismiss(self::SUBJECT_REMINDER_SUBMISSION, 'agenda_item', $item->getUuid());
			$recipients = array_values(array_filter($this->secretariatUserIds($meeting->getCommitteeId()), static fn (string $uid): bool => $uid !== $actor->userId));
			$this->notifyAll($recipients, self::SUBJECT_ITEM_SUBMITTED, 'agenda_item', $item->getUuid(), $this->itemParams($item, $meeting));
		});
	}

	public function itemApproved(Actor $actor, AgendaItem $item, Meeting $meeting): void {
		$this->safely(function () use ($actor, $item, $meeting): void {
			$this->dismiss(self::SUBJECT_ITEM_SUBMITTED, 'agenda_item', $item->getUuid());
			$this->dismiss(self::SUBJECT_ITEM_REJECTED, 'agenda_item', $item->getUuid());
			$this->notifyAuthor($actor, $item, self::SUBJECT_ITEM_APPROVED, $this->itemParams($item, $meeting));
		});
	}

	public function itemRejected(Actor $actor, AgendaItem $item, Meeting $meeting): void {
		$this->safely(function () use ($actor, $item, $meeting): void {
			$this->dismiss(self::SUBJECT_ITEM_SUBMITTED, 'agenda_item', $item->getUuid());
			$this->dismiss(self::SUBJECT_ITEM_APPROVED, 'agenda_item', $item->getUuid());
			// The reason is not repeated in the notification; it is shown on the item.
			$this->notifyAuthor($actor, $item, self::SUBJECT_ITEM_REJECTED, $this->itemParams($item, $meeting));
		});
	}

	public function decisionRegistered(Actor $actor, AgendaItem $item, Meeting $meeting, string $decisionType): void {
		$this->safely(function () use ($actor, $item, $meeting, $decisionType): void {
			$this->dismiss(self::SUBJECT_DECISION_REGISTERED, 'agenda_item', $item->getUuid());
			$this->notifyAuthor($actor, $item, self::SUBJECT_DECISION_REGISTERED, $this->itemParams($item, $meeting) + ['decisionType' => $decisionType]);
		});
	}

	/** The responsible user of a follow-up (not when they assigned it to themselves). */
	public function followUpAssigned(Actor $actor, \OCA\OpenAgenda\Db\FollowUp $followUp, AgendaItem $item, Meeting $meeting): void {
		$this->safely(function () use ($actor, $followUp, $item, $meeting): void {
			$this->dismiss(self::SUBJECT_FOLLOW_UP_ASSIGNED, 'follow_up', $followUp->getUuid());
			$responsible = $followUp->getResponsibleUserId();
			if ($responsible !== null && $responsible !== $actor->userId) {
				$this->notifyAll([$responsible], self::SUBJECT_FOLLOW_UP_ASSIGNED, 'follow_up', $followUp->getUuid(),
					$this->itemParams($item, $meeting) + ['followUpUuid' => $followUp->getUuid()]);
			}
		});
	}

	public function followUpDeleted(string $followUpUuid): void {
		$this->safely(function () use ($followUpUuid): void {
			$this->dismiss(self::SUBJECT_FOLLOW_UP_ASSIGNED, 'follow_up', $followUpUuid);
			$this->dismiss(self::SUBJECT_REMINDER_FOLLOW_UP, 'follow_up', $followUpUuid);
		});
	}

	/**
	 * A reminder to one user (ReminderService). Replaces an older reminder of the same
	 * kind about the same object for that user.
	 */
	public function remind(string $subject, string $userId, string $objectType, string $objectId, array $params): void {
		$this->safely(function () use ($subject, $userId, $objectType, $objectId, $params): void {
			$old = $this->manager->createNotification();
			$old->setApp(Application::APP_ID)->setUser($userId)->setObject($objectType, $objectId)->setSubject($subject);
			$this->manager->markProcessed($old);
			$this->notifyAll([$userId], $subject, $objectType, $objectId, $params);
		});
	}

	/**
	 * Members of the secretariat and administrator groups; with a committee, only
	 * those with secretariat privileges in it (the committee's own secretariat).
	 *
	 * @return list<string>
	 */
	public function secretariatUserIds(?int $committeeId = null): array {
		$uids = [];
		foreach ([Role::Secretary, Role::Admin] as $role) {
			$group = $this->groupManager->get($this->settings->getGroupForRole($role));
			foreach ($group?->getUsers() ?? [] as $user) {
				$uids[$user->getUID()] = true;
			}
		}
		$uids = array_map('strval', array_keys($uids));
		if ($committeeId === null) {
			return $uids;
		}
		return array_values(array_filter($uids, fn (string $uid): bool => $this->auth->managesCommittee($this->auth->actorFor($uid), $committeeId)));
	}

	/** @return array{meetingUuid: string, meetingTitle: string, committee: string, startsAt: int} */
	public function meetingParameters(Meeting $meeting): array {
		return $this->meetingParams($meeting);
	}

	/** Remove all notifications about a deleted item. */
	public function itemDeleted(string $itemUuid): void {
		$this->safely(function () use ($itemUuid): void {
			foreach ([self::SUBJECT_ITEM_SUBMITTED, self::SUBJECT_ITEM_APPROVED, self::SUBJECT_ITEM_REJECTED, self::SUBJECT_DECISION_REGISTERED, self::SUBJECT_REMINDER_SUBMISSION] as $subject) {
				$this->dismiss($subject, 'agenda_item', $itemUuid);
			}
		});
	}

	/** @return list<string> */
	private function committeeMembers(Meeting $meeting, Actor $actor): array {
		$uids = [];
		foreach ($this->members->findActiveOn($meeting->getCommitteeId(), $meeting->localDate()) as $member) {
			if ($member->getUserId() !== $actor->userId) {
				$uids[$member->getUserId()] = true;
			}
		}
		return array_map('strval', array_keys($uids));
	}

	private function meetingParams(Meeting $meeting): array {
		return [
			'meetingUuid' => $meeting->getUuid(),
			'meetingTitle' => $meeting->getTitle(),
			'committee' => $this->committees->findById($meeting->getCommitteeId())->getName(),
			'startsAt' => (int)$meeting->getStartsAt(),
		];
	}

	private function itemParams(AgendaItem $item, Meeting $meeting): array {
		return $this->meetingParams($meeting) + [
			'itemUuid' => $item->getUuid(),
			'itemTitle' => $item->getTitle(),
		];
	}

	private function notifyAuthor(Actor $actor, AgendaItem $item, string $subject, array $params): void {
		$author = $item->getCreatedBy();
		if ($author !== null && $author !== '' && $author !== $actor->userId) {
			$this->notifyAll([$author], $subject, 'agenda_item', $item->getUuid(), $params);
		}
	}

	/** @param list<string> $userIds */
	private function notifyAll(array $userIds, string $subject, string $objectType, string $objectId, array $params): void {
		if ($userIds === []) {
			return;
		}
		$deferred = $this->manager->defer();
		try {
			foreach ($userIds as $userId) {
				$notification = $this->manager->createNotification();
				$notification->setApp(Application::APP_ID)
					->setUser($userId)
					->setDateTime(new \DateTime('@' . $this->timeFactory->getTime()))
					->setObject($objectType, $objectId)
					->setSubject($subject, $params);
				$this->manager->notify($notification);
			}
		} finally {
			if ($deferred) {
				$this->manager->flush();
			}
		}
	}

	/** Mark notifications as processed for all users (they disappear). */
	private function dismiss(string $subject, string $objectType, string $objectId): void {
		$notification = $this->manager->createNotification();
		$notification->setApp(Application::APP_ID)
			->setObject($objectType, $objectId)
			->setSubject($subject);
		$this->manager->markProcessed($notification);
	}

	/**
	 * Queue the e-mail. The job resolves the committee members again when it runs
	 * (job arguments are size limited), excluding the user who made the change.
	 *
	 * @param list<string> $recipients
	 */
	private function queueMail(string $kind, Meeting $meeting, array $recipients, Actor $actor, ?int $version): void {
		if ($recipients === [] || !$this->settings->isEmailNotificationEnabled()) {
			return;
		}
		$this->jobList->add(SendMeetingMailJob::class, [
			'kind' => $kind,
			'meetingUuid' => $meeting->getUuid(),
			'version' => $version,
			'exclude' => $actor->userId,
			'queuedAt' => $this->timeFactory->getTime(),
		]);
	}

	private function safely(callable $fn): void {
		try {
			$fn();
		} catch (\Throwable $e) {
			$this->logger->warning('OpenAgenda: notification could not be sent', ['exception' => $e]);
		}
	}
}
