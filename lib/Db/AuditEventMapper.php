<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCA\OpenAgenda\Domain\Exception\ImmutableRecordException;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Db\Entity;
use OCP\IDBConnection;

/**
 * Append-only audit log.
 *
 * @template-extends BaseMapper<AuditEvent>
 */
class AuditEventMapper extends BaseMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oa_audit_events', AuditEvent::class);
	}

	protected function notFoundMessage(): string {
		return L10n::t('The audit event was not found.');
	}

	public function update(Entity $entity): Entity {
		throw new ImmutableRecordException(L10n::t('The audit log cannot be changed.'));
	}

	public function insertOrUpdate(Entity $entity): Entity {
		if ($entity->getId() !== null) {
			throw new ImmutableRecordException(L10n::t('The audit log cannot be changed.'));
		}
		return $this->insert($entity);
	}

	public function delete(Entity $entity): Entity {
		throw new ImmutableRecordException(L10n::t('The audit log cannot be changed.'));
	}

	/** @return list<AuditEvent> newest first */
	public function findFiltered(?string $objectType, ?string $objectId, ?string $meetingUuid, int $limit = 100): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName());
		if ($objectType !== null) {
			$qb->andWhere($qb->expr()->eq('object_type', $qb->createNamedParameter($objectType)));
		}
		if ($objectId !== null) {
			$qb->andWhere($qb->expr()->eq('object_id', $qb->createNamedParameter($objectId)));
		}
		if ($meetingUuid !== null) {
			$qb->andWhere($qb->expr()->eq('meeting_uuid', $qb->createNamedParameter($meetingUuid)));
		}
		$qb->orderBy('occurred_at', 'DESC')->addOrderBy('id', 'DESC')->setMaxResults(max(1, min($limit, 500)));
		return $this->findEntities($qb);
	}

}
