/**
 * SPEC §10: the copy reads well with no stylesheet of ours.  A host that
 * blocks a plugin refuses every file in its folder, so the copy is shown with
 * only the theme's styles.  The seeded lab, with photos, in Twenty
 * Twenty-Five, with the plugin filtered out of the active list as a host's
 * off-switch does it.  Screenshots go to artifacts/stage-1c/ to be looked at.
 */
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );
const { test, expect } = require( '@playwright/test' );

const out = path.join( process.cwd(), 'artifacts', 'stage-1c' );

/**
 * Runs WP-CLI in the development environment.
 *
 * @param {...string} args WP-CLI arguments.
 * @return {string} Output.
 */
function wp( ...args ) {
	return execFileSync( 'npx', [ 'wp-env', 'run', 'cli', ...args ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'ignore' ],
	} ).trim();
}

test.use( { storageState: { cookies: [], origins: [] } } );

test.describe( 'The copy, unstyled', () => {
	test.beforeAll( () => {
		wp( 'wp', 'option', 'delete', 'labmates_test_switch' );
		wp( 'wp', 'plugin', 'activate', 'labmates' );
		wp(
			'--env-cwd=wp-content/plugins/labmates',
			'wp',
			'eval-file',
			'bin/seed.php'
		);
		wp( 'wp', 'option', 'update', 'labmates_test_switch', 'filtered' );
	} );

	test.afterAll( () => {
		wp( 'wp', 'option', 'delete', 'labmates_test_switch' );
	} );

	test( 'is a tidy plain list of people at a modest size', async ( {
		page,
	} ) => {
		for ( const width of [ 1300, 400 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( '/people/', { waitUntil: 'networkidle' } );

			// The copy, and none of our files.
			await expect(
				page.locator( '[data-labmates-copy="1"]' )
			).toHaveCount( 1 );
			expect( await page.content() ).not.toMatch(
				/labmates-roster-style|plugins\/labmates\//
			);

			const photos = page.locator( 'img[data-labmates-field="photo"]' );
			expect( await photos.count() ).toBeGreaterThan( 5 );
			for ( const photo of await photos.all() ) {
				await photo.scrollIntoViewIfNeeded();
				await expect( photo ).toHaveAttribute( 'width', '240' );
				await expect( photo ).toHaveAttribute( 'srcset', /640w/ );
				const box = await photo.boundingBox();
				expect( box.width ).toBeLessThanOrEqual( 240 );
				expect( box.height ).toBeLessThanOrEqual( 300 );
			}
			await page.evaluate( () => window.scrollTo( 0, 0 ) );
			await page.screenshot( {
				path: path.join( out, `unstyled-copy-${ width }.png` ),
				fullPage: true,
			} );
		}
	} );
} );
