/**
 * The Papers block (SPEC §7.1).  In the editor and on the page it is the
 * server's drawing; the page keeps only teachPress's shortcode for the same
 * list, as the fallback for when Labmates is gone (fallback.js).  Offered
 * in the inserter only while teachPress is ready.
 */
import { registerBlockType } from '@wordpress/blocks';
import { RawHTML } from '@wordpress/element';

import metadata from './block.json';
import Edit from './edit';
import fallback from './fallback';
import './style.css';

registerBlockType( metadata.name, {
	...metadata,
	supports: {
		...metadata.supports,
		inserter: Boolean( window.labmatesPapers?.ready ),
	},
	edit: Edit,
	save: ( { attributes } ) => <RawHTML>{ fallback( attributes ) }</RawHTML>,
} );
