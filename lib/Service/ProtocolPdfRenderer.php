<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Pdf\PdfWriter;
use OCA\OpenAgenda\RichText\Markdown;

/**
 * Renders protocol content (the same structured array as the HTML protocol) as
 * a PDF document, followed by the electronic signatures. Like the HTML protocol
 * it is written in Danish (the records language).
 */
class ProtocolPdfRenderer {
	private const GREY = [0.35, 0.35, 0.35];

	/**
	 * @param list<array{name: string, signedAt: int, method?: string, valid: bool}> $signatures
	 */
	public function render(array $content, array $signatures, string $contentHash): string {
		$date = static fn (?int $ts): string => $ts === null ? '' : ProtocolRenderer::formatDate($ts);
		$approved = $content['status'] === 'approved';
		$title = 'Beslutningsprotokol – ' . $content['committee']['name'] . ' – ' . $date($content['meeting']['startsAt']);
		$pdf = new PdfWriter(
			['Title' => $title, 'Author' => (string)$content['municipality'], 'Subject' => 'Beslutningsprotokol, version ' . $content['version']],
			$content['committee']['name'] . ' · ' . $date($content['meeting']['startsAt']) . ' · version ' . $content['version'] . ($approved ? '' : ' (udkast)'),
		);

		$pdf->box([['text' => 'Demo – alle data er fiktive.', 'size' => 9]], [1.0, 0.953, 0.804], [0.88, 0.76, 0.42]);
		$pdf->text((string)$content['municipality'], 10, false, self::GREY, 0, 2);
		$pdf->text('Beslutningsprotokol', 22, true, [0.08, 0.08, 0.08], 0, 8);
		$pdf->text($content['committee']['name'], 12, true, [0.1, 0.1, 0.1], 0, 2);
		$pdf->text(
			'Møde: ' . $content['meeting']['title'] . "\n"
			. 'Dato: ' . $date($content['meeting']['startsAt']) . "\n"
			. 'Sted: ' . ($content['meeting']['location'] ?? '–'),
			10.5, false, [0.13, 0.13, 0.13], 0, 6,
		);
		if (($content['viewFiltered'] ?? false) === true) {
			$pdf->box([['text' => 'Filtreret udgave: punkter, du ikke har adgang til, er udeladt. Den officielle protokol findes hos sekretariatet.']], [0.965, 0.941, 0.878], [0.8, 0.65, 0.3]);
		}
		$status = $approved
			? 'Godkendt ' . $date(isset($content['approvedAt']) ? (int)$content['approvedAt'] : null)
			: 'Udkast – ikke godkendt';
		$pdf->text('Protokolversion ' . $content['version'] . ' · Status: ' . $status, 9.5, false, self::GREY, 0, 4);

		foreach ($content['items'] as $item) {
			$pdf->rule(8, 4);
			if (($item['restricted'] ?? false) === true) {
				$pdf->heading($item['number'] . '. Lukket punkt', 13, 4);
				$pdf->text('Du har ikke adgang til dette punkt.', 10.5, false, self::GREY);
				continue;
			}
			$pdf->heading($item['number'] . '. ' . $item['title'], 13, 4);
			$meta = [];
			if (!$item['isPublic']) {
				$meta[] = 'Lukket punkt';
			}
			if ($item['caseNumber'] !== null) {
				$meta[] = 'Sagsnr.: ' . $item['caseNumber'];
			}
			if ($meta !== []) {
				$pdf->text(implode(' · ', $meta), 9.5, false, self::GREY, 0, 4);
			}
			foreach ($item['previousTreatments'] as $previous) {
				$pdf->box([
					['text' => 'Tidligere behandling: ' . $previous['committeeName'] . ', ' . $date($previous['meetingStartsAt']), 'bold' => true, 'size' => 9.5],
					['text' => $previous['decisionLabel'], 'bold' => true, 'size' => 9.5],
					['text' => (string)($previous['decisionText'] ?? '–'), 'size' => 9.5],
				], [0.953, 0.953, 0.973], [0.6, 0.6, 0.75]);
			}
			if (!empty($item['disqualified'])) {
				$pdf->text('Inhabil – deltog ikke i behandlingen: ' . implode(', ', $item['disqualified']), 9.5, false, self::GREY);
			}
			$pdf->text('Indstilling', 11, true, [0.1, 0.1, 0.1], 0, 2);
			$this->longText($pdf, $item['recommendation'], ($content['textFormat'] ?? null) === 'markdown');
			$pdf->text('Beslutning', 11, true, [0.1, 0.1, 0.1], 0, 4);
			if ($item['decision'] === null) {
				$pdf->text('Ingen beslutning registreret.', 10.5, false, self::GREY);
			} else {
				$pdf->box([
					['text' => $item['decision']['label'], 'bold' => true],
					['text' => self::orDash($item['decision']['text'])],
				], [0.933, 0.961, 0.933], [0.176, 0.49, 0.196]);
			}
		}

		$pdf->rule(10, 4);
		$pdf->heading('Underskrifter', 13, 4);
		if (!$approved) {
			$pdf->text('Protokollen er et udkast og kan ikke underskrives.', 10.5, false, self::GREY);
		} elseif ($signatures === []) {
			$pdf->text('Protokollen er endnu ikke underskrevet.', 10.5, false, self::GREY);
		} else {
			foreach ($signatures as $signature) {
				$pdf->text(
					$signature['name'] . ' – underskrevet elektronisk ' . $date($signature['signedAt'])
					. (($signature['method'] ?? 'password') === 'declaration' ? ' (erklæring)' : ' (adgangskode)')
					. ($signature['valid'] ? '' : ' (UGYLDIG: protokollens indhold er ændret efter underskriften)'),
					10.5, false, $signature['valid'] ? [0.13, 0.13, 0.13] : [0.7, 0.1, 0.1], 0, 3,
				);
			}
			$pdf->space(4);
			$pdf->text('Underskrevet i OpenAgenda med Nextcloud-login, bekræftet med adgangskode eller med en erklæring og underskriverens indtastede navn. Hver underskrift er knyttet til protokollens indholds-hash.', 8.5, false, self::GREY);
		}
		$pdf->text('Indholds-hash (SHA-256): ' . $contentHash, 8, false, self::GREY);
		return $pdf->output();
	}

	/** A long text field: Markdown is laid out as headings, paragraphs and lists. */
	private function longText(PdfWriter $pdf, ?string $value, bool $markdown): void {
		if (!$markdown || $value === null || trim($value) === '') {
			$pdf->text(self::orDash($value));
			return;
		}
		foreach (Markdown::toPlainBlocks($value) as $block) {
			$indent = 14.0 * $block['level'];
			match ($block['type']) {
				'heading' => $pdf->text($block['text'], 10.5, true, [0.1, 0.1, 0.1], $indent, 3),
				'rule' => $pdf->rule(2, 6),
				'item' => $pdf->text($block['prefix'] . ' ' . $block['text'], 10.5, false, [0.13, 0.13, 0.13], $indent + 8, 3),
				default => $pdf->text($block['text'], 10.5, false, [0.13, 0.13, 0.13], $indent),
			};
		}
		$pdf->space(3);
	}

	private static function orDash(?string $value): string {
		return $value === null || trim($value) === '' ? '–' : $value;
	}
}
