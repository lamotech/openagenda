<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\CommitteeMember;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\PoliticianMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\MemberRole;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\LocalDate;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;

/**
 * Committee membership. Only registered politicians can be members. Members can read the closed items of
 * their committee's sent-out agendas. A membership may have a period (election period, resignation):
 * access, signing and notifications for a meeting follow the membership on the day of the meeting.
 */
class CommitteeMemberService {
	public function __construct(
		private CommitteeMemberMapper $members,
		private CommitteeMapper $committees,
		private PoliticianMapper $politicians,
		private AuthorizationService $auth,
		private ItemAccessResolver $resolver,
		private AuditService $audit,
		private IUserManager $userManager,
		private ITimeFactory $timeFactory,
	) {
	}

	/**
	 * Members ordered by role (chair, vice chair, members, substitutes), then by name.
	 *
	 * @return list<CommitteeMember>
	 */
	public function list(Actor $actor, string $committeeUuid): array {
		$this->auth->requireAppAccess($actor);
		$members = $this->members->findByCommittee($this->committees->findByUuid($committeeUuid)->getId());
		$names = [];
		foreach ($members as $m) {
			$names[$m->getUserId()] = mb_strtolower($this->userManager->getDisplayName($m->getUserId()) ?? $m->getUserId());
		}
		usort($members, static fn (CommitteeMember $a, CommitteeMember $b) => [
			MemberRole::tryFrom($a->getMemberRole())?->rank() ?? 9, $names[$a->getUserId()],
		] <=> [
			MemberRole::tryFrom($b->getMemberRole())?->rank() ?? 9, $names[$b->getUserId()],
		]);
		return $members;
	}

	public function add(Actor $actor, string $committeeUuid, array $data): CommitteeMember {
		$committee = $this->committees->findByUuid($committeeUuid);
		$this->requireManages($actor, $committee->getId());
		$in = new Input($data);
		$userId = $in->requiredString('userId', L10n::t('User'), 64);
		$role = $in->enum('memberRole', MemberRole::class, L10n::t('Role'));
		if ($userId !== '' && $this->politicians->findByUserId($userId) === null) {
			$in->addError('userId', L10n::t('Only registered politicians can be committee members.'));
		}
		[$validFrom, $validUntil] = $this->period($in, null);
		$in->validate();
		if ($this->members->findMembership($committee->getId(), $userId) !== null) {
			throw new ConflictException(L10n::t('The user is already a member of the committee. Change the membership period instead.'));
		}
		assert($role instanceof MemberRole); // validate() has thrown otherwise
		$member = new CommitteeMember();
		$member->setUuid(Uuid::v4());
		$member->setCommitteeId($committee->getId());
		$member->setUserId($userId);
		$member->setMemberRole($role->value);
		$member->setValidFrom($validFrom);
		$member->setValidUntil($validUntil);
		$member->setCreatedBy($actor->requireUserId());
		$member->setCreatedAt($this->timeFactory->getTime());
		$member = $this->members->insert($member);
		$this->resolver->reset();
		$this->audit->record($actor, 'committee_member.added', 'committee', $committee->getUuid(), null, [
			'userId' => $userId, 'memberRole' => $role->value, 'validFrom' => $validFrom, 'validUntil' => $validUntil,
		]);
		return $member;
	}

	/**
	 * Change the role or the membership period. Ending a membership (validUntil)
	 * keeps the member's access to the meetings of their period; removing it
	 * deletes that history.
	 */
	public function update(Actor $actor, string $committeeUuid, string $memberUuid, array $data): CommitteeMember {
		$committee = $this->committees->findByUuid($committeeUuid);
		$this->requireManages($actor, $committee->getId());
		$member = $this->findIn($committee->getId(), $memberUuid);
		$in = new Input($data);
		if ($in->has('memberRole')) {
			$role = $in->enum('memberRole', MemberRole::class, L10n::t('Role'));
			if ($role !== null) {
				$member->setMemberRole($role->value);
			}
		}
		[$validFrom, $validUntil] = $this->period($in, $member);
		$in->validate();
		$member->setValidFrom($validFrom);
		$member->setValidUntil($validUntil);
		$changed = array_keys($member->getUpdatedFields());
		if ($changed === []) {
			return $member;
		}
		$member = $this->members->update($member);
		$this->resolver->reset();
		$this->audit->record($actor, 'committee_member.updated', 'committee', $committee->getUuid(), null, [
			'userId' => $member->getUserId(), 'fields' => $changed,
			'memberRole' => $member->getMemberRole(), 'validFrom' => $member->getValidFrom(), 'validUntil' => $member->getValidUntil(),
		]);
		return $member;
	}

	public function remove(Actor $actor, string $committeeUuid, string $memberUuid): void {
		$committee = $this->committees->findByUuid($committeeUuid);
		$this->requireManages($actor, $committee->getId());
		$member = $this->findIn($committee->getId(), $memberUuid);
		$this->members->delete($member);
		$this->resolver->reset();
		$this->audit->record($actor, 'committee_member.removed', 'committee', $committee->getUuid(), null, ['userId' => $member->getUserId()]);
	}

	private function findIn(int $committeeId, string $memberUuid): CommitteeMember {
		$member = $this->members->findByUuid($memberUuid);
		if ($member->getCommitteeId() !== $committeeId) {
			throw new NotFoundException(L10n::t('The committee member was not found.'));
		}
		return $member;
	}

	private function requireManages(Actor $actor, int $committeeId): void {
		$this->auth->require(
			$this->auth->policy()->canManageMembers($this->auth->inCommittee($actor, $committeeId)),
			L10n::t('Only the secretariat of the committee can manage its members.'),
		);
	}

	/**
	 * Membership period from the input (YYYY-MM-DD, both optional and inclusive).
	 *
	 * @return array{?string, ?string}
	 */
	private function period(Input $in, ?CommitteeMember $current): array {
		$dates = [];
		foreach (['validFrom' => L10n::t('Member from'), 'validUntil' => L10n::t('Member until')] as $key => $label) {
			$value = $current === null ? null : ($key === 'validFrom' ? $current->getValidFrom() : $current->getValidUntil());
			if ($in->has($key)) {
				$value = $in->optionalString($key, $label, 10);
				if ($value !== null && !LocalDate::isValid($value)) {
					$in->addError($key, L10n::t('%s must be a date (YYYY-MM-DD).', [$label]));
					$value = null;
				}
			}
			$dates[] = $value;
		}
		[$from, $until] = $dates + [null, null];
		if ($from !== null && $until !== null && $until < $from) {
			$in->addError('validUntil', L10n::t('The membership cannot end before it starts.'));
		}
		return [$from, $until];
	}
}
