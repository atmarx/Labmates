/**
 * SPEC §11, stage 1c: the roster in the four themes it supports, and an
 * accessibility check on every layout in each.
 *
 * For each theme, on the seeded lab: the stylesheet loads only where the
 * block is; axe-core finds nothing of ours against WCAG 2.2 A and AA, on the
 * People page and on a page that forces each layout; and the checks axe
 * cannot make: heading order, lists kept as lists, links that say whose they
 * are, the initials tile hidden, photo descriptions, the quiet text's
 * contrast, keyboard focus and order, 320 pixels and 200% zoom, no motion.
 * What axe finds in the theme's own markup is written to
 * artifacts/stage-1c/axe-<theme>.json, with the measured contrasts.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );
const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

const THEMES = [ 'twentytwentyfive', 'astra', 'kadence', 'generatepress' ];
const LAYOUTS = [ 'feature', 'cards', 'compact', 'list' ];
// axe-core 4.13's tags for WCAG 2.0, 2.1 and 2.2, levels A and AA.  WCAG 2.2
// added no level A success criterion that axe tests, so there is no wcag22a.
const WCAG = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const out = path.join( process.cwd(), 'artifacts', 'stage-1c' );

/**
 * Runs WP-CLI in the development environment.
 *
 * @param {...string} args WP-CLI arguments, after `wp`.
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
 * A page of roster blocks, made or replaced.
 *
 * @param {string}   slug   Address.
 * @param {Object[]} blocks Each block's attributes.
 * @param {string}   before Content before them.
 * @return {string} Its address.
 */
function rosterPage( slug, blocks, before = '' ) {
	const content =
		before +
		blocks
			.map(
				( attributes ) =>
					`<!-- wp:labmates/roster ${ JSON.stringify( attributes ) } /-->`
			)
			.join( '\n\n' );
	const old = wp(
		'post',
		'list',
		'--post_type=page',
		`--name=${ slug }`,
		'--field=ID'
	);
	if ( old ) {
		wp( 'post', 'delete', ...old.split( /\s+/ ), '--force' );
	}
	wp(
		'post',
		'create',
		'--post_type=page',
		'--post_status=publish',
		`--post_title=${ slug }`,
		`--post_name=${ slug }`,
		`--post_content=${ content }`
	);
	return `/${ slug }/`;
}

/**
 * Splits axe's violations into ours (any node inside the roster) and the
 * theme's (the rest).
 *
 * @param {Object[]} violations axe violations.
 * @return {{ours: Object[], theirs: Object[]}} Rules and nodes.
 */
function whose( violations ) {
	const ours = [];
	const theirs = [];
	for ( const v of violations ) {
		const mine = v.nodes.filter( ( n ) =>
			/labmates/.test( n.target.join( ' ' ) + n.html )
		);
		const other = v.nodes.filter( ( n ) => ! mine.includes( n ) );
		const brief = ( nodes ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: nodes.map( ( n ) => n.target.join( ' ' ) ),
		} );
		if ( mine.length ) {
			ours.push( brief( mine ) );
		}
		if ( other.length ) {
			theirs.push( brief( other ) );
		}
	}
	return { ours, theirs };
}

/**
 * In the page: every check axe cannot make, measured.
 *
 * @return {Object} Findings.
 */
function inspect() {
	const roster = [
		...document.querySelectorAll( '.wp-block-labmates-roster' ),
	];
	const found = { problems: [], contrast: {} };
	const problem = ( text ) => found.problems.push( text );

	// Headings: from the page's own h1 on, no level skipped going down.
	const headings = [
		...document.querySelectorAll( 'h1, h2, h3, h4, h5, h6' ),
	].filter( ( h ) => h.getClientRects().length );
	const h1 = headings.findIndex( ( h ) => h.tagName === 'H1' );
	let last = 1;
	for ( const h of headings.slice( h1 + 1 ) ) {
		const level = +h.tagName[ 1 ];
		const ours = h.closest( '.wp-block-labmates-roster' );
		if ( ours && level > last + 1 ) {
			problem(
				`heading skips h${ last } to h${ level }: ${ h.textContent }`
			);
		}
		last = level;
	}
	for ( const name of document.querySelectorAll(
		'.labmates-person__name'
	) ) {
		const section = name
			.closest( '.labmates-section' )
			?.querySelector( '.labmates-section__title' );
		const sub = name
			.closest( 'ul' )
			.previousElementSibling?.matches( '.labmates-section__subtitle' )
			? name.closest( 'ul' ).previousElementSibling
			: null;
		const above = sub || section;
		if ( above && +name.tagName[ 1 ] !== +above.tagName[ 1 ] + 1 ) {
			problem( `name not one below its heading: ${ name.textContent }` );
		}
	}

	// Lists: every list we strip of its markers says it is a list.
	for ( const list of roster.flatMap( ( r ) => [
		...r.querySelectorAll( 'ul, ol' ),
	] ) ) {
		if (
			window.getComputedStyle( list ).listStyleType === 'none' &&
			list.getAttribute( 'role' ) !== 'list'
		) {
			problem( `list without role=list: ${ list.className }` );
		}
	}

	// Links say whose they are, in text that is not seen.
	for ( const link of roster.flatMap( ( r ) => [
		...r.querySelectorAll(
			'[data-labmates-link], [data-labmates-field="email"]'
		),
	] ) ) {
		const who = link
			.closest( '.labmates-person' )
			.querySelector( '.labmates-person__name' ).textContent;
		const hidden = link.querySelector( '.screen-reader-text' );
		if ( ! link.textContent.includes( who ) || ! hidden ) {
			problem( `link does not say whose: ${ link.textContent }` );
		} else if ( hidden.getBoundingClientRect().width > 1 ) {
			problem( `whose-link text is visible: ${ link.textContent }` );
		}
	}

	// The initials are decoration; a person without a photo is still named.
	for ( const tile of document.querySelectorAll(
		'.labmates-person__photo--monogram'
	) ) {
		if ( tile.getAttribute( 'aria-hidden' ) !== 'true' ) {
			problem( 'initials tile not hidden' );
		}
		if (
			! tile
				.closest( '.labmates-person' )
				.querySelector( '.labmates-person__name' )
				?.textContent.trim()
		) {
			problem( 'a person with no photo has no name' );
		}
	}
	for ( const img of document.querySelectorAll(
		'img.labmates-person__photo'
	) ) {
		if ( ! img.getAttribute( 'alt' ) ) {
			problem( `photo without a description: ${ img.src }` );
		}
	}

	// Contrast of the quiet text, against what is really behind it.
	const parse = ( c ) => {
		let m = c.match(
			/^rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?\)/
		);
		if ( m ) {
			return [
				+m[ 1 ],
				+m[ 2 ],
				+m[ 3 ],
				m[ 4 ] === undefined ? 1 : +m[ 4 ],
			];
		}
		m = c.match(
			/^color\(srgb ([\d.e-]+) ([\d.e-]+) ([\d.e-]+)(?: \/ ([\d.]+))?\)/
		);
		if ( m ) {
			return [
				m[ 1 ] * 255,
				m[ 2 ] * 255,
				m[ 3 ] * 255,
				m[ 4 ] === undefined ? 1 : +m[ 4 ],
			];
		}
		throw new Error( 'colour not understood: ' + c );
	};
	const over = ( top, under ) =>
		[ 0, 1, 2 ]
			.map( ( i ) => top[ i ] * top[ 3 ] + under[ i ] * ( 1 - top[ 3 ] ) )
			.concat( 1 );
	const behind = ( el ) => {
		const layers = [];
		for ( let e = el; e; e = e.parentElement ) {
			layers.push(
				parse( window.getComputedStyle( e ).backgroundColor )
			);
		}
		return layers
			.reverse()
			.reduce(
				( acc, layer ) => over( layer, acc ),
				[ 255, 255, 255, 1 ]
			);
	};
	const lum = ( c ) => {
		const [ r, g, b ] = c.slice( 0, 3 ).map( ( v ) => {
			v /= 255;
			return v <= 0.04045 ? v / 12.92 : ( ( v + 0.055 ) / 1.055 ) ** 2.4;
		} );
		return 0.2126 * r + 0.7152 * g + 0.0722 * b;
	};
	const ratio = ( a, b ) => {
		const [ hi, lo ] = [ lum( a ), lum( b ) ].sort( ( x, y ) => y - x );
		return ( hi + 0.05 ) / ( lo + 0.05 );
	};
	const measure = ( label, el ) => {
		const bg = behind( el );
		const fg = over( parse( window.getComputedStyle( el ).color ), bg );
		return +ratio( fg, bg ).toFixed( 2 );
	};
	const body = document.querySelector(
		'.wp-block-labmates-roster'
	).parentElement;
	found.contrast[ 'theme text' ] = measure( 'theme text', body );
	for ( const [ label, sel ] of [
		[ 'role', '.labmates-person__role' ],
		[ 'pronouns', '.labmates-person__pronouns' ],
		[ 'was', '.labmates-person__was' ],
		[ 'years', '.labmates-person__years' ],
		[ 'now label', '.labmates-person__now-label' ],
		[ 'alumni subtitle', '.labmates-section__subtitle' ],
		[ 'initials (decorative)', '.labmates-person__photo--monogram' ],
	] ) {
		const el = document.querySelector( sel );
		if ( el ) {
			found.contrast[ label ] = measure( label, el );
			if (
				! label.includes( 'decorative' ) &&
				found.contrast[ label ] < 4.5
			) {
				problem(
					`${ label } contrast ${ found.contrast[ label ] } under 4.5`
				);
			}
		}
	}

	// No motion of ours.
	const sheet =
		document.getElementById( 'labmates-roster-style-inline-css' ) ||
		document.getElementById( 'labmates-roster-style-css' );
	const css = sheet?.sheet
		? [ ...sheet.sheet.cssRules ].map( ( r ) => r.cssText ).join( '\n' )
		: '';
	if ( ! css ) {
		problem( 'our stylesheet not found' );
	} else if (
		/transition|animation|@keyframes|scroll-behavior/.test( css )
	) {
		problem( 'our stylesheet moves something' );
	}
	return found;
}

/**
 * At a width: no sideways scroll, no clipped name.
 *
 * @return {string[]} Problems.
 */
function fits() {
	const problems = [];
	const doc = document.documentElement;
	if ( doc.scrollWidth > doc.clientWidth ) {
		problems.push(
			`page scrolls sideways: ${ doc.scrollWidth } > ${ doc.clientWidth }`
		);
	}
	const roster = document
		.querySelector( '.wp-block-labmates-roster' )
		.getBoundingClientRect();
	for ( const el of document.querySelectorAll(
		'.labmates-person__name, .labmates-person__links a, .labmates-person__now'
	) ) {
		const r = el.getBoundingClientRect();
		if (
			el.scrollWidth > el.clientWidth + 1 ||
			r.right > roster.right + 1 ||
			r.left < roster.left - 1
		) {
			problems.push( `clipped: ${ el.textContent }` );
		}
	}
	return problems;
}

test.use( { storageState: { cookies: [], origins: [] } } );

test.describe( 'In each theme', () => {
	test.beforeAll( () => {
		wp( 'option', 'delete', 'labmates_test_switch' );
		wp( 'plugin', 'activate', 'labmates' );
		wp( 'eval-file', 'bin/seed.php' );
		rosterPage(
			'people-layouts',
			LAYOUTS.map( ( layout ) => ( { layout } ) )
		);
		// Level 3 is for a roster under a heading of the page's own.
		rosterPage(
			'people-level-three',
			[ { headingLevel: 3, alumniGroupBy: 'section' } ],
			'<!-- wp:heading -->\n<h2 class="wp-block-heading">Our people</h2>\n<!-- /wp:heading -->\n\n'
		);
		rosterPage( 'people-grouped', [ { alumniGroupBy: 'section' } ] );
		fs.mkdirSync( out, { recursive: true } );
	} );

	test.afterAll( () => {
		wp( 'option', 'delete', 'labmates_test_switch' );
		wp( 'theme', 'activate', 'twentytwentyfive' );
	} );

	for ( const theme of THEMES ) {
		test( theme, async ( { page, request } ) => {
			wp( 'theme', 'activate', theme );
			const report = { theme, axe: {}, contrast: null, problems: [] };

			// The stylesheet: on a page with the block, not on one without.
			const sheet = /id=["']labmates-roster-style-(inline-)?css["']/;
			expect( await ( await request.get( '/people/' ) ).text() ).toMatch(
				sheet
			);
			for ( const plain of [ '/about/', '/', '/hello-world/' ] ) {
				const html = await ( await request.get( plain ) ).text();
				expect( html, plain ).not.toMatch(
					/labmates-roster-style|build\/roster/
				);
			}

			// axe, and the hand checks, on every page and layout.
			for ( const url of [
				'/people/',
				'/people-layouts/',
				'/people-level-three/',
				'/people-grouped/',
			] ) {
				await page.setViewportSize( { width: 1300, height: 900 } );
				await page.goto( url, { waitUntil: 'networkidle' } );
				for ( const layout of LAYOUTS ) {
					if ( url === '/people-layouts/' ) {
						await expect(
							page.locator( `.is-layout-${ layout }` ).first()
						).toBeAttached();
					}
				}
				const axe = await new AxeBuilder( { page } )
					.withTags( WCAG )
					.analyze();
				const split = whose( axe.violations );
				report.axe[ url ] = {
					passes: axe.passes.length,
					ours: split.ours,
					theirs: split.theirs,
				};
				expect
					.soft(
						split.ours,
						`${ theme } ${ url }: axe on our markup`
					)
					.toEqual( [] );

				const found = await page.evaluate( inspect );
				report.contrast = report.contrast || found.contrast;
				report.problems.push(
					...found.problems.map( ( p ) => `${ url }: ${ p }` )
				);
			}

			// Keyboard: every link of ours is reached, in reading order, and shows focus.
			await page.goto( '/people/', { waitUntil: 'networkidle' } );
			const links = await page
				.locator( '.wp-block-labmates-roster a' )
				.evaluateAll( ( all ) =>
					all.map( ( a ) => a.href + '|' + a.textContent )
				);
			const reached = [];
			for ( let i = 0; i < 400 && reached.length < links.length; i++ ) {
				await page.keyboard.press( 'Tab' );
				const focused = await page.evaluate( async () => {
					const a = document.body.ownerDocument.activeElement;
					// A theme's own transition (Kadence: "transition: all") brings the ring in.
					await Promise.all(
						a.getAnimations().map( ( x ) => x.finished )
					);
					if ( ! a?.closest( '.wp-block-labmates-roster' ) ) {
						return null;
					}
					const s = window.getComputedStyle( a );
					const ring =
						( s.outlineStyle !== 'none' &&
							parseFloat( s.outlineWidth ) >= 1 ) ||
						s.boxShadow !== 'none';
					return {
						key: a.href + '|' + a.textContent,
						ring,
						outline: `${ s.outlineStyle } ${ s.outlineWidth } ${ s.outlineColor }`,
					};
				} );
				if ( focused ) {
					reached.push( focused.key );
					if ( ! focused.ring ) {
						report.problems.push(
							`no focus ring: ${ focused.key } (${ focused.outline })`
						);
					}
				}
			}
			expect.soft( reached, `${ theme }: tab order` ).toEqual( links );

			// 320 pixels, and 200% zoom (1280 at 200% is 640 CSS pixels).
			for ( const width of [ 320, 640 ] ) {
				await page.setViewportSize( { width, height: 900 } );
				for ( const url of [ '/people/', '/people-layouts/' ] ) {
					await page.goto( url, { waitUntil: 'networkidle' } );
					report.problems.push(
						...( await page.evaluate( fits ) ).map(
							( p ) => `${ width } ${ url }: ${ p }`
						)
					);
				}
			}

			// The copy, unstyled: the theme hides the whose-link text too.
			wp( 'option', 'update', 'labmates_test_switch', 'filtered' );
			await page.setViewportSize( { width: 1300, height: 900 } );
			await page.goto( '/people/', { waitUntil: 'networkidle' } );
			await expect(
				page.locator( '[data-labmates-copy="1"]' )
			).toHaveCount( 1 );
			const shown = await page
				.locator( '[data-labmates-copy] .screen-reader-text' )
				.evaluateAll(
					( all ) =>
						all.filter(
							( s ) => s.getBoundingClientRect().width > 1
						).length
				);
			if ( shown ) {
				report.problems.push(
					`copy: ${ shown } whose-link texts visible with no stylesheet of ours`
				);
			}
			await expect(
				page.locator(
					'[data-labmates-copy] .labmates-person__photo--monogram'
				)
			).toHaveCount( 0 );
			wp( 'option', 'delete', 'labmates_test_switch' );

			fs.writeFileSync(
				path.join( out, `axe-${ theme }.json` ),
				JSON.stringify( report, null, '\t' )
			);
			expect( report.problems, theme ).toEqual( [] );
		} );
	}
} );

// Block themes that ship with WordPress, beside the four above.  The six
// block themes SPEC §13.8 names are not installed here; see its report.
const BLOCK_THEMES = [ 'twentytwentyfour', 'twentytwentythree' ];

test.describe( 'The removal line keeps its distance (§13.8)', () => {
	test.beforeAll( () => {
		wp( 'plugin', 'activate', 'labmates' );
		wp( 'eval-file', 'bin/seed.php' );
		const about = Number(
			wp(
				'post',
				'list',
				'--post_type=page',
				'--name=about',
				'--field=ID'
			)
		);
		rosterPage( 'people-removal', [ { removalPage: about } ] );
	} );

	test.afterAll( () => {
		wp( 'theme', 'activate', 'twentytwentyfive' );
	} );

	for ( const theme of [ ...THEMES, ...BLOCK_THEMES ] ) {
		test( theme, async ( { page } ) => {
			wp( 'theme', 'activate', theme );
			for ( const width of [ 1300, 390 ] ) {
				await page.setViewportSize( { width, height: 900 } );
				await page.goto( '/people-removal/', {
					waitUntil: 'networkidle',
				} );
				const measured = await page.evaluate( () => {
					const line = document.querySelector( '.labmates-removal' );
					const lists = document.querySelectorAll(
						'.wp-block-labmates-roster ul.labmates-people'
					);
					const last = lists[ lists.length - 1 ];
					return {
						gap:
							line.getBoundingClientRect().top -
							last.getBoundingClientRect().bottom,
						line: parseFloat(
							window.getComputedStyle( line ).lineHeight
						),
						alumni: last.classList.contains( 'is-layout-list' ),
					};
				} );
				expect( measured.alumni, `${ theme } ${ width }` ).toBe( true );
				// A line's height, less what rounding to the pixel grid takes.
				expect(
					measured.gap,
					`${ theme } ${ width }: ${ JSON.stringify( measured ) }`
				).toBeGreaterThanOrEqual( measured.line - 0.5 );
			}
		} );
	}
} );
