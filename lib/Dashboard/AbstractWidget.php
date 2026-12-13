<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Dashboard;

use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Service\AuthorizationService;
use OCA\OpenAgenda\Service\DashboardService;
use OCA\OpenAgenda\Service\ViewBuilder;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IConditionalWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IOptionWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetItems;
use OCP\Dashboard\Model\WidgetOptions;
use OCP\IL10N;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Common base for OpenAgenda's widgets on the Nextcloud dashboard. The dashboard
 * renders the items itself (API widget v2), so no extra JavaScript is loaded.
 * Data comes from DashboardService, with the same access rules as in the app.
 */
abstract class AbstractWidget implements IAPIWidgetV2, IReloadableWidget, IIconWidget, IButtonWidget, IConditionalWidget, IOptionWidget {
	public function __construct(
		protected IL10N $l,
		protected IUserSession $userSession,
		protected AuthorizationService $auth,
		protected DashboardService $dashboard,
		protected ViewBuilder $view,
		protected WidgetPresenter $presenter,
		private LoggerInterface $logger,
	) {
	}

	/** Build the widget's items for an actor who may use OpenAgenda. */
	abstract protected function items(Actor $actor, int $limit): WidgetItems;

	/** Whether the widget is relevant for this actor (beyond having access to the app). */
	protected function isRelevant(Actor $actor): bool {
		return true;
	}

	#[\Override]
	public function isEnabled(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}
		$actor = $this->auth->actorFor($user->getUID());
		return $this->auth->policy()->canUseApp($actor) && $this->isRelevant($actor);
	}

	#[\Override]
	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$actor = $this->auth->actorFor($userId);
		if (!$this->auth->policy()->canUseApp($actor)) {
			return new WidgetItems([], $this->l->t('You do not have access to OpenAgenda.'));
		}
		try {
			return $this->items($actor, max(1, $limit));
		} catch (\Throwable $e) {
			$this->logger->error('OpenAgenda dashboard widget failed: ' . $e->getMessage(), ['exception' => $e]);
			return new WidgetItems([], $this->l->t('Could not load OpenAgenda data.'));
		}
	}

	#[\Override]
	public function getIconClass(): string {
		return 'icon-openagenda';
	}

	#[\Override]
	public function getIconUrl(): string {
		return $this->presenter->appIconUrl();
	}

	#[\Override]
	public function load(): void {
	}

	#[\Override]
	public function getReloadInterval(): int {
		return 300;
	}

	#[\Override]
	public function getWidgetOptions(): WidgetOptions {
		// Date tiles and status symbols are square.
		return new WidgetOptions(false);
	}
}
