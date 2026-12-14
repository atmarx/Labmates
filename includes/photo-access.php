<?php
/**
 * Who may reach a person's own picture through WordPress's media routes
 * (SPEC §6.20, §6.22).  A picture uploaded for a person is "blocked" for a
 * user who may not edit that person, unless a record lets that very
 * picture be drawn.  A blocked picture is left out of the REST media list,
 * its REST item answers as missing, and its attachment page, search
 * results, comment feed and oEmbed find nothing.
 *
 * Hooks: rest_attachment_query, posts_results,
 * rest_request_before_callbacks and oembed_response_data.
 *
 * Owns no options or meta; it reads the owner meta written by photo.php.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a picture is blocked for the current user: it was uploaded for
 * a person (it has an owner), the user may not edit that person, and no
 * record lets that very picture be drawn (SPEC §6.20, §6.22).  What this
 * guards is WordPress's REST item and media list, the attachment's own
 * page and oEmbed; the dashboard's own media grid (admin-ajax) is not one
 * of them, so this is not "private": it is for visitors and anyone who may
 * not edit the person.
 *
 * @param int $attachment Attachment ID.
 * @return bool
 */
function labmates_photo_blocked( $attachment ) {
	$owner = (int) get_post_meta( (int) $attachment, '_labmates_photo_owner', true );
	if ( ! $owner || current_user_can( 'edit_post', $owner ) ) {
		return false;
	}
	return ! ( labmates_may_show( $owner ) && labmates_photo_agreed( $owner ) === (int) $attachment );
}

/**
 * Every picture with an owner that is blocked for the current user.  A lab
 * has a few dozen people, so this is a short list.
 *
 * @return int[]
 */
function labmates_blocked_photos() {
	$owned = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_key'       => '_labmates_photo_owner', // phpcs:ignore WordPress.DB.SlowDBQuery -- a short list, one indexed key.
		)
	);
	return array_values( array_filter( array_map( 'intval', $owned ), 'labmates_photo_blocked' ) );
}

/**
 * Leaves blocked pictures out of core's media list over REST, with parent,
 * include and search.  WordPress ignores post__not_in when post__in is
 * given, so an include is narrowed instead; narrowed to nothing, it asks
 * for nothing.
 *
 * @param array $args Query arguments.
 * @return array
 */
function labmates_leave_out_blocked_photos( $args ) {
	$blocked = labmates_blocked_photos();
	if ( ! empty( $args['post__in'] ) ) {
		$args['post__in'] = array_values( array_diff( array_map( 'intval', (array) $args['post__in'] ), $blocked ) );
		$args['post__in'] = $args['post__in'] ? $args['post__in'] : array( 0 );
	} else {
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a few IDs, on core's paged list.
		$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), $blocked );
	}
	return $args;
}

/**
 * Takes blocked pictures out of what the site's own main query found, which
 * is what finds an attachment's page (by attachment_id or by its pretty
 * address), search results and an attachment's comment feed.  A page left
 * with nothing found is WordPress's own 404.
 *
 * @param WP_Post[] $posts What the query found.
 * @param WP_Query  $query The query.
 * @return WP_Post[]
 */
function labmates_drop_blocked_photos( $posts, $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return $posts;
	}
	return array_values( array_filter( $posts, static fn( $post ) => 'attachment' !== $post->post_type || ! labmates_photo_blocked( $post->ID ) ) );
}

/**
 * Core's route for one picture answers a blocked one as it answers a
 * picture that does not exist.
 *
 * @param mixed           $response A result already reached, if any.
 * @param array           $handler  The matched handler.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function labmates_block_media_item( $response, $handler, $request ) {
	$callback = $handler['callback'] ?? null;
	if ( ! is_wp_error( $response ) && is_array( $callback ) && $callback[0] instanceof WP_REST_Attachments_Controller
		&& 'get_item' === $callback[1] && labmates_photo_blocked( (int) $request['id'] ) ) {
		return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'labmates' ), array( 'status' => 404 ) );
	}
	return $response;
}

/**
 * Hooks the media routes.
 */
function labmates_watch_photo_access() {
	add_filter( 'rest_attachment_query', 'labmates_leave_out_blocked_photos' );
	add_filter( 'posts_results', 'labmates_drop_blocked_photos', 10, 2 );
	add_filter( 'rest_request_before_callbacks', 'labmates_block_media_item', 10, 3 );
	add_filter( 'oembed_response_data', static fn( $data, $post ) => labmates_photo_blocked( $post->ID ) ? false : $data, 10, 2 );
}
