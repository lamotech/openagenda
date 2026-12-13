<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Dashboard;

use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Role;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;

/** The user's own agenda items with status; only for those who write items. */
class MyItemsWidget extends AbstractWidget {
	#[\Override]
	public function getId(): string {
		return 'openagenda-my-items';
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l->t('My agenda items');
	}

	#[\Override]
	public function getOrder(): int {
		return 31;
	}

	#[\Override]
	public function getUrl(): ?string {
		return $this->presenter->link('items?filter=mine');
	}

	#[\Override]
	protected function isRelevant(Actor $actor): bool {
		return $actor->has(Role::Caseworker) || $actor->isSecretariat();
	}

	#[\Override]
	protected function items(Actor $actor, int $limit): WidgetItems {
		$items = [];
		foreach ($this->view->itemSummaries(array_slice($this->dashboard->myItems($actor), 0, $limit)) as $item) {
			$returned = $item['rejectionReason'] !== null && $item['rejectionReason'] !== '';
			$status = $returned ? $this->l->t('Returned') : $item['statusLabel'];
			$items[] = new WidgetItem(
				$item['title'],
				$status . ' · ' . $item['meeting']['committeeName'] . ', ' . $this->presenter->date($item['meeting']['startsAt']),
				$this->presenter->link('items/' . $item['id']),
				$this->presenter->symbolUrl($returned ? 'undo' : 'document', $returned ? 'danger' : $this->presenter->statusTone($item['status'])),
				$item['id'],
			);
		}
		return new WidgetItems($items, $this->l->t('You have no agenda items.'));
	}

	#[\Override]
	public function getWidgetButtons(string $userId): array {
		$buttons = [new WidgetButton(WidgetButton::TYPE_MORE, $this->presenter->link('items?filter=mine'), $this->l->t('See all my items'))];
		if ($this->auth->policy()->canSearchOpenCase($this->auth->actorFor($userId))) {
			$buttons[] = new WidgetButton(WidgetButton::TYPE_NEW, $this->presenter->link('opencase'), $this->l->t('New agenda item'));
		}
		return $buttons;
	}
}
