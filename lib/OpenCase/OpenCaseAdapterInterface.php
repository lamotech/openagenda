<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\OpenCase;

use OCA\OpenAgenda\OpenCase\Dto\JournalizationRequest;
use OCA\OpenAgenda\OpenCase\Dto\JournalizationResult;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseCase;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseDocument;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseDocumentVersion;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseFile;
use OCA\OpenAgenda\OpenCase\Dto\OpenCaseFileContent;

/**
 * Port to the authoritative case management system (OpenCase).
 *
 * OpenAgenda never stores or modifies cases, documents or journal entries
 * itself; it only keeps references (case id, document id, version id).
 * Implementations decide access (access control is delegated): every read
 * takes the id of the Nextcloud user it is performed for. null means an
 * anonymous/system context and must never grant more than public access.
 *
 * This contract is defined by OpenAgenda's needs and does NOT describe a
 * concrete OpenCase API. A production adapter must map it onto whatever
 * interface OpenCase actually provides.
 */
interface OpenCaseAdapterInterface {
	/** Short identifier shown in UI/diagnostics, e.g. "mock". */
	public function getName(): string;

	/**
	 * @return list<OpenCaseCase>
	 * @throws OpenCaseException
	 */
	public function searchCases(string $query, ?string $userId, int $limit = 20): array;

	/**
	 * Case metadata, or null if it does not exist or the user may not read it.
	 *
	 * @throws OpenCaseException
	 */
	public function getCase(string $caseId, ?string $userId): ?OpenCaseCase;

	/**
	 * Documents on a case that the given user may see. Pass null for anonymous/public context.
	 *
	 * @return list<OpenCaseDocument>
	 * @throws OpenCaseException
	 */
	public function listDocuments(string $caseId, ?string $userId): array;

	/**
	 * Document metadata, or null if it does not exist or the user may not read it.
	 *
	 * @throws OpenCaseException
	 */
	public function getDocument(string $documentId, ?string $userId): ?OpenCaseDocument;

	/**
	 * @return list<OpenCaseDocumentVersion> oldest first
	 * @throws OpenCaseException
	 */
	public function listDocumentVersions(string $documentId, ?string $userId): array;

	/**
	 * Access decision for a document. $userId null means anonymous (public portal).
	 */
	public function canAccessDocument(?string $userId, string $documentId): bool;

	/**
	 * Current files of a document, or null if the user may not read the document.
	 * $userId null = anonymous: only documents that are public right now.
	 *
	 * @return list<OpenCaseFile>|null
	 * @throws OpenCaseException
	 */
	public function listDocumentFiles(string $documentId, ?string $userId): ?array;

	/**
	 * Open the current content of one file of a document for download, or null if
	 * the user may not read the document or the file does not belong to it.
	 * Same access rule as listDocumentFiles(). Implementations should record the
	 * download in the case system's own audit log where it has one.
	 *
	 * @throws OpenCaseException
	 */
	public function openDocumentFile(string $documentId, string $fileId, ?string $userId): ?OpenCaseFileContent;

	/**
	 * Delegated read (optional rule, switched on in OpenAgenda's settings): OpenAgenda
	 * has itself decided that $userId may read the document as an attachment of an
	 * agenda that was sent out to them. The adapter reads without the user's own
	 * case-system permission, but ONLY documents that are not confidential right
	 * now (public or internal). Returns null for confidential, deleted or unknown
	 * documents.
	 *
	 * @return array{document: OpenCaseDocument, files: list<OpenCaseFile>}|null
	 * @throws OpenCaseException
	 */
	public function listDocumentFilesDelegated(string $documentId, string $userId): ?array;

	/**
	 * Delegated download, same rule as listDocumentFilesDelegated(). The download is
	 * attributed to $userId in the case system's audit log where it has one.
	 *
	 * @throws OpenCaseException
	 */
	public function openDocumentFileDelegated(string $documentId, string $fileId, string $userId): ?OpenCaseFileContent;

	/**
	 * Link to the case in the case system's own user interface, or null if there is
	 * none (mock) or the user may not read the case.
	 */
	public function caseUrl(string $caseId, string $userId): ?string;

	/**
	 * Link to the document in the case system's own user interface, or null if there
	 * is none (mock) or the user may not read the document.
	 */
	public function documentUrl(string $documentId, string $userId): ?string;

	/**
	 * Link that opens an office file (Word, Excel, PowerPoint, OpenDocument) in the
	 * case system's own office viewer, as the user, or null if the case system has
	 * none, the file is not an office file, or the user may not read the document.
	 * Implementations should record the view in the case system's audit log.
	 */
	public function officeViewerUrl(string $documentId, string $fileId, string $userId): ?string;

	/**
	 * Create a journal entry on a case. Must be idempotent on $request->idempotencyKey.
	 *
	 * @throws OpenCaseException
	 */
	public function journalize(JournalizationRequest $request): JournalizationResult;

	/**
	 * True when this adapter talks to real OpenCase data (UI warning for the mock).
	 */
	public function isSimulated(): bool;
}
