<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\L10n;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<AgendaItem>
 */
class AgendaItemMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_agenda_items', AgendaItem::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The agenda item was not found.');
	}

	/** @return list<AgendaItem> ordered by agenda position */
	public function findByMeeting(int $meetingId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('meeting_id', $qb->createNamedParameter($meetingId, IQueryBuilder::PARAM_INT)))
			->orderBy('sort_order', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function maxSortOrder(int $meetingId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('sort_order'))->from($this->getTableName())
			->where($qb->expr()->eq('meeting_id', $qb->createNamedParameter($meetingId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();
		return $max === null || $max === false ? 0 : (int)$max;
	}

	/**
	 * Highest item number used on the committee's meetings that start in [$from, $to[ (0 = none).
	 */
	public function maxItemNumber(int $committeeId, int $from, int $to): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('i.item_number'))
			->from($this->getTableName(), 'i')
			->innerJoin('i', 'oa_meetings', 'm', $qb->expr()->eq('m.id', 'i.meeting_id'))
			->where($qb->expr()->eq('m.committee_id', $qb->createNamedParameter($committeeId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gte('m.starts_at', $qb->createNamedParameter($from, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->lt('m.starts_at', $qb->createNamedParameter($to, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();
		return $max === null || $max === false ? 0 : (int)$max;
	}

	/** @return list<AgendaItem> most recently updated first */
	public function findByStatus(string $status, int $limit = 50): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter($status)))
			->orderBy('updated_at', 'DESC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}

	public function countByStatus(string $status): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/** @return list<AgendaItem> most recently updated first */
	public function findByCreatorAndStatus(string $userId, ?string $status, int $limit = 200): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('created_by', $qb->createNamedParameter($userId)));
		if ($status !== null) {
			$qb->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)));
		}
		$qb->orderBy('updated_at', 'DESC')->setMaxResults($limit);
		return $this->findEntities($qb);
	}
}
