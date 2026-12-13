<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Calendar;

/**
 * Builds iCalendar (RFC 5545) documents for meetings. Pure: no Nextcloud
 * dependencies, so it is unit tested directly.
 *
 * Times are written in UTC. A meeting without an end time gets a duration of
 * one hour. The UID is stable per meeting, so calendar clients update the event
 * instead of creating a new one when the meeting changes.
 */
final class IcsBuilder {
	public const PRODID = '-//OpenAgenda//OpenAgenda//DA';
	public const DEFAULT_DURATION = 3600;

	/**
	 * @param list<CalendarEvent> $events
	 * @param string|null $name calendar name (X-WR-CALNAME) for subscriptions
	 * @param string $method PUBLISH for downloads, feeds and e-mail attachments
	 */
	public static function build(array $events, ?string $name = null, int $now = 0, string $method = 'PUBLISH'): string {
		$now = $now > 0 ? $now : time();
		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:' . self::PRODID,
			'CALSCALE:GREGORIAN',
			'METHOD:' . $method,
		];
		if ($name !== null) {
			$lines[] = 'X-WR-CALNAME:' . self::escape($name);
			// Suggest a refresh interval of one hour to subscribing clients.
			$lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT1H';
			$lines[] = 'X-PUBLISHED-TTL:PT1H';
		}
		foreach ($events as $event) {
			$end = $event->endsAt !== null && $event->endsAt > $event->startsAt ? $event->endsAt : $event->startsAt + self::DEFAULT_DURATION;
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . self::escape($event->uid);
			$lines[] = 'DTSTAMP:' . self::utc($now);
			$lines[] = 'LAST-MODIFIED:' . self::utc($event->updatedAt);
			$lines[] = 'SEQUENCE:' . max(0, $event->sequence);
			$lines[] = 'DTSTART:' . self::utc($event->startsAt);
			$lines[] = 'DTEND:' . self::utc($end);
			$lines[] = 'SUMMARY:' . self::escape($event->summary);
			if ($event->location !== null && $event->location !== '') {
				$lines[] = 'LOCATION:' . self::escape($event->location);
			}
			if ($event->description !== null && $event->description !== '') {
				$lines[] = 'DESCRIPTION:' . self::escape($event->description);
			}
			if ($event->url !== null && $event->url !== '') {
				$lines[] = 'URL:' . self::escape($event->url);
			}
			if ($event->categories !== null && $event->categories !== '') {
				$lines[] = 'CATEGORIES:' . self::escape($event->categories);
			}
			$lines[] = 'STATUS:CONFIRMED';
			$lines[] = 'TRANSP:OPAQUE';
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
	}

	/** TEXT value escaping (RFC 5545 3.3.11). */
	public static function escape(string $value): string {
		$value = str_replace(["\r\n", "\r"], "\n", $value);
		return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
	}

	/**
	 * Fold content lines longer than 75 octets (RFC 5545 3.1) without splitting
	 * multi-byte UTF-8 characters.
	 */
	public static function fold(string $line): string {
		if (strlen($line) <= 75) {
			return $line;
		}
		$parts = [];
		$current = '';
		$limit = 75;
		foreach (mb_str_split($line, 1, 'UTF-8') as $char) {
			if (strlen($current) + strlen($char) > $limit) {
				$parts[] = $current;
				$current = '';
				// Continuation lines start with a space, which counts towards the 75 octets.
				$limit = 74;
			}
			$current .= $char;
		}
		$parts[] = $current;
		return implode("\r\n ", $parts);
	}

	private static function utc(int $timestamp): string {
		return gmdate('Ymd\THis\Z', $timestamp);
	}
}
