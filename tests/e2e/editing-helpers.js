/**
 * What the editing tests share: the invented lab, the editor, the public
 * page as a visitor gets it, and screenshots into artifacts/stage-2d/.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );
const { request: playwrightRequest, expect } = require( '@playwright/test' );

const SHOTS = path.join( process.cwd(), 'artifacts/stage-2d' );

/**
 * Runs WP-CLI in the development environment, in the plugin's folder.
 *
 * @param {...string} args WP-CLI arguments.
 * @return {string} Output.
 */
function wp( ...args ) {
	return execFileSync(
		'npx',
		[
			'wp-env',
			'run',
			'cli',
			'--env-cwd=wp-content/plugins/labmates',
			'wp',
			...args,
		],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] }
	).trim();
}

/**
 * Resets the site to the invented lab (tests/e2e/fixtures/lab.php).
 *
 * @param {boolean|string[]} options True for nobody in it; or "long", "tight".
 * @return {Object} What was made: people by name, page IDs, sections by slug.
 */
function lab( options = false ) {
	const args = options === true ? [ 'empty' ] : options || [];
	const out = wp( 'eval-file', 'tests/e2e/fixtures/lab.php', ...args );
	return JSON.parse( out.slice( out.indexOf( '{' ) ) );
}

/**
 * The public page, as an anonymous visitor gets it.
 *
 * @param {string} url Address.
 * @return {Promise<string>} HTML.
 */
async function visit( url ) {
	const anonymous = await playwrightRequest.newContext( {
		baseURL: process.env.WP_BASE_URL,
		storageState: { cookies: [], origins: [] },
	} );
	const response = await anonymous.get( url );
	expect( response.status() ).toBe( 200 );
	const html = await response.text();
	await anonymous.dispose();
	return html;
}

/**
 * The names a public roster shows, section by section, in order.
 *
 * @param {string} html A page.
 * @return {Object<string,string[]>} Group slug => names.
 */
function rosterOf( html ) {
	const groups = {};
	const re =
		/<section[^>]*data-labmates-group="([^"]*)"[^>]*>([\s\S]*?)<\/section>/g;
	let m;
	while ( ( m = re.exec( html ) ) ) {
		groups[ m[ 1 ] ] = [
			...m[ 2 ].matchAll( /data-labmates-field="name">([^<]*)</g ),
		].map( ( n ) => n[ 1 ] );
	}
	return groups;
}

/**
 * Opens a page in the block editor and waits for the roster's controls.
 *
 * @param {import('@playwright/test').Page} page   The browser page.
 * @param {number}                          pageId The page.
 * @param {string}                          ready  A selector in the canvas to wait for.
 * @return {Promise<import('@playwright/test').FrameLocator>} The canvas.
 */
async function openEditor(
	page,
	pageId,
	ready = '[data-labmates-tool="edit"]'
) {
	await page.goto( `/wp-admin/post.php?post=${ pageId }&action=edit` );
	// The welcome guide and its kin, which open on a fresh profile.
	await page.evaluate( () => {
		const prefs = window.wp?.data?.dispatch( 'core/preferences' );
		if ( prefs ) {
			prefs.set( 'core/edit-post', 'welcomeGuide', false );
			prefs.set( 'core', 'fullscreenMode', false );
		}
	} );
	const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
	await expect( canvas.locator( ready ).first() ).toBeAttached( {
		timeout: 30000,
	} );
	return canvas;
}

/**
 * Whether the page in the editor has unsaved changes.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 * @return {Promise<boolean>} Dirty.
 */
const pageIsDirty = ( page ) =>
	page.evaluate( () =>
		window.wp.data.select( 'core/editor' ).isEditedPostDirty()
	);

/**
 * A screenshot at two widths into artifacts/stage-2d/, then back to 1300.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 * @param {string}                          name File name, without width.
 */
async function shoot( page, name ) {
	fs.mkdirSync( SHOTS, { recursive: true } );
	for ( const width of [ 1300, 400 ] ) {
		await page.setViewportSize( { width, height: 900 } );
		await page.waitForTimeout( 400 );
		await page.screenshot( {
			path: path.join( SHOTS, `${ name }-${ width }.png` ),
		} );
	}
	await page.setViewportSize( { width: 1300, height: 900 } );
}

/**
 * The person's toolbar button, by its accessible name.
 *
 * @param {import('@playwright/test').FrameLocator} canvas The canvas.
 * @param {string}                                  name   As "Edit Tavita Faleolo".
 * @return {import('@playwright/test').Locator} The button.
 */
const tool = ( canvas, name ) =>
	canvas.getByRole( 'button', { name, exact: true } );

/**
 * The snackbar notice that says something, in the editor's own document.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 * @param {string}                          text What it says.
 * @return {import('@playwright/test').Locator} The notice.
 */
const notice = ( page, text ) =>
	page.locator( '.components-snackbar' ).filter( { hasText: text } );

/**
 * A person as the server holds them.
 *
 * @param {Object} requestUtils WordPress's request helpers.
 * @param {number} id           The person.
 * @return {Promise<Object>} The person, in edit context.
 */
const person = ( requestUtils, id ) =>
	requestUtils.rest( {
		path: `/wp/v2/labmates_person/${ id }`,
		params: { context: 'edit' },
	} );

/**
 * Everyone the server holds, by name.
 *
 * @param {Object} requestUtils WordPress's request helpers.
 * @return {Promise<Object<string,Object>>} Name => person.
 */
async function everyone( requestUtils ) {
	const list = await requestUtils.rest( {
		path: '/wp/v2/labmates_person',
		params: {
			context: 'edit',
			per_page: 100,
			status: 'publish,draft,trash',
		},
	} );
	return Object.fromEntries( list.map( ( p ) => [ p.title.raw, p ] ) );
}

const form = ( page ) =>
	page.getByRole( 'dialog' ).filter( {
		has: page.getByRole( 'button', { name: 'Save', exact: true } ),
	} );

/**
 * Selects the roster block and opens its settings.
 *
 * @param {import('@playwright/test').Page} page The browser page.
 */
async function blockSettings( page ) {
	await page.evaluate( () => {
		const editor = window.wp.data.select( 'core/block-editor' );
		const roster = editor
			.getBlocks()
			.find( ( b ) => b.name === 'labmates/roster' );
		window.wp.data
			.dispatch( 'core/block-editor' )
			.selectBlock( roster.clientId );
		window.wp.data
			.dispatch( 'core/interface' )
			.enableComplementaryArea( 'core', 'edit-post/block' );
	} );
}

module.exports = {
	person,
	everyone,
	form,
	blockSettings,
	wp,
	lab,
	visit,
	rosterOf,
	openEditor,
	pageIsDirty,
	shoot,
	tool,
	notice,
	SHOTS,
};
