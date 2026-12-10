<?php
/**
 * A picture uploaded for a person is never loose (SPEC §6.22).  A person
 * left unfinished is swept away with their pictures, and WordPress's own
 * doors to a marked picture open for a visitor only while that picture may
 * be drawn.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * How long a person may stay unfinished before the sweep takes them: a day
 * from when the form started them.
 *
 * @return int Seconds.
 */
function labmates_unfinished_for() {
	return DAY_IN_SECONDS;
}

/**
 * Marks a person as started by the form, unfinished, with when.  Written
 * only here, by the server, when `labmates_unfinished` creates them; never
 * by a request, the custom-fields box, or any other route (it is protected
 * and its auth says no).  Removed by the first save that gives them a real
 * status (labmates_unfinished_ends()).
 *
 * @param int $person The person.
 */
function labmates_mark_unfinished( $person ) {
	update_post_meta( $person, '_labmates_unfinished', time() );
	labmates_book_sweep( time() + labmates_unfinished_for() );
}

/**
 * The mark goes when they stop being an auto-draft.
 *
 * @param string  $now  New status.
 * @param string  $was  Old status.
 * @param WP_Post $post The post.
 */
function labmates_unfinished_ends( $now, $was, $post ) {
	if ( 'auto-draft' !== $now && 'labmates_person' === $post->post_type ) {
		delete_post_meta( $post->ID, '_labmates_unfinished' );
	}
}

/**
 * The mark is the server's alone.
 */
function labmates_register_unfinished_meta() {
	register_post_meta(
		'labmates_person',
		'_labmates_unfinished',
		array(
			'type'          => 'integer',
			'single'        => true,
			'show_in_rest'  => false,
			'auth_callback' => '__return_false',
		)
	);
}

/**
 * Books the sweep, unless one is already booked (which is always sooner).
 *
 * @param int $at When.
 */
function labmates_book_sweep( $at ) {
	if ( ! wp_next_scheduled( 'labmates_sweep_unfinished' ) ) {
		wp_schedule_single_event( $at, 'labmates_sweep_unfinished' );
	}
}

/**
 * Deletes for good every person the form started and nobody finished, a
 * day on, which takes their pictures with them
 * (labmates_photo_before_delete()), and books the next sweep for any still
 * in hand.  A person is taken only if all hold: our mark is on them, it is
 * a day old, they are still an auto-draft, and there is no record of either
 * kind about them.  An auto-draft of ours with no mark (the dashboard's own
 * "Add new" makes one) is left to WordPress's own seven-day cleanup, which
 * takes pictures marked as theirs the same way.
 */
function labmates_sweep_unfinished() {
	$cut  = time() - labmates_unfinished_for();
	$next = 0;
	foreach ( get_posts(
		array(
			'post_type'      => 'labmates_person',
			'post_status'    => 'auto-draft',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_key'       => '_labmates_unfinished', // phpcs:ignore WordPress.DB.SlowDBQuery -- once a day, a short list.
		)
	) as $id ) {
		$started = (int) get_post_meta( $id, '_labmates_unfinished', true );
		if ( $started > $cut ) {
			$next = $next ? min( $next, $started ) : $started;
		} elseif ( '' === labmates_listing( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
	if ( $next ) {
		labmates_book_sweep( $next + labmates_unfinished_for() );
	}
}

/**
 * Whether a picture is closed to the current user: it is marked as a
 * person's, they may not edit that person, and no record lets that very
 * picture be drawn (SPEC §6.20, §6.22).  The doors this guards are
 * WordPress's REST item and media list, the attachment's own page and
 * oEmbed; the dashboard's own media grid (admin-ajax) is not one of them,
 * so this is not "private": it is for visitors and anyone who may not edit
 * the person.
 *
 * @param int $attachment Attachment ID.
 * @return bool
 */
function labmates_photo_closed( $attachment ) {
	$owner = (int) get_post_meta( (int) $attachment, '_labmates_photo_owner', true );
	if ( ! $owner || current_user_can( 'edit_post', $owner ) ) {
		return false;
	}
	return ! ( labmates_may_show( $owner ) && labmates_photo_agreed( $owner ) === (int) $attachment );
}

/**
 * Every marked picture closed to the current user.  A lab has a few dozen
 * people, so this is a short list.
 *
 * @return int[]
 */
function labmates_closed_photos() {
	$marked = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_key'       => '_labmates_photo_owner', // phpcs:ignore WordPress.DB.SlowDBQuery -- a short list, one indexed key.
		)
	);
	return array_values( array_filter( array_map( 'intval', $marked ), 'labmates_photo_closed' ) );
}

/**
 * Leaves closed pictures out of core's media list over REST, with parent,
 * include and search.  WordPress ignores post__not_in when post__in is
 * given, so an include is narrowed instead; narrowed to nothing, it asks
 * for nothing.
 *
 * @param array $args Query arguments.
 * @return array
 */
function labmates_leave_out_closed( $args ) {
	$closed = labmates_closed_photos();
	if ( ! empty( $args['post__in'] ) ) {
		$args['post__in'] = array_values( array_diff( array_map( 'intval', (array) $args['post__in'] ), $closed ) );
		$args['post__in'] = $args['post__in'] ? $args['post__in'] : array( 0 );
	} else {
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a few IDs, on core's paged list.
		$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), $closed );
	}
	return $args;
}

/**
 * Takes closed pictures out of what the site's own main query found, which
 * is what finds an attachment's page (by attachment_id or by its pretty
 * address), search results and an attachment's comment feed.  A page left
 * with nothing found is WordPress's own 404.
 *
 * @param WP_Post[] $posts What the query found.
 * @param WP_Query  $query The query.
 * @return WP_Post[]
 */
function labmates_drop_closed( $posts, $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return $posts;
	}
	return array_values( array_filter( $posts, static fn( $post ) => 'attachment' !== $post->post_type || ! labmates_photo_closed( $post->ID ) ) );
}

/**
 * Core's route for one picture answers a closed one as it answers a picture
 * that does not exist.
 *
 * @param mixed           $response A result already reached, if any.
 * @param array           $handler  The matched handler.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function labmates_close_media_item( $response, $handler, $request ) {
	$callback = $handler['callback'] ?? null;
	if ( ! is_wp_error( $response ) && is_array( $callback ) && $callback[0] instanceof WP_REST_Attachments_Controller
		&& 'get_item' === $callback[1] && labmates_photo_closed( (int) $request['id'] ) ) {
		return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'labmates' ), array( 'status' => 404 ) );
	}
	return $response;
}

/**
 * Hooks the sweep and the doors.
 */
function labmates_watch_loose() {
	add_action( 'labmates_sweep_unfinished', 'labmates_sweep_unfinished' );
	add_action( 'transition_post_status', 'labmates_unfinished_ends', 10, 3 );
	add_filter( 'rest_attachment_query', 'labmates_leave_out_closed' );
	add_filter( 'posts_results', 'labmates_drop_closed', 10, 2 );
	add_filter( 'rest_request_before_callbacks', 'labmates_close_media_item', 10, 3 );
	add_filter( 'oembed_response_data', static fn( $data, $post ) => labmates_photo_closed( $post->ID ) ? false : $data, 10, 2 );
}
