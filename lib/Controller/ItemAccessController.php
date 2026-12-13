<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\ItemAccessService;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Per-item access rules (explicit grants and exclusions). Secretariat only.
 */
class ItemAccessController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private ItemAccessService $access,
		private ViewBuilder $view,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/items/{id}/access')]
	public function index(string $id): JSONResponse {
		return $this->handle(fn () => array_map(
			fn ($r) => $this->view->itemAccess($r),
			$this->access->list($this->auth->currentActor(), $id),
		));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/items/{id}/access')]
	public function create(string $id): JSONResponse {
		return $this->handle(fn () => $this->view->itemAccess($this->access->add($this->auth->currentActor(), $id, $this->body())), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/items/{id}/access/{ruleId}')]
	public function destroy(string $id, string $ruleId): JSONResponse {
		return $this->handle(function () use ($id, $ruleId) {
			$this->access->remove($this->auth->currentActor(), $id, $ruleId);
			return ['deleted' => true];
		});
	}
}
