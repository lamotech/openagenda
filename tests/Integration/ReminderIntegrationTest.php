<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Db\Committee;
use OCA\OpenAgenda\Service\AgendaItemService;
use OCA\OpenAgenda\Service\AgendaService;
use OCA\OpenAgenda\Service\FollowUpService;
use OCA\OpenAgenda\Service\ProtocolService;
use OCA\OpenAgenda\Service\ProtocolSignatureService;
use OCA\OpenAgenda\Service\ReminderService;
use OCA\OpenAgenda\Service\SettingsService;
use OCA\OpenAgenda\Service\TreatmentService;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\IManager;
use OCP\Server;

/**
 * v0.10: reminders. The service only looks at the test's own committees, so
 * real data on the server is never reminded about.
 */
final class ReminderIntegrationTest extends IntegrationTestCase {
	private const DAY = 86400;

	/** @var list<int> committees the reminder run is limited to */
	private array $committeeIds = [];

	private function scope(Committee ...$committees): void {
		$this->committeeIds = array_map(static fn (Committee $c): int => $c->getId(), $committees);
	}

	private function sendAt(int $now): array {
		return Server::get(ReminderService::class)->run($now, $this->committeeIds);
	}

	/** @return list<array{subject: string, object_id: string, params: array}> */
	private function notes(string $role, ?string $subject = null): array {
		if (!Server::get(IDBConnection::class)->tableExists('notifications')) {
			$this->markTestSkipped('The notifications app is not installed');
		}
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$rows = $qb->select('subject', 'object_id', 'subject_parameters')->from('notifications')
			->where($qb->expr()->eq('app', $qb->createNamedParameter(Application::APP_ID)))
			->andWhere($qb->expr()->eq('user', $qb->createNamedParameter(self::$users[$role])))
			->orderBy('notification_id')
			->executeQuery()->fetchAll();
		$notes = array_map(static fn (array $r) => ['subject' => $r['subject'], 'object_id' => $r['object_id'], 'params' => json_decode($r['subject_parameters'], true)], $rows);
		return array_values(array_filter($notes, static fn (array $n) => $subject === null || $n['subject'] === $subject));
	}

	private function render(string $role, array $note): ?\OCP\Notification\INotification {
		$manager = Server::get(IManager::class);
		$n = $manager->createNotification();
		$n->setApp(Application::APP_ID)->setUser(self::$users[$role])->setDateTime(new \DateTime())
			->setObject($note['subject'] === 'reminder_follow_up' ? 'follow_up' : ($note['subject'] === 'reminder_submission' ? 'agenda_item' : 'meeting'), $note['object_id'])
			->setSubject($note['subject'], $note['params']);
		try {
			return $manager->prepare($n, 'da');
		} catch (AlreadyProcessedException) {
			return null;
		}
	}

	public function testMeetingReminderOnceToMembers(): void {
		$committee = $this->createCommittee('Påmindelse møde');
		$this->addMember($committee, 'politician');
		$meeting = $this->createMeeting($committee, 3, 'Påmindelsesmøde');
		$this->createSubmittedItem($meeting);
		$this->scope($committee);

		// Not sent out yet: no meeting reminder.
		$this->assertSame(0, $this->sendAt(time() + 2 * self::DAY + 3600)['meeting']);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);

		// Too early (3 days before, default is 1 day).
		$this->assertSame(0, $this->sendAt(time())['meeting']);
		$this->assertSame(1, $this->sendAt(time() + 2 * self::DAY + 3600)['meeting']);
		$this->assertSame(0, $this->sendAt(time() + 2 * self::DAY + 7200)['meeting'], 'sent once');
		$notes = $this->notes('politician', 'reminder_meeting');
		$this->assertCount(1, $notes);
		$this->assertArrayNotHasKey('itemTitle', $notes[0]['params'], 'no item content');
		$this->assertSame([], $this->notes('caseworker2', 'reminder_meeting'), 'non-members get nothing');

		$parsed = $this->render('politician', $notes[0]);
		$this->assertNotNull($parsed);
		$this->assertStringContainsString('Påmindelse', $parsed->getParsedSubject());
		$this->assertStringContainsString('Påmindelsesmøde', $parsed->getParsedSubject());

		// Moving the meeting gives a new reminder that replaces the old one.
		Server::get(\OCA\OpenAgenda\Service\MeetingService::class)->update($this->actor('secretary'), $meeting->getUuid(), [
			'startsAt' => (new \DateTimeImmutable('+4 days'))->format(DATE_ATOM),
		]);
		$this->assertSame(1, $this->sendAt(time() + 3 * self::DAY + 3600)['meeting']);
		$this->assertCount(1, $this->notes('politician', 'reminder_meeting'));
	}

	public function testSubmissionAndSendOutDeadlines(): void {
		$appConfig = Server::get(IAppConfig::class);
		$groupManager = Server::get(IGroupManager::class);
		// Send-out reminders go to the whole secretariat: point the role at a group with
		// only the test's secretary, so no real user is notified.
		$tempGroup = self::$prefix . '_secretariat';
		$saved = [];
		foreach (['group_secretary', 'group_admin'] as $key) {
			$saved[$key] = $appConfig->hasKey(Application::APP_ID, $key) ? $appConfig->getValueString(Application::APP_ID, $key) : null;
		}
		$group = $groupManager->createGroup($tempGroup);
		$group->addUser(Server::get(IUserManager::class)->get(self::$users['secretary']));
		try {
			$appConfig->setValueString(Application::APP_ID, 'group_secretary', $tempGroup);
			$appConfig->setValueString(Application::APP_ID, 'group_admin', $tempGroup);

			$committee = $this->createCommittee('Påmindelse frist');
			$meeting = $this->createMeeting($committee, 20, 'Fristmøde');
			$items = Server::get(AgendaItemService::class);
			$draft = $items->create($this->actor('caseworker'), [
				'meetingId' => $meeting->getUuid(), 'title' => 'Kladde til frist', 'opencaseCaseId' => self::caseId('case1'),
				'summary' => 'Resumé', 'presentation' => 'Sagsfremstilling', 'recommendation' => 'Indstilling', 'isPublic' => true,
			]);
			$this->scope($committee);
			$settings = Server::get(SettingsService::class);
			$submissionDeadline = $meeting->getStartsAt() - $settings->getSubmissionDeadlineDays() * self::DAY;
			$sendOutDeadline = $meeting->getStartsAt() - $settings->getSendOutDeadlineDays() * self::DAY;

			// Two days before the submission deadline (default lead time): the author.
			$this->assertSame(0, $this->sendAt($submissionDeadline - 3 * self::DAY)['submission']);
			$this->assertSame(1, $this->sendAt($submissionDeadline - self::DAY)['submission']);
			$this->assertSame(0, $this->sendAt($submissionDeadline - self::DAY + 60)['submission']);
			$notes = $this->notes('caseworker', 'reminder_submission');
			$this->assertCount(1, $notes);
			$this->assertSame($draft->getUuid(), $notes[0]['object_id']);
			$this->assertSame($submissionDeadline, $notes[0]['params']['deadline']);
			$this->assertStringContainsString('Kladde til frist', (string)$this->render('caseworker', $notes[0])?->getParsedSubject());

			// Submitting removes the reminder.
			$items->submit($this->actor('caseworker'), $draft->getUuid());
			$this->assertSame([], $this->notes('caseworker', 'reminder_submission'));

			// The send-out deadline: the secretariat, until the agenda is sent out.
			$this->assertSame(1, $this->sendAt($sendOutDeadline - self::DAY)['send_out']);
			$this->assertCount(1, $this->notes('secretary', 'reminder_send_out'));
			$this->assertSame([], $this->notes('caseworker', 'reminder_send_out'));
			Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
			$this->assertSame([], $this->notes('secretary', 'reminder_send_out'));
		} finally {
			foreach ($saved as $key => $value) {
				if ($value === null) {
					$appConfig->deleteKey(Application::APP_ID, $key);
				} else {
					$appConfig->setValueString(Application::APP_ID, $key, $value);
				}
			}
			$groupManager->get($tempGroup)?->delete();
		}
	}

	public function testSignatureAndFollowUpReminders(): void {
		$committee = $this->createCommittee('Påmindelse underskrift');
		$this->addMember($committee, 'politician', 'chair');
		$this->addMember($committee, 'politician2');
		$meeting = $this->createMeeting($committee, 3);
		$item = $this->createSubmittedItem($meeting);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
		$this->startMeeting($meeting);
		Server::get(TreatmentService::class)->registerDecision($this->actor('secretary'), $item->getUuid(), ['decisionType' => 'approved']);
		$this->completeMeeting($meeting);
		$protocols = Server::get(ProtocolService::class);
		$protocol = $protocols->approve($this->actor('secretary'), $protocols->generate($this->actor('secretary'), $meeting->getUuid())->getUuid());
		$this->scope($committee);

		// Three days after approval (default), to members who have not signed.
		Server::get(ProtocolSignatureService::class)->sign($this->actor('politician'), $protocol->getUuid());
		$this->assertSame(0, $this->sendAt(time() + self::DAY)['signature']);
		$this->assertSame(1, $this->sendAt(time() + 3 * self::DAY + 60)['signature']);
		$this->assertSame([], $this->notes('politician', 'reminder_signature'), 'already signed');
		$this->assertCount(1, $this->notes('politician2', 'reminder_signature'));
		Server::get(ProtocolSignatureService::class)->sign($this->actor('politician2'), $protocol->getUuid());
		$this->assertSame([], $this->notes('politician2', 'reminder_signature'), 'signing removes the reminder');
		$this->assertSame(0, $this->sendAt(time() + 3 * self::DAY + 120)['signature']);

		// Follow-up: before the due date and once more when it is overdue.
		$tz = new \DateTimeZone('Europe/Copenhagen');
		$due = (new \DateTimeImmutable('now', $tz))->modify('+5 days')->format('Y-m-d');
		$followUps = Server::get(FollowUpService::class);
		$followUp = $followUps->create($this->actor('secretary'), $item->getUuid(), [
			'title' => 'Send afgørelse', 'responsibleUserId' => self::$users['caseworker2'], 'dueDate' => $due,
		]);
		$this->assertSame(0, $this->sendAt(time())['follow_up'], 'too early');
		$this->assertSame(1, $this->sendAt(time() + 4 * self::DAY)['follow_up']);
		$this->assertSame(0, $this->sendAt(time() + 4 * self::DAY + 60)['follow_up']);
		$notes = $this->notes('caseworker2', 'reminder_follow_up');
		$this->assertCount(1, $notes);
		$this->assertFalse($notes[0]['params']['overdue']);
		$this->assertStringContainsString('Send afgørelse', (string)$this->render('caseworker2', $notes[0])?->getParsedSubject());

		$this->assertSame(1, $this->sendAt(time() + 7 * self::DAY)['follow_up']);
		$notes = $this->notes('caseworker2', 'reminder_follow_up');
		$this->assertCount(1, $notes, 'the overdue reminder replaces the first');
		$this->assertTrue($notes[0]['params']['overdue']);
		$this->assertSame(0, $this->sendAt(time() + 20 * self::DAY)['follow_up'], 'only recently overdue tasks');

		// A finished task: the reminder is no longer shown.
		$followUps->update($this->actor('caseworker2'), $followUp->getUuid(), ['status' => 'done']);
		$this->assertNull($this->render('caseworker2', $notes[0]));
	}

	public function testSettingsValidateReminderDays(): void {
		$settings = Server::get(SettingsService::class);
		$this->assertSame(array_keys(SettingsService::REMINDER_DEFAULTS), array_keys($settings->getAll()['reminders']));
		$this->expectThrows(\OCA\OpenAgenda\Domain\Exception\ValidationException::class, fn () => $settings->update(['reminders' => ['meetingDays' => 31]]));
		$this->expectThrows(\OCA\OpenAgenda\Domain\Exception\ValidationException::class, fn () => $settings->update(['reminders' => ['signatureDays' => -1]]));
	}
}
