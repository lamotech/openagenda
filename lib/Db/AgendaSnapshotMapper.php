<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\Domain\Exception\ImmutableRecordException;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Snapshots are append-only: update and delete are blocked at repository level.
 *
 * @template-extends BaseMapper<AgendaSnapshot>
 */
class AgendaSnapshotMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_snapshots', AgendaSnapshot::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The agenda version was not found.');
	}

	public function update(Entity $entity): Entity {
		throw new ImmutableRecordException(L10n::t('A published agenda cannot be changed. Publish a new version.'));
	}

	public function insertOrUpdate(Entity $entity): Entity {
		if ($entity->getId() !== null) {
			throw new ImmutableRecordException(L10n::t('A published agenda cannot be changed. Publish a new version.'));
		}
		return $this->insert($entity);
	}

	public function delete(Entity $entity): Entity {
		throw new ImmutableRecordException(L10n::t('A published agenda cannot be deleted.'));
	}

	/** @return list<AgendaSnapshot> newest first */
	public function findByMeeting(int $meetingId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('meeting_id', $qb->createNamedParameter($meetingId, IQueryBuilder::PARAM_INT)))
			->orderBy('version', 'DESC');
		return $this->findEntities($qb);
	}

	public function findLatest(int $meetingId): ?AgendaSnapshot {
		return $this->findByMeeting($meetingId)[0] ?? null;
	}
}
