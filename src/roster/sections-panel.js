/**
 * Sections, in the block's side panel (design §6): the list in order; each
 * row a drag handle and up and down buttons, its name editable in place, a
 * Layout select, and Remove, enabled only when it is empty.  Below, Add a
 * section.  Each change is saved at once and the roster is drawn again.
 *
 * The side panel is in the outer document, not the canvas, so the drag
 * handle here can use the browser's own drag and drop.
 */
import {
	Button,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';

import { deleteSection, saveAll, saveSection, sectionPath } from './api';

export const LAYOUTS = () => [
	{ value: 'auto', label: __( 'Automatic', 'labmates' ) },
	{ value: 'feature', label: __( 'Feature', 'labmates' ) },
	{ value: 'cards', label: __( 'Cards', 'labmates' ) },
	{ value: 'compact', label: __( 'Compact', 'labmates' ) },
	{ value: 'list', label: __( 'List', 'labmates' ) },
];

/**
 * Why a section cannot be removed.  The server counts everyone in it, those
 * in the bin too (it refuses to remove a section a binned person would come
 * back to), and the words say so.
 *
 * @param {number} people How many.
 * @return {string} The reason.
 */
const full = ( people ) =>
	sprintf(
		/* translators: %d: how many people are in the section, the bin included. */
		_n(
			'Move its %d person first, including anyone you removed in the last 30 days.',
			'Move its %d people first, including any you removed in the last 30 days.',
			people,
			'labmates'
		),
		people
	);

/**
 * One row.  The name is saved when the field is left, or on Enter.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.section  The section, from the server.
 * @param {boolean}  props.first    It is first.
 * @param {boolean}  props.last     It is last.
 * @param {Function} props.onChange ( body ) to save.
 * @param {Function} props.onMove   ( step ) up or down.
 * @param {Function} props.onRemove Delete it.
 * @param {Object}   props.drag     Drag handlers for the row.
 * @param {boolean}  props.busy     A change is being saved.
 * @return {Element} The row.
 */
function Row( {
	section,
	first,
	last,
	busy,
	onChange,
	onMove,
	onRemove,
	drag,
} ) {
	const [ name, setName ] = useState( section.name );
	const people = section.labmates_people || 0;
	const commit = () => {
		if ( name.trim() && name !== section.name ) {
			onChange( { name: name.trim() } );
		} else {
			setName( section.name );
		}
	};
	return (
		<li
			onDragOver={ drag.over }
			onDrop={ drag.drop }
			data-section={ section.id }
		>
			<div
				className="labmates-sections__row"
				role="group"
				aria-label={ section.name }
			>
				<span
					className="labmates-sections__handle"
					draggable
					onDragStart={ drag.start }
					aria-hidden="true"
					title={ __( 'Drag to reorder', 'labmates' ) }
				>
					⋮⋮
				</span>
				<TextControl
					__next40pxDefaultSize
					className="labmates-sections__name"
					hideLabelFromVision
					label={ sprintf(
						/* translators: %s: a section's name. */
						__( 'Name of %s', 'labmates' ),
						section.name
					) }
					value={ name }
					onChange={ setName }
					onBlur={ commit }
					onKeyDown={ ( event ) => {
						if ( event.key === 'Enter' ) {
							event.preventDefault();
							commit();
						}
					} }
				/>
				<div className="labmates-sections__controls">
					<SelectControl
						__next40pxDefaultSize
						className="labmates-sections__layout"
						hideLabelFromVision
						label={ sprintf(
							/* translators: %s: a section's name. */
							__( 'Layout of %s', 'labmates' ),
							section.name
						) }
						value={ section.meta?.labmates_layout || 'auto' }
						options={ LAYOUTS() }
						onChange={ ( layout ) =>
							onChange( { meta: { labmates_layout: layout } } )
						}
					/>
					<Button
						size="small"
						icon="arrow-up-alt2"
						label={ sprintf(
							/* translators: %s: a section's name. */
							__( 'Move %s up', 'labmates' ),
							section.name
						) }
						disabled={ first || busy }
						accessibleWhenDisabled
						onClick={ () => onMove( -1 ) }
					/>
					<Button
						size="small"
						icon="arrow-down-alt2"
						label={ sprintf(
							/* translators: %s: a section's name. */
							__( 'Move %s down', 'labmates' ),
							section.name
						) }
						disabled={ last || busy }
						accessibleWhenDisabled
						onClick={ () => onMove( 1 ) }
					/>
					<Button
						size="compact"
						variant="tertiary"
						isDestructive
						className="labmates-sections__remove"
						label={ sprintf(
							/* translators: %s: a section's name. */
							__( 'Remove %s', 'labmates' ),
							section.name
						) }
						// Why it cannot go is its tooltip and its description,
						// not a line that pushes the list down.
						showTooltip={ people > 0 }
						description={ people > 0 ? full( people ) : undefined }
						disabled={ people > 0 || busy }
						accessibleWhenDisabled
						onClick={ onRemove }
					>
						{ __( 'Remove', 'labmates' ) }
					</Button>
				</div>
			</div>
		</li>
	);
}

/**
 * @param {Object}   props           Props.
 * @param {Array}    props.sections  From listSections().
 * @param {Function} props.onChanged After any save: read them and draw again.
 * @return {Element} The panel's contents.
 */
export default function SectionsPanel( { sections, onChanged } ) {
	const [ added, setAdded ] = useState( '' );
	const [ problem, setProblem ] = useState( '' );
	const [ dragging, setDragging ] = useState( null );
	// One change at a time: each works from the list as the server last
	// gave it, so a second press waits for the list the first one made.
	const [ busy, setBusy ] = useState( false );
	useEffect( () => setBusy( false ), [ sections ] );

	const run = async ( work, said ) => {
		if ( busy ) {
			return;
		}
		setBusy( true );
		setProblem( '' );
		try {
			await work();
			if ( said ) {
				speak( said );
			}
		} catch ( error ) {
			const message =
				( error && error.message ) ||
				__( 'That could not be saved.', 'labmates' );
			setProblem( message );
			speak( message, 'assertive' );
		}
		onChanged();
	};

	const reorder = ( ids ) =>
		saveAll(
			ids.map( ( id, order ) => ( {
				path: sectionPath( id ),
				body: { meta: { labmates_order: order } },
			} ) )
		);

	const move = ( from, to ) => {
		const ids = sections.map( ( { id } ) => id );
		const [ id ] = ids.splice( from, 1 );
		ids.splice( to, 0, id );
		const name = sections[ from ].name;
		run(
			() => reorder( ids ),
			sprintf(
				/* translators: 1: a section's name, 2: its place, 3: how many sections. */
				__( '%1$s is now %2$d of %3$d.', 'labmates' ),
				name,
				to + 1,
				ids.length
			)
		);
	};

	return (
		<div className="labmates-sections">
			{ problem && (
				<Notice status="error" isDismissible={ false }>
					{ problem }
				</Notice>
			) }
			<ol className="labmates-sections__list" aria-busy={ busy }>
				{ sections.map( ( section, index ) => (
					<Row
						key={ section.id }
						section={ section }
						first={ index === 0 }
						last={ index === sections.length - 1 }
						busy={ busy }
						onChange={ ( body ) =>
							run( () => saveSection( section.id, body ) )
						}
						onMove={ ( step ) => move( index, index + step ) }
						onRemove={ () =>
							run(
								() => deleteSection( section.id ),
								sprintf(
									/* translators: %s: a section's name. */
									__( '%s was removed.', 'labmates' ),
									section.name
								)
							)
						}
						drag={ {
							start: ( event ) => {
								event.dataTransfer.effectAllowed = 'move';
								event.dataTransfer.setData(
									'text/plain',
									String( section.id )
								);
								setDragging( index );
							},
							over: ( event ) => {
								if ( dragging !== null ) {
									event.preventDefault();
								}
							},
							drop: ( event ) => {
								event.preventDefault();
								if ( dragging !== null && dragging !== index ) {
									move( dragging, index );
								}
								setDragging( null );
							},
						} }
					/>
				) ) }
			</ol>
			<form
				className="labmates-sections__add"
				onSubmit={ ( event ) => {
					event.preventDefault();
					const name = added.trim();
					if ( ! name ) {
						return;
					}
					setAdded( '' );
					run(
						() =>
							saveSection( null, {
								name,
								meta: {
									labmates_order: sections.length,
									labmates_layout: 'auto',
								},
							} ),
						/* translators: %s: a section's name. */
						sprintf( __( '%s was added.', 'labmates' ), name )
					);
				} }
			>
				<TextControl
					__next40pxDefaultSize
					label={ __( 'New section', 'labmates' ) }
					value={ added }
					onChange={ setAdded }
				/>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					type="submit"
					disabled={ ! added.trim() }
					accessibleWhenDisabled
				>
					{ __( 'Add a section', 'labmates' ) }
				</Button>
			</form>
		</div>
	);
}
