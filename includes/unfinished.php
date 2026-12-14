<?php
/**
 * Unfinished people (SPEC §6.22).  When someone new is given a photo in
 * the form before they are saved, the server creates them as an
 * auto-draft first, so the picture can be uploaded for them and is never
 * anyone else's.  If the form is never saved, a scheduled sweep deletes
 * that person for good a day later, which takes their pictures with them.
 *
 * Hooks: transition_post_status (the timestamp goes once they are saved)
 * and the scheduled event labmates_sweep_unfinished (the sweep).
 *
 * Meta it owns: _labmates_unfinished on a person, the time the form
 * started them, written by the server alone.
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
 * Records when the form started a person, unfinished, and books the sweep.
 * The timestamp is written only here, by the server, when a create request
 * with the `labmates_unfinished` argument makes them; never by a request,
 * the custom-fields box, or any other route (the key is protected and its
 * auth says no).  Removed by the first save that gives them a real status
 * (labmates_clear_unfinished_timestamp()).
 *
 * @param int $person The person.
 */
function labmates_timestamp_unfinished( $person ) {
	update_post_meta( $person, '_labmates_unfinished', time() );
	labmates_book_sweep( time() + labmates_unfinished_for() );
}

/**
 * The timestamp goes when they stop being an auto-draft.
 *
 * @param string  $now  New status.
 * @param string  $was  Old status.
 * @param WP_Post $post The post.
 */
function labmates_clear_unfinished_timestamp( $now, $was, $post ) {
	if ( 'auto-draft' !== $now && 'labmates_person' === $post->post_type ) {
		delete_post_meta( $post->ID, '_labmates_unfinished' );
	}
}

/**
 * Registers the timestamp's meta key so that only the server writes it.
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
 * in hand.  A person is taken only if all hold: they have our timestamp, it
 * is a day old, they are still an auto-draft, and there is no record of
 * either kind about them.  An auto-draft of ours with no timestamp (the
 * dashboard's own "Add new" makes one) is left to WordPress's own seven-day
 * cleanup, which takes the pictures they own the same way.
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
		} elseif ( '' === labmates_listing_basis( $id ) ) {
			wp_delete_post( $id, true );
		}
	}
	if ( $next ) {
		labmates_book_sweep( $next + labmates_unfinished_for() );
	}
}

/**
 * Hooks the sweep, and the end of a person's unfinished state.
 */
function labmates_watch_unfinished() {
	add_action( 'labmates_sweep_unfinished', 'labmates_sweep_unfinished' );
	add_action( 'transition_post_status', 'labmates_clear_unfinished_timestamp', 10, 3 );
}
