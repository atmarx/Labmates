/**
 * Every request the editing interface makes, in one place.  All of them go
 * through WordPress's own routes; the contract is docs/editing-api.md.  The
 * server is the boundary (SPEC §6): nothing here decides what is allowed.
 *
 * apiFetch is used directly, never core-data's entity records: an edit held
 * in core-data counts as an unsaved change to the page, and saving a person
 * must never make the page look unsaved (design §9).
 */
import apiFetch from '@wordpress/api-fetch';

const PEOPLE = '/wp/v2/labmates_person';
const SECTIONS = '/wp/v2/labmates_section';

/**
 * PHP-style query parameters, nested as core's block renderer reads them:
 * attributes[sections][]=9.
 *
 * @param {string} key   Name.
 * @param {*}      value Value.
 * @return {string[]} Encoded pairs.
 */
function pairs( key, value ) {
	if ( Array.isArray( value ) ) {
		return value.flatMap( ( item ) => pairs( `${ key }[]`, item ) );
	}
	if ( value && typeof value === 'object' ) {
		return Object.entries( value ).flatMap( ( [ name, item ] ) =>
			pairs( `${ key }[${ name }]`, item )
		);
	}
	return [
		`${ encodeURIComponent( key ) }=${ encodeURIComponent(
			String( value )
		) }`,
	];
}

/**
 * The roster as the server draws it for editing.
 *
 * @param {Object}      attributes The block's own attributes (no copy).
 * @param {number|null} postId     The page being edited, if it is one.
 * @return {Promise<string>} The drawing.
 */
export async function fetchDrawing( attributes, postId ) {
	const query = [
		'context=edit',
		...pairs( 'attributes', attributes ),
		...( Number.isInteger( postId ) ? [ `post_id=${ postId }` ] : [] ),
	];
	const response = await apiFetch( {
		path: `/wp/v2/block-renderer/labmates/roster?${ query.join( '&' ) }`,
	} );
	return response.rendered || '';
}

export const getPerson = ( id ) =>
	apiFetch( { path: `${ PEOPLE }/${ id }?context=edit` } );

/**
 * Creates or updates a person.
 *
 * @param {number|null} id   The person, or null to create one.
 * @param {Object}      body Fields.
 * @return {Promise<Object>} The person, in edit context.
 */
export const savePerson = ( id, body ) =>
	apiFetch( {
		path: id ? `${ PEOPLE }/${ id }` : PEOPLE,
		method: 'POST',
		data: body,
	} );

export const binPerson = ( id ) =>
	apiFetch( { path: `${ PEOPLE }/${ id }`, method: 'DELETE' } );

export const deletePerson = ( id, keepPhoto ) =>
	apiFetch( {
		path: `${ PEOPLE }/${ id }?force=true&labmates_keep_photo=${
			keepPhoto ? 'true' : 'false'
		}`,
		method: 'DELETE',
	} );

export const listPeople = () =>
	apiFetch( {
		path: `${ PEOPLE }?context=edit&per_page=100&status=publish,draft,pending,future,private&orderby=title&order=asc&_fields=id,title`,
	} );

export const listSections = () =>
	apiFetch( {
		path: `${ SECTIONS }?context=edit&per_page=100&_fields=id,name,meta,labmates_people`,
	} ).then( ( sections ) =>
		[ ...sections ].sort(
			( a, b ) =>
				( a.meta?.labmates_order ?? 0 ) -
					( b.meta?.labmates_order ?? 0 ) ||
				a.name.localeCompare( b.name )
		)
	);

export const saveSection = ( id, body ) =>
	apiFetch( {
		path: id ? `${ SECTIONS }/${ id }` : SECTIONS,
		method: 'POST',
		data: body,
	} );

export const deleteSection = ( id ) =>
	apiFetch( { path: `${ SECTIONS }/${ id }?force=true`, method: 'DELETE' } );

export const listPages = () =>
	apiFetch( {
		path: '/wp/v2/pages?context=edit&status=publish&per_page=100&orderby=title&order=asc&_fields=id,title',
	} );

export const getMedia = ( id ) =>
	apiFetch( {
		path: `/wp/v2/media/${ id }?context=edit&_fields=id,source_url,media_details,alt_text,mime_type,post`,
	} );

export const describeMedia = ( id, alt ) =>
	apiFetch( {
		path: `/wp/v2/media/${ id }`,
		method: 'POST',
		data: { alt_text: alt },
	} );

/**
 * Saves a new person unfinished, so that a picture can be uploaded for them
 * (SPEC §6.22).  They are seen nowhere until the form saves them, and are
 * deleted for good within a day if it never does.
 *
 * @return {Promise<Object>} The unfinished person.
 */
export const startPerson = () =>
	apiFetch( {
		path: PEOPLE,
		method: 'POST',
		data: { labmates_unfinished: true },
	} );

/**
 * Uploads a picture straight to the media library, for a person who exists
 * (perhaps only unfinished), not through the block editor's uploader, which
 * would make the page being edited its parent and so make it not this
 * person's own (SPEC §6.18).
 *
 * @param {File}   file   The file.
 * @param {number} person The person.
 * @return {Promise<Object>} The attachment.
 */
export function uploadPhoto( file, person ) {
	const body = new window.FormData();
	body.append( 'file', file, file.name );
	body.append( 'post', String( person ) );
	return apiFetch( { path: '/wp/v2/media', method: 'POST', body } );
}

/**
 * Saves several things at once through /batch/v1, 25 at a time (its limit),
 * in the order given.  More than 25 are sent as more than one batch, so
 * they are not all or nothing: moves.js orders a long renumbering so that
 * stopping part-way leaves every section in order.
 *
 * @param {Array<{path:string, body:Object}>} requests Saves.
 * @return {Promise<void>} Rejects with the first failure.
 */
export async function saveAll( requests ) {
	for ( let at = 0; at < requests.length; at += 25 ) {
		const chunk = requests.slice( at, at + 25 );
		const answer = await apiFetch( {
			path: '/batch/v1',
			method: 'POST',
			data: {
				validation: 'require-all-validate',
				requests: chunk.map( ( { path, body } ) => ( {
					method: 'POST',
					path,
					body,
				} ) ),
			},
		} );
		const failed = ( answer.responses || [] ).find(
			( response ) => ! response || response.status >= 300
		);
		if ( failed || answer.failed ) {
			throw ( failed && failed.body ) || { code: 'batch_failed' };
		}
	}
}

/**
 * teachPress's authors whose names hold a word of what was typed, each
 * with its count: one of the plugin's two routes of its own.  It is not
 * there (404) when teachPress is not ready.
 *
 * @param {string} search What was typed.
 * @return {Promise<Array<{id:number, name:string, count:number}>>} Authors.
 */
export const searchAuthors = ( search ) =>
	apiFetch( {
		path: `/labmates/v1/authors?search=${ encodeURIComponent( search ) }`,
	} );

/**
 * Brings people in, from Team Members or, given a page, from that page's
 * copy: the other of the plugin's two routes of its own.  It answers the
 * closing list
 * (docs/editing-api.md §6).
 *
 * With records, given a page: brings nobody in, and redraws that page's copy
 * from the records, dropping the people who are not in them.
 *
 * @param {number|null} page    The page whose copy to read, or null.
 * @param {boolean}     records Start the page from the records instead.
 * @return {Promise<Object>} The list.
 */
export const runImport = ( page, records = false ) =>
	apiFetch( {
		path: '/labmates/v1/import',
		method: 'POST',
		data: page ? { page, ...( records ? { records } : {} ) } : {},
	} );

/**
 * The error codes with which the server refuses to show someone without the
 * agreement it needs (labmates_agreement_refusal(), includes/editing.php).
 * The form turns each into a line beside the box to tick.
 */
export const REFUSAL = {
	listing: 'labmates_listing_agreement_required',
	how: 'labmates_agreement_how_required',
	photo: 'labmates_photo_agreement_required',
};

export const personPath = ( id ) => `${ PEOPLE }/${ id }`;
export const sectionPath = ( id ) => `${ SECTIONS }/${ id }`;
