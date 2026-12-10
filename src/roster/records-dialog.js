/**
 * "Use your records instead": asked once, since the people on the page who
 * are not in the records are dropped from it for good.
 */
import { Button, Modal } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * @param {Object}   props          Props.
 * @param {Function} props.onUse    Start the page from the records.
 * @param {Function} props.onCancel Leave the page as it is.
 * @return {Element} The dialog.
 */
export default function RecordsDialog( { onUse, onCancel } ) {
	return (
		<Modal
			title={ __( 'Use your records instead?', 'labmates' ) }
			onRequestClose={ onCancel }
			size="small"
			className="labmates-records"
		>
			<p>
				{ __(
					'The people on this page who are not in your records will be dropped from it.  This cannot be undone.',
					'labmates'
				) }
			</p>
			<div className="labmates-form__buttons">
				<Button
					__next40pxDefaultSize
					variant="primary"
					isDestructive
					onClick={ onUse }
				>
					{ __( 'Use your records instead', 'labmates' ) }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ onCancel }
				>
					{ __( 'Cancel', 'labmates' ) }
				</Button>
			</div>
		</Modal>
	);
}
