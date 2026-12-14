/**
 * Stage 4b-fix: a copy written somewhere else (SPEC §10).  A page that was
 * in the site before the plugin first ran is shown to visitors as it was,
 * with this site's line for asking to be removed; the editor says so and
 * offers both ways on; the People screen lists the page.  The copy is
 * written by tests/e2e/fixtures/strangers.php; screenshots go to
 * artifacts/stage-4b-fix/.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { lab, visit, rosterOf, openEditor, wp } = require( './editing-helpers' );

const SHOTS = path.join( process.cwd(), 'artifacts/stage-4b-fix' );

/**
 * Puts three people who are not in the records into a page's copy, as
 * another site wrote it.
 *
 * @param {number}  pageId   The page.
 * @param {number}  removal  The removal page, or 0.
 * @param {boolean} firstRun Whether it was there at the first run.
 * @return {string[]} Their names.
 */
function strangers( pageId, removal, firstRun ) {
	const out = wp(
		'eval-file',
		'tests/e2e/fixtures/strangers.php',
		String( pageId ),
		'auto',
		String( removal ),
		firstRun ? 'first-run' : 'later'
	);
	return JSON.parse( out.slice( out.indexOf( '{' ) ) ).names;
}

/**
 * Whether the page's stored copy is this site's own, naming nobody the
 * records lack.
 *
 * @param {number} pageId The page.
 * @return {string} "ours" or how many it keeps.
 */
const stored = ( pageId ) =>
	wp(
		'eval',
		`echo labmates_page_stranger_count( ${ pageId } ) ? labmates_page_stranger_count( ${ pageId } ) : ( str_contains( get_post( ${ pageId } )->post_content, labmates_site_signature() ) ? 'ours' : 'unmarked' );`
	)
		.trim()
		.split( '\n' )
		.pop();

/**
 * Saves the page in the editor and waits for it.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 */
async function save( page ) {
	await page.evaluate( () =>
		window.wp.data.dispatch( 'core/editor' ).savePost()
	);
	await expect
		.poll( () =>
			page.evaluate(
				() =>
					! window.wp.data.select( 'core/editor' ).isSavingPost() &&
					! window.wp.data.select( 'core/editor' ).isEditedPostDirty()
			)
		)
		.toBe( true );
}

test.use( { viewport: { width: 1300, height: 900 } } );

test.describe( 'A copy written somewhere else', () => {
	test( 'there before the first run: shown as it was, said, listed, and replaced on request', async ( {
		page,
		browser,
	} ) => {
		const made = lab();
		const names = strangers( made.page, made.contact, true );
		fs.mkdirSync( SHOTS, { recursive: true } );

		// A visitor: the copy as it was, then this site's removal line.
		const html = await visit( `/?page_id=${ made.page }` );
		for ( const name of names ) {
			expect( html ).toContain( name );
		}
		// The other site's copy (it names this lab's people too), not ours.
		expect( html ).not.toContain(
			wp( 'eval', 'echo labmates_site_signature();' )
				.trim()
				.split( '\n' )
				.pop()
		);
		expect( html ).toMatch(
			new RegExp(
				`e15e0e15e0e15e0e[\\s\\S]*elsewhere\\.example/contact/[\\s\\S]*</div>\\s*<p class="labmates-removal">To be removed from this page, <a href="[^"]*(contact-example|page_id=${ made.contact })`
			)
		);
		const visitor = await browser.newContext( {
			baseURL: process.env.WP_BASE_URL,
			storageState: { cookies: [], origins: [] },
			viewport: { width: 1300, height: 900 },
		} );
		const seen = await visitor.newPage();
		await seen.goto( `/?page_id=${ made.page }` );
		await seen.screenshot( {
			path: path.join( SHOTS, 'visitor-as-it-was.png' ),
			fullPage: true,
		} );
		await visitor.close();

		// The People screen lists the page; an empty search says to look there.
		await page.goto( '/wp-admin/edit.php?post_type=labmates_person' );
		const shown = page.locator( '.labmates-elsewhere' ).filter( {
			hasText: 'These pages show people this site has no record of',
		} );
		await expect( shown ).toBeVisible();
		await expect(
			shown.getByRole( 'link', { name: 'People' } )
		).toHaveAttribute(
			'href',
			new RegExp( `post=${ made.page }&action=edit` )
		);
		await expect( shown ).toContainText( '(3 people)' );
		await page.screenshot( {
			path: path.join( SHOTS, 'people-screen.png' ),
		} );
		await page.goto(
			`/wp-admin/edit.php?post_type=labmates_person&s=${ encodeURIComponent( names[ 0 ] ) }`
		);
		await expect(
			page.getByText( 'Nobody in your records matches.', {
				exact: false,
			} )
		).toBeVisible();

		// The editor says so, and offers both ways on.
		const canvas = await openEditor( page, made.page );
		const said = canvas.getByText(
			'Visitors see this page as it was before Labmates arrived.  It shows 3 people who are not in your records.'
		);
		await expect( said ).toBeVisible();
		const found = canvas.locator( '.labmates-edit-found' );
		await expect(
			found.getByRole( 'button', { name: 'Bring them in' } )
		).toBeVisible();
		await expect(
			found.getByText( 'bring them in, then delete them for good', {
				exact: false,
			} )
		).toBeVisible();
		await said.scrollIntoViewIfNeeded();
		await page.screenshot( {
			path: path.join( SHOTS, 'editor-as-it-was.png' ),
		} );

		// "Use your records instead" asks once, then the live roster shows,
		// and saving the page does not put the old copy back.
		await found
			.getByRole( 'button', { name: 'Use your records instead' } )
			.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Use your records instead?',
		} );
		await expect(
			dialog.getByText(
				'The people on this page who are not in your records will be dropped from it.  This cannot be undone.'
			)
		).toBeVisible();
		await dialog
			.getByRole( 'button', { name: 'Use your records instead' } )
			.click();
		await expect( said ).toHaveCount( 0 );
		await expect( found ).toHaveCount( 0 );
		await save( page );
		expect( stored( made.page ) ).toBe( 'ours' );
		const after = await visit( `/?page_id=${ made.page }` );
		expect( Object.values( rosterOf( after ) ).flat() ).toContain(
			'Solveig Marrow'
		);
		for ( const name of names ) {
			expect( after ).not.toContain( name );
		}
	} );

	test( 'arrived later: the live roster, kept and offered; brought in, it is ours', async ( {
		page,
	} ) => {
		const made = lab();
		const names = strangers( made.page, 0, false );
		const html = await visit( `/?page_id=${ made.page }` );
		expect( Object.values( rosterOf( html ) ).flat() ).toContain(
			'Solveig Marrow'
		);
		for ( const name of names ) {
			expect( html ).not.toContain( name );
		}

		await page.goto( '/wp-admin/edit.php?post_type=labmates_person' );
		await expect(
			page.locator( '.labmates-elsewhere' ).filter( {
				hasText: 'These pages name people who are not in your records',
			} )
		).toContainText( '(3 people)' );
		await page.screenshot( {
			path: path.join( SHOTS, 'people-screen-named.png' ),
		} );

		const canvas = await openEditor( page, made.page );
		await expect(
			canvas.getByText( 'Visitors see this page as it was', {
				exact: false,
			} )
		).toHaveCount( 0 );
		await canvas
			.locator( '[data-labmates-from-page]' )
			.getByText( 'Bring them in' )
			.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Brought in from this page',
		} );
		await dialog.getByRole( 'button', { name: 'Done' } ).click();
		await save( page );
		expect( stored( made.page ) ).toBe( 'ours' );
	} );
} );
