/**
 * Stage 3b: teachPress beside us (SPEC §7, design/own-page.md §4).  The
 * picker in the form; the papers on a person's own page, in the default
 * theme and a classic one, with the accessibility check; the Feature
 * layout's three and its link; and all of it gone, quietly, with teachPress
 * switched off.  Invented papers (tests/e2e/fixtures/papers.php).
 * Screenshots go to artifacts/stage-3b/.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const {
	lab,
	wp,
	openEditor,
	tool,
	form,
	notice,
	visit,
} = require( './editing-helpers' );

const SHOTS = path.join( process.cwd(), 'artifacts/stage-3b' );
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

test.use( { viewport: { width: 1300, height: 900 } } );

/**
 * The invented papers, afresh; teachPress's author numbers by name.
 *
 * @param {...string} args Arguments for the fixture.
 * @return {Object<string,string>} Name => number.
 */
function papers( ...args ) {
	const out = wp( 'eval-file', 'tests/e2e/fixtures/papers.php', ...args );
	return JSON.parse( out.slice( out.indexOf( '{' ) ) );
}

/**
 * Joins Solveig Marrow to both her spellings and gives her a page.
 *
 * @param {Object} made    The lab.
 * @param {Object} authors Author numbers by name.
 * @return {number} Her ID.
 */
function solveig( made, authors ) {
	const id = made.people[ 'Solveig Marrow' ];
	const pairs = [ 'Solveig Marrow', 'Marrow, S.' ]
		.map(
			( name ) =>
				`array( 'author' => ${ Number(
					authors[ name ]
				) }, 'name' => '${ name }' )`
		)
		.join( ', ' );
	wp(
		'eval',
		`update_post_meta( ${ id }, 'labmates_papers', array( ${ pairs } ) );
		update_post_meta( ${ id }, 'labmates_own_page', true );`
	);
	return id;
}

/**
 * Titles of the papers in some markup, in order.
 *
 * @param {string} html Markup.
 * @return {string[]} Titles.
 */
/**
 * Opens "More about them" if it is not open already: it opens by itself for
 * someone with spellings stored.
 *
 * @param {import('@playwright/test').Locator} dialog The form.
 */
async function more( dialog ) {
	const button = dialog.getByRole( 'button', { name: 'More about them' } );
	if ( ( await button.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
		await button.click();
	}
}

const titles = ( html ) =>
	[
		...html.matchAll(
			/<span class="labmates-paper__title">(?:<a [^>]*>)?([^<]*)/g
		),
	].map( ( m ) => m[ 1 ] );

test.describe( 'Their papers', () => {
	let made;
	let authors;

	test.beforeAll( () => {
		wp( 'plugin', 'activate', 'teachpress' );
	} );

	test.beforeEach( () => {
		made = lab();
		authors = papers();
	} );

	test.afterAll( () => {
		wp( 'plugin', 'activate', 'teachpress' );
		wp( 'theme', 'activate', 'twentytwentyfive' );
	} );

	test( 'the picker: search, tick, save, reopen; and a spelling that has gone', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Solveig Marrow' ).click();
		let dialog = form( page );
		await more( dialog );
		const group = dialog.getByRole( 'group', { name: 'Their papers' } );
		await expect(
			group.getByText(
				'teachPress treats each spelling of a name as a different author.'
			)
		).toBeVisible();
		// Prefilled with her own name: both spellings, each with its count.
		const search = group.getByLabel( 'Their name as it appears on papers' );
		await expect( search ).toHaveValue( 'Solveig Marrow' );
		await expect(
			group.getByRole( 'checkbox', { name: 'Solveig Marrow (4)' } )
		).toBeVisible();
		await expect(
			group.getByRole( 'checkbox', { name: 'Marrow, S. (2)' } )
		).toBeVisible();
		await expect(
			group.getByRole( 'checkbox', { name: /Noor El-Hadary/ } )
		).toHaveCount( 0 );

		// By keyboard: type, Tab to a spelling, tick it with the space bar.
		await search.fill( '' );
		await search.pressSequentially( 'marrow' );
		await expect(
			group.getByRole( 'checkbox', { name: 'Solveig Marrow (4)' } )
		).toBeVisible();
		await search.press( 'Tab' );
		await expect(
			group.getByRole( 'checkbox', { name: 'Solveig Marrow (4)' } )
		).toBeFocused();
		await page.keyboard.press( 'Space' );
		await group.getByRole( 'checkbox', { name: 'Marrow, S. (2)' } ).check();
		fs.mkdirSync( SHOTS, { recursive: true } );
		await dialog.screenshot( { path: path.join( SHOTS, 'picker.png' ) } );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Solveig Marrow is on your People page.' )
		).toBeVisible();

		const saved = await requestUtils.rest( {
			path: `/wp/v2/labmates_person/${ made.people[ 'Solveig Marrow' ] }`,
			params: { context: 'edit' },
		} );
		expect(
			saved.meta.labmates_papers.map( ( pair ) => pair.name ).sort()
		).toEqual( [ 'Marrow, S.', 'Solveig Marrow' ] );

		// Reopened: both still ticked, at the top, with nothing searched.
		await tool( canvas, 'Edit Solveig Marrow' ).click();
		dialog = form( page );
		await more( dialog );
		await expect(
			dialog.getByLabel( 'Their name as it appears on papers' )
		).toHaveValue( '' );
		await expect(
			dialog.getByRole( 'checkbox', { name: 'Solveig Marrow' } )
		).toBeChecked();
		await expect(
			dialog.getByRole( 'checkbox', { name: 'Marrow, S.' } )
		).toBeChecked();
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();

		// teachPress re-imported: one spelling is gone, and the form says so.
		papers( 'gone' );
		await tool( canvas, 'Edit Solveig Marrow' ).click();
		dialog = form( page );
		await expect(
			dialog.getByText(
				'Marrow, S. is no longer in teachPress.  Search again to find them.'
			)
		).toBeVisible();
		await dialog
			.getByText( 'is no longer in teachPress.', { exact: false } )
			.scrollIntoViewIfNeeded();
		await dialog.screenshot( {
			path: path.join( SHOTS, 'picker-gone.png' ),
		} );
		const axe = await new AxeBuilder( { page } )
			.include( '.labmates-form__papers' )
			.withTags( WCAG )
			.analyze();
		expect(
			axe.violations.map( ( v ) => [ v.id, v.nodes[ 0 ].html ] )
		).toEqual( [] );
		// Its papers no longer count; the other spelling's still do.
		const own = await visit( '/people/' );
		expect( titles( own ) ).not.toContain(
			'A decade of sediment cores from one tidal creek'
		);
		expect( titles( own ) ).toContain(
			'Sulfate, salt and the slow burial of marsh carbon'
		);
	} );

	for ( const theme of [ 'twentytwentyfive', 'generatepress' ] ) {
		test( `the own page with papers in ${ theme }`, async ( {
			browser,
		} ) => {
			wp( 'theme', 'activate', theme );
			solveig( made, authors );
			const visitor = await browser.newContext( {
				storageState: { cookies: [], origins: [] },
				viewport: { width: 1300, height: 900 },
			} );
			const page = await visitor.newPage();
			const response = await page.goto( '/people/solveig-marrow/', {
				waitUntil: 'networkidle',
			} );
			expect( response.status() ).toBe( 200 );
			await expect(
				page.getByRole( 'heading', { level: 2, name: 'Papers' } )
			).toBeVisible();
			await expect( page.locator( '.labmates-papers__year' ) ).toHaveText(
				[ '2026', '2025', '2024', '2023' ]
			);
			expect( titles( await page.content() ) ).toEqual( [
				'Sulfate, salt and the slow burial of marsh carbon',
				'A decade of sediment cores from one tidal creek',
				'Both spellings: how a marsh keeps pace with the tide',
				'Brackish water and who eats the carbon',
				'One boat and a borrowed freezer: a field method',
			] );
			await expect(
				page.getByRole( 'link', {
					name: 'Sulfate, salt and the slow burial of marsh carbon',
				} )
			).toHaveAttribute( 'href', 'https://example.org/papers/sulfate' );
			await expect(
				page.getByRole( 'link', {
					name: 'A decade of sediment cores from one tidal creek',
				} )
			).toHaveAttribute(
				'href',
				'https://doi.org/10.12345/invented.2025'
			);
			const axe = await new AxeBuilder( { page } )
				.withTags( WCAG )
				.analyze();
			const ours = axe.violations.filter( ( v ) =>
				v.nodes.some( ( n ) =>
					/labmates/.test( n.target.join( ' ' ) + n.html )
				)
			);
			expect( ours, `${ theme }: axe on our markup` ).toEqual( [] );
			fs.mkdirSync( SHOTS, { recursive: true } );
			await page.screenshot( {
				path: path.join( SHOTS, `own-page-${ theme }.png` ),
				fullPage: true,
			} );
			await visitor.close();
		} );
	}

	test( 'the picker finds a name typed as a reference list writes it', async ( {
		page,
	} ) => {
		// SPEC §13.5: every word, any order, any case, commas and full stops
		// ignored.  Matched in our own code: nothing typed is handed on.
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Solveig Marrow' ).click();
		const dialog = form( page );
		await more( dialog );
		const group = dialog.getByRole( 'group', { name: 'Their papers' } );
		const search = group.getByLabel( 'Their name as it appears on papers' );
		for ( const typed of [
			'Marrow, Solveig',
			'MARROW,SOLVEIG',
			'marrow. s.',
		] ) {
			await search.fill( typed );
			await expect(
				group.getByRole( 'checkbox' ).first()
			).toHaveAccessibleName( 'Solveig Marrow (4)' );
			await expect(
				group.getByRole( 'checkbox', { name: /Noor El-Hadary/ } )
			).toHaveCount( 0 );
		}
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
	} );

	test( 'the Feature layout: the latest three, and a link only with a page', async ( {
		browser,
	} ) => {
		const id = solveig( made, authors );
		wp( 'post', 'meta', 'update', String( id ), 'labmates_own_page', '' );
		let html = await visit( '/people/' );
		expect( titles( html ) ).toEqual( [
			'Sulfate, salt and the slow burial of marsh carbon',
			'A decade of sediment cores from one tidal creek',
			'Both spellings: how a marsh keeps pace with the tide',
		] );
		expect( html ).not.toContain( 'All 5 papers' );
		// Only in the Feature layout: Noor is in Cards, and has a paper.
		expect( html ).not.toContain( 'Not hers' );

		wp( 'post', 'meta', 'update', String( id ), 'labmates_own_page', '1' );
		html = await visit( '/people/' );
		expect( titles( html ) ).toHaveLength( 3 );
		expect( html ).toMatch(
			/<a href="http:\/\/localhost:8888\/people\/solveig-marrow\/">All 5 papers/
		);
		const visitor = await browser.newContext( {
			storageState: { cookies: [], origins: [] },
			viewport: { width: 1300, height: 900 },
		} );
		const page = await visitor.newPage();
		await page.goto( '/people/', { waitUntil: 'networkidle' } );
		const axe = await new AxeBuilder( { page } )
			.include( '.wp-block-labmates-roster' )
			.withTags( WCAG )
			.analyze();
		expect( axe.violations ).toEqual( [] );
		fs.mkdirSync( SHOTS, { recursive: true } );
		await page
			.locator( '.labmates-section' )
			.first()
			.screenshot( { path: path.join( SHOTS, 'feature.png' ) } );
		await visitor.close();
	} );

	test( 'with teachPress switched off: no papers, no picker, nothing broken', async ( {
		page,
	} ) => {
		solveig( made, authors );
		wp( 'plugin', 'deactivate', 'teachpress' );
		try {
			const roster = await visit( '/people/' );
			expect( roster ).toContain( 'Solveig Marrow' );
			// The stylesheet, inlined, names the classes; no paper is drawn.
			expect( titles( roster ) ).toEqual( [] );
			expect( roster ).not.toContain( 'Recent papers' );
			expect( roster ).not.toMatch( /Warning|Fatal error|Notice:/ );
			const own = await visit( '/people/solveig-marrow/' );
			expect( own ).toContain( 'Professor of Marine Sciences' );
			expect( own ).not.toContain( '<h2 class="labmates-papers__title"' );
			const route = await page.request.get(
				'/index.php?rest_route=/labmates/v1/authors&search=marrow'
			);
			expect( route.status() ).toBe( 404 );

			const canvas = await openEditor( page, made.page );
			await tool( canvas, 'Edit Solveig Marrow' ).click();
			const dialog = form( page );
			await more( dialog );
			await expect(
				dialog.getByLabel( 'Give them a page of their own' )
			).toBeVisible();
			await expect(
				dialog.getByRole( 'group', { name: 'Their papers' } )
			).toHaveCount( 0 );
			await dialog
				.getByRole( 'button', { name: 'Save', exact: true } )
				.click();
			await expect(
				notice( page, 'Solveig Marrow is on your People page.' )
			).toBeVisible();
			const kept = JSON.parse(
				wp(
					'post',
					'meta',
					'get',
					String( made.people[ 'Solveig Marrow' ] ),
					'labmates_papers',
					'--format=json'
				)
			);
			expect( kept ).toHaveLength( 2 );
		} finally {
			wp( 'plugin', 'activate', 'teachpress' );
		}
	} );
} );
