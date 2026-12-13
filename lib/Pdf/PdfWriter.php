<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Pdf;

/**
 * Minimal, dependency-free PDF 1.4 writer for text documents (A4 portrait).
 *
 * Uses the standard fonts Helvetica and Helvetica-Bold with WinAnsiEncoding, so
 * no fonts are embedded. Text is converted from UTF-8 to Windows-1252, which
 * covers Danish and other Western European languages; characters outside it
 * are transliterated or replaced by "?". Only text, filled rectangles and
 * lines are supported – enough for protocols, and easy to review.
 */
final class PdfWriter {
	public const PAGE_WIDTH = 595.28;
	public const PAGE_HEIGHT = 841.89;
	private const MARGIN_X = 56.0;
	private const MARGIN_TOP = 60.0;
	private const MARGIN_BOTTOM = 64.0;

	/** @var list<string> content streams, one per page */
	private array $pages = [];
	private string $current = '';
	private float $y = 0;
	private bool $started = false;

	/** @param array<string, string> $info document metadata (Title, Author, Subject, Creator) */
	public function __construct(
		private array $info = [],
		private string $footerLeft = '',
	) {
	}

	public function contentWidth(): float {
		return self::PAGE_WIDTH - 2 * self::MARGIN_X;
	}

	/**
	 * A paragraph of wrapped text. Newlines in $text start new lines.
	 *
	 * @param array{0: float, 1: float, 2: float} $color RGB 0..1
	 */
	public function text(string $text, float $size = 10.5, bool $bold = false, array $color = [0.13, 0.13, 0.13], float $indent = 0, float $spaceAfter = 6): void {
		$font = $bold ? FontMetrics::BOLD : FontMetrics::REGULAR;
		$lineHeight = $size * 1.35;
		foreach ($this->wrap($text, $font, $size, $this->contentWidth() - $indent) as $line) {
			$this->ensureSpace($lineHeight);
			$this->y -= $lineHeight;
			$this->drawText($line, $font, $size, self::MARGIN_X + $indent, $this->y + ($lineHeight - $size) / 2 + 1, $color);
		}
		$this->y -= $spaceAfter;
	}

	/** A heading that is never left alone at the bottom of a page. */
	public function heading(string $text, float $size = 14, float $spaceBefore = 10): void {
		$this->ensureSpace($spaceBefore + $size * 1.35 * 3);
		$this->y -= $spaceBefore;
		$this->text($text, $size, true, [0.08, 0.08, 0.08], 0, 4);
	}

	/**
	 * Text on a coloured background with a coloured left border; split over pages
	 * when necessary.
	 *
	 * @param list<array{text: string, bold?: bool, size?: float}> $paragraphs
	 * @param array{0: float, 1: float, 2: float} $background
	 * @param array{0: float, 1: float, 2: float} $border
	 */
	public function box(array $paragraphs, array $background, array $border, float $spaceAfter = 8): void {
		$padding = 8.0;
		$innerWidth = $this->contentWidth() - 2 * $padding - 4;
		$lines = [];
		foreach ($paragraphs as $index => $paragraph) {
			$size = $paragraph['size'] ?? 10.5;
			$font = ($paragraph['bold'] ?? false) ? FontMetrics::BOLD : FontMetrics::REGULAR;
			foreach ($this->wrap($paragraph['text'], $font, $size, $innerWidth) as $line) {
				$lines[] = [$line, $font, $size, $size * 1.35];
			}
			if ($index < count($paragraphs) - 1) {
				$lines[] = ['', $font, $size, 4.0];
			}
		}
		$i = 0;
		while ($i < count($lines)) {
			$this->ensureSpace($lines[$i][3] + 2 * $padding);
			$available = $this->y - self::MARGIN_BOTTOM - 2 * $padding;
			$segment = [];
			$height = 0;
			while ($i < count($lines) && ($segment === [] || $height + $lines[$i][3] <= $available)) {
				$segment[] = $lines[$i];
				$height += $lines[$i][3];
				$i++;
			}
			$top = $this->y;
			$boxHeight = $height + 2 * $padding;
			$this->rect(self::MARGIN_X, $top - $boxHeight, $this->contentWidth(), $boxHeight, $background);
			$this->rect(self::MARGIN_X, $top - $boxHeight, 3, $boxHeight, $border);
			$y = $top - $padding;
			foreach ($segment as [$line, $font, $size, $lineHeight]) {
				$y -= $lineHeight;
				if ($line !== '') {
					$this->drawText($line, $font, $size, self::MARGIN_X + 4 + $padding, $y + ($lineHeight - $size) / 2 + 1, [0.1, 0.1, 0.1]);
				}
			}
			$this->y = $top - $boxHeight;
		}
		$this->y -= $spaceAfter;
	}

	public function rule(float $spaceBefore = 6, float $spaceAfter = 10): void {
		$this->ensureSpace($spaceBefore + $spaceAfter + 1);
		$this->y -= $spaceBefore;
		$this->current .= sprintf("0.8 0.8 0.8 RG 0.6 w %.2F %.2F m %.2F %.2F l S\n", self::MARGIN_X, $this->y, self::PAGE_WIDTH - self::MARGIN_X, $this->y);
		$this->y -= $spaceAfter;
	}

	public function space(float $points): void {
		$this->ensureSpace(0);
		$this->y -= $points;
	}

	public function newPage(): void {
		if ($this->started) {
			$this->pages[] = $this->current;
		}
		$this->started = true;
		$this->current = '';
		$this->y = self::PAGE_HEIGHT - self::MARGIN_TOP;
	}

	/** The finished PDF document. */
	public function output(): string {
		if (!$this->started) {
			$this->newPage();
		}
		$pages = [...$this->pages, $this->current];
		$count = count($pages);

		$objects = [];
		$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$kids = [];
		$fontRegular = 3;
		$fontBold = 4;
		$objects[$fontRegular] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objects[$fontBold] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		$next = 5;
		foreach ($pages as $index => $stream) {
			$stream .= $this->footer($index + 1, $count);
			$compressed = gzcompress($stream, 6);
			$contentId = $next++;
			$pageId = $next++;
			$objects[$contentId] = '<< /Length ' . strlen($compressed) . " /Filter /FlateDecode >>\nstream\n" . $compressed . "\nendstream";
			$objects[$pageId] = sprintf(
				'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>',
				self::PAGE_WIDTH, self::PAGE_HEIGHT, $fontRegular, $fontBold, $contentId,
			);
			$kids[] = $pageId . ' 0 R';
		}
		$objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';
		$infoId = $next++;
		$info = ['Producer' => 'OpenAgenda'] + $this->info;
		$entries = [];
		foreach ($info as $key => $value) {
			$entries[] = '/' . $key . ' ' . self::utf16String($value);
		}
		$entries[] = '/CreationDate (D:' . gmdate('YmdHis') . 'Z)';
		$objects[$infoId] = '<< ' . implode(' ', $entries) . ' >>';
		ksort($objects);

		$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $id => $body) {
			$offsets[$id] = strlen($pdf);
			$pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref = strlen($pdf);
		$pdf .= "xref\n0 " . ($next) . "\n0000000000 65535 f \n";
		for ($id = 1; $id < $next; $id++) {
			$pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
		}
		$pdf .= "trailer\n<< /Size " . $next . ' /Root 1 0 R /Info ' . $infoId . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
		return $pdf;
	}

	/** UTF-8 to Windows-1252 (the encoding of the standard fonts). */
	public static function encode(string $utf8): string {
		$utf8 = strtr($utf8, ["\u{2212}" => '-', "\u{2010}" => '-', "\u{2011}" => '-', "\u{00AD}" => '', "\t" => '    ']);
		$converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $utf8);
		if ($converted === false) {
			$converted = mb_convert_encoding($utf8, 'Windows-1252', 'UTF-8');
		}
		// Remaining control characters are not printable.
		return (string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $converted);
	}

	/** @return list<string> Windows-1252 encoded lines */
	private function wrap(string $text, string $font, float $size, float $width): array {
		$lines = [];
		foreach (preg_split('/\r\n|\r|\n/', $text) ?: [''] as $paragraph) {
			$words = preg_split('/ +/', self::encode($paragraph)) ?: [''];
			$line = '';
			foreach ($words as $word) {
				$candidate = $line === '' ? $word : $line . ' ' . $word;
				if (FontMetrics::width($candidate, $font, $size) <= $width) {
					$line = $candidate;
					continue;
				}
				if ($line !== '') {
					$lines[] = $line;
				}
				// A single word wider than the line is broken by characters.
				while (FontMetrics::width($word, $font, $size) > $width && strlen($word) > 1) {
					$cut = strlen($word) - 1;
					while ($cut > 1 && FontMetrics::width(substr($word, 0, $cut), $font, $size) > $width) {
						$cut--;
					}
					$lines[] = substr($word, 0, $cut);
					$word = substr($word, $cut);
				}
				$line = $word;
			}
			$lines[] = $line;
		}
		return $lines;
	}

	private function ensureSpace(float $height): void {
		if (!$this->started) {
			$this->newPage();
		}
		if ($this->y - $height < self::MARGIN_BOTTOM) {
			$this->newPage();
		}
	}

	/** @param array{0: float, 1: float, 2: float} $color */
	private function drawText(string $cp1252, string $font, float $size, float $x, float $y, array $color): void {
		$this->current .= sprintf("BT %.3F %.3F %.3F rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $color[0], $color[1], $color[2], $font, $size, $x, $y, self::escape($cp1252));
	}

	/** @param array{0: float, 1: float, 2: float} $color */
	private function rect(float $x, float $y, float $w, float $h, array $color): void {
		$this->current .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $color[0], $color[1], $color[2], $x, $y, $w, $h);
	}

	private function footer(int $page, int $count): string {
		$size = 8.5;
		$right = self::encode('Side ' . $page . ' af ' . $count);
		$out = sprintf("0.8 0.8 0.8 RG 0.5 w %.2F %.2F m %.2F %.2F l S\n", self::MARGIN_X, 44.0, self::PAGE_WIDTH - self::MARGIN_X, 44.0);
		$out .= sprintf("BT 0.4 0.4 0.4 rg /F1 %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $size, self::PAGE_WIDTH - self::MARGIN_X - FontMetrics::width($right, FontMetrics::REGULAR, $size), 32.0, self::escape($right));
		if ($this->footerLeft !== '') {
			$left = self::encode($this->footerLeft);
			$max = $this->contentWidth() - 80;
			while ($left !== '' && FontMetrics::width($left, FontMetrics::REGULAR, $size) > $max) {
				$left = substr($left, 0, -1);
			}
			$out .= sprintf("BT 0.4 0.4 0.4 rg /F1 %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $size, self::MARGIN_X, 32.0, self::escape($left));
		}
		return $out;
	}

	private static function escape(string $cp1252): string {
		return strtr($cp1252, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => '']);
	}

	/** Metadata strings as UTF-16BE with BOM, so any character survives. */
	private static function utf16String(string $utf8): string {
		return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($utf8, 'UTF-16BE', 'UTF-8'))) . '>';
	}
}
