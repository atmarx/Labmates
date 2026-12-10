/**
 * The roster block.  In the editor it is the editing surface (edit.js);
 * on the page it is drawn by the server, and the post keeps only a plain
 * copy the server wrote (SPEC §10).
 */
import { registerBlockType } from '@wordpress/blocks';
import { RawHTML } from '@wordpress/element';

import metadata from './block.json';
import Edit from './edit';
import './style.css';
import './editor.css';

registerBlockType( metadata.name, {
	edit: Edit,
	// The server writes the plain copy (SPEC §10).  The editor only carries
	// it back exactly as it found it, so opening a page changes nothing.
	save: ( { attributes } ) => <RawHTML>{ attributes.copy }</RawHTML>,
} );
