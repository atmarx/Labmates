/**
 * Stage 4c: finding what is held about someone (SPEC §9).  Someone in the
 * bin is found by name from the People list, their file is downloaded and
 * read, and they are deleted for good from there; WordPress's own Tools
 * screens say to look by name.  Screenshots go to artifacts/stage-4c/.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { lab, wp } = require( './editing-helpers' );

const SHOTS = path.join( process.cwd(), 'artifacts/stage-4c' );

test.describe( 'What is held about someone', () => {
	test( 'someone in the bin: found by name, their file read, deleted for good', async ( {
		page,
		requestUtils,
	} ) => {
		fs.mkdirSync( SHOTS, { recursive: true } );
		const made = lab();
		const id = made.people[ 'Tavita Faleolo' ];
		await requestUtils.rest( {
			path: `/wp/v2/labmates_person/${ id }`,
			method: 'POST',
			data: {
				meta: {
					labmates_email: 'tavita@example.org',
					labmates_pronouns: 'she/her',
				},
			},
		} );
		await requestUtils.rest( {
			path: `/wp/v2/labmates_person/${ id }`,
			method: 'DELETE',
		} );

		await page.goto(
			'/wp-admin/edit.php?post_type=labmates_person&s=Tavita'
		);
		const row = page.locator( `#post-${ id }` );
		await expect( row ).toContainText( 'Tavita Faleolo' );
		await expect( row ).toContainText( 'In the bin (30 days left)' );
		await row.hover();
		await page.screenshot( {
			path: path.join( SHOTS, 'search-finds-the-bin.png' ),
		} );

		const downloading = page.waitForEvent( 'download' );
		await row
			.getByRole( 'button', { name: 'Download what is held about them' } )
			.click();
		const download = await downloading;
		expect( download.suggestedFilename() ).toMatch(
			/^tavita-faleolo-\d{4}-\d{2}-\d{2}\.txt$/
		);
		const text = fs.readFileSync( await download.path(), 'utf8' );
		fs.writeFileSync( path.join( SHOTS, 'downloaded.txt' ), text );
		expect( text ).toContain( 'What this site holds about Tavita Faleolo' );
		expect( text.split( '\n' ).slice( 0, 4 ).join( '\n' ) ).toContain(
			'Send this only to the person it is about, at an address you already know is theirs.'
		);
		expect( text ).toContain( 'Email address: tavita@example.org' );
		expect( text ).toContain(
			'Email shown on the page: no, not shown on the page'
		);
		expect( text ).toContain( 'Pronouns: she/her' );
		expect( text ).toContain(
			'Where they stand: In the bin (30 days left)'
		);
		expect( text ).toContain(
			'Agreement to be listed: They agreed to be listed, by email.'
		);
		expect( text ).not.toContain( 'labmates_' );
		await expect(
			page.getByRole( 'status' ).filter( {
				hasText:
					'What is held about Tavita Faleolo is downloaded.  Send this only to the person it is about, at an address you already know is theirs.',
			} )
		).toBeVisible();
		// The file's text, as a page, for the record.
		const shot = await page.context().newPage();
		await shot.setContent(
			`<pre style="font:14px/1.5 monospace;padding:16px;white-space:pre-wrap">${ text
				.replace( /&/g, '&amp;' )
				.replace( /</g, '&lt;' ) }</pre>`
		);
		await shot.screenshot( {
			path: path.join( SHOTS, 'downloaded-file.png' ),
			fullPage: true,
		} );
		await shot.close();

		await row.hover();
		await row.getByRole( 'button', { name: 'Delete for good' } ).click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Delete Tavita Faleolo for good',
		} );
		await expect( dialog ).toBeVisible();
		await expect(
			dialog.getByRole( 'heading', { name: 'Remove from the page' } )
		).toHaveCount( 0 );
		await dialog.getByRole( 'button', { name: 'Delete for good' } ).click();
		await expect(
			page.getByRole( 'status' ).filter( {
				hasText: 'Tavita Faleolo was deleted.',
			} )
		).toBeVisible();
		await expect( row ).toHaveCount( 0 );
		expect(
			wp( 'eval', `echo get_post( ${ id } ) ? 'held' : 'gone';` )
		).toContain( 'gone' );
	} );

	test( "WordPress's Tools screens say to look by name", async ( {
		page,
	} ) => {
		fs.mkdirSync( SHOTS, { recursive: true } );
		for ( const screen of [ 'export', 'erase' ] ) {
			await page.goto( `/wp-admin/${ screen }-personal-data.php` );
			const line = page.locator( '.notice' ).filter( {
				hasText:
					'People listed by Labmates often have no email address stored.  To find someone by name, use People.',
			} );
			await expect( line ).toBeVisible();
			await expect(
				line.getByRole( 'link', { name: 'People' } )
			).toHaveAttribute(
				'href',
				/edit\.php\?post_type=labmates_person$/
			);
			await page.screenshot( {
				path: path.join( SHOTS, `tools-${ screen }-notice.png` ),
			} );
		}
	} );
} );
