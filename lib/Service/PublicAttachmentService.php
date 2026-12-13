<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaSnapshotMapper;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\PublicationMapper;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseFileContent;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterInterface;

/**
 * Anonymous download of public attachments in the public portal.
 *
 * An attachment is addressed by meeting, item number and its position in the
 * published list, so OpenCase document ids are never exposed. Download is only
 * possible when all of these hold:
 * - the meeting has an active (not withdrawn) publication,
 * - the item is public in that publication and lists the attachment,
 * - the document was "public" in the sent-out agenda version the publication
 *   was built from, and
 * - OpenCase still classifies it as public now (adapter called without user).
 * Every failure is a 404, so the portal reveals nothing about closed content.
 */
class PublicAttachmentService {
	public function __construct(
		private PublicationMapper $publications,
		private MeetingMapper $meetings,
		private AgendaSnapshotMapper $snapshots,
		private OpenCaseAdapterInterface $openCase,
	) {
	}

	/** @return array{title: string, files: list<\OCA\OpenAgenda\OpenCase\Dto\OpenCaseFile>} */
	public function files(string $meetingUuid, int $itemNumber, int $index): array {
		[$documentId, $title] = $this->resolve($meetingUuid, $itemNumber, $index);
		$files = $this->openCase->listDocumentFiles($documentId, null);
		if ($files === null) {
			throw $this->notFound();
		}
		return ['title' => $title, 'files' => $files];
	}

	public function open(string $meetingUuid, int $itemNumber, int $index, string $fileId): OpenCaseFileContent {
		[$documentId] = $this->resolve($meetingUuid, $itemNumber, $index);
		$content = $this->openCase->openDocumentFile($documentId, $fileId, null);
		if ($content === null) {
			throw $this->notFound();
		}
		return $content;
	}

	/** @return array{0: string, 1: string} document id, title */
	private function resolve(string $meetingUuid, int $itemNumber, int $index): array {
		if (!Uuid::isValid($meetingUuid) || $itemNumber < 1 || $index < 0) {
			throw $this->notFound();
		}
		try {
			$meeting = $this->meetings->findByUuid($meetingUuid);
		} catch (NotFoundException) {
			throw $this->notFound();
		}
		$publication = $this->publications->findActiveByMeeting($meeting->getId());
		if ($publication === null) {
			throw $this->notFound();
		}
		$content = $publication->getContentArray();
		$published = null;
		foreach ($content['items'] ?? [] as $item) {
			if ((int)($item['number'] ?? 0) === $itemNumber) {
				$published = $item;
			}
		}
		if ($published === null || ($published['closed'] ?? true) !== false || !isset($published['attachments'][$index])) {
			throw $this->notFound();
		}
		$title = (string)($published['attachments'][$index]['title'] ?? '');

		// Map the position back to the document through the sent-out snapshot the
		// publication was built from (same "public" filter as PublicContentFactory).
		$snapshot = null;
		foreach ($this->snapshots->findByMeeting($meeting->getId()) as $candidate) {
			if ($candidate->getVersion() === (int)($content['agendaVersion'] ?? 0)) {
				$snapshot = $candidate;
			}
		}
		foreach ($snapshot?->getContentArray()['items'] ?? [] as $entry) {
			if ((int)($entry['number'] ?? 0) !== $itemNumber || ($entry['isPublic'] ?? false) !== true) {
				continue;
			}
			/** @var list<array<string, mixed>> $public snapshot JSON */
			$public = array_values(array_filter($entry['attachments'] ?? [], static fn (mixed $a): bool => is_array($a) && ($a['accessLevel'] ?? null) === 'public'));
			$attachment = $public[$index] ?? null;
			if ($attachment !== null && (string)($attachment['title'] ?? '') === $title) {
				return [(string)$attachment['documentId'], $title];
			}
		}
		throw $this->notFound();
	}

	private function notFound(): NotFoundException {
		return new NotFoundException(L10n::t('The attachment is not available.'));
	}
}
