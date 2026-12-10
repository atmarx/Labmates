<?php
/**
 * Test environment only, never shipped.  Writes Team Members' data as
 * Team Members 5.4.2 keeps it, for the import's browser test, and prints
 * what it made as JSON.  Run after lab.php.
 *
 * Run: wp eval-file tests/e2e/fixtures/teams.php [clear]
 *
 * Every team, every page whose address starts "our-team", and the import's
 * memory are replaced; with "clear", only removed.  Two teams: Visiting
 * Scholars, published and on a published page, so its three arrive shown;
 * Former Members, a draft, so its two arrive hidden.  The names are
 * invented.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

foreach ( get_posts( array( 'post_type' => array( 'tmm', 'page' ), 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $labmates_post ) { // phpcs:ignore
	if ( 'tmm' === $labmates_post->post_type || str_starts_with( $labmates_post->post_name, 'our-team' ) ) {
		wp_delete_post( $labmates_post->ID, true );
	}
}
delete_option( 'labmates_imported' );
if ( in_array( 'clear', $args ?? array(), true ) ) {
	echo wp_json_encode( array( 'cleared' => true ) );
	return;
}

$labmates_entry = static function ( $first, $last, $job, $photo = '' ) {
	$entry = array(
		'_tmm_firstname' => $first,
		'_tmm_lastname'  => $last,
		'_tmm_job'       => $job,
		'_tmm_desc'      => "<p>$first works on soil microbes.</p>",
		'_tmm_photo'     => $photo,
		'_tmm_photo_url' => '',
	);
	foreach ( array( 1, 2, 3 ) as $i ) {
		$entry += array(
			"_tmm_sc_type$i"  => 'nada',
			"_tmm_sc_title$i" => '',
			"_tmm_sc_url$i"   => '',
		);
	}
	return $entry;
};
// Written by someone who may manage people (stage 4a-fix): an administrator.
$labmates_admin = (int) get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
)[0];
$labmates_team  = static function ( $title, $status, $entries ) use ( $labmates_admin ) {
	$id = wp_insert_post(
		array(
			'post_type'   => 'tmm',
			'post_status' => $status,
			'post_title'  => $title,
			'post_name'   => sanitize_title( $title ),
			'post_author' => $labmates_admin,
		)
	);
	update_post_meta( $id, '_tmm_head', wp_slash( $entries ) );
	return $id;
};

// A picture uploaded years ago and used nowhere else, with a location in it.
$labmates_gps = get_temp_dir() . 'labmates-team-old.jpg';
copy( dirname( __DIR__, 3 ) . '/artifacts/stage-2c/fixtures/gps.jpg', $labmates_gps );
$labmates_alone = media_handle_sideload(
	array(
		'name'     => 'team-photo-old.jpg',
		'tmp_name' => $labmates_gps,
	),
	0
);
// A picture that is also on the About page.
$labmates_shared = (int) get_page_by_path( 'about-the-lab' )->ID;
$labmates_used   = (int) get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'name' => 'library-picture', 'fields' => 'ids' ) )[0]; // phpcs:ignore
wp_update_post(
	array(
		'ID'           => $labmates_shared,
		'post_content' => '<!-- wp:image --><figure class="wp-block-image"><img class="wp-image-' . $labmates_used . '" src="' . esc_url( wp_get_attachment_url( $labmates_used ) ) . '" alt=""/></figure><!-- /wp:image -->',
	)
);

$labmates_visiting = $labmates_team(
	'Visiting Scholars',
	'publish',
	array(
		$labmates_entry( 'Ines', 'Okonkwo-Hale', 'Visiting professor', wp_get_attachment_url( $labmates_alone ) ),
		$labmates_entry( 'Tobiah', 'Marchetti', 'Visiting student', wp_get_attachment_url( $labmates_used ) ),
		$labmates_entry( 'Wren', 'Abernathy-Soto', 'Fulbright scholar', 'https://elsewhere.example/wren.jpg' ),
	)
);
// Uploaded while editing that team, as Team Members' own screen does it.
wp_update_post(
	array(
		'ID'          => $labmates_alone,
		'post_parent' => $labmates_visiting,
		'post_author' => $labmates_admin, // Uploaded by someone who may manage people, as the team was.
	)
);
$labmates_team(
	'Former Members',
	'draft',
	array(
		$labmates_entry( 'Pell', 'Ostrander', 'Lab manager' ),
		$labmates_entry( 'Quilla', 'Vantongeren', 'Undergraduate' ),
	)
);
$labmates_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Our team',
		'post_name'    => 'our-team',
		'post_author'  => $labmates_admin,
		'post_content' => "<!-- wp:shortcode -->\n[tmm name=\"visiting-scholars\"]\n<!-- /wp:shortcode -->",
	)
);
echo wp_json_encode(
	array(
		'shown'  => array( 'Ines Okonkwo-Hale', 'Tobiah Marchetti', 'Wren Abernathy-Soto' ),
		'hidden' => array( 'Pell Ostrander', 'Quilla Vantongeren' ),
		'page'   => $labmates_page,
	)
);
