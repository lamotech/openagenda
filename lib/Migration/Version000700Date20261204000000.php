<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.7: electronic signatures on approved protocols and follow-up of decisions.
 */
class Version000700Date20261204000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('oa_protocol_signatures')) {
			$t = $schema->createTable('oa_protocol_signatures');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->setPrimaryKey(['id']);
			$t->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$t->addUniqueIndex(['uuid'], 'oa_psig_uuid_uniq');
			$t->addColumn('protocol_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			// Name at the time of signing; the signature must not change if the user is renamed.
			$t->addColumn('display_name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('content_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('signed_at', Types::BIGINT, ['notnull' => true]);
			$t->addUniqueIndex(['protocol_id', 'user_id'], 'oa_psig_proto_user_uniq');
			$t->addForeignKeyConstraint($schema->getTable('oa_protocols'), ['protocol_id'], ['id'], [], 'oa_psig_protocol_fk');
		}

		if (!$schema->hasTable('oa_follow_ups')) {
			$t = $schema->createTable('oa_follow_ups');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->setPrimaryKey(['id']);
			$t->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$t->addUniqueIndex(['uuid'], 'oa_follow_ups_uuid_uniq');
			$t->addColumn('agenda_item_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('description', Types::TEXT, ['notnull' => false]);
			$t->addColumn('responsible_user_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			// Calendar date (YYYY-MM-DD), not a point in time.
			$t->addColumn('due_date', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 32]);
			$t->addColumn('status_note', Types::TEXT, ['notnull' => false]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('completed_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('completed_at', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$t->addIndex(['agenda_item_id'], 'oa_follow_up_item_idx');
			$t->addIndex(['responsible_user_id', 'status'], 'oa_follow_up_resp_idx');
			$t->addIndex(['status', 'due_date'], 'oa_follow_up_due_idx');
			$t->addForeignKeyConstraint($schema->getTable('oa_agenda_items'), ['agenda_item_id'], ['id'], [], 'oa_follow_up_item_fk');
		}
		return $schema;
	}
}
