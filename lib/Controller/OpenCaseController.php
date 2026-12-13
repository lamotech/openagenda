<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\L10n;
use OCA\OpenAgenda\Middleware\NoRoleRequired;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterInterface;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\TreatmentService;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Read-only proxy to the OpenCase adapter. Document access is decided by the adapter.
 */
class OpenCaseController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private OpenCaseAdapterInterface $openCase,
		private TreatmentService $treatments,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/opencase/cases')]
	public function search(string $q = ''): JSONResponse {
		return $this->handle(function () use ($q) {
			$actor = $this->auth->currentActor();
			$this->auth->require($this->auth->policy()->canSearchOpenCase($actor), L10n::t('You do not have access to search OpenCase.'));
			$results = [];
			foreach ($this->openCase->searchCases(mb_substr($q, 0, 200), $actor->userId, 20) as $case) {
				$data = $case->jsonSerialize();
				$data['documents'] = $this->openCase->listDocuments($case->id, $actor->userId);
				$results[] = $data;
			}
			return ['adapter' => $this->openCase->getName(), 'simulated' => $this->openCase->isSimulated(), 'results' => $results];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/opencase/cases/{caseId}')]
	public function case(string $caseId): JSONResponse {
		return $this->handle(function () use ($caseId) {
			$actor = $this->auth->currentActor();
			$this->auth->requireAppAccess($actor);
			$case = $this->openCase->getCase($caseId, $actor->userId);
			if ($case === null) {
				throw new NotFoundException(L10n::t('The case does not exist in OpenCase.'));
			}
			$data = $case->jsonSerialize();
			$data['documents'] = $this->openCase->listDocuments($caseId, $actor->userId);
			return $data;
		});
	}

	/**
	 * Political treatments of an OpenCase case, for the "Politiske behandlinger"
	 * tab in OpenCase. Open to any logged-in user (no OpenAgenda role required)
	 * who can see the case in OpenCase; items the user cannot read in OpenAgenda
	 * are returned as restricted entries (committee, date and status only).
	 */
	#[NoAdminRequired]
	#[NoRoleRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/opencase/cases/{caseId}/treatments')]
	public function treatments(string $caseId): JSONResponse {
		return $this->handle(function () use ($caseId) {
			$actor = $this->auth->currentActor();
			$userId = $actor->requireUserId();
			if ($this->openCase->getCase($caseId, $userId) === null) {
				throw new NotFoundException(L10n::t('The case does not exist in OpenCase.'));
			}
			return $this->treatments->historyForOpenCaseCase($actor, $caseId);
		});
	}

	/** Document metadata and versions – only if the adapter grants access to the user. */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/opencase/documents/{documentId}')]
	public function document(string $documentId): JSONResponse {
		return $this->handle(function () use ($documentId) {
			$actor = $this->auth->currentActor();
			$this->auth->requireAppAccess($actor);
			$this->auth->require($this->openCase->canAccessDocument($actor->userId, $documentId), L10n::t('OpenCase denied access to the document.'));
			$document = $this->openCase->getDocument($documentId, $actor->userId);
			if ($document === null) {
				throw new NotFoundException(L10n::t('The document does not exist in OpenCase.'));
			}
			$data = $document->jsonSerialize();
			$data['versions'] = $this->openCase->listDocumentVersions($documentId, $actor->userId);
			return $data;
		});
	}
}
