<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Calendar\CalendarEvent;
use OCA\OpenAgenda\Calendar\IcsBuilder;
use OCA\OpenAgenda\Db\Committee;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\MeetingStatus;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Domain\LocalDate;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Security\ISecureRandom;

/**
 * Meetings as iCalendar: download of a single meeting, the e-mail attachment and
 * a personal subscription feed ("webcal") protected by a secret token.
 *
 * The feed contains meeting metadata only (title, committee, time, place, status,
 * link). Agenda items are never included, so closed items cannot leak through a
 * calendar client.
 */
class CalendarService {
	public const SCOPE_MINE = 'mine';
	public const SCOPE_ALL = 'all';
	private const TOKEN_KEY = 'calendar_token';
	private const TOKEN_LENGTH = 40;
	/** The feed covers meetings from this many seconds back (about a year). */
	private const FEED_PAST = 366 * 86400;

	public function __construct(
		private MeetingMapper $meetings,
		private CommitteeMapper $committees,
		private CommitteeMemberMapper $members,
		private AuthorizationService $auth,
		private AuditService $audit,
		private IUserConfig $userConfig,
		private IUserManager $userManager,
		private ISecureRandom $random,
		private IURLGenerator $url,
		private IFactory $l10nFactory,
		private ITimeFactory $timeFactory,
	) {
	}

	/** One meeting as an .ics document (any user with access to the app). */
	public function meetingIcs(Actor $actor, string $meetingUuid): array {
		$this->auth->requireAppAccess($actor);
		$meeting = $this->meetings->findByUuid($meetingUuid);
		$committee = $this->committees->findById($meeting->getCommitteeId());
		$l = $this->languageFor($actor->userId);
		return [
			'filename' => $this->filename($committee, $meeting),
			'ics' => IcsBuilder::build([$this->event($meeting, $committee, $l)], null, $this->timeFactory->getTime()),
		];
	}

	/** .ics for e-mail attachments, in the recipient's language. */
	public function icsForRecipient(Meeting $meeting, string $userId): string {
		$committee = $this->committees->findById($meeting->getCommitteeId());
		return IcsBuilder::build([$this->event($meeting, $committee, $this->languageFor($userId))], null, $this->timeFactory->getTime());
	}

	public function filenameFor(Meeting $meeting): string {
		return $this->filename($this->committees->findById($meeting->getCommitteeId()), $meeting);
	}

	/**
	 * Subscription status for the current user.
	 *
	 * @return array{enabled: bool, urls: array<string, string>|null, memberOfCommittees: int}
	 */
	public function subscription(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		$userId = $actor->requireUserId();
		$token = $this->userConfig->getValueString($userId, Application::APP_ID, self::TOKEN_KEY);
		return [
			'enabled' => $token !== '',
			'urls' => $token === '' ? null : $this->feedUrls($token),
			'memberOfCommittees' => count($this->members->committeeIdsForUser($userId, LocalDate::fromTimestamp($this->timeFactory->getTime()))),
		];
	}

	/** Create a new secret feed link. Any previous link stops working. */
	public function rotateToken(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		$userId = $actor->requireUserId();
		$hadToken = $this->userConfig->getValueString($userId, Application::APP_ID, self::TOKEN_KEY) !== '';
		$token = $this->random->generate(self::TOKEN_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC);
		$this->userConfig->setValueString($userId, Application::APP_ID, self::TOKEN_KEY, $token, false, IUserConfig::FLAG_INDEXED);
		$this->audit->record($actor, $hadToken ? 'calendar.link_renewed' : 'calendar.link_created', 'user', $userId, null, []);
		return $this->subscription($actor);
	}

	public function revokeToken(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		$userId = $actor->requireUserId();
		if ($this->userConfig->getValueString($userId, Application::APP_ID, self::TOKEN_KEY) !== '') {
			$this->userConfig->deleteUserConfig($userId, Application::APP_ID, self::TOKEN_KEY);
			$this->audit->record($actor, 'calendar.link_revoked', 'user', $userId, null, []);
		}
		return $this->subscription($actor);
	}

	/**
	 * The feed for a secret token. The token identifies the user; the feed is
	 * built with that user's current access. "mine" = committees the user is a
	 * member of; "all" = every meeting the user may see in the app.
	 *
	 * @throws NotFoundException for unknown tokens and users without access
	 */
	public function feed(string $token, string $scope): string {
		if (strlen($token) !== self::TOKEN_LENGTH || !ctype_alnum($token)) {
			throw new NotFoundException(L10n::t('Unknown calendar link.'));
		}
		if (!in_array($scope, [self::SCOPE_MINE, self::SCOPE_ALL], true)) {
			throw new ValidationException(['scope' => L10n::t('Unknown calendar scope.')]);
		}
		$userId = null;
		foreach ($this->userConfig->searchUsersByValueString(Application::APP_ID, self::TOKEN_KEY, $token) as $candidate) {
			// Exact, case-sensitive comparison (database collations may be case-insensitive).
			if (hash_equals($this->userConfig->getValueString($candidate, Application::APP_ID, self::TOKEN_KEY), $token)) {
				$userId = $candidate;
				break;
			}
		}
		$user = $userId === null ? null : $this->userManager->get($userId);
		if ($user === null || !$user->isEnabled()) {
			throw new NotFoundException(L10n::t('Unknown calendar link.'));
		}
		$actor = $this->auth->actorFor($userId);
		if (!$this->auth->policy()->canUseApp($actor)) {
			throw new NotFoundException(L10n::t('Unknown calendar link.'));
		}

		$l = $this->languageFor($userId);
		$committees = [];
		foreach ($this->committees->findAll() as $committee) {
			$committees[$committee->getId()] = $committee;
		}
		$memberships = [];
		foreach ($scope === self::SCOPE_MINE ? $this->members->findByUser($userId) : [] as $membership) {
			$memberships[$membership->getCommitteeId()] = $membership;
		}
		$events = [];
		foreach ($this->meetings->findFiltered(null, [], $this->timeFactory->getTime() - self::FEED_PAST) as $meeting) {
			// "Mine": the meetings of the user's membership periods.
			if ($scope === self::SCOPE_MINE && !($memberships[$meeting->getCommitteeId()] ?? null)?->isActiveOn($meeting->localDate())) {
				continue;
			}
			$committee = $committees[$meeting->getCommitteeId()] ?? null;
			if ($committee !== null) {
				$events[] = $this->event($meeting, $committee, $l);
			}
		}
		$name = $scope === self::SCOPE_MINE
			? $l->t('OpenAgenda – my committees')
			: $l->t('OpenAgenda – all meetings');
		return IcsBuilder::build($events, $name, $this->timeFactory->getTime());
	}

	/** @return array<string, string> scope => https URL */
	private function feedUrls(string $token): array {
		$urls = [];
		foreach ([self::SCOPE_MINE, self::SCOPE_ALL] as $scope) {
			$urls[$scope] = $this->url->linkToRouteAbsolute(Application::APP_ID . '.calendar.feed', ['token' => $token, 'scope' => $scope]);
		}
		return $urls;
	}

	private function event(Meeting $meeting, Committee $committee, IL10N $l): CalendarEvent {
		$link = $this->url->linkToRouteAbsolute(Application::APP_ID . '.page.index') . 'meetings/' . $meeting->getUuid();
		$status = MeetingStatus::from($meeting->getStatus());
		$description = implode("\n", [
			$l->t('Committee: %s', [$committee->getName()]),
			$l->t('Status: %s', [$status->label($l)]),
			'',
			$l->t('Agenda and documents: %s', [$link]),
		]);
		return new CalendarEvent(
			uid: $meeting->getUuid() . '@openagenda',
			summary: $committee->getName() . ' – ' . $meeting->getTitle(),
			startsAt: (int)$meeting->getStartsAt(),
			endsAt: $meeting->getEndsAt() === null ? null : (int)$meeting->getEndsAt(),
			updatedAt: (int)$meeting->getUpdatedAt(),
			// Increases whenever the meeting is saved, as RFC 5545 requires for changes.
			sequence: max(0, (int)$meeting->getUpdatedAt() - (int)$meeting->getCreatedAt()),
			location: $meeting->getLocation(),
			description: $description,
			url: $link,
			categories: $committee->getName(),
		);
	}

	private function filename(Committee $committee, Meeting $meeting): string {
		$date = date('Y-m-d', (int)$meeting->getStartsAt());
		$slug = preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $committee->getName()) ?: 'moede')) ?? 'moede';
		return trim($slug, '-') . '-' . $date . '.ics';
	}

	private function languageFor(?string $userId): IL10N {
		$user = $userId === null ? null : $this->userManager->get($userId);
		return $this->l10nFactory->get(Application::APP_ID, $user === null ? null : $this->l10nFactory->getUserLanguage($user));
	}
}
