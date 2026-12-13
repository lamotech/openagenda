<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Controller;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * @psalm-suppress UnusedClass
 */
class PageController extends Controller {
	public function __construct(
		string $appName,
		\OCP\IRequest $request,
		private IEventDispatcher $eventDispatcher,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Internal app (logged-in users). The frontend uses HTML5 history routing,
	 * so its client-side paths (e.g. /committees/<id>) must also serve the app.
	 */
	#[NoCSRFRequired]
	#[NoAdminRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	#[FrontpageRoute(
		verb: 'GET',
		url: '/{path}',
		requirements: ['path' => '(committees|meetings|politicians|items|follow-ups|opencase|settings)(/.*)?'],
		postfix: 'spa',
	)]
	public function index(string $path = ''): TemplateResponse {
		// Nextcloud Text provides the rich-text editor (window.OCA.Text.createEditor).
		// Without the Text app the frontend falls back to a plain Markdown text field.
		if (class_exists(\OCA\Text\Event\LoadEditor::class)) {
			$this->eventDispatcher->dispatchTyped(new \OCA\Text\Event\LoadEditor());
		}
		return new TemplateResponse(
			Application::APP_ID,
			'index',
		);
	}

	/** Public agenda/decision portal (no login). Uses only the public API. */
	#[PublicPage]
	#[NoCSRFRequired]
	#[OpenAPI(OpenAPI::SCOPE_IGNORE)]
	#[FrontpageRoute(verb: 'GET', url: '/public')]
	public function publicIndex(): PublicTemplateResponse {
		$response = new PublicTemplateResponse(Application::APP_ID, 'public');
		$response->setHeaderTitle(L10n::t('Public agendas and decisions'));
		$response->setFooterVisible(false);
		return $response;
	}
}
