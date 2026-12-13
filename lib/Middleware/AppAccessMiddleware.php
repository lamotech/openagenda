<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Middleware;

use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Middleware;
use OCP\IRequest;

/**
 * Refuses every route for users without an OpenAgenda role, except #[PublicPage]
 * and #[NoRoleRequired] methods.
 *
 * Nextcloud's own "limit to groups" cannot be used for this: it removes all of
 * the app's routes for anonymous visitors, including the public portal, its API
 * and the calendar feeds.
 */
class AppAccessMiddleware extends Middleware {
	public function __construct(
		private AuthorizationService $auth,
		private IRequest $request,
	) {
	}

	/**
	 * @param Controller $controller
	 * @param string $methodName
	 * @throws ForbiddenException
	 */
	#[\Override]
	public function beforeController($controller, $methodName): void {
		$method = new \ReflectionMethod($controller, $methodName);
		if ($method->getAttributes(PublicPage::class) !== [] || $method->getAttributes(NoRoleRequired::class) !== []) {
			return;
		}
		$this->auth->requireAppAccess($this->auth->currentActor());
	}

	/**
	 * @param Controller $controller
	 * @param string $methodName
	 */
	#[\Override]
	public function afterException($controller, $methodName, \Exception $exception): Response {
		if (!$exception instanceof ForbiddenException) {
			throw $exception;
		}
		if (stripos($this->request->getHeader('Accept'), 'html') === false) {
			return new JSONResponse(['error' => $exception->getMessage()], Http::STATUS_FORBIDDEN);
		}
		return new TemplateResponse('core', '403', ['message' => $exception->getMessage()], TemplateResponse::RENDER_AS_GUEST, Http::STATUS_FORBIDDEN);
	}
}
