<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItem;
use OCA\OpenAgenda\Db\AgendaSnapshotMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\L10n;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseFileContent;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterInterface;

/**
 * Internal viewing and download of an item's attachments (OpenCase documents).
 *
 * Two independent checks must both pass:
 * 1. OpenAgenda: the user may read the item (role, closed item, committee
 *    membership, grants, disqualification) and the document is attached to it.
 * 2. OpenCase (through the adapter, with the user's own id): the user may read
 *    the document.
 *
 * Optional rule (setting "attachments_member_access", off by default): when
 * OpenCase says no, a member of the meeting's committee may still read a
 * document that was attached to the item on the agenda sent out to them, as
 * long as the document is not confidential in OpenCase right now. This is the
 * only place where OpenAgenda widens access to case documents.
 *
 * Downloads always deliver the document's current files. If the document has
 * changed since the agenda was sent out, the file list says so.
 */
class AttachmentService {
	public function __construct(
		private AgendaItemService $items,
		private MeetingMapper $meetings,
		private AgendaSnapshotMapper $snapshots,
		private OpenCaseAdapterInterface $openCase,
		private AuditService $audit,
		private CommitteeMemberMapper $members,
		private SettingsService $settings,
	) {
	}

	/**
	 * @return array{documentId: string, title: string, accessLevel: ?string, files: list<\OCA\OpenAgenda\OpenCase\Dto\OpenCaseFile>, sentOutVersion: ?array, currentVersion: ?array, changedSinceSentOut: bool, viaAgenda: bool}
	 */
	public function files(Actor $actor, string $itemUuid, string $documentId): array {
		[$item, $attachment] = $this->resolve($actor, $itemUuid, $documentId);
		$userId = $actor->requireUserId();
		$sent = $this->sentOutVersion($item, $documentId);
		$viaAgenda = false;
		$files = $this->openCase->listDocumentFiles($documentId, $userId);
		if ($files !== null) {
			$document = $this->openCase->getDocument($documentId, $userId);
		} else {
			$delegated = $this->memberMayUseAgenda($item, $userId, $sent)
				? $this->openCase->listDocumentFilesDelegated($documentId, $userId)
				: null;
			if ($delegated === null) {
				throw new ForbiddenException(L10n::t('You do not have access to this document in OpenCase.'));
			}
			[$document, $files, $viaAgenda] = [$delegated['document'], $delegated['files'], true];
		}
		$current = $document?->latestVersion;
		return [
			'documentId' => $documentId,
			'title' => $document?->title ?? (string)($attachment['title'] ?? ''),
			'accessLevel' => $document?->accessLevel,
			'files' => $files,
			'sentOutVersion' => $sent,
			'currentVersion' => $current === null ? null : ['versionId' => $current->versionId, 'versionNumber' => $current->versionNumber],
			'changedSinceSentOut' => $sent !== null && $current !== null && $sent['versionId'] !== null && $sent['versionId'] !== $current->versionId,
			'viaAgenda' => $viaAgenda,
		];
	}

	public function open(Actor $actor, string $itemUuid, string $documentId, string $fileId): OpenCaseFileContent {
		[$item] = $this->resolve($actor, $itemUuid, $documentId);
		$userId = $actor->requireUserId();
		$viaAgenda = false;
		$content = $this->openCase->openDocumentFile($documentId, $fileId, $userId);
		if ($content === null && $this->memberMayUseAgenda($item, $userId, $this->sentOutVersion($item, $documentId))) {
			$content = $this->openCase->openDocumentFileDelegated($documentId, $fileId, $userId);
			$viaAgenda = $content !== null;
		}
		if ($content === null) {
			throw new NotFoundException(L10n::t('The file was not found, or you do not have access to it in OpenCase.'));
		}
		$meeting = $this->meetings->findById($item->getMeetingId());
		$details = [
			'documentId' => $documentId,
			'fileId' => $fileId,
			'filename' => $content->file->filename,
		];
		if ($viaAgenda) {
			$details['viaAgenda'] = true;
		}
		$this->audit->record($actor, 'attachment.downloaded', 'agenda_item', $item->getUuid(), $meeting->getUuid(), $details);
		return $content;
	}

	/**
	 * Office files the user may read in OpenCase open in Nextcloud's office viewer,
	 * as in OpenCase itself. Returns null when that is not possible (other file
	 * types, no own OpenCase access, OpenCase error); the caller then streams the file.
	 */
	public function officeViewerUrl(Actor $actor, string $itemUuid, string $documentId, string $fileId): ?string {
		[$item] = $this->resolve($actor, $itemUuid, $documentId);
		try {
			$url = $this->openCase->officeViewerUrl($documentId, $fileId, $actor->requireUserId());
		} catch (\OCA\OpenAgenda\OpenCase\OpenCaseException) {
			return null;
		}
		if ($url !== null) {
			$meeting = $this->meetings->findById($item->getMeetingId());
			$this->audit->record($actor, 'attachment.downloaded', 'agenda_item', $item->getUuid(), $meeting->getUuid(), [
				'documentId' => $documentId,
				'fileId' => $fileId,
				'viewer' => 'office',
			]);
		}
		return $url;
	}

	/**
	 * The committee member rule: setting on, the user is a member of the meeting's
	 * committee and the document was attached to the item on the sent-out agenda.
	 * (Item access, closed items and disqualification were checked in resolve().)
	 */
	private function memberMayUseAgenda(AgendaItem $item, string $userId, ?array $sentOutVersion): bool {
		if ($sentOutVersion === null || !$this->settings->isMemberAttachmentAccessEnabled()) {
			return false;
		}
		$meeting = $this->meetings->findById($item->getMeetingId());
		return $this->members->isMemberOn($meeting->getCommitteeId(), $userId, $meeting->localDate());
	}

	/** @return array{0: AgendaItem, 1: array} */
	private function resolve(Actor $actor, string $itemUuid, string $documentId): array {
		$item = $this->items->get($actor, $itemUuid); // OpenAgenda access check
		foreach ($item->getAttachmentList() as $attachment) {
			if ((string)($attachment['documentId'] ?? '') === $documentId) {
				return [$item, $attachment];
			}
		}
		throw new NotFoundException(L10n::t('The document is not an attachment of this item.'));
	}

	/** Version pinned in the latest sent-out agenda, if the item was on it. */
	private function sentOutVersion(AgendaItem $item, string $documentId): ?array {
		$snapshot = $this->snapshots->findLatest($item->getMeetingId());
		if ($snapshot === null) {
			return null;
		}
		foreach ($snapshot->getContentArray()['items'] ?? [] as $entry) {
			if (($entry['uuid'] ?? null) !== $item->getUuid()) {
				continue;
			}
			foreach ($entry['attachments'] ?? [] as $attachment) {
				if ((string)($attachment['documentId'] ?? '') === $documentId) {
					return [
						'agendaVersion' => $snapshot->getVersion(),
						'versionId' => $attachment['versionId'] ?? null,
						'versionNumber' => $attachment['versionNumber'] ?? null,
					];
				}
			}
		}
		return null;
	}
}
