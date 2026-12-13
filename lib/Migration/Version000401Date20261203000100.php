<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.4: the party now belongs to the politician (oa_politicians.party_id), not
 * to each committee membership. Runs after Version000400…, which copied the
 * membership parties to the politicians.
 */
class Version000401Date20261203000100 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$t = $schema->getTable('oa_committee_members');
		if (!$t->hasColumn('party_id')) {
			return null;
		}
		if ($t->hasForeignKey('oa_cmember_party_fk')) {
			$t->removeForeignKey('oa_cmember_party_fk');
		}
		if ($t->hasIndex('oa_cmember_party_idx')) {
			$t->dropIndex('oa_cmember_party_idx');
		}
		$t->dropColumn('party_id');
		return $schema;
	}
}
