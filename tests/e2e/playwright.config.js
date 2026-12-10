/**
 * Browser tests run against the development site.  The tests site on 8889
 * shares its tables with PHPUnit, which reinstalls them on every run.
 */
const path = require( 'path' );
const { defineConfig } = require( '@playwright/test' );

process.env.WP_BASE_URL = process.env.WP_BASE_URL || 'http://localhost:8888';
process.env.STORAGE_STATE_PATH =
	process.env.STORAGE_STATE_PATH ||
	path.join( process.cwd(), 'artifacts/storage-states/admin.json' );

module.exports = defineConfig( {
	testDir: __dirname,
	outputDir: path.join( process.cwd(), 'test-results' ),
	workers: 1,
	retries: 0,
	timeout: 180000,
	reporter: 'list',
	globalSetup: require.resolve( './global-setup.js' ),
	use: {
		baseURL: process.env.WP_BASE_URL,
		storageState: process.env.STORAGE_STATE_PATH,
		headless: true,
		trace: 'retain-on-failure',
	},
} );
