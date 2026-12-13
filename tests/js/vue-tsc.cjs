// Type-checks the frontend, including single-file components (script and template),
// like vue-tsc 2.x does. It uses the Vue language tools that are already installed
// through @nextcloud/vite-config (vite-plugin-dts). Run with: npm run typecheck
const path = require('node:path')
const { runTsc } = require('@volar/typescript/lib/quickstart/runTsc')
const vue = require('@vue/language-core')

const tscPath = require.resolve('typescript/lib/tsc')
let extensions = ['.vue']
const changed = new Error('extensions changed')
const main = () => runTsc(tscPath, extensions, (ts, options) => {
	const configFilePath = options.options.configFilePath
	const vueOptions = typeof configFilePath === 'string'
		? vue.createParsedCommandLine(ts, ts.sys, configFilePath.replace(/\\/g, '/')).vueOptions
		: vue.resolveVueCompilerOptions({})
	const all = vue.getAllExtensions(vueOptions)
	if (all.length !== extensions.length || !extensions.every(e => all.includes(e))) {
		extensions = all
		throw changed
	}
	return { languagePlugins: [vue.createVueLanguagePlugin(ts, options.options, vueOptions, id => id)] }
})
process.chdir(path.join(__dirname, '../..'))
try {
	main()
} catch (e) {
	if (e !== changed) {
		throw e
	}
	main()
}
