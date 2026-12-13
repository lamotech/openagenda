<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\CommitteeMemberService;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class CommitteeMemberController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private CommitteeMemberService $members,
		private ViewBuilder $view,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/committees/{id}/members')]
	public function index(string $id): JSONResponse {
		return $this->handle(fn () => array_map(
			fn ($m) => $this->view->committeeMember($m),
			$this->members->list($this->auth->currentActor(), $id),
		));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/committees/{id}/members')]
	public function create(string $id): JSONResponse {
		return $this->handle(fn () => $this->view->committeeMember($this->members->add($this->auth->currentActor(), $id, $this->body())), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/committees/{id}/members/{memberId}')]
	public function update(string $id, string $memberId): JSONResponse {
		return $this->handle(fn () => $this->view->committeeMember($this->members->update($this->auth->currentActor(), $id, $memberId, $this->body())));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/committees/{id}/members/{memberId}')]
	public function destroy(string $id, string $memberId): JSONResponse {
		return $this->handle(function () use ($id, $memberId) {
			$this->members->remove($this->auth->currentActor(), $id, $memberId);
			return ['deleted' => true];
		});
	}
}
