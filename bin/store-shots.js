/**
 * Development only: the four screenshots for the WordPress.org listing, in
 * the order readme.txt's "Screenshots" section captions them.  Into
 * .wordpress-org/screenshot-1.png to screenshot-4.png.
 *
 *     node bin/store-shots.js
 *
 * It re-seeds the development site with the invented lab (bin/seed.php:
 * drawn stand-in portraits, nobody real) in Twenty Twenty-Five, and signs in
 * with the browser tests' saved administrator session.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );
const { chromium } = require( '@playwright/test' );

const site = process.env.WP_BASE_URL || 'http://localhost:8888';
const out = path.join( __dirname, '..', '.wordpress-org' );
const session = path.join(
	__dirname,
	'..',
	'artifacts',
	'storage-states',
	'admin.json'
);
const WIDTH = 1280;
const HEIGHT = 860;

/**
 * Runs WP-CLI in the development environment.
 *
 * @param {...string} args WP-CLI arguments, after `wp`.
 * @return {string} Output.
 */
function wp( ...args ) {
	return execFileSync(
		'npx',
		[
			'wp-env',
			'run',
			'cli',
			'--env-cwd=wp-content/plugins/labmates',
			'wp',
			...args,
		],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] }
	).trim();
}

/**
 * Waits for every image on the page, lazy ones included.
 *
 * @param {import('@playwright/test').Page|import('@playwright/test').Frame} where Page or frame.
 */
async function imagesLoaded( where ) {
	for ( const img of await where.locator( 'img' ).all() ) {
		await img.scrollIntoViewIfNeeded().catch( () => {} );
	}
	// Ten seconds, then on: a list screen may hold an image that never loads.
	await where
		.waitForFunction(
			() => [ ...document.images ].every( ( img ) => img.complete ),
			null,
			{ timeout: 10000 }
		)
		.catch( () => {} );
	await where.evaluate( () => window.scrollTo( 0, 0 ) );
}

( async () => {
	wp( 'theme', 'activate', 'twentytwentyfive' );
	wp( 'eval-file', 'bin/seed.php' );
	const pageId = wp(
		'post',
		'list',
		'--post_type=page',
		'--name=people',
		'--field=ID'
	);
	fs.mkdirSync( out, { recursive: true } );

	const browser = await chromium.launch();
	try {
		// 1. The People page, as a visitor sees it.
		const visitor = await browser.newPage( {
			viewport: { width: WIDTH, height: HEIGHT },
		} );
		await visitor.goto( `${ site }/people/`, { waitUntil: 'networkidle' } );
		await imagesLoaded( visitor );
		await visitor.screenshot( {
			path: path.join( out, 'screenshot-1.png' ),
			fullPage: true,
		} );
		await visitor.close();

		const context = await browser.newContext( {
			storageState: session,
			viewport: { width: WIDTH, height: HEIGHT },
		} );
		const page = await context.newPage();

		// 2. A person's form, opened from their card in the editor.
		await page.goto(
			`${ site }/wp-admin/post.php?post=${ pageId }&action=edit`
		);
		await page.evaluate( () => {
			const prefs = window.wp?.data?.dispatch( 'core/preferences' );
			prefs?.set( 'core/edit-post', 'welcomeGuide', false );
			prefs?.set( 'core', 'fullscreenMode', false );
		} );
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		const tool = ( name ) =>
			canvas.getByRole( 'button', { name, exact: true } );
		await tool( 'Edit Tavita Faleolo' ).waitFor( { timeout: 30000 } );
		await page.waitForTimeout( 1500 );
		await tool( 'Edit Tavita Faleolo' ).click();
		await page.getByRole( 'dialog' ).first().waitFor();
		await page.waitForTimeout( 1200 );
		await page.screenshot( { path: path.join( out, 'screenshot-2.png' ) } );
		await page.keyboard.press( 'Escape' );
		await page.waitForTimeout( 800 );

		// 3. Moving someone to alumni.
		await tool( 'Move Tavita Faleolo to alumni' ).click();
		const dialog = page.getByRole( 'dialog' ).first();
		await dialog.waitFor();
		const boxes = dialog.getByRole( 'textbox' );
		if ( ( await boxes.count() ) > 0 ) {
			await boxes
				.first()
				.fill( 'a postdoctoral fellow at the Tidewater Institute' );
		}
		await page.waitForTimeout( 800 );
		await page.screenshot( { path: path.join( out, 'screenshot-3.png' ) } );
		await page.keyboard.press( 'Escape' );

		// 4. The People screen in the dashboard.
		await page.goto(
			`${ site }/wp-admin/edit.php?post_type=labmates_person`
		);
		await imagesLoaded( page );
		await page.screenshot( { path: path.join( out, 'screenshot-4.png' ) } );
		await context.close();
	} finally {
		await browser.close();
	}
	process.stdout.write( `${ out }\n` );
} )();
