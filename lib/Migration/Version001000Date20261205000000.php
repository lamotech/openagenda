<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.10: log of sent reminders, so every reminder goes out only once.
 */
class Version001000Date20261205000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('oa_reminders')) {
			$t = $schema->createTable('oa_reminders');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->setPrimaryKey(['id']);
			// SHA-256 of kind, object, stage and user: the unique key makes sending idempotent.
			$t->addColumn('reminder_key', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addUniqueIndex(['reminder_key'], 'oa_reminders_key_uniq');
			$t->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 32]);
			$t->addColumn('object_uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('sent_at', Types::BIGINT, ['notnull' => true]);
			$t->addIndex(['sent_at'], 'oa_reminders_sent_idx');
		}
		return $schema;
	}
}
