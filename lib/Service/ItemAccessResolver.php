<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItem;
use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\ItemAccess;
use OCA\OpenAgenda\Db\ItemAccessMapper;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\Enum\ItemAccessType;
use OCA\OpenAgenda\Domain\ItemAccessContext;
use OCA\OpenAgenda\Domain\LocalDate;

/**
 * Resolves committee membership and per-item rules for the AccessPolicy.
 * Results are cached for the duration of the request; write services call
 * reset() after changing memberships or rules.
 */
class ItemAccessResolver {
	/** @var array<string, array<int, \OCA\OpenAgenda\Db\CommitteeMember>> userId => committee id => membership */
	private array $memberships = [];
	/** @var array<int, array{int, string}> meeting id => [committee id, meeting date] */
	private array $meetingInfo = [];
	/** @var array<string, array<int, ItemAccess|false>> userId => item id => rule */
	private array $rules = [];

	public function __construct(
		private CommitteeMemberMapper $members,
		private ItemAccessMapper $itemAccess,
		private MeetingMapper $meetings,
	) {
	}

	/**
	 * Load the rules for many items at once (avoids one query per item).
	 *
	 * @param list<AgendaItem> $items
	 */
	public function prime(Actor $actor, array $items): void {
		if ($actor->userId === null || $actor->isSecretariat()) {
			return;
		}
		$missing = [];
		foreach ($items as $item) {
			if (!array_key_exists($item->getId(), $this->rules[$actor->userId] ?? [])) {
				$missing[] = $item->getId();
			}
		}
		if ($missing === []) {
			return;
		}
		$found = $this->itemAccess->findForUserAndItems($actor->userId, $missing);
		foreach ($missing as $id) {
			$this->rules[$actor->userId][$id] = $found[$id] ?? false;
		}
	}

	public function contextFor(Actor $actor, AgendaItem $item): ItemAccessContext {
		if ($actor->userId === null || $actor->isSecretariat()) {
			return new ItemAccessContext();
		}
		$this->prime($actor, [$item]);
		$rule = $this->rules[$actor->userId][$item->getId()];
		$type = $rule === false ? null : ItemAccessType::tryFrom($rule->getAccessType());
		return new ItemAccessContext(
			$this->isMemberAtMeeting($actor->userId, $item->getMeetingId()),
			$type === ItemAccessType::Grant,
			$type === ItemAccessType::Exclude,
		);
	}

	/**
	 * Was the user a member of the meeting's committee on the day of the meeting
	 * (membership period)? Former members keep access to the meetings of their
	 * period; new members get the meetings from their start date.
	 */
	public function isMemberAtMeeting(string $userId, int $meetingId): bool {
		if (!isset($this->memberships[$userId])) {
			$this->memberships[$userId] = [];
			foreach ($this->members->findByUser($userId) as $membership) {
				$this->memberships[$userId][$membership->getCommitteeId()] = $membership;
			}
		}
		[$committeeId, $date] = $this->meetingInfo($meetingId);
		return isset($this->memberships[$userId][$committeeId]) && $this->memberships[$userId][$committeeId]->isActiveOn($date);
	}

	public function reset(): void {
		$this->memberships = [];
		$this->rules = [];
		$this->meetingInfo = [];
	}

	public function committeeOfMeeting(int $meetingId): int {
		return $this->meetingInfo($meetingId)[0];
	}

	/** @return array{int, string} */
	private function meetingInfo(int $meetingId): array {
		if (!isset($this->meetingInfo[$meetingId])) {
			$meeting = $this->meetings->findById($meetingId);
			$this->meetingInfo[$meetingId] = [$meeting->getCommitteeId(), LocalDate::fromTimestamp((int)$meeting->getStartsAt())];
		}
		return $this->meetingInfo[$meetingId];
	}
}
