<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\L10n;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<ProtocolSignature>
 */
class ProtocolSignatureMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_protocol_signatures', ProtocolSignature::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The signature was not found.');
	}

	/** @return list<ProtocolSignature> oldest first */
	public function findByProtocol(int $protocolId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('protocol_id', $qb->createNamedParameter($protocolId, IQueryBuilder::PARAM_INT)))
			->orderBy('signed_at', 'ASC')->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	public function findForUser(int $protocolId, string $userId): ?ProtocolSignature {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('protocol_id', $qb->createNamedParameter($protocolId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		return $this->findOneOrNull($qb);
	}
}
