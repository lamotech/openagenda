<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\L10n;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<FollowUp>
 */
class FollowUpMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_follow_ups', FollowUp::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The follow-up was not found.');
	}

	/** @return list<FollowUp> */
	public function findByItem(int $itemId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('agenda_item_id', $qb->createNamedParameter($itemId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * @param list<string> $statuses empty = all
	 * @return list<FollowUp> by due date (none last), then creation
	 */
	public function findFiltered(array $statuses, ?string $responsibleUserId, ?string $dueBefore, int $limit = 500): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		if ($statuses !== []) {
			$qb->andWhere($qb->expr()->in('status', $qb->createNamedParameter($statuses, IQueryBuilder::PARAM_STR_ARRAY)));
		}
		if ($responsibleUserId !== null) {
			$qb->andWhere($qb->expr()->eq('responsible_user_id', $qb->createNamedParameter($responsibleUserId)));
		}
		if ($dueBefore !== null) {
			$qb->andWhere($qb->expr()->isNotNull('due_date'))
				->andWhere($qb->expr()->lt('due_date', $qb->createNamedParameter($dueBefore)));
		}
		$qb->orderBy('due_date', 'ASC')->addOrderBy('id', 'ASC')->setMaxResults($limit);
		$entities = $this->findEntities($qb);
		// NULL sorts first in MySQL/SQLite and last in PostgreSQL; put "no due date" last everywhere.
		usort($entities, static fn (FollowUp $a, FollowUp $b) => [$a->getDueDate() === null, $a->getDueDate(), $a->getId()] <=> [$b->getDueDate() === null, $b->getDueDate(), $b->getId()]);
		return $entities;
	}
}
