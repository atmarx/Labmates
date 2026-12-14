<?php
/**
 * What the editing interface needs from the server, all through
 * WordPress's own routes (SPEC §6.3, §6.5): the drawing in editing mode,
 * and REST fields on people and sections for the form.  The contract is
 * docs/editing-api.md.
 *
 * Editing mode is on only while core's block renderer draws this block for
 * a manager (rest_dispatch_request to rest_request_after_callbacks).  The
 * fields: labmates_agreement (the records of agreement, SPEC §9),
 * labmates_photo (the photo's status), labmates_team_members and, on a
 * section, labmates_people.  It also refuses a media upload or update that
 * would make a person a picture's parent for someone who may not edit that
 * person (rest_pre_insert_attachment).
 *
 * Owns no options; the agreement meta it writes is registered in model.php.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the roster being drawn is drawn for editing.  Set by the server
 * only, for the length of one block-renderer call for this block, by someone
 * who may manage people; never from an attribute or anything stored.
 *
 * @param bool|null $on Set (true) or clear (false); null only asks.
 * @return bool
 */
function labmates_editing( $on = null ) {
	static $is = false;
	if ( null !== $on ) {
		$is = (bool) $on;
	}
	return $is;
}

/**
 * Turns editing mode on for core's block renderer drawing this block, once
 * the route's own permission check has passed, and only for a manager.
 *
 * @param mixed           $result  A short-circuit result, if any.
 * @param WP_REST_Request $request The request.
 * @param string          $route   Unused.
 * @param array           $handler The matched handler.
 * @return mixed
 */
function labmates_editing_begin( $result, $request, $route, $handler ) {
	$callback = $handler['callback'] ?? null;
	labmates_editing(
		null === $result
		&& '/wp/v2/block-renderer/labmates/roster' === $request->get_route()
		&& is_array( $callback ) && $callback[0] instanceof WP_REST_Block_Renderer_Controller
		&& current_user_can( labmates_manage_capability() )
	);
	return $result;
}

/**
 * Editing mode ends with the call that began it.
 *
 * @param mixed $response The response.
 * @return mixed
 */
function labmates_editing_end( $response ) {
	labmates_editing( false );
	return $response;
}

/**
 * Registers the REST fields the editing interface uses on people and
 * sections, and editing mode's hooks.
 */
function labmates_register_editing() {
	add_filter( 'rest_dispatch_request', 'labmates_editing_begin', 1000, 4 );
	add_filter( 'rest_request_after_callbacks', 'labmates_editing_end' );
	add_action( 'rest_api_init', 'labmates_register_fields' );
	add_filter( 'rest_endpoints', array( 'Labmates_People_Controller', 'labmates_args' ) );
	add_filter( 'rest_pre_insert_attachment', 'labmates_media_parent_check', 10, 2 );
}

/**
 * Core's media route lets anyone who may edit a picture set its parent to
 * any post on update.  A picture whose parent is a person counts as
 * uploaded for them (SPEC §6.18), so only someone who may edit that person
 * may make it so.
 *
 * The route sets the parent after this filter runs, so the request is read.
 *
 * @param stdClass|WP_Error $prepared The attachment about to be written.
 * @param WP_REST_Request   $request  The request.
 * @return stdClass|WP_Error
 */
function labmates_media_parent_check( $prepared, $request ) {
	$parent = (int) $request['post'];
	if ( $parent && 'labmates_person' === get_post_type( $parent ) && ! current_user_can( 'edit_post', $parent ) ) {
		return new WP_Error( 'rest_cannot_edit', __( 'Sorry, you are not allowed to edit this person.', 'labmates' ), array( 'status' => rest_authorization_required_code() ) );
	}
	return $prepared;
}

/**
 * The fields themselves.
 */
function labmates_register_fields() {
	$bool   = array( 'type' => 'boolean' );
	$fixed  = static fn( $type ) => array(
		'type'     => $type,
		'readonly' => true,
	);
	$object = static fn( $description, $properties ) => array(
		'description'          => $description,
		'type'                 => 'object',
		'context'              => array( 'edit' ),
		'additionalProperties' => false,
		'properties'           => $properties,
	);
	register_rest_field(
		'labmates_person',
		'labmates_agreement',
		array(
			'get_callback'    => 'labmates_get_agreement',
			'update_callback' => 'labmates_update_agreement',
			'schema'          => $object(
				__( 'Whether, and how, the person agreed to be listed and to their photo.  When and by whom are stamped by the server.', 'labmates' ),
				array(
					'listed'        => $bool,
					'how'           => array(
						'type' => 'string',
						'enum' => array_merge( array( '' ), labmates_agreement_ways() ),
					),
					'carried'       => $fixed( 'boolean' ),
					'carried_from'  => array(
						'type'     => array( 'object', 'null' ),
						'readonly' => true,
					),
					'listed_on'     => $fixed( 'string' ),
					'listed_by'     => $fixed( 'string' ),
					'photo'         => $bool,
					'photo_carried' => $fixed( 'boolean' ),
					'photo_on'      => $fixed( 'string' ),
					'photo_by'      => $fixed( 'string' ),
				)
			),
		)
	);
	register_rest_field(
		'labmates_person',
		'labmates_photo',
		array(
			'get_callback' => 'labmates_get_photo_status',
			'schema'       => $object(
				__( 'The truth about the person\'s photo.', 'labmates' ),
				array(
					'own'       => $fixed( 'boolean' ),
					'checked'   => $fixed( 'boolean' ),
					'reason'    => $fixed( 'string' ),
					'on_delete' => $fixed( 'object' ),
				)
			),
		)
	);
	register_rest_field(
		'labmates_person',
		'labmates_team_members',
		array(
			'get_callback' => static fn( $data ) => current_user_can( 'edit_post', (int) $data['id'] ) ? labmates_team_members_still_listed( (int) $data['id'] ) : null,
			'schema'       => $object(
				__( 'Whether someone brought in from Team Members is still there, and the pages that still show that team.', 'labmates' ),
				array(
					'still'   => $fixed( 'boolean' ),
					'used_by' => $fixed( 'array' ),
					'others'  => $fixed( 'integer' ),
				)
			),
		)
	);
	register_rest_field(
		'labmates_section',
		'labmates_people',
		array(
			'get_callback' => static fn( $term ) => current_user_can( labmates_manage_capability() ) ? labmates_section_people( (int) $term['id'] ) : null,
			'schema'       => array(
				'description' => __( 'How many people are in the section: shown, hidden or in the bin.', 'labmates' ),
				'type'        => 'integer',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		)
	);
}

/**
 * How many people a section holds, in any status, the bin included.
 *
 * @param int $term_id Section.
 * @return int
 */
function labmates_section_people( $term_id ) {
	return count(
		get_posts(
			array(
				'post_type'      => 'labmates_person',
				'post_status'    => array_diff( array_keys( get_post_stati() ), array( 'auto-draft', 'inherit' ) ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- on a section's change only.
					array(
						'taxonomy' => 'labmates_section',
						'terms'    => (int) $term_id,
					),
				),
			)
		)
	);
}

/**
 * A user's display name, or '' when they are gone.
 *
 * @param mixed $user User ID.
 * @return string
 */
function labmates_user_name( $user ) {
	$user = get_userdata( (int) $user );
	return $user ? $user->display_name : '';
}

/**
 * The agreement, for the form.
 *
 * @param array $data The person as prepared for the response.
 * @return array|null
 */
function labmates_get_agreement( $data ) {
	$id = (int) $data['id'];
	if ( ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	$meta          = static fn( $key ) => get_post_meta( $id, $key, true );
	$kind          = labmates_listing_basis( $id );
	$listed        = 'agreed' === $kind;
	$photo         = (bool) labmates_photo_agreed( $id );
	$photo_carried = $photo && 'carried' === $meta( 'labmates_photo_ok_how' );
	return array(
		'listed'        => $listed,
		'how'           => $listed ? (string) $meta( 'labmates_listed_ok_how' ) : '',
		'carried'       => 'carried' === $kind,
		'listed_on'     => $kind ? (string) $meta( 'labmates_listed_ok_date' ) : '',
		'listed_by'     => $kind ? labmates_user_name( $meta( 'labmates_listed_ok_by' ) ) : '',
		'photo'         => $photo && ! $photo_carried,
		'photo_carried' => $photo_carried,
		'photo_on'      => $photo ? (string) $meta( 'labmates_photo_ok_date' ) : '',
		'photo_by'      => $photo ? labmates_user_name( $meta( 'labmates_photo_ok_by' ) ) : '',
		'carried_from'  => 'carried' === $kind ? array(
			'source' => (string) $meta( 'labmates_listed_ok_source' ),
			'entry'  => array_map( 'intval', explode( ':', (string) $meta( 'labmates_listed_ok_entry' ) ) ),
		) : null,
	);
}

/**
 * Refuses a REST save that would show a person (publish, or scheduled to)
 * without the agreements SPEC §9 asks for, before anything is written.  The
 * friendly message, not the rule: the drawing decides who is shown
 * (labmates_may_show()), so a save that fails after this, or a person
 * published by any other door, is not shown without a record.  A hidden
 * person can be saved without them.  Someone already listed ("carried")
 * needs the tick on the next save that changes what is said about them; a
 * save that only moves them (order, section) needs nothing.
 *
 * @param WP_Post|null    $post    The person, or null when creating.
 * @param WP_REST_Request $request The request.
 * @return WP_Error|null
 */
function labmates_agreement_refusal( $post, $request ) {
	$given  = is_array( $request['labmates_agreement'] ) ? $request['labmates_agreement'] : array();
	$id     = $post ? $post->ID : 0;
	$stored = static fn( $key ) => $id ? get_post_meta( $id, $key, true ) : '';
	// Only an agreement on record counts here; "carried" asks for the tick.
	$agreed = $id && 'agreed' === labmates_listing_basis( $id );
	$listed = array_key_exists( 'listed', $given ) ? (bool) $given['listed'] : $agreed;
	$how    = (string) ( $given['how'] ?? ( $agreed ? $stored( 'labmates_listed_ok_how' ) : '' ) );
	$fail   = static fn( $code, $message ) => new WP_Error( $code, $message, array( 'status' => 400 ) );
	if ( ! empty( $given['listed'] ) && ! in_array( $how, labmates_agreement_ways(), true ) ) {
		return $fail( 'labmates_agreement_how_required', __( 'Say how they agreed to be listed.', 'labmates' ) );
	}
	$status = isset( $request['status'] ) ? (string) $request['status'] : ( $post ? $post->post_status : 'draft' );
	if ( ! in_array( $status, array( 'publish', 'future' ), true ) ) {
		return null;
	}
	// Dragging someone already shown changes where they stand, not what is
	// said about them.  It asks for nothing: a refused drag teaches an editor
	// only that the page is broken.
	$sent  = array_keys( array_merge( (array) $request->get_json_params(), $request->get_body_params(), $request->get_query_params() ) );
	$plain = array( 'id', 'context', '_locale', '_fields' );
	if ( $post && in_array( $post->post_status, array( 'publish', 'future' ), true )
		&& ! array_diff( $sent, array_merge( $plain, array( 'menu_order', 'labmates_section' ) ) ) ) {
		return null;
	}
	// Undoing a removal puts someone back exactly as they were, which says
	// nothing new about them: only the status they had when binned, which
	// core recorded, and nothing else.
	if ( $post && 'trash' === $post->post_status && get_post_meta( $post->ID, '_wp_trash_meta_status', true ) === $status
		&& ! array_diff( $sent, array_merge( $plain, array( 'status' ) ) ) ) {
		return null;
	}
	if ( ! $listed || ! in_array( $how, labmates_agreement_ways(), true ) ) {
		return $fail( 'labmates_listing_agreement_required', __( 'A person can be shown only once they have agreed to be listed.', 'labmates' ) );
	}
	$photo = isset( $request['featured_media'] ) ? (int) $request['featured_media'] : ( $id ? (int) get_post_thumbnail_id( $id ) : 0 );
	$ok    = array_key_exists( 'photo', $given ) ? (bool) $given['photo'] : ( $photo && (int) $stored( 'labmates_photo_ok' ) === $photo && 'carried' !== $stored( 'labmates_photo_ok_how' ) );
	if ( $photo && ! $ok ) {
		return $fail( 'labmates_photo_agreement_required', __( 'A person can be shown with a photo only once they have agreed to the photo.', 'labmates' ) );
	}
	return null;
}

/**
 * Writes the agreement, stamping when and who.  Runs after the photo is set,
 * so a photo agreement is to the photo the person now has.
 *
 * @param mixed   $value Validated field value.
 * @param WP_Post $post  The person.
 * @return true|WP_Error
 */
function labmates_update_agreement( $value, $post ) {
	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to edit this person.', 'labmates' ), array( 'status' => rest_authorization_required_code() ) );
	}
	$id    = $post->ID;
	$value = (array) $value;
	$put   = static function ( $prefix, $value ) use ( $id ) {
		foreach ( array( '', '_date', '_by' ) as $i => $suffix ) {
			if ( $value ) {
				update_post_meta( $id, $prefix . $suffix, array( $value, gmdate( 'c' ), get_current_user_id() )[ $i ] );
			} else {
				delete_post_meta( $id, $prefix . $suffix );
			}
		}
	};
	if ( array_key_exists( 'listed', $value ) || array_key_exists( 'how', $value ) ) {
		$agreed = 'agreed' === labmates_listing_basis( $id );
		$was    = $agreed ? (string) get_post_meta( $id, 'labmates_listed_ok_how', true ) : '';
		$listed = $value['listed'] ?? $agreed;
		$how    = (string) ( $value['how'] ?? $was );
		if ( $listed && in_array( $how, labmates_agreement_ways(), true ) && $how !== $was ) {
			$put( 'labmates_listed_ok', true );
			update_post_meta( $id, 'labmates_listed_ok_how', $how );
			delete_post_meta( $id, 'labmates_listed_ok_source' ); // The tick replaces a carried record.
			delete_post_meta( $id, 'labmates_listed_ok_entry' );
		} elseif ( ! $listed && array_key_exists( 'listed', $value ) ) {
			$put( 'labmates_listed_ok', false ); // Unticked: no record of either kind is left.
			foreach ( array( '_how', '_source', '_entry' ) as $suffix ) {
				delete_post_meta( $id, 'labmates_listed_ok' . $suffix );
			}
		}
	}
	if ( array_key_exists( 'photo', $value ) ) {
		$photo = $value['photo'] ? (int) get_post_thumbnail_id( $id ) : 0;
		if ( (int) get_post_meta( $id, 'labmates_photo_ok', true ) !== $photo || 'carried' === get_post_meta( $id, 'labmates_photo_ok_how', true ) ) {
			$put( 'labmates_photo_ok', $photo );
			delete_post_meta( $id, 'labmates_photo_ok_how' );
		}
	}
	return true;
}

/**
 * The photo's status, for the form (design §2, §5), as the REST field
 * labmates_photo: whether they own it, whether it was checked for location
 * and why not, and what would become of it if they were deleted.
 *
 * @param array $data The person as prepared for the response.
 * @return array|null
 */
function labmates_get_photo_status( $data ) {
	$id = (int) $data['id'];
	if ( ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	$photo = (int) get_post_thumbnail_id( $id );
	$fate  = labmates_photo_removal( $id );
	unset( $fate['photo'] );
	return array_merge(
		array( 'own' => labmates_photo_is_owned_by( $photo, $id ) ),
		labmates_photo_check( $id ),
		array( 'on_delete' => $fate )
	);
}
