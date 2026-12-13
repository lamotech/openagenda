<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\L10n;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * User lookup for assigning committee members and item access (secretariat only).
 */
class UserDirectoryController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private IUserManager $userManager,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/users')]
	public function search(string $search = ''): JSONResponse {
		return $this->handle(function () use ($search) {
			$actor = $this->auth->currentActor();
			$this->auth->require(
				$this->auth->policy()->canManageMembers($actor) || $this->auth->policy()->canManageItemAccess($actor),
				L10n::t('Only the secretariat can search users.'),
			);
			$result = [];
			foreach ($this->userManager->searchDisplayName(mb_substr(trim($search), 0, 100), 20) as $user) {
				$roles = array_map(static fn ($r) => $r->value, $this->auth->actorFor($user->getUID())->roles());
				$result[] = ['userId' => $user->getUID(), 'displayName' => $user->getDisplayName(), 'roles' => $roles];
			}
			return $result;
		});
	}
}
