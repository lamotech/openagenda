<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\Db\AuditEventMapper;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\InvalidTransitionException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Service\AgendaService;
use OCA\OpenAgenda\Service\DashboardService;
use OCA\OpenAgenda\Service\FollowUpService;
use OCA\OpenAgenda\Service\ItemAccessService;
use OCA\OpenAgenda\Service\ProtocolService;
use OCA\OpenAgenda\Service\ProtocolSignatureService;
use OCA\OpenAgenda\Service\SettingsService;
use OCA\OpenAgenda\Service\SigningMethodResolver;
use OCA\OpenAgenda\Service\TreatmentService;
use OCP\IDBConnection;
use OCP\Server;

/** v0.7: PDF protocol, electronic signatures and follow-up of decisions. */
final class ProtocolSigningFollowUpIntegrationTest extends IntegrationTestCase {
	/** @return array{0: \OCA\OpenAgenda\Db\Meeting, 1: \OCA\OpenAgenda\Db\AgendaItem, 2: \OCA\OpenAgenda\Db\AgendaItem, 3: \OCA\OpenAgenda\Db\Committee} */
	private function decidedMeeting(): array {
		$committee = $this->createCommittee('Underskrift ' . bin2hex(random_bytes(2)));
		$this->addMember($committee, 'politician', 'chair');
		$this->addMember($committee, 'politician2');
		$meeting = $this->createMeeting($committee, 3);
		$public = $this->createSubmittedItem($meeting, 'case1', true);
		$closed = $this->createSubmittedItem($meeting, 'case2', false);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
		$this->startMeeting($meeting);
		$treatments = Server::get(TreatmentService::class);
		$treatments->registerDecision($this->actor('secretary'), $public->getUuid(), ['decisionType' => 'approved', 'decisionText' => 'Godkendt med æøå.']);
		$treatments->registerDecision($this->actor('secretary'), $closed->getUuid(), ['decisionType' => 'approved', 'decisionText' => 'Købet godkendt.']);
		return [$meeting, $public, $closed, $committee];
	}

	public function testPdfAndSignatures(): void {
		[$meeting, , $closed] = $this->decidedMeeting();
		$protocols = Server::get(ProtocolService::class);
		$signing = Server::get(ProtocolSignatureService::class);
		Server::get(ItemAccessService::class)->add($this->actor('secretary'), $closed->getUuid(), [
			'userId' => self::$users['politician2'], 'accessType' => 'exclude', 'reason' => 'Inhabil (test)',
		]);
		$draft = $protocols->generate($this->actor('secretary'), $meeting->getUuid());
		$this->assertSame('markdown', $draft->getContentArray()['textFormat']);

		$pdf = $protocols->pdfFor($this->actor('secretary'), $draft, [])['pdf'];
		$this->assertStringStartsWith('%PDF-1.4', $pdf);
		$this->assertStringEndsWith("%%EOF\n", $pdf);
		$this->assertMatchesRegularExpression('/^beslutningsprotokol-[a-z0-9]+-underskrift-[0-9a-f]{4}-\d{4}-\d{2}-\d{2}-v1\.pdf$/', $protocols->filename($draft, 'pdf'));

		$this->assertFalse($signing->status($this->actor('politician'), $draft)['canSign'], 'drafts cannot be signed');
		$this->expectThrows(InvalidTransitionException::class, fn () => $signing->sign($this->actor('politician'), $draft->getUuid()));

		$this->completeMeeting($meeting);
		$approved = $protocols->approve($this->actor('secretary'), $draft->getUuid());

		// Only committee members; every member once.
		$this->expectThrows(ForbiddenException::class, fn () => $signing->sign($this->actor('secretary'), $approved->getUuid()));
		$this->expectThrows(ForbiddenException::class, fn () => $signing->sign($this->actor('caseworker'), $approved->getUuid()));
		$status = $signing->status($this->actor('politician'), $approved);
		$this->assertTrue($status['canSign']);
		$this->assertCount(2, $status['members']);

		// The member is asked to sign on the dashboard until they have signed.
		$dashboard = Server::get(DashboardService::class);
		$signTask = static fn (array $tasks) => array_values(array_filter($tasks, static fn (array $t) => $t['kind'] === 'protocol_signature' && $t['meeting']['id'] === $meeting->getUuid()));
		$this->assertCount(1, $signTask($dashboard->tasks($this->actor('politician'))));
		$this->assertCount(0, $signTask($dashboard->tasks($this->actor('secretary'))), 'only committee members');

		$signing->sign($this->actor('politician'), $approved->getUuid());
		$this->assertCount(0, $signTask($dashboard->tasks($this->actor('politician'))));
		$this->assertCount(1, $signTask($dashboard->tasks($this->actor('politician2'))));
		$this->expectThrows(ConflictException::class, fn () => $signing->sign($this->actor('politician'), $approved->getUuid()));
		$status = $signing->status($this->actor('politician'), $approved);
		$this->assertFalse($status['canSign']);
		$this->assertTrue($status['signed']);
		$this->assertCount(1, $status['signatures']);
		$this->assertTrue($status['signatures'][0]['valid']);
		$this->assertSame($approved->getContentHash(), Server::get(\OCA\OpenAgenda\Db\ProtocolSignatureMapper::class)->findByProtocol($approved->getId())[0]->getContentHash());
		$audit = Server::get(AuditEventMapper::class)->findFiltered('protocol', $approved->getUuid(), null, 20);
		$this->assertContains('protocol.signed', array_map(static fn ($e) => $e->getAction(), $audit));

		// A disqualified member gets a filtered PDF (the closed item is left out).
		$filtered = $protocols->pdfFor($this->actor('politician2'), $approved, $signing->forDocument($approved));
		$this->assertTrue($filtered['filtered']);
		$this->assertFalse($protocols->pdfFor($this->actor('secretary'), $approved, [])['filtered']);

		// A tampered protocol makes existing signatures invalid and blocks new ones.
		$db = Server::get(IDBConnection::class);
		$qb = $db->getQueryBuilder();
		$qb->update('oa_protocols')->set('content_hash', $qb->createNamedParameter(str_repeat('0', 64)))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($approved->getId())))->executeStatement();
		$tampered = $protocols->get($this->actor('secretary'), $approved->getUuid());
		$this->assertFalse($signing->status($this->actor('politician'), $tampered)['signatures'][0]['valid']);
		$this->expectThrows(ConflictException::class, fn () => $signing->sign($this->actor('politician2'), $approved->getUuid()));
	}

	public function testNewerApprovedVersionTakesOverSigning(): void {
		[$meeting] = $this->decidedMeeting();
		$protocols = Server::get(ProtocolService::class);
		$signing = Server::get(ProtocolSignatureService::class);
		$this->completeMeeting($meeting);
		$v1 = $protocols->approve($this->actor('secretary'), $protocols->generate($this->actor('secretary'), $meeting->getUuid())->getUuid());
		// A newer draft (correction in progress) does not block signing v1.
		$v2draft = $protocols->generate($this->actor('secretary'), $meeting->getUuid());
		$this->assertTrue($signing->status($this->actor('politician'), $v1)['canSign']);
		$v2 = $protocols->approve($this->actor('secretary'), $v2draft->getUuid());
		$this->assertFalse($signing->status($this->actor('politician'), $v1)['signable']);
		$this->expectThrows(InvalidTransitionException::class, fn () => $signing->sign($this->actor('politician'), $v1->getUuid()));
		$this->assertNotNull($signing->sign($this->actor('politician'), $v2->getUuid()));
	}

	/** v0.13: signing by declaration (logins without a Nextcloud password, OIDC/SAML). */
	public function testSigningByDeclaration(): void {
		[$meeting] = $this->decidedMeeting();
		$protocols = Server::get(ProtocolService::class);
		$signing = Server::get(ProtocolSignatureService::class);
		$this->completeMeeting($meeting);
		$approved = $protocols->approve($this->actor('secretary'), $protocols->generate($this->actor('secretary'), $meeting->getUuid())->getUuid());
		$politician = $this->actor('politician');
		$name = Server::get(\OCP\IUserManager::class)->getDisplayName(self::$users['politician']) ?? self::$users['politician'];
		$this->assertSame($name, $signing->status($politician, $approved)['signerName']);
		$hash = $approved->getContentHash();

		// The declaration must be ticked and the name must be the user's own.
		$this->expectThrows(ValidationException::class, fn () => $signing->signByDeclaration($politician, $approved->getUuid(), false, $name, $hash));
		$this->expectThrows(ValidationException::class, fn () => $signing->signByDeclaration($politician, $approved->getUuid(), true, '', $hash));
		$this->expectThrows(ValidationException::class, fn () => $signing->signByDeclaration($politician, $approved->getUuid(), true, 'Someone Else', $hash));
		// Only the version the user saw can be signed.
		$this->expectThrows(ConflictException::class, fn () => $signing->signByDeclaration($politician, $approved->getUuid(), true, $name, str_repeat('a', 64)));
		// Only committee members, as with the password.
		$this->expectThrows(ForbiddenException::class, fn () => $signing->signByDeclaration($this->actor('secretary'), $approved->getUuid(), true, $name, $hash));
		$this->assertFalse($signing->status($politician, $approved)['signed']);

		// Case and spacing do not matter.
		$signing->signByDeclaration($politician, $approved->getUuid(), true, '  ' . mb_strtoupper($name) . ' ', $hash);
		$status = $signing->status($politician, $approved);
		$this->assertTrue($status['signed']);
		$this->assertSame('declaration', $status['signatures'][0]['method']);
		$this->assertTrue($status['signatures'][0]['valid']);
		$this->assertSame('declaration', $signing->forDocument($approved)[0]['method']);
		$this->expectThrows(ConflictException::class, fn () => $signing->signByDeclaration($politician, $approved->getUuid(), true, $name, $hash));

		// A password signature is recorded as such.
		$signing->sign($this->actor('politician2'), $approved->getUuid());
		$methods = array_column($signing->forDocument($approved), 'method', 'name');
		$this->assertSame(['declaration', 'password'], [$methods[$name], $methods[Server::get(\OCP\IUserManager::class)->getDisplayName(self::$users['politician2']) ?? self::$users['politician2']]]);
	}

	public function testSigningMethodSetting(): void {
		$settings = Server::get(SettingsService::class);
		$resolver = Server::get(SigningMethodResolver::class);
		$session = Server::get(\OCP\IUserSession::class);
		$previous = $session->getUser();
		$session->setUser(Server::get(\OCP\IUserManager::class)->get(self::$users['politician']));
		try {
			$this->assertSame('auto', $settings->getAll()['signingMethod']);
			// A user from the database backend can confirm the password.
			$this->assertSame(SigningMethodResolver::METHOD_PASSWORD, $resolver->forCurrentUser());
			$this->expectThrows(ValidationException::class, fn () => $settings->update(['signingMethod' => 'qualified']));
			$this->assertSame('declaration', $settings->update(['signingMethod' => 'declaration'])['signingMethod']);
			$this->assertSame(SigningMethodResolver::METHOD_DECLARATION, $resolver->forCurrentUser());
		} finally {
			$settings->update(['signingMethod' => 'auto']);
			$session->setUser($previous);
		}
		// Without a logged-in user, no password can be confirmed.
		$session->setUser(null);
		try {
			$this->assertSame(SigningMethodResolver::METHOD_DECLARATION, $resolver->forCurrentUser());
		} finally {
			$session->setUser($previous);
		}
	}

	public function testFollowUps(): void {
		[$meeting, $public, $closed] = $this->decidedMeeting();
		$service = Server::get(FollowUpService::class);
		$undecided = $this->createSubmittedItem($this->createMeeting($this->createCommittee('Uden beslutning'), 9));
		$this->expectThrows(InvalidTransitionException::class, fn () => $service->create($this->actor('secretary'), $undecided->getUuid(), ['title' => 'X']));
		$this->expectThrows(ForbiddenException::class, fn () => $service->create($this->actor('politician'), $public->getUuid(), ['title' => 'X']));
		$this->expectThrows(ValidationException::class, fn () => $service->create($this->actor('secretary'), $public->getUuid(), ['title' => '', 'dueDate' => '2026-02-30', 'responsibleUserId' => 'no-such-user']));

		$followUp = $service->create($this->actor('secretary'), $public->getUuid(), [
			'title' => 'Udarbejd tidsplan', 'description' => 'Senest til næste møde.',
			'responsibleUserId' => self::$users['caseworker2'], 'dueDate' => '2000-01-01',
		]);
		$this->assertSame('open', $followUp->getStatus());
		$this->assertTrue($service->isOverdue($followUp));
		$this->assertCount(1, $service->listForItem($this->actor('politician'), $public->getUuid()));

		// The responsible user: status and note only, never the task itself.
		$this->expectThrows(ForbiddenException::class, fn () => $service->update($this->actor('caseworker2'), $followUp->getUuid(), ['title' => 'Andet']));
		$this->expectThrows(ValidationException::class, fn () => $service->update($this->actor('caseworker2'), $followUp->getUuid(), ['status' => 'cancelled']));
		$this->expectThrows(NotFoundException::class, fn () => $service->update($this->actor('caseworker'), $followUp->getUuid(), ['status' => 'done']));
		$done = $service->update($this->actor('caseworker2'), $followUp->getUuid(), ['status' => 'done', 'statusNote' => 'Tidsplan sendt.']);
		$this->assertSame('done', $done->getStatus());
		$this->assertSame(self::$users['caseworker2'], $done->getCompletedBy());
		$this->assertNotNull($done->getCompletedAt());
		$this->assertFalse($service->isOverdue($done));
		$reopened = $service->update($this->actor('secretary'), $followUp->getUuid(), ['status' => 'in_progress', 'dueDate' => null]);
		$this->assertNull($reopened->getCompletedAt());
		$this->assertNull($reopened->getDueDate());

		// Overview: the responsible user sees their task even on a closed item, but cannot open the item.
		$closedTask = $service->create($this->actor('secretary'), $closed->getUuid(), ['title' => 'Tinglysning', 'responsibleUserId' => self::$users['caseworker2'], 'dueDate' => '2000-01-02']);
		$mine = $service->overview($this->actor('caseworker2'), FollowUpService::FILTER_MINE);
		$ids = array_map(static fn ($r) => $r['followUp']->getUuid(), $mine);
		$this->assertContains($closedTask->getUuid(), $ids);
		$row = array_values(array_filter($mine, static fn ($r) => $r['followUp']->getUuid() === $closedTask->getUuid()))[0];
		$this->assertFalse($row['canReadItem']);
		$this->assertNotNull($row['decisionLabel']);
		// Others without access to the closed item (here: a disqualified member) do not see it at all.
		Server::get(ItemAccessService::class)->add($this->actor('secretary'), $closed->getUuid(), [
			'userId' => self::$users['politician2'], 'accessType' => 'exclude', 'reason' => 'Inhabil (test)',
		]);
		$others = array_map(static fn ($r) => $r['followUp']->getUuid(), $service->overview($this->actor('politician2'), FollowUpService::FILTER_ALL));
		$this->assertContains($followUp->getUuid(), $others, 'the public item stays visible');
		$this->assertNotContains($closedTask->getUuid(), $others);
		$this->assertContains($closedTask->getUuid(), array_map(static fn ($r) => $r['followUp']->getUuid(), $service->overview($this->actor('secretary'), FollowUpService::FILTER_OVERDUE)));
		$counts = $service->countsFor($this->actor('caseworker2'));
		$this->assertSame(2, $counts['mine']);
		$this->assertSame(1, $counts['mineOverdue']);
		$this->assertNull($counts['overdue']);
		$this->expectThrows(ValidationException::class, fn () => $service->overview($this->actor('secretary'), 'whatever'));

		$audit = array_map(static fn ($e) => $e->getAction(), Server::get(AuditEventMapper::class)->findFiltered('agenda_item', $public->getUuid(), null, 50));
		$this->assertContains('follow_up.created', $audit);
		$this->assertContains('follow_up.status_changed', $audit);

		$this->expectThrows(ForbiddenException::class, fn () => $service->delete($this->actor('caseworker2'), $closedTask->getUuid()));
		$service->delete($this->actor('secretary'), $closedTask->getUuid());
		$this->assertCount(0, $service->listForItem($this->actor('secretary'), $closed->getUuid()));
	}
}
