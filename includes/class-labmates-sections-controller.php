<?php
/**
 * Sections over the site's REST interface (/wp/v2/labmates_section): only
 * for those who may manage people.  The taxonomy names this class as its
 * controller (model.php).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The core terms controller, with reading closed to anyone who cannot
 * manage people (SPEC §6.4).  A section's name, order and count, empty ones
 * included, say who is in the group and who is coming or going.
 *
 * What is promised is that sections are closed to visitors, by this route
 * and by core's block renderer, which needs a signed-in user.  What is not:
 * that a signed-in Author or Contributor cannot learn them.  Core's block
 * renderer lists any taxonomy's terms to anyone who may edit posts, and the
 * names are on the public page anyway.
 */
class Labmates_Sections_Controller extends WP_REST_Terms_Controller {

	/**
	 * Listing sections needs the right to manage people.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		return current_user_can( labmates_manage_capability() ) ? parent::get_items_permissions_check( $request ) : $this->labmates_refuse();
	}

	/**
	 * Reading one section needs the same.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		return current_user_can( labmates_manage_capability() ) ? parent::get_item_permissions_check( $request ) : $this->labmates_refuse();
	}

	/**
	 * A section that still has anyone in it, shown, hidden or in the bin, is
	 * not deleted (design §6): its people would lose their place silently.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		$term = $this->get_term( $request['id'] );
		if ( ! is_wp_error( $term ) ) {
			$people = labmates_section_people( $term->term_id );
			if ( $people ) {
				return new WP_Error(
					'labmates_section_not_empty',
					__( 'Move this section\'s people first.', 'labmates' ),
					array(
						'status' => 409,
						'people' => $people,
					)
				);
			}
		}
		return parent::delete_item( $request );
	}

	/**
	 * The refusal, as core words its own.
	 *
	 * @return WP_Error
	 */
	private function labmates_refuse() {
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to see sections.', 'labmates' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
