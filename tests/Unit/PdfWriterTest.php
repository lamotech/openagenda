<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Unit;

use OCA\OpenAgenda\Pdf\FontMetrics;
use OCA\OpenAgenda\Pdf\PdfWriter;
use OCA\OpenAgenda\Service\ProtocolPdfRenderer;
use PHPUnit\Framework\TestCase;

final class PdfWriterTest extends TestCase {
	/** @return list<string> decompressed page content streams */
	private function streams(string $pdf): array {
		preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
		return array_map(static fn ($s) => (string)gzuncompress($s), $m[1]);
	}

	public function testStructureAndCrossReferenceTable(): void {
		$pdf = new PdfWriter(['Title' => 'Prøve – æøå']);
		$pdf->heading('Overskrift');
		$pdf->text('Tekst');
		$out = $pdf->output();
		$this->assertStringStartsWith("%PDF-1.4\n", $out);
		$this->assertStringEndsWith("%%EOF\n", $out);
		preg_match('/startxref\n(\d+)\n/', $out, $m);
		$xref = (int)$m[1];
		$this->assertSame('xref', substr($out, $xref, 4));
		preg_match('/xref\n0 (\d+)\n/', substr($out, $xref), $count);
		$lines = explode("\n", substr($out, $xref));
		for ($id = 1; $id < (int)$count[1]; $id++) {
			$offset = (int)substr($lines[2 + $id], 0, 10);
			$this->assertSame($id . ' 0 obj', substr($out, $offset, strlen($id . ' 0 obj')), 'object ' . $id);
		}
		// Metadata as UTF-16BE: Danish letters survive.
		$this->assertStringContainsString('/Title <FEFF' . strtoupper(bin2hex(mb_convert_encoding('Prøve – æøå', 'UTF-16BE', 'UTF-8'))) . '>', $out);
	}

	public function testTextIsWinAnsiEncodedAndEscaped(): void {
		$pdf = new PdfWriter();
		$pdf->text('Æblegrød (med fløde) \\ “citat” – €');
		$stream = $this->streams($pdf->output())[0];
		$this->assertStringContainsString("(\xC6blegr\xF8d \\(med fl\xF8de\\) \\\\ \x93citat\x94 \x96 \x80) Tj", $stream);
	}

	public function testLongTextWrapsAndBreaksPages(): void {
		$pdf = new PdfWriter([], 'Fod');
		$pdf->text(str_repeat('Ord ', 3000));
		$streams = $this->streams($pdf->output());
		$this->assertGreaterThan(1, count($streams));
		$this->assertStringContainsString('(Side 1 af ' . count($streams) . ')', $streams[0]);
		$this->assertStringContainsString('(Fod)', $streams[0]);
		preg_match_all('/Td \((.*?)\) Tj/', $streams[0], $m);
		foreach ($m[1] as $line) {
			$this->assertLessThanOrEqual((new PdfWriter())->contentWidth(), FontMetrics::width($line, FontMetrics::REGULAR, 10.5));
		}
	}

	public function testProtocolRendererShowsDecisionsAndSignatures(): void {
		$content = [
			'municipality' => 'Demo Kommune', 'committee' => ['name' => 'Økonomiudvalget'], 'version' => 1, 'status' => 'approved', 'approvedAt' => 1796119200,
			'meeting' => ['title' => 'Møde', 'startsAt' => 1796119200, 'location' => null],
			'items' => [
				['number' => 1, 'title' => 'Budget', 'isPublic' => false, 'caseNumber' => '2026-1', 'previousTreatments' => [], 'recommendation' => 'Godkend', 'decision' => ['label' => 'Godkendt', 'text' => 'Ja']],
				['number' => 2, 'restricted' => true],
			],
		];
		$streams = implode("\n", $this->streams((new ProtocolPdfRenderer())->render($content, [['name' => 'Anna', 'signedAt' => 1796119200, 'valid' => true], ['name' => 'Bo', 'signedAt' => 1796119200, 'valid' => false]], str_repeat('a', 64))));
		foreach (['(Beslutningsprotokol)', '(1. Budget)', '(Lukket punkt', '(Godkendt)', '(2. Lukket punkt)', '(Underskrifter)', 'Anna \x96 underskrevet elektronisk', 'UGYLDIG'] as $needle) {
			$this->assertStringContainsString(stripcslashes($needle), $streams, $needle);
		}
		$draft = implode("\n", $this->streams((new ProtocolPdfRenderer())->render(['status' => 'draft'] + $content, [], str_repeat('a', 64))));
		$this->assertStringContainsString('kan ikke underskrives', $draft);
	}

	/** Markdown (v0.8 content) is laid out as lists; older content stays plain text. */
	public function testRecommendationFormatFollowsTheContent(): void {
		$content = [
			'municipality' => 'Demo Kommune', 'committee' => ['name' => 'Økonomiudvalget'], 'version' => 1, 'status' => 'approved', 'approvedAt' => 1796119200,
			'meeting' => ['title' => 'Møde', 'startsAt' => 1796119200, 'location' => null],
			'items' => [
				['number' => 1, 'title' => 'Budget', 'isPublic' => true, 'caseNumber' => null, 'previousTreatments' => [],
					'recommendation' => "Forvaltningen indstiller, at\n- **budgettet** godkendes\n- sagen sendes videre", 'decision' => null],
			],
		];
		$markdown = implode("\n", $this->streams((new ProtocolPdfRenderer())->render(['textFormat' => 'markdown'] + $content, [], str_repeat('a', 64))));
		$this->assertStringContainsString("(\x95 budgettet godkendes)", $markdown);
		$this->assertStringNotContainsString('**', $markdown);
		$plain = implode("\n", $this->streams((new ProtocolPdfRenderer())->render($content, [], str_repeat('a', 64))));
		$this->assertStringContainsString('(- **budgettet** godkendes)', $plain);

		$html = (new \OCA\OpenAgenda\Service\ProtocolRenderer())->render(['textFormat' => 'markdown'] + $content);
		$this->assertStringContainsString('<ul><li><strong>budgettet</strong> godkendes</li><li>sagen sendes videre</li></ul>', $html);
		$legacy = (new \OCA\OpenAgenda\Service\ProtocolRenderer())->render($content);
		$this->assertStringContainsString('- **budgettet** godkendes', $legacy);
	}
}
