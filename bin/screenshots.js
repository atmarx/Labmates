/**
 * Development only: the screenshot matrix (SPEC §11, stage 1c).  For each of
 * the four themes: the seeded People page at 1300, 780 and 400 wide with
 * default options; at 1300 with circle photos and large cards; and at 1300
 * with the block set to wide alignment.  Into artifacts/stage-1c/<theme>/.
 * The design reference is shot beside them, into artifacts/stage-1c/design/.
 *
 *     npm run screenshots              # every theme
 *     npm run screenshots -- kadence   # one or more themes
 *
 * It re-seeds the development site (bin/seed.php) and switches its theme;
 * Twenty Twenty-Five is active again when it is done.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );
const { chromium } = require( '@playwright/test' );

const THEMES = [ 'twentytwentyfive', 'astra', 'kadence', 'generatepress' ];
const WIDTHS = [ 1300, 780, 400 ];
const site = process.env.WP_BASE_URL || 'http://localhost:8888';
const root = path.join( __dirname, '..', 'artifacts', 'stage-1c' );
const design = 'file://' + path.join( __dirname, '..', 'design', 'index.html' );

/**
 * Runs WP-CLI in the development environment.
 *
 * @param {...string} args WP-CLI arguments, after `wp`.
 */
function wp( ...args ) {
	execFileSync(
		'npx',
		[
			'wp-env',
			'run',
			'cli',
			'--env-cwd=wp-content/plugins/labmates',
			'wp',
			...args,
		],
		{ stdio: [ 'ignore', 'ignore', 'inherit' ] }
	);
}

/**
 * Seeds the lab with block options.
 *
 * @param {...string} options key=value.
 */
function seed( ...options ) {
	wp( 'eval-file', 'bin/seed.php', ...options );
}

/**
 * A full-page screenshot of the People page.
 *
 * @param {import('playwright').Browser} browser Browser.
 * @param {number}                       width   Viewport width.
 * @param {string}                       file    Where.
 */
async function shoot( browser, width, file ) {
	const page = await browser.newPage( { viewport: { width, height: 900 } } );
	await page.goto( `${ site }/people/`, { waitUntil: 'networkidle' } );
	// Lazy images load as they come into view: bring each one there.
	for ( const img of await page.locator( 'img' ).all() ) {
		await img.scrollIntoViewIfNeeded();
	}
	await page.waitForFunction( () =>
		[ ...document.images ].every( ( img ) => img.complete )
	);
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	fs.mkdirSync( path.dirname( file ), { recursive: true } );
	await page.screenshot( { path: file, fullPage: true } );
	await page.close();
}

( async () => {
	const only = process.argv.slice( 2 );
	const themes = only.length ? only : THEMES;
	const browser = await chromium.launch();
	try {
		for ( const theme of themes ) {
			wp( 'theme', 'activate', theme );
			const dir = path.join( root, theme );
			seed();
			for ( const width of WIDTHS ) {
				await shoot(
					browser,
					width,
					path.join( dir, `${ width }.png` )
				);
			}
			seed( 'photoShape=circle', 'cardSize=large' );
			await shoot(
				browser,
				1300,
				path.join( dir, '1300-circle-large.png' )
			);
			seed( 'align=wide' );
			await shoot( browser, 1300, path.join( dir, '1300-wide.png' ) );
			process.stdout.write( `${ theme }: ${ dir }\n` );
		}
		for ( const width of WIDTHS ) {
			const page = await browser.newPage( {
				viewport: { width, height: 900 },
			} );
			await page.goto( design, { waitUntil: 'networkidle' } );
			fs.mkdirSync( path.join( root, 'design' ), { recursive: true } );
			await page.screenshot( {
				path: path.join( root, 'design', `${ width }.png` ),
				fullPage: true,
			} );
			await page.close();
		}
	} finally {
		await browser.close();
		wp( 'theme', 'activate', 'twentytwentyfive' );
		seed();
	}
} )();
