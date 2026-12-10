/**
 * Stage 4a: bringing people in from Team Members, from the empty roster.
 * Team Members' data is written by tests/e2e/fixtures/teams.php; the
 * screenshots go to artifacts/stage-4a/.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const {
	lab,
	visit,
	rosterOf,
	openEditor,
	tool,
	wp,
	form,
	notice,
} = require( './editing-helpers' );

const SHOTS = path.join( process.cwd(), 'artifacts/stage-4a' );

/**
 * Writes Team Members' teams, or clears them.
 *
 * @param {...string} args "clear", or nothing.
 * @return {Object} What was made.
 */
function teams( ...args ) {
	const out = wp( 'eval-file', 'tests/e2e/fixtures/teams.php', ...args );
	return JSON.parse( out.slice( out.indexOf( '{' ) ) );
}

test.use( { viewport: { width: 1300, height: 900 } } );

test.describe( 'Bringing people in from Team Members', () => {
	test.afterAll( () => {
		teams( 'clear' );
	} );

	test( 'the empty roster offers them, and the list says who and which pictures', async ( {
		page,
	} ) => {
		const made = lab( true );
		const old = teams();
		fs.mkdirSync( SHOTS, { recursive: true } );

		await openEditor( page, made.page, '[data-labmates-first]' );
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await expect(
			canvas.getByText( 'Found 5 people in Team Members.' )
		).toBeVisible();
		const bring = canvas.getByRole( 'button', { name: 'Bring them in' } );
		await expect( bring ).toBeVisible();
		await canvas.locator( '.labmates-edit-empty' ).scrollIntoViewIfNeeded();
		await page.screenshot( {
			path: path.join( SHOTS, 'empty-roster-import.png' ),
		} );

		await bring.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Brought in from Team Members',
		} );
		await expect( dialog ).toBeVisible();
		for ( const said of [
			'Shown, with no agreement recorded',
			...old.shown,
			'Brought in hidden',
			'We could not see that they were on a public page, put there by someone who may manage people.',
			...old.hidden,
			'Photos taken as theirs and cleaned',
			'Photos left as they were',
			'may still carry the place it was taken',
			'Photos not found in your media library',
			'https://elsewhere.example/wren.jpg',
			'Shown because they were on these pages',
			'The old team is still on these pages',
			'Visiting Scholars: Our team',
			'Take it off each page, then delete the team in Team Members once you are satisfied.',
		] ) {
			await expect( dialog.getByText( said ).first() ).toBeVisible();
		}
		await page.screenshot( {
			path: path.join( SHOTS, 'closing-list.png' ),
			fullPage: true,
		} );
		await dialog.getByRole( 'button', { name: 'Done' } ).click();

		// The roster redraws with everyone: the public three, and the two
		// hidden ones marked so in the editor.
		await expect(
			tool( canvas, `Edit ${ old.shown[ 0 ] }` )
		).toBeAttached();
		await expect( canvas.getByText( 'Bring them in' ) ).toHaveCount( 0 );
		const html = await visit( `/?page_id=${ made.page }` );
		const names = Object.values( rosterOf( html ) ).flat();
		for ( const name of old.shown ) {
			expect( names ).toContain( name );
		}
		for ( const name of old.hidden ) {
			expect( html ).not.toContain( name );
		}

		// Opening one says nobody has recorded that they agreed.
		await tool( canvas, `Edit ${ old.shown[ 1 ] }` ).click();
		await expect(
			form( page ).getByText(
				`Nobody has recorded that ${ old.shown[ 1 ] } agreed to be listed.`
			)
		).toBeVisible();
		await form( page ).getByRole( 'button', { name: 'Cancel' } ).click();

		// Deleted for good here, they are still in Team Members, and its
		// code is still on a page: the dialog says so, and so does the notice.
		const wren = old.shown[ 2 ];
		await tool( canvas, `Edit ${ wren }` ).click();
		await form( page )
			.getByRole( 'button', { name: 'Remove Wren…' } )
			.click();
		const remove = page.getByRole( 'dialog', { name: `Remove ${ wren }` } );
		await expect(
			remove.getByText(
				'They are also still in Team Members.  Remove them there too, or they may still be shown.  They are still shown on Our team.'
			)
		).toBeVisible();
		await expect(
			remove.locator( 'em', { hasText: 'Our team' } )
		).toBeVisible();
		await page.screenshot( {
			path: path.join( SHOTS, 'delete-still-in-team-members.png' ),
		} );
		await remove.getByRole( 'button', { name: 'Delete for good' } ).click();
		await expect(
			notice(
				page,
				`${ wren } was deleted.  They are also still in Team Members.  Remove them there too, or they may still be shown.  They are still shown on “Our team”.`
			)
		).toBeVisible();

		// A second visit: nothing left to bring in, so no button.
		await openEditor( page, made.page );
		await expect(
			canvas.getByRole( 'button', { name: 'Bring them in' } )
		).toHaveCount( 0 );
		await expect( canvas.getByText( 'Found' ) ).toHaveCount( 0 );
	} );
} );
