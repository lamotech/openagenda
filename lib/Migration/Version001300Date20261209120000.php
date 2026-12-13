<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.13: how a protocol signature was confirmed (password or declaration).
 * Signatures from before v0.13 have no value and were confirmed with the password.
 */
class Version001300Date20261209120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$signatures = $schema->getTable('oa_protocol_signatures');
		if ($signatures->hasColumn('method')) {
			return null;
		}
		$signatures->addColumn('method', Types::STRING, ['notnull' => false, 'length' => 16]);
		return $schema;
	}
}
