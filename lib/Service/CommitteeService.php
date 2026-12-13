<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\Committee;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\CommitteeType;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Role;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroupManager;

class CommitteeService {
	public function __construct(
		private CommitteeMapper $committees,
		private MeetingMapper $meetings,
		private AuthorizationService $auth,
		private AuditService $audit,
		private ITimeFactory $timeFactory,
		private CommitteeMemberMapper $members,
		private IGroupManager $groupManager,
		private ItemNumberingService $numbering,
		private SettingsService $settings,
	) {
	}

	/** @return list<Committee> */
	public function list(Actor $actor, bool $includeInactive = true): array {
		$this->auth->requireAppAccess($actor);
		return $this->committees->findAll($includeInactive);
	}

	public function get(Actor $actor, string $uuid): Committee {
		$this->auth->requireAppAccess($actor);
		return $this->committees->findByUuid($uuid);
	}

	/**
	 * Members of the committee's secretariat group, by display name. `isSecretary` is
	 * false for members without the secretary (or administrator) role: they do not
	 * have secretariat privileges in the committee. Without an own secretariat group
	 * ("all secretaries"): the members of the secretary role's Nextcloud group.
	 *
	 * @return list<array{userId: string, displayName: string, isSecretary: bool}>
	 */
	public function secretariatMembers(Actor $actor, string $uuid): array {
		$committee = $this->get($actor, $uuid);
		$gid = $committee->getSecretariatGroup();
		if ($gid === null || $gid === '') {
			$gid = $this->settings->getGroupForRole(Role::Secretary);
		}
		$group = $this->groupManager->get($gid);
		if ($group === null) {
			return [];
		}
		$members = [];
		foreach ($group->getUsers() as $user) {
			$roles = $this->auth->actorFor($user->getUID());
			$members[] = [
				'userId' => $user->getUID(),
				'displayName' => $user->getDisplayName(),
				'isSecretary' => $roles->has(Role::Secretary) || $roles->has(Role::Admin),
			];
		}
		usort($members, static fn (array $a, array $b) => strcasecmp($a['displayName'], $b['displayName']));
		return $members;
	}

	public function create(Actor $actor, array $data): Committee {
		$this->auth->require($this->auth->policy()->canManageCommittees($actor));
		$committee = new Committee();
		$committee->setUuid(Uuid::v4());
		$this->apply($actor, $committee, $data, true);
		$now = $this->timeFactory->getTime();
		$committee->setCreatedAt($now);
		$committee->setUpdatedAt($now);
		$committee = $this->committees->insert($committee);
		$this->auth->forgetCommittees();
		$this->audit->record($actor, 'committee.created', 'committee', $committee->getUuid(), null, ['name' => $committee->getName()]);
		return $committee;
	}

	public function update(Actor $actor, string $uuid, array $data): Committee {
		$committee = $this->committees->findByUuid($uuid);
		$this->auth->require($this->auth->policy()->canManageCommittees($this->auth->inCommittee($actor, $committee->getId())));
		$this->apply($actor, $committee, $data, false);
		$changed = array_keys($committee->getUpdatedFields());
		$committee->setUpdatedAt($this->timeFactory->getTime());
		$committee = $this->committees->update($committee);
		$this->auth->forgetCommittees();
		$this->audit->record($actor, 'committee.updated', 'committee', $committee->getUuid(), null, ['fields' => $changed]);
		return $committee;
	}

	public function delete(Actor $actor, string $uuid): void {
		$committee = $this->committees->findByUuid($uuid);
		$this->auth->require($this->auth->policy()->canManageCommittees($this->auth->inCommittee($actor, $committee->getId())));
		if ($this->meetings->countByCommittee($committee->getId()) > 0) {
			throw new ConflictException(L10n::t('The committee has meetings and cannot be deleted. Mark it as inactive instead.'));
		}
		// Memberships belong to the committee and go with it.
		foreach ($this->members->findByCommittee($committee->getId()) as $member) {
			$this->members->delete($member);
		}
		$this->committees->delete($committee);
		$this->auth->forgetCommittees();
		$this->audit->record($actor, 'committee.deleted', 'committee', $uuid, null, ['name' => $committee->getName()]);
	}

	private function apply(Actor $actor, Committee $committee, array $data, bool $isNew): void {
		$in = new Input($data);
		if ($isNew || $in->has('name')) {
			$name = $in->requiredString('name', L10n::t('Name'));
			$existing = $name !== '' ? $this->committees->findByName($name) : null;
			if ($existing !== null && $existing->getId() !== $committee->getId()) {
				$in->addError('name', L10n::t('A committee with this name already exists.'));
			}
			$committee->setName($name);
		}
		if ($isNew || $in->has('shortName')) {
			$committee->setShortName($in->optionalString('shortName', L10n::t('Short name'), 64));
		}
		if ($isNew || $in->has('description')) {
			$committee->setDescription($in->optionalString('description', L10n::t('Description'), 4000));
		}
		if ($isNew || $in->has('type')) {
			$type = $in->enum('type', CommitteeType::class, L10n::t('Committee type'));
			if ($type !== null) {
				$committee->setType($type->value);
			}
		}
		if ($isNew || $in->has('active')) {
			$committee->setActive($in->bool('active', true));
		}
		if ($in->has('secretariatGroup')) {
			// Only administrators decide who forms a committee's secretariat.
			$group = $in->optionalString('secretariatGroup', L10n::t('Secretariat group'), 64);
			if ($group !== $committee->getSecretariatGroup()) {
				$this->auth->require($this->auth->policy()->canConfigure($actor), L10n::t('Only administrators can change the secretariat of a committee.'));
				if ($group !== null && !$this->groupManager->groupExists($group)) {
					$in->addError('secretariatGroup', L10n::t('The group does not exist.'));
				}
				$committee->setSecretariatGroup($group);
			}
		}
		if ($in->has('nextItemNumber')) {
			$next = $data['nextItemNumber'];
			$valid = is_int($next) || (is_string($next) && ctype_digit($next));
			if (!$valid || (int)$next < 1 || (int)$next > 1000000) {
				$in->addError('nextItemNumber', L10n::t('Enter a whole number of at least 1.'));
			} elseif ((int)$next !== $this->numbering->nextNumber($committee)) {
				$this->numbering->setNextNumber($committee, (int)$next);
			}
		}
		$in->validate();
	}
}
