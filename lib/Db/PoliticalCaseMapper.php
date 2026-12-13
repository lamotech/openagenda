<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\Domain\Enum\PoliticalCaseStatus;
use OCA\OpenAgenda\L10n;
use OCP\IDBConnection;

/**
 * @template-extends BaseMapper<PoliticalCase>
 */
class PoliticalCaseMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_pol_cases', PoliticalCase::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The political case was not found.');
	}

	public function findOpenByOpenCaseId(string $opencaseCaseId): ?PoliticalCase {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('opencase_case_id', $qb->createNamedParameter($opencaseCaseId)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(PoliticalCaseStatus::Open->value)))
			->orderBy('id', 'DESC')
			->setMaxResults(1);
		$entities = $this->findEntities($qb);
		return $entities[0] ?? null;
	}

	/** @return list<PoliticalCase> all political cases (any status) for an OpenCase case, oldest first */
	public function findByOpenCaseId(string $opencaseCaseId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('opencase_case_id', $qb->createNamedParameter($opencaseCaseId)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}
}
