<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Command;

use OCA\OpenAgenda\Service\ReminderService;
use OCP\AppFramework\Utility\ITimeFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Sends due reminders now (otherwise done every hour by the background job). */
class SendReminders extends Command {
	public function __construct(
		private ReminderService $reminders,
		private ITimeFactory $timeFactory,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('openagenda:reminders:send')
			->setDescription('Send påmindelser, der er forfaldne nu (køres ellers hver time af et baggrundsjob)');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		foreach ($this->reminders->run($this->timeFactory->getTime()) as $kind => $count) {
			$output->writeln(sprintf('%-12s %d', $kind, $count));
		}
		return 0;
	}
}
