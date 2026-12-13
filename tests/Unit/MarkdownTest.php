<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Tests\Unit;

use OCA\OpenAgenda\RichText\Markdown;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The server renderer against the fixtures shared with the frontend renderer
 * (tests/js/richtext.test.mjs checks src/richtext.ts against the same file).
 */
final class MarkdownTest extends TestCase {
	/** @return array<string, array{string, string, string}> */
	public static function fixtures(): array {
		$cases = [];
		foreach (json_decode((string)file_get_contents(__DIR__ . '/../fixtures/richtext.json'), true, 512, JSON_THROW_ON_ERROR) as $fixture) {
			$cases[$fixture['name']] = [$fixture['markdown'], $fixture['html'], $fixture['plain']];
		}
		return $cases;
	}

	#[DataProvider('fixtures')]
	public function testFixture(string $markdown, string $html, string $plain): void {
		$this->assertSame($html, Markdown::toHtml($markdown));
		$this->assertSame($plain, Markdown::toPlainText($markdown));
	}

	/** No input may produce an element or attribute outside the allow-list. */
	public function testOnlyAllowedMarkup(): void {
		$inputs = [
			'<img src=x onerror=alert(1)>', '[a](javascript:alert(1))', '[a](JAVASCRIPT:alert(1))', '[a](data:text/html,x)',
			'<javascript:alert(1)>', '![x](https://evil.example/t.png" onerror="alert(1))', '`<script>`', "```\n<iframe>\n```",
			'**<svg onload=alert(1)>**', '[<b>x</b>](https://example.dk)', "| <a> | b |\n|---|---|\n| <c> | d |", "::: info\n<style>x</style>\n:::",
			'https://example.dk/"><script>', '[x](https://example.dk "title" onclick="y")', "\0<script>",
		];
		foreach ($inputs as $input) {
			$html = Markdown::toHtml($input);
			preg_match_all('/<\/?([a-z0-9]+)([^>]*)>/i', $html, $tags, PREG_SET_ORDER);
			foreach ($tags as $tag) {
				$this->assertContains(strtolower($tag[1]), ['p', 'br', 'strong', 'em', 'u', 'del', 'code', 'pre', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'a', 'div'], $input . ' → ' . $html);
				$attributes = trim($tag[2]);
				if ($attributes !== '') {
					$this->assertMatchesRegularExpression('/^(href="(https?:\/\/|mailto:)[^"]*" rel="noopener noreferrer nofollow" target="_blank"|class="(task|callout callout-(info|success|warn|error))"|start="\d+")$/', $attributes, $input . ' → ' . $html);
				}
			}
		}
	}

	public function testPlainBlocksForPdf(): void {
		$blocks = Markdown::toPlainBlocks("## Baggrund\nTekst med **fed**.\n\n1. et\n   - under\n2. to\n\n---");
		$this->assertSame([
			['type' => 'heading', 'text' => 'Baggrund', 'prefix' => '', 'level' => 0],
			['type' => 'paragraph', 'text' => 'Tekst med fed.', 'prefix' => '', 'level' => 0],
			['type' => 'item', 'text' => 'et', 'prefix' => '1.', 'level' => 0],
			['type' => 'item', 'text' => 'under', 'prefix' => '•', 'level' => 1],
			['type' => 'item', 'text' => 'to', 'prefix' => '2.', 'level' => 0],
			['type' => 'rule', 'text' => '', 'prefix' => '', 'level' => 0],
		], $blocks);
	}
}
