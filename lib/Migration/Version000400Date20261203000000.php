<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use Closure;
use OCA\OpenAgenda\Domain\Uuid;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * v0.4: register of politicians (Nextcloud user + political party).
 *
 * Data migration: every user who is a committee member becomes a politician,
 * with the party recorded on (one of) their memberships. The party column on
 * memberships is removed in the next migration (Version000401…), after this copy.
 */
class Version000400Date20261203000000 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('oa_politicians')) {
			$t = $schema->createTable('oa_politicians');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->setPrimaryKey(['id']);
			$t->addColumn('uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
			$t->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('party_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$t->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$t->addUniqueIndex(['uuid'], 'oa_politician_uuid_uniq');
			$t->addUniqueIndex(['user_id'], 'oa_politician_user_uniq');
			$t->addIndex(['party_id'], 'oa_politician_party_idx');
			$t->addForeignKeyConstraint($schema->getTable('oa_parties'), ['party_id'], ['id'], [], 'oa_politician_party_fk');
		}
		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$hasPartyColumn = $schemaClosure()->getTable('oa_committee_members')->hasColumn('party_id');
		$qb = $this->db->getQueryBuilder();
		$qb->select('user_id', 'created_by')->from('oa_committee_members')->orderBy('id', 'ASC');
		if ($hasPartyColumn) {
			$qb->addSelect('party_id');
		}
		$result = $qb->executeQuery();
		$politicians = [];
		while ($row = $result->fetch()) {
			$uid = (string)$row['user_id'];
			$politicians[$uid] ??= ['party' => null, 'by' => (string)$row['created_by']];
			if ($hasPartyColumn && $row['party_id'] !== null) {
				$politicians[$uid]['party'] = (int)$row['party_id'];
			}
		}
		$result->closeCursor();

		$now = time();
		$inserted = 0;
		foreach ($politicians as $uid => $data) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id')->from('oa_politicians')->where($qb->expr()->eq('user_id', $qb->createNamedParameter($uid)));
			$r = $qb->executeQuery();
			$exists = $r->fetchOne() !== false;
			$r->closeCursor();
			if ($exists) {
				continue;
			}
			$qb = $this->db->getQueryBuilder();
			$qb->insert('oa_politicians')->values([
				'uuid' => $qb->createNamedParameter(Uuid::v4()),
				'user_id' => $qb->createNamedParameter($uid),
				'party_id' => $qb->createNamedParameter($data['party'], $data['party'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT),
				'created_by' => $qb->createNamedParameter($data['by']),
				'created_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
				'updated_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
			])->executeStatement();
			$inserted++;
		}
		$output->info("OpenAgenda: $inserted politicians created from existing committee members.");
	}
}
