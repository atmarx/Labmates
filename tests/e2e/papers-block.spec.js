/**
 * Stage 5: the Papers block (SPEC §7.1), as a group's own Publications page
 * is made: insert it, see the server's drawing, choose whose, publish, and
 * look at the page as a visitor.  Invented papers
 * (tests/e2e/fixtures/papers.php).  Screenshots go to artifacts/stage-5/.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { lab, wp, visit } = require( './editing-helpers' );

const SHOTS = path.join( process.cwd(), 'artifacts/stage-5' );

test.use( { viewport: { width: 1300, height: 900 } } );

/**
 * The invented papers, afresh; teachPress's author numbers by name.
 *
 * @return {Object<string,string>} Name => number.
 */
function papers() {
	const out = wp( 'eval-file', 'tests/e2e/fixtures/papers.php' );
	return JSON.parse( out.slice( out.indexOf( '{' ) ) );
}

const titles = ( html ) =>
	[
		...html.matchAll(
			/<span class="labmates-paper__title">(?:<a [^>]*>)?([^<]*)/g
		),
	].map( ( m ) => m[ 1 ] );

/**
 * Inserts the block in a new page and waits for the server's drawing.
 *
 * @param {Object} admin  Admin utilities.
 * @param {Object} editor Editor utilities.
 * @return {Promise<import('@playwright/test').Locator>} The block.
 */
async function insert( admin, editor ) {
	await admin.createNewPost( { postType: 'page', title: 'Publications' } );
	await editor.insertBlock( { name: 'labmates/papers' } );
	const block = editor.canvas.locator( '[data-type="labmates/papers"]' );
	await expect( block.locator( '.labmates-paper' ).first() ).toBeVisible();
	await editor.openDocumentSettingsSidebar();
	return block;
}

test.describe( 'The Papers block', () => {
	test.beforeAll( () => {
		wp( 'plugin', 'activate', 'teachpress' );
	} );

	test( 'insert, see the drawing, choose whose, view the page', async ( {
		admin,
		editor,
		page,
	} ) => {
		const made = lab();
		const authors = papers();
		const id = made.people[ 'Solveig Marrow' ];
		const pairs = [ 'Solveig Marrow', 'Marrow, S.' ]
			.map(
				( name ) =>
					`array( 'author' => ${ Number( authors[ name ] ) }, 'name' => '${ name }' )`
			)
			.join( ', ' );
		wp(
			'eval',
			`update_post_meta( ${ id }, 'labmates_papers', array( ${ pairs } ) );
			update_post_meta( ${ id }, 'labmates_own_page', true );`
		);

		const block = await insert( admin, editor );
		// The whole group by default: Noor's paper too, by year.
		await expect( block.locator( '.labmates-paper' ) ).toHaveCount( 6 );
		await expect( block ).toContainText( 'Not hers' );
		await expect( block.locator( '.labmates-papers__year' ) ).toHaveText( [
			'2026',
			'2025',
			'2024',
			'2023',
		] );
		fs.mkdirSync( SHOTS, { recursive: true } );
		await page.screenshot( { path: path.join( SHOTS, 'editor.png' ) } );

		// Whose: Solveig.  The drawing is fetched again.
		await page
			.getByRole( 'combobox', { name: 'Whose' } )
			.selectOption( { label: 'Solveig Marrow' } );
		await expect( block.locator( '.labmates-paper' ) ).toHaveCount( 5 );
		await expect( block ).not.toContainText( 'Not hers' );
		await page.getByRole( 'checkbox', { name: 'Group by year' } ).click();
		await expect( block.locator( '.labmates-papers__year' ) ).toHaveCount(
			0
		);

		// What it saves: for one person, nothing; for the whole group,
		// teachPress's shortcode for the same list, with no author.
		const content = () =>
			page.evaluate( () =>
				window.wp.data.select( 'core/editor' ).getEditedPostContent()
			);
		expect( await content() ).not.toContain( '[tplist' );
		const whose = page.getByRole( 'combobox', { name: 'Whose' } );
		await whose.selectOption( { label: 'The whole group' } );
		expect( await content() ).toContain(
			'[tplist headline="0" pagination="0" entries_per_page="0"]'
		);
		await whose.selectOption( { label: 'Solveig Marrow' } );
		await expect( block.locator( '.labmates-paper' ) ).toHaveCount( 5 );
		expect( await content() ).not.toContain( '[tplist' );
		// No number of teachPress's reaches the editor.
		const given = await page.evaluate( () =>
			JSON.stringify( window.labmatesPapers )
		);
		expect( given ).not.toContain( 'authors' );

		await editor.publishPost();
		const url = await page.evaluate( () =>
			window.wp.data.select( 'core/editor' ).getPermalink()
		);
		const html = await visit( url );
		expect( titles( html ) ).toEqual( [
			'Sulfate, salt and the slow burial of marsh carbon',
			'A decade of sediment cores from one tidal creek',
			'Both spellings: how a marsh keeps pace with the tide',
			'Brackish water and who eats the carbon',
			'One boat and a borrowed freezer: a field method',
		] );
		expect( html ).not.toContain( '[tplist' );
		expect( html ).not.toContain( 'tp_publication' );
		// Her name links to her own page.
		expect( html ).toContain(
			'<a href="http://localhost:8888/people/solveig-marrow/">Solveig Marrow</a>'
		);
	} );

	test( 'with nobody on the people list, the whole group still draws', async ( {
		admin,
		editor,
		page,
	} ) => {
		lab( true );
		papers();
		const block = await insert( admin, editor );
		await expect( block.locator( '.labmates-paper' ) ).toHaveCount( 6 );
		await expect( block.locator( 'a', { hasText: 'Marrow' } ) ).toHaveCount(
			0
		);
		await expect(
			page.getByText( 'Nobody is on your People page yet to choose.' )
		).toBeVisible();
		await page.screenshot( { path: path.join( SHOTS, 'nobody.png' ) } );
	} );
} );
