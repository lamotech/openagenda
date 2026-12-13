<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Listener;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/**
 * Adds OpenAgenda to the app menu, only for users with an OpenAgenda role. An
 * entry in info.xml would be shown to everyone.
 *
 * @template-implements IEventListener<LoadAdditionalEntriesEvent>
 */
class NavigationListener implements IEventListener {
	public function __construct(
		private AuthorizationService $auth,
		private INavigationManager $navigation,
		private IURLGenerator $urlGenerator,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof LoadAdditionalEntriesEvent || !$this->auth->policy()->canUseApp($this->auth->currentActor())) {
			return;
		}
		$this->navigation->add([
			'id' => Application::APP_ID,
			'app' => Application::APP_ID,
			'type' => 'link',
			'order' => 100,
			'name' => 'Open Agenda',
			'href' => $this->urlGenerator->linkToRoute('openagenda.page.index'),
			'icon' => $this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'),
		]);
	}
}
