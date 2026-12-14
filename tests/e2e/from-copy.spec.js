/**
 * Stage 4b: people read back out of a page's plain copy who are not in the
 * records, and "Convert to plain blocks".  The copy is written by
 * tests/e2e/fixtures/strangers.php; screenshots go to artifacts/stage-4b/.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );
const { lab, visit, rosterOf, openEditor, wp } = require( './editing-helpers' );

const SHOTS = path.join( process.cwd(), 'artifacts/stage-4b' );

/**
 * Puts three people who are not in the records into a page's copy.
 *
 * @param {number} pageId The page.
 * @param {string} layout The roster's layout.
 * @return {string[]} Their names.
 */
function strangers( pageId, layout = 'auto' ) {
	const out = wp(
		'eval-file',
		'tests/e2e/fixtures/strangers.php',
		String( pageId ),
		layout
	);
	return JSON.parse( out.slice( out.indexOf( '{' ) ) ).names;
}

/**
 * How many people the server would offer to bring in from a page.
 *
 * @param {number} pageId The page.
 * @return {number} The count.
 */
const waiting = ( pageId ) =>
	Number(
		wp( 'eval', `echo labmates_copy_candidate_count( ${ pageId } );` )
			.trim()
			.split( '\n' )
			.pop()
	);

/**
 * Saves the page in the editor and waits for it.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 */
async function save( page ) {
	await page.evaluate( () =>
		window.wp.data.dispatch( 'core/editor' ).savePost()
	);
	await expect
		.poll( () =>
			page.evaluate(
				() =>
					! window.wp.data.select( 'core/editor' ).isSavingPost() &&
					! window.wp.data.select( 'core/editor' ).isEditedPostDirty()
			)
		)
		.toBe( true );
}

/**
 * Selects the roster block and opens its menu's convert item.
 *
 * @param {import('@playwright/test').Page} page   The browser page.
 * @param {Object}                          editor The editor fixture.
 */
async function askToConvert( page, editor ) {
	await page.evaluate( () => {
		const editorStore = window.wp.data.select( 'core/block-editor' );
		const [ roster ] = editorStore.getBlocksByName( 'labmates/roster' );
		window.wp.data.dispatch( 'core/block-editor' ).selectBlock( roster );
	} );
	await editor.clickBlockOptionsMenuItem( 'Convert to plain blocks' );
}

test.use( { viewport: { width: 1300, height: 900 } } );

test.describe( 'People in a page who are not in the records', () => {
	test( 'the roster offers them, and they arrive hidden', async ( {
		page,
	} ) => {
		const made = lab();
		const names = strangers( made.page );
		fs.mkdirSync( SHOTS, { recursive: true } );

		const canvas = await openEditor( page, made.page );
		const line = canvas.getByText(
			'Found 3 people on this page who are not in your records.'
		);
		await expect( line ).toBeVisible();
		await line.scrollIntoViewIfNeeded();
		await page.screenshot( { path: path.join( SHOTS, 'the-line.png' ) } );

		await canvas
			.locator( '[data-labmates-from-page]' )
			.getByText( 'Bring them in' )
			.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Brought in from this page',
		} );
		await expect( dialog ).toBeVisible();
		for ( const said of [
			'Brought in hidden',
			'They were read from this page as it was typed.',
			'ask each of them, then tick the box in their form.',
			'What a page never holds',
			'Those were kept only where this page came from.',
			'Photos left as they were',
			'fellow-portrait',
			...names,
		] ) {
			await expect( dialog.getByText( said ).first() ).toBeVisible();
		}
		await expect(
			dialog.getByText( 'Shown, with no agreement recorded' )
		).toHaveCount( 0 );
		await page.screenshot( {
			path: path.join( SHOTS, 'closing-list.png' ),
			fullPage: true,
		} );
		await dialog.getByRole( 'button', { name: 'Done' } ).click();

		// In the People list, hidden; not on the public page.
		await page.goto(
			'/wp-admin/edit.php?post_type=labmates_person&post_status=draft'
		);
		for ( const name of names ) {
			await expect(
				page.getByRole( 'link', { name, exact: true } ).first()
			).toBeVisible();
		}
		const html = await visit( `/?page_id=${ made.page }` );
		const shown = Object.values( rosterOf( html ) ).flat();
		expect( shown ).toContain( 'Solveig Marrow' );
		for ( const name of names ) {
			expect( html ).not.toContain( name );
		}

		// The next visit: nothing left to bring in.
		const again = await openEditor( page, made.page );
		await expect(
			again.locator( '[data-labmates-from-page]' )
		).toHaveCount( 0 );
		await expect( again.getByText( 'not in your records' ) ).toHaveCount(
			0
		);
	} );
} );

test.describe( 'Convert to plain blocks', () => {
	for ( const layout of [ 'feature', 'cards', 'compact', 'list' ] ) {
		test( `the ${ layout } layout becomes WordPress's own blocks`, async ( {
			page,
			editor,
		} ) => {
			const made = lab();
			const names = strangers( made.page, layout );
			fs.mkdirSync( SHOTS, { recursive: true } );
			await openEditor( page, made.page );

			// Asked once; Cancel changes nothing.
			await askToConvert( page, editor );
			const ask = page.getByRole( 'dialog', {
				name: 'Convert to plain blocks?',
			} );
			await expect(
				ask.getByText(
					'This page will stop following your People records.  It becomes ordinary headings, pictures and text that you edit by hand.  Nobody is removed from your records.'
				)
			).toBeVisible();
			await ask.getByRole( 'button', { name: 'Cancel' } ).click();
			await expect( ask ).toHaveCount( 0 );
			expect(
				await page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getBlocksByName( 'labmates/roster' ).length
				)
			).toBe( 1 );

			await askToConvert( page, editor );
			await ask.getByRole( 'button', { name: 'Convert' } ).click();
			await expect
				.poll( () =>
					page.evaluate(
						() =>
							window.wp.data
								.select( 'core/block-editor' )
								.getBlocksByName( 'labmates/roster' ).length
					)
				)
				.toBe( 0 );

			const result = await page.evaluate( () => {
				const kinds = new Set();
				const walk = ( blocks ) =>
					blocks.forEach( ( block ) => {
						kinds.add( block.name );
						walk( block.innerBlocks );
					} );
				walk(
					window.wp.data.select( 'core/block-editor' ).getBlocks()
				);
				return {
					kinds: [ ...kinds ].sort(),
					content: window.wp.data
						.select( 'core/editor' )
						.getEditedPostContent(),
				};
			} );
			fs.writeFileSync(
				path.join( SHOTS, `converted-${ layout }.html` ),
				result.content
			);
			for ( const kind of result.kinds ) {
				expect( kind ).toMatch( /^core\// );
			}
			expect( result.kinds ).not.toContain( 'core/html' );
			expect( result.content ).not.toContain( 'data-labmates' );
			expect( result.content ).not.toMatch( /class="[^"]*labmates/ );
			expect( result.content ).not.toContain( 'wp:labmates' );
			expect( result.content ).toContain( names[ 0 ] );

			const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
			await canvas
				.getByText( names[ 0 ], { exact: true } )
				.first()
				.scrollIntoViewIfNeeded();
			await page.screenshot( {
				path: path.join( SHOTS, `converted-${ layout }-editor.png` ),
			} );

			// Undo makes it a roster again; Redo converts it again.
			await page.evaluate( () =>
				window.wp.data.dispatch( 'core/editor' ).undo()
			);
			expect(
				await page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getBlocksByName( 'labmates/roster' ).length
				)
			).toBe( 1 );
			await page.evaluate( () =>
				window.wp.data.dispatch( 'core/editor' ).redo()
			);

			// Nothing was saved until now.
			expect( waiting( made.page ) ).toBe( 3 );
			await save( page );

			// The public page reads sensibly; the reader finds nobody.
			const response = await page.goto( `/?page_id=${ made.page }` );
			expect( response.status() ).toBe( 200 );
			for ( const name of [ 'Solveig Marrow', ...names ] ) {
				await expect(
					page.getByText( name, { exact: true } ).first()
				).toBeVisible();
			}
			const html = await response.text();
			expect( html ).not.toContain( 'data-labmates' );
			await page.screenshot( {
				path: path.join( SHOTS, `converted-${ layout }-public.png` ),
				fullPage: true,
			} );
			expect( waiting( made.page ) ).toBe( 0 );
		} );
	}
} );

test.describe( 'Convert to plain blocks keeps a bracketed code as text', () => {
	const CODE = '[labmates_test_mark]';

	test.afterAll( () => {
		wp( 'option', 'delete', 'labmates_test_shortcode' );
	} );

	test( 'in a name, a role, a blurb and where an alumnus went', async ( {
		page,
		editor,
	} ) => {
		wp( 'option', 'update', 'labmates_test_shortcode', '1' );
		const made = lab();
		const typed = {
			name: `Mirembe ${ CODE } Nakato`,
			role: `Professor ${ CODE } of Marine Sciences`,
			blurb: `Studies kelp.  ${ CODE } Swims daily.`,
			now: `Data scientist ${ CODE } at a harbour trust`,
		};
		const people = [
			{ id: made.people[ 'Mirembe Nakato' ], title: typed.name },
			{
				id: made.people[ 'Solveig Marrow' ],
				excerpt: typed.blurb,
				meta: { labmates_role: typed.role },
			},
			{
				id: made.people[ 'Lucia Fenwick' ],
				meta: { labmates_now_at: typed.now },
			},
		];
		wp(
			'eval-file',
			'tests/e2e/fixtures/typed.php',
			Buffer.from( JSON.stringify( people ) ).toString( 'base64' )
		);

		// The live roster: the code is text, and it does not run.
		const live = await visit( `/?page_id=${ made.page }` );
		expect( live ).not.toContain( 'SHORTCODE-RAN' );

		await openEditor( page, made.page );
		await askToConvert( page, editor );
		await page
			.getByRole( 'dialog', { name: 'Convert to plain blocks?' } )
			.getByRole( 'button', { name: 'Convert' } )
			.click();
		await expect
			.poll( () =>
				page.evaluate(
					() =>
						window.wp.data
							.select( 'core/block-editor' )
							.getBlocksByName( 'labmates/roster' ).length
				)
			)
			.toBe( 0 );
		await save( page );

		// Signed out: each reads exactly as typed, and nothing ran.
		const readSignedOut = async () => {
			const html = await visit( `/?page_id=${ made.page }` );
			expect( html ).not.toContain( 'SHORTCODE-RAN' );
			const anonymous = await page
				.context()
				.browser()
				.newContext( {
					storageState: { cookies: [], origins: [] },
				} );
			const reader = await anonymous.newPage();
			await reader.goto(
				`${ process.env.WP_BASE_URL }/?page_id=${ made.page }`
			);
			// As read on screen, where two spaces show as one.
			const text = ( await reader.locator( 'body' ).innerText() ).replace(
				/\s+/g,
				' '
			);
			await anonymous.close();
			for ( const said of Object.values( typed ) ) {
				expect( text ).toContain( said.replace( /\s+/g, ' ' ) );
			}
			expect( text ).not.toContain( 'SHORTCODE-RAN' );
		};
		await readSignedOut();

		// And after the editor has read the saved page back and saved it
		// again for another reason: no block is invalid, the code is still
		// text, and it still does not run.
		await openEditor( page, made.page, 'p' );
		const invalid = await page.evaluate(
			() =>
				window.wp.data
					.select( 'core/block-editor' )
					.getBlocks()
					.filter( ( block ) => ! block.isValid ).length
		);
		expect( invalid ).toBe( 0 );
		await page.evaluate( () => {
			const { createBlock } = window.wp.blocks;
			window.wp.data.dispatch( 'core/block-editor' ).insertBlock(
				createBlock( 'core/paragraph', {
					content: 'Edited later.',
				} )
			);
		} );
		await save( page );
		await readSignedOut();
	} );
} );
