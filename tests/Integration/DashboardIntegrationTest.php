<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Service\AgendaItemService;
use OCA\OpenAgenda\Service\AgendaService;
use OCA\OpenAgenda\Service\DashboardService;
use OCA\OpenAgenda\Service\MeetingService;
use OCA\OpenAgenda\Service\SettingsService;
use OCP\Server;

final class DashboardIntegrationTest extends IntegrationTestCase {
	private array $savedDeadlines = [];

	protected function setUp(): void {
		parent::setUp();
		$settings = Server::get(SettingsService::class);
		$this->savedDeadlines = $settings->getAll()['deadlines'];
		$settings->update(['deadlines' => ['submissionDays' => 14, 'sendOutDays' => 7]]);
	}

	protected function tearDown(): void {
		Server::get(SettingsService::class)->update(['deadlines' => $this->savedDeadlines]);
		parent::tearDown();
	}

	/** @return array<string, array> tasks keyed by id */
	private function tasks(string $role): array {
		$tasks = [];
		foreach (Server::get(DashboardService::class)->build($this->actor($role))['attention'] as $task) {
			$tasks[$task['id']] = $task;
		}
		return $tasks;
	}

	private function kpi(array $dashboard, string $id): ?int {
		foreach ($dashboard['kpis'] as $kpi) {
			if ($kpi['id'] === $id) {
				return $kpi['count'];
			}
		}
		return null;
	}

	public function testSecretariatTasks(): void {
		$committee = $this->createCommittee('Dashboard sekretariat');
		// Sending out is due 7 days before the meeting: overdue for a meeting in 3 days.
		$soon = $this->createMeeting($committee, 3, 'Snart');
		$this->createSubmittedItem($soon);
		// A meeting that has been held but never completed.
		$past = $this->createMeeting($committee, 1, 'Afholdt');
		$mapper = Server::get(MeetingMapper::class);
		$past->setStartsAt(time() - 2 * 86400);
		$mapper->update($past);

		$tasks = $this->tasks('secretary');
		$this->assertSame('send_out_overdue', $tasks['send_out:' . $soon->getUuid()]['kind']);
		$this->assertSame('danger', $tasks['send_out:' . $soon->getUuid()]['tone']);
		$this->assertSame(1, $tasks['awaiting_approval:' . $soon->getUuid()]['count']);
		$this->assertSame('meeting_not_completed', $tasks['meeting_not_completed:' . $past->getUuid()]['kind']);

		$dashboard = Server::get(DashboardService::class)->build($this->actor('secretary'));
		$upcomingIds = array_column($dashboard['upcomingMeetings'], 'id');
		$this->assertContains($soon->getUuid(), $upcomingIds);
		$this->assertNotContains($past->getUuid(), $upcomingIds, 'Held meetings are not upcoming');
		$this->assertGreaterThanOrEqual(1, $this->kpi($dashboard, 'awaiting'));
		$this->assertNotNull($this->kpi($dashboard, 'preparation'));

		// Once sent out, the send-out task is gone; a correction makes it a change to send out.
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $soon->getUuid(), true);
		$tasks = $this->tasks('secretary');
		$this->assertArrayNotHasKey('send_out:' . $soon->getUuid(), $tasks);
		$this->assertArrayNotHasKey('awaiting_approval:' . $soon->getUuid(), $tasks);
		$this->assertArrayNotHasKey('agenda_changed:' . $soon->getUuid(), $tasks);
		Server::get(MeetingService::class)->update($this->actor('secretary'), $soon->getUuid(), ['location' => 'Nyt lokale']);
		$this->assertSame('agenda_changed', $this->tasks('secretary')['agenda_changed:' . $soon->getUuid()]['kind']);

		// Caseworkers do not get secretariat tasks.
		$this->assertArrayNotHasKey('meeting_not_completed:' . $past->getUuid(), $this->tasks('caseworker'));
	}

	public function testCaseworkerAndPoliticianTasks(): void {
		$committee = $this->createCommittee('Dashboard sagsbehandler');
		$meeting = $this->createMeeting($committee, 10);
		$items = Server::get(AgendaItemService::class);
		// Submission is due 14 days before: overdue for a draft on a meeting in 10 days.
		$draft = $items->create($this->actor('caseworker'), ['meetingId' => $meeting->getUuid(), 'title' => 'Min kladde']);
		$returned = $this->createSubmittedItem($meeting);
		$items->reject($this->actor('secretary'), $returned->getUuid(), 'Mangler bilag');

		$tasks = $this->tasks('caseworker');
		$this->assertSame('submission_overdue', $tasks['submit:' . $draft->getUuid()]['kind']);
		$this->assertSame($draft->getUuid(), $tasks['submit:' . $draft->getUuid()]['item']['id']);
		$this->assertSame('Mangler bilag', $tasks['returned:' . $returned->getUuid()]['reason']);
		$this->assertArrayNotHasKey('submit:' . $returned->getUuid(), $tasks, 'One task per item');
		$this->assertArrayNotHasKey('submit:' . $draft->getUuid(), $this->tasks('caseworker2'));

		$dashboard = Server::get(DashboardService::class)->build($this->actor('caseworker'));
		$this->assertGreaterThanOrEqual(2, $this->kpi($dashboard, 'drafts'));
		$this->assertNull($this->kpi($dashboard, 'awaiting'));

		// Politicians are told about new agendas for their own committees.
		$this->addMember($committee, 'politician');
		$items->submit($this->actor('caseworker'), $returned->getUuid());
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
		$politician = Server::get(DashboardService::class)->build($this->actor('politician'));
		$kinds = array_column($politician['attention'], 'kind', 'id');
		$this->assertSame('agenda_new', $kinds['new_agenda:' . $meeting->getUuid()]);
		$this->assertContains($meeting->getUuid(), array_column($politician['upcomingMeetings'], 'id'));
		$this->assertNotNull($this->kpi($politician, 'published'));
	}

	public function testItemOverview(): void {
		$meeting = $this->createMeeting($this->createCommittee('Punktoversigt'), 20);
		$items = Server::get(AgendaItemService::class);
		$draft = $items->create($this->actor('caseworker'), ['meetingId' => $meeting->getUuid(), 'title' => 'Oversigt kladde']);
		$submitted = $this->createSubmittedItem($meeting);

		$mine = array_map(static fn ($i) => $i->getUuid(), $items->overview($this->actor('caseworker'), 'mine', 'draft'));
		$this->assertContains($draft->getUuid(), $mine);
		$this->assertNotContains($submitted->getUuid(), $mine);
		$awaiting = array_map(static fn ($i) => $i->getUuid(), $items->overview($this->actor('secretary'), 'awaiting'));
		$this->assertContains($submitted->getUuid(), $awaiting);

		try {
			$items->overview($this->actor('caseworker'), 'mine', 'nonsense');
			$this->fail('Unknown status must be rejected');
		} catch (ValidationException) {
		}
		$this->expectException(ForbiddenException::class);
		$items->overview($this->actor('caseworker'), 'awaiting');
	}

	public function testDeadlineSettingsAreValidated(): void {
		$settings = Server::get(SettingsService::class);
		$this->assertSame(['submissionDays' => 3, 'sendOutDays' => 0], $settings->update(['deadlines' => ['submissionDays' => '3', 'sendOutDays' => 0]])['deadlines']);
		$this->expectException(ValidationException::class);
		$settings->update(['deadlines' => ['sendOutDays' => -1]]);
	}
}
