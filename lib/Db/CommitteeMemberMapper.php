<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\L10n;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<CommitteeMember>
 */
class CommitteeMemberMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_committee_members', CommitteeMember::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The committee member was not found.');
	}

	/** @return list<CommitteeMember> */
	public function findByCommittee(int $committeeId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('committee_id', $qb->createNamedParameter($committeeId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function findMembership(int $committeeId, string $userId): ?CommitteeMember {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('committee_id', $qb->createNamedParameter($committeeId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findOneOrNull($qb);
	}

	/**
	 * Members of the committee on the given day (membership period).
	 *
	 * @return list<CommitteeMember>
	 */
	public function findActiveOn(int $committeeId, string $date): array {
		return array_values(array_filter($this->findByCommittee($committeeId), static fn (CommitteeMember $m): bool => $m->isActiveOn($date)));
	}

	/** Was the user a member of the committee on the given day? */
	public function isMemberOn(int $committeeId, string $userId, string $date): bool {
		return $this->findMembership($committeeId, $userId)?->isActiveOn($date) ?? false;
	}

	/** @return list<CommitteeMember> all memberships of the user (any period) */
	public function findByUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * @param string|null $onDate only memberships valid on this day (YYYY-MM-DD); null = any period
	 * @return list<int> committee ids
	 */
	public function committeeIdsForUser(string $userId, ?string $onDate): array {
		$memberships = $this->findByUser($userId);
		if ($onDate !== null) {
			$memberships = array_filter($memberships, static fn (CommitteeMember $m): bool => $m->isActiveOn($onDate));
		}
		return array_values(array_map(static fn (CommitteeMember $m): int => $m->getCommitteeId(), $memberships));
	}
}
