<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.11: secretariat per committee (a Nextcloud group) and membership periods
 * (election periods) for committee members.
 */
class Version001100Date20261205100000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$changed = false;

		$committees = $schema->getTable('oa_committees');
		if (!$committees->hasColumn('secretariat_group')) {
			// Empty: every secretary manages the committee (as before v0.11).
			$committees->addColumn('secretariat_group', Types::STRING, ['notnull' => false, 'length' => 64]);
			$changed = true;
		}

		$members = $schema->getTable('oa_committee_members');
		foreach (['valid_from', 'valid_until'] as $column) {
			if (!$members->hasColumn($column)) {
				// Calendar dates (YYYY-MM-DD, inclusive); empty = open ended.
				$members->addColumn($column, Types::STRING, ['notnull' => false, 'length' => 10]);
				$changed = true;
			}
		}
		return $changed ? $schema : null;
	}
}
