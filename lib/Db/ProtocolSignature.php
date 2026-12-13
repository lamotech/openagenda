<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Electronic signature of an approved protocol version by a committee member.
 * Immutable; bound to the protocol's content hash at the time of signing.
 *
 * @method string getUuid()
 * @method void setUuid(string $uuid)
 * @method int getProtocolId()
 * @method void setProtocolId(int $protocolId)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getDisplayName()
 * @method void setDisplayName(string $displayName)
 * @method string getContentHash()
 * @method void setContentHash(string $contentHash)
 * @method int getSignedAt()
 * @method void setSignedAt(int $signedAt)
 * @method string|null getMethod()
 * @method void setMethod(?string $method)
 */
/* Properties default to null on purpose, see AgendaItem. */
class ProtocolSignature extends Entity {
	protected $uuid = null;
	protected $protocolId = null;
	protected $userId = null;
	protected $displayName = null;
	protected $contentHash = null;
	protected $signedAt = null;
	/** 'password' or 'declaration'; null for signatures from before v0.13 (password). */
	protected $method = null;

	public function __construct() {
		$this->addType('uuid', Types::STRING);
		$this->addType('protocolId', Types::BIGINT);
		$this->addType('userId', Types::STRING);
		$this->addType('displayName', Types::STRING);
		$this->addType('contentHash', Types::STRING);
		$this->addType('signedAt', Types::BIGINT);
		$this->addType('method', Types::STRING);
	}
}
