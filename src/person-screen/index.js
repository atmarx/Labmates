/**
 * A person's own screen in the dashboard (design/own-page.md §5): the
 * editor, for writing their page.  One panel beside it opens the People
 * page's own form (../roster/person-form.js, the same component, not a
 * copy), so nothing about a person is edited in two places.
 *
 * Loaded only on this screen (includes/people-screen.php).
 */
// WordPress's own scripts (wp-plugins, wp-editor), taken from the page as
// every @wordpress import is, never bundled: not installed, so the resolver
// cannot see them.  No package is added for them.
// eslint-disable-next-line import/no-unresolved
import { registerPlugin } from '@wordpress/plugins';
// eslint-disable-next-line import/no-unresolved
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { Button } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import PersonForm from '../roster/person-form';
import { listSections, savePerson } from '../roster/api';

const TYPE = 'labmates_person';
const PANEL = 'labmates-person-screen/labmates-about';
const REFUSALS = [
	'labmates_listing_agreement_required',
	'labmates_agreement_how_required',
	'labmates_photo_agreement_required',
];

// Kept elsewhere: the photo, blurb, section and order are the form's.
const PANELS = [
	'post-excerpt',
	'featured-image',
	'page-attributes',
	'discussion-panel',
	`taxonomy-panel-labmates_section`,
];

function About() {
	const person = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		const id = editor.getCurrentPostId();
		return {
			id,
			type: editor.getCurrentPostType(),
			status: editor.getCurrentPostAttribute( 'status' ),
			name: editor.getCurrentPostAttribute( 'title' ),
			ownPage:
				!! editor.getCurrentPostAttribute( 'meta' )?.labmates_own_page,
			listed: !! editor.getCurrentPostAttribute( 'labmates_agreement' )
				?.listed,
			error: select( 'core' ).getLastEntitySaveError(
				'postType',
				TYPE,
				id
			),
			notices: select( 'core/notices' ).getNotices(),
		};
	}, [] );
	const { receiveEntityRecords } = useDispatch( 'core' );
	const { createNotice, removeNotice } = useDispatch( 'core/notices' );
	const { removeEditorPanel, toggleEditorPanelOpened } =
		useDispatch( 'core/editor' );
	const opened = useSelect(
		( select ) => select( 'core/editor' ).isEditorPanelOpened( PANEL ),
		[]
	);
	// Someone just added here has no name: nothing to write a page about yet.
	const [ open, setOpen ] = useState( person.status === 'auto-draft' );
	const [ sections, setSections ] = useState( [] );
	const fresh = person.status === 'auto-draft';
	const isPerson = person.type === TYPE;

	useEffect( () => {
		if ( isPerson ) {
			PANELS.forEach( ( panel ) => removeEditorPanel( panel ) );
			// The editor opens only its own panels at first; ours is the point.
			if ( ! opened ) {
				toggleEditorPanelOpened( PANEL );
			}
			listSections()
				.then( setSections )
				.catch( () => {} );
		}
		// Once, when the screen is a person's.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ isPerson ] );

	const received = ( saved ) =>
		receiveEntityRecords( 'postType', TYPE, [ saved ] );
	const details = {
		label: __( 'Edit their details', 'labmates' ),
		onClick: () => setOpen( true ),
	};

	// No page yet: a line at the top of the editor, with the switch.
	useEffect( () => {
		if ( ! isPerson || fresh || person.ownPage ) {
			removeNotice( 'labmates-no-page' );
			return;
		}
		const line = sprintf(
			/* translators: %s: a person's name. */
			__(
				'%s has no page of their own yet.  What you write here is kept, and shown once you switch it on.',
				'labmates'
			),
			person.name
		);
		const turnOn = () =>
			savePerson( person.id, { meta: { labmates_own_page: true } } )
				.then( received )
				.catch( ( error ) =>
					createNotice( 'error', error.message, {
						id: 'labmates-no-page',
					} )
				);
		createNotice(
			'info',
			person.listed
				? line
				: `${ line }  ${ __(
						'They need to have agreed to be listed first.',
						'labmates'
					) }`,
			{
				id: 'labmates-no-page',
				isDismissible: false,
				actions: [
					person.listed
						? {
								label: __(
									'Give them a page of their own',
									'labmates'
								),
								onClick: turnOn,
							}
						: details,
				],
			}
		);
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ isPerson, fresh, person.ownPage, person.listed, person.name ] );

	// The screen's own Publish or Update, refused by the server's agreement
	// rule: its sentence, without core's "Publishing failed.", and the way to
	// put it right.
	useEffect( () => {
		const code = person.error?.code;
		const shown = person.notices.find( ( n ) => n.id === 'editor-save' );
		if (
			REFUSALS.includes( code ) &&
			shown?.content !== person.error.message
		) {
			createNotice( 'error', person.error.message, {
				id: 'editor-save',
				actions: [ details ],
			} );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ person.error, person.notices ] );

	if ( ! isPerson ) {
		return null;
	}
	return (
		<>
			<PluginDocumentSettingPanel
				name="labmates-about"
				title={ sprintf(
					/* translators: %s: a person's name. */
					__( 'About %s', 'labmates' ),
					fresh || ! person.name
						? __( 'them', 'labmates' )
						: person.name
				) }
			>
				<p>
					{ __(
						'Their photo, role, links and agreement are kept with your People page.',
						'labmates'
					) }
				</p>
				<Button variant="secondary" onClick={ () => setOpen( true ) }>
					{ details.label }
				</Button>
			</PluginDocumentSettingPanel>
			{ open && (
				<PersonForm
					id={ person.id }
					sections={ sections }
					shape="portrait"
					onSaved={ ( saved ) => {
						received( saved );
						setOpen( false );
					} }
					onClose={ () => setOpen( false ) }
				/>
			) }
		</>
	);
}

registerPlugin( 'labmates-person-screen', { render: About } );
