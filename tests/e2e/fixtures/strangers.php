<?php
/**
 * Test environment only, never shipped.  Puts people into a page's plain
 * copy who are not in this site's records, as a page brought in from
 * another site holds them: three invented visiting fellows are made, the
 * page's copy is drawn with them in it, and they are deleted for good with
 * their section, leaving the copy as it was written.  The import's memory
 * is forgotten, so a run starts fresh.  Prints their names as JSON.  The
 * copy carries another site's mark, not this one's.
 *
 * With a removal page, the block names it.  With "first-run", the page is
 * put on the note the plugin's first run makes (labmates_take_first_run_snapshot()),
 * as if it had been in the site before the plugin first ran here.
 *
 * Run: wp eval-file tests/e2e/fixtures/strangers.php <page> [layout] [removal page] [first-run]
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

$labmates_page   = (int) ( $args[0] ?? 0 );
$labmates_layout = (string) ( $args[1] ?? 'auto' );
$labmates_term   = wp_insert_term( 'Visiting Fellows', 'labmates_section' );
$labmates_names  = array( 'Ottilie Penhallow', 'Bram Okonjo-Reyes', 'Yusra Calloway' );
$labmates_ids    = array();
foreach ( $labmates_names as $labmates_order => $labmates_name ) {
	$labmates_ids[] = wp_insert_post(
		array(
			'post_type'    => 'labmates_person',
			'post_status'  => 'publish',
			'post_title'   => $labmates_name,
			'post_excerpt' => 'Visiting for a year from elsewhere.',
			'menu_order'   => $labmates_order,
			'meta_input'   => array(
				'labmates_role'          => 'Visiting fellow',
				'labmates_email'         => 'fellow' . $labmates_order . '@example.org',
				'labmates_show_email'    => 0 === $labmates_order,
				'labmates_links'         => array( array( 'url' => 'https://example.org/fellow' . $labmates_order ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				'labmates_listed_ok'     => true,
				'labmates_listed_ok_how' => 'email',
			),
		)
	);
	wp_set_object_terms( end( $labmates_ids ), array( $labmates_term['term_id'] ), 'labmates_section' );
}
// The first has a picture from the media library, attached to nothing.
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
$labmates_png = get_temp_dir() . 'labmates-fellow.png';
imagepng( imagecreatetruecolor( 480, 600 ), $labmates_png );
$labmates_photo = media_handle_sideload(
	array(
		'name'     => 'fellow-portrait.png',
		'tmp_name' => $labmates_png,
	),
	0
);
set_post_thumbnail( $labmates_ids[0], $labmates_photo );
update_post_meta( $labmates_ids[0], 'labmates_photo_ok', $labmates_photo );
$labmates_attrs = array( 'layout' => $labmates_layout ) + ( empty( $args[2] ) ? array() : array( 'removalPage' => (int) $args[2] ) );
$labmates_block = '<!-- wp:labmates/roster ' . wp_json_encode( $labmates_attrs ) . ' -->';
// Another site's mark, and its own line for asking to be removed.
$labmates_copy = str_replace( labmates_site_signature(), 'e15e0e15e0e15e0e', labmates_draw_copy( array( 'layout' => $labmates_layout ) ) );
$labmates_copy = substr( $labmates_copy, 0, -6 ) . '<p class="labmates-removal">To be removed from this page, <a href="https://elsewhere.example/contact/">ask here</a>.</p>' . "\n</div>";
foreach ( $labmates_ids as $labmates_id ) {
	wp_delete_post( $labmates_id, true );
}
wp_delete_term( $labmates_term['term_id'], 'labmates_section' );
labmates_redraw_this_request( false );
delete_option( 'labmates_redraw_pending' );
delete_option( 'labmates_imported' );

global $wpdb;
$wpdb->update( $wpdb->posts, array( 'post_content' => "<!-- wp:paragraph -->\n<p>Our group.</p>\n<!-- /wp:paragraph -->\n\n$labmates_block\n$labmates_copy\n<!-- /wp:labmates/roster -->" ), array( 'ID' => $labmates_page ) ); // phpcs:ignore WordPress.DB
clean_post_cache( $labmates_page );
if ( 'first-run' === ( $args[3] ?? '' ) ) {
	$labmates_kept = array();
	labmates_put_copies( get_post( $labmates_page )->post_content, false, false, $labmates_kept );
	update_option( 'labmates_first_run', array( $labmates_page => $labmates_kept ) + (array) get_option( 'labmates_first_run', array() ) );
}
labmates_redraw_copies(); // As the next change anywhere would: the page is kept, and listed.
echo wp_json_encode( array( 'names' => $labmates_names ) );
