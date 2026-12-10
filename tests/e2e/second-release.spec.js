/**
 * SPEC §13, the second release (0.2.1): what seven sites built cold from the
 * hosting guide met.  Each is checked in the editor and, where it shows,
 * on the public page as a visitor gets it.  Screenshots go to
 * artifacts/stage-6/.  Invented people.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	wp,
	lab,
	visit,
	openEditor,
	tool,
	notice,
	person,
	form,
} = require( './editing-helpers' );

const SHOTS = path.join( process.cwd(), 'artifacts/stage-6' );

test.use( { viewport: { width: 1300, height: 900 } } );

/**
 * A screenshot into artifacts/stage-6/.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 * @param {string}                          name File name, without .png.
 */
async function shot( page, name ) {
	fs.mkdirSync( SHOTS, { recursive: true } );
	await page.screenshot( { path: path.join( SHOTS, `${ name }.png` ) } );
}

/**
 * One alumnus's line on the public page, as HTML.
 *
 * @param {string} html A page.
 * @param {string} name Their name.
 * @return {string} From their name to the end of their item.
 */
const lineOf = ( html, name ) => {
	const at = html.indexOf( `>${ name }</h` );
	return at < 0 ? '' : html.slice( at, html.indexOf( '</li>', at ) );
};

/**
 * Sets what was typed for people, as the form would, and redraws.
 *
 * @param {Object[]} people [ { id, title, excerpt, meta } ].
 */
const typed = ( people ) =>
	wp(
		'eval-file',
		'tests/e2e/fixtures/typed.php',
		Buffer.from( JSON.stringify( people ) ).toString( 'base64' )
	);

test.describe( 'An alumnus in Edit (§13.2, §13.3)', () => {
	let made;

	test.beforeEach( () => {
		made = lab();
	} );

	test( 'shows where they went, the link and the year, filled in; each can be changed', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Lucia Fenwick' ).click();
		const dialog = form( page );
		const where = dialog.getByLabel( 'Where they went', { exact: true } );
		const link = dialog.getByLabel( 'Link', { exact: true } );
		const year = dialog.getByLabel( 'Year they left', { exact: true } );
		await expect( where ).toHaveValue( '' );
		await expect( link ).toHaveValue( '' );
		await expect( year ).toHaveValue( '2024' );
		await expect(
			dialog.locator( '.labmates-form__now-label' )
		).toHaveText( 'now' );

		// Typed with its own "Now", as people do.
		await where.fill( 'Now a data scientist at a harbour trust' );
		await link.fill( 'https://harbour.example/' );
		await year.fill( '2023' );
		await where.scrollIntoViewIfNeeded();
		await shot( page, 'alumnus-in-edit' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Lucia Fenwick is on your People page.' )
		).toBeVisible();

		const line = lineOf( await visit( '/people/' ), 'Lucia Fenwick' );
		expect( line ).toContain(
			'<p class="labmates-person__now"><a data-labmates-field="now-at" href="https://harbour.example/">Now a data scientist at a harbour trust</a></p>'
		);
		expect( line ).not.toContain( 'now-label' );
		expect( line ).toContain( 'data-labmates-left="2023"' );
		const meta = (
			await person( requestUtils, made.people[ 'Lucia Fenwick' ] )
		).meta;
		expect( meta ).toMatchObject( {
			labmates_status: 'alumni',
			labmates_now_at: 'Now a data scientist at a harbour trust',
			labmates_now_at_url: 'https://harbour.example/',
			labmates_year_left: 2023,
		} );

		// Opened again, the three are as saved; a second change redraws.
		await tool( canvas, 'Edit Lucia Fenwick' ).click();
		await expect( where ).toHaveValue(
			'Now a data scientist at a harbour trust'
		);
		await expect( link ).toHaveValue( 'https://harbour.example/' );
		await expect( year ).toHaveValue( '2023' );
		await where.fill( 'Lecturer, Some University' );
		await link.fill( '' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Lucia Fenwick is on your People page.' )
		).toBeVisible();
		const again = lineOf( await visit( '/people/' ), 'Lucia Fenwick' );
		expect( again ).toContain(
			'<span class="labmates-person__now-label">now </span><span data-labmates-field="now-at">Lecturer, Some University</span>'
		);

		// Someone current has none of the three.
		await tool( canvas, 'Edit Noor El-Hadary' ).click();
		await expect(
			dialog.getByLabel( 'Where they went', { exact: true } )
		).toHaveCount( 0 );
		await expect(
			dialog.getByLabel( 'Year they left', { exact: true } )
		).toHaveCount( 0 );
	} );
} );

test.describe( 'A title is not a first name (§13.4)', () => {
	test( 'the interface steps over it; the page does not', async ( {
		page,
	} ) => {
		const made = lab();
		typed( [
			{
				id: made.people[ 'Tavita Faleolo' ],
				title: 'Dr. Tavita Faleolo',
			},
			{
				id: made.people[ 'Noor El-Hadary' ],
				title: 'PROF Noor El-Hadary',
			},
			{ id: made.people[ 'Jasper Quillfeather' ], title: 'Mx.' },
		] );
		const canvas = await openEditor( page, made.page );

		await tool( canvas, 'Move Dr. Tavita Faleolo to alumni' ).click();
		const asked = page.getByRole( 'dialog', {
			name: 'Where did Tavita go?',
		} );
		await expect( asked ).toBeVisible();
		await asked.getByRole( 'button', { name: 'Cancel' } ).click();

		await tool( canvas, 'Edit PROF Noor El-Hadary' ).click();
		await expect(
			form( page ).getByRole( 'button', { name: 'Remove Noor…' } )
		).toBeVisible();
		await form( page ).getByRole( 'button', { name: 'Cancel' } ).click();

		// Nothing but a title: the whole name.
		await tool( canvas, 'Edit Mx.' ).click();
		await expect(
			form( page ).getByRole( 'button', { name: 'Remove Mx.…' } )
		).toBeVisible();
		await form( page ).getByRole( 'button', { name: 'Cancel' } ).click();

		const html = await visit( '/people/' );
		expect( html ).toContain( '>Dr. Tavita Faleolo</h' );
		expect( html ).toContain( '>PROF Noor El-Hadary</h' );
	} );
} );

test.describe( 'Alumni with photos, and a list that does not show them (§13.7)', () => {
	test( 'one quiet line in the editor, a button to cards, and never on the page', async ( {
		page,
	} ) => {
		const made = lab();
		typed( [
			{
				id: made.people[ 'Lucia Fenwick' ],
				meta: {
					_thumbnail_id: made.library,
					labmates_photo_ok: made.library,
				},
			},
		] );
		const LINE = '1 former member has a photo this list does not show.';
		const canvas = await openEditor( page, made.page );
		const line = canvas.locator( '.labmates-edit-alumni-photos__line' );
		await expect( line ).toContainText( LINE );
		// Under the list, inside the alumni section.
		await expect(
			canvas.locator(
				'section[data-labmates-group="alumni"] .labmates-edit-alumni-photos__line'
			)
		).toHaveCount( 1 );
		await line.scrollIntoViewIfNeeded();
		await shot( page, 'alumni-photos-line' );

		// Never on the page, nor in the page as saved.
		const html = await visit( `/?page_id=${ made.page }` );
		expect( html ).not.toContain( 'this list does not show' );
		expect( html ).not.toContain( 'alumni-photos' );
		const saved = await page.evaluate( () =>
			window.wp.data.select( 'core/editor' ).getEditedPostContent()
		);
		expect( saved ).not.toContain( 'this list does not show' );
		expect( saved ).not.toContain( 'alumni-photos' );

		// By keyboard: the button switches alumni to cards, says so, and
		// focus goes to the first former member.
		const button = line.getByRole( 'button', {
			name: 'Show alumni as cards',
		} );
		await button.focus();
		await page.keyboard.press( 'Enter' );
		await expect
			.poll( () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getBlocksByName( 'labmates/roster' )
							.map(
								( id ) =>
									window.wp.data
										.select( 'core/block-editor' )
										.getBlockAttributes( id ).alumni
							)[ 0 ]
				)
			)
			.toBe( 'cards' );
		await expect( line ).toHaveCount( 0 );
		await expect( page.locator( '#a11y-speak-polite' ) ).toContainText(
			'Alumni are shown as cards now.'
		);
		await expect( tool( canvas, 'Edit Lucia Fenwick' ) ).toBeFocused();
		await expect(
			canvas.locator(
				'section[data-labmates-group="alumni"] img[data-labmates-photo]'
			)
		).toHaveCount( 1 );
		await shot( page, 'alumni-as-cards' );
	} );

	test( 'no line when no former member has a photo', async ( { page } ) => {
		const made = lab();
		const canvas = await openEditor( page, made.page );
		await expect(
			canvas.locator( 'section[data-labmates-group="alumni"]' )
		).toHaveCount( 1 );
		await expect(
			canvas.locator( '.labmates-edit-alumni-photos__line' )
		).toHaveCount( 0 );
	} );
} );
