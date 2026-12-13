<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Dashboard;

use OCA\OpenAgenda\Domain\Actor;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;

/** The next meetings (politicians: their own committees), with date tile and status. */
class UpcomingMeetingsWidget extends AbstractWidget {
	#[\Override]
	public function getId(): string {
		return 'openagenda-upcoming-meetings';
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l->t('Upcoming meetings');
	}

	#[\Override]
	public function getOrder(): int {
		return 30;
	}

	#[\Override]
	public function getUrl(): ?string {
		return $this->presenter->link('meetings?view=list');
	}

	#[\Override]
	protected function items(Actor $actor, int $limit): WidgetItems {
		$items = [];
		foreach (array_slice($this->dashboard->upcomingMeetings($actor), 0, $limit) as $meeting) {
			$m = $this->view->meeting($meeting);
			$items[] = new WidgetItem(
				$m['committee']['name'] . ' – ' . $m['title'],
				$this->l->t('%1$s at %2$s', [$this->presenter->meetingDay($m['startsAt']), $this->presenter->time($m['startsAt'])]) . ' · ' . $m['statusLabel'],
				$this->presenter->link('meetings/' . $m['id']),
				$this->presenter->dateTileUrl($m['startsAt'], $this->presenter->statusTone($m['status'])),
				$m['id'],
			);
		}
		return new WidgetItems($items, $this->l->t('No upcoming meetings.'));
	}

	#[\Override]
	public function getWidgetButtons(string $userId): array {
		$buttons = [new WidgetButton(WidgetButton::TYPE_MORE, $this->presenter->link('meetings?view=list'), $this->l->t('See all meetings'))];
		if ($this->auth->policy()->canManageMeetings($this->auth->actorFor($userId))) {
			$buttons[] = new WidgetButton(WidgetButton::TYPE_NEW, $this->presenter->link('meetings/new'), $this->l->t('New meeting'));
		}
		return $buttons;
	}
}
