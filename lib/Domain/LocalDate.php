<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain;

/**
 * Calendar dates (YYYY-MM-DD) in the municipality's time zone, used for
 * membership periods and due dates.
 */
final class LocalDate {
	public const TIME_ZONE = 'Europe/Copenhagen';

	public static function fromTimestamp(int $timestamp): string {
		return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone(self::TIME_ZONE))->format('Y-m-d');
	}

	/** Strictly valid YYYY-MM-DD? */
	public static function isValid(string $date): bool {
		$parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
		return $parsed !== false && $parsed->format('Y-m-d') === $date;
	}
}
