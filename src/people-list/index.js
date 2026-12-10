/**
 * The dashboard's People list (includes/people-screen.php): each row's
 * "Download what is held about them" and "Delete for good".
 *
 * The download is the person's own read-only field, labmates_held, read
 * once over their existing route and made into a plain text file here, in
 * the browser.  Nothing new on the server: no route, no AJAX handler.
 * Delete for good opens the same dialog as the People page, with the same
 * facts: what becomes of the photo and whether they are still in Team
 * Members.
 */
import apiFetch from '@wordpress/api-fetch';
import { createRoot, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import RemoveDialog, {
	stillInTeamMembers,
	stillUsed,
} from '../roster/remove-dialog';
import { binPerson, deletePerson } from '../roster/api';

const holder = document.createElement( 'div' );
document.body.append( holder );
const root = createRoot( holder );

/**
 * A line above the list, read out by screen readers.
 *
 * @param {string} text What to say.
 */
function say( text ) {
	let line = document.getElementById( 'labmates-list-said' );
	if ( ! line ) {
		line = document.createElement( 'div' );
		line.id = 'labmates-list-said';
		line.className = 'notice notice-info';
		line.setAttribute( 'role', 'status' );
		line.append( document.createElement( 'p' ) );
		document.querySelector( '.wp-header-end' )?.after( line );
	}
	line.firstChild.textContent = text;
}

async function download( id ) {
	const person = await apiFetch( {
		path: `/wp/v2/labmates_person/${ id }?context=edit&_fields=title,labmates_held`,
	} );
	const held = person.labmates_held;
	const url = URL.createObjectURL(
		new window.Blob( [ held.text ], { type: 'text/plain;charset=utf-8' } )
	);
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = held.file;
	document.body.append( link );
	link.click();
	link.remove();
	setTimeout( () => URL.revokeObjectURL( url ), 1000 );
	say(
		sprintf(
			/* translators: %s: a person's name. */
			__(
				'What is held about %s is downloaded.  Send this only to the person it is about, at an address you already know is theirs.',
				'labmates'
			),
			person.title.raw
		)
	);
}

function Deleting( { person } ) {
	const [ busy, setBusy ] = useState( false );
	const close = () => root.render( null );
	const name = person.title.raw;
	const failed = ( error ) => {
		setBusy( false );
		say( error.message || __( 'That could not be saved.', 'labmates' ) );
		close();
	};
	const onDelete = ( keepPhoto ) => {
		setBusy( true );
		deletePerson( person.id, keepPhoto )
			.then( ( answer ) => {
				const fate = answer.labmates_photo_fate || {};
				document.getElementById( `post-${ person.id }` )?.remove();
				say(
					[
						fate.outcome === 'in_use'
							? stillUsed( name, fate )
							: sprintf(
									/* translators: %s: a person's name. */
									__( '%s was deleted.', 'labmates' ),
									name
								),
						stillInTeamMembers(
							answer.labmates_team_members,
							true
						),
					]
						.filter( Boolean )
						.join( '  ' )
				);
				close();
			} )
			.catch( failed );
	};
	const onRemove = () => {
		setBusy( true );
		binPerson( person.id )
			.then( () => window.location.reload() )
			.catch( failed );
	};
	return (
		<RemoveDialog
			person={ person }
			busy={ busy }
			onRemove={ person.status === 'trash' ? null : onRemove }
			onDelete={ onDelete }
			onCancel={ close }
		/>
	);
}

document.addEventListener( 'click', ( event ) => {
	const held = event.target.closest?.( '[data-labmates-held]' );
	const remove = event.target.closest?.( '[data-labmates-delete]' );
	if ( held ) {
		download( held.dataset.labmatesHeld ).catch( ( error ) =>
			say( error.message )
		);
	} else if ( remove ) {
		// What the dialog needs, and not the record of everything held.
		apiFetch( {
			path: `/wp/v2/labmates_person/${ remove.dataset.labmatesDelete }?context=edit&_fields=id,title,status,labmates_photo,labmates_team_members`,
		} )
			.then( ( person ) => root.render( <Deleting person={ person } /> ) )
			.catch( ( error ) => say( error.message ) );
	}
} );
