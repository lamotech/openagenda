<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Per-item access rule for one user: an explicit grant to a closed item, or an
 * exclusion (e.g. disqualification / inhabilitet).
 *
 * @method string getUuid()
 * @method void setUuid(string $uuid)
 * @method int getAgendaItemId()
 * @method void setAgendaItemId(int $agendaItemId)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getAccessType()
 * @method void setAccessType(string $accessType)
 * @method ?string getReason()
 * @method void setReason(?string $reason)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
/* Properties default to null on purpose, see AgendaItem. */
class ItemAccess extends Entity {
	protected $uuid = null;
	protected $agendaItemId = null;
	protected $userId = null;
	protected $accessType = null;
	protected $reason = null;
	protected $createdBy = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('uuid', Types::STRING);
		$this->addType('agendaItemId', Types::BIGINT);
		$this->addType('userId', Types::STRING);
		$this->addType('accessType', Types::STRING);
		$this->addType('reason', Types::TEXT);
		$this->addType('createdBy', Types::STRING);
		$this->addType('createdAt', Types::BIGINT);
	}
}
