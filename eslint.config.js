const js = require( '@eslint/js' );
const globals = require( 'globals' );

module.exports = [
	{
		ignores: [ 'assets/vendor/**' ],
	},
	js.configs.recommended,
	{
		files: [ 'admin/assets/**/*.js', 'assets/**/*.js', 'tests/js/**/*.js' ],
		languageOptions: {
			ecmaVersion: 2020,
			sourceType: 'script',
			globals: {
				...globals.browser
			}
		},
		rules: {
			'no-unused-vars': [ 'error', { args: 'none', caughtErrors: 'none' } ],
			'no-empty': [ 'error', { allowEmptyCatch: true } ]
		}
	},
	{
		files: [ 'tests/js/**/*.test.js' ],
		languageOptions: {
			sourceType: 'commonjs',
			globals: {
				...globals.node,
				...globals.jest
			}
		}
	}
];
