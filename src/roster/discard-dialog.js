/**
 * Asked once when a form with typed changes is closed (design §9: "It
 * never loses typed text").
 */
import { Button, Modal } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * @param {Object}   props           Props.
 * @param {Function} props.onDiscard Throw the changes away.
 * @param {Function} props.onKeep    Go back to the form.
 * @return {Element} The dialog.
 */
export default function DiscardDialog( { onDiscard, onKeep } ) {
	return (
		<Modal
			title={ __( 'Discard what you typed?', 'labmates' ) }
			onRequestClose={ onKeep }
			size="small"
			className="labmates-discard"
		>
			<div className="labmates-form__buttons">
				<Button
					__next40pxDefaultSize
					variant="primary"
					isDestructive
					onClick={ onDiscard }
				>
					{ __( 'Discard', 'labmates' ) }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ onKeep }
				>
					{ __( 'Keep editing', 'labmates' ) }
				</Button>
			</div>
		</Modal>
	);
}
