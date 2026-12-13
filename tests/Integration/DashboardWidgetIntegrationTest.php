<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\Controller\WidgetIconController;
use OCA\OpenAgenda\Dashboard\AttentionWidget;
use OCA\OpenAgenda\Dashboard\MyItemsWidget;
use OCA\OpenAgenda\Dashboard\UpcomingMeetingsWidget;
use OCA\OpenAgenda\Service\AgendaItemService;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Server;

final class DashboardWidgetIntegrationTest extends IntegrationTestCase {
	/** @return array<string, WidgetItem> items keyed by sinceId */
	private function items(string $widgetClass, string $role, int $limit = 50): array {
		$result = [];
		foreach (Server::get($widgetClass)->getItemsV2(self::$users[$role], null, $limit)->getItems() as $item) {
			$result[$item->getSinceId()] = $item;
		}
		return $result;
	}

	public function testWidgetsShowTheUsersData(): void {
		$committee = $this->createCommittee('Widgets');
		$meeting = $this->createMeeting($committee, 3, 'Widgetmøde');
		$this->createSubmittedItem($meeting);
		$draft = Server::get(AgendaItemService::class)->create($this->actor('caseworker'), ['meetingId' => $meeting->getUuid(), 'title' => 'Widgetkladde']);

		// Upcoming meetings: title, absolute link to the meeting, date tile icon.
		$meetings = $this->items(UpcomingMeetingsWidget::class, 'secretary', 200);
		$this->assertArrayHasKey($meeting->getUuid(), $meetings);
		$item = $meetings[$meeting->getUuid()];
		$this->assertStringContainsString('Widgetmøde', $item->getTitle());
		$this->assertStringEndsWith('/apps/openagenda/meetings/' . $meeting->getUuid(), $item->getLink());
		$this->assertMatchesRegularExpression('#/apps/openagenda/widget-icons/date/\d{4}-\d{2}-\d{2}/\w+\.svg$#', $item->getIconUrl());

		// Attention: the secretariat is told to approve and send out.
		$tasks = $this->items(AttentionWidget::class, 'secretary', 200);
		$this->assertArrayHasKey('awaiting_approval:' . $meeting->getUuid(), $tasks);
		$this->assertStringEndsWith('meetings/' . $meeting->getUuid() . '#tab-agenda', $tasks['awaiting_approval:' . $meeting->getUuid()]->getLink());
		$this->assertStringContainsString('/widget-icons/symbol/', $tasks['awaiting_approval:' . $meeting->getUuid()]->getIconUrl());

		// My items: only the caseworker's own items, linking to the item.
		$mine = $this->items(MyItemsWidget::class, 'caseworker');
		$this->assertArrayHasKey($draft->getUuid(), $mine);
		$this->assertStringEndsWith('/apps/openagenda/items/' . $draft->getUuid(), $mine[$draft->getUuid()]->getLink());
		$this->assertArrayNotHasKey($draft->getUuid(), $this->items(MyItemsWidget::class, 'caseworker2'));

		// The limit from the dashboard is respected.
		$this->assertCount(1, $this->items(UpcomingMeetingsWidget::class, 'secretary', 1));
	}

	public function testWidgetsAreRegisteredOnTheDashboard(): void {
		$session = Server::get(\OCP\IUserSession::class);
		$previous = $session->getUser();
		$session->setUser(Server::get(\OCP\IUserManager::class)->get(self::$users['caseworker']));
		try {
			$ids = array_keys(Server::get(\OCP\Dashboard\IManager::class)->getWidgets());
		} finally {
			$session->setUser($previous);
		}
		$this->assertContains('openagenda-attention', $ids);
		$this->assertContains('openagenda-upcoming-meetings', $ids);
		$this->assertContains('openagenda-my-items', $ids);
	}

	public function testUsersWithoutAccessGetNothing(): void {
		$result = Server::get(AttentionWidget::class)->getItemsV2(self::$users['nobody']);
		$this->assertSame([], $result->getItems());
		$this->assertNotSame('', $result->getEmptyContentMessage());
	}

	public function testButtonsDependOnPermissions(): void {
		$types = static fn (array $buttons) => array_map(static fn (WidgetButton $b) => $b->getType(), $buttons);
		$widget = Server::get(UpcomingMeetingsWidget::class);
		$this->assertSame([WidgetButton::TYPE_MORE, WidgetButton::TYPE_NEW], $types($widget->getWidgetButtons(self::$users['secretary'])));
		$this->assertSame([WidgetButton::TYPE_MORE], $types($widget->getWidgetButtons(self::$users['politician'])));
	}

	public function testIconsAreWhitelistedSvg(): void {
		$controller = Server::get(WidgetIconController::class);
		$icon = $controller->icon('alert', 'danger');
		$this->assertSame(200, $icon->getStatus());
		$this->assertStringStartsWith('<svg', $icon->getData());
		$this->assertSame(404, $controller->icon('<script>', 'danger')->getStatus());
		$this->assertSame(404, $controller->icon('alert', 'red')->getStatus());

		$tile = $controller->date('2026-12-03', 'success')->getData();
		$this->assertStringContainsString('>03<', $tile);
		$this->assertSame(404, $controller->date('2026-02-31', 'success')->getStatus());
	}
}
