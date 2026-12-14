/**
 * The flows editing.spec.js leaves untested, the long section, and a few
 * more screenshots of the toolbar where it is hardest to fit.  Each is
 * checked on the public page as a visitor gets it.
 */
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	lab,
	visit,
	rosterOf,
	openEditor,
	shoot,
	tool,
	notice,
	wp,
	person,
	everyone,
	form,
	blockSettings,
	SHOTS,
} = require( './editing-helpers' );

test.use( { viewport: { width: 1300, height: 900 } } );

/**
 * Saves the page in the editor and waits until it is saved.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 */
async function savePage( page ) {
	await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await page.waitForFunction( () => {
		const editor = window.wp.data.select( 'core/editor' );
		return ! editor.isSavingPost() && ! editor.isEditedPostDirty();
	} );
}

/**
 * Every person write the editor sends, one entry per person saved, in the
 * order sent: a batch counts each request in it.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 * @return {Array<{path:string, body:Object}>} Filled as requests go.
 */
function writes( page ) {
	const sent = [];
	page.on( 'request', ( request ) => {
		if ( request.method() !== 'POST' ) {
			return;
		}
		const url = decodeURIComponent( request.url() );
		if ( url.includes( '/batch/v1' ) ) {
			for ( const one of request.postDataJSON().requests ) {
				sent.push( { path: one.path, body: one.body } );
			}
		} else if ( /\/wp\/v2\/labmates_person\/\d+/.test( url ) ) {
			sent.push( {
				path: url.match( /\/wp\/v2\/labmates_person\/\d+/ )[ 0 ],
				body: request.postDataJSON(),
			} );
		}
	} );
	return sent;
}

/**
 * The names in a group of the public page.
 *
 * @param {string} group A section's slug.
 * @return {Promise<string[]>} Names, in order.
 */
const shown = async ( group ) =>
	rosterOf( await visit( '/people/' ) )[ group ] || [];

test.describe( 'Flows editing.spec.js leaves untested', () => {
	let made;

	test.beforeEach( () => {
		made = lab();
	} );

	test( 'Show: chosen sections, then chosen people', async ( { page } ) => {
		await openEditor( page, made.page );
		await blockSettings( page );
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		await sidebar.getByLabel( 'Chosen sections', { exact: true } ).check();
		await sidebar.getByLabel( 'Staff', { exact: true } ).check();
		await sidebar
			.getByLabel( 'Principal Investigator', { exact: true } )
			.check();
		await savePage( page );
		const groups = Object.keys( rosterOf( await visit( '/people/' ) ) );
		expect( groups.filter( ( g ) => g !== 'alumni' ) ).toEqual( [
			'principal-investigator',
			'staff',
		] );
		expect( await visit( '/people/' ) ).not.toContain( 'Tavita Faleolo' );

		await sidebar.getByLabel( 'Chosen people', { exact: true } ).check();
		const picker = sidebar.getByLabel( 'People to show', { exact: true } );
		for ( const name of [ 'Noor El-Hadary', 'Solveig Marrow' ] ) {
			await picker.pressSequentially( name );
			await page.getByRole( 'option', { name, exact: true } ).click();
			await expect(
				sidebar.locator( '.components-form-token-field__token-text', {
					hasText: name,
				} )
			).toBeVisible();
		}
		await savePage( page );
		// Chosen people are one list, in no section.
		const html = await visit( '/people/' );
		const names = [
			...html.matchAll( /data-labmates-field="name">([^<]*)</g ),
		].map( ( m ) => m[ 1 ] );
		expect( names.sort() ).toEqual( [
			'Noor El-Hadary',
			'Solveig Marrow',
		] );
	} );

	test( 'a section’s Layout, each of the four, on the public page', async ( {
		page,
	} ) => {
		await openEditor( page, made.page );
		await blockSettings( page );
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		await sidebar
			.getByRole( 'button', { name: 'Sections', exact: true } )
			.click();
		const select = sidebar.getByLabel( 'Layout of Graduate Students', {
			exact: true,
		} );
		const layoutOnPage = async () => {
			const match = ( await visit( '/people/' ) ).match(
				/data-labmates-group="graduate-students"[^>]*>[\s\S]*?<ul class="[^"]*is-layout-(\w+)/
			);
			return match && match[ 1 ];
		};
		for ( const layout of [ 'feature', 'cards', 'compact', 'list' ] ) {
			await expect( select ).toBeEnabled();
			await select.selectOption( layout );
			await expect.poll( layoutOnPage ).toBe( layout );
			await expect( select ).toHaveValue( layout );
		}
	} );

	test( 'the photo lines: a PNG cannot be checked; a JPEG with something attached says so', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await canvas
			.getByRole( 'button', { name: 'Add a person to Staff' } )
			.click();
		let dialog = form( page );
		await dialog.getByLabel( 'Name', { exact: true } ).fill( 'Ines Pane' );
		await dialog
			.locator( 'input[type="file"]' )
			.setInputFiles( path.join( process.cwd(), made.png ) );
		await expect(
			dialog.locator( 'img.labmates-form__picture' )
		).toBeVisible();
		await expect(
			dialog.getByText(
				'We could not check this file for location data.'
			)
		).toBeVisible();
		await expect(
			dialog.getByText( 'This picture from your library' )
		).toHaveCount( 0 );
		await shoot( page, 'form-photo' );
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Discard' } )
			.click();

		await tool( canvas, 'Edit Tavita Faleolo' ).click();
		dialog = form( page );
		await dialog
			.locator( 'input[type="file"]' )
			.setInputFiles( path.join( process.cwd(), made.attached ) );
		await expect(
			dialog.locator( 'img.labmates-form__picture' )
		).toBeVisible();
		await dialog
			.getByLabel( 'They agreed to this photo being shown.', {
				exact: true,
			} )
			.check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Tavita Faleolo is on your People page.' )
		).toBeVisible();
		expect(
			( await person( requestUtils, made.people[ 'Tavita Faleolo' ] ) )
				.labmates_photo
		).toMatchObject( { own: true, checked: true, reason: 'attached' } );

		await tool( canvas, 'Edit Tavita Faleolo' ).click();
		await expect(
			form( page ).getByText(
				'This file also has something attached that we did not look at'
			)
		).toBeVisible();
		await expect(
			form( page ).getByText(
				'We could not check this file for location data.'
			)
		).toHaveCount( 0 );
	} );

	test( 'Bring back, and Undo puts them back in Alumni', async ( {
		page,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Bring back Lucia Fenwick' ).click();
		await expect(
			notice( page, 'Lucia Fenwick was brought back.' )
		).toBeVisible();
		expect( await shown( 'graduate-students' ) ).toContain(
			'Lucia Fenwick'
		);
		await notice( page, 'Lucia Fenwick was brought back.' )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect
			.poll( () => shown( 'alumni' ) )
			.toContain( 'Lucia Fenwick' );
		expect( await shown( 'graduate-students' ) ).not.toContain(
			'Lucia Fenwick'
		);
		await expect(
			tool( canvas, 'Bring back Lucia Fenwick' )
		).toBeFocused();
	} );

	test( 'Remove someone imported with no agreement, and Undo brings them back', async ( {
		page,
		requestUtils,
	} ) => {
		const id = made.people[ 'Chen Yaxley' ];
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Chen Yaxley' ).click();
		await form( page )
			.getByRole( 'button', { name: 'Remove Chen…' } )
			.click();
		await page
			.getByRole( 'dialog', { name: 'Remove Chen Yaxley' } )
			.getByRole( 'button', { name: 'Remove', exact: true } )
			.click();
		await expect(
			notice( page, 'Chen Yaxley was removed.' )
		).toBeVisible();
		expect( ( await person( requestUtils, id ) ).status ).toBe( 'trash' );
		await notice( page, 'Chen Yaxley was removed.' )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect
			.poll( () => shown( 'staff' ) )
			.toEqual( [ 'Chen Yaxley' ] );
		const back = await person( requestUtils, id );
		expect( back.status ).toBe( 'publish' );
		expect( back.labmates_agreement.listed ).toBe( false );
		await expect(
			page.locator( '.components-snackbar' ).filter( {
				hasText: 'could not be undone',
			} )
		).toHaveCount( 0 );
	} );

	test( 'a redraw that gave up is said in the editor', async ( { page } ) => {
		wp(
			'option',
			'update',
			'labmates_redraw_pending',
			'{"failed":3,"gave_up":true}',
			'--format=json'
		);
		try {
			await openEditor( page, made.page );
			await expect(
				// The notice's class changed between WordPress 7.1 and 7.2; either is the notice.
				page.locator(
					'.components-notice__content, .notices-inline-notices__notice',
					{
						hasText:
							'A page could not be brought up to date after a change.',
					}
				)
			).toBeVisible();
		} finally {
			wp( 'option', 'delete', 'labmates_redraw_pending' );
		}
	} );
} );

test.describe( 'A section of forty', () => {
	/**
	 * Moves Visitor {n} one place earlier, by the Move menu.
	 *
	 * @param {import('@playwright/test').Page}         page   The browser page.
	 * @param {import('@playwright/test').FrameLocator} canvas The canvas.
	 * @param {string}                                  name   Who.
	 */
	async function earlier( page, canvas, name ) {
		await tool( canvas, `Move ${ name }` ).click();
		await page.getByRole( 'menuitem', { name: 'Move earlier' } ).click();
		await expect(
			notice( page, `Moved ${ name } within Visiting Scholars.` )
		).toBeVisible();
	}

	const visitors = ( from, to ) =>
		Array.from(
			{ length: to - from + 1 },
			( _, i ) => `Visitor ${ String( from + i ).padStart( 2, '0' ) }`
		);

	test( 'with room: one move is one write', async ( { page } ) => {
		const made = lab( [ 'long' ] );
		const canvas = await openEditor( page, made.page );
		const sent = writes( page );
		await earlier( page, canvas, 'Visitor 20' );
		expect( sent ).toEqual( [
			{
				path: `/wp/v2/labmates_person/${ made.people[ 'Visitor 20' ] }`,
				body: { menu_order: 19 * 1024 - 512 },
			},
		] );
		expect( await shown( 'visiting-scholars' ) ).toEqual( [
			...visitors( 1, 18 ),
			'Visitor 20',
			'Visitor 19',
			...visitors( 21, 40 ),
		] );
	} );

	test( 'with no room: the section is spaced out safely, then the move', async ( {
		page,
		requestUtils,
	} ) => {
		const made = lab( [ 'long', 'tight' ] );
		const before = await everyone( requestUtils );
		const canvas = await openEditor( page, made.page );
		const sent = writes( page );
		await earlier( page, canvas, 'Visitor 30' );

		const wanted = [
			...visitors( 1, 28 ),
			'Visitor 30',
			'Visitor 29',
			...visitors( 31, 40 ),
		];
		expect( await shown( 'visiting-scholars' ) ).toEqual( wanted );

		// Forty numbers spaced out, then the move: more than one batch.
		expect( sent.length ).toBe( 41 );
		const after = await everyone( requestUtils );
		const numbers = wanted.map( ( name ) => after[ name ].menu_order );
		expect(
			numbers.every( ( n, at ) => at === 0 || n > numbers[ at - 1 ] )
		).toBe( true );

		// Had it stopped after any write but the last, the section would be
		// in its old order: replay every prefix of what was sent.
		const byPath = Object.fromEntries(
			visitors( 1, 40 ).map( ( name ) => [
				`/wp/v2/labmates_person/${ made.people[ name ] }`,
				name,
			] )
		);
		const order = Object.fromEntries(
			visitors( 1, 40 ).map( ( name ) => [
				name,
				before[ name ].menu_order,
			] )
		);
		const ranked = () =>
			visitors( 1, 40 ).sort(
				( a, b ) => order[ a ] - order[ b ] || a.localeCompare( b )
			);
		sent.forEach( ( { path: at, body }, step ) => {
			order[ byPath[ at ] ] = body.menu_order;
			expect( ranked() ).toEqual(
				step === sent.length - 1 ? wanted : visitors( 1, 40 )
			);
		} );

		// And the next move has room again: one write.
		sent.length = 0;
		await earlier( page, canvas, 'Visitor 10' );
		expect( sent.length ).toBe( 1 );
	} );
} );

test.describe( 'The toolbar where it is tightest', () => {
	test( 'small cards, and a list', async ( { page } ) => {
		const made = lab();
		const canvas = await openEditor( page, made.page );
		await page.evaluate( () => {
			const editor = window.wp.data.select( 'core/block-editor' );
			const roster = editor
				.getBlocks()
				.find( ( b ) => b.name === 'labmates/roster' );
			window.wp.data
				.dispatch( 'core/block-editor' )
				.updateBlockAttributes( roster.clientId, {
					cardSize: 'small',
				} );
		} );
		await expect(
			canvas.locator( '.wp-block-labmates-roster.is-size-small' )
		).toBeAttached();
		const tavita = canvas.locator(
			`[data-labmates-id="${ made.people[ 'Tavita Faleolo' ] }"]`
		);
		await tavita.scrollIntoViewIfNeeded();
		await tavita.hover();
		await shoot( page, 'roster-toolbar-small' );

		const lucia = canvas.locator(
			`[data-labmates-id="${ made.people[ 'Lucia Fenwick' ] }"]`
		);
		await lucia.scrollIntoViewIfNeeded();
		await lucia.hover();
		await shoot( page, 'roster-toolbar-list' );

		// It never covers the name, at either width.
		for ( const width of [ 1300, 400 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			for ( const who of [ tavita, lucia ] ) {
				await who.scrollIntoViewIfNeeded();
				await who.hover();
				const bar = await who
					.locator( '.labmates-edit-tools__bar' )
					.boundingBox();
				const name = await who
					.locator( '[data-labmates-field="name"]' )
					.boundingBox();
				const overlaps =
					bar.x < name.x + name.width &&
					name.x < bar.x + bar.width &&
					bar.y < name.y + name.height &&
					name.y < bar.y + bar.height;
				expect( overlaps ).toBe( false );
			}
		}

		// The Sections panel at 400: resizing closes the sidebar, so it is
		// opened again at that width.
		await page.setViewportSize( { width: 400, height: 900 } );
		await blockSettings( page );
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		await sidebar
			.getByRole( 'button', { name: 'Sections', exact: true } )
			.click();
		await sidebar
			.getByLabel( 'Name of Graduate Students', { exact: true } )
			.scrollIntoViewIfNeeded();
		await page.waitForTimeout( 400 );
		await page.screenshot( {
			path: path.join( SHOTS, 'sections-panel-open-400.png' ),
		} );
	} );
} );
