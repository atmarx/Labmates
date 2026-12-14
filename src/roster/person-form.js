/**
 * The person form (design §2): one form, opened over the page, for adding
 * and editing.  Saving saves the person at once through the REST API; the
 * page is not touched and does not become unsaved (design §9).
 *
 * Whether someone may be shown is the server's decision (SPEC §6, §9).  The
 * form sends what was ticked and, when the server refuses, turns its error
 * code into the outlined box, the moved focus and the one line.
 */
import {
	Button,
	CheckboxControl,
	Modal,
	Notice,
	RadioControl,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import {
	createInterpolateElement,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';

import {
	REFUSAL,
	deletePerson,
	describeMedia,
	getMedia,
	getPerson,
	savePerson,
	startPerson,
} from './api';
import { AlumniFields } from './alumni-dialog';
import { firstName } from './drawing';
import LinksField from './links-field';
import PapersField from './papers-field';
import PhotoField, { PhotoNotes, pictureOf } from './photo-field';
import DiscardDialog from './discard-dialog';

// A blurb this many characters long or more gets the "Long for a card"
// line under it.
const LONG = 240;

// The switch's reason.  The server refuses in the same words
// (labmates_own_page_agreement_required), which the form then shows as its
// problem line.
const NEEDS_AGREEMENT = () =>
	__( 'They need to have agreed to be listed first.', 'labmates' );

/**
 * Flags a control as refused, and ties it to the line that says why, so the
 * refusal is not carried by the red outline alone.
 *
 * @param {boolean} refused Whether it is.
 * @param {string}  line    The id of the line.
 * @return {Object} Props for the input.
 */
const invalid = ( refused, line ) =>
	refused ? { 'aria-invalid': true, 'aria-describedby': line } : {};

/* translators: %s: a person's name. */
const photoOf = ( name ) => sprintf( __( 'Photo of %s', 'labmates' ), name );

const EMPTY = {
	name: '',
	role: '',
	section: 0,
	blurb: '',
	links: [],
	pronouns: '',
	email: '',
	showEmail: false,
	yearJoined: '',
	alumni: false,
	nowAt: '',
	nowAtUrl: '',
	yearLeft: '',
	hidden: false,
	ownPage: false,
	papers: [],
	listed: false,
	how: '',
	photoOk: false,
	// A PhotoState (photo-field.js), or null for none.
	photo: null,
	alt: '',
	// The description is still the default, "Photo of {name}", and follows
	// the name as it is typed.  It is then sent as '', so the server draws
	// its own default (labmates_draw_photo()) in the site's language, and
	// it keeps following the name.
	altFollows: true,
};

/**
 * The form's state from a person as the REST API gives them.
 *
 * @param {Object}      person The person, in edit context.
 * @param {Object|null} media  Their photo.
 * @return {Object} State.
 */
function stateOf( person, media ) {
	const meta = person.meta || {};
	const agreement = person.labmates_agreement || {};
	const photoStatus = person.labmates_photo || {};
	// Someone the dashboard's "Add person" just started: WordPress names
	// them "Auto Draft"; nobody has said anything about them yet.
	const isAutoDraft = person.status === 'auto-draft';
	const name = isAutoDraft ? '' : ( person.title?.raw ?? '' );
	const alt = media ? media.alt_text || '' : '';
	return {
		...EMPTY,
		name,
		role: meta.labmates_role || '',
		section: ( person.labmates_section || [] )[ 0 ] || 0,
		blurb: person.excerpt?.raw ?? '',
		links: meta.labmates_links || [],
		pronouns: meta.labmates_pronouns || '',
		email: meta.labmates_email || '',
		showEmail: !! meta.labmates_show_email,
		yearJoined: meta.labmates_year_joined
			? String( meta.labmates_year_joined )
			: '',
		alumni: meta.labmates_status === 'alumni',
		nowAt: meta.labmates_now_at || '',
		nowAtUrl: meta.labmates_now_at_url || '',
		yearLeft: meta.labmates_year_left
			? String( meta.labmates_year_left )
			: '',
		hidden: ! isAutoDraft && person.status !== 'publish',
		ownPage: !! meta.labmates_own_page,
		papers: meta.labmates_papers || [],
		listed: !! agreement.listed,
		how: agreement.how || '',
		photoOk: !! agreement.photo,
		photo: media
			? {
					...pictureOf( media ),
					uploadedNow: false,
					library: ! photoStatus.own,
					checked: !! photoStatus.checked,
					reason: photoStatus.reason || '',
				}
			: null,
		alt: alt || photoOf( name ),
		altFollows: ! alt || alt === photoOf( name ),
	};
}

/**
 * @param {Object}      props          Props.
 * @param {number|null} props.id       The person, or null to add one.
 * @param {number}      props.section  The section to preset, when adding.
 * @param {number}      props.order    Where a new person goes in it.
 * @param {Array}       props.sections [{id, name}].
 * @param {string}      props.shape    The block's photo shape.
 * @param {Function}    props.onSaved  ( person, note ) after a save; note
 *                                     is a line to say once, or ''.
 * @param {Function}    props.onClose  () on Cancel or close.
 * @param {Function}    props.onRemove ( person ) for "Remove {first name}…".
 * @return {Element} The form.
 */
export default function PersonForm( {
	id,
	section,
	order,
	sections,
	shape,
	onSaved,
	onClose,
	onRemove,
} ) {
	// Three views of one person.  loaded: the form's state as it was
	// opened, the baseline for "unsaved changes".  state: the form as it is
	// now.  record: the person as the REST API last gave them (null when
	// adding), for what the form does not edit, such as the agreement on
	// record.
	const [ loaded, setLoaded ] = useState( id ? null : { ...EMPTY, section } );
	const [ state, setState ] = useState( loaded );
	const [ record, setRecord ] = useState( null );
	const [ more, setMore ] = useState( false );
	const [ refusal, setRefusal ] = useState( '' );
	const [ problem, setProblem ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ asking, setAsking ] = useState( false );
	const nameRef = useRef();
	const agreeRef = useRef();
	const photoAgreeRef = useRef();
	// Someone new, saved unfinished when their first photo is uploaded.
	const unfinished = useRef( null );

	// An existing person is read from the server, with their photo's status.
	useEffect( () => {
		if ( ! id ) {
			return;
		}
		let live = true;
		( async () => {
			try {
				const person = await getPerson( id );
				const media = person.featured_media
					? await getMedia( person.featured_media ).catch(
							() => null
						)
					: null;
				if ( live ) {
					const next = stateOf( person, media );
					setRecord( person );
					setLoaded( next );
					setState( next );
					setMore(
						!! (
							next.pronouns ||
							next.email ||
							next.yearJoined ||
							next.ownPage ||
							next.papers.length ||
							next.hidden
						)
					);
				}
			} catch ( error ) {
				if ( live ) {
					setProblem(
						error.message ||
							__( 'This person could not be read.', 'labmates' )
					);
				}
			}
		} )();
		return () => {
			live = false;
		};
	}, [ id ] );

	useEffect( () => {
		if ( state && nameRef.current ) {
			nameRef.current.focus();
		}
		// Focus the name once, when the form has something in it.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ !! state ] );

	const set = ( change ) => {
		setState( ( now ) => {
			const next = { ...now, ...change };
			if ( 'name' in change && now.altFollows ) {
				next.alt = photoOf( change.name );
			}
			return next;
		} );
		setRefusal( '' );
	};

	// The person a photo is uploaded for.  Someone new is saved unfinished
	// now, once, and not before a photo is on its way (SPEC §6.22).
	const forPerson = async () => {
		if ( id ) {
			return id;
		}
		if ( ! unfinished.current ) {
			unfinished.current = startPerson().then( ( made ) => made.id );
		}
		try {
			return await unfinished.current;
		} catch ( error ) {
			unfinished.current = null;
			throw error;
		}
	};

	// Leaving without saving: someone new who was started goes for good, at
	// once, with every picture uploaded for them.
	const leave = () => {
		if ( unfinished.current ) {
			unfinished.current
				.then( ( started ) => deletePerson( started, false ) )
				.catch( () => {} );
			unfinished.current = null;
		}
		onClose();
	};

	const dirty = JSON.stringify( state ) !== JSON.stringify( loaded );
	const close = () => ( dirty ? setAsking( true ) : leave() );

	// The server's refusal, turned into the design's one line, with focus
	// moved to what needs ticking.
	const refuse = ( code ) => {
		const lines = {
			// Spoken, so the <em> goes; the line on screen keeps it
			// (createInterpolateElement, below).
			[ REFUSAL.listing ]: __(
				'Tick this once they have agreed — or switch on <em>Hidden</em> to save without showing them.',
				'labmates'
			).replace( /<\/?em>/g, '' ),
			[ REFUSAL.how ]: __( 'Say how they agreed.', 'labmates' ),
			[ REFUSAL.photo ]: __(
				'Tick this once they have agreed to the photo — or switch on Hidden to save without showing them.',
				'labmates'
			),
		};
		setRefusal( code );
		speak( lines[ code ], 'assertive' );
		window.requestAnimationFrame( () => {
			const box =
				code === REFUSAL.photo
					? photoAgreeRef.current
					: agreeRef.current;
			const input =
				box &&
				box.querySelector(
					code === REFUSAL.how
						? 'input[type="radio"]'
						: 'input[type="checkbox"]'
				);
			if ( input ) {
				input.focus();
			}
			// The whole box and its line in sight, clear of the buttons.
			if ( box ) {
				box.scrollIntoView( { block: 'nearest' } );
			}
		} );
		return lines[ code ];
	};

	const save = async () => {
		setSaving( true );
		setProblem( '' );
		const photo = state.photo;
		try {
			// The description first, so the redraw the save starts has it.
			if ( photo && ! photo.library ) {
				// '' while the description follows the name (see EMPTY).
				const wanted = state.altFollows ? '' : state.alt;
				// Gone with an unfinished person who was swept: the save
				// below says so.
				const media = await getMedia( photo.id ).catch( () => null );
				if ( media && ( media.alt_text || '' ) !== wanted ) {
					await describeMedia( photo.id, wanted );
				}
			}
			const body = {
				title: state.name,
				excerpt: state.blurb,
				status: state.hidden ? 'draft' : 'publish',
				featured_media: photo ? photo.id : 0,
				labmates_section: state.section
					? [ Number( state.section ) ]
					: [],
				meta: {
					labmates_role: state.role,
					labmates_links: state.links,
					labmates_pronouns: state.pronouns,
					labmates_email: state.email,
					labmates_show_email: state.showEmail,
					labmates_year_joined: Number( state.yearJoined ) || 0,
					labmates_own_page: state.ownPage,
					labmates_papers: state.papers,
					// A former member's three, as the dialog asked them.
					...( state.alumni
						? {
								labmates_now_at: state.nowAt,
								labmates_now_at_url: state.nowAtUrl,
								labmates_year_left:
									Number( state.yearLeft ) || 0,
							}
						: {} ),
				},
			};
			if ( ! id ) {
				body.menu_order = order;
			}
			// Someone new with a photo was started unfinished; this save
			// finishes them.
			const started = id ? null : await unfinished.current;
			// The agreement is sent when it is shown and ticked, or to untick
			// one on record; otherwise what is on record stands.
			const onRecord = !! record?.labmates_agreement?.listed;
			if ( ! state.hidden && ( state.listed || onRecord ) ) {
				body.labmates_agreement = {
					listed: state.listed,
					how: state.how,
					...( photo ? { photo: state.photoOk } : {} ),
				};
			}
			let saved;
			let note = '';
			try {
				saved = await savePerson( id || started, body );
			} catch ( error ) {
				const status = error && error.data && error.data.status;
				if ( ! started || ( status !== 404 && status !== 410 ) ) {
					throw error;
				}
				// The unfinished person was swept away, photo and all: make
				// them again from what was typed, without the photo.
				const remade = { ...body, featured_media: 0 };
				if ( body.labmates_agreement ) {
					remade.labmates_agreement = { ...body.labmates_agreement };
					delete remade.labmates_agreement.photo;
				}
				saved = await savePerson( null, remade );
				note = __(
					'The photo was not kept.  Choose it again.',
					'labmates'
				);
			}
			unfinished.current = null;
			setSaving( false );
			onSaved( saved, note );
		} catch ( error ) {
			setSaving( false );
			const code = error && error.code;
			if ( Object.values( REFUSAL ).includes( code ) ) {
				refuse( code );
				return;
			}
			const message =
				( error && error.message ) ||
				__( 'This person could not be saved.', 'labmates' );
			setProblem( message );
			speak( message, 'assertive' );
		}
	};

	const title = id
		? ( loaded && loaded.name ) || __( 'Loading…', 'labmates' )
		: __( 'Add a person', 'labmates' );

	// Published with no agreement on record: carried over by an import, or
	// waiting.  The form says that nobody has recorded one.
	const publishedWithoutAgreement =
		id &&
		record &&
		record.status === 'publish' &&
		! record.labmates_agreement?.listed;
	// Their photo, as saved, with no record that they agreed to it: the page
	// shows their initials until the box is ticked.
	const photoUnrecorded =
		!! record?.featured_media &&
		state?.photo?.id === record.featured_media &&
		! record.labmates_agreement?.photo &&
		! record.labmates_agreement?.photo_carried;
	const blurbLength = state ? state.blurb.length : 0;

	return (
		<>
			<Modal
				title={ title }
				onRequestClose={ close }
				focusOnMount={ false }
				shouldCloseOnClickOutside={ false }
				className="labmates-form"
				size="medium"
			>
				{ problem && (
					<Notice status="error" isDismissible={ false }>
						{ problem }
					</Notice>
				) }
				{ ! state && ! problem && <Spinner /> }
				{ state && (
					<form
						onSubmit={ ( event ) => {
							event.preventDefault();
							if ( state.name.trim() && ! saving ) {
								save();
							}
						} }
					>
						<div className="labmates-form__top">
							<PhotoField
								photo={ state.photo }
								forPerson={ forPerson }
								shape={ shape }
								name={ state.name }
								alt={ state.alt }
								onChange={ ( photo ) =>
									// Another photo needs agreeing to again.
									set( { photo, photoOk: false } )
								}
								onError={ ( message ) => {
									setProblem( message );
									speak( message, 'assertive' );
								} }
							/>
							<div className="labmates-form__who">
								<TextControl
									__next40pxDefaultSize
									ref={ nameRef }
									label={ __( 'Name', 'labmates' ) }
									value={ state.name }
									onChange={ ( name ) => set( { name } ) }
									required
								/>
								<TextControl
									__next40pxDefaultSize
									label={ __( 'Role', 'labmates' ) }
									placeholder={ __(
										'PhD candidate, Lab manager, Professor of…',
										'labmates'
									) }
									value={ state.role }
									onChange={ ( role ) => set( { role } ) }
								/>
							</div>
						</div>
						{ state.photo && (
							<PhotoNotes
								photo={ state.photo }
								alt={ state.alt }
								onAlt={ ( alt ) =>
									set( { alt, altFollows: false } )
								}
							/>
						) }
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Section', 'labmates' ) }
							value={ String( state.section ) }
							options={ sections.map(
								( { id: term, name } ) => ( {
									value: String( term ),
									label: name,
								} )
							) }
							onChange={ ( value ) =>
								set( { section: Number( value ) } )
							}
						/>
						{ state.alumni && (
							<AlumniFields
								nowAt={ state.nowAt }
								link={ state.nowAtUrl }
								year={ state.yearLeft }
								onChange={ ( change ) =>
									set( {
										...( 'nowAt' in change
											? { nowAt: change.nowAt }
											: {} ),
										...( 'link' in change
											? { nowAtUrl: change.link }
											: {} ),
										...( 'year' in change
											? { yearLeft: change.year }
											: {} ),
									} )
								}
							/>
						) }
						<TextareaControl
							rows={ 3 }
							label={ __( 'A sentence or two', 'labmates' ) }
							value={ state.blurb }
							onChange={ ( blurb ) => set( { blurb } ) }
							help={
								blurbLength >= LONG
									? sprintf(
											/* translators: %d: how many characters. */
											_n(
												'%d character.  Long for a card.  The rest can go on their own page.',
												'%d characters.  Long for a card.  The rest can go on their own page.',
												blurbLength,
												'labmates'
											),
											blurbLength
										)
									: undefined
							}
						/>
						<LinksField
							links={ state.links }
							onChange={ ( links ) => set( { links } ) }
						/>

						<Button
							variant="link"
							aria-expanded={ more }
							onClick={ () => setMore( ! more ) }
							className="labmates-form__more"
						>
							{ __( 'More about them', 'labmates' ) }
						</Button>
						{ more && (
							<div className="labmates-form__more-fields">
								<TextControl
									__next40pxDefaultSize
									label={ __( 'Pronouns', 'labmates' ) }
									help={ __(
										'In their own words.  Leave empty if they have not said.',
										'labmates'
									) }
									value={ state.pronouns }
									onChange={ ( pronouns ) =>
										set( { pronouns } )
									}
								/>
								<div className="labmates-form__email">
									<TextControl
										__next40pxDefaultSize
										type="email"
										label={ __( 'Email', 'labmates' ) }
										value={ state.email }
										onChange={ ( email ) =>
											set( { email } )
										}
										help={
											( state.showEmail
												? ''
												: __(
														'Kept here for you.  Not shown to visitors.',
														'labmates'
													) + '  ' ) +
											__(
												'Use their own address, not a shared one.  Whoever reads this inbox can ask for, or ask to erase, what is held about them.',
												'labmates'
											)
										}
									/>
									<ToggleControl
										label={ __(
											'Show on the page',
											'labmates'
										) }
										checked={ state.showEmail }
										onChange={ ( showEmail ) =>
											set( { showEmail } )
										}
									/>
								</div>
								<TextControl
									__next40pxDefaultSize
									type="number"
									min={ 1900 }
									max={ 2100 }
									label={ __(
										'Year they joined',
										'labmates'
									) }
									value={ state.yearJoined }
									onChange={ ( yearJoined ) =>
										set( { yearJoined } )
									}
								/>
								<ToggleControl
									label={ __(
										'Give them a page of their own',
										'labmates'
									) }
									help={
										state.listed
											? __(
													'Their biography is written on their own screen, under People in the dashboard.',
													'labmates'
												)
											: NEEDS_AGREEMENT()
									}
									checked={ state.ownPage }
									disabled={ ! state.listed }
									onChange={ ( ownPage ) =>
										set( { ownPage } )
									}
								/>
								<PapersField
									papers={ state.papers }
									gone={ record?.labmates_papers_gone || [] }
									name={ state.name }
									onChange={ ( papers ) => set( { papers } ) }
								/>
								<ToggleControl
									label={ __( 'Hidden', 'labmates' ) }
									help={ __(
										'Keep them off the page for now.',
										'labmates'
									) }
									checked={ state.hidden }
									onChange={ ( hidden ) => set( { hidden } ) }
								/>
							</div>
						) }

						{ ! state.hidden && (
							<div className="labmates-form__agreement">
								{ publishedWithoutAgreement && (
									<p className="labmates-form__note">
										{ sprintf(
											/* translators: %s: a person's name. */
											__(
												'Nobody has recorded that %s agreed to be listed.',
												'labmates'
											),
											loaded.name
										) }
									</p>
								) }
								<div
									ref={ agreeRef }
									className={
										'labmates-form__agree' +
										( [
											REFUSAL.listing,
											REFUSAL.how,
										].includes( refusal )
											? ' is-refused'
											: '' )
									}
								>
									<CheckboxControl
										label={ __(
											'They agreed to be listed here.',
											'labmates'
										) }
										checked={ state.listed }
										onChange={ ( listed ) =>
											set( { listed } )
										}
										{ ...invalid(
											refusal === REFUSAL.listing,
											'labmates-form-refusal-listed'
										) }
									/>
									{ state.listed && (
										<RadioControl
											className="labmates-form__how"
											label={ __( 'How:', 'labmates' ) }
											selected={ state.how }
											options={ [
												{
													value: 'in_person',
													label: __(
														'In person',
														'labmates'
													),
												},
												{
													value: 'email',
													label: __(
														'By email',
														'labmates'
													),
												},
												{
													value: 'writing',
													label: __(
														'In writing',
														'labmates'
													),
												},
											] }
											onChange={ ( how ) =>
												set( { how, listed: true } )
											}
											{ ...invalid(
												refusal === REFUSAL.how,
												'labmates-form-refusal-how'
											) }
										/>
									) }
									<p className="labmates-form__note">
										<em>
											{ __(
												'For anyone under 18, a parent or guardian agreed.',
												'labmates'
											) }
										</em>
									</p>
									{ refusal === REFUSAL.listing && (
										<p
											className="labmates-form__refusal"
											id="labmates-form-refusal-listed"
										>
											{ createInterpolateElement(
												__(
													'Tick this once they have agreed — or switch on <em>Hidden</em> to save without showing them.',
													'labmates'
												),
												{ em: <em /> }
											) }
										</p>
									) }
									{ refusal === REFUSAL.how && (
										<p
											className="labmates-form__refusal"
											id="labmates-form-refusal-how"
										>
											{ __(
												'Say how they agreed.',
												'labmates'
											) }
										</p>
									) }
								</div>
								{ state.photo && (
									<div
										ref={ photoAgreeRef }
										className={
											'labmates-form__agree' +
											( refusal === REFUSAL.photo
												? ' is-refused'
												: '' )
										}
									>
										<CheckboxControl
											label={ __(
												'They agreed to this photo being shown.',
												'labmates'
											) }
											checked={ state.photoOk }
											onChange={ ( photoOk ) =>
												set( { photoOk } )
											}
											{ ...invalid(
												refusal === REFUSAL.photo,
												'labmates-form-refusal-photo'
											) }
										/>
										{ photoUnrecorded &&
											! state.photoOk &&
											refusal !== REFUSAL.photo && (
												<p className="labmates-form__note">
													{ __(
														'Not shown yet.  Tick the box below once they have agreed to this photo.',
														'labmates'
													) }
												</p>
											) }
										{ refusal === REFUSAL.photo && (
											<p
												className="labmates-form__refusal"
												id="labmates-form-refusal-photo"
											>
												{ __(
													'Tick this once they have agreed to the photo — or switch on Hidden to save without showing them.',
													'labmates'
												) }
											</p>
										) }
									</div>
								) }
							</div>
						) }

						<div className="labmates-form__buttons">
							<Button
								__next40pxDefaultSize
								variant="primary"
								type="submit"
								disabled={ ! state.name.trim() || saving }
								accessibleWhenDisabled
								isBusy={ saving }
							>
								{ __( 'Save', 'labmates' ) }
							</Button>
							<Button
								__next40pxDefaultSize
								variant="tertiary"
								onClick={ close }
							>
								{ __( 'Cancel', 'labmates' ) }
							</Button>
						</div>
						{ id && record && onRemove && (
							<p className="labmates-form__remove">
								<Button
									variant="link"
									isDestructive
									onClick={ () => onRemove( record ) }
								>
									{ sprintf(
										/* translators: %s: a person's first name. */
										__( 'Remove %s…', 'labmates' ),
										firstName( loaded.name )
									) }
								</Button>
							</p>
						) }
					</form>
				) }
			</Modal>
			{ asking && (
				<DiscardDialog
					onDiscard={ () => {
						setAsking( false );
						leave();
					} }
					onKeep={ () => setAsking( false ) }
				/>
			) }
		</>
	);
}
