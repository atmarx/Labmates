/**
 * Reads the server's editing drawing (docs/editing-api.md §1) into what the
 * interface acts on, and plants an empty element in each person and after
 * each section for React to render the controls into, through portals.
 *
 * The drawing is parsed into the document it will live in: the editor's
 * canvas is an iframe, and an element made in the outer document would be
 * adopted on insertion anyway, so the canvas's own document is used.
 */
import { __ } from '@wordpress/i18n';

/**
 * @typedef {Object} Person
 * @property {number}      id      Post ID.
 * @property {string}      name    As drawn.
 * @property {boolean}     alumni  A former member.
 * @property {boolean}     hidden  Not shown to visitors.
 * @property {boolean}     waiting Published, but nobody has recorded that they may be listed, so not shown either.
 * @property {number}      order   menu_order.
 * @property {number|null} term    Their section, as drawn; null in Alumni.
 * @property {Element}     element The person's li.
 * @property {Element}     host    Where their toolbar is rendered.
 */

/**
 * @typedef {Object} Section
 * @property {number}   term    Term ID; 0 for Members, which is no section.
 * @property {string}   name    Its heading.
 * @property {boolean}  empty   Nobody in it.
 * @property {number[]} people  IDs, in order.
 * @property {Element}  list    Its ul.
 * @property {Element}  element Its section.
 * @property {Element}  host    Where its Add button is rendered.
 */

/**
 * @param {string}   html     The drawing.
 * @param {Document} document The canvas's document.
 * @return {{root: Element|null, editing: boolean, people: Person[], sections: Section[], removalMissing: boolean, gaveUp: boolean, toImport: number}} What it holds.
 */
export function readDrawing( html, document ) {
	const template = document.createElement( 'template' );
	template.innerHTML = html;
	const root = template.content.querySelector(
		'[data-labmates-editing="1"]'
	);
	if ( ! root ) {
		// Not an editing drawing: the user may not manage people.
		return {
			root: template.content.firstElementChild,
			editing: false,
			people: [],
			sections: [],
			removalMissing: false,
			gaveUp: false,
			toImport: 0,
		};
	}

	// The drawing's links are the visitor's, not controls of the editor.
	root.querySelectorAll( 'a' ).forEach( ( link ) =>
		link.setAttribute( 'tabindex', '-1' )
	);
	// A photo drawn for the editor only: nobody has recorded that they agreed
	// to it, so the page shows their initials instead.
	root.querySelectorAll( '[data-labmates-photo-waiting]' ).forEach(
		( image ) =>
			image.setAttribute(
				'title',
				__(
					'Not shown on the page yet: nobody has recorded that they agreed to this photo.',
					'labmates'
				)
			)
	);

	const sections = [ ...root.querySelectorAll( 'section' ) ]
		.filter( ( element ) => element.hasAttribute( 'data-labmates-term' ) )
		.map( ( element ) => {
			const host = document.createElement( 'div' );
			host.className = 'labmates-edit-add';
			element.append( host );
			const heading = element.querySelector( 'h2, h3, h4' );
			return {
				term: Number( element.getAttribute( 'data-labmates-term' ) ),
				name: heading ? heading.textContent.trim() : '',
				empty: element.hasAttribute( 'data-labmates-empty' ),
				people: [
					...element.querySelectorAll( '[data-labmates-id]' ),
				].map( ( li ) =>
					Number( li.getAttribute( 'data-labmates-id' ) )
				),
				list: element.querySelector( 'ul' ),
				element,
				host,
			};
		} );

	// Alumni drawn as a list, some of whom have photos it does not show: a
	// place under the list for the quiet line that says so (SPEC §13.7).
	const alumniList = root.querySelector(
		'section[data-labmates-alumni-photos]'
	);
	let alumniPhotos = null;
	if ( alumniList ) {
		const host = document.createElement( 'div' );
		host.className = 'labmates-edit-alumni-photos';
		alumniList.append( host );
		alumniPhotos = {
			count:
				parseInt(
					alumniList.getAttribute( 'data-labmates-alumni-photos' ),
					10
				) || 0,
			host,
		};
	}

	const people = [ ...root.querySelectorAll( '[data-labmates-id]' ) ].map(
		( element ) => {
			const host = document.createElement( 'div' );
			host.className = 'labmates-edit-tools';
			element.append( host );
			const section = element.closest( 'section[data-labmates-term]' );
			const name = element.querySelector(
				'[data-labmates-field="name"]'
			);
			return {
				id: Number( element.getAttribute( 'data-labmates-id' ) ),
				name: name ? name.textContent.trim() : '',
				alumni:
					element.getAttribute( 'data-labmates-status' ) === 'alumni',
				hidden: element.hasAttribute( 'data-labmates-hidden' ),
				waiting: element.hasAttribute( 'data-labmates-waiting' ),
				order: Number( element.getAttribute( 'data-labmates-order' ) ),
				term: section
					? Number( section.getAttribute( 'data-labmates-term' ) )
					: null,
				element,
				host,
			};
		}
	);

	return {
		root,
		editing: true,
		people,
		sections,
		alumniPhotos,
		removalMissing:
			root.getAttribute( 'data-labmates-removal' ) === 'missing',
		gaveUp: root.getAttribute( 'data-labmates-redraw' ) === 'gave-up',
		// How many people the import would bring in; on an empty roster only.
		toImport:
			parseInt( root.getAttribute( 'data-labmates-import' ), 10 ) || 0,
		// How many people the page's own copy names who are not in the
		// records; whether or not the roster is empty.
		fromPage:
			parseInt( root.getAttribute( 'data-labmates-from-page' ), 10 ) || 0,
		// How many of them a copy written elsewhere names and is kept for;
		// and how many visitors see, the page shown as it was.
		strangers:
			parseInt( root.getAttribute( 'data-labmates-strangers' ), 10 ) || 0,
		asWas: parseInt( root.getAttribute( 'data-labmates-as-was' ), 10 ) || 0,
	};
}

// Titles stepped over before a first name (SPEC §13.4), in any case, with
// or without a full stop.
const TITLES = /^(dr|prof|professor|mr|mrs|ms|miss|mx)\.?$/i;

/**
 * The first word of a name that is not a title, for "Where did Ada go?":
 * "Dr. Ada Lovell" is Ada.  The whole name when nothing else is left.  The
 * name as drawn on the page is not this.
 *
 * @param {string} name A name.
 * @return {string} Its first word.
 */
export const firstName = ( name ) =>
	name
		.trim()
		.split( /\s+/ )
		.find( ( word ) => word && ! TITLES.test( word ) ) ||
	name.trim() ||
	name;
