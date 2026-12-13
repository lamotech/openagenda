<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Migration;

use OCA\OpenAgenda\Domain\Uuid;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Inserts the initial political parties (idempotent, matched by name).
 *
 * This is a repair step rather than only migration code because on a fresh
 * install Nextcloud runs migrations schema-only, so postSchemaChange() never
 * runs. It is registered as both an install and a post-migration step.
 */
class SeedPoliticalParties implements IRepairStep {
	/** name, list letter (listebogstav), group letter (gruppebogstav) */
	public const INITIAL_PARTIES = [
		['Socialdemokratiet', 'A', 'S'],
		['Radikale Venstre', 'B', 'RV'],
		['Det Konservative Folkeparti', 'C', 'KF'],
		['SF - Socialistisk Folkeparti', 'F', 'SF'],
		['Borgernes Parti', 'H', 'BP'],
		['Liberal Alliance', 'I', 'LA'],
		['Moderaterne', 'M', 'M'],
		['Dansk Folkeparti', 'O', 'DF'],
		['Venstre, Danmarks Liberale Parti', 'V', 'V'],
		['Danmarksdemokraterne', 'Æ', 'DD'],
		['Enhedslisten - De Rød-Grønne', 'Ø', 'EL'],
		['Alternativet', 'Å', 'ALT'],
	];

	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function getName(): string {
		return 'OpenAgenda: insert initial political parties';
	}

	public function run(IOutput $output): void {
		$now = time();
		$inserted = 0;
		foreach (self::INITIAL_PARTIES as $index => [$name, $listLetter, $groupLetter]) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id')->from('oa_parties')->where($qb->expr()->eq('name', $qb->createNamedParameter($name)));
			$result = $qb->executeQuery();
			$exists = $result->fetchOne() !== false;
			$result->closeCursor();
			if ($exists) {
				continue;
			}
			$qb = $this->db->getQueryBuilder();
			$qb->insert('oa_parties')->values([
				'uuid' => $qb->createNamedParameter(Uuid::v4()),
				'name' => $qb->createNamedParameter($name),
				'list_letter' => $qb->createNamedParameter($listLetter),
				'group_letter' => $qb->createNamedParameter($groupLetter),
				'active' => $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
				'sort_order' => $qb->createNamedParameter(($index + 1) * 10, IQueryBuilder::PARAM_INT),
				'created_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
			])->executeStatement();
			$inserted++;
		}
		$output->info("OpenAgenda: $inserted political parties inserted.");
	}
}
