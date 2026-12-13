<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Notification;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Enum\AgendaItemStatus;
use OCA\OpenAgenda\Domain\Enum\DecisionType;
use OCA\OpenAgenda\Domain\Enum\FollowUpStatus;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Service\NotificationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Renders OpenAgenda notifications in the recipient's language. Notifications
 * about deleted meetings or items are dropped. Meeting time and place are read
 * live, so a notification never shows outdated details. Reminders that are
 * no longer relevant (meeting started, item submitted, follow-up done …) are
 * dropped as well.
 */
class Notifier implements INotifier {
	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $url,
		private IDateTimeFormatter $dateFormatter,
		private MeetingMapper $meetings,
		private AgendaItemMapper $items,
		private \OCA\OpenAgenda\Db\FollowUpMapper $followUps,
		private ITimeFactory $timeFactory,
	) {
	}

	public function getID(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('Open Agenda');
	}

	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$p = $notification->getSubjectParameters();
		$meeting = $this->liveMeeting((string)($p['meetingUuid'] ?? ''));
		$where = ($p['committee'] ?? '') . ' – ' . $meeting->getTitle();
		$when = $this->when($meeting, $l);

		switch ($notification->getSubject()) {
			case NotificationService::SUBJECT_AGENDA_PUBLISHED:
				$version = (int)($p['version'] ?? 1);
				$notification->setParsedSubject($version > 1
					? $l->t('Corrected agenda (version %1$s): %2$s', [$version, $where])
					: $l->t('Agenda published: %s', [$where]));
				$notification->setParsedMessage($when);
				$notification->setLink($this->link('meetings/' . $meeting->getUuid() . '#tab-agenda'));
				break;
			case NotificationService::SUBJECT_MEETING_CHANGED:
				$notification->setParsedSubject($l->t('Meeting time or place changed: %s', [$where]));
				$notification->setParsedMessage($when);
				$notification->setLink($this->link('meetings/' . $meeting->getUuid()));
				break;
			case NotificationService::SUBJECT_PROTOCOL_APPROVED:
				$notification->setParsedSubject($l->t('Decision protocol approved: %s', [$where]));
				$notification->setParsedMessage($l->t('%s. Ready for your signature.', [$when]));
				$notification->setLink($this->link('meetings/' . $meeting->getUuid() . '#tab-protocol'));
				break;
			case NotificationService::SUBJECT_ITEM_SUBMITTED:
			case NotificationService::SUBJECT_ITEM_APPROVED:
			case NotificationService::SUBJECT_ITEM_REJECTED:
			case NotificationService::SUBJECT_DECISION_REGISTERED:
				$item = $this->liveItem((string)($p['itemUuid'] ?? ''));
				$title = $item->getTitle();
				$notification->setParsedSubject(match ($notification->getSubject()) {
					NotificationService::SUBJECT_ITEM_SUBMITTED => $l->t('Item submitted for approval: %s', [$title]),
					NotificationService::SUBJECT_ITEM_APPROVED => $l->t('Your item has been approved: %s', [$title]),
					NotificationService::SUBJECT_ITEM_REJECTED => $l->t('Your item has been returned for correction: %s', [$title]),
					default => $l->t('Decision on your item: %1$s – %2$s', [$title, $this->decisionLabel((string)($p['decisionType'] ?? ''), $l)]),
				});
				$notification->setParsedMessage($notification->getSubject() === NotificationService::SUBJECT_ITEM_REJECTED
					? $where . "\n" . $l->t('The reason is shown on the item.')
					: $where);
				$notification->setLink($this->link('items/' . $item->getUuid()));
				break;
			case NotificationService::SUBJECT_FOLLOW_UP_ASSIGNED:
				$followUp = $this->liveFollowUp((string)($p['followUpUuid'] ?? ''));
				$due = $followUp->getDueDate();
				$notification->setParsedSubject($l->t('Follow-up assigned to you: %s', [$followUp->getTitle()]));
				$notification->setParsedMessage($due === null
					? $l->t('Decision on: %s', [(string)($p['itemTitle'] ?? '')])
					: $l->t('Decision on: %1$s. Due: %2$s', [(string)($p['itemTitle'] ?? ''), $this->dateFormatter->formatDate(strtotime($due . 'T12:00:00Z'), 'long', null, $l)]));
				$notification->setLink($this->link('follow-ups'));
				break;
			case NotificationService::SUBJECT_REMINDER_MEETING:
				if ((int)$meeting->getStartsAt() < $this->timeFactory->getTime() || $meeting->getStatus() !== MeetingStatus::AgendaPublished->value) {
					throw new AlreadyProcessedException();
				}
				$notification->setParsedSubject($l->t('Reminder: meeting %s', [$where]));
				$notification->setParsedMessage($when);
				$notification->setLink($this->link('meetings/' . $meeting->getUuid() . '#tab-agenda'));
				break;
			case NotificationService::SUBJECT_REMINDER_SUBMISSION:
				$item = $this->liveItem((string)($p['itemUuid'] ?? ''));
				if ($item->getStatus() !== AgendaItemStatus::Draft->value || !MeetingStatus::from($meeting->getStatus())->isOpenForSubmissions()) {
					throw new AlreadyProcessedException();
				}
				$notification->setParsedSubject($l->t('Submit your item by %1$s: %2$s', [$this->date((int)($p['deadline'] ?? 0), $l), $item->getTitle()]));
				$notification->setParsedMessage($l->t('For the meeting %1$s (%2$s)', [$where, $when]));
				$notification->setLink($this->link('items/' . $item->getUuid()));
				break;
			case NotificationService::SUBJECT_REMINDER_SEND_OUT:
				if (!MeetingStatus::from($meeting->getStatus())->isOpenForSubmissions()) {
					throw new AlreadyProcessedException();
				}
				$notification->setParsedSubject($l->t('Send out the agenda by %1$s: %2$s', [$this->date((int)($p['deadline'] ?? 0), $l), $where]));
				$notification->setParsedMessage($when);
				$notification->setLink($this->link('meetings/' . $meeting->getUuid() . '#tab-agenda'));
				break;
			case NotificationService::SUBJECT_REMINDER_SIGNATURE:
				$notification->setParsedSubject($l->t('Reminder: sign the decision protocol: %s', [$where]));
				$notification->setParsedMessage($l->t('Version %1$s. Meeting: %2$s', [(string)($p['version'] ?? 1), $when]));
				$notification->setLink($this->link('meetings/' . $meeting->getUuid() . '#tab-protocol'));
				break;
			case NotificationService::SUBJECT_REMINDER_FOLLOW_UP:
				$followUp = $this->liveFollowUp((string)($p['followUpUuid'] ?? ''));
				$due = $followUp->getDueDate();
				if ($due === null || !FollowUpStatus::from($followUp->getStatus())->isActive()) {
					throw new AlreadyProcessedException();
				}
				$dueText = $this->dateFormatter->formatDate(strtotime($due . 'T12:00:00Z'), 'long', null, $l);
				$notification->setParsedSubject(!empty($p['overdue'])
					? $l->t('Follow-up overdue (due %1$s): %2$s', [$dueText, $followUp->getTitle()])
					: $l->t('Follow-up due %1$s: %2$s', [$dueText, $followUp->getTitle()]));
				$notification->setParsedMessage($l->t('Decision on: %s', [(string)($p['itemTitle'] ?? '')]));
				$notification->setLink($this->link('follow-ups'));
				break;
			default:
				throw new UnknownNotificationException();
		}
		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}

	private function liveMeeting(string $uuid): Meeting {
		try {
			return $this->meetings->findByUuid($uuid);
		} catch (NotFoundException) {
			throw new AlreadyProcessedException();
		}
	}

	private function liveFollowUp(string $uuid): \OCA\OpenAgenda\Db\FollowUp {
		try {
			return $this->followUps->findByUuid($uuid);
		} catch (NotFoundException) {
			throw new AlreadyProcessedException();
		}
	}

	private function liveItem(string $uuid): \OCA\OpenAgenda\Db\AgendaItem {
		try {
			return $this->items->findByUuid($uuid);
		} catch (NotFoundException) {
			throw new AlreadyProcessedException();
		}
	}

	private function when(Meeting $meeting, IL10N $l): string {
		$text = $this->dateFormatter->formatDateTime((int)$meeting->getStartsAt(), 'long', 'short', null, $l);
		$location = $meeting->getLocation();
		return $location !== null && $location !== '' ? $text . ', ' . $location : $text;
	}

	private function date(int $timestamp, IL10N $l): string {
		return $this->dateFormatter->formatDate($timestamp, 'long', null, $l);
	}

	private function decisionLabel(string $type, IL10N $l): string {
		$decision = DecisionType::tryFrom($type);
		return $decision === null ? $type : $decision->label($l);
	}

	private function link(string $path): string {
		return $this->url->linkToRouteAbsolute(Application::APP_ID . '.page.index') . $path;
	}
}
