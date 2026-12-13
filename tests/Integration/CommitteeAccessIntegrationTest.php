<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\Db\AuditEventMapper;
use OCA\OpenAgenda\Db\PoliticianMapper;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Service\AgendaItemService;
use OCA\OpenAgenda\Service\AgendaService;
use OCA\OpenAgenda\Service\CommitteeMemberService;
use OCA\OpenAgenda\Service\CommitteeService;
use OCA\OpenAgenda\Service\ItemAccessService;
use OCA\OpenAgenda\Service\MeetingService;
use OCA\OpenAgenda\Service\PoliticianService;
use OCA\OpenAgenda\Service\ProtocolService;
use OCA\OpenAgenda\Service\TreatmentService;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\IUserManager;
use OCP\Server;

/**
 * Committee membership, explicit grants and exclusions (disqualification) for closed items.
 */
final class CommitteeAccessIntegrationTest extends IntegrationTestCase {
	private function items(): AgendaItemService {
		return Server::get(AgendaItemService::class);
	}

	private function rules(): ItemAccessService {
		return Server::get(ItemAccessService::class);
	}

	/** A sent-out meeting with one public and one closed item. */
	private function sentOutMeeting(string $name): array {
		$committee = $this->createCommittee($name, 'city_council');
		$meeting = $this->createMeeting($committee, 7);
		$public = $this->createSubmittedItem($meeting, 'case1', true);
		$closed = $this->createSubmittedItem($meeting, 'case2', false);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
		$meeting = Server::get(MeetingService::class)->get($this->actor('secretary'), $meeting->getUuid());
		return [$committee, $meeting, $public, $closed];
	}

	private function titles(string $role, $meeting): array {
		return array_map(static fn ($i) => $i->getTitle(), $this->items()->listForMeeting($this->actor($role), $meeting));
	}

	public function testOnlyCommitteeMembersReadClosedItems(): void {
		[$committee, $meeting, , $closed] = $this->sentOutMeeting('Medlemskab');

		$this->assertSame(['Punkt case1'], $this->titles('politician', $meeting), 'non-member sees only the public item');
		try {
			$this->items()->get($this->actor('politician'), $closed->getUuid());
			$this->fail('non-member must not read the closed item');
		} catch (NotFoundException) {
		}

		$member = $this->addMember($committee, 'politician', 'chair');
		$this->assertSame(['Punkt case1', 'Punkt case2'], $this->titles('politician', $meeting));
		$members = Server::get(CommitteeMemberService::class)->list($this->actor('politician'), $committee->getUuid());
		$this->assertSame('chair', $members[0]->getMemberRole());

		Server::get(CommitteeMemberService::class)->remove($this->actor('secretary'), $committee->getUuid(), $member->getUuid());
		$this->assertSame(['Punkt case1'], $this->titles('politician', $meeting), 'access ends with the membership');
	}

	public function testGrantAndExclusion(): void {
		[$committee, $meeting, $public, $closed] = $this->sentOutMeeting('Regler');
		$this->addMember($committee, 'politician');

		// Grant: another caseworker may read the closed item.
		$this->rules()->add($this->actor('secretary'), $closed->getUuid(), ['userId' => self::$users['caseworker2'], 'accessType' => 'grant']);
		$this->assertSame($closed->getUuid(), $this->items()->get($this->actor('caseworker2'), $closed->getUuid())->getUuid());

		// Exclusion (inhabilitet) overrides membership for the closed item, not for the public one.
		try {
			$this->rules()->add($this->actor('secretary'), $closed->getUuid(), ['userId' => self::$users['politician'], 'accessType' => 'exclude']);
			$this->fail('an exclusion needs a reason');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey('reason', $e->getErrors());
		}
		$rule = $this->rules()->add($this->actor('secretary'), $closed->getUuid(), [
			'userId' => self::$users['politician'], 'accessType' => 'exclude', 'reason' => 'Nær familie til sælger (FØLSOMT)',
		]);
		$this->assertSame(['Punkt case1'], $this->titles('politician', $meeting));
		$this->rules()->add($this->actor('secretary'), $public->getUuid(), ['userId' => self::$users['politician'], 'accessType' => 'exclude', 'reason' => 'Inhabil']);
		$this->assertSame(['Punkt case1'], $this->titles('politician', $meeting), 'public item remains readable');

		// Snapshot shows a placeholder for the excluded member.
		$snapshot = Server::get(AgendaService::class)->getSnapshot($this->actor('politician'), $this->latestSnapshotUuid($meeting));
		$this->assertTrue($snapshot['content']['items'][1]['restricted']);

		// The audit log records who and what, but not the (possibly sensitive) reason.
		$events = Server::get(AuditEventMapper::class)->findFiltered('agenda_item', $closed->getUuid(), null);
		$json = json_encode(array_map(static fn ($e) => $e->getMetadataArray(), $events), JSON_UNESCAPED_UNICODE);
		$this->assertStringContainsString(self::$users['politician'], $json);
		$this->assertStringNotContainsString('FØLSOMT', $json);

		try {
			$this->rules()->add($this->actor('secretary'), $closed->getUuid(), ['userId' => self::$users['politician'], 'accessType' => 'grant']);
			$this->fail('one rule per user and item');
		} catch (ConflictException) {
		}
		$this->rules()->remove($this->actor('secretary'), $closed->getUuid(), $rule->getUuid());
		$this->assertCount(2, $this->titles('politician', $meeting));
	}

	public function testProtocolIsFilteredPerViewerAndRecordsDisqualification(): void {
		[$committee, $meeting, $public, $closed] = $this->sentOutMeeting('Protokoladgang');
		$this->addMember($committee, 'politician');
		$this->rules()->add($this->actor('secretary'), $closed->getUuid(), ['userId' => self::$users['politician'], 'accessType' => 'exclude', 'reason' => 'Inhabil']);
		$this->startMeeting($meeting);
		foreach ([$public, $closed] as $item) {
			Server::get(TreatmentService::class)->registerDecision($this->actor('secretary'), $item->getUuid(), ['decisionType' => 'approved', 'decisionText' => 'Besluttet ' . $item->getTitle()]);
		}
		$this->completeMeeting($meeting);
		$protocols = Server::get(ProtocolService::class);
		$protocol = $protocols->approve($this->actor('secretary'), $protocols->generate($this->actor('secretary'), $meeting->getUuid())->getUuid());

		// Official protocol records the disqualified member (display name, no reason).
		$displayName = Server::get(IUserManager::class)->getDisplayName(self::$users['politician']);
		$this->assertSame([$displayName], $protocol->getContentArray()['items'][1]['disqualified']);
		$official = $protocols->htmlFor($this->actor('secretary'), $protocol);
		$this->assertFalse($official['filtered']);
		$this->assertStringContainsString('Inhabil', $official['html']);
		$this->assertStringContainsString('Besluttet Punkt case2', $official['html']);

		// The excluded member gets a filtered rendering without the closed item.
		$view = $protocols->htmlFor($this->actor('politician'), $protocol);
		$this->assertTrue($view['filtered']);
		$this->assertStringContainsString('Besluttet Punkt case1', $view['html']);
		$this->assertStringNotContainsString('Besluttet Punkt case2', $view['html']);
		$this->assertStringContainsString('Filtreret visning', $view['html']);
		$this->assertTrue($protocols->verify($protocol), 'stored protocol unchanged');

		// Rules are frozen once the protocol is approved.
		$this->expectException(ConflictException::class);
		$this->rules()->add($this->actor('secretary'), $public->getUuid(), ['userId' => self::$users['caseworker2'], 'accessType' => 'grant']);
	}

	public function testManagementIsRestrictedAndValidated(): void {
		$committee = $this->createCommittee('Administration');
		$members = Server::get(CommitteeMemberService::class);
		foreach (['caseworker', 'politician', 'nobody'] as $role) {
			try {
				$members->add($this->actor($role), $committee->getUuid(), ['userId' => self::$users['politician'], 'memberRole' => 'member']);
				$this->fail($role . ' must not manage members');
			} catch (ForbiddenException) {
				$this->addToAssertionCount(1);
			}
		}
		try {
			$members->add($this->actor('secretary'), $committee->getUuid(), ['userId' => 'no-such-user-' . self::$prefix, 'memberRole' => 'boss']);
			$this->fail('validation');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey('userId', $e->getErrors());
			$this->assertArrayHasKey('memberRole', $e->getErrors());
		}
		$this->addMember($committee, 'politician');
		try {
			$this->addMember($committee, 'politician');
			$this->fail('duplicate membership');
		} catch (ConflictException) {
		}
		// A committee without meetings can be deleted together with its memberships.
		Server::get(CommitteeService::class)->delete($this->actor('secretary'), $committee->getUuid());
		$this->expectException(NotFoundException::class);
		Server::get(CommitteeService::class)->get($this->actor('secretary'), $committee->getUuid());
	}

	public function testUpgradeAddsExistingPoliticiansToTheGroup(): void {
		// A politician registered before registration added users to the group.
		// Same party as in testMembersAreSortedByRoleAndTakeThePartyFromThePolitician (registration is idempotent).
		$politician = $this->ensurePolitician('nobody', Server::get(PoliticianService::class)->parties($this->actor('politician'))[0]->getUuid());
		$gid = Server::get(\OCA\OpenAgenda\Service\SettingsService::class)->getGroupForRole(\OCA\OpenAgenda\Domain\Role::Politician);
		$groupManager = Server::get(\OCP\IGroupManager::class);
		$user = Server::get(\OCP\IUserManager::class)->get(self::$users['nobody']);
		$groupManager->get($gid)->removeUser($user);
		$this->assertFalse($groupManager->isInGroup($user->getUID(), $gid));

		$this->assertGreaterThanOrEqual(1, Server::get(PoliticianService::class)->addAllToPoliticianGroup());
		$this->assertTrue($groupManager->isInGroup($user->getUID(), $gid));
		$this->assertSame($user->getUID(), $politician->getUserId());
	}

	public function testMembersAreSortedByRoleAndTakeThePartyFromThePolitician(): void {
		$committee = $this->createCommittee('Sortering');
		$politicians = Server::get(PoliticianService::class);
		$parties = $politicians->parties($this->actor('politician'));
		$this->assertSame(['Socialdemokratiet', 'A', 'S'], [$parties[0]->getName(), $parties[0]->getListLetter(), $parties[0]->getGroupLetter()]);
		$venstre = array_values(array_filter($parties, static fn ($p) => $p->getListLetter() === 'V'))[0];

		// Only registered politicians can become members.
		$members = Server::get(CommitteeMemberService::class);
		$secretary = $this->actor('secretary');
		try {
			$members->add($secretary, $committee->getUuid(), ['userId' => self::$users['caseworker2'], 'memberRole' => 'member']);
			$this->fail('not a politician');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey('userId', $e->getErrors());
		}

		$this->ensurePolitician('caseworker');
		$this->ensurePolitician('caseworker2');
		$this->ensurePolitician('nobody', $parties[0]->getUuid());
		$this->ensurePolitician('politician');
		// Registering a politician adds the user to the politician role's group.
		$politicianGroup = Server::get(\OCA\OpenAgenda\Service\SettingsService::class)->getGroupForRole(\OCA\OpenAgenda\Domain\Role::Politician);
		$this->assertTrue(Server::get(\OCP\IGroupManager::class)->isInGroup(self::$users['nobody'], $politicianGroup));
		$members->add($secretary, $committee->getUuid(), ['userId' => self::$users['caseworker'], 'memberRole' => 'substitute']);
		$members->add($secretary, $committee->getUuid(), ['userId' => self::$users['caseworker2'], 'memberRole' => 'member']);
		$members->add($secretary, $committee->getUuid(), ['userId' => self::$users['nobody'], 'memberRole' => 'chair']);
		$members->add($secretary, $committee->getUuid(), ['userId' => self::$users['politician'], 'memberRole' => 'vice_chair']);

		$list = $members->list($this->actor('politician'), $committee->getUuid());
		$this->assertSame(['chair', 'vice_chair', 'member', 'substitute'], array_map(static fn ($m) => $m->getMemberRole(), $list));

		// The party is edited once on the politician and shown in every committee.
		$politician = Server::get(PoliticianMapper::class)->findByUserId(self::$users['politician']);
		$politicians->update($secretary, $politician->getUuid(), ['partyId' => $venstre->getUuid()]);
		$view = Server::get(ViewBuilder::class);
		$this->assertSame('Socialdemokratiet', $view->committeeMember($list[0])['party']['name']);
		$this->assertSame('Venstre, Danmarks Liberale Parti', $view->committeeMember($list[1])['party']['name']);
		$this->assertNull($view->committeeMember($list[2])['party'], 'party is optional');

		// Registered politicians get the politician role (here: the user without groups).
		$this->assertTrue($this->actor('nobody')->has(\OCA\OpenAgenda\Domain\Role::Politician));

		// A politician who is a member cannot be removed; after leaving the committee they can.
		$member = Server::get(PoliticianMapper::class)->findByUserId(self::$users['caseworker2']);
		try {
			$politicians->remove($secretary, $member->getUuid());
			$this->fail('still a member');
		} catch (ConflictException $e) {
			$this->assertStringContainsString($committee->getName(), $e->getMessage());
		}
		$members->remove($secretary, $committee->getUuid(), $list[2]->getUuid());
		$politicians->remove($secretary, $member->getUuid());
		$this->assertNull(Server::get(PoliticianMapper::class)->findByUserId(self::$users['caseworker2']));

		try {
			$politicians->add($this->actor('caseworker2'), ['userId' => self::$users['secretary']]);
			$this->fail('only the secretariat manages politicians');
		} catch (ForbiddenException) {
		}
		try {
			$politicians->add($secretary, ['userId' => self::$users['caseworker'], 'partyId' => $venstre->getUuid()]);
			$this->fail('duplicate politician');
		} catch (ConflictException) {
		}
		try {
			$politicians->add($secretary, ['userId' => self::$users['secretary'], 'partyId' => '00000000-0000-4000-8000-000000000000']);
			$this->fail('unknown party');
		} catch (ValidationException $e) {
			$this->assertArrayHasKey('partyId', $e->getErrors());
		}
	}

	private function latestSnapshotUuid($meeting): string {
		return Server::get(AgendaService::class)->listSnapshots($this->actor('secretary'), $meeting)[0]->getUuid();
	}
}
