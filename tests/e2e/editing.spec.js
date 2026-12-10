/**
 * Stage 2b, the editing interface (design/editing.md), in a real browser
 * against a real site.  Each flow is checked where it lands: on the public
 * page as a visitor gets it, and where it matters in what the server holds.
 * Screenshots of the main states go to artifacts/stage-2d/.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const {
	lab,
	visit,
	rosterOf,
	openEditor,
	pageIsDirty,
	shoot,
	tool,
	notice,
	wp,
	SHOTS,
	person,
	everyone,
	form,
	blockSettings,
} = require( './editing-helpers' );

test.use( { viewport: { width: 1300, height: 900 } } );

test.describe( 'Editing the roster', () => {
	let made;

	test.beforeEach( () => {
		made = lab();
	} );

	test( 'add a person from a section: refused without the agreement, then saved', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await canvas
			.locator(
				`[data-labmates-id="${ made.people[ 'Tavita Faleolo' ] }"]`
			)
			.hover();
		await shoot( page, 'roster-toolbar' );

		await canvas
			.getByRole( 'button', {
				name: 'Add a person to Graduate Students',
			} )
			.click();
		const dialog = form( page );
		await expect(
			dialog.getByRole( 'heading', { name: 'Add a person' } )
		).toBeVisible();
		await expect(
			dialog.getByLabel( 'Section', { exact: true } )
		).toHaveValue( String( made.sections[ 'graduate-students' ] ) );
		await shoot( page, 'form-empty' );

		await dialog
			.getByLabel( 'Name', { exact: true } )
			.fill( 'Pilar Ambrosetti' );
		await dialog
			.getByLabel( 'Role', { exact: true } )
			.fill( 'PhD student' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			dialog.getByText( 'Tick this once they have agreed' )
		).toBeVisible();
		await expect(
			dialog.getByLabel( 'They agreed to be listed here.', {
				exact: true,
			} )
		).toBeFocused();
		await shoot( page, 'form-refusing' );
		expect( Object.keys( await everyone( requestUtils ) ) ).not.toContain(
			'Pilar Ambrosetti'
		);

		await dialog
			.getByLabel( 'They agreed to be listed here.', { exact: true } )
			.check();
		await dialog.getByLabel( 'By email', { exact: true } ).check();
		await shoot( page, 'form-filled' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Pilar Ambrosetti is on your People page.' )
		).toBeVisible();
		await expect( dialog ).toHaveCount( 0 );
		await expect( tool( canvas, 'Edit Pilar Ambrosetti' ) ).toBeFocused();

		const roster = rosterOf( await visit( '/people/' ) );
		expect( roster[ 'graduate-students' ] ).toEqual( [
			'Tavita Faleolo',
			'Noor El-Hadary',
			'Jasper Quillfeather',
			'Pilar Ambrosetti',
		] );
		const saved = ( await everyone( requestUtils ) )[ 'Pilar Ambrosetti' ];
		expect( saved.status ).toBe( 'publish' );
		expect( saved.labmates_agreement ).toMatchObject( {
			listed: true,
			how: 'email',
		} );
		expect( saved.meta.labmates_role ).toBe( 'PhD student' );
		expect( await pageIsDirty( page ) ).toBe( false );
	} );

	test( 'add a person hidden: saved, kept off the page, marked in the editor', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await canvas
			.getByRole( 'button', { name: 'Add a person to Undergraduates' } )
			.click();
		const dialog = form( page );
		await dialog
			.getByLabel( 'Name', { exact: true } )
			.fill( 'Ignatius Park' );
		await dialog.getByRole( 'button', { name: 'More about them' } ).click();
		await expect(
			dialog.getByText(
				'Kept here for you.  Not shown to visitors.  Use their own address, not a shared one.  Whoever reads this inbox can ask for, or ask to erase, what is held about them.'
			)
		).toBeVisible();
		await dialog.getByLabel( 'Hidden', { exact: true } ).check();
		await expect(
			dialog.getByLabel( 'They agreed to be listed here.', {
				exact: true,
			} )
		).toHaveCount( 0 );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Ignatius Park is saved and hidden.' )
		).toBeVisible();

		const id = ( await everyone( requestUtils ) )[ 'Ignatius Park' ].id;
		await expect(
			canvas
				.locator(
					`[data-labmates-id="${ id }"][data-labmates-hidden="1"]`
				)
				.getByText( 'Hidden', { exact: true } )
		).toBeVisible();
		expect( ( await person( requestUtils, id ) ).status ).toBe( 'draft' );
		expect( await visit( '/people/' ) ).not.toContain( 'Ignatius Park' );
		expect( await pageIsDirty( page ) ).toBe( false );
	} );

	test( 'edit a person: the change is on the public page', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Noor El-Hadary' ).click();
		const dialog = form( page );
		await expect(
			dialog.getByRole( 'heading', { name: 'Noor El-Hadary' } )
		).toBeVisible();
		await dialog
			.getByLabel( 'Role', { exact: true } )
			.fill( 'PhD candidate' );
		await dialog
			.getByLabel( 'A sentence or two', { exact: true } )
			.fill( 'Noor counts oysters.' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Noor El-Hadary is on your People page.' )
		).toBeVisible();
		await expect( tool( canvas, 'Edit Noor El-Hadary' ) ).toBeFocused();

		const html = await visit( '/people/' );
		expect( html ).toMatch( /Noor El-Hadary<\/h3>[\s\S]*?PhD candidate/ );
		expect( html ).toContain( 'Noor counts oysters.' );
		expect(
			( await person( requestUtils, made.people[ 'Noor El-Hadary' ] ) )
				.meta.labmates_role
		).toBe( 'PhD candidate' );
		expect( await pageIsDirty( page ) ).toBe( false );
	} );

	test( 'links: three kinds pasted and one refused', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Tavita Faleolo' ).click();
		const dialog = form( page );
		const box = dialog.getByLabel( 'Links', { exact: true } );
		const paste = ( text ) =>
			box.evaluate( ( input, value ) => {
				const data = new window.DataTransfer();
				data.setData( 'text', value );
				input.dispatchEvent(
					new window.ClipboardEvent( 'paste', {
						clipboardData: data,
						bubbles: true,
						cancelable: true,
					} )
				);
			}, text );
		await paste( 'scholar.google.com/citations?user=tavita' );
		await paste( '0000-0002-1825-0097' );
		await box.fill( 'https://github.com/tavita-example' );
		await box.press( 'Enter' );
		await paste( 'ask Tavita for it' );
		await expect(
			dialog.getByText( 'That does not look like a web address.' )
		).toBeVisible();
		await expect(
			dialog.getByLabel(
				'What https://scholar.google.com/citations?user=tavita is',
				{ exact: true }
			)
		).toHaveValue( 'google-scholar' );
		await expect(
			dialog.getByLabel(
				'What https://orcid.org/0000-0002-1825-0097 is',
				{ exact: true }
			)
		).toHaveValue( 'orcid' );
		await expect(
			dialog.getByLabel( 'What https://github.com/tavita-example is', {
				exact: true,
			} )
		).toHaveValue( 'github' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Tavita Faleolo is on your People page.' )
		).toBeVisible();

		const links = (
			await person( requestUtils, made.people[ 'Tavita Faleolo' ] )
		).meta.labmates_links;
		expect( links.map( ( l ) => l.kind ) ).toEqual( [
			'google-scholar',
			'orcid',
			'github',
		] );
		const html = await visit( '/people/' );
		for ( const url of [
			'https://scholar.google.com/citations?user=tavita',
			'https://orcid.org/0000-0002-1825-0097',
			'https://github.com/tavita-example',
		] ) {
			expect( html ).toContain( url.replace( '?', '?' ) );
		}
		expect( html ).not.toContain( 'ask Tavita' );
	} );

	test( 'a photo uploaded for a new person is theirs and loses its location', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await canvas
			.getByRole( 'button', {
				name: 'Add a person to Postdoctoral Researchers',
			} )
			.click();
		const dialog = form( page );
		await dialog
			.getByLabel( 'Name', { exact: true } )
			.fill( 'Chen Ambrosetti' );
		await dialog
			.locator( 'input[type="file"]' )
			.setInputFiles( path.join( process.cwd(), made.gps ) );
		await expect(
			dialog.locator( 'img.labmates-form__picture' )
		).toBeVisible();
		await expect(
			dialog.getByLabel( 'Describe the photo', { exact: true } )
		).toHaveValue( 'Photo of Chen Ambrosetti' );
		await dialog.getByLabel( 'Name', { exact: true } ).fill( 'Pilar Chen' );
		await expect(
			dialog.getByLabel( 'Describe the photo', { exact: true } )
		).toHaveValue( 'Photo of Pilar Chen' );
		await dialog
			.getByLabel( 'They agreed to be listed here.', { exact: true } )
			.check();
		await dialog.getByLabel( 'In person', { exact: true } ).check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			dialog.getByLabel( 'They agreed to this photo being shown.', {
				exact: true,
			} )
		).toBeFocused();
		await dialog
			.getByLabel( 'They agreed to this photo being shown.', {
				exact: true,
			} )
			.check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Pilar Chen is on your People page.' )
		).toBeVisible();

		const saved = ( await everyone( requestUtils ) )[ 'Pilar Chen' ];
		expect( saved.labmates_photo ).toMatchObject( {
			own: true,
			checked: true,
			reason: '',
		} );
		const media = await requestUtils.rest( {
			path: `/wp/v2/media/${ saved.featured_media }`,
			params: { context: 'edit' },
		} );
		expect( media.post ).toBe( saved.id );
		const original = await (
			await page.request.get( media.source_url )
		).body();
		expect( original.includes( 'GPSLatitude' ) ).toBe( false );
		expect( original.includes( Buffer.from( 'Exif\0\0' ) ) ).toBe( false );
		expect(
			fs.readFileSync( made.gps ).includes( Buffer.from( 'Exif\0\0' ) )
		).toBe( true );
		const html = await visit( '/people/' );
		expect( html ).toMatch(
			new RegExp( `data-labmates-photo="${ saved.featured_media }"` )
		);
	} );

	test( 'a picture chosen from the library is said to be a library picture', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Mirembe Nakato' ).click();
		const dialog = form( page );
		await dialog
			.getByRole( 'button', { name: 'Choose from your library' } )
			.click();
		const library = page.locator( '.media-modal' );
		await library.getByRole( 'tab', { name: 'Media Library' } ).click();
		await library.locator( `li[data-id="${ made.library }"]` ).click();
		await library
			.getByRole( 'button', { name: 'Select', exact: true } )
			.click();
		// One true sentence (SPEC §13.6), and not the failure line.
		await expect(
			dialog.getByText(
				'This picture from your library stays exactly as it is and was not looked in for where it was taken; to have that removed, upload the file here instead.'
			)
		).toBeVisible();
		await expect(
			dialog.locator( '.labmates-form__photo-notes .labmates-form__note' )
		).toHaveCount( 1 );
		await expect(
			dialog.getByText(
				'We could not check this file for location data.'
			)
		).toHaveCount( 0 );
		await shoot( page, 'library-picture' );
		await dialog
			.getByLabel( 'They agreed to this photo being shown.', {
				exact: true,
			} )
			.check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Mirembe Nakato is on your People page.' )
		).toBeVisible();

		const saved = await person(
			requestUtils,
			made.people[ 'Mirembe Nakato' ]
		);
		expect( saved.featured_media ).toBe( made.library );
		expect( saved.labmates_photo ).toMatchObject( {
			own: false,
			checked: false,
			reason: 'not_own',
		} );
		const media = await requestUtils.rest( {
			path: `/wp/v2/media/${ made.library }`,
			params: { context: 'edit' },
		} );
		expect( media.post ).toBe( null );
		expect( await visit( '/people/' ) ).toContain(
			`data-labmates-photo="${ made.library }"`
		);

		await tool( canvas, 'Edit Mirembe Nakato' ).click();
		await expect(
			form( page ).getByText(
				'This picture from your library stays exactly as it is'
			)
		).toBeVisible();
	} );

	test( 'drag within a section and across sections', async ( { page } ) => {
		// Tall enough that both ends of each drag are on screen; the canvas
		// scrolls at its edges, but a test should not depend on timing.
		await page.setViewportSize( { width: 1300, height: 2400 } );
		const canvas = await openEditor( page, made.page );
		const at = async ( id ) =>
			canvas.locator( `[data-labmates-id="${ id }"]` ).boundingBox();
		const drag = async ( from, to ) => {
			await page.mouse.move( from.x, from.y );
			await page.mouse.down();
			await page.mouse.move( from.x + 10, from.y + 10, { steps: 3 } );
			await page.mouse.move( to.x, to.y, { steps: 10 } );
			await page.mouse.up();
		};
		const jasper = await at( made.people[ 'Jasper Quillfeather' ] );
		const tavita = await at( made.people[ 'Tavita Faleolo' ] );
		await drag(
			{
				x: jasper.x + jasper.width / 2,
				y: jasper.y + jasper.height - 20,
			},
			{ x: tavita.x + 10, y: tavita.y + tavita.height - 20 }
		);
		await expect(
			notice(
				page,
				'Moved Jasper Quillfeather within Graduate Students.'
			)
		).toBeVisible();
		await expect
			.poll(
				async () =>
					rosterOf( await visit( '/people/' ) )[ 'graduate-students' ]
			)
			.toEqual( [
				'Jasper Quillfeather',
				'Tavita Faleolo',
				'Noor El-Hadary',
			] );

		await canvas
			.locator( '[data-labmates-group="visiting-scholars"]' )
			.evaluate( ( el ) => el.scrollIntoView( { block: 'center' } ) );
		const noor = await at( made.people[ 'Noor El-Hadary' ] );
		const visiting = await canvas
			.locator( '[data-labmates-group="visiting-scholars"] ul' )
			.boundingBox();
		await drag(
			{ x: noor.x + noor.width / 2, y: noor.y + noor.height - 20 },
			{ x: visiting.x + 20, y: visiting.y + visiting.height / 2 }
		);
		await expect(
			notice( page, 'Moved Noor El-Hadary to Visiting Scholars.' )
		).toBeVisible();
		const roster = rosterOf( await visit( '/people/' ) );
		expect( roster[ 'visiting-scholars' ] ).toEqual( [ 'Noor El-Hadary' ] );
		expect( roster[ 'graduate-students' ] ).toEqual( [
			'Jasper Quillfeather',
			'Tavita Faleolo',
		] );
		expect( await pageIsDirty( page ) ).toBe( false );
	} );

	test( 'move by keyboard only, and undo', async ( { page } ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Noor El-Hadary' ).focus();
		await page.keyboard.press( 'Tab' );
		await expect( tool( canvas, 'Move Noor El-Hadary' ) ).toBeFocused();
		await page.keyboard.press( 'Enter' );
		await expect(
			page.getByRole( 'menuitem', { name: 'Move earlier' } )
		).toBeFocused();
		await page.keyboard.press( 'Enter' );
		await expect(
			notice( page, 'Moved Noor El-Hadary within Graduate Students.' )
		).toBeVisible();
		await expect( tool( canvas, 'Move Noor El-Hadary' ) ).toBeFocused();
		expect(
			rosterOf( await visit( '/people/' ) )[ 'graduate-students' ]
		).toEqual( [
			'Noor El-Hadary',
			'Tavita Faleolo',
			'Jasper Quillfeather',
		] );

		await page.keyboard.press( 'Enter' );
		for ( let i = 0; i < 8; i++ ) {
			const focused = await page.locator( ':focus' ).textContent();
			if ( focused.includes( 'Postdoctoral Researchers' ) ) {
				break;
			}
			await page.keyboard.press( 'ArrowDown' );
		}
		await page.keyboard.press( 'Enter' );
		await expect(
			notice( page, 'Moved Noor El-Hadary to Postdoctoral Researchers.' )
		).toBeVisible();
		await expect( tool( canvas, 'Move Noor El-Hadary' ) ).toBeFocused();
		expect(
			rosterOf( await visit( '/people/' ) )[ 'postdoctoral-researchers' ]
		).toEqual( [ 'Mirembe Nakato', 'Noor El-Hadary' ] );

		await notice(
			page,
			'Moved Noor El-Hadary to Postdoctoral Researchers.'
		)
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect
			.poll(
				async () =>
					rosterOf( await visit( '/people/' ) )[ 'graduate-students' ]
			)
			.toEqual( [
				'Noor El-Hadary',
				'Tavita Faleolo',
				'Jasper Quillfeather',
			] );
	} );

	test( 'move to alumni, undo, and bring back', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Move Tavita Faleolo to alumni' ).click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Where did Tavita go?',
		} );
		await expect(
			dialog.getByLabel( 'Year they left', { exact: true } )
		).toHaveValue( String( new Date().getFullYear() ) );
		await expect(
			dialog.getByLabel( 'Listed as', { exact: true } )
		).toHaveValue( 'PhD candidate' );
		// "now" stands before the box, as the page prints it.
		await expect(
			dialog.locator( '.labmates-form__now-label' )
		).toHaveText( 'now' );
		await dialog
			.getByLabel( 'Where they went', { exact: true } )
			.fill( 'Assistant Professor, Example University' );
		await dialog
			.getByLabel( 'Listed as', { exact: true } )
			.fill( 'PhD 2026' );
		await shoot( page, 'alumni-dialog' );
		await dialog.getByRole( 'button', { name: 'Move to alumni' } ).click();
		await expect(
			notice( page, 'Tavita Faleolo is now in Alumni.' )
		).toBeVisible();
		let roster = rosterOf( await visit( '/people/' ) );
		expect( roster.alumni ).toContain( 'Tavita Faleolo' );
		expect( roster[ 'graduate-students' ] ).not.toContain(
			'Tavita Faleolo'
		);

		await notice( page, 'Tavita Faleolo is now in Alumni.' )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect
			.poll(
				async () =>
					rosterOf( await visit( '/people/' ) )[ 'graduate-students' ]
			)
			.toContain( 'Tavita Faleolo' );
		const back = (
			await person( requestUtils, made.people[ 'Tavita Faleolo' ] )
		).meta;
		expect( back ).toMatchObject( {
			labmates_status: 'current',
			labmates_role: 'PhD candidate',
			labmates_now_at: '',
			labmates_year_left: 0,
		} );

		await tool( canvas, 'Bring back Lucia Fenwick' ).click();
		await expect(
			notice( page, 'Lucia Fenwick was brought back.' )
		).toBeVisible();
		roster = rosterOf( await visit( '/people/' ) );
		expect( roster[ 'graduate-students' ] ).toContain( 'Lucia Fenwick' );
		expect( roster.alumni || [] ).not.toContain( 'Lucia Fenwick' );
	} );

	test( 'remove, and undo', async ( { page, requestUtils } ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Jasper Quillfeather' ).click();
		await form( page )
			.getByRole( 'button', { name: 'Remove Jasper…' } )
			.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Remove Jasper Quillfeather',
		} );
		await expect(
			dialog.getByText(
				'If they asked to be taken off, use Delete for good.'
			)
		).toBeVisible();
		await dialog
			.getByRole( 'button', { name: 'Remove', exact: true } )
			.click();
		await expect(
			notice( page, 'Jasper Quillfeather was removed.' )
		).toBeVisible();
		expect( await visit( '/people/' ) ).not.toContain(
			'Jasper Quillfeather'
		);
		expect(
			(
				await person(
					requestUtils,
					made.people[ 'Jasper Quillfeather' ]
				)
			).status
		).toBe( 'trash' );
		await expect(
			canvas.getByRole( 'button', {
				name: 'Add a person to Graduate Students',
			} )
		).toBeFocused();

		await notice( page, 'Jasper Quillfeather was removed.' )
			.getByRole( 'button', { name: 'Undo' } )
			.click();
		await expect
			.poll(
				async () =>
					rosterOf( await visit( '/people/' ) )[ 'graduate-students' ]
			)
			.toContain( 'Jasper Quillfeather' );
		expect(
			(
				await person(
					requestUtils,
					made.people[ 'Jasper Quillfeather' ]
				)
			).status
		).toBe( 'publish' );
	} );

	/**
	 * Gives someone a photo uploaded for them, as the form would.
	 *
	 * @param {Object} requestUtils WordPress's request helpers.
	 * @param {number} id           The person.
	 * @return {Promise<number>} The photo.
	 */
	async function ownPhoto( requestUtils, id ) {
		// Uploaded for them, as the form uploads it: the server marks it theirs.
		const media = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/media',
			multipart: {
				file: fs.createReadStream(
					path.join( process.cwd(), made.gps )
				),
				post: String( id ),
			},
		} );
		await requestUtils.rest( {
			path: `/wp/v2/labmates_person/${ id }`,
			method: 'POST',
			data: {
				featured_media: media.id,
				labmates_agreement: { listed: true, how: 'email', photo: true },
			},
		} );
		return media.id;
	}

	test( 'delete for good, with the photo', async ( {
		page,
		requestUtils,
	} ) => {
		const id = made.people[ 'Tavita Faleolo' ];
		const photo = await ownPhoto( requestUtils, id );
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Tavita Faleolo' ).click();
		await form( page )
			.getByRole( 'button', { name: 'Remove Tavita…' } )
			.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Remove Tavita Faleolo',
		} );
		await expect(
			dialog.getByLabel( 'Delete their photo too', { exact: true } )
		).toBeChecked();
		await shoot( page, 'remove-dialog-photo-goes' );
		await dialog.getByRole( 'button', { name: 'Delete for good' } ).click();
		const said = notice( page, 'Tavita Faleolo was deleted.' );
		await expect( said ).toBeVisible();
		await expect(
			said.getByRole( 'button', { name: 'Undo' } )
		).toHaveCount( 0 );
		expect( await visit( '/people/' ) ).not.toContain( 'Tavita Faleolo' );
		const gone = await page.request.get(
			`/wp-json/wp/v2/media/${ photo }`
		);
		expect( [ 401, 404 ] ).toContain( gone.status() );
		const left = await requestUtils.rest( {
			path: '/wp/v2/media',
			params: { include: photo, context: 'edit' },
		} );
		expect( left ).toEqual( [] );
	} );

	test( 'delete for good, with a photo also on another page: kept, and named', async ( {
		page,
		requestUtils,
	} ) => {
		const id = made.people[ 'Noor El-Hadary' ];
		const photo = await ownPhoto( requestUtils, id );
		await requestUtils.rest( {
			path: `/wp/v2/pages/${ made.about }`,
			method: 'POST',
			data: {
				content: `<!-- wp:image {"id":${ photo }} --><figure class="wp-block-image"><img src="x.jpg" class="wp-image-${ photo }"/></figure><!-- /wp:image -->`,
			},
		} );
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Noor El-Hadary' ).click();
		await form( page )
			.getByRole( 'button', { name: 'Remove Noor…' } )
			.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Remove Noor El-Hadary',
		} );
		await expect(
			dialog.getByText(
				'Their photo is also on About the lab.  It will be kept.  If they asked for it to go, take it off that page too.'
			)
		).toBeVisible();
		await expect(
			dialog.getByLabel( 'Delete their photo too', { exact: true } )
		).toHaveCount( 0 );
		await shoot( page, 'remove-dialog-photo-kept' );
		await dialog.getByRole( 'button', { name: 'Delete for good' } ).click();
		await expect(
			notice(
				page,
				'Noor El-Hadary was deleted.  Their photo is still on “About the lab”.'
			)
		).toBeVisible();
		expect( await visit( '/people/' ) ).not.toContain( 'Noor El-Hadary' );
		const kept = await requestUtils.rest( {
			path: `/wp/v2/media/${ photo }`,
			params: { context: 'edit' },
		} );
		expect( kept.id ).toBe( photo );
	} );

	test( 'sections: rename, reorder, add, and a full one cannot be removed', async ( {
		page,
		requestUtils,
	} ) => {
		await openEditor( page, made.page );
		await blockSettings( page );
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		await sidebar
			.getByRole( 'button', { name: 'Sections', exact: true } )
			.click();
		const row = ( name ) =>
			sidebar.getByRole( 'group', { name, exact: true } );

		await row( 'Visiting Scholars' )
			.getByLabel( 'Name of Visiting Scholars', { exact: true } )
			.fill( 'Visiting Researchers' );
		await row( 'Visiting Scholars' )
			.getByLabel( 'Name of Visiting Scholars', { exact: true } )
			.press( 'Enter' );
		await expect( row( 'Visiting Researchers' ) ).toBeVisible();

		await expect(
			row( 'Graduate Students' ).getByRole( 'button', {
				name: 'Remove Graduate Students',
			} )
		).toBeDisabled();
		// Four: the count is the server's, and includes Lucia, an alumna who
		// was a graduate student.  It is the button's description, announced
		// with it, and its tooltip; not a line in the list.
		const full = row( 'Graduate Students' ).getByRole( 'button', {
			name: 'Remove Graduate Students',
		} );
		const reason =
			'Move its 4 people first, including any you removed in the last 30 days.';
		await expect( full ).toHaveAccessibleDescription( reason );
		await full.hover();
		await expect( page.getByRole( 'tooltip' ) ).toHaveText( reason );

		await row( 'Staff' )
			.getByRole( 'button', { name: 'Move Staff up' } )
			.click();
		await expect(
			row( 'Staff' ).getByRole( 'button', { name: 'Move Staff up' } )
		).toBeEnabled();
		await row( 'Staff' )
			.getByRole( 'button', { name: 'Move Staff up' } )
			.click();
		await row( 'Staff' )
			.getByLabel( 'Layout of Staff', { exact: true } )
			.selectOption( 'list' );

		await sidebar
			.getByLabel( 'New section', { exact: true } )
			.fill( 'Lab Alumni Network' );
		await sidebar.getByRole( 'button', { name: 'Add a section' } ).click();
		await expect( row( 'Lab Alumni Network' ) ).toBeVisible();
		await sidebar.scrollIntoViewIfNeeded();
		await shoot( page, 'sections-panel' );
		await blockSettings( page );
		await sidebar
			.getByRole( 'button', { name: 'Sections', exact: true } )
			.evaluate(
				( b ) =>
					b.getAttribute( 'aria-expanded' ) === 'false' && b.click()
			);
		await row( 'Lab Alumni Network' )
			.getByRole( 'button', { name: 'Remove Lab Alumni Network' } )
			.click();
		await expect( row( 'Lab Alumni Network' ) ).toHaveCount( 0 );

		const sections = await requestUtils.rest( {
			path: '/wp/v2/labmates_section',
			params: { context: 'edit', per_page: 100 },
		} );
		const byOrder = [ ...sections ]
			.sort( ( a, b ) => a.meta.labmates_order - b.meta.labmates_order )
			.map( ( s ) => s.name );
		expect( byOrder ).toEqual( [
			'Principal Investigator',
			'Postdoctoral Researchers',
			'Staff',
			'Graduate Students',
			'Undergraduates',
			'Visiting Researchers',
		] );
		const html = await visit( '/people/' );
		expect( Object.keys( rosterOf( html ) ) ).toEqual( [
			'principal-investigator',
			'postdoctoral-researchers',
			'staff',
			'graduate-students',
			'alumni',
		] );
		expect( html ).toMatch(
			/data-labmates-group="staff"[\s\S]*?is-layout-list/
		);
	} );

	test( 'the removal page: nudged, picked, and on the page and in the copy', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await canvas
			.getByRole( 'button', {
				name: 'Choose where someone can ask to be removed →',
			} )
			.click();
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		const picker = sidebar.getByRole( 'combobox', { name: 'Page' } );
		await expect( picker ).toBeFocused();
		await picker.fill( 'Contact' );
		await page.getByRole( 'option', { name: 'Contact' } ).click();
		await expect(
			canvas.getByRole( 'button', {
				name: 'Choose where someone can ask to be removed →',
			} )
		).toHaveCount( 0 );
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await page.waitForFunction( () => {
			const editor = window.wp.data.select( 'core/editor' );
			return ! editor.isSavingPost() && ! editor.isEditedPostDirty();
		} );

		const html = await visit( '/people/' );
		expect( html ).toMatch(
			/<p class="labmates-removal">To be removed from this page, <a href="[^"]*contact-example\/">ask here<\/a>\.<\/p>/
		);
		const stored = await requestUtils.rest( {
			path: `/wp/v2/pages/${ made.page }`,
			params: { context: 'edit' },
		} );
		expect( stored.content.raw ).toMatch(
			/data-labmates-copy="1"[\s\S]*labmates-removal[\s\S]*ask here/
		);
	} );

	test( 'someone already listed before the plugin: shown, dragging works, editing asks for the tick', async ( {
		page,
		requestUtils,
	} ) => {
		// The second kind of record: on the page, and never called an agreement.
		expect( rosterOf( await visit( '/people/' ) ).staff ).toContain(
			'Chen Yaxley'
		);
		expect(
			( await person( requestUtils, made.people[ 'Chen Yaxley' ] ) )
				.labmates_agreement
		).toMatchObject( { listed: false, carried: true } );
		await page.setViewportSize( { width: 1300, height: 2400 } );
		const canvas = await openEditor( page, made.page );
		const chen = await canvas
			.locator( `[data-labmates-id="${ made.people[ 'Chen Yaxley' ] }"]` )
			.boundingBox();
		const jasper = await canvas
			.locator(
				`[data-labmates-id="${ made.people[ 'Jasper Quillfeather' ] }"]`
			)
			.boundingBox();
		// A real drag, not the menu: a move never asks for the tick.
		await page.mouse.move( chen.x + 20, chen.y + chen.height / 2 );
		await page.mouse.down();
		await page.mouse.move( chen.x + 40, chen.y + chen.height / 2 + 10, {
			steps: 3,
		} );
		await page.mouse.move(
			jasper.x + jasper.width - 10,
			jasper.y + jasper.height / 2,
			{ steps: 10 }
		);
		await page.mouse.up();
		await page.setViewportSize( { width: 1300, height: 900 } );
		await expect(
			notice( page, 'Moved Chen Yaxley to Graduate Students.' )
		).toBeVisible();
		expect(
			rosterOf( await visit( '/people/' ) )[ 'graduate-students' ]
		).toContain( 'Chen Yaxley' );

		await tool( canvas, 'Edit Chen Yaxley' ).click();
		const dialog = form( page );
		await expect(
			dialog.getByText(
				'Nobody has recorded that Chen Yaxley agreed to be listed.'
			)
		).toBeVisible();
		await dialog
			.getByLabel( 'Role', { exact: true } )
			.fill( 'Research technician' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			dialog.getByText( 'Tick this once they have agreed' )
		).toBeVisible();
		expect( await visit( '/people/' ) ).not.toContain(
			'Research technician'
		);
		await dialog
			.getByLabel( 'They agreed to be listed here.', { exact: true } )
			.check();
		await dialog.getByLabel( 'In writing', { exact: true } ).check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Chen Yaxley is on your People page.' )
		).toBeVisible();
		expect( await visit( '/people/' ) ).toContain( 'Research technician' );
		expect(
			( await person( requestUtils, made.people[ 'Chen Yaxley' ] ) )
				.labmates_agreement
		).toMatchObject( { listed: true, how: 'writing' } );
	} );

	test( 'closing the form with typed changes asks once', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Tavita Faleolo' ).click();
		const dialog = form( page );
		await dialog
			.getByLabel( 'Role', { exact: true } )
			.fill( 'Changed my mind' );
		await page.keyboard.press( 'Escape' );
		const ask = page.getByRole( 'dialog', {
			name: 'Discard what you typed?',
		} );
		await expect( ask ).toBeVisible();
		await ask.getByRole( 'button', { name: 'Keep editing' } ).click();
		await expect(
			dialog.getByLabel( 'Role', { exact: true } )
		).toHaveValue( 'Changed my mind' );
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
		await ask.getByRole( 'button', { name: 'Discard' } ).click();
		await expect( dialog ).toHaveCount( 0 );
		await expect( tool( canvas, 'Edit Tavita Faleolo' ) ).toBeFocused();
		expect(
			( await person( requestUtils, made.people[ 'Tavita Faleolo' ] ) )
				.meta.labmates_role
		).toBe( 'PhD candidate' );
	} );

	test( 'saving a person never makes the page look unsaved', async ( {
		page,
	} ) => {
		const canvas = await openEditor( page, made.page );
		expect( await pageIsDirty( page ) ).toBe( false );
		await tool( canvas, 'Edit Tavita Faleolo' ).click();
		await form( page )
			.getByLabel( 'Role', { exact: true } )
			.fill( 'PhD candidate, fifth year' );
		await form( page )
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Tavita Faleolo is on your People page.' )
		).toBeVisible();
		await expect(
			canvas.getByText( 'PhD candidate, fifth year' )
		).toBeVisible();
		expect( await pageIsDirty( page ) ).toBe( false );
		expect(
			await page.evaluate(
				() =>
					window.wp.data
						.select( 'core' )
						.__experimentalGetDirtyEntityRecords().length
			)
		).toBe( 0 );
		await expect(
			page.getByRole( 'button', { name: 'Save', exact: true } )
		).toBeDisabled();
	} );
} );

test.describe( 'An empty roster', () => {
	test( 'says where to start, and the first person goes in', async ( {
		page,
	} ) => {
		const made = lab( true );
		await openEditor( page, made.page, '[data-labmates-first]' );
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await expect(
			canvas.getByText( 'Your people page starts here.' )
		).toBeVisible();
		await shoot( page, 'empty-roster' );
		await canvas
			.getByRole( 'button', { name: 'Add your first person' } )
			.click();
		const dialog = form( page );
		await dialog
			.getByLabel( 'Name', { exact: true } )
			.fill( 'Solveig Marrow' );
		await dialog
			.getByLabel( 'They agreed to be listed here.', { exact: true } )
			.check();
		await dialog.getByLabel( 'In person', { exact: true } ).check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Solveig Marrow is on your People page.' )
		).toBeVisible();
		expect(
			rosterOf( await visit( '/people/' ) )[ 'principal-investigator' ]
		).toEqual( [ 'Solveig Marrow' ] );
	} );
} );

test.describe( 'The public page', () => {
	test( 'has no script of ours', async () => {
		lab();
		const html = await visit( '/people/' );
		expect( html ).toContain( 'wp-block-labmates-roster' );
		expect( html ).not.toMatch( /<script[^>]*labmates/ );
		expect( html ).not.toContain( 'build/roster/index.js' );
		expect( html ).not.toContain( 'build/roster/index.css' );
	} );
} );

test.describe( 'Accessibility of the editing interface', () => {
	/**
	 * Runs axe on our own interface only: what is inside the containers
	 * given, so nothing of ours can be filtered away by how it is named.
	 * Every finding, ours or not, is kept in the JSON.
	 *
	 * @param {import('@playwright/test').Page} page    The browser page.
	 * @param {string}                          name    File name for the results.
	 * @param {Array}                           include Selectors (frame selectors for the canvas).
	 * @return {Promise<Array>} Violations, by rule and node.
	 */
	async function axe( page, name, include ) {
		let builder = new AxeBuilder( { page } ).withTags( [
			'wcag2a',
			'wcag2aa',
			'wcag21a',
			'wcag21aa',
			'wcag22aa',
		] );
		for ( const selector of include ) {
			builder = builder.include( selector );
		}
		const results = await builder.analyze();
		fs.mkdirSync( SHOTS, { recursive: true } );
		fs.writeFileSync(
			path.join( SHOTS, `axe-${ name }.json` ),
			JSON.stringify(
				{
					checked: results.passes.length,
					violations: results.violations,
				},
				null,
				'\t'
			)
		);
		expect( results.passes.length ).toBeGreaterThan( 0 );
		return results.violations.map( ( v ) => ( {
			id: v.id,
			nodes: v.nodes.map( ( n ) => n.target.flat().join( ' ' ) ),
		} ) );
	}

	const ROSTER = [
		[ 'iframe[name="editor-canvas"]', '.wp-block-labmates-roster' ],
	];

	test( 'axe finds nothing in the roster, the form, the sections panel or the remove dialog', async ( {
		page,
	} ) => {
		const made = lab();
		const canvas = await openEditor( page, made.page );
		await canvas
			.locator(
				`[data-labmates-id="${ made.people[ 'Tavita Faleolo' ] }"]`
			)
			.hover();
		await expect(
			tool( canvas, 'Move Tavita Faleolo to alumni' )
		).toBeVisible();
		expect( await axe( page, 'roster', ROSTER ) ).toEqual( [] );

		await canvas
			.getByRole( 'button', { name: 'Add a person to Staff' } )
			.click();
		const dialog = form( page );
		expect( await axe( page, 'form-empty', [ '.labmates-form' ] ) ).toEqual(
			[]
		);
		await dialog.getByLabel( 'Name', { exact: true } ).fill( 'Ada Axe' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		const box = dialog.getByLabel( 'They agreed to be listed here.', {
			exact: true,
		} );
		await expect( box ).toBeFocused();
		await expect( box ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( box ).toHaveAccessibleDescription(
			/Tick this once they have agreed/
		);
		expect(
			await axe( page, 'form-refusing', [ '.labmates-form' ] )
		).toEqual( [] );
		await box.check();
		await expect( box ).not.toHaveAttribute( 'aria-invalid', 'true' );
		await expect( box ).toBeFocused();
		await dialog.getByLabel( 'By email', { exact: true } ).check();
		await dialog.getByRole( 'button', { name: 'More about them' } ).click();
		expect(
			await axe( page, 'form-filled', [ '.labmates-form' ] )
		).toEqual( [] );
		await dialog.getByRole( 'button', { name: 'Cancel' } ).click();
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Discard' } )
			.click();

		await blockSettings( page );
		const sidebar = page.getByRole( 'region', { name: 'Editor settings' } );
		await sidebar
			.getByRole( 'button', { name: 'Sections', exact: true } )
			.click();
		expect(
			await axe( page, 'sections-panel', [ '.labmates-sections' ] )
		).toEqual( [] );

		await tool( canvas, 'Edit Tavita Faleolo' ).click();
		await form( page )
			.getByRole( 'button', { name: 'Remove Tavita…' } )
			.click();
		await expect(
			page.getByRole( 'dialog', { name: 'Remove Tavita Faleolo' } )
		).toBeVisible();
		expect(
			await axe( page, 'remove-dialog', [ '.labmates-remove' ] )
		).toEqual( [] );
	} );
} );

test.describe( 'Other editors and themes', () => {
	test( 'the site editor, and a classic theme', async ( { page } ) => {
		const made = lab();
		await page.goto(
			`/wp-admin/site-editor.php?p=%2Fpage%2F${ made.page }&canvas=edit`
		);
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await expect( tool( canvas, 'Edit Tavita Faleolo' ) ).toBeAttached( {
			timeout: 30000,
		} );
		// Every welcome guide the site editor may open, off, then load again.
		await page.evaluate( () => {
			const prefs = window.wp.data.dispatch( 'core/preferences' );
			for ( const key of [
				'welcomeGuide',
				'welcomeGuideStyles',
				'welcomeGuidePage',
				'welcomeGuideTemplate',
			] ) {
				prefs.set( 'core/edit-site', key, false );
			}
		} );
		await page.reload();
		await expect( tool( canvas, 'Edit Tavita Faleolo' ) ).toBeAttached( {
			timeout: 30000,
		} );
		await tool( canvas, 'Edit Tavita Faleolo' ).click( { timeout: 8000 } );
		await expect(
			form( page ).getByRole( 'heading', { name: 'Tavita Faleolo' } )
		).toBeVisible();
		await page.screenshot( {
			path: path.join( SHOTS, 'site-editor-form-1300.png' ),
		} );

		wp( 'theme', 'activate', 'astra' );
		try {
			const astra = await openEditor( page, made.page );
			await expect( tool( astra, 'Edit Noor El-Hadary' ) ).toBeAttached();
			await astra
				.getByRole( 'button', {
					name: 'Add a person to Graduate Students',
				} )
				.click();
			await expect(
				form( page ).getByRole( 'heading', { name: 'Add a person' } )
			).toBeVisible();
			await page.screenshot( {
				path: path.join( SHOTS, 'astra-form-1300.png' ),
			} );
		} finally {
			wp( 'theme', 'activate', 'twentytwentyfive' );
		}
	} );
} );
