<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use OCA\OpenAgenda\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * One-off: removes Nextcloud's "limit to groups" from the app. The limit blocks
 * the public portal, its API and the calendar feeds for visitors who are not
 * logged in. Access is controlled by AppAccessMiddleware instead.
 *
 * Runs once (marked in app config), so a limit an administrator sets later is kept.
 */
class RemoveGroupLimit implements IRepairStep {
	private const DONE_KEY = 'repair_group_limit_removed';

	public function __construct(
		private IAppManager $appManager,
		private IAppConfig $appConfig,
	) {
	}

	public function getName(): string {
		return 'OpenAgenda: remove the group limit that blocks the public portal';
	}

	public function run(IOutput $output): void {
		if ($this->appConfig->getValueBool(Application::APP_ID, self::DONE_KEY)) {
			return;
		}
		if ($this->appManager->getAppRestriction(Application::APP_ID) !== []) {
			$this->appManager->enableApp(Application::APP_ID);
			$output->info('The app is no longer limited to groups');
		}
		$this->appConfig->setValueBool(Application::APP_ID, self::DONE_KEY, true);
	}
}
