<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\CalendarService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Calendar integration: .ics download per meeting and a personal subscription feed.
 */
class CalendarController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private CalendarService $calendar,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	/** Download one meeting as an .ics file (plain link in the browser, hence no CSRF token). */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/meetings/{id}/calendar.ics')]
	public function meetingIcs(string $id): Response {
		try {
			$result = $this->calendar->meetingIcs($this->auth->currentActor(), $id);
		} catch (NotFoundException|ForbiddenException $e) {
			return new DataDisplayResponse($e->getMessage(), $e instanceof NotFoundException ? Http::STATUS_NOT_FOUND : Http::STATUS_FORBIDDEN, ['Content-Type' => 'text/plain; charset=utf-8']);
		}
		$response = new DataDownloadResponse($result['ics'], $result['filename'], 'text/calendar; charset=utf-8');
		$response->cacheFor(0);
		return $response;
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/me/calendar')]
	public function subscription(): JSONResponse {
		return $this->handle(fn () => $this->calendar->subscription($this->auth->currentActor()));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/me/calendar/token')]
	public function rotate(): JSONResponse {
		return $this->handle(fn () => $this->calendar->rotateToken($this->auth->currentActor()));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/v1/me/calendar/token')]
	public function revoke(): JSONResponse {
		return $this->handle(fn () => $this->calendar->revokeToken($this->auth->currentActor()));
	}

	/**
	 * Subscription feed for calendar clients. No login: the secret token in the
	 * URL identifies the user. Unknown tokens get 404 and are rate limited.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/calendar/{token}/{scope}.ics', requirements: ['token' => '[A-Za-z0-9]+', 'scope' => 'mine|all'])]
	public function feed(string $token, string $scope): Response {
		try {
			$ics = $this->calendar->feed($token, $scope);
		} catch (NotFoundException|ValidationException $e) {
			return new DataDisplayResponse('Not found', Http::STATUS_NOT_FOUND, ['Content-Type' => 'text/plain; charset=utf-8']);
		}
		$response = new DataDisplayResponse($ics, Http::STATUS_OK, ['Content-Type' => 'text/calendar; charset=utf-8']);
		$response->addHeader('Content-Disposition', 'inline; filename="openagenda-' . $scope . '.ics"');
		$response->cacheFor(0);
		return $response;
	}
}
