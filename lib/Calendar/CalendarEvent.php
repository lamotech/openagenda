<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Calendar;

/** One meeting as a calendar event (input to IcsBuilder). */
final class CalendarEvent {
	public function __construct(
		public readonly string $uid,
		public readonly string $summary,
		public readonly int $startsAt,
		public readonly ?int $endsAt,
		public readonly int $updatedAt,
		public readonly int $sequence = 0,
		public readonly ?string $location = null,
		public readonly ?string $description = null,
		public readonly ?string $url = null,
		public readonly ?string $categories = null,
	) {
	}
}
