<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\BackgroundJob;

use OCA\OpenAgenda\Service\MeetingMailer;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Sends the e-mail about a meeting to the committee members, outside the
 * request that sent out the agenda (so a slow or failing mail server never
 * delays or breaks it). Queued by NotificationService.
 */
class SendMeetingMailJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private MeetingMailer $mailer,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
	}

	/**
	 * @param array{kind?: string, meetingUuid?: string, version?: ?int, exclude?: ?string} $argument
	 */
	protected function run($argument): void {
		if (!is_array($argument) || !isset($argument['kind'], $argument['meetingUuid'])) {
			return;
		}
		$result = $this->mailer->send(
			(string)$argument['kind'],
			(string)$argument['meetingUuid'],
			isset($argument['version']) ? (int)$argument['version'] : null,
			isset($argument['exclude']) ? (string)$argument['exclude'] : null,
		);
		$this->logger->info('OpenAgenda: meeting e-mail "{kind}" sent: {sent}, skipped (no e-mail address): {skipped}, failed: {failed}', [
			'kind' => $argument['kind'],
		] + $result);
	}
}
