<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\BackgroundJob\SendMeetingMailJob;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Service\AgendaItemService;
use OCA\OpenAgenda\Service\AgendaService;
use OCA\OpenAgenda\Service\CalendarService;
use OCA\OpenAgenda\Service\MeetingMailer;
use OCA\OpenAgenda\Service\MeetingService;
use OCA\OpenAgenda\Service\SettingsService;
use OCA\OpenAgenda\Service\TreatmentService;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Mail\IAttachment;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use OCP\Notification\IManager;
use OCP\Server;

/**
 * Nextcloud notifications, the meeting e-mail and the calendar feed (v0.5).
 * Uses the real notifications table; everything is removed again afterwards.
 */
final class NotificationCalendarIntegrationTest extends IntegrationTestCase {
	private static ?bool $emailSetting = null;

	public static function tearDownAfterClass(): void {
		if (self::$emailSetting !== null) {
			Server::get(IAppConfig::class)->setValueBool(Application::APP_ID, SettingsService::KEY_NOTIFY_EMAIL, self::$emailSetting);
		}
		parent::tearDownAfterClass();
	}

	/** @return list<array{subject: string, object_id: string, params: array}> */
	private function notificationsFor(string $role): array {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$rows = $qb->select('subject', 'object_id', 'subject_parameters')->from('notifications')
			->where($qb->expr()->eq('app', $qb->createNamedParameter(Application::APP_ID)))
			->andWhere($qb->expr()->eq('user', $qb->createNamedParameter(self::$users[$role])))
			->orderBy('notification_id')
			->executeQuery()->fetchAll();
		return array_map(static fn (array $r) => [
			'subject' => $r['subject'],
			'object_id' => $r['object_id'],
			'params' => json_decode($r['subject_parameters'], true),
		], $rows);
	}

	/** Subjects of the role's notifications, optionally only about one object. */
	private function subjects(string $role, ?string $objectId = null): array {
		$notes = array_filter($this->notificationsFor($role), static fn (array $n) => $objectId === null || $n['object_id'] === $objectId);
		return array_values(array_map(static fn (array $n) => $n['subject'], $notes));
	}

	public function testAgendaPublishedNotifiesMembersAndReplacesOlderVersion(): void {
		$committee = $this->createCommittee('Notifikation');
		$this->addMember($committee, 'politician');
		$meeting = $this->createMeeting($committee, 10, 'Notifikationsmøde');
		$item = $this->createSubmittedItem($meeting, 'case1', true);

		// Submitting notifies the secretariat, not the author.
		$this->assertContains('item_submitted', $this->subjects('secretary'));
		$this->assertNotContains('item_submitted', $this->subjects('caseworker'));

		$agenda = Server::get(AgendaService::class);
		$agenda->publish($this->actor('secretary'), $meeting->getUuid(), true);

		// The author learns that the item was approved; the submitted notice is gone.
		$this->assertSame(['item_approved'], $this->subjects('caseworker', $item->getUuid()));
		$this->assertNotContains('item_submitted', $this->subjects('secretary'));

		$notes = $this->notificationsFor('politician');
		$this->assertCount(1, $notes);
		$this->assertSame('agenda_published', $notes[0]['subject']);
		$this->assertSame($meeting->getUuid(), $notes[0]['object_id']);
		$this->assertSame(1, $notes[0]['params']['version']);
		$this->assertArrayNotHasKey('itemTitle', $notes[0]['params'], 'no item content in meeting notifications');
		$this->assertSame([], $this->subjects('caseworker2'), 'non-members get nothing');
		$this->assertNotContains('agenda_published', $this->subjects('secretary'), 'the sender is not notified');

		// A corrected version replaces the first notification.
		$agenda->publish($this->actor('secretary'), $meeting->getUuid(), false);
		$notes = $this->notificationsFor('politician');
		$this->assertCount(1, $notes);
		$this->assertSame(2, $notes[0]['params']['version']);

		// Rendering in Danish via the real notification manager.
		$manager = Server::get(IManager::class);
		$n = $manager->createNotification();
		$n->setApp(Application::APP_ID)->setUser(self::$users['politician'])->setDateTime(new \DateTime())
			->setObject('meeting', $meeting->getUuid())->setSubject('agenda_published', $notes[0]['params']);
		$parsed = $manager->prepare($n, 'da');
		$this->assertStringContainsString('version 2', $parsed->getParsedSubject());
		$this->assertStringContainsString('Notifikationsmøde', $parsed->getParsedSubject());
		$this->assertStringContainsString('/apps/openagenda/meetings/' . $meeting->getUuid(), $parsed->getLink());

		// Changing the time after sending out notifies members; the title alone does not.
		$meetings = Server::get(MeetingService::class);
		$meetings->update($this->actor('secretary'), $meeting->getUuid(), ['title' => 'Notifikationsmøde (ny titel)']);
		$this->assertSame(['agenda_published'], $this->subjects('politician'));
		$meetings->update($this->actor('secretary'), $meeting->getUuid(), ['startsAt' => (new \DateTimeImmutable('+11 days'))->format(DATE_ATOM)]);
		$this->assertSame(['agenda_published', 'meeting_changed'], $this->subjects('politician'));

		// Decision: the author is notified.
		$this->startMeeting($meeting);
		Server::get(TreatmentService::class)->registerDecision($this->actor('secretary'), $item->getUuid(), ['decisionType' => 'approved']);
		$this->assertSame(['item_approved', 'decision_registered'], $this->subjects('caseworker', $item->getUuid()));
	}

	public function testRejectionNotifiesAuthorAndDeletedMeetingIsDropped(): void {
		$committee = $this->createCommittee('Afvisning');
		$meeting = $this->createMeeting($committee, 12);
		$item = $this->createSubmittedItem($meeting, 'case1', true);
		Server::get(AgendaItemService::class)->reject($this->actor('secretary'), $item->getUuid(), 'Mangler bilag');
		$this->assertSame(['item_rejected'], $this->subjects('caseworker', $item->getUuid()));

		// Notifications about objects that no longer exist are not shown.
		$manager = Server::get(IManager::class);
		$n = $manager->createNotification();
		$n->setApp(Application::APP_ID)->setUser(self::$users['caseworker'])->setDateTime(new \DateTime())
			->setObject('meeting', 'deleted')->setSubject('agenda_published', ['meetingUuid' => 'does-not-exist', 'committee' => 'X']);
		$this->expectException(\OCP\Notification\AlreadyProcessedException::class);
		$manager->prepare($n, 'da');
	}

	public function testEmailIsQueuedOnlyWhenEnabledAndListsNoClosedTitles(): void {
		$appConfig = Server::get(IAppConfig::class);
		self::$emailSetting ??= $appConfig->getValueBool(Application::APP_ID, SettingsService::KEY_NOTIFY_EMAIL, false);
		$committee = $this->createCommittee('Email');
		$this->addMember($committee, 'politician');
		Server::get(IUserManager::class)->get(self::$users['politician'])->setSystemEMailAddress(self::$users['politician'] . '@example.invalid');

		$meeting = $this->createMeeting($committee, 14, 'E-mailmøde');
		$this->createSubmittedItem($meeting, 'case1', true);
		$this->createSubmittedItem($meeting, 'case2', false);

		$appConfig->setValueBool(Application::APP_ID, SettingsService::KEY_NOTIFY_EMAIL, true);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
		$appConfig->setValueBool(Application::APP_ID, SettingsService::KEY_NOTIFY_EMAIL, self::$emailSetting);

		$db = Server::get(IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$jobs = $qb->select('id', 'argument')->from('jobs')
			->where($qb->expr()->eq('class', $qb->createNamedParameter(SendMeetingMailJob::class)))
			->andWhere($qb->expr()->like('argument', $qb->createNamedParameter('%' . $meeting->getUuid() . '%')))
			->executeQuery()->fetchAll();
		$this->assertCount(1, $jobs);
		$argument = json_decode($jobs[0]['argument'], true);
		$this->assertSame('agenda_published', $argument['kind']);
		$this->assertSame(self::$users['secretary'], $argument['exclude']);
		$qb = $db->getQueryBuilder();
		$qb->delete('jobs')->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$jobs[0]['id'], IQueryBuilder::PARAM_INT)))->executeStatement();

		// Run the mailer with a recording transport.
		$recorder = new RecordingMailer(Server::get(IMailer::class));
		$mailer = new MeetingMailer(
			Server::get(\OCA\OpenAgenda\Db\MeetingMapper::class),
			Server::get(\OCA\OpenAgenda\Db\CommitteeMapper::class),
			Server::get(\OCA\OpenAgenda\Db\CommitteeMemberMapper::class),
			Server::get(\OCA\OpenAgenda\Db\AgendaSnapshotMapper::class),
			Server::get(CalendarService::class),
			Server::get(SettingsService::class),
			$recorder,
			Server::get(IUserManager::class),
			Server::get(\OCP\L10N\IFactory::class),
			Server::get(\OCP\IURLGenerator::class),
			Server::get(\OCP\IDateTimeFormatter::class),
			Server::get(\OCP\IDateTimeZone::class),
			Server::get(\Psr\Log\LoggerInterface::class),
			Server::get(\OCP\Config\IUserConfig::class),
			Server::get(\OCP\Mail\IEmailValidator::class),
		);
		$result = $mailer->send($argument['kind'], $argument['meetingUuid'], $argument['version'], $argument['exclude']);
		$this->assertSame(['sent' => 1, 'skipped' => 0, 'failed' => 0], $result);
		$this->assertCount(1, $recorder->sent);
		$template = $recorder->templates[0];
		$this->assertStringContainsString('Punkt case1', $template->renderText(), 'public title listed');
		$this->assertStringNotContainsString('Punkt case2', $template->renderText(), 'closed title not listed');
		$this->assertCount(1, $recorder->attachments);
		$this->assertStringContainsString('BEGIN:VEVENT', $recorder->attachments[0]);
		$this->assertStringContainsString('UID:' . $meeting->getUuid() . '@openagenda', $recorder->attachments[0]);
	}

	public function testCalendarFeedWithTokenAndScopes(): void {
		$mine = $this->createCommittee('Kalender mit');
		$other = $this->createCommittee('Kalender andet');
		$this->addMember($mine, 'politician');
		$m1 = $this->createMeeting($mine, 20, 'Kalendermøde mit');
		$m2 = $this->createMeeting($other, 21, 'Kalendermøde andet');

		$calendar = Server::get(CalendarService::class);
		$status = $calendar->subscription($this->actor('politician'));
		$this->assertFalse($status['enabled']);

		$status = $calendar->rotateToken($this->actor('politician'));
		$this->assertTrue($status['enabled']);
		$this->assertMatchesRegularExpression('#/apps/openagenda/calendar/([A-Za-z0-9]{40})/mine\.ics$#', $status['urls']['mine']);
		preg_match('#/calendar/([A-Za-z0-9]{40})/#', $status['urls']['mine'], $m);
		$token = $m[1];

		$feed = $calendar->feed($token, 'mine');
		$this->assertStringContainsString('UID:' . $m1->getUuid() . '@openagenda', $feed);
		$this->assertStringNotContainsString($m2->getUuid(), $feed);
		$all = $calendar->feed($token, 'all');
		$this->assertStringContainsString($m2->getUuid(), $all);
		$this->assertStringNotContainsString('Punkt', $all, 'no item content in the feed');

		// A new link replaces the old one; revoking disables the feed.
		$newToken = basename(dirname($calendar->rotateToken($this->actor('politician'))['urls']['all']));
		$this->assertNotSame($token, $newToken);
		try {
			$calendar->feed($token, 'all');
			$this->fail('old token must stop working');
		} catch (NotFoundException) {
		}
		$this->assertStringContainsString('BEGIN:VCALENDAR', $calendar->feed($newToken, 'all'));
		$calendar->revokeToken($this->actor('politician'));
		$this->expectException(NotFoundException::class);
		$calendar->feed($newToken, 'all');
	}

	public function testMeetingIcsRequiresAppAccess(): void {
		$committee = $this->createCommittee('Ics');
		$meeting = $this->createMeeting($committee, 5, 'Ics-møde');
		$calendar = Server::get(CalendarService::class);
		$result = $calendar->meetingIcs($this->actor('caseworker'), $meeting->getUuid());
		$this->assertStringEndsWith('.ics', $result['filename']);
		$this->assertStringContainsString('Ics-møde', $result['ics']);
		$this->expectException(ForbiddenException::class);
		$calendar->meetingIcs($this->actor('nobody'), $meeting->getUuid());
	}
}

/** Delegates to the real mailer but records instead of sending. */
final class RecordingMailer implements IMailer {
	/** @var list<IMessage> */
	public array $sent = [];
	/** @var list<IEMailTemplate> */
	public array $templates = [];
	/** @var list<string> */
	public array $attachments = [];

	public function __construct(
		private IMailer $inner,
	) {
	}

	public function createMessage(): IMessage {
		return $this->inner->createMessage();
	}

	public function createAttachment($data = null, $filename = null, $contentType = null): IAttachment {
		$this->attachments[] = (string)$data;
		return $this->inner->createAttachment($data, $filename, $contentType);
	}

	public function createAttachmentFromPath(string $path, $contentType = null): IAttachment {
		return $this->inner->createAttachmentFromPath($path, $contentType);
	}

	public function createEMailTemplate(string $emailId, array $data = []): IEMailTemplate {
		return $this->templates[] = $this->inner->createEMailTemplate($emailId, $data);
	}

	public function send(IMessage $message): array {
		$this->sent[] = $message;
		return [];
	}

	public function validateMailAddress(string $email): bool {
		return $this->inner->validateMailAddress($email);
	}
}
