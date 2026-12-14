/**
 * SPEC §10, the plain copy, in a real browser against a real site.
 *
 * (a) open in the block editor and save with no change: byte-identical
 *     content, no invalid block, no unsaved-changes state on load.
 * (b) saving a person redraws the copy in the page.
 * (c) with the plugin not running, the front end shows the copy.
 * (d) with it back, the front end shows the live roster.
 * (f) a removed person is gone from the page and its revisions.
 * (e) the reader is covered by PHPUnit: tests/phpunit/test-copy.php.
 * And SPEC §11: the stylesheet loads on a page with the block, in the
 * editor, and not on a page without it.
 */
const { execFileSync } = require( 'child_process' );
const { request: playwrightRequest } = require( '@playwright/test' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PAGE =
	'<!-- wp:paragraph -->\n<p>Our group.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:labmates/roster /-->';

/**
 * Runs WP-CLI in the development environment.
 *
 * @param {...string} args WP-CLI arguments.
 * @return {string} Output.
 */
function wp( ...args ) {
	return execFileSync( 'npx', [ 'wp-env', 'run', 'cli', 'wp', ...args ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'ignore' ],
	} ).trim();
}

/**
 * The front end as an anonymous visitor sees it.
 *
 * @param {string} url Page address.
 * @return {Promise<string>} HTML.
 */
async function visit( url ) {
	const anonymous = await playwrightRequest.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	const response = await anonymous.get( url );
	expect( response.status() ).toBe( 200 );
	const html = await response.text();
	await anonymous.dispose();
	return html;
}

/**
 * Checks that a page shows the copy, not the live roster.
 *
 * @param {string} html Front-end HTML.
 */
function expectCopy( html ) {
	expect( html ).toContain( 'data-labmates-copy="1"' );
	expect( html ).toContain( 'Ada Testperson' );
	expect( html ).toContain( 'Bea Notreal' );
	expect( html ).not.toContain( '<!-- wp:labmates' );
}

/**
 * Checks that a page shows the live roster, not the copy.
 *
 * @param {string} html Front-end HTML.
 */
function expectLive( html ) {
	expect( html ).not.toContain( 'data-labmates-copy' );
	expect( html ).toContain( 'wp-block-labmates-roster' );
	expect( html ).toContain( 'Ada Testperson' );
	expect( html ).toContain( 'Bea Notreal' );
}

test.describe( 'The plain copy', () => {
	let pageId, pageLink, plainLink, ada, bea;

	test.beforeAll( async ( { requestUtils } ) => {
		wp( 'option', 'delete', 'labmates_test_switch' );
		wp( 'plugin', 'activate', 'labmates' );
		await requestUtils.deleteAllPages();
		for ( const person of await requestUtils.rest( {
			path: '/wp/v2/labmates_person',
			params: { per_page: 100, status: 'publish,draft,trash' },
		} ) ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/labmates_person/${ person.id }`,
				params: { force: true },
			} );
		}
		const sections = await requestUtils.rest( {
			path: '/wp/v2/labmates_section',
			params: { per_page: 100 },
		} );
		const section = ( slug ) =>
			sections.find( ( s ) => s.slug === slug ).id;
		const person = ( data ) =>
			requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/labmates_person',
				// Shown, so agreed (SPEC §9; the save is refused otherwise).
				data: {
					status: 'publish',
					labmates_agreement: { listed: true, how: 'email' },
					...data,
				},
			} );

		ada = await person( {
			title: 'Ada Testperson',
			excerpt: 'Studies imaginary crystals.',
			labmates_section: [ section( 'principal-investigator' ) ],
			meta: {
				labmates_role: 'Professor & group lead',
				labmates_email: 'ada@example.org',
				labmates_show_email: true,
				labmates_links: [ { url: '0000-0002-1825-0097' } ],
			},
		} );
		bea = await person( {
			title: 'Bea Notreal',
			labmates_section: [ section( 'graduate-students' ) ],
			meta: { labmates_role: 'PhD student' },
		} );
		await person( {
			title: 'Cy Formerly',
			labmates_section: [ section( 'postdoctoral-researchers' ) ],
			meta: {
				labmates_status: 'alumni',
				labmates_year_left: 2023,
				labmates_now_at: 'Imaginary Institute',
			},
		} );
		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'People', status: 'publish', content: PAGE },
		} );
		pageId = page.id;
		pageLink = page.link;
		plainLink = (
			await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: {
					title: 'About',
					status: 'publish',
					content:
						'<!-- wp:paragraph -->\n<p>No roster.</p>\n<!-- /wp:paragraph -->',
				},
			} )
		).link;
	} );

	test.afterAll( () => {
		wp( 'option', 'delete', 'labmates_test_switch' );
		wp( 'plugin', 'activate', 'labmates' );
	} );

	const raw = async ( requestUtils ) =>
		(
			await requestUtils.rest( {
				path: `/wp/v2/pages/${ pageId }`,
				params: { context: 'edit' },
			} )
		).content.raw;

	test( '(a) the editor opens and saves the page byte for byte', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const before = await raw( requestUtils );
		expect( before ).toContain( 'data-labmates-copy="1"' );

		const complaints = [];
		page.on( 'console', ( message ) => {
			if ( /block validation|invalid/i.test( message.text() ) ) {
				complaints.push( message.text() );
			}
		} );
		await admin.editPost( pageId );
		await page.waitForFunction( () =>
			window.wp?.data
				?.select( 'core/block-editor' )
				.getBlocks()
				.some( ( b ) => b.name === 'labmates/roster' )
		);

		const loaded = await page.evaluate( () => {
			const { select } = window.wp.data;
			const blocks = select( 'core/block-editor' ).getBlocks();
			return {
				valid: blocks.map( ( b ) => [ b.name, b.isValid ] ),
				dirty: select( 'core/editor' ).isEditedPostDirty(),
				edited: select( 'core/editor' ).getEditedPostContent(),
				serialized: window.wp.blocks.serialize( blocks ),
			};
		} );
		expect( loaded.valid ).toEqual( [
			[ 'core/paragraph', true ],
			[ 'labmates/roster', true ],
		] );
		expect( loaded.dirty ).toBe( false );
		expect( loaded.edited ).toBe( before );
		expect( loaded.serialized ).toBe( before );
		await expect(
			page
				.getByRole( 'region', { name: 'Editor top bar' } )
				.getByRole( 'button', { name: 'Save', exact: true } )
		).toBeDisabled();

		// Save with no change: the editor's own serialization, sent as the content.
		await page.evaluate( async () => {
			const { dispatch, select } = window.wp.data;
			const content = window.wp.blocks.serialize(
				select( 'core/block-editor' ).getBlocks()
			);
			dispatch( 'core/editor' ).editPost( { content } );
			await dispatch( 'core/editor' ).savePost();
		} );
		await expect
			.poll( () =>
				page.evaluate( () =>
					window.wp.data.select( 'core/editor' ).isSavingPost()
				)
			)
			.toBe( false );
		expect(
			await page.evaluate( () =>
				window.wp.data
					.select( 'core/editor' )
					.didPostSaveRequestSucceed()
			)
		).toBe( true );
		expect( await raw( requestUtils ) ).toBe( before );
		expect( complaints ).toEqual( [] );

		// And once more after a reload, to be sure the editor saw what is stored.
		await admin.editPost( pageId );
		await page.waitForFunction(
			() =>
				window.wp?.data?.select( 'core/block-editor' ).getBlocks()
					.length
		);
		expect(
			await page.evaluate( () =>
				window.wp.data.select( 'core/editor' ).isEditedPostDirty()
			)
		).toBe( false );
	} );

	test( '(b) saving a person redraws the copy in the page', async ( {
		requestUtils,
	} ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/labmates_person/${ bea.id }`,
			data: { meta: { labmates_role: 'Lab manager' } },
		} );
		const after = await raw( requestUtils );
		expect( after ).toContain( 'Lab manager' );
		expect( after ).not.toContain( 'PhD student' );
	} );

	test( '(c, d) without the plugin the page shows the copy; with it, the live roster', async () => {
		expectLive( await visit( pageLink ) );

		for ( const mode of [ 'unregistered', 'filtered' ] ) {
			wp( 'option', 'update', 'labmates_test_switch', mode );
			expectCopy( await visit( pageLink ) );
			wp( 'option', 'delete', 'labmates_test_switch' );
			expectLive( await visit( pageLink ) );
		}

		wp( 'plugin', 'deactivate', 'labmates' );
		expectCopy( await visit( pageLink ) );
		wp( 'plugin', 'activate', 'labmates' );
		const live = await visit( pageLink );
		expectLive( live );
		expect( live ).not.toMatch( /<script[^>]*labmates/ );
	} );

	test( '(f) a removed person is gone from the page and its revisions', async ( {
		requestUtils,
	} ) => {
		// Make revisions that would hold Ada if revisions kept copies.
		for ( const text of [ 'Draft one.', 'Draft two.' ] ) {
			const content = ( await raw( requestUtils ) ).replace(
				/<p>[^<]*<\/p>\n<!-- \/wp:paragraph -->/,
				`<p>${ text }</p>\n<!-- /wp:paragraph -->`
			);
			await requestUtils.rest( {
				method: 'POST',
				path: `/wp/v2/pages/${ pageId }`,
				data: { content },
			} );
		}
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/labmates_person/${ ada.id }`,
			params: { force: true },
		} );

		expect( await raw( requestUtils ) ).not.toContain( 'Ada Testperson' );
		const revisions = await requestUtils.rest( {
			path: `/wp/v2/pages/${ pageId }/revisions`,
			params: { context: 'edit', per_page: 100 },
		} );
		expect( revisions.length ).toBeGreaterThanOrEqual( 2 );
		for ( const revision of revisions ) {
			expect( revision.content.raw ).not.toContain( 'Ada Testperson' );
		}
		expect( await visit( pageLink ) ).not.toContain( 'Ada Testperson' );
	} );

	test( 'the stylesheet loads where the block is, and nowhere else', async ( {
		admin,
		page,
	} ) => {
		// Linked or, as WordPress does with a small block stylesheet, inlined.
		const sheet = /id=["']labmates-roster-style-(inline-)?css["']/;
		expect( await visit( pageLink ) ).toMatch( sheet );
		const plain = await visit( plainLink );
		expect( plain ).toContain( 'No roster.' );
		expect( plain ).not.toMatch( /labmates-roster-style|build\/roster/ );

		await admin.editPost( pageId );
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await expect(
			canvas
				.locator( '.wp-block-labmates-roster .labmates-section' )
				.first()
		).toBeVisible();
		await expect(
			canvas.locator(
				'#labmates-roster-style-css, #labmates-roster-style-inline-css'
			)
		).toHaveCount( 1 );
	} );
} );
