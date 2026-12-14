<?php
/**
 * People over the site's REST interface (/wp/v2/labmates_person): only for
 * those who may edit them.  The post type names this class as its
 * controller (model.php).  Adds the create-only labmates_unfinished
 * argument and the delete-only labmates_keep_photo, refuses a save that
 * would show someone, or give them a page, without an agreement on record
 * (editing.php, own-page.php), and says what deleting someone for good did
 * to their photo.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The core posts controller, with reading closed to anyone who cannot edit.
 *
 * Without this a published person, hidden email and consent record included,
 * would be readable by any visitor (SPEC §6.4).  The public page is drawn on
 * the server and needs none of it.
 */
class Labmates_People_Controller extends WP_REST_Posts_Controller {

	/**
	 * Listing people needs the right to edit people.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		if ( ! current_user_can( get_post_type_object( $this->post_type )->cap->edit_posts ) ) {
			return $this->labmates_refuse();
		}
		return parent::get_items_permissions_check( $request );
	}

	/**
	 * Reading one person needs the right to edit that person.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		$post = $this->get_post( $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $this->labmates_refuse();
		}
		return parent::get_item_permissions_check( $request );
	}

	/**
	 * Our two parameters on core's routes, added once, at load: on deleting
	 * one person, `labmates_keep_photo`; on creating one,
	 * `labmates_unfinished`, which saves them unfinished and unseen so that a
	 * picture can be uploaded for them before the form is saved (SPEC §6.22).
	 *
	 * @param array $endpoints Every route's handlers.
	 * @return array
	 */
	public static function labmates_args( $endpoints ) {
		$routes = array(
			'/wp/v2/labmates_person/(?P<id>[\d]+)' => array( WP_REST_Server::DELETABLE, 'labmates_keep_photo', __( 'With force: keep the person\'s photo in the media library.', 'labmates' ) ),
			'/wp/v2/labmates_person'               => array( WP_REST_Server::CREATABLE, 'labmates_unfinished', __( 'Save them unfinished: seen nowhere, and deleted for good a day later unless saved again.', 'labmates' ) ),
		);
		foreach ( $routes as $route => list( $method, $arg, $description ) ) {
			foreach ( $endpoints[ $route ] ?? array() as $i => $handler ) {
				if ( is_int( $i ) && in_array( $method, (array) ( $handler['methods'] ?? array() ), true ) ) {
					$endpoints[ $route ][ $i ]['args'][ $arg ] = array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => $description,
					);
				}
			}
		}
		return $endpoints;
	}

	/**
	 * A person created unfinished gets WordPress's own status for that,
	 * auto-draft, which nothing that lists people asks for, and a stand-in
	 * name as WordPress gives its own (an empty post is refused).  The save
	 * from the form gives them their own.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return stdClass|WP_Error
	 */
	protected function prepare_item_for_database( $request ) {
		$prepared = parent::prepare_item_for_database( $request );
		if ( ! is_wp_error( $prepared ) && empty( $prepared->ID ) && ! empty( $request['labmates_unfinished'] ) ) {
			$prepared->post_status = 'auto-draft';
			$prepared->post_title  = '' === (string) ( $prepared->post_title ?? '' ) ? __( 'Unfinished', 'labmates' ) : $prepared->post_title;
		}
		return $prepared;
	}

	/**
	 * A new person is refused before anything is written if they would be
	 * shown without the agreements (SPEC §9), or given a page of their own
	 * without one (design/own-page.md §1).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$response = labmates_own_page_refusal( null, $request ) ?? labmates_agreement_refusal( null, $request ) ?? parent::create_item( $request );
		if ( ! is_wp_error( $response ) && ! empty( $request['labmates_unfinished'] ) ) {
			labmates_timestamp_unfinished( (int) $response->get_data()['id'] );
		}
		return $response;
	}

	/**
	 * The same for a save, and for turning on a page of their own.  A person in the bin given another status is first
	 * taken out of it the way WordPress does, so their address is their own
	 * again; core's REST routes have no other way to restore from the bin.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$post = $this->get_post( $request['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$refused = labmates_own_page_refusal( $post, $request ) ?? labmates_agreement_refusal( $post, $request );
		if ( $refused ) {
			return $refused;
		}
		if ( 'trash' === $post->post_status && isset( $request['status'] ) && 'trash' !== $request['status'] ) {
			wp_untrash_post( $post->ID );
		}
		return parent::update_item( $request );
	}

	/**
	 * Deleting for good says what became of the photo; the editor may keep it
	 * (design §5).  And of every other picture uploaded for them (spares):
	 * each goes unless something else uses it.  Trashing never touches any.
	 * And whether they are still in Team Members, which this never reaches.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		$post = $this->get_post( $request['id'] );
		if ( is_wp_error( $post ) || empty( $request['force'] ) ) {
			return parent::delete_item( $request );
		}
		$fate   = labmates_photo_removal( $post );
		$spares = labmates_photo_spares( $post->ID );
		$team   = labmates_team_members_still_listed( $post ); // Read before their labmates_tm_from meta goes with them.
		$keep   = (bool) $request['labmates_keep_photo'];
		// The editor's choice is about the photo they see, and only that one.
		$choice = static fn( $delete, $photo ) => $photo === $fate['photo'] ? false : $delete;
		if ( $keep ) {
			add_filter( 'labmates_delete_photo_with_person', $choice, 1000, 2 );
		}
		$response = parent::delete_item( $request );
		remove_filter( 'labmates_delete_photo_with_person', $choice, 1000 );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$outcome = $fate['reason'];
		if ( $fate['deleted'] ) {
			$outcome = get_post( $fate['photo'] ) ? ( $keep ? 'kept_by_choice' : 'kept_by_site' ) : 'deleted';
		}
		$data                          = $response->get_data();
		$data['labmates_photo_fate']   = array(
			'photo'   => $fate['photo'],
			'outcome' => $outcome,
			'used_by' => $fate['used_by'],
			'others'  => $fate['others'],
			'spares'  => $spares,
		);
		$data['labmates_team_members'] = $team;
		$response->set_data( $data );
		return $response;
	}

	/**
	 * What is held about someone (labmates_personal_data()) is worked out on a
	 * single read and nowhere else: not for a list, and not in the answer
	 * to a save.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string[]
	 */
	public function get_fields_for_response( $request ) {
		$fields = parent::get_fields_for_response( $request );
		return 'GET' === $request->get_method() && isset( $request['id'] ) ? $fields : array_values( array_diff( $fields, array( 'labmates_held' ) ) );
	}

	/**
	 * The refusal, as core words its own.
	 *
	 * @return WP_Error
	 */
	private function labmates_refuse() {
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to see people.', 'labmates' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
