<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\OpenCase\OpenCaseException;
use OCA\OpenAgenda\Service\PublicAttachmentService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Public attachment download for the portal (no login). See PublicAttachmentService
 * for the rules; every refusal is a 404.
 */
class PublicAttachmentController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private PublicAttachmentService $attachments,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/public/v1/meetings/{id}/items/{number}/attachments/{index}/files', requirements: ['number' => '\d+', 'index' => '\d+'])]
	public function files(string $id, int $number, int $index): JSONResponse {
		try {
			return new JSONResponse($this->attachments->files($id, $number, $index));
		} catch (NotFoundException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (OpenCaseException $e) {
			$this->logger->warning('OpenAgenda: public attachment list failed', ['exception' => $e]);
			return new JSONResponse(['error' => 'Not available'], Http::STATUS_BAD_GATEWAY);
		}
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/api/public/v1/meetings/{id}/items/{number}/attachments/{index}/files/{fileId}', requirements: ['number' => '\d+', 'index' => '\d+'])]
	public function download(string $id, int $number, int $index, string $fileId): Response {
		try {
			return FileDownload::response($this->attachments->open($id, $number, $index, $fileId));
		} catch (NotFoundException $e) {
			return new DataDisplayResponse($e->getMessage(), Http::STATUS_NOT_FOUND, ['Content-Type' => 'text/plain; charset=utf-8']);
		} catch (OpenCaseException $e) {
			$this->logger->warning('OpenAgenda: public attachment download failed', ['exception' => $e]);
			return new DataDisplayResponse('Not available', Http::STATUS_BAD_GATEWAY, ['Content-Type' => 'text/plain; charset=utf-8']);
		}
	}
}
