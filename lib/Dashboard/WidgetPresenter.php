<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Dashboard;

use OCA\OpenAgenda\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeFormatter;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Texts, links and icons for the Nextcloud dashboard widgets. Mirrors the
 * descriptions on OpenAgenda's own overview page (src/views/DashboardView.vue).
 */
class WidgetPresenter {
	private const TASK_ICONS = [
		'danger' => 'alert',
		'warning' => 'clock',
		'info' => 'clipboard',
		'success' => 'check',
	];

	public function __construct(
		private IL10N $l,
		private IURLGenerator $url,
		private IDateTimeFormatter $dateFormatter,
		private IDateTimeZone $dateTimeZone,
		private ITimeFactory $timeFactory,
	) {
	}

	/** Absolute link into the OpenAgenda app, e.g. "meetings/<id>#tab-agenda". */
	public function link(string $path = ''): string {
		return $this->url->linkToRouteAbsolute(Application::APP_ID . '.page.index') . ltrim($path, '/');
	}

	public function appIconUrl(): string {
		return $this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function symbolUrl(string $name, string $tone): string {
		return $this->url->linkToRouteAbsolute(Application::APP_ID . '.widgeticon.icon', ['name' => $name, 'tone' => $tone]);
	}

	public function dateTileUrl(int $timestamp, string $tone): string {
		$day = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($this->dateTimeZone->getTimeZone($timestamp));
		return $this->url->linkToRouteAbsolute(Application::APP_ID . '.widgeticon.date', ['date' => $day->format('Y-m-d'), 'tone' => $tone]);
	}

	/** Tone of a meeting or item status, as in the app's status badges. */
	public function statusTone(string $status): string {
		return match ($status) {
			'agenda_published', 'published', 'approved', 'completed' => 'success',
			'agenda_preparation', 'in_progress' => 'warning',
			'submitted' => 'info',
			default => 'neutral',
		};
	}

	/** "i dag", "i morgen", "i går", "om 3 dage", "for 2 dage siden". */
	public function relativeDay(int $timestamp): string {
		$tz = $this->dateTimeZone->getTimeZone($timestamp);
		$day = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($tz)->setTime(0, 0);
		$today = (new \DateTimeImmutable('@' . $this->timeFactory->getTime()))->setTimezone($tz)->setTime(0, 0);
		$days = (int)round(($day->getTimestamp() - $today->getTimestamp()) / 86400);
		return match (true) {
			$days === 0 => $this->l->t('today'),
			$days === 1 => $this->l->t('tomorrow'),
			$days === -1 => $this->l->t('yesterday'),
			$days > 1 => $this->l->n('in %n day', 'in %n days', $days),
			default => $this->l->n('%n day ago', '%n days ago', -$days),
		};
	}

	/** Date of a meeting: relative when within a day of today, otherwise the date. */
	public function meetingDay(int $timestamp): string {
		$tz = $this->dateTimeZone->getTimeZone($timestamp);
		$day = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($tz)->setTime(0, 0);
		$today = (new \DateTimeImmutable('@' . $this->timeFactory->getTime()))->setTimezone($tz)->setTime(0, 0);
		if (abs($day->getTimestamp() - $today->getTimestamp()) <= 86400) {
			return $this->relativeDay($timestamp);
		}
		return $this->date($timestamp);
	}

	public function date(int $timestamp): string {
		return (string)$this->dateFormatter->formatDate($timestamp, 'medium');
	}

	public function time(int $timestamp): string {
		return (string)$this->dateFormatter->formatTime($timestamp, 'short');
	}

	/**
	 * Title, subtitle, link and icon for a task from DashboardService::tasks().
	 *
	 * @return array{title: string, subtitle: string, link: string, icon: string}
	 */
	public function task(array $task): array {
		/** @var array{id: string, title: string, committeeName: string, startsAt: int}|null $meeting */
		$meeting = $task['meeting'] ?? null;
		$context = $meeting !== null ? $meeting['committeeName'] . ' – ' . $meeting['title'] : '';
		$meetingLink = fn (string $tab = 'agenda'): string => $meeting !== null ? $this->link('meetings/' . $meeting['id'] . '#tab-' . $tab) : $this->link();
		$itemLink = fn (): string => $this->link('items/' . $task['item']['id']);
		$meetingDate = $meeting !== null ? $this->l->t('Meeting %s', [$this->relativeDay($meeting['startsAt'])]) : '';
		$due = isset($task['dueAt']) ? (int)$task['dueAt'] : null;
		$tone = $task['tone'];
		$icon = self::TASK_ICONS[$tone] ?? 'alert';

		[$title, $hint, $link, $icon] = match ($task['kind']) {
			'meeting_not_completed' => [$this->l->t('Meeting not completed'), $this->l->t('The meeting date has passed (%s)', [$this->date((int)($meeting['startsAt'] ?? 0))]), $meetingLink(), $icon],
			'send_out_overdue' => [$this->l->t('Deadline for sending out exceeded'), $this->l->t('Overdue since %s', [$this->date((int)$due)]), $meetingLink(), 'send'],
			'send_out_due' => [$this->l->t('Deadline for sending out is approaching'), $this->l->t('Send out by %s', [$this->relativeDay((int)$due)]), $meetingLink(), 'send'],
			'agenda_changed' => [$this->l->t('Changes to the agenda have not been sent out'), $meetingDate, $meetingLink(), 'send'],
			'items_awaiting_approval' => [$this->l->n('%n agenda item awaits approval', '%n agenda items await approval', (int)$task['count']), $meetingDate, $meetingLink(), $icon],
			'protocol_not_approved' => [!empty($task['protocolExists']) ? $this->l->t('Decision protocol awaits approval') : $this->l->t('Decision protocol has not been generated'), $this->l->t('Meeting held %s', [$this->date((int)($meeting['startsAt'] ?? 0))]), $meetingLink('protocol'), 'protocol'],
			'ready_to_publicize' => [$this->l->t('Decision protocol ready to be made public'), $this->l->t('Ready'), $meetingLink('publication'), 'earth'],
			'journalization_failed' => [$this->l->t('Journalization in OpenCase failed'), $this->l->t('Try again from the decision protocol'), $meetingLink('protocol'), $icon],
			'item_returned' => [$this->l->t('Returned: %s', [$task['item']['title']]), $this->l->t('Reason: %s', [$task['reason']]), $itemLink(), 'undo'],
			'submission_overdue' => [$this->l->t('Submission deadline exceeded: %s', [$task['item']['title']]), $this->l->t('Overdue since %s', [$this->date((int)$due)]), $itemLink(), $icon],
			'submission_due' => [$this->l->t('Submission deadline is approaching: %s', [$task['item']['title']]), $this->l->t('Submit by %s', [$this->relativeDay((int)$due)]), $itemLink(), $icon],
			'agenda_new' => [$this->l->t('New agenda'), $meetingDate, $meetingLink(), 'document'],
			'agenda_updated' => [$this->l->t('Agenda changed (version %s)', [(string)$task['version']]), $meetingDate, $meetingLink(), 'document'],
			'opencase_unavailable' => [$this->l->t('OpenCase is not available'), $this->l->t('The OpenCase app is not enabled on this server.'), $this->link('settings'), 'server'],
			default => [(string)$task['kind'], '', $this->link(), $icon],
		};
		// The hint (deadline, reason) comes first: it says why the task is listed.
		$subtitle = implode(' · ', array_filter([$hint, $context], static fn (string $part) => $part !== ''));
		return ['title' => $title, 'subtitle' => $subtitle, 'link' => $link, 'icon' => $this->symbolUrl($icon, $tone)];
	}
}
