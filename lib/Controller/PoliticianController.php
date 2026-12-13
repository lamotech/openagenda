<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\PoliticianService;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class PoliticianController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private PoliticianService $politicians,
		private ViewBuilder $view,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/politicians')]
	public function index(): JSONResponse {
		return $this->handle(fn () => array_map(fn ($p) => $this->view->politician($p), $this->politicians->list($this->auth->currentActor())));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/politicians')]
	public function create(): JSONResponse {
		return $this->handle(fn () => $this->view->politician($this->politicians->add($this->auth->currentActor(), $this->body())), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/politicians/{id}')]
	public function update(string $id): JSONResponse {
		return $this->handle(fn () => $this->view->politician($this->politicians->update($this->auth->currentActor(), $id, $this->body())));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/politicians/{id}')]
	public function destroy(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$this->politicians->remove($this->auth->currentActor(), $id);
			return ['deleted' => true];
		});
	}

	/** Political parties (for party selection). */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/parties')]
	public function parties(): JSONResponse {
		return $this->handle(fn () => array_map(fn ($p) => $this->view->party($p), $this->politicians->parties($this->auth->currentActor())));
	}
}
