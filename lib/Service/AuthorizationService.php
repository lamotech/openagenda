<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\PoliticianMapper;
use OCA\OpenAgenda\Domain\AccessPolicy;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Exception\ForbiddenException;
use OCA\OpenAgenda\Domain\Role;
use OCA\OpenAgenda\L10n;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Central authorization service.
 *
 * Resolves the current user's roles from Nextcloud group membership (never
 * from client input) and enforces the AccessPolicy.
 *
 * Secretariat per committee: a committee may name the Nextcloud group of its
 * secretariat. Secretaries outside that group have no secretariat privileges
 * in the committee; services narrow the actor with inCommittee()/inMeeting()
 * before checking the policy for anything that belongs to a committee.
 * Administrators manage all committees.
 */
class AuthorizationService {
	public function __construct(
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private SettingsService $settings,
		private AccessPolicy $policy,
		private PoliticianMapper $politicians,
		private CommitteeMapper $committees,
	) {
	}

	/** @var array<int, ?string>|null committee id => secretariat group (null = all secretaries) */
	private ?array $secretariatGroups = null;

	/** @var array<string, Actor> */
	private array $actors = [];

	/** Drop cached roles of a user after their politician registration changed. */
	public function forgetRoles(string $userId): void {
		unset($this->actors[$userId]);
	}

	public function policy(): AccessPolicy {
		return $this->policy;
	}

	/** Actor for the logged-in user (anonymous if not logged in). */
	public function currentActor(): Actor {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return Actor::anonymous();
		}
		return $this->actorFor($user->getUID());
	}

	/**
	 * Roles come from Nextcloud group membership. Members of a committee's
	 * secretariat group are secretaries (for the committees they serve, see
	 * managesCommittee()). In addition, every user in the register of politicians
	 * has the politician role.
	 */
	public function actorFor(string $userId): Actor {
		return $this->actors[$userId] ??= $this->resolveActor($userId);
	}

	private function resolveActor(string $userId): Actor {
		$roles = [];
		if ($this->groupManager->isAdmin($userId)) {
			$roles[] = Role::Admin;
		}
		foreach (Role::cases() as $role) {
			$gid = $this->settings->getGroupForRole($role);
			if ($gid !== '' && $this->groupManager->isInGroup($userId, $gid)) {
				$roles[] = $role;
			}
		}
		if (!in_array(Role::Secretary, $roles, true)) {
			foreach (array_unique(array_filter($this->secretariatGroups())) as $group) {
				if ($this->groupManager->isInGroup($userId, $group)) {
					$roles[] = Role::Secretary;
					break;
				}
			}
		}
		if ($this->politicians->findByUserId($userId) !== null) {
			$roles[] = Role::Politician;
		}
		return new Actor($userId, $roles);
	}

	/** Does the actor have secretariat privileges in this committee? */
	public function managesCommittee(Actor $actor, int $committeeId): bool {
		if ($actor->has(Role::Admin)) {
			return true;
		}
		if (!$actor->has(Role::Secretary) || $actor->userId === null) {
			return false;
		}
		// Without a secretariat group of its own, the committee is served by the
		// secretariat group from the settings (not by other committees' secretariats).
		$group = $this->secretariatGroups()[$committeeId] ?? $this->settings->getGroupForRole(Role::Secretary);
		return $group !== '' && $this->groupManager->isInGroup($actor->userId, $group);
	}

	/**
	 * Committees the actor has secretariat privileges in; null = all of them
	 * (administrators, and secretaries while no committee has its own secretariat).
	 *
	 * @return list<int>|null
	 */
	public function managedCommitteeIds(Actor $actor): ?array {
		if ($actor->has(Role::Admin)) {
			return null;
		}
		if (!$actor->has(Role::Secretary)) {
			return [];
		}
		$all = $this->secretariatGroups();
		$managed = array_keys(array_filter($all, fn (?string $group, int $id): bool => $this->managesCommittee($actor, $id), ARRAY_FILTER_USE_BOTH));
		return count($managed) === count($all) ? null : array_values($managed);
	}

	/** The actor as seen by the policy for something that belongs to this committee. */
	public function inCommittee(Actor $actor, int $committeeId): Actor {
		if ($actor->has(Role::Secretary) && !$this->managesCommittee($actor, $committeeId)) {
			return $actor->withoutSecretariat();
		}
		return $actor;
	}

	public function inMeeting(Actor $actor, Meeting $meeting): Actor {
		return $this->inCommittee($actor, $meeting->getCommitteeId());
	}

	/** Call after a committee's secretariat group has changed or a committee was created. */
	public function forgetCommittees(): void {
		$this->secretariatGroups = null;
		$this->actors = [];
	}

	/** @return array<int, ?string> */
	private function secretariatGroups(): array {
		if ($this->secretariatGroups === null) {
			$this->secretariatGroups = [];
			foreach ($this->committees->findAll(true) as $committee) {
				$group = $committee->getSecretariatGroup();
				$this->secretariatGroups[$committee->getId()] = $group === null || $group === '' ? null : $group;
			}
		}
		return $this->secretariatGroups;
	}

	/**
	 * Throw unless $allowed. Use with AccessPolicy::can*() results.
	 *
	 * @throws ForbiddenException
	 */
	public function require(bool $allowed, ?string $message = null): void {
		if (!$allowed) {
			throw new ForbiddenException($message ?? L10n::t('You do not have permission to perform this action.'));
		}
	}

	/** @throws ForbiddenException */
	public function requireAppAccess(Actor $actor): void {
		$this->require($this->policy->canUseApp($actor), L10n::t('You do not have access to OpenAgenda. Contact an administrator to be assigned a role.'));
	}
}
