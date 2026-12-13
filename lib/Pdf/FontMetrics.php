<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Pdf;

/**
 * Glyph widths (1/1000 em) of the PDF standard fonts Helvetica and
 * Helvetica-Bold for the WinAnsi (Windows-1252) code points used for wrapping.
 * Values from the Adobe Core 14 AFM files; accented letters use the width of
 * their base letter, as in the AFM files.
 */
final class FontMetrics {
	public const REGULAR = 'F1';
	public const BOLD = 'F2';

	private const ASCII_REGULAR = [
		278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
		1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
		667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
		333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
		556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
	];

	private const ASCII_BOLD = [
		278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
		975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
		667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
		333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
		611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
	];

	/** Windows-1252 bytes 128-255 mapped to an ASCII letter of the same width, or a fixed width. */
	private const HIGH = [
		0x80 => 556, 0x85 => 1000, 0x91 => 222, 0x92 => 222, 0x93 => 333, 0x94 => 333, 0x95 => 350,
		0x96 => 556, 0x97 => 1000, 0xA0 => 278, 0xA7 => 556, 0xAB => 556, 0xB0 => 400, 0xBB => 556,
		0xC6 => 1000, 0xD7 => 584, 0xD8 => 778, 0xDF => 611, 0xE6 => 889, 0xF7 => 584, 0xF8 => 611,
	];
	private const BASE_LETTER = [
		0xC0 => 'A', 0xC1 => 'A', 0xC2 => 'A', 0xC3 => 'A', 0xC4 => 'A', 0xC5 => 'A', 0xC7 => 'C',
		0xC8 => 'E', 0xC9 => 'E', 0xCA => 'E', 0xCB => 'E', 0xCC => 'I', 0xCD => 'I', 0xCE => 'I', 0xCF => 'I',
		0xD0 => 'D', 0xD1 => 'N', 0xD2 => 'O', 0xD3 => 'O', 0xD4 => 'O', 0xD5 => 'O', 0xD6 => 'O',
		0xD9 => 'U', 0xDA => 'U', 0xDB => 'U', 0xDC => 'U', 0xDD => 'Y', 0xDE => 'P',
		0xE0 => 'a', 0xE1 => 'a', 0xE2 => 'a', 0xE3 => 'a', 0xE4 => 'a', 0xE5 => 'a', 0xE7 => 'c',
		0xE8 => 'e', 0xE9 => 'e', 0xEA => 'e', 0xEB => 'e', 0xEC => 'i', 0xED => 'i', 0xEE => 'i', 0xEF => 'i',
		0xF0 => 'o', 0xF1 => 'n', 0xF2 => 'o', 0xF3 => 'o', 0xF4 => 'o', 0xF5 => 'o', 0xF6 => 'o',
		0xF9 => 'u', 0xFA => 'u', 0xFB => 'u', 0xFC => 'u', 0xFD => 'y', 0xFE => 'p', 0xFF => 'y',
	];

	/** Width of a Windows-1252 encoded string in points. */
	public static function width(string $cp1252, string $font, float $size): float {
		$table = $font === self::BOLD ? self::ASCII_BOLD : self::ASCII_REGULAR;
		$total = 0;
		$length = strlen($cp1252);
		for ($i = 0; $i < $length; $i++) {
			$total += self::glyph(ord($cp1252[$i]), $table);
		}
		return $total * $size / 1000;
	}

	private static function glyph(int $code, array $table): int {
		if ($code >= 32 && $code <= 126) {
			return $table[$code - 32];
		}
		if (isset(self::BASE_LETTER[$code])) {
			return $table[ord(self::BASE_LETTER[$code]) - 32];
		}
		return self::HIGH[$code] ?? 556;
	}
}
