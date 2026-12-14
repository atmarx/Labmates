/**
 * The roster block in the editor: the page is the editor (SPEC §5).
 *
 * One drawing, not two.  What is on screen is the server's own drawing of
 * the roster, fetched from the block renderer in editing mode and shown
 * with the real stylesheet; nothing here lays people out.  The controls are
 * laid over it (overlay.js), and after any change the drawing is fetched
 * again, so what is on screen is always what is true (design §1).
 */
import {
	BlockControls,
	BlockSettingsMenuControls,
	HeadingLevelDropdown,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Button,
	MenuItem,
	Notice,
	Spinner,
	ToolbarGroup,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	useCallback,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { speak } from '@wordpress/a11y';

import {
	binPerson,
	deletePerson,
	fetchDrawing,
	getPerson,
	listSections,
	runImport,
	saveAll,
	savePerson,
} from './api';
import ImportDialog from './import-dialog';
import RecordsDialog from './records-dialog';
import { ConvertDialog, currentCopy, plainBlocks } from './convert';
import { readDrawing } from './drawing';
import { atEnd, planMove } from './moves';
import { useDrag } from './drag';
import { AddButton, AlumniPhotosLine, PersonTools } from './overlay';
import PersonForm from './person-form';
import AlumniDialog from './alumni-dialog';
import RemoveDialog, { stillInTeamMembers, stillUsed } from './remove-dialog';
import Settings from './settings';

const ALUMNI_KEYS = [
	'labmates_status',
	'labmates_year_left',
	'labmates_now_at',
	'labmates_now_at_url',
	'labmates_role',
];

const say = ( text, name ) => sprintf( text, name );

export default function Edit( { attributes, setAttributes, clientId } ) {
	// The copy is not the server's input, and is far too long for a URL.
	const { copy: ownCopy, ...drawn } = attributes;
	const drawnKey = JSON.stringify( drawn );

	const { postId, inTemplate, restBase, rosterIndex, rosterCount } =
		useSelect(
			( select ) => {
				const editor = select( 'core/editor' );
				const type = editor?.getCurrentPostType();
				const rosters =
					select( 'core/block-editor' ).getBlocksByName(
						'labmates/roster'
					);
				return {
					postId: editor?.getCurrentPostId(),
					inTemplate: [ 'wp_template', 'wp_template_part' ].includes(
						type
					),
					restBase:
						type && select( 'core' ).getPostType( type )?.rest_base,
					rosterIndex: rosters.indexOf( clientId ),
					rosterCount: rosters.length,
				};
			},
			[ clientId ]
		);
	const { replaceBlocks } = useDispatch( 'core/block-editor' );
	const { createNotice, removeNotice } = useDispatch( noticesStore );
	const { selectBlock } = useDispatch( 'core/block-editor' );
	const interfaceStore = useDispatch( 'core/interface' );

	// The server's drawing as fetched, wrapped as { rendered } so that the
	// same markup fetched again is still a change; null until the first.
	const [ html, setHtml ] = useState( null );
	const [ problem, setProblem ] = useState( '' );
	// A redraw counter: bumping it fetches the drawing again.  It is also
	// in the portals' keys, so each redraw mounts the controls anew in
	// the new hosts.
	const [ version, setVersion ] = useState( 0 );
	// What readDrawing() made of html: a Drawing (drawing.js), laid into
	// the canvas.
	const [ layout, setLayout ] = useState( null );
	// Every section, from the REST API, for the form's select and the
	// settings; layout.sections holds only those drawn.
	const [ sections, setSections ] = useState( [] );
	// The person form's props ( { id, section, order } ), or null.
	const [ form, setForm ] = useState( null );
	// The open dialog, by kind: { kind: 'alumni', person, record },
	// { kind: 'records' }, { kind: 'import', list }, { kind: 'convert' } or
	// { kind: 'remove', record }; or null.
	const [ dialog, setDialog ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ removalOpen, setRemovalOpen ] = useState( false );
	const canvas = useRef();
	// The same Drawing as layout, for the drag handlers, which are bound
	// once and must not read an out-of-date one.
	const layoutRef = useRef( null );
	// Where focus goes after the next redraw: { person, tool, scroll } for
	// a person's toolbar button (scroll: bring them into view), or
	// { section } for a section's Add button.  Read once, then cleared.
	const focusNext = useRef( null );
	// The person last acted on, whose toolbar stays showing.
	const lastActed = useRef( null );

	const redraw = useCallback( () => setVersion( ( n ) => n + 1 ), [] );
	const readSections = useCallback(
		() =>
			listSections()
				.then( setSections )
				.catch( () => setSections( [] ) ),
		[]
	);
	useEffect( () => {
		readSections();
	}, [ readSections ] );

	// The drawing, fetched again whenever the settings or the people change.
	// A later answer wins over an earlier one still in flight.
	useEffect( () => {
		let live = true;
		fetchDrawing(
			JSON.parse( drawnKey ),
			Number.isInteger( postId ) ? postId : null
		)
			// A new object every time: a drawing that comes back the same must
			// still be laid again, to undo a drag the server refused, and so
			// focus can be put back.
			.then(
				( rendered ) =>
					live && ( setHtml( { rendered } ), setProblem( '' ) )
			)
			.catch(
				( error ) =>
					live &&
					setProblem(
						( error && error.message ) ||
							__( 'The people could not be shown.', 'labmates' )
					)
			);
		return () => {
			live = false;
		};
	}, [ drawnKey, postId, version ] );

	// Lay the drawing into the canvas, in the canvas's own document (the
	// editor's iframe, when there is one), and plant the controls' hosts.
	useLayoutEffect( () => {
		if ( html === null || ! canvas.current ) {
			return;
		}
		const read = readDrawing( html.rendered, canvas.current.ownerDocument );
		canvas.current.replaceChildren( ...( read.root ? [ read.root ] : [] ) );
		layoutRef.current = read;
		setLayout( read );
	}, [ html ] );

	// After a redraw, focus goes back where the last action said, and the
	// person last acted on keeps their toolbar showing.
	useEffect( () => {
		const next = focusNext.current;
		if ( layout && next && next.person ) {
			lastActed.current = next.person;
		}
		const last =
			layout && layout.people.find( ( p ) => p.id === lastActed.current );
		if ( last ) {
			last.element.classList.add( 'is-labmates-last' );
		}
		if ( ! layout || ! next ) {
			return;
		}
		focusNext.current = null;
		let target = null;
		if ( next.person ) {
			const person = layout.people.find( ( p ) => p.id === next.person );
			target =
				person &&
				person.host.querySelector(
					`[data-labmates-tool="${ next.tool }"]`
				);
			if ( person && next.scroll ) {
				person.element.scrollIntoView( { block: 'nearest' } );
			}
		}
		if ( ! target && next.section !== undefined ) {
			const section = layout.sections.find(
				( s ) => s.term === next.section
			);
			target = section && section.host.querySelector( 'button' );
		}
		if ( target ) {
			target.focus();
		}
	}, [ layout ] );

	// A redraw that gave up is said, once per drawing that says so.
	useEffect( () => {
		if ( layout && layout.gaveUp ) {
			createNotice(
				'warning',
				__(
					'A page could not be brought up to date after a change.  It will be tried again the next time you change anyone.',
					'labmates'
				),
				{ id: 'labmates-redraw-gave-up' }
			);
		} else if ( layout ) {
			removeNotice( 'labmates-redraw-gave-up' );
		}
	}, [ layout, createNotice, removeNotice ] );

	const failed = ( error, fallback ) =>
		createNotice( 'error', ( error && error.message ) || fallback, {
			type: 'snackbar',
		} );

	const offerUndo = ( text, undo, focus ) =>
		createNotice( 'success', text, {
			type: 'snackbar',
			actions: [
				{
					label: __( 'Undo', 'labmates' ),
					onClick: async () => {
						try {
							await undo();
						} catch ( error ) {
							failed(
								error,
								__( 'That could not be undone.', 'labmates' )
							);
						}
						focusNext.current = focus;
						redraw();
					},
				},
			],
		} );

	const sectionName = ( term ) =>
		( layout?.sections.find( ( s ) => s.term === term ) || {} ).name ||
		( sections.find( ( s ) => s.id === term ) || {} ).name ||
		'';

	// A move, by drag or by the Move menu: one batch of saves, then Undo.
	// After a drag, drag.js has already moved the element on screen; the
	// redraw at the end confirms it, or puts it back if a save failed.
	const move = async ( person, term, index, tool ) => {
		const plan = planMove(
			layout.sections,
			layout.people,
			person.id,
			term,
			index
		);
		if ( ! plan ) {
			redraw();
			return;
		}
		lastActed.current = person.id;
		focusNext.current = tool ? { person: person.id, tool } : null;
		try {
			await saveAll( plan.saves );
			const text =
				term === person.term
					? sprintf(
							/* translators: 1: a person's name, 2: a section's name. */
							__( 'Moved %1$s within %2$s.', 'labmates' ),
							person.name,
							sectionName( term )
						)
					: sprintf(
							/* translators: 1: a person's name, 2: a section's name. */
							__( 'Moved %1$s to %2$s.', 'labmates' ),
							person.name,
							sectionName( term )
						);
			offerUndo( text, () => saveAll( plan.undo ), {
				person: person.id,
				tool: tool || 'edit',
			} );
		} catch {
			failed(
				null,
				say(
					/* translators: %s: a person's name. */
					__(
						'%s could not be moved, and is back where they were.',
						'labmates'
					),
					person.name
				)
			);
		}
		redraw();
	};

	const openForm = ( id, term ) => {
		const section = layout?.sections.find( ( s ) => s.term === term );
		const orders = section
			? section.people.map(
					( other ) =>
						layout.people.find( ( p ) => p.id === other ).order
				)
			: [];
		setForm( {
			id,
			section: term || ( sections[ 0 ] && sections[ 0 ].id ) || 0,
			order: atEnd( orders ),
		} );
	};

	// A person's toolbar (overlay.js) calls this with one of: 'edit',
	// 'move' (extra: { term, index }), 'alumni' or 'bring-back'.
	const act = async ( action, person, extra ) => {
		if ( action === 'edit' ) {
			openForm( person.id );
		} else if ( action === 'move' ) {
			move( person, extra.term, extra.index, 'move' );
		} else if ( action === 'alumni' ) {
			try {
				const record = await getPerson( person.id );
				setDialog( { kind: 'alumni', person, record } );
			} catch ( error ) {
				failed(
					error,
					__( 'This person could not be read.', 'labmates' )
				);
			}
		} else if ( action === 'bring-back' ) {
			try {
				await savePerson( person.id, {
					meta: { labmates_status: 'current' },
				} );
				focusNext.current = { person: person.id, tool: 'status' };
				offerUndo(
					say(
						/* translators: %s: a person's name. */
						__( '%s was brought back.', 'labmates' ),
						person.name
					),
					() =>
						savePerson( person.id, {
							meta: { labmates_status: 'alumni' },
						} ),
					{ person: person.id, tool: 'status' }
				);
			} catch ( error ) {
				failed( error, __( 'That could not be saved.', 'labmates' ) );
			}
			redraw();
		}
	};

	const toAlumni = async ( meta ) => {
		const { person, record } = dialog;
		const before = {};
		ALUMNI_KEYS.forEach(
			( key ) => ( before[ key ] = record.meta[ key ] )
		);
		setBusy( true );
		try {
			await savePerson( person.id, { meta } );
			setDialog( null );
			focusNext.current = { person: person.id, tool: 'status' };
			offerUndo(
				say(
					/* translators: %s: a person's name. */
					__( '%s is now in Alumni.', 'labmates' ),
					person.name
				),
				() => savePerson( person.id, { meta: before } ),
				{ person: person.id, tool: 'status' }
			);
		} catch ( error ) {
			failed( error, __( 'That could not be saved.', 'labmates' ) );
		}
		setBusy( false );
		redraw();
	};

	// Brings people in from Team Members, or from this page's copy, then
	// shows the list it ends with; the roster redraws (and sections are read
	// again) once it is closed.  Or, with records, brings nobody in and has
	// the server redraw this page's copy from the records.  Either way the
	// editor then carries the page's new copy, so saving the page does not
	// put the old one back.
	const bringIn = async ( page, records = false ) => {
		setBusy( true );
		setDialog( null );
		try {
			const list = await runImport( page, records );
			if ( page ) {
				setAttributes( {
					copy: await currentCopy(
						{
							restBase,
							postId,
							index: rosterIndex,
							count: rosterCount,
						},
						ownCopy
					),
				} );
			}
			if ( records ) {
				redraw();
			} else {
				setDialog( { kind: 'import', list } );
			}
		} catch ( error ) {
			failed( error, __( 'They could not be brought in.', 'labmates' ) );
		}
		setBusy( false );
	};

	const removed = ( record ) => {
		setDialog( null );
		setForm( null );
		const term = ( record.labmates_section || [] )[ 0 ];
		focusNext.current = { section: term };
		redraw();
	};

	const remove = async () => {
		const { record } = dialog;
		const name = record.title.raw;
		setBusy( true );
		try {
			await binPerson( record.id );
			offerUndo(
				say(
					/* translators: %s: a person's name. */
					__( '%s was removed.', 'labmates' ),
					name
				),
				() => savePerson( record.id, { status: record.status } ),
				{ person: record.id, tool: 'edit' }
			);
			removed( record );
		} catch ( error ) {
			failed( error, __( 'That could not be saved.', 'labmates' ) );
		}
		setBusy( false );
	};

	const deleteForGood = async ( keepPhoto ) => {
		const { record } = dialog;
		const name = record.title.raw;
		setBusy( true );
		try {
			const answer = await deletePerson( record.id, keepPhoto );
			const fate = answer.labmates_photo_fate || {};
			// No Undo: it cannot be undone, and the notice does not offer it.
			createNotice(
				'success',
				[
					fate.outcome === 'in_use'
						? stillUsed( name, fate )
						: say(
								/* translators: %s: a person's name. */
								__( '%s was deleted.', 'labmates' ),
								name
							),
					stillInTeamMembers( answer.labmates_team_members, true ),
				]
					.filter( Boolean )
					.join( '  ' ),
				{ type: 'snackbar' }
			);
			removed( record );
		} catch ( error ) {
			failed( error, __( 'That could not be saved.', 'labmates' ) );
		}
		setBusy( false );
	};

	const saved = ( person, note ) => {
		const name = person.title.raw;
		setForm( null );
		focusNext.current = { person: person.id, tool: 'edit', scroll: true };
		createNotice(
			'success',
			person.status === 'publish'
				? say(
						/* translators: %s: a person's name. */
						__( '%s is on your People page.', 'labmates' ),
						name
					)
				: say(
						/* translators: %s: a person's name. */
						__( '%s is saved and hidden.', 'labmates' ),
						name
					),
			{ type: 'snackbar' }
		);
		if ( note ) {
			createNotice( 'warning', note, { type: 'snackbar' } );
		}
		redraw();
	};

	// Dragging is on only while no form or dialog is open over the page.
	const quiet = ! form && ! dialog;
	useDrag(
		canvas,
		layoutRef,
		( id, term, index ) => {
			const person = layoutRef.current.people.find(
				( p ) => p.id === id
			);
			move( person, term, index, null );
		},
		( id ) => openForm( id ),
		quiet && !! layout?.editing
	);

	const chooseRemovalPage = () => {
		selectBlock( clientId );
		interfaceStore?.enableComplementaryArea?.( 'core', 'edit-post/block' );
		setRemovalOpen( true );
		// The sidebar opens and renders the setting after this; wait for
		// it.  The settings are in the outer document, not the canvas's
		// iframe, so they are looked for there.
		window.setTimeout( () => {
			const input = window.document.querySelector(
				'.labmates-settings__removal input'
			);
			if ( input ) {
				input.focus();
			}
		}, 300 );
	};

	const empty = layout && layout.editing && ! layout.people.length;

	// One editor change, so one Undo makes it a roster again; nothing is
	// saved until the page is.
	const convert = async () => {
		setBusy( true );
		const copy = await currentCopy(
			{ restBase, postId, index: rosterIndex, count: rosterCount },
			ownCopy
		);
		setBusy( false );
		setDialog( null );
		if ( ! copy ) {
			failed(
				null,
				__(
					'Save the page first: there is nothing yet to convert.',
					'labmates'
				)
			);
			return;
		}
		replaceBlocks( clientId, plainBlocks( copy, window.document ) );
	};

	return (
		<div { ...useBlockProps( { className: 'is-labmates-editing' } ) }>
			<BlockControls group="block">
				<ToolbarGroup>
					<HeadingLevelDropdown
						options={ [ 2, 3 ] }
						value={ attributes.headingLevel }
						onChange={ ( headingLevel ) =>
							setAttributes( { headingLevel } )
						}
					/>
				</ToolbarGroup>
			</BlockControls>
			<BlockSettingsMenuControls>
				{ ( { selectedClientIds, onClose } ) =>
					selectedClientIds.length === 1 &&
					selectedClientIds[ 0 ] === clientId && (
						<MenuItem
							onClick={ () => {
								onClose();
								setDialog( { kind: 'convert' } );
							} }
						>
							{ __( 'Convert to plain blocks', 'labmates' ) }
						</MenuItem>
					)
				}
			</BlockSettingsMenuControls>
			<Settings
				attributes={ attributes }
				setAttributes={ setAttributes }
				sections={ sections }
				onSections={ () => {
					readSections();
					redraw();
				} }
				removalOpen={ removalOpen }
				setRemovalOpen={ setRemovalOpen }
			/>
			{ inTemplate && ! ownCopy && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'This roster is in a template from the theme’s files, so it has no plain copy: if the plugin stops, nothing shows here. Saving the template here gives it one.',
						'labmates'
					) }
				</Notice>
			) }
			{ problem && (
				<Notice status="error" isDismissible={ false }>
					{ problem }
				</Notice>
			) }
			{ html === null && ! problem && <Spinner /> }
			{ layout && layout.firstRunStrangers > 0 && (
				<p className="labmates-edit-as-was">
					<strong>
						{ sprintf(
							/* translators: %d: how many people the page shows who are not in the records. */
							_n(
								'Visitors see this page as it was before Labmates arrived.  It shows %d person who is not in your records.',
								'Visitors see this page as it was before Labmates arrived.  It shows %d people who are not in your records.',
								layout.firstRunStrangers,
								'labmates'
							),
							layout.firstRunStrangers
						) }
					</strong>{ ' ' }
					{ __(
						'If you bring them in, they arrive hidden, so this page will show none of them until each has agreed.',
						'labmates'
					) }
				</p>
			) }
			{ /* keptStrangers counts everyone the page names who is not in
			the records; copyCandidates leaves out anyone brought in before.
			So the first is the truer count, when there is one. */ }
			{ layout &&
				( layout.copyCandidates > 0 || layout.keptStrangers > 0 ) && (
					<div className="labmates-edit-found">
						<p>
							<em>
								{ sprintf(
									/* translators: %d: how many people this page names who are not in the records. */
									_n(
										'Found %d person on this page who is not in your records.',
										'Found %d people on this page who are not in your records.',
										layout.keptStrangers ||
											layout.copyCandidates,
										'labmates'
									),
									layout.keptStrangers ||
										layout.copyCandidates
								) }
							</em>{ ' ' }
							{ layout.copyCandidates > 0 && (
								<Button
									__next40pxDefaultSize
									variant="secondary"
									isBusy={ busy }
									disabled={ busy }
									data-labmates-from-page
									onClick={ () => bringIn( postId ) }
								>
									{ __( 'Bring them in', 'labmates' ) }
								</Button>
							) }{ ' ' }
							{ layout.keptStrangers > 0 && (
								<Button
									__next40pxDefaultSize
									variant="tertiary"
									disabled={ busy }
									data-labmates-records
									onClick={ () =>
										setDialog( { kind: 'records' } )
									}
								>
									{ __(
										'Use your records instead',
										'labmates'
									) }
								</Button>
							) }
						</p>
						<p className="labmates-edit-found__how">
							{ __(
								'To take one of them off this page: bring them in, then delete them for good, which also takes them out of the page.  Or convert the page to plain blocks and delete the text.',
								'labmates'
							) }
						</p>
					</div>
				) }
			{ empty && (
				<div className="labmates-edit-empty">
					<p className="labmates-edit-empty__title">
						<strong>
							{ __(
								'Your people page starts here.',
								'labmates'
							) }
						</strong>
					</p>
					<Button
						__next40pxDefaultSize
						variant="primary"
						data-labmates-first
						onClick={ () =>
							openForm( null, sections[ 0 ] && sections[ 0 ].id )
						}
					>
						{ __( 'Add your first person', 'labmates' ) }
					</Button>
					{ layout.toImport > 0 && (
						<p className="labmates-edit-empty__import">
							<em>
								{ sprintf(
									/* translators: %d: how many people Team Members holds that are not yet here. */
									_n(
										'Found %d person in Team Members.',
										'Found %d people in Team Members.',
										layout.toImport,
										'labmates'
									),
									layout.toImport
								) }
							</em>{ ' ' }
							<Button
								__next40pxDefaultSize
								variant="secondary"
								isBusy={ busy }
								disabled={ busy }
								data-labmates-import
								onClick={ () => bringIn( null ) }
							>
								{ __( 'Bring them in', 'labmates' ) }
							</Button>
						</p>
					) }
				</div>
			) }
			<div
				ref={ canvas }
				className="labmates-edit-canvas"
				hidden={ !! empty }
			/>
			{ layout &&
				layout.people.map( ( person ) => (
					<PersonTools
						key={ `p${ person.id }-${ version }` }
						person={ person }
						sections={ layout.sections }
						onAct={ act }
					/>
				) ) }
			{ layout &&
				layout.sections
					.filter( ( section ) => section.term )
					.map( ( section ) => (
						<AddButton
							key={ `s${ section.term }-${ version }` }
							section={ section }
							onAdd={ ( term ) => openForm( null, term ) }
						/>
					) ) }
			{ layout &&
				layout.alumniPhotos &&
				layout.alumniPhotos.count > 0 && (
					<AlumniPhotosLine
						key={ `alumni-photos-${ version }` }
						place={ layout.alumniPhotos }
						onCards={ () => {
							// The button goes with the list: focus goes to the
							// first former member, now on a card.
							const first = layout.people.find(
								( p ) => p.alumni
							);
							focusNext.current = first
								? { person: first.id, tool: 'edit' }
								: null;
							setAttributes( { alumni: 'cards' } );
							speak(
								__(
									'Alumni are shown as cards now.',
									'labmates'
								)
							);
						} }
					/>
				) }
			{ layout && layout.removalMissing && ! empty && (
				<p className="labmates-edit-nudge">
					<Button variant="link" onClick={ chooseRemovalPage }>
						{ __(
							'Choose where someone can ask to be removed →',
							'labmates'
						) }
					</Button>
				</p>
			) }
			{ form && (
				<PersonForm
					{ ...form }
					sections={ sections }
					shape={ attributes.photoShape }
					onSaved={ saved }
					onClose={ () => {
						focusNext.current = form.id
							? { person: form.id, tool: 'edit' }
							: { section: form.section };
						setForm( null );
						redraw();
					} }
					onRemove={ ( record ) =>
						setDialog( { kind: 'remove', record } )
					}
				/>
			) }
			{ dialog && dialog.kind === 'alumni' && (
				<AlumniDialog
					name={ dialog.person.name }
					role={ dialog.record.meta.labmates_role || '' }
					busy={ busy }
					onMove={ toAlumni }
					onCancel={ () => setDialog( null ) }
				/>
			) }
			{ dialog && dialog.kind === 'records' && (
				<RecordsDialog
					onUse={ () => bringIn( postId, true ) }
					onCancel={ () => setDialog( null ) }
				/>
			) }
			{ dialog && dialog.kind === 'import' && (
				<ImportDialog
					list={ dialog.list }
					onClose={ () => {
						setDialog( null );
						readSections();
						redraw();
					} }
				/>
			) }
			{ dialog && dialog.kind === 'convert' && (
				<ConvertDialog
					busy={ busy }
					onConvert={ convert }
					onCancel={ () => setDialog( null ) }
				/>
			) }
			{ dialog && dialog.kind === 'remove' && (
				<RemoveDialog
					person={ dialog.record }
					busy={ busy }
					onRemove={ remove }
					onDelete={ deleteForGood }
					onCancel={ () => setDialog( null ) }
				/>
			) }
		</div>
	);
}
