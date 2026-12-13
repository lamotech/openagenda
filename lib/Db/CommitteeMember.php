<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Membership of a politician (by Nextcloud user id) in a committee (udvalgsmedlem).
 * The political party belongs to the politician (oa_politicians).
 *
 * @method string getUuid()
 * @method void setUuid(string $uuid)
 * @method int getCommitteeId()
 * @method void setCommitteeId(int $committeeId)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getMemberRole()
 * @method void setMemberRole(string $memberRole)
 * @method ?string getValidFrom()
 * @method void setValidFrom(?string $validFrom)
 * @method ?string getValidUntil()
 * @method void setValidUntil(?string $validUntil)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
/* Properties default to null on purpose, see AgendaItem. */
class CommitteeMember extends Entity {
	protected $uuid = null;
	protected $committeeId = null;
	protected $userId = null;
	protected $memberRole = null;
	/** First day of the membership (YYYY-MM-DD), null = no start. */
	protected $validFrom = null;
	/** Last day of the membership (YYYY-MM-DD, inclusive), null = open ended. */
	protected $validUntil = null;
	protected $createdBy = null;
	protected $createdAt = null;

	public function __construct() {
		$this->addType('uuid', Types::STRING);
		$this->addType('committeeId', Types::BIGINT);
		$this->addType('userId', Types::STRING);
		$this->addType('memberRole', Types::STRING);
		$this->addType('validFrom', Types::STRING);
		$this->addType('validUntil', Types::STRING);
		$this->addType('createdBy', Types::STRING);
		$this->addType('createdAt', Types::BIGINT);
	}

	/** Member on this calendar day (YYYY-MM-DD)? */
	public function isActiveOn(string $date): bool {
		$from = $this->getValidFrom();
		$until = $this->getValidUntil();
		return ($from === null || $from === '' || $from <= $date) && ($until === null || $until === '' || $until >= $date);
	}
}
