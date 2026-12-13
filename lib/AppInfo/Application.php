<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\AppInfo;

use OCA\OpenAgenda\Dashboard\AttentionWidget;
use OCA\OpenAgenda\Dashboard\MyItemsWidget;
use OCA\OpenAgenda\Dashboard\UpcomingMeetingsWidget;
use OCA\OpenAgenda\Listener\NavigationListener;
use OCA\OpenAgenda\Middleware\AppAccessMiddleware;
use OCA\OpenAgenda\Notification\Notifier;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterFactory;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterInterface;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use Psr\Container\ContainerInterface;

class Application extends App implements IBootstrap {
	public const APP_ID = 'openagenda';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		// The OpenCase integration is a port. The adapter (mock or the OpenCase app
		// in this instance) is chosen by app config "opencase_adapter"; domain and
		// application code only depend on OpenCaseAdapterInterface.
		$context->registerService(
			OpenCaseAdapterInterface::class,
			static fn (ContainerInterface $c): OpenCaseAdapterInterface => $c->get(OpenCaseAdapterFactory::class)->create(),
		);

		// Internal routes and the app menu entry are only for users with an OpenAgenda role.
		$context->registerMiddleware(AppAccessMiddleware::class);
		$context->registerEventListener(LoadAdditionalEntriesEvent::class, NavigationListener::class);

		// Widgets for the Nextcloud dashboard (shown only to users with access to OpenAgenda).
		$context->registerDashboardWidget(AttentionWidget::class);
		$context->registerDashboardWidget(UpcomingMeetingsWidget::class);
		$context->registerDashboardWidget(MyItemsWidget::class);

		// Nextcloud notifications (agenda sent out, protocol approved, item reviewed, ...).
		$context->registerNotifierService(Notifier::class);
	}

	public function boot(IBootContext $context): void {
	}
}
