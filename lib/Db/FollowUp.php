<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Follow-up of a decision (beslutningsopfølgning): who does what by when, and
 * how far it has come.
 *
 * @method string getUuid()
 * @method void setUuid(string $uuid)
 * @method int getAgendaItemId()
 * @method void setAgendaItemId(int $agendaItemId)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method ?string getResponsibleUserId()
 * @method void setResponsibleUserId(?string $responsibleUserId)
 * @method ?string getDueDate()
 * @method void setDueDate(?string $dueDate)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method ?string getStatusNote()
 * @method void setStatusNote(?string $statusNote)
 * @method string getCreatedBy()
 * @method void setCreatedBy(string $createdBy)
 * @method ?string getCompletedBy()
 * @method void setCompletedBy(?string $completedBy)
 * @method ?int getCompletedAt()
 * @method void setCompletedAt(?int $completedAt)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
/* Properties default to null on purpose, see AgendaItem. */
class FollowUp extends Entity {
	protected $uuid = null;
	protected $agendaItemId = null;
	protected $title = null;
	protected $description = null;
	protected $responsibleUserId = null;
	protected $dueDate = null;
	protected $status = null;
	protected $statusNote = null;
	protected $createdBy = null;
	protected $completedBy = null;
	protected $completedAt = null;
	protected $createdAt = null;
	protected $updatedAt = null;

	public function __construct() {
		$this->addType('uuid', Types::STRING);
		$this->addType('agendaItemId', Types::BIGINT);
		$this->addType('title', Types::STRING);
		$this->addType('description', Types::TEXT);
		$this->addType('responsibleUserId', Types::STRING);
		$this->addType('dueDate', Types::STRING);
		$this->addType('status', Types::STRING);
		$this->addType('statusNote', Types::TEXT);
		$this->addType('createdBy', Types::STRING);
		$this->addType('completedBy', Types::STRING);
		$this->addType('completedAt', Types::BIGINT);
		$this->addType('createdAt', Types::BIGINT);
		$this->addType('updatedAt', Types::BIGINT);
	}
}
