/**
 * Safe Markdown renderer for the rich-text fields of agenda items.
 *
 * Identical to lib/RichText/Markdown.php (both are tested against
 * tests/fixtures/richtext.json): a fixed subset is rendered, all other text,
 * including HTML, is escaped. Links only for http(s) and mailto; images are
 * reduced to their alt text. The result may therefore be used with v-html.
 */

type Block =
	| { type: 'paragraph', lines: string[] }
	| { type: 'heading', level: number, text: string }
	| { type: 'rule' }
	| { type: 'code', text: string }
	| { type: 'quote', blocks: Block[] }
	| { type: 'callout', kind: string, blocks: Block[] }
	| { type: 'table', header: string[], rows: string[][] }
	| { type: 'list', ordered: boolean, start: number, items: { checked: boolean | null, blocks: Block[] }[] }

type ListItem = { checked: boolean | null, blocks: Block[] }

const MARKER = /^( *)([-*+]|\d{1,9}[.)])( +|$)(.*)$/
const FENCE = /^ {0,3}(`{3,}|~{3,})/
const HEADING = /^ {0,3}(#{1,6})(?:[ \t]+(.*?))?[ \t]*$/
const RULE = /^ {0,3}([-*_])(?:[ \t]*\1){2,}[ \t]*$/
const QUOTE = /^ {0,3}>/
const CALLOUT = /^:::[ \t]*(info|success|warn|error)[ \t]*$/
const CALLOUT_END = /^:::[ \t]*$/
const TABLE_SEPARATOR = /^ {0,3}\|?[ \t]*:?-+:?[ \t]*(\|[ \t]*:?-+:?[ \t]*)*\|?[ \t]*$/
const SAFE_URL = /^(https?:\/\/|mailto:)/i
const LINK_ATTRIBUTES = ' rel="noopener noreferrer nofollow" target="_blank"'

/**
 * Markdown → HTML fragment.
 * @param markdown the stored field value
 */
export function markdownToHtml(markdown: string | null | undefined): string {
	return renderBlocks(parse(markdown ?? ''))
}

function parse(markdown: string): Block[] {
	const text = markdown.replace(/\r\n?/g, '\n').replace(/\0/g, '').replace(/\t/g, '    ')
	return parseLines(text.split('\n'))
}

const indentOf = (line: string) => line.length - line.replace(/^ +/, '').length
const isDigit = (c: string) => c >= '0' && c <= '9'

function startsBlock(line: string): boolean {
	return FENCE.test(line) || CALLOUT.test(line) || HEADING.test(line) || RULE.test(line) || QUOTE.test(line) || MARKER.test(line)
}

function parseLines(lines: string[]): Block[] {
	const blocks: Block[] = []
	const n = lines.length
	let i = 0
	while (i < n) {
		const line = lines[i]
		let m: RegExpMatchArray | null
		if (line.trim() === '') {
			i++
			continue
		}
		if ((m = line.match(FENCE))) {
			const fence = m[1]
			const close = new RegExp('^ {0,3}' + (fence[0] === '`' ? '`' : '~') + '{' + fence.length + ',}[ \\t]*$')
			const code: string[] = []
			i++
			while (i < n && !close.test(lines[i])) {
				code.push(lines[i])
				i++
			}
			i++
			blocks.push({ type: 'code', text: code.join('\n') })
			continue
		}
		if ((m = line.match(CALLOUT))) {
			const inner: string[] = []
			i++
			while (i < n && !CALLOUT_END.test(lines[i])) {
				inner.push(lines[i])
				i++
			}
			i++
			blocks.push({ type: 'callout', kind: m[1], blocks: parseLines(inner) })
			continue
		}
		if ((m = line.match(HEADING))) {
			blocks.push({ type: 'heading', level: m[1].length, text: (m[2] ?? '').replace(/[ \t]+#+$/, '') })
			i++
			continue
		}
		if (RULE.test(line)) {
			blocks.push({ type: 'rule' })
			i++
			continue
		}
		if (QUOTE.test(line)) {
			const inner: string[] = []
			while (i < n && QUOTE.test(lines[i])) {
				inner.push(lines[i].replace(/^ {0,3}> ?/, ''))
				i++
			}
			blocks.push({ type: 'quote', blocks: parseLines(inner) })
			continue
		}
		if (line.includes('|') && i + 1 < n && lines[i + 1].includes('-') && TABLE_SEPARATOR.test(lines[i + 1])) {
			const header = cells(line)
			const rows: string[][] = []
			i += 2
			while (i < n && lines[i].trim() !== '' && lines[i].includes('|')) {
				rows.push(cells(lines[i]))
				i++
			}
			blocks.push({ type: 'table', header, rows })
			continue
		}
		if (MARKER.test(line)) {
			const result = parseList(lines, i)
			blocks.push(result.list)
			i = result.next
			continue
		}
		const paragraph: string[] = []
		while (i < n && lines[i].trim() !== '' && (paragraph.length === 0 || !startsBlock(lines[i]))) {
			paragraph.push(lines[i])
			i++
		}
		blocks.push({ type: 'paragraph', lines: paragraph })
	}
	return blocks
}

function parseList(lines: string[], start: number): { list: Block, next: number } {
	const n = lines.length
	let i = start
	const first = lines[i].match(MARKER)!
	const baseIndent = first[1].length
	const ordered = isDigit(first[2][0])
	const sibling = (line: string) => {
		const m = line.match(MARKER)
		return m !== null && m[1].length === baseIndent && isDigit(m[2][0]) === ordered
	}
	const items: ListItem[] = []
	while (i < n && sibling(lines[i])) {
		const m = lines[i].match(MARKER)!
		const contentIndent = baseIndent + m[2].length + Math.max(1, m[3].length)
		const itemLines = [m[4]]
		i++
		while (i < n) {
			const line = lines[i]
			const indent = indentOf(line)
			if (line.trim() === '') {
				let next = i + 1
				while (next < n && lines[next].trim() === '') {
					next++
				}
				if (next < n && indentOf(lines[next]) > baseIndent) {
					itemLines.push('')
					i++
					continue
				}
				break
			}
			if (indent > baseIndent) {
				itemLines.push(line.substring(Math.min(indent, contentIndent)))
				i++
				continue
			}
			if (startsBlock(line)) {
				break
			}
			itemLines.push(line.replace(/^ +/, ''))
			i++
		}
		let checked: boolean | null = null
		const task = itemLines[0].match(/^\[([ xX])\][ \t]+(.*)$/)
		if (task) {
			checked = task[1] !== ' '
			itemLines[0] = task[2]
		}
		items.push({ checked, blocks: parseLines(itemLines) })
		let next = i
		while (next < n && lines[next].trim() === '') {
			next++
		}
		if (next > i && next < n && sibling(lines[next])) {
			i = next
		}
	}
	return { list: { type: 'list', ordered, start: ordered ? parseInt(first[2], 10) : 1, items }, next: i }
}

function cells(row: string): string[] {
	const trimmed = row.trim().replace(/^\|/, '').replace(/(?<!\\)\|$/, '')
	return trimmed.split(/(?<!\\)\|/).map(c => c.trim().replace(/\\\|/g, '|'))
}

function escape(value: string): string {
	return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;')
}

function renderBlocks(blocks: Block[], tight = false): string {
	return blocks.map((block) => {
		switch (block.type) {
		case 'paragraph':
			return tight ? paragraph(block.lines) : '<p>' + paragraph(block.lines) + '</p>'
		case 'heading': {
			const level = Math.min(block.level + 3, 6)
			return `<h${level}>` + inline(block.text) + `</h${level}>`
		}
		case 'rule':
			return '<hr>'
		case 'code':
			return '<pre><code>' + escape(block.text) + '</code></pre>'
		case 'quote':
			return '<blockquote>' + renderBlocks(block.blocks) + '</blockquote>'
		case 'callout':
			return `<div class="callout callout-${block.kind}">` + renderBlocks(block.blocks) + '</div>'
		case 'table':
			return '<table><thead><tr>' + block.header.map(c => '<th>' + inline(c) + '</th>').join('')
				+ '</tr></thead><tbody>' + block.rows.map(r => '<tr>' + r.map(c => '<td>' + inline(c) + '</td>').join('') + '</tr>').join('')
				+ '</tbody></table>'
		case 'list': {
			const tag = block.ordered ? 'ol' : 'ul'
			let html = '<' + tag + (block.ordered && block.start !== 1 ? ` start="${block.start}"` : '') + '>'
			for (const item of block.items) {
				const paragraphs = item.blocks.filter(b => b.type === 'paragraph').length
				html += item.checked === null ? '<li>' : '<li class="task">' + (item.checked ? '☑ ' : '☐ ')
				html += renderBlocks(item.blocks, paragraphs <= 1) + '</li>'
			}
			return html + '</' + tag + '>'
		}
		}
		return ''
	}).join('\n')
}

function paragraph(lines: string[]): string {
	const joined = lines.map(l => l.replace(/^ +/, '').replace(/(\\| {2,})$/, '')).join('\n')
	return inline(joined.trimEnd()).replace(/\n/g, '<br>\n')
}

function inline(source: string, autolink = true): string {
	const tokens: string[] = []
	const hold = (value: string) => {
		tokens.push(value)
		return '\0' + (tokens.length - 1) + '\0'
	}
	const link = (url: string) => '<a href="' + escape(url) + '"' + LINK_ATTRIBUTES + '>' + escape(url) + '</a>'
	let text = source.replace(/\0/g, '')

	text = text.replace(/(`+)([\s\S]+?)\1/g, (_, __, code: string) => hold('<code>' + escape(code.trim()) + '</code>'))
	text = text.replace(/\\([!"#$%&'()*+,\-./:;<=>?@[\\\]^_`{|}~])/g, (_, c: string) => hold(escape(c)))
	text = text.replace(/!\[([^\]]*)\]\(([^)\s]*)(?:\s+"[^"]*")?\)/g, (_, alt: string) => hold(escape(alt)))
	text = text.replace(/\[([^\]]+)\]\(([^)\s]+)(?:\s+"[^"]*")?\)/g, (_, label: string, url: string) => {
		const inner = inline(label, false)
		return hold(SAFE_URL.test(url) ? '<a href="' + escape(url) + '"' + LINK_ATTRIBUTES + '>' + inner + '</a>' : inner)
	})
	text = text.replace(/<((?:https?:\/\/|mailto:)[^\s<>]+)>/gi, (_, url: string) => hold(link(url)))
	if (autolink) {
		text = text.replace(/\bhttps?:\/\/[^\s<>"\0]+/gi, (match: string) => {
			let url = match
			let trail = ''
			while (url !== '' && ('.,;:!?\'"'.includes(url.slice(-1)) || (url.slice(-1) === ')' && url.split('(').length < url.split(')').length))) {
				trail = url.slice(-1) + trail
				url = url.slice(0, -1)
			}
			return hold(link(url)) + trail
		})
	}

	text = escape(text)
	const rules: [RegExp, string][] = [
		[/\*\*(?=\S)([\s\S]+?)(?<=\S)\*\*/gu, 'strong'],
		[/__(?=\S)([\s\S]+?)(?<=\S)__/gu, 'u'],
		[/~~(?=\S)([\s\S]+?)(?<=\S)~~/gu, 'del'],
		[/\*(?=\S)([\s\S]+?)(?<=\S)\*/gu, 'em'],
		[/(?<![\p{L}\p{N}_])_(?=\S)([\s\S]+?)(?<=\S)_(?![\p{L}\p{N}_])/gu, 'em'],
	]
	for (const [pattern, tag] of rules) {
		text = text.replace(pattern, `<${tag}>$1</${tag}>`)
	}
	return text.replace(/\0(\d+)\0/g, (_, index: string) => tokens[parseInt(index, 10)])
}
