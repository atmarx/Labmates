/**
 * The block's own settings in the side panel (design §7), in its order:
 * Show, Alumni, Photos, Details, Sections, Asking to be removed.  Every
 * setting is a pick from a fixed list, a switch or a number; the server
 * checks each again before use (SPEC §6.2).
 */
import { InspectorControls } from '@wordpress/block-editor';
import {
	CheckboxControl,
	ComboboxControl,
	FormTokenField,
	PanelBody,
	RadioControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { listPages, listPeople } from './api';
import SectionsPanel from './sections-panel';

const choices = ( pairs ) =>
	pairs.map( ( [ value, label ] ) => ( { value, label } ) );

/**
 * @param {Object}   props                Props.
 * @param {Object}   props.attributes     Block attributes.
 * @param {Function} props.setAttributes  Setter.
 * @param {Array}    props.sections       Sections, from the server.
 * @param {Function} props.onSections     After a section changed.
 * @param {boolean}  props.removalOpen    Whether "Asking to be removed" is open.
 * @param {Function} props.setRemovalOpen Open or close it.
 * @return {Element} The panel.
 */
export default function Settings( {
	attributes,
	setAttributes,
	sections,
	onSections,
	removalOpen,
	setRemovalOpen,
} ) {
	const [ show, setShow ] = useState( () => {
		if ( attributes.people.length ) {
			return 'people';
		}
		return attributes.sections.length ? 'sections' : 'everyone';
	} );
	const [ people, setPeople ] = useState( [] );
	const [ pages, setPages ] = useState( [] );

	useEffect( () => {
		listPages()
			.then( setPages )
			.catch( () => setPages( [] ) );
	}, [] );
	useEffect( () => {
		if ( show === 'people' ) {
			listPeople()
				.then( setPeople )
				.catch( () => setPeople( [] ) );
		}
	}, [ show ] );

	const select = ( key, label, options, cast = String ) => (
		<SelectControl
			__next40pxDefaultSize
			label={ label }
			value={ String( attributes[ key ] ) }
			options={ choices( options ) }
			onChange={ ( value ) =>
				setAttributes( { [ key ]: cast( value ) } )
			}
		/>
	);
	const toggle = ( key, label ) => (
		<ToggleControl
			label={ label }
			checked={ attributes[ key ] }
			onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
		/>
	);
	const nameOf = ( person ) => person.title?.raw || String( person.id );

	return (
		<InspectorControls>
			<PanelBody title={ __( 'Show', 'labmates' ) }>
				<RadioControl
					label={ __( 'Show', 'labmates' ) }
					hideLabelFromVision
					selected={ show }
					options={ choices( [
						[ 'everyone', __( 'Everyone', 'labmates' ) ],
						[ 'sections', __( 'Chosen sections', 'labmates' ) ],
						[ 'people', __( 'Chosen people', 'labmates' ) ],
					] ) }
					onChange={ ( value ) => {
						setShow( value );
						setAttributes( {
							sections:
								value === 'sections' ? attributes.sections : [],
							people: value === 'people' ? attributes.people : [],
						} );
					} }
				/>
				{ show === 'sections' && (
					<fieldset className="labmates-settings__pick">
						<legend>
							{ __( 'Sections to show', 'labmates' ) }
						</legend>
						{ sections.map( ( section ) => (
							<CheckboxControl
								key={ section.id }
								label={ section.name }
								checked={ attributes.sections.includes(
									section.id
								) }
								onChange={ ( on ) =>
									setAttributes( {
										sections: on
											? [
													...attributes.sections,
													section.id,
												]
											: attributes.sections.filter(
													( id ) => id !== section.id
												),
									} )
								}
							/>
						) ) }
					</fieldset>
				) }
				{ show === 'people' && (
					<FormTokenField
						__next40pxDefaultSize
						label={ __( 'People to show', 'labmates' ) }
						value={ attributes.people
							.map( ( id ) =>
								people.find( ( person ) => person.id === id )
							)
							.filter( Boolean )
							.map( nameOf ) }
						suggestions={ people.map( nameOf ) }
						__experimentalExpandOnFocus
						onChange={ ( names ) =>
							setAttributes( {
								people: names
									.map( ( name ) =>
										people.find(
											( person ) =>
												nameOf( person ) === name
										)
									)
									.filter( Boolean )
									.map( ( person ) => person.id ),
							} )
						}
					/>
				) }
			</PanelBody>
			<PanelBody
				title={ __( 'Alumni', 'labmates' ) }
				initialOpen={ false }
			>
				{ select( 'alumni', __( 'Alumni', 'labmates' ), [
					[ 'list', __( 'As a list', 'labmates' ) ],
					[ 'cards', __( 'As cards', 'labmates' ) ],
					[ 'none', __( 'Not shown here', 'labmates' ) ],
				] ) }
				<ToggleControl
					label={ __( 'Group by what they were', 'labmates' ) }
					checked={ attributes.alumniGroupBy === 'section' }
					onChange={ ( on ) =>
						setAttributes( {
							alumniGroupBy: on ? 'section' : 'none',
						} )
					}
				/>
			</PanelBody>
			<PanelBody
				title={ __( 'Photos', 'labmates' ) }
				initialOpen={ false }
			>
				{ select( 'photoShape', __( 'Shape', 'labmates' ), [
					[ 'portrait', __( 'Portrait', 'labmates' ) ],
					[ 'square', __( 'Square', 'labmates' ) ],
					[ 'circle', __( 'Circle', 'labmates' ) ],
				] ) }
				{ select( 'cardSize', __( 'Size', 'labmates' ), [
					[ 'small', __( 'Small', 'labmates' ) ],
					[ 'medium', __( 'Medium', 'labmates' ) ],
					[ 'large', __( 'Large', 'labmates' ) ],
				] ) }
			</PanelBody>
			<PanelBody
				title={ __( 'Details', 'labmates' ) }
				initialOpen={ false }
			>
				{ toggle( 'showBlurb', __( 'Blurb', 'labmates' ) ) }
				{ toggle( 'showLinks', __( 'Links and email', 'labmates' ) ) }
				{ toggle( 'showYears', __( 'Alumni years', 'labmates' ) ) }
			</PanelBody>
			<PanelBody
				title={ __( 'Sections', 'labmates' ) }
				initialOpen={ false }
			>
				{ select(
					'layout',
					__( 'Layout of every section', 'labmates' ),
					[
						[ 'auto', __( 'Each section its own', 'labmates' ) ],
						[ 'feature', __( 'Feature', 'labmates' ) ],
						[ 'cards', __( 'Cards', 'labmates' ) ],
						[ 'compact', __( 'Compact', 'labmates' ) ],
						[ 'list', __( 'List', 'labmates' ) ],
					]
				) }
				<SectionsPanel sections={ sections } onChanged={ onSections } />
			</PanelBody>
			<PanelBody
				title={ __( 'Asking to be removed', 'labmates' ) }
				opened={ removalOpen }
				onToggle={ () => setRemovalOpen( ! removalOpen ) }
				className="labmates-settings__removal"
			>
				<p>
					{ __(
						'People listed here have no login.  Choose the page where someone can ask to be taken off.',
						'labmates'
					) }
				</p>
				<ComboboxControl
					__next40pxDefaultSize
					label={ __( 'Page', 'labmates' ) }
					value={
						attributes.removalPage
							? String( attributes.removalPage )
							: null
					}
					options={ pages.map( ( page ) => ( {
						value: String( page.id ),
						label: page.title?.raw || String( page.id ),
					} ) ) }
					onChange={ ( value ) =>
						setAttributes( { removalPage: Number( value ) || 0 } )
					}
				/>
			</PanelBody>
		</InspectorControls>
	);
}
