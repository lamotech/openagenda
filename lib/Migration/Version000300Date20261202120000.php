<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.3: political parties (reference data) and the party of a committee member.
 * Additive only; the initial parties are inserted by SeedPoliticalParties.
 */
class Version000300Date20261202120000 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('oa_parties')) {
			$t = $schema->createTable('oa_parties');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->setPrimaryKey(['id']);
			$t->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('list_letter', Types::STRING, ['notnull' => false, 'length' => 4]);
			$t->addColumn('group_letter', Types::STRING, ['notnull' => false, 'length' => 16]);
			$t->addColumn('active', Types::BOOLEAN, ['notnull' => false, 'default' => true]);
			$t->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$t->addUniqueIndex(['uuid'], 'oa_party_uuid_uniq');
			$t->addUniqueIndex(['name'], 'oa_party_name_uniq');
		}

		$members = $schema->getTable('oa_committee_members');
		if (!$members->hasColumn('party_id')) {
			$members->addColumn('party_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$members->addIndex(['party_id'], 'oa_cmember_party_idx');
			$members->addForeignKeyConstraint($schema->getTable('oa_parties'), ['party_id'], ['id'], [], 'oa_cmember_party_fk');
		}

		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// Skipped on fresh installs (schema-only); the install repair step covers that case.
		(new SeedPoliticalParties($this->db))->run($output);
	}
}
