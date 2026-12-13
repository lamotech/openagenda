<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.2: committee membership and per-item access (explicit grants and
 * exclusions/disqualification). Additive only – no existing data is changed.
 */
class Version000200Date20261202000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('oa_committee_members')) {
			$t = $schema->createTable('oa_committee_members');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->setPrimaryKey(['id']);
			$t->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$t->addColumn('committee_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('member_role', Types::STRING, ['notnull' => true, 'length' => 32]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$t->addUniqueIndex(['uuid'], 'oa_cmember_uuid_uniq');
			$t->addUniqueIndex(['committee_id', 'user_id'], 'oa_cmember_uniq');
			$t->addIndex(['user_id'], 'oa_cmember_user_idx');
			$t->addForeignKeyConstraint($schema->getTable('oa_committees'), ['committee_id'], ['id'], [], 'oa_cmember_committee_fk');
		}

		if (!$schema->hasTable('oa_item_access')) {
			$t = $schema->createTable('oa_item_access');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->setPrimaryKey(['id']);
			$t->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$t->addColumn('agenda_item_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('access_type', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('reason', Types::TEXT, ['notnull' => false]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$t->addUniqueIndex(['uuid'], 'oa_iaccess_uuid_uniq');
			$t->addUniqueIndex(['agenda_item_id', 'user_id'], 'oa_iaccess_uniq');
			$t->addIndex(['user_id'], 'oa_iaccess_user_idx');
			$t->addForeignKeyConstraint($schema->getTable('oa_agenda_items'), ['agenda_item_id'], ['id'], [], 'oa_iaccess_item_fk');
		}

		return $schema;
	}
}
