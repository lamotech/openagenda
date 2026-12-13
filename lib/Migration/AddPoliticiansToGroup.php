<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Service\PoliticianService;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * One-off: adds the politicians registered before registration did so
 * themselves to the politician role's group.
 *
 * Runs once (marked in app config), so a later manual removal from the group
 * is not undone by the next upgrade.
 */
class AddPoliticiansToGroup implements IRepairStep {
	private const DONE_KEY = 'repair_politicians_to_group_done';

	public function __construct(
		private PoliticianService $politicians,
		private IAppConfig $appConfig,
	) {
	}

	public function getName(): string {
		return 'OpenAgenda: add registered politicians to the politician group';
	}

	public function run(IOutput $output): void {
		if ($this->appConfig->getValueBool(Application::APP_ID, self::DONE_KEY)) {
			return;
		}
		$count = $this->politicians->addAllToPoliticianGroup();
		$output->info(sprintf('%d politician(s) are in the politician group', $count));
		$this->appConfig->setValueBool(Application::APP_ID, self::DONE_KEY, true);
	}
}
