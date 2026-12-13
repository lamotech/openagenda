<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Dashboard;

use OCA\OpenAgenda\Domain\Actor;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;

/** Tasks that need the user's attention (deadlines, approvals, protocols …), most urgent first. */
class AttentionWidget extends AbstractWidget {
	#[\Override]
	public function getId(): string {
		return 'openagenda-attention';
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l->t('Needs attention');
	}

	#[\Override]
	public function getOrder(): int {
		return 29;
	}

	#[\Override]
	public function getUrl(): ?string {
		return $this->presenter->link();
	}

	#[\Override]
	protected function items(Actor $actor, int $limit): WidgetItems {
		$items = [];
		foreach (array_slice($this->dashboard->tasks($actor), 0, $limit) as $task) {
			$view = $this->presenter->task($task);
			$items[] = new WidgetItem($view['title'], $view['subtitle'], $view['link'], $view['icon'], (string)$task['id']);
		}
		return new WidgetItems($items, $this->l->t('You are up to date. Nothing needs your attention right now.'));
	}

	#[\Override]
	public function getWidgetButtons(string $userId): array {
		return [new WidgetButton(WidgetButton::TYPE_MORE, $this->presenter->link(), $this->l->t('Open OpenAgenda'))];
	}
}
