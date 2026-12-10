/**
 * The controls laid over the server's drawing (design §1): each person's
 * toolbar and each section's Add button.  They are rendered by React into
 * the elements drawing.js planted, through portals, so they share the
 * editor's state and its stores while sitting inside the drawn markup.
 *
 * Every control's name says whose it is (design §10): "Edit Ada Example".
 *
 * The toolbar looks like the block editor's own, but is not its Toolbar
 * component: that one is a single tab stop with arrow keys inside, and
 * here each control is its own tab stop, so Tab walks every person's
 * controls in reading order (design §10).
 */
import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { createPortal } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { placeOf } from './moves';

// The block toolbar's small chevron, drawn here: the icon package is not
// one WordPress provides to plugins, and this is one path.
const CHEVRON = (
	<svg
		className="labmates-edit-tools__chevron"
		viewBox="0 0 24 24"
		width="16"
		height="16"
		aria-hidden="true"
		focusable="false"
	>
		<path d="M17.5 11.6 12 16l-5.5-4.4.9-1.2L12 14l4.5-3.6 1 1.2z" />
	</svg>
);

/**
 * @param {Object}   props          Props.
 * @param {Object}   props.person   A drawn person.
 * @param {Array}    props.sections The drawn sections.
 * @param {Function} props.onAct    ( action, person, extra ).
 * @return {Element} The toolbar, in the person's host.
 */
export function PersonTools( { person, sections, onAct } ) {
	const { section, at } = placeOf( sections, person );
	const named = ( text ) => sprintf( text, person.name );
	const movable = !! ( section && person.term );

	const toolbar = (
		<div
			className="labmates-edit-tools__bar"
			role="toolbar"
			aria-label={ named(
				/* translators: %s: a person's name. */
				__( 'Change %s', 'labmates' )
			) }
		>
			<Button
				className="labmates-edit-tools__button"
				data-labmates-tool="edit"
				aria-label={ named(
					/* translators: %s: a person's name. */
					__( 'Edit %s', 'labmates' )
				) }
				onClick={ () => onAct( 'edit', person ) }
			>
				{ __( 'Edit', 'labmates' ) }
			</Button>
			{ movable && (
				<DropdownMenu
					icon={ null }
					text={ __( 'Move', 'labmates' ) }
					label={ named(
						/* translators: %s: a person's name. */
						__( 'Move %s', 'labmates' )
					) }
					toggleProps={ {
						className: 'labmates-edit-tools__button',
						'data-labmates-tool': 'move',
						showTooltip: false,
						children: CHEVRON,
					} }
					popoverProps={ { placement: 'bottom-start' } }
				>
					{ ( { onClose } ) => (
						<>
							<MenuGroup>
								<MenuItem
									disabled={ at <= 0 }
									onClick={ () => {
										onClose();
										onAct( 'move', person, {
											term: person.term,
											index: at - 1,
										} );
									} }
								>
									{ __( 'Move earlier', 'labmates' ) }
								</MenuItem>
								<MenuItem
									disabled={ at >= section.people.length - 1 }
									onClick={ () => {
										onClose();
										onAct( 'move', person, {
											term: person.term,
											index: at + 1,
										} );
									} }
								>
									{ __( 'Move later', 'labmates' ) }
								</MenuItem>
							</MenuGroup>
							<MenuGroup label={ __( 'Move to…', 'labmates' ) }>
								{ sections
									.filter(
										( other ) =>
											other.term &&
											other.term !== person.term
									)
									.map( ( other ) => (
										<MenuItem
											key={ other.term }
											onClick={ () => {
												onClose();
												onAct( 'move', person, {
													term: other.term,
													index: other.people.length,
												} );
											} }
										>
											{ other.name }
										</MenuItem>
									) ) }
							</MenuGroup>
						</>
					) }
				</DropdownMenu>
			) }
			<Button
				className="labmates-edit-tools__button"
				data-labmates-tool="status"
				aria-label={ named(
					person.alumni
						? /* translators: %s: a person's name. */
							__( 'Bring back %s', 'labmates' )
						: /* translators: %s: a person's name. */
							__( 'Move %s to alumni', 'labmates' )
				) }
				onClick={ () =>
					onAct( person.alumni ? 'bring-back' : 'alumni', person )
				}
			>
				{ person.alumni
					? __( 'Bring back', 'labmates' )
					: __( 'To alumni', 'labmates' ) }
			</Button>
		</div>
	);
	return createPortal( toolbar, person.host );
}

/**
 * @param {Object}   props         Props.
 * @param {Object}   props.section A drawn section.
 * @param {Function} props.onAdd   ( term ).
 * @return {Element} The button, after the section's list.
 */
export function AddButton( { section, onAdd } ) {
	return createPortal(
		<Button
			variant="tertiary"
			className="labmates-edit-add__button"
			data-labmates-add={ section.term }
			onClick={ () => onAdd( section.term ) }
		>
			{ sprintf(
				/* translators: %s: a section's name, as "Graduate Students". */
				__( 'Add a person to %s', 'labmates' ),
				section.name
			) }
		</Button>,
		section.host
	);
}

/**
 * The quiet line under an alumni list that shows no photos, when some of
 * them have one (SPEC §13.7): how many, and one button that shows alumni
 * as cards.  In the editor only; the page never has it.
 *
 * @param {Object}   props         Props.
 * @param {Object}   props.place   { count, host } from readDrawing.
 * @param {Function} props.onCards () to show alumni as cards.
 * @return {Element} The line, in its place.
 */
export function AlumniPhotosLine( { place, onCards } ) {
	return createPortal(
		<p className="labmates-edit-alumni-photos__line">
			{ sprintf(
				/* translators: %d: how many former members have a photo. */
				_n(
					'%d former member has a photo this list does not show.',
					'%d former members have photos this list does not show.',
					place.count,
					'labmates'
				),
				place.count
			) }{ ' ' }
			<Button
				variant="link"
				data-labmates-alumni-cards
				onClick={ onCards }
			>
				{ __( 'Show alumni as cards', 'labmates' ) }
			</Button>
		</p>,
		place.host
	);
}
