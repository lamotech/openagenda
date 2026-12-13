<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Db\AgendaSnapshotMapper;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCP\Config\IUserConfig;
use OCP\IDateTimeFormatter;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IEmailValidator;
use OCP\Mail\IMailer;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * E-mail to committee members about a meeting (agenda sent out, time or place
 * changed, protocol approved). Runs in a background job.
 *
 * The e-mail lists public item titles only; closed items appear as "Closed
 * item". Members read the full agenda in OpenAgenda after logging in.
 */
class MeetingMailer {
	public function __construct(
		private MeetingMapper $meetings,
		private CommitteeMapper $committees,
		private CommitteeMemberMapper $members,
		private AgendaSnapshotMapper $snapshots,
		private CalendarService $calendar,
		private SettingsService $settings,
		private IMailer $mailer,
		private IUserManager $userManager,
		private IFactory $l10nFactory,
		private IURLGenerator $url,
		private IDateTimeFormatter $dateFormatter,
		private IDateTimeZone $dateTimeZone,
		private LoggerInterface $logger,
		private IUserConfig $userConfig,
		private IEmailValidator $emailValidator,
	) {
	}

	/**
	 * @return array{sent: int, skipped: int, failed: int}
	 */
	public function send(string $kind, string $meetingUuid, ?int $version, ?string $excludeUserId): array {
		$result = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
		try {
			$meeting = $this->meetings->findByUuid($meetingUuid);
		} catch (NotFoundException) {
			return $result;
		}
		$recipients = [];
		foreach ($this->members->findActiveOn($meeting->getCommitteeId(), $meeting->localDate()) as $member) {
			if ($member->getUserId() !== $excludeUserId) {
				$recipients[$member->getUserId()] = true;
			}
		}
		foreach (array_keys($recipients) as $userId) {
			$user = $this->userManager->get((string)$userId);
			$email = $user?->getEMailAddress();
			if ($user === null || !$user->isEnabled() || $email === null || !$this->emailValidator->isValid($email)) {
				$result['skipped']++;
				continue;
			}
			try {
				$this->sendTo($kind, $meeting, $version, $user, $email);
				$result['sent']++;
			} catch (\Throwable $e) {
				$result['failed']++;
				$this->logger->warning('OpenAgenda: e-mail to {user} could not be sent', ['user' => $user->getUID(), 'exception' => $e]);
			}
		}
		return $result;
	}

	private function sendTo(string $kind, Meeting $meeting, ?int $version, IUser $user, string $email): void {
		$l = $this->l10nFactory->get(Application::APP_ID, $this->l10nFactory->getUserLanguage($user));
		$committee = $this->committees->findById($meeting->getCommitteeId());
		$where = $committee->getName() . ' – ' . $meeting->getTitle();
		$link = $this->url->linkToRouteAbsolute(Application::APP_ID . '.page.index') . 'meetings/' . $meeting->getUuid();

		$template = $this->mailer->createEMailTemplate('openagenda.' . $kind, ['meeting' => $meeting->getUuid()]);
		[$subject, $heading, $intro, $button, $anchor] = match ($kind) {
			NotificationService::SUBJECT_AGENDA_PUBLISHED => ($version ?? 1) > 1
				? [$l->t('Corrected agenda: %s', [$where]), $l->t('Corrected agenda (version %s)', [$version]), $l->t('A corrected agenda has been sent out for the meeting below.'), $l->t('Open the agenda'), '#tab-agenda']
				: [$l->t('Agenda: %s', [$where]), $l->t('The agenda has been sent out'), $l->t('The agenda for the meeting below has been sent out.'), $l->t('Open the agenda'), '#tab-agenda'],
			NotificationService::SUBJECT_MEETING_CHANGED => [$l->t('Meeting changed: %s', [$where]), $l->t('Time or place has been changed'), $l->t('The time or place of the meeting below has been changed.'), $l->t('Open the meeting'), ''],
			NotificationService::SUBJECT_PROTOCOL_APPROVED => [$l->t('Decision protocol: %s', [$where]), $l->t('The decision protocol has been approved'), $l->t('The decision protocol for the meeting below has been approved and is ready for your signature.'), $l->t('Open and sign the protocol'), '#tab-protocol'],
			default => throw new \InvalidArgumentException('Unknown mail kind ' . $kind),
		};

		$template->setSubject($subject);
		$template->addHeader();
		$template->addHeading($heading);
		$template->addBodyText($intro);
		$template->addBodyListItem($committee->getName(), $l->t('Committee'));
		$template->addBodyListItem($meeting->getTitle(), $l->t('Meeting'));
		$template->addBodyListItem($this->when($meeting, $user, $l), $l->t('Time'));
		if ($meeting->getLocation() !== null && $meeting->getLocation() !== '') {
			$template->addBodyListItem((string)$meeting->getLocation(), $l->t('Location'));
		}
		if ($kind === NotificationService::SUBJECT_AGENDA_PUBLISHED) {
			$this->addAgenda($template, $meeting, $l);
		}
		$template->addBodyButton($button, $link . $anchor);
		$template->addFooter($this->settings->getMunicipalityName());

		$message = $this->mailer->createMessage();
		$message->setFrom([Util::getDefaultEmailAddress('noreply') => $this->settings->getMunicipalityName()]);
		$message->setTo([$email => $user->getDisplayName()]);
		$message->useTemplate($template);
		$message->setAutoSubmitted('auto-generated');
		if ($kind !== NotificationService::SUBJECT_PROTOCOL_APPROVED) {
			$message->attach($this->mailer->createAttachment(
				$this->calendar->icsForRecipient($meeting, $user->getUID()),
				$this->calendar->filenameFor($meeting),
				'text/calendar; charset=utf-8; method=PUBLISH',
			));
		}
		$this->mailer->send($message);
	}

	/** Item list from the latest sent-out version; closed items are not named. */
	private function addAgenda(IEMailTemplate $template, Meeting $meeting, IL10N $l): void {
		$snapshot = $this->snapshots->findLatest($meeting->getId());
		if ($snapshot === null) {
			return;
		}
		$items = $snapshot->getContentArray()['items'] ?? [];
		if ($items === []) {
			return;
		}
		$template->addBodyText($l->t('Agenda:'));
		foreach ($items as $entry) {
			$title = !empty($entry['isPublic']) ? (string)$entry['title'] : $l->t('Closed item');
			$template->addBodyListItem($title, (string)$entry['number'] . '.');
		}
	}

	private function when(Meeting $meeting, IUser $user, IL10N $l): string {
		$timezone = $this->dateTimeZone->getTimeZone((int)$meeting->getStartsAt());
		$userZone = $this->userConfig->getValueString($user->getUID(), 'core', 'timezone');
		if ($userZone !== '') {
			try {
				$timezone = new \DateTimeZone($userZone);
			} catch (\Exception) {
			}
		}
		$text = $this->dateFormatter->formatDateTime((int)$meeting->getStartsAt(), 'full', 'short', $timezone, $l);
		if ($meeting->getEndsAt() !== null) {
			$text .= ' – ' . $this->dateFormatter->formatTime((int)$meeting->getEndsAt(), 'short', $timezone, $l);
		}
		return $text;
	}
}
