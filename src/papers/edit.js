/**
 * The Papers block in the editor: the server's own drawing, fetched from
 * core's block renderer as the roster's is, and three options in the side
 * panel.  Nothing here lays papers out.
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { useSelect } from '@wordpress/data';
import { RawHTML, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * The drawing for these options.
 *
 * @param {Object}      attributes The three options.
 * @param {number|null} postId     The post being edited.
 * @return {Promise<string>} The drawing.
 */
async function fetchDrawing( attributes, postId ) {
	const { person, byYear, latest } = attributes;
	const query = [
		'context=edit',
		`attributes[person]=${ person }`,
		`attributes[byYear]=${ byYear ? 'true' : 'false' }`,
		`attributes[latest]=${ latest }`,
		...( Number.isInteger( postId ) ? [ `post_id=${ postId }` ] : [] ),
	];
	const response = await apiFetch( {
		path: `/wp/v2/block-renderer/labmates/papers?${ query.join( '&' ) }`,
	} );
	return response.rendered || '';
}

export default function Edit( { attributes, setAttributes } ) {
	const { person, byYear, latest } = attributes;
	const people = window.labmatesPapers?.people || [];
	const postId = useSelect(
		( select ) => select( 'core/editor' )?.getCurrentPostId(),
		[]
	);
	const [ drawing, setDrawing ] = useState( null );

	useEffect( () => {
		let current = true;
		setDrawing( null );
		fetchDrawing( { person, byYear, latest }, postId )
			.then( ( html ) => current && setDrawing( html ) )
			.catch( () => current && setDrawing( '' ) );
		return () => {
			current = false;
		};
	}, [ person, byYear, latest, postId ] );

	const whose = [
		{ value: '0', label: __( 'The whole group', 'labmates' ) },
		...people.map( ( one ) => ( {
			value: String( one.id ),
			label: one.name,
		} ) ),
	];
	if ( person && ! people.some( ( one ) => one.id === person ) ) {
		whose.push( {
			value: String( person ),
			label: __( 'Someone no longer shown', 'labmates' ),
		} );
	}
	const choose = ( value ) =>
		setAttributes( { person: parseInt( value, 10 ) || 0 } );

	const blockProps = useBlockProps();
	let canvas = <RawHTML>{ drawing }</RawHTML>;
	if ( drawing === null ) {
		canvas = <Spinner />;
	} else if ( drawing === '' ) {
		canvas = <p>{ __( 'The papers could not be drawn.', 'labmates' ) }</p>;
	}
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Papers', 'labmates' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Whose', 'labmates' ) }
						help={
							people.length
								? __(
										'Every paper teachPress holds, or the papers of one person on your People page, from the spellings picked for them.',
										'labmates'
									)
								: __(
										'Nobody is on your People page yet to choose.',
										'labmates'
									)
						}
						value={ String( person ) }
						options={ whose }
						onChange={ choose }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Group by year', 'labmates' ) }
						checked={ byYear }
						onChange={ ( value ) =>
							setAttributes( { byYear: value } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Only the latest', 'labmates' ) }
						help={ __(
							'Newest first.  Off lists them all, up to 300.',
							'labmates'
						) }
						checked={ latest > 0 }
						onChange={ ( value ) =>
							setAttributes( { latest: value ? 5 : 0 } )
						}
					/>
					{ latest > 0 && (
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'How many', 'labmates' ) }
							value={ latest }
							min={ 1 }
							max={ 50 }
							onChange={ ( value ) =>
								setAttributes( {
									latest: Number.isInteger( value )
										? value
										: 5,
								} )
							}
						/>
					) }
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>{ canvas }</div>
		</>
	);
}
