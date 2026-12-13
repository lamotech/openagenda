// Checks that the frontend Markdown renderer (src/richtext.ts) produces exactly the
// same HTML as the server renderer (lib/RichText/Markdown.php) for the shared fixtures.
// Run with: npm test
import { readFileSync } from 'node:fs'
import ts from 'typescript'

const root = new URL('../../', import.meta.url)
const source = readFileSync(new URL('src/richtext.ts', root), 'utf8')
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022 } })
const { markdownToHtml } = await import('data:text/javascript;base64,' + Buffer.from(outputText).toString('base64'))
const fixtures = JSON.parse(readFileSync(new URL('tests/fixtures/richtext.json', root), 'utf8'))

let failed = 0
for (const fixture of fixtures) {
	const html = markdownToHtml(fixture.markdown)
	if (html !== fixture.html) {
		failed++
		console.error(`✗ ${fixture.name}\n  expected: ${JSON.stringify(fixture.html)}\n  actual:   ${JSON.stringify(html)}`)
	}
}
console.log(`${fixtures.length - failed}/${fixtures.length} rich-text fixtures passed`)
process.exit(failed ? 1 : 0)
