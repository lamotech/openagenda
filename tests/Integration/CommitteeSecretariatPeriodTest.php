<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Domain\LocalDate;
use OCA\OpenAgenda\Domain\Role;
use OCA\OpenAgenda\Service\AgendaItemService;
use OCA\OpenAgenda\Service\AgendaService;
use OCA\OpenAgenda\Service\AuditService;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\CommitteeMemberService;
use OCA\OpenAgenda\Service\CommitteeService;
use OCA\OpenAgenda\Service\DashboardService;
use OCA\OpenAgenda\Service\FollowUpService;
use OCA\OpenAgenda\Service\ItemAccessService;
use OCA\OpenAgenda\Service\MeetingService;
use OCA\OpenAgenda\Service\NotificationService;
use OCA\OpenAgenda\Service\ProtocolService;
use OCA\OpenAgenda\Service\ProtocolSignatureService;
use OCA\OpenAgenda\Service\PublicationService;
use OCA\OpenAgenda\Service\TreatmentService;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Server;

/** v0.11: secretariat per committee and membership periods. */
final class CommitteeSecretariatPeriodTest extends IntegrationTestCase {
	private static string $group;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		// The committee's own secretariat: only the first test secretary.
		self::$group = self::$prefix . '_tmu_sekretariat';
		$group = Server::get(IGroupManager::class)->createGroup(self::$group);
		$group->addUser(Server::get(IUserManager::class)->get(self::$users['secretary']));
	}

	public static function tearDownAfterClass(): void {
		Server::get(IGroupManager::class)->get(self::$group)?->delete();
		parent::tearDownAfterClass();
	}

	private function admin(): Actor {
		return new Actor(self::$prefix . '_admin', [Role::Admin]);
	}

	/** Denied: forbidden, or (for items the actor may not read) not found. */
	private function expectDenied(callable $fn, string $what): void {
		try {
			$fn();
			$this->fail('Expected a denial: ' . $what);
		} catch (ForbiddenException|NotFoundException) {
			$this->addToAssertionCount(1);
		}
	}

	public function testSecretariatPerCommittee(): void {
		$committees = Server::get(CommitteeService::class);
		$own = $this->createCommittee('Eget sekretariat');
		$open = $this->createCommittee('Fælles sekretariat');
		// Only administrators assign a secretariat.
		$this->expectThrows(ForbiddenException::class, fn () => $committees->update($this->actor('secretary'), $own->getUuid(), ['secretariatGroup' => self::$group]));
		$this->expectThrows(ValidationException::class, fn () => $committees->update($this->admin(), $own->getUuid(), ['secretariatGroup' => self::$prefix . '_no_such_group']));
		$own = $committees->update($this->admin(), $own->getUuid(), ['secretariatGroup' => self::$group]);
		$this->assertSame(self::$group, $own->getSecretariatGroup());

		$auth = Server::get(AuthorizationService::class);
		$this->assertTrue($auth->managesCommittee($this->actor('secretary'), $own->getId()));
		$this->assertFalse($auth->managesCommittee($this->actor('secretary2'), $own->getId()));
		$this->assertTrue($auth->managesCommittee($this->actor('secretary2'), $open->getId()), 'no secretariat group: all secretaries');
		$this->assertContains($open->getId(), (array)$auth->managedCommitteeIds($this->actor('secretary2')));
		$this->assertNotContains($own->getId(), (array)$auth->managedCommitteeIds($this->actor('secretary2')));
		$view = Server::get(ViewBuilder::class);
		$this->assertTrue($view->committee($own, $this->actor('secretary'))['canManage']);
		$this->assertFalse($view->committee($own, $this->actor('secretary2'))['canManage']);

		$meetings = Server::get(MeetingService::class);
		$other = $this->actor('secretary2');
		$this->expectDenied(fn () => $meetings->create($other, ['committeeId' => $own->getUuid(), 'title' => 'X', 'startsAt' => (new \DateTimeImmutable('+5 days'))->format(DATE_ATOM)]), 'create meeting');
		$this->expectDenied(fn () => $committees->update($other, $own->getUuid(), ['description' => 'X']), 'edit committee');
		$this->expectDenied(fn () => $this->addMemberAs($other, $own, 'politician'), 'add member');
		$this->assertNotNull($meetings->create($other, ['committeeId' => $open->getUuid(), 'title' => 'Andet udvalg', 'startsAt' => (new \DateTimeImmutable('+5 days'))->format(DATE_ATOM)]));

		$this->addMember($own, 'politician', 'chair');
		$meeting = $this->createMeeting($own, 3, 'Sekretariatsmøde');
		$this->expectDenied(fn () => $meetings->update($other, $meeting->getUuid(), ['title' => 'X']), 'edit meeting');
		$this->expectDenied(fn () => $meetings->changeStatus($other, $meeting->getUuid(), 'agenda_preparation'), 'meeting status');

		$public = $this->createSubmittedItem($meeting, 'case1', true);
		$closed = $this->createSubmittedItem($meeting, 'case2', false);
		$items = Server::get(AgendaItemService::class);
		// Only the committee's secretariat is told about submitted items.
		$submittedTo = Server::get(NotificationService::class)->secretariatUserIds($own->getId());
		$this->assertContains(self::$users['secretary'], $submittedTo);
		$this->assertNotContains(self::$users['secretary2'], $submittedTo);

		$this->expectDenied(fn () => $items->get($other, $closed->getUuid()), 'read closed item');
		$this->expectDenied(fn () => $items->approve($other, $public->getUuid()), 'approve item');
		$this->expectDenied(fn () => $items->reject($other, $public->getUuid(), 'Nej'), 'reject item');
		$this->expectDenied(fn () => $items->move($other, $public->getUuid(), 'down'), 'reorder');
		$this->expectDenied(fn () => $items->update($other, $public->getUuid(), ['title' => 'X']), 'edit item');
		$this->expectDenied(fn () => Server::get(ItemAccessService::class)->add($other, $closed->getUuid(), ['userId' => self::$users['politician2'], 'accessType' => 'grant']), 'item access');
		$awaiting = array_map(static fn ($i) => $i->getUuid(), $items->overview($other, 'awaiting'));
		$this->assertNotContains($public->getUuid(), $awaiting);
		$this->assertContains($public->getUuid(), array_map(static fn ($i) => $i->getUuid(), $items->overview($this->actor('secretary'), 'awaiting')));
		$taskMeetings = static fn (array $tasks) => array_map(static fn (array $t) => $t['meeting']['id'] ?? null, $tasks);
		$dashboard = Server::get(DashboardService::class);
		$this->assertNotContains($meeting->getUuid(), $taskMeetings($dashboard->tasks($other)));
		$this->assertContains($meeting->getUuid(), $taskMeetings($dashboard->tasks($this->actor('secretary'))));

		$agenda = Server::get(AgendaService::class);
		$this->expectDenied(fn () => $agenda->publish($other, $meeting->getUuid(), true), 'publish agenda');
		$agenda->publish($this->actor('secretary'), $meeting->getUuid(), true);
		$this->startMeeting($meeting);
		$treatments = Server::get(TreatmentService::class);
		$this->expectDenied(fn () => $treatments->registerDecision($other, $public->getUuid(), ['decisionType' => 'approved']), 'decision');
		$treatments->registerDecision($this->actor('secretary'), $public->getUuid(), ['decisionType' => 'approved']);
		$treatments->registerDecision($this->actor('secretary'), $closed->getUuid(), ['decisionType' => 'approved']);
		$this->expectDenied(fn () => Server::get(FollowUpService::class)->create($other, $public->getUuid(), ['title' => 'X']), 'follow-up');
		$protocols = Server::get(ProtocolService::class);
		$this->expectDenied(fn () => $protocols->generate($other, $meeting->getUuid()), 'generate protocol');
		$draft = $protocols->generate($this->actor('secretary'), $meeting->getUuid());
		$this->completeMeeting($meeting);
		$this->expectDenied(fn () => $protocols->approve($other, $draft->getUuid()), 'approve protocol');
		$this->expectDenied(fn () => $protocols->get($other, $draft->getUuid()), 'read protocol');
		$protocols->approve($this->actor('secretary'), $draft->getUuid());
		$this->expectDenied(fn () => Server::get(\OCA\OpenAgenda\Service\JournalizationService::class)->journalize($other, $draft->getUuid()), 'journalize');
		$this->expectDenied(fn () => Server::get(PublicationService::class)->publish($other, $meeting->getUuid()), 'make public');
		$snapshot = $agenda->getSnapshot($other, $agenda->listSnapshots($this->actor('secretary'), $meeting)[0]->getUuid());
		$closedEntry = array_values(array_filter($snapshot['content']['items'], static fn (array $e) => $e['uuid'] === $closed->getUuid()))[0];
		$this->assertTrue($closedEntry['restricted'] ?? false, 'closed item hidden in the sent-out agenda');

		// The audit log of the other secretary leaves out this committee's meetings.
		$audit = Server::get(AuditService::class)->findForCommittees($auth->managedCommitteeIds($other), null, null, $meeting->getUuid(), 50);
		$this->assertSame([], $audit);
		$this->assertNotSame([], Server::get(AuditService::class)->findForCommittees($auth->managedCommitteeIds($this->actor('secretary')), null, null, $meeting->getUuid(), 50));

		// Removing the group gives all secretaries access again.
		$committees->update($this->admin(), $own->getUuid(), ['secretariatGroup' => null]);
		$this->assertTrue($auth->managesCommittee($other, $own->getId()));
	}

	public function testSecretariatMembersAreListed(): void {
		$committees = Server::get(CommitteeService::class);
		$committee = $this->createCommittee('Sekretariatsliste');
		// Without an own group: everyone with the secretary role.
		$all = array_column($committees->secretariatMembers($this->actor('politician'), $committee->getUuid()), 'isSecretary', 'userId');
		$this->assertTrue($all[self::$users['secretary']]);
		$this->assertArrayNotHasKey(self::$users['caseworker'], $all);

		$group = Server::get(IGroupManager::class)->get(self::$group);
		$caseworker = Server::get(IUserManager::class)->get(self::$users['caseworker']);
		$group->addUser($caseworker);
		try {
			$committees->update($this->admin(), $committee->getUuid(), ['secretariatGroup' => self::$group]);
			// Every user of the app may see who forms the secretariat.
			$members = $committees->secretariatMembers($this->actor('politician'), $committee->getUuid());
			$byUser = array_column($members, 'isSecretary', 'userId');
			$this->assertCount(2, $members);
			$this->assertTrue($byUser[self::$users['secretary']]);
			$this->assertTrue($byUser[self::$users['caseworker']], 'Members of a secretariat group are secretaries');
		} finally {
			$group->removeUser($caseworker);
		}
	}

	public function testSecretariatGroupGivesAccessToTheApp(): void {
		$groupManager = Server::get(IGroupManager::class);
		$auth = Server::get(AuthorizationService::class);
		$appManager = Server::get(\OCP\App\IAppManager::class);
		$limit = $appManager->getAppRestriction('openagenda');
		$canUseApp = static fn (): bool => $auth->policy()->canUseApp($auth->actorFor(self::$users['nobody']));
		// A group of its own, so other tests' committees do not give access.
		$gid = self::$prefix . '_adgang';
		$groupManager->createGroup($gid)->addUser(Server::get(IUserManager::class)->get(self::$users['nobody']));
		try {
			$this->assertFalse($canUseApp());
			$committee = $this->createCommittee('Adgangsgrupper');
			Server::get(CommitteeService::class)->update($this->admin(), $committee->getUuid(), ['secretariatGroup' => $gid]);
			$this->assertTrue($canUseApp());
			Server::get(CommitteeService::class)->update($this->admin(), $committee->getUuid(), ['secretariatGroup' => null]);
			$this->assertFalse($canUseApp());
			$this->assertSame($limit, $appManager->getAppRestriction('openagenda'), 'Nextcloud\'s group limit would block the public portal');
		} finally {
			$groupManager->get($gid)?->delete();
		}
	}

	public function testMembershipPeriods(): void {
		$committee = $this->createCommittee('Valgperiode');
		$members = Server::get(CommitteeMemberService::class);
		$this->ensurePolitician('politician');
		$this->ensurePolitician('politician2');
		$change = LocalDate::fromTimestamp(time() + 5 * 86400);
		$before = LocalDate::fromTimestamp(time() + 4 * 86400);
		// The first member leaves after day 4, the second joins on day 5.
		$leaving = $members->add($this->actor('secretary'), $committee->getUuid(), ['userId' => self::$users['politician'], 'memberRole' => 'chair', 'validUntil' => $before]);
		$joining = $members->add($this->actor('secretary'), $committee->getUuid(), ['userId' => self::$users['politician2'], 'memberRole' => 'member', 'validFrom' => $change]);
		$this->expectThrows(ValidationException::class, fn () => $members->update($this->actor('secretary'), $committee->getUuid(), $leaving->getUuid(), ['validFrom' => $change, 'validUntil' => $before]));
		$this->expectThrows(ValidationException::class, fn () => $members->update($this->actor('secretary'), $committee->getUuid(), $leaving->getUuid(), ['validUntil' => '2026-02-30']));
		$view = Server::get(ViewBuilder::class);
		$this->assertTrue($view->committeeMember($leaving)['current']);
		$this->assertFalse($view->committeeMember($joining)['current'], 'starts in the future');

		$early = $this->createMeeting($committee, 3, 'Før skiftet');
		$late = $this->createMeeting($committee, 10, 'Efter skiftet');
		$earlyClosed = $this->createSubmittedItem($early, 'case2', false);
		$lateClosed = $this->createSubmittedItem($late, 'case2', false);
		$agenda = Server::get(AgendaService::class);
		$agenda->publish($this->actor('secretary'), $early->getUuid(), true);
		$agenda->publish($this->actor('secretary'), $late->getUuid(), true);

		// Closed items follow the membership on the day of the meeting.
		$items = Server::get(AgendaItemService::class);
		$this->assertSame($earlyClosed->getUuid(), $items->get($this->actor('politician'), $earlyClosed->getUuid())->getUuid());
		$this->expectThrows(NotFoundException::class, fn () => $items->get($this->actor('politician'), $lateClosed->getUuid()));
		$this->assertSame($lateClosed->getUuid(), $items->get($this->actor('politician2'), $lateClosed->getUuid())->getUuid());
		$this->expectThrows(NotFoundException::class, fn () => $items->get($this->actor('politician2'), $earlyClosed->getUuid()));

		// Signing: those who were members at the meeting.
		$this->startMeeting($early);
		Server::get(TreatmentService::class)->registerDecision($this->actor('secretary'), $earlyClosed->getUuid(), ['decisionType' => 'approved']);
		$this->completeMeeting($early);
		$protocols = Server::get(ProtocolService::class);
		$protocol = $protocols->approve($this->actor('secretary'), $protocols->generate($this->actor('secretary'), $early->getUuid())->getUuid());
		$signing = Server::get(ProtocolSignatureService::class);
		$status = $signing->status($this->actor('politician'), $protocol);
		$this->assertTrue($status['canSign']);
		$this->assertSame([self::$users['politician']], array_map(static fn (array $m) => $m['userId'], $status['members']));
		$this->expectThrows(ForbiddenException::class, fn () => $signing->sign($this->actor('politician2'), $protocol->getUuid()));
		$this->assertNotNull($signing->sign($this->actor('politician'), $protocol->getUuid()));

		// Ending the membership keeps the history; the role can be changed.
		$updated = $members->update($this->actor('secretary'), $committee->getUuid(), $joining->getUuid(), ['memberRole' => 'chair', 'validUntil' => LocalDate::fromTimestamp(time() + 30 * 86400)]);
		$this->assertSame('chair', $updated->getMemberRole());
		$this->assertSame($change, $updated->getValidFrom());
	}

	private function addMemberAs(Actor $actor, \OCA\OpenAgenda\Db\Committee $committee, string $role): void {
		$this->ensurePolitician($role);
		Server::get(CommitteeMemberService::class)->add($actor, $committee->getUuid(), ['userId' => self::$users[$role], 'memberRole' => 'member']);
	}
}
