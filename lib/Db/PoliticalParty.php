<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Political party (reference data).
 *
 * @method string getUuid()
 * @method void setUuid(string $uuid)
 * @method string getName()
 * @method void setName(string $name)
 * @method ?string getListLetter()
 * @method void setListLetter(?string $listLetter)
 * @method ?string getGroupLetter()
 * @method void setGroupLetter(?string $groupLetter)
 * @method bool getActive()
 * @method void setActive(bool $active)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
/* Properties default to null on purpose, see AgendaItem. */
class PoliticalParty extends Entity {
	protected $uuid = null;
	protected $name = null;
	protected $listLetter = null;
	protected $groupLetter = null;
	protected $active = null;
	protected $sortOrder = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('uuid', Types::STRING);
		$this->addType('name', Types::STRING);
		$this->addType('listLetter', Types::STRING);
		$this->addType('groupLetter', Types::STRING);
		$this->addType('active', Types::BOOLEAN);
		$this->addType('sortOrder', Types::INTEGER);
		$this->addType('createdAt', Types::BIGINT);
	}
}
