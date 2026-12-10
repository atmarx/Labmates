/**
 * The list the import ends with (SPEC §8, rule 5), in the server's own
 * words: everyone brought in with no recorded agreement, everyone hidden
 * and why, and each photo taken, left or not found.  Strings are raw text
 * from the server; React escapes them.
 */
import { Button, Modal } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * @param {Object}   props
 * @param {Object}   props.list    The closing list from the import route.
 * @param {Function} props.onClose Called when the dialog is closed.
 * @return {Element} The dialog.
 */
export default function ImportDialog( { list, onClose } ) {
	return (
		<Modal
			title={
				list.from === 'page'
					? __( 'Brought in from this page', 'labmates' )
					: __( 'Brought in from Team Members', 'labmates' )
			}
			onRequestClose={ onClose }
			className="labmates-import-dialog"
		>
			{ list.words.map( ( part ) => (
				<section key={ part.title } className="labmates-import-part">
					<h2>{ part.title }</h2>
					{ part.note && <p>{ part.note }</p> }
					{ part.items.length > 0 && (
						<ul>
							{ part.items.map( ( item, index ) => (
								<li key={ index }>{ item }</li>
							) ) }
						</ul>
					) }
				</section>
			) ) }
			<Button __next40pxDefaultSize variant="primary" onClick={ onClose }>
				{ __( 'Done', 'labmates' ) }
			</Button>
		</Modal>
	);
}
