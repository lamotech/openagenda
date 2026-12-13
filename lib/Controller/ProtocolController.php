<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\Db\Protocol;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Exception\OpenAgendaException;
use OCA\OpenAgenda\L10n;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\JournalizationService;
use OCA\OpenAgenda\Service\MeetingService;
use OCA\OpenAgenda\Service\ProtocolService;
use OCA\OpenAgenda\Service\ProtocolSignatureService;
use OCA\OpenAgenda\Service\SigningMethodResolver;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class ProtocolController extends BaseApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		AuthorizationService $auth,
		LoggerInterface $logger,
		private ProtocolService $protocols,
		private JournalizationService $journalization,
		private MeetingService $meetings,
		private ViewBuilder $view,
		private ProtocolSignatureService $signatures,
		private SigningMethodResolver $signingMethod,
	) {
		parent::__construct($appName, $request, $auth, $logger);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/meetings/{id}/protocols')]
	public function index(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$actor = $this->auth->currentActor();
			$meeting = $this->meetings->get($actor, $id);
			return array_map(fn ($p) => $this->view->protocol($p), $this->protocols->listForMeeting($actor, $meeting));
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/meetings/{id}/protocols')]
	public function generate(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$protocol = $this->protocols->generate($this->auth->currentActor(), $id);
			return $this->view->protocol($protocol, true, $this->protocols->verify($protocol));
		}, Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/protocols/{id}')]
	public function show(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$actor = $this->auth->currentActor();
			$protocol = $this->protocols->get($actor, $id);
			$data = $this->view->protocol($protocol, true, $this->protocols->verify($protocol), $this->protocols->htmlFor($actor, $protocol));
			$data['signing'] = $this->signingStatus($actor, $protocol);
			return $data;
		});
	}

	/**
	 * Sign the protocol electronically. The password must be entered for this
	 * very request (strict password confirmation), as a deliberate act of signing.
	 * Users who sign by declaration (no Nextcloud password, see SigningMethodResolver)
	 * are refused here: Nextcloud would let them through without any confirmation.
	 */
	#[NoAdminRequired]
	#[PasswordConfirmationRequired(strict: true)]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/protocols/{id}/signatures')]
	public function sign(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$this->requireSigningMethod(SigningMethodResolver::METHOD_PASSWORD);
			$actor = $this->auth->currentActor();
			$this->signatures->sign($actor, $id, SigningMethodResolver::METHOD_PASSWORD);
			return $this->signingStatus($actor, $this->protocols->get($actor, $id));
		}, Http::STATUS_CREATED);
	}

	/**
	 * Sign the protocol by declaration: body {confirmed: true, typedName, contentHash}.
	 * For users who cannot confirm a password (OpenID Connect, SAML), or for everyone
	 * when the administrator has chosen declaration as the signing method.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/protocols/{id}/signatures/declaration')]
	public function signByDeclaration(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$this->requireSigningMethod(SigningMethodResolver::METHOD_DECLARATION);
			$actor = $this->auth->currentActor();
			$body = $this->body();
			$this->signatures->signByDeclaration(
				$actor,
				$id,
				($body['confirmed'] ?? false) === true,
				is_string($body['typedName'] ?? null) ? $body['typedName'] : '',
				is_string($body['contentHash'] ?? null) ? $body['contentHash'] : '',
			);
			return $this->signingStatus($actor, $this->protocols->get($actor, $id));
		}, Http::STATUS_CREATED);
	}

	private function requireSigningMethod(string $method): void {
		if ($this->signingMethod->forCurrentUser() !== $method) {
			throw new ForbiddenException($method === SigningMethodResolver::METHOD_PASSWORD
				? L10n::t('Sign the protocol with the declaration instead of your password.')
				: L10n::t('Sign the protocol with your password.'));
		}
	}

	/** The signing status plus how the current user signs ('password' or 'declaration'). */
	private function signingStatus(Actor $actor, Protocol $protocol): array {
		return $this->signatures->status($actor, $protocol) + ['method' => $this->signingMethod->forCurrentUser()];
	}

	/** The protocol as PDF (with signatures), opened in the browser. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/protocols/{id}/pdf')]
	public function pdf(string $id): Response {
		try {
			$actor = $this->auth->currentActor();
			$protocol = $this->protocols->get($actor, $id);
			$result = $this->protocols->pdfFor($actor, $protocol, $this->signatures->forDocument($protocol));
		} catch (OpenAgendaException $e) {
			return new DataDisplayResponse($e->getMessage(), Http::STATUS_FORBIDDEN, ['Content-Type' => 'text/plain; charset=utf-8']);
		}
		$response = new DataDisplayResponse($result['pdf'], Http::STATUS_OK, [
			'Content-Type' => 'application/pdf',
			'X-Content-Type-Options' => 'nosniff',
			'Cache-Control' => 'no-store',
		]);
		// DataDisplayResponse sets an empty filename in its constructor; override it afterwards.
		$response->addHeader('Content-Disposition', 'inline; filename="' . $result['filename'] . '"');
		return $response;
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/protocols/{id}/approve')]
	public function approve(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$protocol = $this->protocols->approve($this->auth->currentActor(), $id);
			return $this->view->protocol($protocol, true, $this->protocols->verify($protocol));
		});
	}

	/** Standalone HTML document (for printing/download). Opened as a normal browser navigation. */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/protocols/{id}/html')]
	public function html(string $id): Response {
		try {
			$actor = $this->auth->currentActor();
			$protocol = $this->protocols->get($actor, $id);
			$html = $this->protocols->htmlFor($actor, $protocol)['html'];
		} catch (OpenAgendaException $e) {
			return new DataDisplayResponse(htmlspecialchars($e->getMessage()), Http::STATUS_FORBIDDEN, ['Content-Type' => 'text/plain; charset=utf-8']);
		}
		$response = new DataDisplayResponse($html, Http::STATUS_OK, ['Content-Type' => 'text/html; charset=utf-8']);
		$csp = new ContentSecurityPolicy();
		$csp->allowInlineStyle(true);
		$response->setContentSecurityPolicy($csp);
		return $response;
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/protocols/{id}/journalize')]
	public function journalize(string $id): JSONResponse {
		return $this->handle(function () use ($id) {
			$result = $this->journalization->journalize($this->auth->currentActor(), $id);
			return [
				'created' => $result['created'],
				'skipped' => $result['skipped'],
				'failed' => $result['failed'],
				'journalizations' => array_map(fn ($j) => $this->view->journalization($j), $result['journalizations']),
			];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/protocols/{id}/journalizations')]
	public function journalizations(string $id): JSONResponse {
		return $this->handle(fn () => array_map(
			fn ($j) => $this->view->journalization($j),
			$this->journalization->listForProtocol($this->auth->currentActor(), $id),
		));
	}
}
