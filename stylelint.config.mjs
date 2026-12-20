/**
 * The rules of Stylelint: mistakes only (an unknown property, unit or function, a selector twice), no style.
 *
 * Run: npm run lint:css (factory/checks.sh runs it too). It does not know the variables and mixins: whether the style
 * sheets of the templates compile is the unit test TemplateStylesCompileTest.
 */

// The folders which are not checked, from where Stylelint runs: the factory checks a worktree with the rules of the main checkout.
const here = (path) => `${process.cwd().replaceAll('\\', '/')}/${path}`

export default {
	extends: 'stylelint-config-recommended-scss',
	ignoreFiles: [
		here('**/*.min.css'),
		here('src/media/kunena/core/css/rating-min.css'),
		// Made by the compiler of the templates and by npm run build:editor, or copied from another project.
		here('src/media/kunena/cache/**'),
		here('src/media/kunena/core/css/sceditor/**'),
		here('src/media/kunena/core/js/**'),
	],
	rules: {
		'scss/function-no-unknown': true,
		// The files of Agora are imported inside #kunena.layout.agora { }: "&" and the @import are right there.
		'nesting-selector-no-missing-scoping-root': null,
		'no-invalid-position-at-import-rule': null,
		// custom.scss is empty until a site fills it.
		'no-empty-source': null,
		// Old names beside the new ones, for old browsers.
		'property-no-deprecated': null,
	},
}
