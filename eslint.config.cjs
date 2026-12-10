/**
 * wp-scripts' own ESLint config, less one rule: the design's words keep two
 * spaces after a full stop (design/editing.md), and those collapse to one
 * wherever they are shown, so the rule against collapsible whitespace in
 * translations would only change the words.
 */
const base = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...base,
	{
		rules: {
			'@wordpress/i18n-no-collapsible-whitespace': 'off',
		},
	},
];
