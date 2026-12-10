/**
 * The links (design §2): one box, "Paste a link".  On paste or Enter it
 * becomes a row that says what it is; the kind can be changed on the row.
 * What is not a web address is refused in place, and the refusal is read
 * out.
 */
import { Button, SelectControl, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';

import { KINDS, linkFrom } from './links';

/**
 * @param {Object}   props          Props.
 * @param {Array}    props.links    [{kind, url}].
 * @param {Function} props.onChange ( links ).
 * @return {Element} The field.
 */
export default function LinksField( { links, onChange } ) {
	const [ text, setText ] = useState( '' );
	const [ refused, setRefused ] = useState( false );
	const kinds = KINDS().map( ( [ value, label ] ) => ( { value, label } ) );

	const take = ( given ) => {
		if ( ! given.trim() ) {
			return;
		}
		const link = linkFrom( given );
		if ( ! link ) {
			setText( given );
			setRefused( true );
			speak(
				__( 'That does not look like a web address.', 'labmates' ),
				'assertive'
			);
			return;
		}
		onChange( [ ...links, link ] );
		setText( '' );
		setRefused( false );
		const label = kinds.find( ( kind ) => kind.value === link.kind ).label;
		/* translators: %s: what kind of link it is, as "ORCID". */
		speak( sprintf( __( 'Added a %s link.', 'labmates' ), label ) );
	};

	return (
		<div className="labmates-form__links">
			{ links.length > 0 && (
				<ul className="labmates-form__link-rows">
					{ links.map( ( link, index ) => (
						<li key={ `${ link.url }-${ index }` }>
							<SelectControl
								__next40pxDefaultSize
								label={ sprintf(
									/* translators: %s: a web address. */
									__( 'What %s is', 'labmates' ),
									link.url
								) }
								hideLabelFromVision
								value={ link.kind }
								options={ kinds }
								onChange={ ( kind ) =>
									onChange(
										links.map( ( other, at ) =>
											at === index
												? { ...other, kind }
												: other
										)
									)
								}
							/>
							<span className="labmates-form__link-url">
								{ link.url }
							</span>
							<Button
								__next40pxDefaultSize
								variant="tertiary"
								onClick={ () =>
									onChange(
										links.filter(
											( _, at ) => at !== index
										)
									)
								}
								label={ sprintf(
									/* translators: %s: a web address. */
									__( 'Remove the link %s', 'labmates' ),
									link.url
								) }
								showTooltip={ false }
							>
								{ __( 'Remove', 'labmates' ) }
							</Button>
						</li>
					) ) }
				</ul>
			) }
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Links', 'labmates' ) }
				placeholder={ __( 'Paste a link', 'labmates' ) }
				value={ text }
				aria-invalid={ refused || undefined }
				help={
					refused
						? __(
								'That does not look like a web address.',
								'labmates'
							)
						: undefined
				}
				className={ refused ? 'is-refused' : undefined }
				onChange={ ( value ) => {
					setText( value );
					setRefused( false );
				} }
				onPaste={ ( event ) => {
					event.preventDefault();
					take( event.clipboardData.getData( 'text' ) );
				} }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' ) {
						// Enter adds the link; it does not save the form.
						event.preventDefault();
						take( text );
					}
				} }
			/>
		</div>
	);
}
