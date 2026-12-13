<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\L10n;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<Journalization>
 */
class JournalizationMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_journalizations', Journalization::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The journalization was not found.');
	}

	/** @return list<Journalization> */
	public function findByProtocol(int $protocolId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('protocol_id', $qb->createNamedParameter($protocolId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function findByIdempotencyKey(string $key): ?Journalization {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('idempotency_key', $qb->createNamedParameter($key)));
		return $this->findOneOrNull($qb);
	}

	/** @return list<Journalization> most recently updated first */
	public function findByStatus(string $status, int $limit = 50): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('status', $qb->createNamedParameter($status)))
			->orderBy('updated_at', 'DESC')
			->setMaxResults($limit);
		return $this->findEntities($qb);
	}
}
