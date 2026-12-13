<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\L10n;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<ItemAccess>
 */
class ItemAccessMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_item_access', ItemAccess::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The access rule was not found.');
	}

	/** @return list<ItemAccess> */
	public function findByItem(int $itemId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('agenda_item_id', $qb->createNamedParameter($itemId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * @param list<int> $itemIds
	 * @return array<int, ItemAccess> rules of one user, keyed by agenda item id
	 */
	public function findForUserAndItems(string $userId, array $itemIds): array {
		if ($itemIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in('agenda_item_id', $qb->createNamedParameter($itemIds, IQueryBuilder::PARAM_INT_ARRAY)));
		$result = [];
		foreach ($this->findEntities($qb) as $rule) {
			$result[$rule->getAgendaItemId()] = $rule;
		}
		return $result;
	}

}
