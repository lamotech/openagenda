<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\FollowUpService;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/** Follow-up of decisions (beslutningsopfølgning). */
class FollowUpController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private FollowUpService $followUps,
		private ViewBuilder $view,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	/** ?filter=mine|active|overdue|closed|all [&committeeId=] */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/follow-ups')]
	public function index(string $filter = FollowUpService::FILTER_MINE, ?string $committeeId = null): JSONResponse {
		return $this->handle(function () use ($filter, $committeeId) {
			$actor = $this->auth->currentActor();
			return array_map(
				fn (array $row) => $this->view->followUp($actor, $row['followUp'], $this->followUps->isOverdue($row['followUp']), $row),
				$this->followUps->overview($actor, $filter, $committeeId === '' ? null : $committeeId),
			);
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/items/{id}/follow-ups')]
	public function forItem(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$actor = $this->auth->currentActor();
			return array_map(
				fn ($f) => $this->view->followUp($actor, $f, $this->followUps->isOverdue($f)),
				$this->followUps->listForItem($actor, $id),
			);
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/items/{id}/follow-ups')]
	public function create(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$actor = $this->auth->currentActor();
			$f = $this->followUps->create($actor, $id, $this->body());
			return $this->view->followUp($actor, $f, $this->followUps->isOverdue($f));
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/follow-ups/{id}')]
	public function update(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$actor = $this->auth->currentActor();
			$f = $this->followUps->update($actor, $id, $this->body());
			return $this->view->followUp($actor, $f, $this->followUps->isOverdue($f));
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/follow-ups/{id}')]
	public function destroy(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$this->followUps->delete($this->auth->currentActor(), $id);
			return ['deleted' => true];
		});
	}
}
