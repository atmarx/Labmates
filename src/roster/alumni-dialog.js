/**
 * Moving someone to alumni (design §4): one small dialog, one save.  The
 * caller reads what the five keys were first, so Undo can put back
 * exactly what this changed.
 */
import { BaseControl, Button, Modal, TextControl } from '@wordpress/components';
import { useId, useState } from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';

import { firstName } from './drawing';

/**
 * @param {Object}   props          Props.
 * @param {string}   props.name     Their name.
 * @param {string}   props.role     Their role now.
 * @param {boolean}  props.busy     A save is under way.
 * @param {Function} props.onMove   ( meta ) with the five keys.
 * @param {Function} props.onCancel Close.
 * @return {Element} The dialog.
 */
export default function AlumniDialog( { name, role, busy, onMove, onCancel } ) {
	const [ nowAt, setNowAt ] = useState( '' );
	const [ link, setLink ] = useState( '' );
	const [ year, setYear ] = useState( String( new Date().getFullYear() ) );
	const [ listedAs, setListedAs ] = useState( role );

	return (
		<Modal
			title={ sprintf(
				/* translators: %s: a person's first name. */
				__( 'Where did %s go?', 'labmates' ),
				firstName( name )
			) }
			onRequestClose={ onCancel }
			size="medium"
			className="labmates-alumni"
		>
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					onMove( {
						labmates_status: 'alumni',
						labmates_now_at: nowAt,
						labmates_now_at_url: link,
						labmates_year_left: Number( year ) || 0,
						labmates_role: listedAs,
					} );
				} }
			>
				<AlumniFields
					nowAt={ nowAt }
					link={ link }
					year={ year }
					onChange={ ( change ) => {
						if ( 'nowAt' in change ) {
							setNowAt( change.nowAt );
						}
						if ( 'link' in change ) {
							setLink( change.link );
						}
						if ( 'year' in change ) {
							setYear( change.year );
						}
					} }
				/>
				<TextControl
					__next40pxDefaultSize
					label={ __( 'Listed as', 'labmates' ) }
					help={ __(
						'PhD student can become PhD 2026.',
						'labmates'
					) }
					value={ listedAs }
					onChange={ setListedAs }
				/>
				<div className="labmates-form__buttons">
					<Button
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy }
						accessibleWhenDisabled
					>
						{ __( 'Move to alumni', 'labmates' ) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ onCancel }
					>
						{ __( 'Cancel', 'labmates' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

/**
 * Where a former member went, their link and the year they left: asked by
 * the dialog, and shown again, filled in, in Edit (SPEC §13.2).  The line
 * on the page prints "now" before what was typed, so "now" stands before
 * the box as fixed words (§13.3).
 *
 * @param {Object}   props          Props.
 * @param {string}   props.nowAt    What was typed.
 * @param {string}   props.link     Its link.
 * @param {string}   props.year     The year they left.
 * @param {Function} props.onChange ( { nowAt } | { link } | { year } ).
 * @return {Element} The fields.
 */
export function AlumniFields( { nowAt, link, year, onChange } ) {
	const id = `labmates-now-at-${ useId() }`;
	return (
		<>
			<BaseControl
				__nextHasNoMarginBottom
				id={ id }
				label={ __( 'Where they went', 'labmates' ) }
				help={ __(
					'Only if they told you.  Leave empty and they are listed without it.',
					'labmates'
				) }
			>
				<div className="labmates-form__now">
					<span
						id={ `${ id }__now` }
						className="labmates-form__now-label"
					>
						{
							/* translators: Fixed words before the box for where a former member is now; the page prints them before what is typed.  As in the alumni line's "now ". */
							_x( 'now', 'before the box', 'labmates' )
						}
					</span>
					<input
						id={ id }
						type="text"
						className="components-text-control__input is-next-40px-default-size"
						aria-describedby={ `${ id }__now ${ id }__help` }
						placeholder={ __(
							'Assistant Professor, …',
							'labmates'
						) }
						value={ nowAt }
						onChange={ ( event ) =>
							onChange( { nowAt: event.target.value } )
						}
					/>
				</div>
			</BaseControl>
			<TextControl
				__next40pxDefaultSize
				type="url"
				label={ __( 'Link', 'labmates' ) }
				help={ __( 'Their new page, or where they work.', 'labmates' ) }
				value={ link }
				onChange={ ( value ) => onChange( { link: value } ) }
			/>
			<TextControl
				__next40pxDefaultSize
				type="number"
				min={ 1900 }
				max={ 2100 }
				label={ __( 'Year they left', 'labmates' ) }
				value={ year }
				onChange={ ( value ) => onChange( { year: value } ) }
			/>
		</>
	);
}
