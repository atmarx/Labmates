/**
 * Removing and deleting (design §5, SPEC §9): two different things, named
 * plainly.  Whether the photo can go with them is the server's answer
 * (labmates_photo.on_delete), read with the person; when it cannot, the
 * dialog says why and names where it is still used.  So is whether they
 * are still in Team Members (labmates_team_members).
 */
import { Button, CheckboxControl, Modal } from '@wordpress/components';
import { createInterpolateElement, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * The places a photo is still used that the user may read, as words.  The
 * server counts the others (on_delete.others) without naming them.
 *
 * @param {Array} usedBy [{id, title, type}].
 * @return {string} "About the lab, Contact".
 */
export function placesOf( usedBy ) {
	const named = {
		site_logo: __( 'the site logo', 'labmates' ),
		site_icon: __( 'the site icon', 'labmates' ),
	};
	return ( usedBy || [] )
		.map( ( use ) =>
			use.type === 'setting'
				? named[ use.title ] || use.title
				: use.title || __( '(no title)', 'labmates' )
		)
		.join( ', ' );
}

/**
 * Whether someone brought in from Team Members is still there (SPEC §9):
 * deleting here does not reach it.  The server's answer, from the person
 * (labmates_team_members) or from the delete itself; printed, not decided.
 *
 * @param {Object}  teamMembers {still, used_by, others}.
 * @param {boolean} plain       Quote page titles instead of marking them.
 * @return {string} The words, with <em> around titles unless plain; '' if
 *                  they are not still there.
 */
export function stillInTeamMembers( teamMembers, plain = false ) {
	if ( ! teamMembers?.still ) {
		return '';
	}
	const places = placesOf( teamMembers.used_by );
	const others = teamMembers.others || 0;
	const title = plain ? `“${ places }”` : `<em>${ places }</em>`;
	let shown = '';
	if ( places && ! others ) {
		shown = sprintf(
			/* translators: %s: the pages that still show the old team, as "About us". */
			__( 'They are still shown on %s.', 'labmates' ),
			title
		);
	} else if ( places ) {
		shown = sprintf(
			/* translators: 1: the pages that still show the old team; 2: how many others, which the user may not see. */
			_n(
				'They are still shown on %1$s and %2$d other page.',
				'They are still shown on %1$s and %2$d other pages.',
				others,
				'labmates'
			),
			title,
			others
		);
	} else if ( others ) {
		shown = sprintf(
			/* translators: %d: how many pages still show the old team, which the user may not see. */
			_n(
				'They are still shown on %d other page.',
				'They are still shown on %d other pages.',
				others,
				'labmates'
			),
			others
		);
	}
	return [
		__(
			'They are also still in Team Members.  Remove them there too, or they may still be shown.',
			'labmates'
		),
		shown,
	]
		.filter( Boolean )
		.join( '  ' );
}

/**
 * The notice after deleting someone whose photo is still used: the places
 * the user may read by name, the rest by number.
 *
 * @param {string} name A person's name.
 * @param {Object} fate labmates_photo_fate.
 * @return {string} The notice.
 */
export function stillUsed( name, fate ) {
	const places = placesOf( fate.used_by );
	const others = fate.others || 0;
	if ( ! others ) {
		return sprintf(
			/* translators: 1: a person's name, 2: where their photo is used. */
			__(
				'%1$s was deleted.  Their photo is still on “%2$s”.',
				'labmates'
			),
			name,
			places
		);
	}
	if ( places ) {
		return sprintf(
			/* translators: 1: a person's name, 2: where their photo is used, 3: how many other places, which the user may not see. */
			_n(
				'%1$s was deleted.  Their photo is still on “%2$s” and %3$d other place.',
				'%1$s was deleted.  Their photo is still on “%2$s” and %3$d other places.',
				others,
				'labmates'
			),
			name,
			places,
			others
		);
	}
	return sprintf(
		/* translators: 1: a person's name, 2: how many places their photo is used, which the user may not see. */
		_n(
			'%1$s was deleted.  Their photo is still used in %2$d other place.',
			'%1$s was deleted.  Their photo is still used in %2$d other places.',
			others,
			'labmates'
		),
		name,
		others
	);
}

/**
 * What the dialog says about the photo instead of the tick, or null when
 * the tick is offered.
 *
 * @param {Object} onDelete labmates_photo.on_delete.
 * @return {Element|null} The line.
 */
function keptLine( onDelete ) {
	if ( onDelete.reason === 'in_use' ) {
		const places = placesOf( onDelete.used_by );
		const others = onDelete.others || 0;
		let line;
		if ( ! others ) {
			line = sprintf(
				/* translators: %s: where the photo is used, as "About the lab". */
				__(
					'Their photo is also on <em>%s</em>.  It will be kept.  If they asked for it to go, take it off that page too.',
					'labmates'
				),
				places
			);
		} else if ( places ) {
			line = sprintf(
				/* translators: 1: where the photo is used, as "About the lab"; 2: how many other places, which the user may not see. */
				_n(
					'Their photo is also on <em>%1$s</em> and %2$d other place.  It will be kept.  If they asked for it to go, take it off there too.',
					'Their photo is also on <em>%1$s</em> and %2$d other places.  It will be kept.  If they asked for it to go, take it off there too.',
					others,
					'labmates'
				),
				places,
				others
			);
		} else {
			line = sprintf(
				/* translators: %d: how many places the photo is used, which the user may not see. */
				_n(
					'Their photo is also used in %d other place.  It will be kept.  If they asked for it to go, take it off there too.',
					'Their photo is also used in %d other places.  It will be kept.  If they asked for it to go, take it off there too.',
					others,
					'labmates'
				),
				others
			);
		}
		return createInterpolateElement( line, { em: <em /> } );
	}
	if ( onDelete.reason === 'not_own' ) {
		return __(
			'Their photo was already in your library before they were added.  It will be kept.',
			'labmates'
		);
	}
	return null;
}

/**
 * @param {Object}   props          Props.
 * @param {Object}   props.person   The person, in edit context.
 * @param {boolean}  props.busy     A request is under way.
 * @param {Function} props.onRemove Remove from the page; not offered
 *                                  without it (someone already in the bin).
 * @param {Function} props.onDelete ( keepPhoto ) Delete for good.
 * @param {Function} props.onCancel Close.
 * @return {Element} The dialog.
 */
export default function RemoveDialog( {
	person,
	busy,
	onRemove,
	onDelete,
	onCancel,
} ) {
	// What deleting them for good would do to their photo, as the server
	// worked it out when the person was read.
	const photoFate = person.labmates_photo?.on_delete || {
		reason: 'no_photo',
	};
	const [ photoToo, setPhotoToo ] = useState( true );
	const name = person.title?.raw || '';
	const kept = keptLine( photoFate );
	const team = stillInTeamMembers( person.labmates_team_members );

	return (
		<Modal
			title={
				onRemove
					? sprintf(
							/* translators: %s: a person's name. */
							__( 'Remove %s', 'labmates' ),
							name
						)
					: sprintf(
							/* translators: %s: a person's name. */
							__( 'Delete %s for good', 'labmates' ),
							name
						)
			}
			onRequestClose={ onCancel }
			size="medium"
			className="labmates-remove"
		>
			{ onRemove && (
				<section
					className="labmates-remove__choice"
					aria-labelledby="labmates-remove-bin"
				>
					<h2 id="labmates-remove-bin">
						{ __( 'Remove from the page', 'labmates' ) }
					</h2>
					<p>
						{ __(
							'Off every page at once.  You can bring them back for 30 days.  Their photo stays in your media library.',
							'labmates'
						) }
					</p>
					<p>
						<em>
							{ __(
								'If they asked to be taken off, use Delete for good.',
								'labmates'
							) }
						</em>
					</p>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ onRemove }
						disabled={ busy }
						accessibleWhenDisabled
					>
						{ __( 'Remove', 'labmates' ) }
					</Button>
				</section>
			) }
			<section
				className="labmates-remove__choice"
				aria-labelledby="labmates-remove-delete"
			>
				<h2 id="labmates-remove-delete">
					{ __( 'Delete for good', 'labmates' ) }
				</h2>
				<p>
					{ __(
						'Immediate, and cannot be undone.  Use this when someone has asked to be removed.',
						'labmates'
					) }
				</p>
				{ photoFate.deleted && (
					<CheckboxControl
						label={ __( 'Delete their photo too', 'labmates' ) }
						checked={ photoToo }
						onChange={ setPhotoToo }
					/>
				) }
				{ kept && <p className="labmates-remove__kept">{ kept }</p> }
				{ team && (
					<p className="labmates-remove__team">
						{ createInterpolateElement( team, { em: <em /> } ) }
					</p>
				) }
				<Button
					__next40pxDefaultSize
					variant="primary"
					isDestructive
					onClick={ () =>
						onDelete( photoFate.deleted ? ! photoToo : false )
					}
					disabled={ busy }
					accessibleWhenDisabled
				>
					{ __( 'Delete for good', 'labmates' ) }
				</Button>
			</section>
		</Modal>
	);
}
