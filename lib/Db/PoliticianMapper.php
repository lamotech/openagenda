<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\L10n;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<Politician>
 */
class PoliticianMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_politicians', Politician::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The politician was not found.');
	}

	/** @return list<Politician> */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function findByUserId(string $userId): ?Politician {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findOneOrNull($qb);
	}
}
