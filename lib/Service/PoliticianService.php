<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\PoliticalParty;
use OCA\OpenAgenda\Db\PoliticalPartyMapper;
use OCA\OpenAgenda\Db\Politician;
use OCA\OpenAgenda\Db\PoliticianMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Role;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Register of politicians: Nextcloud users with a political party. Only
 * politicians can be committee members, and being registered gives the
 * OpenAgenda politician role (see AuthorizationService). A new politician is
 * also added to the Nextcloud group of the politician role.
 */
class PoliticianService {
	public function __construct(
		private PoliticianMapper $politicians,
		private PoliticalPartyMapper $parties,
		private CommitteeMemberMapper $members,
		private CommitteeMapper $committees,
		private AuthorizationService $auth,
		private ItemAccessResolver $resolver,
		private AuditService $audit,
		private IUserManager $userManager,
		private ITimeFactory $timeFactory,
		private IGroupManager $groupManager,
		private SettingsService $settings,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * All politicians, sorted by display name.
	 *
	 * @return list<Politician>
	 */
	public function list(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		$list = $this->politicians->findAll();
		$name = fn (Politician $p): string => mb_strtolower($this->userManager->getDisplayName($p->getUserId()) ?? $p->getUserId());
		usort($list, static fn ($a, $b) => $name($a) <=> $name($b));
		return $list;
	}

	public function add(Actor $actor, array $data): Politician {
		$this->requireManage($actor);
		$in = new Input($data);
		$userId = $in->requiredString('userId', L10n::t('User'), 64);
		if ($userId !== '' && $this->userManager->get($userId) === null) {
			$in->addError('userId', L10n::t('The user does not exist.'));
		}
		$party = $this->partyFrom($in);
		$in->validate();
		if ($this->politicians->findByUserId($userId) !== null) {
			throw new ConflictException(L10n::t('The user is already registered as a politician.'));
		}
		$now = $this->timeFactory->getTime();
		$politician = new Politician();
		$politician->setUuid(Uuid::v4());
		$politician->setUserId($userId);
		$politician->setPartyId($party?->getId());
		$politician->setCreatedBy($actor->requireUserId());
		$politician->setCreatedAt($now);
		$politician->setUpdatedAt($now);
		$politician = $this->politicians->insert($politician);
		$group = $this->addToPoliticianGroup($userId);
		$this->auth->forgetRoles($userId);
		$this->audit->record($actor, 'politician.added', 'politician', $politician->getUuid(), null, ['userId' => $userId, 'party' => $party?->getName(), 'group' => $group]);
		return $politician;
	}

	/**
	 * Add every registered politician to the politician role's group.
	 *
	 * @return int the number of politicians now in the group
	 */
	public function addAllToPoliticianGroup(): int {
		$count = 0;
		foreach ($this->politicians->findAll() as $politician) {
			if ($this->addToPoliticianGroup($politician->getUserId()) !== null) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Add the user to the politician role's group (created if missing).
	 *
	 * @return string|null the group, or null if the user could not be added
	 *                     (e.g. a read-only user backend such as LDAP)
	 */
	private function addToPoliticianGroup(string $userId): ?string {
		$gid = $this->settings->getGroupForRole(Role::Politician);
		$user = $this->userManager->get($userId);
		if ($gid === '' || $user === null) {
			return null;
		}
		$group = $this->groupManager->get($gid) ?? $this->groupManager->createGroup($gid);
		if ($group === null) {
			$this->logger->warning('OpenAgenda: could not create the politician group {group}', ['group' => $gid]);
			return null;
		}
		if (!$group->inGroup($user)) {
			$group->addUser($user);
		}
		if (!$group->inGroup($user)) {
			$this->logger->warning('OpenAgenda: could not add {user} to the politician group {group}', ['user' => $userId, 'group' => $gid]);
			return null;
		}
		return $gid;
	}

	/** Change the party (the only editable field). */
	public function update(Actor $actor, string $uuid, array $data): Politician {
		$this->requireManage($actor);
		$politician = $this->politicians->findByUuid($uuid);
		$in = new Input($data);
		$party = $this->partyFrom($in);
		$in->validate();
		$previous = $politician->getPartyId();
		$politician->setPartyId($party?->getId());
		$politician->setUpdatedAt($this->timeFactory->getTime());
		$politician = $this->politicians->update($politician);
		$this->audit->record($actor, 'politician.party_changed', 'politician', $politician->getUuid(), null, [
			'userId' => $politician->getUserId(),
			'from' => $previous !== null ? $this->parties->findById($previous)->getName() : null,
			'to' => $party?->getName(),
		]);
		return $politician;
	}

	/** A politician who is still a committee member cannot be removed. */
	public function remove(Actor $actor, string $uuid): void {
		$this->requireManage($actor);
		$politician = $this->politicians->findByUuid($uuid);
		$committeeIds = $this->members->committeeIdsForUser($politician->getUserId(), null);
		if ($committeeIds !== []) {
			$names = array_map(static fn ($c) => $c->getName(), array_values($this->committees->findByIds($committeeIds)));
			sort($names);
			throw new ConflictException(L10n::t('The politician is a member of: %s. Remove the memberships first.', [implode(', ', $names)]));
		}
		$this->politicians->delete($politician);
		$this->auth->forgetRoles($politician->getUserId());
		$this->resolver->reset();
		$this->audit->record($actor, 'politician.removed', 'politician', $uuid, null, ['userId' => $politician->getUserId()]);
	}

	/** @return list<PoliticalParty> active parties in display order */
	public function parties(Actor $actor): array {
		$this->auth->requireAppAccess($actor);
		return $this->parties->findAll();
	}

	private function requireManage(Actor $actor): void {
		$this->auth->require($this->auth->policy()->canManagePoliticians($actor), L10n::t('Only the secretariat can manage politicians.'));
	}

	private function partyFrom(Input $in): ?PoliticalParty {
		$partyUuid = $in->optionalString('partyId', L10n::t('Political party'), 36);
		if ($partyUuid === null) {
			return null;
		}
		try {
			$party = $this->parties->findByUuid($partyUuid);
		} catch (NotFoundException) {
			$in->addError('partyId', L10n::t('The political party was not found.'));
			return null;
		}
		if (!$party->getActive()) {
			$in->addError('partyId', L10n::t('The political party is not active.'));
		}
		return $party;
	}
}
