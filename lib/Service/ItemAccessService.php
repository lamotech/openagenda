<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\ItemAccess;
use OCA\OpenAgenda\Db\ItemAccessMapper;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\ProtocolMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\ItemAccessType;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\NotFoundException;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;

/**
 * Per-item access rules managed by the secretariat: explicit grants to closed
 * items and exclusions (disqualification). Exclusions are recorded in the
 * decision protocol.
 */
class ItemAccessService {
	public function __construct(
		private ItemAccessMapper $rules,
		private AgendaItemMapper $items,
		private MeetingMapper $meetings,
		private ProtocolMapper $protocols,
		private AuthorizationService $auth,
		private ItemAccessResolver $resolver,
		private AuditService $audit,
		private IUserManager $userManager,
		private ITimeFactory $timeFactory,
	) {
	}

	/** @return list<ItemAccess> */
	public function list(Actor $actor, string $itemUuid): array {
		$item = $this->items->findByUuid($itemUuid);
		$this->requireManages($actor, $item);
		return $this->rules->findByItem($item->getId());
	}

	public function add(Actor $actor, string $itemUuid, array $data): ItemAccess {
		$item = $this->items->findByUuid($itemUuid);
		$this->requireManages($actor, $item);
		$meeting = $this->meetings->findById($item->getMeetingId());
		$this->assertProtocolNotApproved($meeting->getId());

		$in = new Input($data);
		$userId = $in->requiredString('userId', L10n::t('User'), 64);
		$type = $in->enum('accessType', ItemAccessType::class, L10n::t('Type'));
		$reason = $in->optionalString('reason', L10n::t('Reason'), 2000);
		if ($userId !== '' && $this->userManager->get($userId) === null) {
			$in->addError('userId', L10n::t('The user does not exist.'));
		}
		if ($type === ItemAccessType::Exclude && $reason === null) {
			$in->addError('reason', L10n::t('Enter a reason for the exclusion.'));
		}
		$in->validate();
		foreach ($this->rules->findByItem($item->getId()) as $existing) {
			if ($existing->getUserId() === $userId) {
				throw new ConflictException(L10n::t('The user already has an access rule for this item. Remove it first.'));
			}
		}

		assert($type instanceof ItemAccessType); // validate() has thrown otherwise
		$rule = new ItemAccess();
		$rule->setUuid(Uuid::v4());
		$rule->setAgendaItemId($item->getId());
		$rule->setUserId($userId);
		$rule->setAccessType($type->value);
		$rule->setReason($reason);
		$rule->setCreatedBy($actor->requireUserId());
		$rule->setCreatedAt($this->timeFactory->getTime());
		$rule = $this->rules->insert($rule);
		$this->resolver->reset();
		// The reason may contain personal circumstances; only the user id and type are audited.
		$this->audit->record($actor, $type === ItemAccessType::Grant ? 'item_access.granted' : 'item_access.excluded', 'agenda_item', $item->getUuid(), $meeting->getUuid(), ['userId' => $userId]);
		return $rule;
	}

	public function remove(Actor $actor, string $itemUuid, string $ruleUuid): void {
		$item = $this->items->findByUuid($itemUuid);
		$this->requireManages($actor, $item);
		$rule = $this->rules->findByUuid($ruleUuid);
		if ($rule->getAgendaItemId() !== $item->getId()) {
			throw new NotFoundException(L10n::t('The access rule was not found.'));
		}
		$meeting = $this->meetings->findById($item->getMeetingId());
		$this->assertProtocolNotApproved($meeting->getId());
		$this->rules->delete($rule);
		$this->resolver->reset();
		$this->audit->record($actor, 'item_access.revoked', 'agenda_item', $item->getUuid(), $meeting->getUuid(), ['userId' => $rule->getUserId(), 'accessType' => $rule->getAccessType()]);
	}

	/** Access rules are managed by the secretariat of the item's committee. */
	private function requireManages(Actor $actor, \OCA\OpenAgenda\Db\AgendaItem $item): void {
		$actor = $this->auth->inMeeting($actor, $this->meetings->findById($item->getMeetingId()));
		$this->auth->require($this->auth->policy()->canManageItemAccess($actor), L10n::t('Only the secretariat can manage item access.'));
	}

	/** Exclusions are part of the protocol; they are frozen once it is approved. */
	private function assertProtocolNotApproved(int $meetingId): void {
		if ($this->protocols->findLatestApproved($meetingId) !== null) {
			throw new ConflictException(L10n::t('The protocol is approved; access rules for this meeting can no longer be changed.'));
		}
	}
}
