<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\L10n;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<PoliticalParty>
 */
class PoliticalPartyMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_parties', PoliticalParty::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The political party was not found.');
	}

	/** @return list<PoliticalParty> in display order */
	public function findAll(bool $includeInactive = false): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		if (!$includeInactive) {
			$qb->where($qb->expr()->eq('active', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));
		}
		$qb->orderBy('sort_order', 'ASC')->addOrderBy('name', 'ASC');
		return $this->findEntities($qb);
	}
}
