/**
 * Stage 3a: a person's own page in the four themes, the switch in the form,
 * and the dashboard's People screen (design/own-page.md §1–§3, §5).
 * Screenshots go to artifacts/stage-3a/.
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

const SHOTS = path.join( process.cwd(), 'artifacts/stage-3a' );
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const THEMES = [ 'twentytwentyfive', 'astra', 'kadence', 'generatepress' ];
// What a theme prints for our type that we could not take away: nothing.
// Astra's byline and date come from its own per-type setting and are
// emptied through Astra's own filter (includes/own-page.php).
const LEFT = {};
const BYLINE =
	'time, .entry-meta, .posted-on, .byline, .posted-by, .entry-date, .wp-block-post-date, .wp-block-post-author, .wp-block-post-author-name';
const COMMENTS =
	'#respond, .comment-respond, form.comment-form, .comments-area, .wp-block-comments, .post-navigation, .wp-block-post-navigation-link';

test.use( { viewport: { width: 1300, height: 900 } } );

/**
 * Gives Mirembe Nakato a page, a photo agreed to, links and a biography.
 *
 * @param {Object} made The lab.
 * @return {number} Her ID.
 */
function mirembe( made ) {
	const id = made.people[ 'Mirembe Nakato' ];
	wp(
		'eval',
		`set_post_thumbnail( ${ id }, ${ made.library } );
		update_post_meta( ${ id }, 'labmates_photo_ok', ${ made.library } );
		update_post_meta( ${ id }, 'labmates_own_page', true );
		update_post_meta( ${ id }, 'labmates_pronouns', 'she/her' );
		update_post_meta( ${ id }, 'labmates_links', array( array( 'kind' => 'orcid', 'url' => 'https://orcid.org/0000-0002-1825-0097' ) ) );
		wp_update_post( array( 'ID' => ${ id }, 'post_content' => '<!-- wp:paragraph --><p>Mirembe studies how tides mix brackish water.</p><!-- /wp:paragraph -->' ) );`
	);
	return id;
}

test.describe( 'A page of their own', () => {
	let made;

	test.beforeEach( () => {
		made = lab();
	} );

	test.afterAll( () => {
		wp( 'theme', 'activate', 'twentytwentyfive' );
	} );

	for ( const theme of THEMES ) {
		test( `the page in ${ theme }`, async ( { browser } ) => {
			wp( 'theme', 'activate', theme );
			mirembe( made );
			const visitor = await browser.newContext( {
				storageState: { cookies: [], origins: [] },
				viewport: { width: 1300, height: 900 },
			} );
			const page = await visitor.newPage();
			const response = await page.goto( '/people/mirembe-nakato/', {
				waitUntil: 'networkidle',
			} );
			expect( response.status() ).toBe( 200 );

			// The name once, as the one top heading.
			await expect( page.locator( 'h1' ) ).toHaveCount( 1 );
			await expect( page.locator( 'h1' ) ).toHaveText( 'Mirembe Nakato' );
			await expect(
				page.locator( 'h1, h2, h3, h4, h5, h6', {
					hasText: 'Mirembe Nakato',
				} )
			).toHaveCount( 1 );
			// Ours: the head, the biography, the way back.
			await expect( page.locator( '.labmates-person__role' ) ).toHaveText(
				'Postdoctoral Researcher'
			);
			await expect(
				page.getByText(
					'Mirembe studies how tides mix brackish water.'
				)
			).toBeVisible();
			await expect(
				page.getByRole( 'link', { name: /^← Everyone at / } )
			).toHaveAttribute( 'href', /\/people\/$/ );
			// The photo once: ours, not the theme's featured image too.
			await expect(
				page.locator(
					'main img[src*="/uploads/"], article img[src*="/uploads/"]'
				)
			).toHaveCount( 1 );
			await expect(
				page.locator( 'img.labmates-person__photo' )
			).toBeVisible();
			// No date, no byline, no comment form, no previous and next.
			const left = LEFT[ theme ] || [];
			const bylines = page.locator( BYLINE );
			const found = await bylines.evaluateAll(
				( nodes, allowed ) =>
					nodes
						.filter(
							( n ) =>
								! allowed.some(
									( a ) => n.matches( a ) || n.closest( a )
								)
						)
						.map( ( n ) => n.outerHTML.slice( 0, 80 ) ),
				left
			);
			expect( found, `${ theme }: dates and bylines` ).toEqual( [] );
			await expect( page.locator( COMMENTS ) ).toHaveCount( 0 );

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
				path: path.join( SHOTS, `page-${ theme }.png` ),
				fullPage: true,
			} );
			await visitor.close();
		} );
	}

	test( 'the switch: off until they agreed, then their name is a link and the page answers', async ( {
		page,
	} ) => {
		// Chen Yaxley was carried over: shown, but nobody recorded an agreement.
		expect(
			( await page.request.get( '/people/chen-yaxley/' ) ).status()
		).toBe( 404 );
		const canvas = await openEditor( page, made.page );
		await tool( canvas, 'Edit Chen Yaxley' ).click();
		const dialog = form( page );
		await dialog.getByRole( 'button', { name: 'More about them' } ).click();
		const toggle = dialog.getByLabel( 'Give them a page of their own' );
		await expect( toggle ).toBeDisabled();
		await expect(
			dialog.getByText( 'They need to have agreed to be listed first.' )
		).toBeVisible();
		await dialog
			.getByLabel( 'They agreed to be listed here.', { exact: true } )
			.check();
		await dialog.getByLabel( 'In person' ).check();
		await expect( toggle ).toBeEnabled();
		await toggle.check();
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect(
			notice( page, 'Chen Yaxley is on your People page.' )
		).toBeVisible();

		const roster = await visit( '/people/' );
		expect( roster ).toMatch(
			/<a href="http:\/\/localhost:8888\/people\/chen-yaxley\/">Chen Yaxley<\/a>/
		);
		expect( roster ).not.toMatch( />Tavita Faleolo<\/a>/ );
		const own = await visit( '/people/chen-yaxley/' );
		expect( own ).toContain( 'Lab manager' );
	} );

	test( 'the dashboard list: where each person stands, filtered', async ( {
		page,
	} ) => {
		mirembe( made );
		wp(
			'post',
			'update',
			String( made.people[ 'Jasper Quillfeather' ] ),
			'--post_status=draft'
		);
		wp(
			'post',
			'meta',
			'delete',
			String( made.people[ 'Noor El-Hadary' ] ),
			'labmates_listed_ok'
		);
		await page.goto( '/wp-admin/edit.php?post_type=labmates_person' );
		const row = ( name ) => page.locator( 'tr', { hasText: name } );
		const standing = ( name ) =>
			row( name ).locator( 'td.column-labmates_standing' );
		await expect( standing( 'Mirembe Nakato' ) ).toHaveText(
			'Shown · Has a page'
		);
		await expect( standing( 'Jasper Quillfeather' ) ).toHaveText(
			'Hidden'
		);
		await expect( standing( 'Noor El-Hadary' ) ).toHaveText(
			'Waiting for their agreement'
		);
		await expect( standing( 'Lucia Fenwick' ) ).toHaveText( 'Alumni' );
		await expect( standing( 'Tavita Faleolo' ) ).toHaveText( 'Shown' );
		await expect( row( 'Mirembe Nakato' ).locator( 'img' ) ).toHaveCount(
			1
		);
		await expect(
			row( 'Tavita Faleolo' ).locator( '.labmates-initials' )
		).toHaveText( 'TF' );
		// Nothing about a person is edited in two places.
		await expect( page.locator( '.editinline' ) ).toHaveCount( 0 );
		await expect(
			page.locator( '#bulk-action-selector-top option[value="edit"]' )
		).toHaveCount( 0 );
		fs.mkdirSync( SHOTS, { recursive: true } );
		await page.screenshot( {
			path: path.join( SHOTS, 'dashboard-list.png' ),
			fullPage: true,
		} );

		await page.locator( '#labmates-standing' ).selectOption( 'waiting' );
		await page.locator( '#post-query-submit' ).click();
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 1 );
		await expect( standing( 'Noor El-Hadary' ) ).toBeVisible();

		await page.goto(
			'/wp-admin/edit.php?post_type=labmates_person&s=Mirembe'
		);
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 1 );
	} );

	test( "a person's own screen opens the same form, and a saved change shows on their page", async ( {
		page,
	} ) => {
		const id = mirembe( made );
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await page.evaluate( () => {
			const prefs = window.wp.data.dispatch( 'core/preferences' );
			prefs.set( 'core/edit-post', 'welcomeGuide', false );
			window.wp.data
				.dispatch( 'core/interface' )
				.enableComplementaryArea( 'core', 'edit-post/document' );
		} );
		await expect( page.getByText( 'About Mirembe Nakato' ) ).toBeVisible();
		await page
			.getByRole( 'button', { name: 'Edit their details' } )
			.click();
		const dialog = form( page );
		await dialog
			.getByLabel( 'Role', { exact: true } )
			.fill( 'Research Fellow' );
		await dialog
			.getByRole( 'button', { name: 'Save', exact: true } )
			.click();
		await expect( dialog ).toHaveCount( 0 );
		await page.screenshot( {
			path: path.join( SHOTS, 'person-screen.png' ),
		} );
		expect( await visit( '/people/mirembe-nakato/' ) ).toContain(
			'Research Fellow'
		);
	} );

	test( 'no page yet: the line at the top says so, with the switch', async ( {
		page,
	} ) => {
		const id = made.people[ 'Tavita Faleolo' ];
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		// The notice's class changed between WordPress 7.1 and 7.2; either is the notice.
		const line = page.locator(
			'.components-notice, .notices-inline-notices__notice',
			{
				hasText: 'Tavita Faleolo has no page of their own yet.',
			}
		);
		await expect( line ).toBeVisible();
		await line
			.getByRole( 'button', { name: 'Give them a page of their own' } )
			.click();
		await expect( line ).toHaveCount( 0 );
		expect(
			( await page.request.get( '/people/tavita-faleolo/' ) ).status()
		).toBe( 200 );
	} );

	test( 'Add person from the dashboard opens the form at once', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/post-new.php?post_type=labmates_person' );
		const dialog = form( page );
		await expect( dialog ).toBeVisible();
		await expect(
			dialog.getByLabel( 'Name', { exact: true } )
		).toHaveValue( '' );
	} );
} );
