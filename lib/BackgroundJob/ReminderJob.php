<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\BackgroundJob;

use OCA\OpenAgenda\Service\ReminderService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/** Sends due reminders (ReminderService) every hour. */
class ReminderJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private ReminderService $reminders,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
	}

	/** @param mixed $argument */
	protected function run($argument): void {
		$sent = $this->reminders->run($this->time->getTime());
		if (array_sum($sent) > 0) {
			$this->logger->info('OpenAgenda: reminders sent', $sent);
		}
	}
}
