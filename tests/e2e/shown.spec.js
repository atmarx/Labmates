/**
 * Stage 2d: the drawing decides who is shown (SPEC §6.20), and whose a photo
 * is we write down ourselves (§6.21).  Each is checked on the public page as
 * a visitor gets it.  Screenshots go to artifacts/stage-2d/.
 */
const fs = require( 'fs' );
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
	form,
} = require( './editing-helpers' );

test.use( { viewport: { width: 1300, height: 900 } } );

test.describe( 'Who is shown', () => {
	let made;

	test.beforeEach( () => {
		made = lab();
	} );

	test( 'someone published by another door is waiting, and the tick puts them on the page', async ( {
		page,
		requestUtils,
	} ) => {
		// A command, not the form: published, with a photo, and no record.
		const id = Number(
			wp(
				'post',
				'create',
				'--post_type=labmates_person',
				'--post_status=publish',
				'--post_title=Ines Elsewhere',
				'--porcelain'
			)
		);
		wp(
			'post',
			'term',
			'set',
			String( id ),
			'labmates_section',
			'staff',
			'--by=slug'
		);
		wp(
			'post',
			'meta',
			'update',
			String( id ),
			'_thumbnail_id',
			String( made.library )
		);
		let html = await visit( '/people/' );
		expect( html ).not.toContain( 'Ines Elsewhere' );
		expect( html ).not.toContain( 'Waiting for their agreement' );
		expect( html ).not.toContain( 'data-labmates-photo-waiting' );

		const canvas = await openEditor( page, made.page );
		const card = canvas.locator( `[data-labmates-id="${ id }"]` );
		await expect( card ).toHaveAttribute( 'data-labmates-waiting', '1' );
		await expect( card ).not.toHaveAttribute( 'data-labmates-hidden', '1' );
		await expect(
			card.getByText( 'Waiting for their agreement', { exact: true } )
		).toBeVisible();
		await expect(
			card.locator( 'img[data-labmates-photo-waiting="1"]' )
		).toHaveAttribute( 'title', /nobody has recorded/ );
		await card.scrollIntoViewIfNeeded();
		await card.hover();
		await shoot( page, 'roster-waiting' );

		await tool( canvas, 'Edit Ines Elsewhere' ).click();
		const dialog = form( page );
		await expect(
			dialog.getByText(
				'Nobody has recorded that Ines Elsewhere agreed to be listed.'
			)
		).toBeVisible();
		await expect(
			dialog.getByText(
				'Not shown yet.  Tick the box below once they have agreed to this photo.'
			)
		).toBeVisible();
		const photoBox = dialog.getByLabel(
			'They agreed to this photo being shown.',
			{ exact: true }
		);
		await expect( photoBox ).not.toBeChecked();
		await shoot( page, 'form-waiting' );

		await dialog
			.getByLabel( 'They agreed to be listed here.', { exact: true } )
			.check();
		await dialog.getByLabel( 'By email', { exact: true } ).check();
		await photoBox.check();
		await expect(
			dialog.getByText( 'Not shown yet.', { exact: false } )
		).toHaveCount( 0 );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Ines Elsewhere is on your People page.' )
		).toBeVisible();
		await expect( card ).not.toHaveAttribute(
			'data-labmates-waiting',
			'1'
		);
		html = await visit( '/people/' );
		expect( rosterOf( html ).staff ).toContain( 'Ines Elsewhere' );
		expect( html ).toContain( `data-labmates-photo="${ made.library }"` );
		expect(
			( await person( requestUtils, id ) ).labmates_agreement
		).toMatchObject( { listed: true, how: 'email', photo: true } );
	} );

	test( 'someone already listed is on the page, and asks for the tick on edit', async ( {
		page,
	} ) => {
		expect( rosterOf( await visit( '/people/' ) ).staff ).toContain(
			'Chen Yaxley'
		);
		const canvas = await openEditor( page, made.page );
		await expect(
			canvas.locator(
				`[data-labmates-id="${ made.people[ 'Chen Yaxley' ] }"]`
			)
		).not.toHaveAttribute( 'data-labmates-waiting', '1' );
		await tool( canvas, 'Edit Chen Yaxley' ).click();
		const dialog = form( page );
		await expect(
			dialog.getByText(
				'Nobody has recorded that Chen Yaxley agreed to be listed.'
			)
		).toBeVisible();
		await expect(
			dialog.getByLabel( 'They agreed to be listed here.', {
				exact: true,
			} )
		).not.toBeChecked();
		await shoot( page, 'form-carried' );
		await dialog
			.getByLabel( 'Role', { exact: true } )
			.fill( 'Research technician' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			dialog.getByText( 'Tick this once they have agreed' )
		).toBeVisible();
		const html = await visit( '/people/' );
		expect( html ).toContain( 'Chen Yaxley' );
		expect( html ).not.toContain( 'Research technician' );
	} );

	test( 'a photo uploaded in the form is marked theirs, for an existing person and a new one', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		// An existing person: uploaded with post set to them.
		await tool( canvas, 'Edit Mirembe Nakato' ).click();
		let dialog = form( page );
		await dialog
			.locator( 'input[type="file"]' )
			.setInputFiles( path.join( process.cwd(), made.gps ) );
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
			notice( page, 'Mirembe Nakato is on your People page.' )
		).toBeVisible();
		const mirembe = await person(
			requestUtils,
			made.people[ 'Mirembe Nakato' ]
		);
		expect( mirembe.labmates_photo ).toMatchObject( { own: true } );

		// A new person: started unfinished as the photo uploads, finished
		// by the save.
		await canvas
			.getByRole( 'button', { name: 'Add a person to Staff' } )
			.click();
		dialog = form( page );
		await dialog.getByLabel( 'Name', { exact: true } ).fill( 'Oskar Neu' );
		await dialog
			.locator( 'input[type="file"]' )
			.setInputFiles( path.join( process.cwd(), made.gps ) );
		await expect(
			dialog.locator( 'img.labmates-form__picture' )
		).toBeVisible();
		await dialog
			.getByLabel( 'They agreed to be listed here.', { exact: true } )
			.check();
		await dialog.getByLabel( 'In person', { exact: true } ).check();
		await dialog
			.getByLabel( 'They agreed to this photo being shown.', {
				exact: true,
			} )
			.check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Oskar Neu is on your People page.' )
		).toBeVisible();
		const oskar = await requestUtils.rest( {
			path: '/wp/v2/labmates_person',
			params: { context: 'edit', search: 'Oskar Neu' },
		} );
		expect( oskar[ 0 ].labmates_photo ).toMatchObject( { own: true } );
		const html = await visit( '/people/' );
		expect( html ).toContain(
			`data-labmates-photo="${ mirembe.featured_media }"`
		);
		expect( html ).toContain(
			`data-labmates-photo="${ oskar[ 0 ].featured_media }"`
		);
	} );

	test( 'a new person cancelled leaves nothing behind, photo or not', async ( {
		page,
	} ) => {
		const count = ( type ) =>
			Number(
				wp(
					'post',
					'list',
					`--post_type=${ type }`,
					'--post_status=any,auto-draft,trash',
					'--format=count'
				)
			);
		const people = count( 'labmates_person' );
		const media = count( 'attachment' );
		const canvas = await openEditor( page, made.page );

		// Opened and cancelled with no photo: nothing is written.
		await canvas
			.getByRole( 'button', { name: 'Add a person to Staff' } )
			.click();
		let dialog = form( page );
		await expect(
			dialog.getByText(
				'Notes stored inside the file are removed, including where it was taken and any photographer’s credit.'
			)
		).toBeVisible();
		await dialog
			.getByRole( 'button', { name: 'Cancel', exact: true } )
			.click();
		await expect( dialog ).toBeHidden();
		expect( count( 'labmates_person' ) ).toBe( people );

		// A photo uploaded, then cancelled: the person and the picture go.
		await canvas
			.getByRole( 'button', { name: 'Add a person to Staff' } )
			.click();
		dialog = form( page );
		await dialog.getByLabel( 'Name', { exact: true } ).fill( 'Pia Gone' );
		await dialog
			.locator( 'input[type="file"]' )
			.setInputFiles( path.join( process.cwd(), made.gps ) );
		await expect(
			dialog.locator( 'img.labmates-form__picture' )
		).toBeVisible();
		expect( count( 'labmates_person' ) ).toBe( people + 1 );
		expect( count( 'attachment' ) ).toBe( media + 1 );
		await dialog
			.getByRole( 'button', { name: 'Cancel', exact: true } )
			.click();
		await page.getByRole( 'button', { name: 'Discard' } ).click();
		await expect( dialog ).toBeHidden();
		await expect
			.poll( () => count( 'labmates_person' ) + count( 'attachment' ) )
			.toBe( people + media );
		const html = await visit( '/people/' );
		expect( html ).not.toContain( 'Pia Gone' );
	} );

	test( 'a new person whose unfinished record went is made afresh, without the photo', async ( {
		page,
		requestUtils,
	} ) => {
		const canvas = await openEditor( page, made.page );
		await canvas
			.getByRole( 'button', { name: 'Add a person to Staff' } )
			.click();
		const dialog = form( page );
		await dialog
			.getByLabel( 'Name', { exact: true } )
			.fill( 'Quinn Again' );
		await dialog
			.locator( 'input[type="file"]' )
			.setInputFiles( path.join( process.cwd(), made.gps ) );
		await expect(
			dialog.locator( 'img.labmates-form__picture' )
		).toBeVisible();
		// Swept away behind the form's back.
		const started = wp(
			'post',
			'list',
			'--post_type=labmates_person',
			'--post_status=auto-draft',
			'--meta_key=_labmates_unfinished',
			'--field=ID'
		);
		expect( started ).toMatch( /^\d+$/ );
		wp( 'post', 'delete', started, '--force' );

		await dialog
			.getByLabel( 'They agreed to be listed here.', { exact: true } )
			.check();
		await dialog.getByLabel( 'In person', { exact: true } ).check();
		await dialog
			.getByLabel( 'They agreed to this photo being shown.', {
				exact: true,
			} )
			.check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'The photo was not kept.  Choose it again.' )
		).toBeVisible();
		await expect(
			notice( page, 'Quinn Again is on your People page.' )
		).toBeVisible();
		const quinn = await requestUtils.rest( {
			path: '/wp/v2/labmates_person',
			params: { context: 'edit', search: 'Quinn Again' },
		} );
		expect( quinn ).toHaveLength( 1 );
		expect( quinn[ 0 ].featured_media ).toBe( 0 );
		expect( quinn[ 0 ].status ).toBe( 'publish' );
	} );

	test( 'a place the editor may not read is counted, not named', async ( {
		page,
		requestUtils,
	} ) => {
		const id = made.people[ 'Noor El-Hadary' ];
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
		const image = `<!-- wp:image {"id":${ media.id }} --><figure class="wp-block-image"><img src="x.jpg" class="wp-image-${ media.id }"/></figure><!-- /wp:image -->`;
		await requestUtils.rest( {
			path: `/wp/v2/pages/${ made.about }`,
			method: 'POST',
			data: { content: image },
		} );
		await requestUtils.rest( {
			path: `/wp/v2/pages/${ made.contact }`,
			method: 'POST',
			data: { content: image },
		} );
		wp(
			'option',
			'update',
			'labmates_test_unreadable',
			String( made.contact )
		);
		try {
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
					'Their photo is also on About the lab and 1 other place.  It will be kept.  If they asked for it to go, take it off there too.'
				)
			).toBeVisible();
			await expect( dialog ).not.toContainText( 'Contact' );
			await shoot( page, 'remove-dialog-other-place' );
			await dialog
				.getByRole( 'button', { name: 'Delete for good' } )
				.click();
			await expect(
				notice(
					page,
					'Noor El-Hadary was deleted.  Their photo is still on “About the lab” and 1 other place.'
				)
			).toBeVisible();
		} finally {
			wp( 'option', 'delete', 'labmates_test_unreadable' );
		}
	} );
} );
