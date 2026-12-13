<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Which reminders have been sent. A reminder is "claimed" by inserting its key;
 * the unique index guarantees that two parallel runs never send it twice.
 */
class ReminderLogMapper {
	private const TABLE = 'oa_reminders';

	public function __construct(
		private IDBConnection $db,
	) {
	}

	/** True if the reminder had not been sent before (and is now recorded as sent). */
	public function claim(string $kind, string $objectUuid, string $stage, string $userId, int $now): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE)->values([
			'reminder_key' => $qb->createNamedParameter(hash('sha256', implode("\0", [$kind, $objectUuid, $stage, $userId]))),
			'kind' => $qb->createNamedParameter($kind),
			'object_uuid' => $qb->createNamedParameter($objectUuid),
			'user_id' => $qb->createNamedParameter($userId),
			'sent_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
		]);
		try {
			$qb->executeStatement();
			return true;
		} catch (DbException $e) {
			if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				return false;
			}
			throw $e;
		}
	}

	/** Forget reminders sent before the given time. */
	public function purgeBefore(int $time): int {
		$qb = $this->db->getQueryBuilder();
		return $qb->delete(self::TABLE)
			->where($qb->expr()->lt('sent_at', $qb->createNamedParameter($time, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}
}
