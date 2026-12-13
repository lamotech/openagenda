<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\AgendaItem;
use OCA\OpenAgenda\Db\AgendaItemMapper;
use OCA\OpenAgenda\Db\Committee;
use OCA\OpenAgenda\Db\CommitteeMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Domain\Enum\AgendaItemStatus;
use OCA\OpenAgenda\Domain\LocalDate;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Item numbers ("punktnumre"). An item gets its number when it is sent out, and the
 * number is stored, so every user sees the same number – also users who cannot see
 * every item on the agenda. The administrator chooses the scheme (SettingsService):
 *
 *  - per agenda: 1, 2, 3 … on every agenda,
 *  - per committee and year: the numbers run on across the committee's meetings and
 *    start at 1 with the first agenda of a calendar year (the meeting's date counts),
 *  - per committee: the numbers run on across all of the committee's meetings.
 *
 * With the committee schemes the committee keeps a counter ("next item number") that
 * the secretariat can change. A meeting keeps the numbers it has been given: when
 * the order changes, its numbers are handed out again in the new order, and an item
 * added to an agenda that has already been sent out gets the next free number.
 */
class ItemNumberingService {
	public function __construct(
		private AgendaItemMapper $items,
		private CommitteeMapper $committees,
		private SettingsService $settings,
		private ITimeFactory $timeFactory,
	) {
	}

	/**
	 * Number the meeting's sent-out items in agenda order. Must run inside the
	 * transaction that sends out or reorders the agenda.
	 *
	 * @param list<AgendaItem>|null $items all items of the meeting in agenda order (default: read them);
	 *                                     the given objects are updated
	 */
	public function renumber(Meeting $meeting, ?array $items = null): void {
		$items ??= $this->items->findByMeeting($meeting->getId());
		$published = array_values(array_filter($items, static fn (AgendaItem $i) => $i->getStatus() === AgendaItemStatus::Published->value));
		if ($published === []) {
			return;
		}
		$scheme = $this->settings->getItemNumbering();
		if ($scheme === SettingsService::NUMBERING_MEETING) {
			$numbers = range(1, count($published));
		} else {
			$numbers = [];
			foreach ($published as $item) {
				if ($item->getItemNumber() !== null) {
					$numbers[] = $item->getItemNumber();
				}
			}
			$missing = count($published) - count($numbers);
			if ($missing > 0) {
				$numbers = array_merge($numbers, $this->allocate($meeting, $missing, $scheme));
			}
			sort($numbers);
		}
		foreach ($published as $index => $item) {
			if ($item->getItemNumber() !== $numbers[$index]) {
				$item->setItemNumber($numbers[$index]);
				$this->items->update($item);
			}
		}
	}

	/**
	 * The number the committee's next new item gets (committee schemes), as shown
	 * in the committee dialog. With numbering per year: for the current year.
	 */
	public function nextNumber(Committee $committee): int {
		$next = $committee->getNextItemNumber() ?? 1;
		if ($this->settings->getItemNumbering() === SettingsService::NUMBERING_COMMITTEE_YEAR) {
			$year = $committee->getNextItemNumberYear();
			if ($year !== null && $year < $this->currentYear()) {
				return 1;
			}
		}
		return $next;
	}

	/** Set the committee's counter (validated by the caller); with numbering per year for the current year. */
	public function setNextNumber(Committee $committee, int $next): void {
		$committee->setNextItemNumber($next);
		$committee->setNextItemNumberYear($this->currentYear());
	}

	/**
	 * Take $count new numbers from the committee's counter.
	 *
	 * @return list<int>
	 */
	private function allocate(Meeting $meeting, int $count, string $scheme): array {
		// Locks the committee row, so two agendas sent out at the same time do not get the same numbers.
		$committee = $this->committees->findByIdForUpdate($meeting->getCommitteeId());
		$next = $committee->getNextItemNumber() ?? 1;
		$year = null;
		if ($scheme === SettingsService::NUMBERING_COMMITTEE_YEAR) {
			$year = (int)substr(LocalDate::fromTimestamp((int)$meeting->getStartsAt()), 0, 4);
			$counterYear = $committee->getNextItemNumberYear();
			if ($counterYear !== null && $year < $counterYear) {
				// A meeting of an earlier year sent out late: continue that year's numbers
				// and leave the counter of the current year alone.
				$first = $this->items->maxItemNumber($committee->getId(), ...self::yearRange($year)) + 1;
				return range($first, $first + $count - 1);
			}
			if ($counterYear !== null && $year > $counterYear) {
				// The first agenda of a new year starts at 1.
				$next = $this->items->maxItemNumber($committee->getId(), ...self::yearRange($year)) + 1;
			}
		}
		$numbers = range($next, $next + $count - 1);
		$committee->setNextItemNumber($next + $count);
		if ($year !== null) {
			$committee->setNextItemNumberYear($year);
		}
		$this->committees->update($committee);
		return $numbers;
	}

	private function currentYear(): int {
		return (int)substr(LocalDate::fromTimestamp($this->timeFactory->getTime()), 0, 4);
	}

	/** @return array{0: int, 1: int} start of the year and of the following year (local time) */
	private static function yearRange(int $year): array {
		$zone = new \DateTimeZone(LocalDate::TIME_ZONE);
		return [
			(new \DateTimeImmutable($year . '-01-01 00:00:00', $zone))->getTimestamp(),
			(new \DateTimeImmutable(($year + 1) . '-01-01 00:00:00', $zone))->getTimestamp(),
		];
	}
}
