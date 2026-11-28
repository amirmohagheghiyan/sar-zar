import js from '@eslint/js';
import globals from 'globals';

export default [
	{ ignores: [ '**/*.min.js', 'node_modules/**', 'vendor/**', 'tests/e2e/.playground/**', 'tests/e2e/output/**' ] },
	js.configs.recommended,
	{
		files: [ 'assets/js/**/*.js' ],
		languageOptions: {
			ecmaVersion: 2017,
			sourceType: 'script',
			globals: { ...globals.browser, wp: 'readonly' },
		},
		rules: {
			'no-unused-vars': [ 'error', { args: 'none', caughtErrors: 'none' } ],
			eqeqeq: 'error',
			'no-var': 'off',
		},
	},
	{
		files: [ 'bin/**/*.mjs', 'tests/e2e/**/*.mjs', 'tests/js/**/*.mjs', 'eslint.config.mjs' ],
		languageOptions: { ecmaVersion: 2022, sourceType: 'module', globals: { ...globals.node } },
		rules: { 'no-unused-vars': [ 'error', { caughtErrors: 'none' } ] },
	},
];
