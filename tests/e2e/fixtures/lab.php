<?php
/**
 * Test environment only, never shipped.  Resets the development site to a
 * small invented lab for the editing tests, and prints what it made as JSON.
 *
 * Run: wp eval-file tests/e2e/fixtures/lab.php [empty] [long] [tight]
 *
 * "long" adds forty visitors to Visiting Scholars, numbered 1024 apart as
 * the editor numbers them; "tight" numbers them 0, 1, 2… instead, as a
 * site from before the gaps has them, so the first move finds no room.
 *
 * Every person, every page whose address starts "people", "about-the-lab"
 * or "contact-example", and every section beyond the five defaults and
 * Visiting Scholars is replaced.  The names are the seed's invented ones.
 * Everyone agreed to be listed except Chen Yaxley, who was already listed
 * before the plugin came ("carried").
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

$labmates_empty = in_array( 'empty', $args ?? array(), true );
$labmates_long  = in_array( 'long', $args ?? array(), true );
$labmates_tight = in_array( 'tight', $args ?? array(), true );

foreach ( get_posts( array( 'post_type' => 'labmates_person', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $labmates_id ) { // phpcs:ignore
	wp_delete_post( $labmates_id, true );
}
foreach ( get_posts( array( 'post_type' => 'labmates_person', 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $labmates_id ) { // phpcs:ignore
	wp_delete_post( $labmates_id, true );
}
foreach ( get_posts( array( 'post_type' => 'attachment', 'posts_per_page' => -1, 'fields' => 'ids', 'post_status' => 'any' ) ) as $labmates_id ) { // phpcs:ignore
	wp_delete_attachment( $labmates_id, true );
}
foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $labmates_page ) { // phpcs:ignore
	if ( preg_match( '~^(people|about-the-lab|contact-example)~', $labmates_page->post_name ) ) {
		wp_delete_post( $labmates_page->ID, true );
	}
}
delete_option( 'labmates_redraw_pending' );

$labmates_defaults = array( 'principal-investigator', 'postdoctoral-researchers', 'graduate-students', 'undergraduates', 'staff' );
foreach ( get_terms( array( 'taxonomy' => 'labmates_section', 'hide_empty' => false ) ) as $labmates_term ) { // phpcs:ignore
	if ( ! in_array( $labmates_term->slug, $labmates_defaults, true ) ) {
		wp_delete_term( $labmates_term->term_id, 'labmates_section' );
	}
}
foreach ( $labmates_defaults as $labmates_order => $labmates_slug ) {
	$labmates_term = get_term_by( 'slug', $labmates_slug, 'labmates_section' );
	wp_update_term( $labmates_term->term_id, 'labmates_section', array( 'name' => ucwords( str_replace( '-', ' ', $labmates_slug ) ) ) );
	update_term_meta( $labmates_term->term_id, 'labmates_order', $labmates_order );
	update_term_meta( $labmates_term->term_id, 'labmates_layout', 'auto' );
}
$labmates_visiting = wp_insert_term( 'Visiting Scholars', 'labmates_section' );
update_term_meta( $labmates_visiting['term_id'], 'labmates_order', 5 );

$labmates_section = static fn( $slug ) => get_term_by( 'slug', $slug, 'labmates_section' )->term_id;
$labmates_made    = array();
$labmates_lab     = array(
	array( 'Solveig Marrow', 'principal-investigator', 'Professor of Marine Sciences', true, array() ),
	array( 'Mirembe Nakato', 'postdoctoral-researchers', 'Postdoctoral Researcher', true, array() ),
	array( 'Tavita Faleolo', 'graduate-students', 'PhD candidate', true, array() ),
	array( 'Noor El-Hadary', 'graduate-students', 'PhD student', true, array() ),
	array( 'Jasper Quillfeather', 'graduate-students', 'MS student', true, array() ),
	array( 'Chen Yaxley', 'staff', 'Lab manager', false, array() ),
	array(
		'Lucia Fenwick',
		'graduate-students',
		'PhD 2024',
		true,
		array(
			'labmates_status'    => 'alumni',
			'labmates_year_left' => 2024,
		),
	),
);
foreach ( $labmates_empty ? array() : $labmates_lab as $labmates_order => list( $labmates_name, $labmates_slug, $labmates_role, $labmates_agreed, $labmates_meta ) ) {
	$labmates_meta['labmates_role'] = $labmates_role;
	if ( $labmates_agreed ) {
		$labmates_meta += array(
			'labmates_listed_ok'      => true,
			'labmates_listed_ok_how'  => 'email',
			'labmates_listed_ok_date' => gmdate( 'c' ),
		);
	}
	$labmates_id = wp_insert_post(
		array(
			'post_type'    => 'labmates_person',
			'post_status'  => 'publish',
			'post_title'   => $labmates_name,
			'post_excerpt' => '',
			'menu_order'   => $labmates_order,
			'meta_input'   => $labmates_meta,
		)
	);
	wp_set_object_terms( $labmates_id, array( $labmates_section( $labmates_slug ) ), 'labmates_section' );
	if ( ! $labmates_agreed ) {
		// Shown here before the plugin came: the second kind of record (SPEC §9).
		labmates_record_already_listed( $labmates_id, 'team-members', array( 1, 1 ) );
	}
	$labmates_made[ $labmates_name ] = $labmates_id;
}

for ( $labmates_n = 1; $labmates_long && $labmates_n <= 40; $labmates_n++ ) {
	$labmates_name = sprintf( 'Visitor %02d', $labmates_n );
	$labmates_id   = wp_insert_post(
		array(
			'post_type'   => 'labmates_person',
			'post_status' => 'publish',
			'post_title'  => $labmates_name,
			'menu_order'  => $labmates_tight ? $labmates_n - 1 : $labmates_n * 1024,
			'meta_input'  => array(
				'labmates_role'          => 'Visiting scholar',
				'labmates_listed_ok'     => true,
				'labmates_listed_ok_how' => 'email',
			),
		)
	);
	wp_set_object_terms( $labmates_id, array( $labmates_visiting['term_id'] ), 'labmates_section' );
	$labmates_made[ $labmates_name ] = $labmates_id;
}

$labmates_page = static fn( $title, $name, $content ) => wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $title,
		'post_name'    => $name,
		'post_content' => $content,
	)
);

// A JPEG as a phone writes one, with where it was taken (the same bytes as
// the PHPUnit helper, tests/phpunit/class-labmates-testcase.php gps_jpeg()).
$labmates_image = imagecreatetruecolor( 600, 750 );
imagefilledrectangle( $labmates_image, 0, 0, 600, 750, imagecolorallocate( $labmates_image, 90, 140, 200 ) );
ob_start();
imagejpeg( $labmates_image, null, 90 );
$labmates_jpeg  = (string) ob_get_clean();
$labmates_entry = static fn( $tag, $type, $count, $value ) => pack( 'vvV', $tag, $type, $count ) . $value;
$labmates_ifd0  = pack( 'v', 2 ) . $labmates_entry( 0x0112, 3, 1, pack( 'vv', 1, 0 ) ) . $labmates_entry( 0x8825, 4, 1, pack( 'V', 38 ) ) . pack( 'V', 0 );
$labmates_gps   = pack( 'v', 4 ) . $labmates_entry( 0x0001, 2, 2, "N\0\0\0" ) . $labmates_entry( 0x0002, 5, 3, pack( 'V', 92 ) ) . $labmates_entry( 0x0003, 2, 2, "W\0\0\0" ) . $labmates_entry( 0x0004, 5, 3, pack( 'V', 116 ) ) . pack( 'V', 0 );
$labmates_tiff  = "II*\0" . pack( 'V', 8 ) . $labmates_ifd0 . $labmates_gps . implode( '', array_map( static fn( $n ) => pack( 'VV', $n, 1 ), array( 39, 57, 2, 75, 9, 49 ) ) );
$labmates_xmp   = "http://ns.adobe.com/xap/1.0/\0" . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"><rdf:Description xmlns:exif="http://ns.adobe.com/exif/1.0/" exif:GPSLatitude="39,57.03N" exif:GPSLongitude="75,9.82W"/></rdf:RDF></x:xmpmeta>';
$labmates_seg   = static fn( $body ) => "\xFF\xE1" . pack( 'n', strlen( $body ) + 2 ) . $body;
$labmates_dir   = dirname( __DIR__, 3 ) . '/artifacts/stage-2c/fixtures';
wp_mkdir_p( $labmates_dir );
file_put_contents( "$labmates_dir/gps.jpg", substr( $labmates_jpeg, 0, 2 ) . $labmates_seg( "Exif\0\0" . $labmates_tiff ) . $labmates_seg( $labmates_xmp ) . substr( $labmates_jpeg, 2 ) ); // phpcs:ignore
// The same, with something after the end of the picture, as a phone's
// motion photo has; and a PNG, which cannot be checked.
file_put_contents( "$labmates_dir/attached.jpg", file_get_contents( "$labmates_dir/gps.jpg" ) . 'a short video would be here' ); // phpcs:ignore
imagepng( imagecreatetruecolor( 300, 375 ), "$labmates_dir/plain.png" );

// A picture already in the library, attached to nothing.
$labmates_png = get_temp_dir() . 'labmates-library.png';
imagepng( imagecreatetruecolor( 400, 400 ), $labmates_png );
$labmates_library = media_handle_sideload(
	array(
		'name'     => 'library-picture.png',
		'tmp_name' => $labmates_png,
	),
	0,
	'Library picture'
);

$labmates_out = array(
	'people'   => $labmates_made,
	'page'     => $labmates_page( 'People', 'people', "<!-- wp:paragraph -->\n<p>Our group.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:labmates/roster /-->" ),
	'contact'  => $labmates_page( 'Contact', 'contact-example', '<!-- wp:paragraph --><p>Write to us.</p><!-- /wp:paragraph -->' ),
	'about'    => $labmates_page( 'About the lab', 'about-the-lab', '<!-- wp:paragraph --><p>About us.</p><!-- /wp:paragraph -->' ),
	'library'  => $labmates_library,
	'sections' => array_map( $labmates_section, array_combine( array_merge( $labmates_defaults, array( 'visiting-scholars' ) ), array_merge( $labmates_defaults, array( 'visiting-scholars' ) ) ) ),
	'gps'      => 'artifacts/stage-2c/fixtures/gps.jpg',
	'attached' => 'artifacts/stage-2c/fixtures/attached.jpg',
	'png'      => 'artifacts/stage-2c/fixtures/plain.png',
);
labmates_redraw_copies();
echo wp_json_encode( $labmates_out );
