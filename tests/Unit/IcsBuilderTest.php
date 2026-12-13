<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Unit;

use OCA\OpenAgenda\Calendar\CalendarEvent;
use OCA\OpenAgenda\Calendar\IcsBuilder;
use PHPUnit\Framework\TestCase;

final class IcsBuilderTest extends TestCase {
	private function event(array $overrides = []): CalendarEvent {
		$values = $overrides + [
			'uid' => 'abc@openagenda',
			'summary' => 'Økonomiudvalget – Budget',
			'startsAt' => 1796119200, // 2026-12-01 10:00 UTC
			'endsAt' => null,
			'updatedAt' => 1796000000,
			'sequence' => 3,
			'location' => 'Mødelokale 1, Rådhuset',
			'description' => "Udvalg: Økonomi\nLink: https://example.org/x",
			'url' => 'https://example.org/x',
			'categories' => null,
		];
		return new CalendarEvent(...$values);
	}

	public function testBuildsCalendarWithCrlfAndDefaultDuration(): void {
		$ics = IcsBuilder::build([$this->event()], null, 1796000100);
		$this->assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $ics);
		$this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);
		$this->assertStringContainsString("DTSTART:20261201T100000Z\r\n", $ics);
		$this->assertStringContainsString("DTEND:20261201T110000Z\r\n", $ics, 'one hour when no end time');
		$this->assertStringContainsString("SEQUENCE:3\r\n", $ics);
		$this->assertStringContainsString("UID:abc@openagenda\r\n", $ics);
		$this->assertStringNotContainsString('X-WR-CALNAME', $ics);
		$this->assertDoesNotMatchRegularExpression("/[^\r]\n/", $ics, 'only CRLF line breaks');
	}

	public function testEscapesTextValues(): void {
		$ics = IcsBuilder::build([$this->event()], 'Mine udvalg; test', 1796000100);
		$this->assertStringContainsString('LOCATION:Mødelokale 1\\, Rådhuset', $ics);
		$this->assertStringContainsString('X-WR-CALNAME:Mine udvalg\\; test', $ics);
		$unfolded = str_replace("\r\n ", '', $ics);
		$this->assertStringContainsString('DESCRIPTION:Udvalg: Økonomi\\nLink: https://example.org/x', $unfolded);
	}

	public function testEndTimeIsUsedWhenAfterStart(): void {
		$ics = IcsBuilder::build([$this->event(['endsAt' => 1796119200 + 5400])]);
		$this->assertStringContainsString("DTEND:20261201T113000Z\r\n", $ics);
	}

	public function testFoldsLongLinesWithoutSplittingCharacters(): void {
		$line = 'SUMMARY:' . str_repeat('æøå', 40);
		$folded = IcsBuilder::fold($line);
		foreach (explode("\r\n", $folded) as $part) {
			$this->assertLessThanOrEqual(75, strlen($part));
			$this->assertTrue(mb_check_encoding($part, 'UTF-8'), 'no broken UTF-8 sequences');
		}
		$this->assertSame($line, str_replace("\r\n ", '', $folded));
	}
}
