<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Udvalg (committee).
 *
 * @method string getUuid()
 * @method void setUuid(string $uuid)
 * @method string getName()
 * @method void setName(string $name)
 * @method ?string getShortName()
 * @method void setShortName(?string $shortName)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method string getType()
 * @method void setType(string $type)
 * @method ?string getSecretariatGroup()
 * @method void setSecretariatGroup(?string $secretariatGroup)
 * @method ?int getNextItemNumber()
 * @method void setNextItemNumber(?int $nextItemNumber)
 * @method ?int getNextItemNumberYear()
 * @method void setNextItemNumberYear(?int $nextItemNumberYear)
 * @method bool getActive()
 * @method void setActive(bool $active)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
/*
 * Note: all properties default to null on purpose. OCP\AppFramework\Db\Entity only marks
 * a field as updated when the new value differs from the current one, so a non-null
 * default (e.g. false) would silently be dropped on insert.
 */
class Committee extends Entity {
	protected $uuid = null;
	protected $name = null;
	protected $shortName = null;
	protected $description = null;
	protected $type = null;
	protected $active = null;
	/** Nextcloud group of the committee's secretariat; null = all secretaries. */
	protected $secretariatGroup = null;
	/** Next item number when items are numbered per committee (per year); null = 1. */
	protected $nextItemNumber = null;
	/** The year nextItemNumber belongs to when numbering per committee and year. */
	protected $nextItemNumberYear = null;
	protected $createdAt = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('uuid', Types::STRING);
		$this->addType('name', Types::STRING);
		$this->addType('shortName', Types::STRING);
		$this->addType('description', Types::TEXT);
		$this->addType('type', Types::STRING);
		$this->addType('active', Types::BOOLEAN);
		$this->addType('secretariatGroup', Types::STRING);
		$this->addType('nextItemNumber', Types::INTEGER);
		$this->addType('nextItemNumberYear', Types::INTEGER);
		$this->addType('createdAt', Types::BIGINT);
		$this->addType('updatedAt', Types::BIGINT);
	}
}
