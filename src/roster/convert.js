/**
 * "Convert to plain blocks" (SPEC §10): the roster becomes WordPress's own
 * headings, pictures, paragraphs and lists, made from the server's copy by
 * WordPress's own HTML-to-blocks conversion, so there is still one drawing.
 * None of our data attributes survive it, so the copy's reader finds
 * nobody on a converted page.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal } from '@wordpress/components';
import { getBlockType, parse, rawHandler } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';

// Our wrappers: the copy, each section, each list of people, each person,
// and the boxes inside a person.  Their contents stay; they go.
const WRAPPERS =
	'[data-labmates-copy], section.labmates-section, ul.labmates-people, .labmates-person, .labmates-person div';

/**
 * The copy as the server last wrote it into the page, for this block: the
 * same roster block, counted in order, in the page as saved.  The block's
 * own copy (as the editor loaded it) when that cannot be found.
 *
 * @param {Object} where          Where the block is.
 * @param {string} where.restBase The page's type's REST base.
 * @param {number} where.postId   The page.
 * @param {number} where.index    Which roster block in the page this is.
 * @param {number} where.count    How many roster blocks the editor holds.
 * @param {string} fallback       The block's own copy.
 * @return {Promise<string>} The copy.
 */
export async function currentCopy(
	{ restBase, postId, index, count },
	fallback
) {
	if ( ! restBase || ! Number.isInteger( postId ) ) {
		return fallback;
	}
	try {
		const saved = await apiFetch( {
			path: `/wp/v2/${ restBase }/${ postId }?context=edit&_fields=content`,
		} );
		const found = [];
		const walk = ( blocks ) =>
			blocks.forEach( ( block ) => {
				if ( block.name === 'labmates/roster' ) {
					found.push( block.attributes.copy || '' );
				}
				walk( block.innerBlocks || [] );
			} );
		walk( parse( saved.content.raw || '' ) );
		return found.length === count && found[ index ]
			? found[ index ]
			: fallback;
	} catch {
		return fallback;
	}
}

/**
 * WordPress's own blocks from a copy, with our wrappers and data
 * attributes taken out first: every data-labmates-* attribute and every
 * class of ours.
 *
 * The copy is stored text, and a copy that came with another site's pages
 * was never filtered here.  So it is read in a template's own document,
 * which loads nothing and runs nothing, as drawing.js reads the server's
 * drawing; never in the editor's live page.
 *
 * @param {string}   copy The copy.
 * @param {Document} doc  The editor's document, used only to make a template.
 * @return {Object[]} Blocks.
 */
export function plainBlocks( copy, doc ) {
	const inert = doc.createElement( 'template' ).content.ownerDocument;
	const box = inert.createElement( 'div' );
	box.innerHTML = copy;
	box.querySelectorAll( WRAPPERS ).forEach( ( element ) =>
		element.replaceWith( ...element.childNodes )
	);
	box.querySelectorAll( '*' ).forEach( ( element ) => {
		[ ...element.attributes ]
			.filter( ( { name } ) => name.startsWith( 'data-labmates' ) )
			.forEach( ( { name } ) => element.removeAttribute( name ) );
		[ ...element.classList ]
			.filter( ( name ) => /^(wp-block-)?labmates/.test( name ) )
			.forEach( ( name ) => element.classList.remove( name ) );
		if ( element.getAttribute( 'class' ) === '' ) {
			element.removeAttribute( 'class' );
		}
	} );
	return rawHandler( { HTML: box.innerHTML } ).map( ( block ) =>
		keepBrackets( block, inert )
	);
}

/**
 * A square bracket, kept as text in ordinary blocks (SPEC §13.1).
 *
 * The copy writes a person's brackets as entities, so WordPress's shortcode
 * pass over the page reads none of them.  An entity does not last in an
 * ordinary block: the editor reads it as a bracket, and writes a bracket
 * back on every save of the page from then on.  So each opening bracket in
 * text is given an element of its own, which the editor keeps and the
 * shortcode pass cannot see past; the words read exactly as typed.  In an
 * address the brackets are written as %5B and %5D, which is the same
 * address.  In any other attribute (a picture's description) there is no
 * element to give, so an invisible word joiner follows the bracket.
 */
const JOINER = '\u2060';

/**
 * An address with its square brackets written as the address allows.
 *
 * @param {string} url An address.
 * @return {string} The same address.
 */
const encodeBrackets = ( url ) =>
	url.replaceAll( '[', '%5B' ).replaceAll( ']', '%5D' );

/**
 * Rich text's HTML with every bracket kept as text.
 *
 * @param {string}   html Rich text's HTML.
 * @param {Document} doc  An inert document.
 * @return {string} The same, safe from the shortcode pass.
 */
function keepBracketsInHTML( html, doc ) {
	const box = doc.createElement( 'div' );
	box.innerHTML = html;
	box.querySelectorAll( '[href]' ).forEach( ( element ) =>
		element.setAttribute(
			'href',
			encodeBrackets( element.getAttribute( 'href' ) )
		)
	);
	const walker = doc.createTreeWalker( box, 4 /* NodeFilter.SHOW_TEXT */ );
	const texts = [];
	while ( walker.nextNode() ) {
		if ( walker.currentNode.data.includes( '[' ) ) {
			texts.push( walker.currentNode );
		}
	}
	texts.forEach( ( text ) => {
		const parts = text.data.split( '[' );
		const out = doc.createDocumentFragment();
		parts.forEach( ( part, index ) => {
			if ( index ) {
				const bracket = doc.createElement( 'span' );
				bracket.textContent = '[';
				out.append( bracket );
			}
			if ( part ) {
				out.append( doc.createTextNode( part ) );
			}
		} );
		text.replaceWith( out );
	} );
	return box.innerHTML;
}

/**
 * A block, and the blocks inside it, with every bracket kept as text.
 *
 * @param {Object}   block A block from rawHandler.
 * @param {Document} doc   An inert document.
 * @return {Object} The block.
 */
function keepBrackets( block, doc ) {
	const types = getBlockType( block.name )?.attributes || {};
	const attributes = {};
	Object.entries( block.attributes ).forEach( ( [ key, value ] ) => {
		if ( value && typeof value.toHTMLString === 'function' ) {
			const html = value.toHTMLString();
			attributes[ key ] = html.includes( '[' )
				? value.constructor.fromHTMLString(
						keepBracketsInHTML( html, doc )
					)
				: value;
		} else if ( typeof value === 'string' && value.includes( '[' ) ) {
			const { type, source } = types[ key ] || {};
			if ( type === 'rich-text' || source === 'html' ) {
				attributes[ key ] = keepBracketsInHTML( value, doc );
			} else if ( /url|href|link/i.test( key ) ) {
				attributes[ key ] = encodeBrackets( value );
			} else {
				attributes[ key ] = value.replaceAll( '[', '[' + JOINER );
			}
		} else {
			attributes[ key ] = value;
		}
	} );
	return {
		...block,
		attributes,
		innerBlocks: block.innerBlocks.map( ( inner ) =>
			keepBrackets( inner, doc )
		),
	};
}

/**
 * Asked once, in plain words.
 *
 * @param {Object}   props
 * @param {boolean}  props.busy      Converting.
 * @param {Function} props.onConvert Convert.
 * @param {Function} props.onCancel  Do nothing.
 * @return {Element} The dialog.
 */
export function ConvertDialog( { busy, onConvert, onCancel } ) {
	return (
		<Modal
			title={ __( 'Convert to plain blocks?', 'labmates' ) }
			onRequestClose={ onCancel }
			size="small"
			className="labmates-convert"
		>
			<p>
				{ __(
					'This page will stop following your People records.  It becomes ordinary headings, pictures and text that you edit by hand.  Nobody is removed from your records.',
					'labmates'
				) }
			</p>
			<div className="labmates-form__buttons">
				<Button
					__next40pxDefaultSize
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ onConvert }
				>
					{ __( 'Convert', 'labmates' ) }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ onCancel }
				>
					{ __( 'Cancel', 'labmates' ) }
				</Button>
			</div>
		</Modal>
	);
}
