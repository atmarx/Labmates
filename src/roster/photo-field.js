/**
 * The photo, in the person form (design §2).
 *
 * "Upload a photo" is the way in: drop a file or choose one, and it goes
 * straight to the media library with this person as its parent.  Someone
 * new is saved unfinished first, at that moment and not before
 * (SPEC §6.22), so the picture is never anyone's but theirs.  The block
 * editor's own media modal is not used for this, because it makes the page
 * being edited the picture's parent, and the picture would then not be
 * this person's own.  "Choose from your library" opens that modal for a
 * picture that is already there; it is a library picture, and the form
 * says so.
 */
import {
	Button,
	DropZone,
	FormFileUpload,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';

import { uploadPhoto } from './api';

/**
 * The photo as the form holds it: the picture (pictureOf()) and what is
 * known about it.  Built in three places: from the person as read
 * (person-form.js), on an upload, and on a choice from the library.
 *
 * @typedef {Object} PhotoState
 * @property {number}  id          Attachment ID.
 * @property {string}  url         A size to show in the form.
 * @property {string}  mime        Its MIME type.
 * @property {boolean} uploadedNow Uploaded in this form and not saved yet,
 *                                 so the server has not said whether it was
 *                                 checked.
 * @property {boolean} library     Chosen from the library: not theirs, and
 *                                 never changed.
 * @property {boolean} checked     The server checked it for location.
 * @property {string}  reason      Why not, or "attached" when it was
 *                                 checked but carries something more
 *                                 (labmates_photo_check()).
 */

/**
 * The picture a form shows, from an attachment as the REST API gives it.
 *
 * @param {Object} media An attachment.
 * @return {{id:number, url:string, mime:string}} The picture.
 */
export function pictureOf( media ) {
	const sizes = media.media_details?.sizes || {};
	const best = sizes.medium || sizes.labmates_photo || sizes.full;
	return {
		id: media.id,
		url: ( best && best.source_url ) || media.source_url || media.url,
		mime: media.mime_type || media.mime || '',
	};
}

/**
 * The lines under a photo about what was and was not checked.  For a
 * picture uploaded in this form and not saved yet, the server has not said,
 * so it is told from the file's type; otherwise it is the server's answer.
 *
 * @param {PhotoState} photo The photo.
 * @return {string[]} Lines.
 */
function checkLines( photo ) {
	// A picture already in the library is left exactly as it is (SPEC §9),
	// so it is not opened: one sentence that says so, and what to do.
	if ( photo.library ) {
		return [
			__(
				'This picture from your library stays exactly as it is and was not looked in for where it was taken; to have that removed, upload the file here instead.',
				'labmates'
			),
		];
	}
	const lines = [];
	const notChecked = photo.uploadedNow
		? photo.mime !== 'image/jpeg'
		: ! photo.checked;
	if ( notChecked ) {
		lines.push(
			__(
				'We could not check this file for location data.  A phone’s original photo can say where it was taken.',
				'labmates'
			)
		);
	} else if ( ! photo.uploadedNow && photo.reason === 'attached' ) {
		lines.push(
			__(
				'Checked for location.  This file also has something attached that we did not look at (a short video, or its editing history).',
				'labmates'
			)
		);
	}
	return lines;
}

/**
 * @param {Object}      props           Props.
 * @param {?PhotoState} props.photo     The photo, or null for none.
 * @param {Function}    props.onChange  ( photo|null ).
 * @param {Function}    props.forPerson () => Promise of the person's ID,
 *                                      starting them if they are new.
 * @param {string}      props.shape     portrait, square or circle.
 * @param {string}      props.name      Their name, for the controls' names.
 * @param {string}      props.alt       The description shown.
 * @param {Function}    props.onError   ( message ).
 * @return {Element} The field.
 */
export default function PhotoField( {
	photo,
	onChange,
	forPerson,
	shape,
	name,
	alt,
	onError,
} ) {
	const [ busy, setBusy ] = useState( false );

	const upload = async ( files ) => {
		const file = files && files[ 0 ];
		if ( ! file ) {
			return;
		}
		setBusy( true );
		speak( __( 'Uploading the photo.', 'labmates' ) );
		try {
			const media = await uploadPhoto( file, await forPerson() );
			onChange( {
				...pictureOf( media ),
				uploadedNow: true,
				library: false,
				checked: false,
				reason: '',
			} );
			speak( __( 'The photo is uploaded.', 'labmates' ) );
		} catch ( error ) {
			onError(
				( error && error.message ) ||
					__( 'The photo could not be uploaded.', 'labmates' )
			);
		}
		setBusy( false );
	};

	const choose = ( media ) =>
		onChange( {
			...pictureOf( media ),
			uploadedNow: false,
			library: true,
			checked: false,
			reason: 'not_own',
		} );

	const uploadButton = ( label, variant, size ) => (
		<FormFileUpload
			__next40pxDefaultSize
			size={ size }
			accept="image/*"
			variant={ variant }
			onChange={ ( event ) => upload( event.currentTarget.files ) }
			disabled={ busy }
		>
			{ label }
		</FormFileUpload>
	);

	const library = (
		<MediaUploadCheck>
			<MediaUpload
				allowedTypes={ [ 'image' ] }
				onSelect={ choose }
				render={ ( { open } ) => (
					<Button variant="link" onClick={ open } disabled={ busy }>
						{ __( 'Choose from your library', 'labmates' ) }
					</Button>
				) }
			/>
		</MediaUploadCheck>
	);

	return (
		<div className="labmates-form__photo">
			<div
				className={ `labmates-form__drop is-shape-${ shape }` }
				role="group"
				aria-label={ __( 'Photo', 'labmates' ) }
			>
				<DropZone onFilesDrop={ upload } />
				{ busy && <Spinner /> }
				{ ! busy && photo && (
					<img
						src={ photo.url }
						alt={ alt }
						className="labmates-form__picture"
					/>
				) }
				{ ! busy &&
					! photo &&
					uploadButton(
						__( 'Upload a photo', 'labmates' ),
						'primary'
					) }
			</div>
			<div className="labmates-form__photo-actions">
				{ photo && ! busy && (
					<>
						{ uploadButton(
							__( 'Replace', 'labmates' ),
							'secondary',
							'compact'
						) }
						<Button
							size="compact"
							variant="tertiary"
							isDestructive
							onClick={ () => onChange( null ) }
							label={ sprintf(
								/* translators: %s: a person's name. */
								__( 'Remove the photo of %s', 'labmates' ),
								name || __( 'this person', 'labmates' )
							) }
							showTooltip={ false }
						>
							{ __( 'Remove', 'labmates' ) }
						</Button>
					</>
				) }
				{ library }
			</div>
			{ ! photo && (
				<p className="labmates-form__note">
					{ __(
						'Notes stored inside the file are removed, including where it was taken and any photographer’s credit.',
						'labmates'
					) }
				</p>
			) }
		</div>
	);
}

/**
 * What goes under the photo and the name, the whole width of the form: the
 * lines about what was checked, and the description.
 *
 * @param {Object}     props       Props.
 * @param {PhotoState} props.photo The photo.
 * @param {string}     props.alt   The description shown.
 * @param {Function}   props.onAlt ( text ).
 * @return {Element} The notes.
 */
export function PhotoNotes( { photo, alt, onAlt } ) {
	return (
		<div className="labmates-form__photo-notes">
			{ checkLines( photo ).map( ( line ) => (
				<p key={ line } className="labmates-form__note">
					{ line }
				</p>
			) ) }
			{ ! photo.library && (
				<TextControl
					__next40pxDefaultSize
					label={ __( 'Describe the photo', 'labmates' ) }
					help={ __(
						'Read aloud to people who cannot see the photo.',
						'labmates'
					) }
					value={ alt }
					onChange={ onAlt }
				/>
			) }
		</div>
	);
}
