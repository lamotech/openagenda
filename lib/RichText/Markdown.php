<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\RichText;

/**
 * Safe renderer for the rich-text fields of agenda items (sagsfremstilling,
 * indstilling, lovgrundlag, økonomi). The fields are stored as Markdown, as
 * written by Nextcloud Text.
 *
 * Only a fixed subset is rendered: paragraphs (every line break is kept),
 * headings, bullet, numbered and task lists (nested), quotes, code, rules,
 * tables, Nextcloud Text callouts, and inline strong, emphasis, underline,
 * strike-through, code and links. Everything else - including all HTML - is
 * shown as escaped text. Links are only made for http(s) and mailto URLs, and
 * images are reduced to their alt text, so nothing is loaded from elsewhere.
 *
 * The frontend has an identical implementation (src/richtext.ts); both are
 * tested against tests/fixtures/richtext.json.
 */
final class Markdown {
	private const MARKER = '/^( *)([-*+]|\d{1,9}[.)])( +|$)(.*)$/';
	private const FENCE = '/^ {0,3}(`{3,}|~{3,})/';
	private const HEADING = '/^ {0,3}(#{1,6})(?:[ \t]+(.*?))?[ \t]*$/';
	private const RULE = '/^ {0,3}([-*_])(?:[ \t]*\1){2,}[ \t]*$/';
	private const QUOTE = '/^ {0,3}>/';
	private const CALLOUT = '/^:::[ \t]*(info|success|warn|error)[ \t]*$/';
	private const CALLOUT_END = '/^:::[ \t]*$/';
	private const TABLE_SEPARATOR = '/^ {0,3}\|?[ \t]*:?-+:?[ \t]*(\|[ \t]*:?-+:?[ \t]*)*\|?[ \t]*$/';
	private const SAFE_URL = '/^(https?:\/\/|mailto:)/i';
	private const LINK_ATTRIBUTES = ' rel="noopener noreferrer nofollow" target="_blank"';

	/** Markdown → HTML fragment (only the elements listed above, all text escaped). */
	public static function toHtml(?string $markdown): string {
		return self::renderBlocks(self::parse($markdown ?? ''));
	}

	/**
	 * Markdown → flat blocks of plain text, for the PDF protocol.
	 *
	 * @return list<array{type: 'heading'|'paragraph'|'item'|'rule', text: string, prefix: string, level: int}>
	 */
	public static function toPlainBlocks(?string $markdown): array {
		$result = [];
		self::flatten(self::parse($markdown ?? ''), 0, $result);
		return $result;
	}

	/**
	 * Markdown → plain text (inline formatting removed), e.g. for previews.
	 *
	 * @psalm-api
	 */
	public static function toPlainText(?string $markdown): string {
		$lines = [];
		foreach (self::toPlainBlocks($markdown) as $block) {
			if ($block['type'] !== 'rule') {
				$lines[] = str_repeat('  ', $block['level']) . ($block['prefix'] !== '' ? $block['prefix'] . ' ' : '') . $block['text'];
			}
		}
		return implode("\n", $lines);
	}

	/* ---------------------------------------------------------------- parsing */

	/** @return list<array> */
	private static function parse(string $markdown): array {
		$text = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $markdown);
		$text = str_replace("\t", '    ', $text);
		return self::parseLines(explode("\n", $text));
	}

	/**
	 * @param list<string> $lines
	 * @return list<array>
	 */
	private static function parseLines(array $lines): array {
		$blocks = [];
		$n = count($lines);
		$i = 0;
		while ($i < $n) {
			$line = $lines[$i];
			if (trim($line) === '') {
				$i++;
				continue;
			}
			if (preg_match(self::FENCE, $line, $m)) {
				$fence = $m[1];
				$code = [];
				$i++;
				while ($i < $n && !preg_match('/^ {0,3}' . preg_quote($fence[0], '/') . '{' . strlen($fence) . ',}[ \t]*$/', $lines[$i])) {
					$code[] = $lines[$i];
					$i++;
				}
				$i++;
				$blocks[] = ['type' => 'code', 'text' => implode("\n", $code)];
				continue;
			}
			if (preg_match(self::CALLOUT, $line, $m)) {
				$inner = [];
				$i++;
				while ($i < $n && !preg_match(self::CALLOUT_END, $lines[$i])) {
					$inner[] = $lines[$i];
					$i++;
				}
				$i++;
				$blocks[] = ['type' => 'callout', 'kind' => $m[1], 'blocks' => self::parseLines($inner)];
				continue;
			}
			if (preg_match(self::HEADING, $line, $m)) {
				$blocks[] = ['type' => 'heading', 'level' => strlen($m[1]), 'text' => preg_replace('/[ \t]+#+$/', '', $m[2] ?? '')];
				$i++;
				continue;
			}
			if (preg_match(self::RULE, $line)) {
				$blocks[] = ['type' => 'rule'];
				$i++;
				continue;
			}
			if (preg_match(self::QUOTE, $line)) {
				$inner = [];
				while ($i < $n && preg_match(self::QUOTE, $lines[$i])) {
					$inner[] = (string)preg_replace('/^ {0,3}> ?/', '', $lines[$i]);
					$i++;
				}
				$blocks[] = ['type' => 'quote', 'blocks' => self::parseLines($inner)];
				continue;
			}
			if (str_contains($line, '|') && $i + 1 < $n && str_contains($lines[$i + 1], '-') && preg_match(self::TABLE_SEPARATOR, $lines[$i + 1])) {
				$header = self::cells($line);
				$rows = [];
				$i += 2;
				while ($i < $n && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
					$rows[] = self::cells($lines[$i]);
					$i++;
				}
				$blocks[] = ['type' => 'table', 'header' => $header, 'rows' => $rows];
				continue;
			}
			if (preg_match(self::MARKER, $line)) {
				$blocks[] = self::parseList($lines, $i);
				continue;
			}
			$paragraph = [];
			while ($i < $n && trim($lines[$i]) !== '' && ($paragraph === [] || !self::startsBlock($lines[$i]))) {
				$paragraph[] = $lines[$i];
				$i++;
			}
			$blocks[] = ['type' => 'paragraph', 'lines' => $paragraph];
		}
		return $blocks;
	}

	private static function startsBlock(string $line): bool {
		return preg_match(self::FENCE, $line) || preg_match(self::CALLOUT, $line) || preg_match(self::HEADING, $line)
			|| preg_match(self::RULE, $line) || preg_match(self::QUOTE, $line) || preg_match(self::MARKER, $line);
	}

	/** @param list<string> $lines */
	private static function parseList(array $lines, int &$i): array {
		$n = count($lines);
		preg_match(self::MARKER, $lines[$i], $first);
		$baseIndent = strlen($first[1]);
		$ordered = ctype_digit($first[2][0]);
		$items = [];
		while ($i < $n && preg_match(self::MARKER, $lines[$i], $m) && strlen($m[1]) === $baseIndent && ctype_digit($m[2][0]) === $ordered) {
			$contentIndent = $baseIndent + strlen($m[2]) + max(1, strlen($m[3]));
			$itemLines = [$m[4]];
			$i++;
			while ($i < $n) {
				$line = $lines[$i];
				$indent = strlen($line) - strlen(ltrim($line, ' '));
				if (trim($line) === '') {
					$next = $i + 1;
					while ($next < $n && trim($lines[$next]) === '') {
						$next++;
					}
					if ($next < $n && strlen($lines[$next]) - strlen(ltrim($lines[$next], ' ')) > $baseIndent) {
						$itemLines[] = '';
						$i++;
						continue;
					}
					break;
				}
				if ($indent > $baseIndent) {
					$itemLines[] = substr($line, min($indent, $contentIndent));
					$i++;
					continue;
				}
				if (self::startsBlock($line)) {
					break;
				}
				$itemLines[] = ltrim($line, ' ');
				$i++;
			}
			$checked = null;
			if (preg_match('/^\[([ xX])\][ \t]+(.*)$/', $itemLines[0], $task)) {
				$checked = $task[1] !== ' ';
				$itemLines[0] = $task[2];
			}
			$items[] = ['checked' => $checked, 'blocks' => self::parseLines($itemLines)];
			// Blank lines between items keep the list going.
			$next = $i;
			while ($next < $n && trim($lines[$next]) === '') {
				$next++;
			}
			if ($next > $i && $next < $n && preg_match(self::MARKER, $lines[$next], $m2) && strlen($m2[1]) === $baseIndent && ctype_digit($m2[2][0]) === $ordered) {
				$i = $next;
			}
		}
		return ['type' => 'list', 'ordered' => $ordered, 'start' => $ordered ? (int)$first[2] : 1, 'items' => $items];
	}

	/** @return list<string> */
	private static function cells(string $row): array {
		$row = trim($row);
		$row = preg_replace('/^\|/', '', $row);
		$row = preg_replace('/(?<!\\\\)\|$/', '', $row);
		return array_map(static fn (string $c) => str_replace('\\|', '|', trim($c)), preg_split('/(?<!\\\\)\|/', $row));
	}

	/* -------------------------------------------------------------- rendering */

	/** @param list<array> $blocks */
	private static function renderBlocks(array $blocks, bool $tight = false): string {
		$html = [];
		foreach ($blocks as $block) {
			$html[] = match ($block['type']) {
				'paragraph' => $tight ? self::paragraph($block['lines'], true) : '<p>' . self::paragraph($block['lines'], true) . '</p>',
				'heading' => '<h' . min($block['level'] + 3, 6) . '>' . self::inline($block['text'], true) . '</h' . min($block['level'] + 3, 6) . '>',
				'rule' => '<hr>',
				'code' => '<pre><code>' . self::escape($block['text']) . '</code></pre>',
				'quote' => '<blockquote>' . self::renderBlocks($block['blocks']) . '</blockquote>',
				'callout' => '<div class="callout callout-' . $block['kind'] . '">' . self::renderBlocks($block['blocks']) . '</div>',
				'table' => self::table($block),
				'list' => self::listHtml($block),
				default => '',
			};
		}
		return implode("\n", $html);
	}

	private static function listHtml(array $list): string {
		$tag = $list['ordered'] ? 'ol' : 'ul';
		$html = '<' . $tag . ($list['ordered'] && $list['start'] !== 1 ? ' start="' . $list['start'] . '"' : '') . '>';
		foreach ($list['items'] as $item) {
			$paragraphs = count(array_filter($item['blocks'], static fn (array $b): bool => $b['type'] === 'paragraph'));
			$html .= $item['checked'] === null ? '<li>' : '<li class="task">' . ($item['checked'] ? '☑ ' : '☐ ');
			$html .= self::renderBlocks($item['blocks'], $paragraphs <= 1) . '</li>';
		}
		return $html . '</' . $tag . '>';
	}

	private static function table(array $table): string {
		$html = '<table><thead><tr>';
		foreach ($table['header'] as $cell) {
			$html .= '<th>' . self::inline($cell, true) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ($table['rows'] as $row) {
			$html .= '<tr>';
			foreach ($row as $cell) {
				$html .= '<td>' . self::inline($cell, true) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}

	/** @param list<string> $lines */
	private static function paragraph(array $lines, bool $html): string {
		$joined = implode("\n", array_map(static fn (string $l) => preg_replace('/(\\\\| {2,})$/', '', ltrim($l, ' ')), $lines));
		$text = self::inline(rtrim($joined), $html);
		return $html ? str_replace("\n", "<br>\n", $text) : $text;
	}

	/**
	 * Inline Markdown → HTML (or plain text). Code, escapes and links become
	 * placeholders first, so emphasis can never break them.
	 */
	private static function inline(string $text, bool $html, bool $autolink = true): string {
		$tokens = [];
		$hold = static function (string $value) use (&$tokens): string {
			$tokens[] = $value;
			return "\0" . (count($tokens) - 1) . "\0";
		};
		$escape = static fn (string $v): string => $html ? self::escape($v) : $v;
		$text = str_replace("\0", '', $text);

		$text = preg_replace_callback('/(`+)(.+?)\1/s', static fn ($m) => $hold($html ? '<code>' . self::escape(trim($m[2])) . '</code>' : trim($m[2])), $text);
		$text = preg_replace_callback('/\\\\([!"#$%&\'()*+,\-.\/:;<=>?@\[\\\\\]^_`{|}~])/', static fn ($m) => $hold($escape($m[1])), $text);
		$text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]*)(?:\s+"[^"]*")?\)/', static fn ($m) => $hold($escape($m[1])), $text);
		$text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', static function ($m) use ($hold, $html): string {
			$label = self::inline($m[1], $html, false);
			if (!preg_match(self::SAFE_URL, $m[2])) {
				return $hold($label);
			}
			if (!$html) {
				return $hold($label === $m[2] ? $label : $label . ' (' . $m[2] . ')');
			}
			return $hold('<a href="' . self::escape($m[2]) . '"' . self::LINK_ATTRIBUTES . '>' . $label . '</a>');
		}, $text);
		$link = static fn (string $url): string => $html ? '<a href="' . self::escape($url) . '"' . self::LINK_ATTRIBUTES . '>' . self::escape($url) . '</a>' : $url;
		$text = preg_replace_callback('/<((?:https?:\/\/|mailto:)[^\s<>]+)>/i', static fn ($m) => $hold($link($m[1])), $text);
		if ($autolink) {
			$text = preg_replace_callback('/\bhttps?:\/\/[^\s<>"\0]+/i', static function ($m) use ($hold, $link): string {
				$url = $m[0];
				$trail = '';
				while ($url !== '' && (in_array(substr($url, -1), ['.', ',', ';', ':', '!', '?', '\'', '"'], true) || (substr($url, -1) === ')' && substr_count($url, '(') < substr_count($url, ')')))) {
					$trail = substr($url, -1) . $trail;
					$url = substr($url, 0, -1);
				}
				return $hold($link($url)) . $trail;
			}, $text);
		}

		$text = $escape($text);
		foreach ([
			['/\*\*(?=\S)(.+?)(?<=\S)\*\*/su', 'strong'],
			['/__(?=\S)(.+?)(?<=\S)__/su', 'u'],
			['/~~(?=\S)(.+?)(?<=\S)~~/su', 'del'],
			['/\*(?=\S)(.+?)(?<=\S)\*/su', 'em'],
			['/(?<![\p{L}\p{N}_])_(?=\S)(.+?)(?<=\S)_(?![\p{L}\p{N}_])/su', 'em'],
		] as [$pattern, $tag]) {
			$text = preg_replace($pattern, $html ? '<' . $tag . '>$1</' . $tag . '>' : '$1', $text);
		}
		return preg_replace_callback('/\0(\d+)\0/', static fn ($m) => $tokens[(int)$m[1]], $text);
	}

	private static function escape(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/* ------------------------------------------------------- plain text (PDF) */

	/**
	 * @param list<array> $blocks
	 * @param list<array> $result
	 */
	private static function flatten(array $blocks, int $level, array &$result): void {
		$add = static function (string $type, string $text, string $prefix = '') use (&$result, $level): void {
			$result[] = ['type' => $type, 'text' => $text, 'prefix' => $prefix, 'level' => $level];
		};
		foreach ($blocks as $block) {
			switch ($block['type']) {
				case 'paragraph':
					$add('paragraph', self::paragraph($block['lines'], false));
					break;
				case 'heading':
					$add('heading', self::inline($block['text'], false));
					break;
				case 'rule':
					$add('rule', '');
					break;
				case 'code':
					$add('paragraph', $block['text']);
					break;
				case 'quote':
				case 'callout':
					self::flatten($block['blocks'], $level + 1, $result);
					break;
				case 'table':
					foreach (array_merge([$block['header']], $block['rows']) as $row) {
						$add('paragraph', implode(' | ', array_map(static fn (string $c): string => self::inline($c, false), $row)));
					}
					break;
				case 'list':
					$number = $block['start'];
					foreach ($block['items'] as $item) {
						$prefix = $item['checked'] !== null ? ($item['checked'] ? '[x]' : '[ ]') : ($block['ordered'] ? $number++ . '.' : '•');
						$first = $item['blocks'][0] ?? null;
						$rest = $item['blocks'];
						if ($first !== null && $first['type'] === 'paragraph') {
							$add('item', self::paragraph($first['lines'], false), $prefix);
							array_shift($rest);
						} else {
							$add('item', '', $prefix);
						}
						self::flatten($rest, $level + 1, $result);
					}
					break;
			}
		}
	}
}
