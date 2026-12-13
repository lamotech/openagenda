<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Integration;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Db\AgendaSnapshotMapper;
use OCA\OpenAgenda\Db\AuditEventMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseFileContent;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterInterface;
use OCA\OpenAgenda\Service\AgendaItemService;
use OCA\OpenAgenda\Service\AgendaService;
use OCA\OpenAgenda\Service\AttachmentService;
use OCA\OpenAgenda\Service\AuditService;
use OCA\OpenAgenda\Service\ItemAccessService;
use OCA\OpenAgenda\Service\PublicationService;
use OCA\OpenAgenda\Service\PublicAttachmentService;
use OCA\OpenAgenda\Service\SettingsService;
use OCP\IAppConfig;
use OCP\Server;

/**
 * Internal and public attachment download (v0.6) with the simulated OpenCase:
 * public = everyone, internal = logged-in users, confidential = secretariat.
 */
final class AttachmentIntegrationTest extends IntegrationTestCase {
	private function service(): AttachmentService {
		return Server::get(AttachmentService::class);
	}

	private function read($content): string {
		$data = stream_get_contents($content->stream);
		fclose($content->stream);
		return $data;
	}

	public function testInternalDownloadNeedsItemAndDocumentAccess(): void {
		$committee = $this->createCommittee('Bilag');
		$this->addMember($committee, 'politician');
		$meeting = $this->createMeeting($committee, 9);
		// The secretariat attaches the confidential document (the caseworker may not read it).
		$items = Server::get(\OCA\OpenAgenda\Service\AgendaItemService::class);
		$item = $items->create($this->actor('secretary'), [
			'meetingId' => $meeting->getUuid(), 'title' => 'Punkt med bilag', 'opencaseCaseId' => self::caseId('case1'),
			'presentation' => 'Sagsfremstilling', 'recommendation' => 'Indstilling', 'isPublic' => true,
			'attachments' => [self::docId('doc-internal'), self::docId('doc-confidential')],
		]);
		$items->submit($this->actor('secretary'), $item->getUuid());
		$closed = $this->createSubmittedItem($meeting, 'case1', false, [self::docId('doc-internal')]);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);

		// Member, internal document: listed and downloadable, pinned version known.
		$files = $this->service()->files($this->actor('politician'), $item->getUuid(), self::docId('doc-internal'));
		$this->assertCount(1, $files['files']);
		$this->assertSame(2, $files['sentOutVersion']['versionNumber']);
		$this->assertFalse($files['changedSinceSentOut']);
		$content = $this->service()->open($this->actor('politician'), $item->getUuid(), self::docId('doc-internal'), $files['files'][0]->id);
		$this->assertStringContainsString('Internt testnotat', $this->read($content));

		$audit = Server::get(AuditEventMapper::class)->findFiltered('agenda_item', $item->getUuid(), null, 50);
		$this->assertContains('attachment.downloaded', array_map(static fn ($e) => $e->getAction(), $audit));

		// Confidential document: OpenCase says no to the politician, yes to the secretariat.
		try {
			$this->service()->files($this->actor('politician'), $item->getUuid(), self::docId('doc-confidential'));
			$this->fail('OpenCase access is required');
		} catch (ForbiddenException) {
		}
		$secretaryFiles = $this->service()->files($this->actor('secretary'), $item->getUuid(), self::docId('doc-confidential'));
		$this->assertCount(1, $secretaryFiles['files']);
		try {
			$this->service()->open($this->actor('politician'), $item->getUuid(), self::docId('doc-confidential'), $secretaryFiles['files'][0]->id);
			$this->fail('a known file id does not bypass OpenCase');
		} catch (NotFoundException) {
		}

		// Only documents attached to the item, and only files of that document.
		try {
			$this->service()->files($this->actor('secretary'), $item->getUuid(), self::docId('doc-public'));
			$this->fail('not attached to the item');
		} catch (NotFoundException) {
		}
		try {
			$this->service()->open($this->actor('secretary'), $item->getUuid(), self::docId('doc-internal'), $secretaryFiles['files'][0]->id);
			$this->fail('file of another document');
		} catch (NotFoundException) {
		}

		// Closed item: non-members, and disqualified members, cannot reach its attachments.
		try {
			$this->service()->files($this->actor('caseworker2'), $closed->getUuid(), self::docId('doc-internal'));
			$this->fail('no access to the closed item');
		} catch (NotFoundException) {
		}
		Server::get(ItemAccessService::class)->add($this->actor('secretary'), $item->getUuid(), [
			'userId' => self::$users['politician'], 'accessType' => 'exclude', 'reason' => 'Inhabil (test)',
		]);
		$this->assertCount(1, $this->service()->files($this->actor('politician'), $item->getUuid(), self::docId('doc-internal'))['files'], 'exclusion does not hide a public item');
		Server::get(ItemAccessService::class)->add($this->actor('secretary'), $closed->getUuid(), [
			'userId' => self::$users['politician'], 'accessType' => 'exclude', 'reason' => 'Inhabil (test)',
		]);
		$this->expectException(NotFoundException::class);
		$this->service()->files($this->actor('politician'), $closed->getUuid(), self::docId('doc-internal'));
	}

	public function testPublicDownloadOnlyForPublishedPublicAttachments(): void {
		$meeting = $this->createMeeting($this->createCommittee('Offentlige bilag', 'city_council'), 8);
		$this->createSubmittedItem($meeting, 'case1', true, [self::docId('doc-internal'), self::docId('doc-public')]);
		$this->createSubmittedItem($meeting, 'case1', false, [self::docId('doc-public')]);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);
		$public = Server::get(PublicAttachmentService::class);

		// Not made public yet.
		$this->assertNotFound(fn () => $public->files($meeting->getUuid(), 1, 0));

		$publication = Server::get(PublicationService::class)->publish($this->actor('secretary'), $meeting->getUuid());
		$files = $public->files($meeting->getUuid(), 1, 0);
		$this->assertSame('Offentligt testbilag', $files['title'], 'index 0 is the first PUBLIC attachment');
		$content = $public->open($meeting->getUuid(), 1, 0, $files['files'][0]->id);
		$this->assertStringContainsString('Offentligt testbilag', $this->read($content));

		$this->assertNotFound(fn () => $public->files($meeting->getUuid(), 1, 1), 'the internal attachment is not listed');
		$this->assertNotFound(fn () => $public->files($meeting->getUuid(), 2, 0), 'closed item, even with a public document');
		$this->assertNotFound(fn () => $public->open($meeting->getUuid(), 1, 0, self::docId('doc-internal') . '-file1'), 'file of another document');
		$this->assertNotFound(fn () => $public->files('not-a-uuid', 1, 0));

		Server::get(PublicationService::class)->withdraw($this->actor('secretary'), $publication->getUuid());
		$this->assertNotFound(fn () => $public->files($meeting->getUuid(), 1, 0), 'withdrawn');
	}

	/**
	 * Committee member rule (setting, off by default). The simulated OpenCase lets
	 * every logged-in user read internal documents, so this test wraps it in an
	 * OpenCase where nobody has personal access; only delegated reads work.
	 */
	public function testCommitteeMembersMayUseTheAgendaWhenSwitchedOn(): void {
		$committee = $this->createCommittee('Delegerede bilag');
		$this->addMember($committee, 'politician');
		$this->addMember($committee, 'secretary'); // a member who can also see items not yet sent out
		$meeting = $this->createMeeting($committee, 10);
		$items = Server::get(AgendaItemService::class);
		$item = $items->create($this->actor('secretary'), [
			'meetingId' => $meeting->getUuid(), 'title' => 'Punkt med bilag', 'opencaseCaseId' => self::caseId('case1'),
			'presentation' => 'Sagsfremstilling', 'recommendation' => 'Indstilling', 'isPublic' => true,
			'attachments' => [self::docId('doc-internal'), self::docId('doc-confidential')],
		]);
		$items->submit($this->actor('secretary'), $item->getUuid());
		$closed = $this->createSubmittedItem($meeting, 'case1', false, [self::docId('doc-internal')]);
		$unsent = $this->createSubmittedItem($this->createMeeting($committee, 11), 'case1', true, [self::docId('doc-internal')]);
		Server::get(AgendaService::class)->publish($this->actor('secretary'), $meeting->getUuid(), true);

		$service = $this->serviceWithoutPersonalOpenCaseAccess();
		$politician = $this->actor('politician');
		$internal = self::docId('doc-internal');
		$appConfig = Server::get(IAppConfig::class);
		try {
			// Off (default): OpenCase decides alone.
			$this->assertForbidden(fn () => $service->files($politician, $item->getUuid(), $internal), 'setting off');

			$settings = Server::get(SettingsService::class);
			$this->assertFalse($settings->getAll()['attachments']['memberAccess']);
			try {
				$settings->update(['attachments' => ['memberAccess' => 'yes']]);
				$this->fail('only booleans');
			} catch (\OCA\OpenAgenda\Domain\Exception\ValidationException) {
			}
			$this->assertTrue($settings->update(['attachments' => ['memberAccess' => true]])['attachments']['memberAccess']);
			$files = $service->files($politician, $item->getUuid(), $internal);
			$this->assertTrue($files['viaAgenda']);
			$this->assertCount(1, $files['files']);
			$this->assertSame(2, $files['currentVersion']['versionNumber']);
			$this->assertFalse($files['changedSinceSentOut']);
			$content = $service->open($politician, $item->getUuid(), $internal, $files['files'][0]->id);
			$this->assertStringContainsString('Internt testnotat', $this->read($content));
			$audit = Server::get(AuditEventMapper::class)->findFiltered('agenda_item', $item->getUuid(), null, 50);
			$downloads = array_values(array_filter($audit, static fn ($e) => $e->getAction() === 'attachment.downloaded'));
			$this->assertTrue(json_decode($downloads[0]->getMetadata() ?? '{}', true)['viaAgenda'] ?? false, 'audit says "via the agenda"');

			// Never confidential documents; never non-members; only sent-out items.
			$this->assertForbidden(fn () => $service->files($politician, $item->getUuid(), self::docId('doc-confidential')), 'confidential');
			$this->assertForbidden(fn () => $service->files($this->actor('caseworker2'), $item->getUuid(), $internal), 'not a member');
			$this->assertNotFound(fn () => $service->files($politician, $unsent->getUuid(), $internal), 'politicians do not see items before send-out');
			$this->assertForbidden(fn () => $service->files($this->actor('secretary'), $unsent->getUuid(), $internal), 'agenda not sent out');
			$this->assertCount(1, $service->files($this->actor('secretary'), $item->getUuid(), $internal)['files'], 'any member, not only politicians');
			$this->assertCount(1, $service->files($politician, $closed->getUuid(), $internal)['files'], 'members may read closed items');

			// Disqualification still wins (the item itself is hidden).
			Server::get(ItemAccessService::class)->add($this->actor('secretary'), $closed->getUuid(), [
				'userId' => self::$users['politician'], 'accessType' => 'exclude', 'reason' => 'Inhabil (test)',
			]);
			$this->assertNotFound(fn () => $service->files($politician, $closed->getUuid(), $internal), 'disqualified');
			$this->assertNotFound(fn () => $service->open($politician, $closed->getUuid(), $internal, $files['files'][0]->id), 'disqualified download');
		} finally {
			$appConfig->deleteKey(Application::APP_ID, SettingsService::KEY_MEMBER_ATTACHMENT_ACCESS);
		}
	}

	private function serviceWithoutPersonalOpenCaseAccess(): AttachmentService {
		$mock = Server::get(OpenCaseAdapterInterface::class);
		$noPersonalAccess = new class($mock) implements OpenCaseAdapterInterface {
			public function __construct(
				private OpenCaseAdapterInterface $inner,
			) {
			}
			public function getName(): string {
				return 'test';
			}
			public function searchCases(string $query, ?string $userId, int $limit = 20): array {
				return [];
			}
			public function getCase(string $caseId, ?string $userId): ?\OCA\OpenAgenda\OpenCase\Dto\OpenCaseCase {
				return null;
			}
			public function listDocuments(string $caseId, ?string $userId): array {
				return [];
			}
			public function getDocument(string $documentId, ?string $userId): ?\OCA\OpenAgenda\OpenCase\Dto\OpenCaseDocument {
				return null;
			}
			public function listDocumentVersions(string $documentId, ?string $userId): array {
				return [];
			}
			public function canAccessDocument(?string $userId, string $documentId): bool {
				return false;
			}
			public function listDocumentFiles(string $documentId, ?string $userId): ?array {
				return null;
			}
			public function openDocumentFile(string $documentId, string $fileId, ?string $userId): ?OpenCaseFileContent {
				return null;
			}
			public function listDocumentFilesDelegated(string $documentId, string $userId): ?array {
				return $this->inner->listDocumentFilesDelegated($documentId, $userId);
			}
			public function openDocumentFileDelegated(string $documentId, string $fileId, string $userId): ?OpenCaseFileContent {
				return $this->inner->openDocumentFileDelegated($documentId, $fileId, $userId);
			}
			public function caseUrl(string $caseId, string $userId): ?string {
				return null;
			}
			public function documentUrl(string $documentId, string $userId): ?string {
				return null;
			}
			public function officeViewerUrl(string $documentId, string $fileId, string $userId): ?string {
				return null;
			}
			public function journalize(\OCA\OpenAgenda\OpenCase\Dto\JournalizationRequest $request): \OCA\OpenAgenda\OpenCase\Dto\JournalizationResult {
				throw new \LogicException('not used');
			}
			public function isSimulated(): bool {
				return true;
			}
		};
		return new AttachmentService(
			Server::get(AgendaItemService::class),
			Server::get(MeetingMapper::class),
			Server::get(AgendaSnapshotMapper::class),
			$noPersonalAccess,
			Server::get(AuditService::class),
			Server::get(CommitteeMemberMapper::class),
			Server::get(SettingsService::class),
		);
	}

	private function assertForbidden(callable $fn, string $message): void {
		try {
			$fn();
			$this->fail('Expected 403: ' . $message);
		} catch (ForbiddenException) {
			$this->addToAssertionCount(1);
		}
	}

	private function assertNotFound(callable $fn, string $message = ''): void {
		try {
			$fn();
			$this->fail('Expected 404: ' . $message);
		} catch (NotFoundException) {
			$this->addToAssertionCount(1);
		}
	}
}
