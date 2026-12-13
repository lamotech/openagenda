<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\OpenCase\OpenCaseException;
use OCA\OpenAgenda\Service\AttachmentService;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/** Internal attachment files and downloads (access: OpenAgenda item + OpenCase document). */
class AttachmentController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private AttachmentService $attachments,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/items/{id}/attachments/{documentId}/files')]
	public function files(string $id, string $documentId): JSONResponse {
		return $this->handle(fn () => $this->attachments->files($this->auth->currentActor(), $id, $documentId));
	}

	/**
	 * Opens the file in the browser (plain link, hence no CSRF token; read only).
	 * Office files open in the office viewer when the user may read them in
	 * OpenCase. ?download=1 always downloads the original file.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/items/{id}/attachments/{documentId}/files/{fileId}/download')]
	public function download(string $id, string $documentId, string $fileId, string $download = ''): Response {
		try {
			$actor = $this->auth->currentActor();
			$forceDownload = $download !== '' && $download !== '0';
			if (!$forceDownload) {
				$viewer = $this->attachments->officeViewerUrl($actor, $id, $documentId, $fileId);
				if ($viewer !== null) {
					return new RedirectResponse($viewer);
				}
			}
			return FileDownload::response($this->attachments->open($actor, $id, $documentId, $fileId), $forceDownload);
		} catch (NotFoundException $e) {
			return $this->plain($e->getMessage(), Http::STATUS_NOT_FOUND);
		} catch (ForbiddenException $e) {
			return $this->plain($e->getMessage(), Http::STATUS_FORBIDDEN);
		} catch (OpenCaseException $e) {
			$this->logger->warning('OpenAgenda: attachment download failed', ['exception' => $e]);
			return $this->plain('OpenCase: ' . $e->getMessage(), Http::STATUS_BAD_GATEWAY);
		}
	}

	/** @param Http::STATUS_* $status */
	private function plain(string $message, int $status): DataDisplayResponse {
		return new DataDisplayResponse($message, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
	}
}
