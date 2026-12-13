<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\Committee;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Service\AgendaItemService;
use OCA\OpenAgenda\Service\AgendaService;
use OCA\OpenAgenda\Service\CommitteeService;
use OCA\OpenAgenda\Service\MeetingService;
use OCA\OpenAgenda\Service\SettingsService;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\IAppConfig;
use OCP\Server;

final class ItemNumberingIntegrationTest extends IntegrationTestCase {
	private ?string $previousScheme = null;

	protected function setUp(): void {
		parent::setUp();
		$this->previousScheme = Server::get(SettingsService::class)->getItemNumbering();
	}

	protected function tearDown(): void {
		$this->useScheme((string)$this->previousScheme);
		parent::tearDown();
	}

	public function testNumbersAreTheSameForUsersWhoCannotSeeEveryItem(): void {
		$this->useScheme(SettingsService::NUMBERING_MEETING);
		$committee = $this->createCommittee('Nummer synlighed');
		$meeting = $this->createMeeting($committee, 9);
		$closed = $this->createSubmittedItem($meeting, 'case1', false);
		$public = $this->createSubmittedItem($meeting, 'case2', true);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
		$meeting = Server::get(MeetingMapper::class)->findById($meeting->getId());

		$this->assertSame([$closed->getUuid() => 1, $public->getUuid() => 2], $this->visibleNumbers('secretary', $meeting));
		// A politician who is not on the committee cannot read the closed item, but the
		// public item keeps its number 2.
		$politician = $this->visibleNumbers('politician', $meeting);
		$this->assertArrayNotHasKey($closed->getUuid(), $politician);
		$this->assertSame(2, $politician[$public->getUuid()]);
	}

	public function testNumberingPerMeetingStartsAtOneOnEveryAgendaAndFollowsTheOrder(): void {
		$this->useScheme(SettingsService::NUMBERING_MEETING);
		$committee = $this->createCommittee('Nummer pr. møde');
		$first = $this->sendOut($this->meetingOn($committee, '2030-03-01'), 2);
		$second = $this->sendOut($this->meetingOn($committee, '2030-04-01'), 2);
		$this->assertSame([1, 2], $this->numbers($first));
		$this->assertSame([1, 2], $this->numbers($second));

		$items = Server::get(AgendaItemMapper::class)->findByMeeting($second->getId());
		Server::get(AgendaItemService::class)->move($this->actor('secretary'), $items[1]->getUuid(), 'up');
		$this->assertSame([1, 2], $this->numbers($second));
		$this->assertSame($items[1]->getUuid(), Server::get(AgendaItemMapper::class)->findByMeeting($second->getId())[0]->getUuid());
	}

	public function testNumberingPerCommitteeAndYear(): void {
		$this->useScheme(SettingsService::NUMBERING_COMMITTEE_YEAR);
		$committee = $this->createCommittee('Nummer pr. år');
		$m1 = $this->sendOut($this->meetingOn($committee, '2030-03-01'), 3);
		$m2 = $this->sendOut($this->meetingOn($committee, '2030-05-01'), 2);
		$m3 = $this->sendOut($this->meetingOn($committee, '2031-02-01'), 2);
		$this->assertSame([1, 2, 3], $this->numbers($m1));
		$this->assertSame([4, 5], $this->numbers($m2));
		$this->assertSame([1, 2], $this->numbers($m3));

		// An item added to an agenda of the previous year continues that year's numbers.
		$items = Server::get(AgendaItemService::class);
		$extra = $items->create($this->actor('secretary'), [
			'meetingId' => $m2->getUuid(),
			'title' => 'Supplerende punkt',
			'presentation' => 'Sagsfremstilling',
			'recommendation' => 'Indstilling',
		]);
		$items->submit($this->actor('secretary'), $extra->getUuid());
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $m2->getUuid(), true);
		$this->assertSame([4, 5, 6], $this->numbers($m2));

		// The snapshot carries the stored numbers.
		$snapshots = Server::get(AgendaService::class)->listSnapshots($this->actor('secretary'), $m2);
		$content = $snapshots[0]->getContentArray();
		$this->assertSame([4, 5, 6], array_map(static fn (array $i) => $i['number'], $content['items']));
	}

	public function testNumberingPerCommitteeWithChangedNextNumber(): void {
		$this->useScheme(SettingsService::NUMBERING_COMMITTEE);
		$committee = $this->createCommittee('Nummer pr. udvalg');
		$m1 = $this->sendOut($this->meetingOn($committee, '2030-11-01'), 3);
		$m2 = $this->sendOut($this->meetingOn($committee, '2031-01-15'), 2);
		$this->assertSame([1, 2, 3], $this->numbers($m1));
		$this->assertSame([4, 5], $this->numbers($m2));

		$view = Server::get(ViewBuilder::class);
		$service = Server::get(CommitteeService::class);
		$this->assertSame(6, $view->committee($service->get($this->actor('secretary'), $committee->getUuid()))['nextItemNumber']);
		$this->expectThrows(\OCA\OpenAgenda\Domain\Exception\ValidationException::class,
			fn () => $service->update($this->actor('secretary'), $committee->getUuid(), ['nextItemNumber' => '0']));
		$updated = $service->update($this->actor('secretary'), $committee->getUuid(), ['nextItemNumber' => '100']);
		$this->assertSame(100, $view->committee($updated)['nextItemNumber']);

		$m3 = $this->sendOut($this->meetingOn($committee, '2031-03-01'), 2);
		$this->assertSame([100, 101], $this->numbers($m3));

		// Reordering hands the meeting's numbers out again in the new order.
		$items = Server::get(AgendaItemMapper::class)->findByMeeting($m3->getId());
		Server::get(AgendaItemService::class)->move($this->actor('secretary'), $items[1]->getUuid(), '', 1);
		$reordered = Server::get(AgendaItemMapper::class)->findByMeeting($m3->getId());
		$this->assertSame($items[1]->getUuid(), $reordered[0]->getUuid());
		$this->assertSame([100, 101], $this->numbers($m3));
	}

	private function useScheme(string $scheme): void {
		Server::get(IAppConfig::class)->setValueString(Application::APP_ID, SettingsService::KEY_ITEM_NUMBERING, $scheme);
	}

	private function meetingOn(Committee $committee, string $date): Meeting {
		return Server::get(MeetingService::class)->create($this->actor('secretary'), [
			'committeeId' => $committee->getUuid(),
			'title' => 'Møde ' . $date,
			'startsAt' => $date . 'T16:00:00+01:00',
			'location' => 'Testlokale',
		]);
	}

	private function sendOut(Meeting $meeting, int $items): Meeting {
		for ($i = 0; $i < $items; $i++) {
			$this->createSubmittedItem($meeting, $i % 2 === 0 ? 'case1' : 'case2');
		}
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
		return Server::get(MeetingMapper::class)->findById($meeting->getId());
	}

	/** @return list<?int> stored numbers in agenda order */
	private function numbers(Meeting $meeting): array {
		return array_map(static fn ($i) => $i->getItemNumber(), Server::get(AgendaItemMapper::class)->findByMeeting($meeting->getId()));
	}

	/** @return array<string, ?int> item uuid => number as the user sees it */
	private function visibleNumbers(string $role, Meeting $meeting): array {
		$actor = $this->actor($role);
		$items = Server::get(AgendaItemService::class)->listForMeeting($actor, $meeting);
		$result = [];
		foreach (Server::get(ViewBuilder::class)->items($actor, $meeting, $items) as $view) {
			$result[$view['id']] = $view['number'];
		}
		return $result;
	}
}
