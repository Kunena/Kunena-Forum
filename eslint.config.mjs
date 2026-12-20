/**
 * The rules of ESLint: mistakes only (a name which does not exist, a variable nobody uses, a key twice), no style.
 *
 * Run: npm run lint:js (factory/checks.sh runs it too). The unused variables which were there before ESLint are in
 * eslint-suppressions.json: a new one in the same file is still reported.
 */

import js from '@eslint/js'
import globals from 'globals'

// What Joomla, SCEditor and the other scripts of the page define.
const page = {
	...globals.browser,
	bootstrap: 'readonly',
	Joomla: 'readonly',
	kunena_url_ajax: 'readonly',
	KunenaEditor: 'readonly',
	KunenaUploader: 'readonly',
	sceditor: 'readonly',
}

const cypress = { ...globals.mocha, assert: 'readonly', Buffer: 'readonly', cy: 'readonly', Cypress: 'readonly', expect: 'readonly' }

export default [
	{
		ignores: [
			'**/*.min.js',
			'.claude/',
			'.worktrees/',
			'build/',
			'vendor/',
			// Made by npm run build:editor and build:sceditor, and the sources of SCEditor itself.
			'src/media/kunena/core/js/ckeditor5/',
			'src/media/kunena/core/js/dev/sceditor/',
			'src/media/kunena/core/js/sceditor/',
		],
	},
	js.configs.recommended,
	{
		linterOptions: { reportUnusedDisableDirectives: 'off' },
		rules: {
			'no-control-regex': 'off',
			'no-irregular-whitespace': 'off',
			'no-unused-vars': ['error', { args: 'none', caughtErrors: 'none' }],
			'no-useless-assignment': 'off',
			'no-useless-escape': 'off',
		},
	},
	{
		// Scripts of a page: a function at the top can be called by the HTML.
		files: ['src/**/*.js'],
		languageOptions: { sourceType: 'script', globals: page },
		rules: { 'no-unused-vars': ['error', { args: 'none', caughtErrors: 'none', vars: 'local' }] },
	},
	{ files: ['editor/**/*.js'], languageOptions: { globals: page } },
	{ files: ['**/*.mjs', '**/*.cjs', '*.js'], languageOptions: { globals: globals.node } },
	{ files: ['tests/System/**/*.{js,mjs}'], languageOptions: { globals: { ...globals.browser, ...cypress } } },
]
