<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.12: stored item numbers (the same number for every user) and the committee's
 * item number counter for numbering per committee (per year).
 */
class Version001200Date20261209000000 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		$items = $schema->getTable('oa_agenda_items');
		if (!$items->hasColumn('item_number')) {
			// Assigned when the item is sent out; empty before that.
			$items->addColumn('item_number', Types::INTEGER, ['notnull' => false]);
			$changed = true;
		}

		$committees = $schema->getTable('oa_committees');
		if (!$committees->hasColumn('next_item_number')) {
			$committees->addColumn('next_item_number', Types::INTEGER, ['notnull' => false]);
			$changed = true;
		}
		if (!$committees->hasColumn('next_item_number_year')) {
			// The year next_item_number belongs to (numbering per committee and year).
			$committees->addColumn('next_item_number_year', Types::INTEGER, ['notnull' => false]);
			$changed = true;
		}
		return $changed ? $schema : null;
	}

	/**
	 * Number the items sent out before v0.12 within their meeting (1, 2, 3 …), which is
	 * how they were numbered until now.
	 */
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'meeting_id')->from('oa_agenda_items')
			->where($qb->expr()->eq('status', $qb->createNamedParameter('published')))
			->andWhere($qb->expr()->isNull('item_number'))
			->orderBy('meeting_id', 'ASC')
			->addOrderBy('sort_order', 'ASC')
			->addOrderBy('id', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		$update = $this->db->getQueryBuilder();
		$update->update('oa_agenda_items')
			->set('item_number', $update->createParameter('number'))
			->where($update->expr()->eq('id', $update->createParameter('id')));
		$meetingId = null;
		$number = 0;
		foreach ($rows as $row) {
			if ($row['meeting_id'] !== $meetingId) {
				$meetingId = $row['meeting_id'];
				$number = 0;
			}
			$update->setParameter('number', ++$number, IQueryBuilder::PARAM_INT);
			$update->setParameter('id', (int)$row['id'], IQueryBuilder::PARAM_INT);
			$update->executeStatement();
		}
	}
}
