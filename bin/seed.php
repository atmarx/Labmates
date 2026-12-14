<?php
/**
 * Development only, never shipped.  Fills the development site with the
 * invented lab from design/index.html, with linocut portraits of invented
 * people (bin/portraits/: drawn by an image model from a written description
 * of each, nobody real, nothing downloaded at seed time), and a "People"
 * page holding the block.
 *
 * Run: npm run seed, or with block options:
 *     npm run seed                                   # the roster as designed
 *     npm run seed -- photoShape=circle cardSize=large   # with block options
 *     npm run seed -- align=wide                         # the editor's wide alignment
 *
 * It replaces every person, every page whose address starts "people", and
 * the site's title.  Run it against the development site only.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

/**
 * An HSL colour, as GD wants it.
 *
 * @param GdImage $image Image.
 * @param float   $h     Hue, degrees.
 * @param float   $s     Saturation, 0–1.
 * @param float   $l     Lightness, 0–1.
 * @return int
 */
function labmates_seed_hsl( $image, $h, $s, $l ) {
	$c   = ( 1 - abs( 2 * $l - 1 ) ) * $s;
	$x   = $c * ( 1 - abs( fmod( $h / 60, 2 ) - 1 ) );
	$m   = $l - $c / 2;
	$rgb = array( array( $c, $x, 0 ), array( $x, $c, 0 ), array( 0, $c, $x ), array( 0, $x, $c ), array( $x, 0, $c ), array( $c, 0, $x ) )[ (int) ( fmod( $h, 360 ) / 60 ) ];
	return imagecolorallocate( $image, ...array_map( static fn( $v ) => (int) round( ( $v + $m ) * 255 ), $rgb ) );
}

/**
 * A person's portrait: their linocut from bin/portraits/ when there is one,
 * otherwise a stand-in drawn from a number the way design/index.html draws
 * its own, a head and shoulders on a tinted ground.  Added to the media
 * library with its description.
 *
 * @param int    $seed The number.
 * @param string $name Whose stand-in it is.
 * @return int Attachment ID.
 */
function labmates_seed_portrait( $seed, $name ) {
	$painted = __DIR__ . '/portraits/' . sanitize_title( $name ) . '.jpg';
	if ( is_file( $painted ) ) {
		$file = wp_tempnam( 'labmates-seed' ) . '.jpg';
		copy( $painted, $file );
		return labmates_seed_media( $file, $name, 'jpg', 'Linocut portrait of ' . $name );
	}
	$image = imagecreatetruecolor( 640, 800 );
	$tilt  = ( $seed % 7 ) - 3;
	imagefill( $image, 0, 0, labmates_seed_hsl( $image, $seed, 0.28, 0.78 ) );
	imagefilledpolygon( $image, array( 0, 480 + $tilt * 20, 640, 480 - $tilt * 20, 640, 800, 0, 800 ), labmates_seed_hsl( $image, ( $seed + 40 ) % 360, 0.22, 0.70 ) );
	imagefilledellipse( $image, 320, 800, 512, 576, labmates_seed_hsl( $image, ( $seed + 200 ) % 360, 0.22, 0.34 ) );
	imagefilledellipse( $image, 320 + $tilt * 5, 328, 250, 294, labmates_seed_hsl( $image, ( $seed * 3 ) % 40 + 15, 0.38, ( 52 + ( $seed % 5 ) * 6 ) / 100 ) );
	$file = wp_tempnam( 'labmates-seed' ) . '.png';
	imagepng( $image, $file );
	return labmates_seed_media( $file, $name, 'png', 'Photo of ' . $name );
}

/**
 * Adds a seed portrait to the media library, with its description.
 *
 * @param string $file Temporary file, moved into the library.
 * @param string $name Whose portrait it is.
 * @param string $ext  File extension.
 * @param string $alt  Its description.
 * @return int Attachment ID.
 */
function labmates_seed_media( $file, $name, $ext, $alt ) {
	$id = media_handle_sideload(
		array(
			'name'     => sanitize_title( $name ) . '.' . $ext,
			'tmp_name' => $file,
		),
		0,
		/* translators: %s: a person's name. */
		sprintf( __( 'Stand-in portrait for %s', 'labmates' ), $name )
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $id );
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	update_post_meta( $id, '_labmates_seed', 1 );
	return $id;
}

/**
 * The lab, in the order drawn, from seed-lab.json beside this file.
 *
 * @return array<int,array>
 */
function labmates_seed_people() {
	return wp_json_file_decode( __DIR__ . '/seed-lab.json', array( 'associative' => true ) );
}

/**
 * Seeds the site.
 *
 * @param string[] $options Block options as key=value, checked as the block checks them.
 */
function labmates_seed( $options ) {
	foreach ( get_posts(
		array(
			'post_type'      => 'labmates_person',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	) as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( get_posts(
		array(
			'post_type'      => 'attachment',
			'meta_key'       => '_labmates_seed', // phpcs:ignore WordPress.DB.SlowDBQuery -- development only.
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	) as $id ) {
		wp_delete_attachment( $id, true );
	}
	foreach ( get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'any',
			'posts_per_page' => -1,
		)
	) as $page ) {
		if ( str_starts_with( $page->post_name, 'people' ) ) {
			wp_delete_post( $page->ID, true );
		}
	}

	// The drawing's sections: the five defaults, two of them compact, and one nobody is in.
	$section = static fn( $slug ) => get_term_by( 'slug', $slug, 'labmates_section' );
	foreach ( array( 'undergraduates', 'staff' ) as $slug ) {
		update_term_meta( $section( $slug )->term_id, 'labmates_layout', 'compact' );
	}
	if ( ! $section( 'visiting-scholars' ) ) {
		$term = wp_insert_term( 'Visiting Scholars', 'labmates_section' );
		update_term_meta( $term['term_id'], 'labmates_order', 5 );
	}

	foreach ( labmates_seed_people() as $order => $person ) {
		list( 'name' => $name, 'section' => $slug, 'role' => $role, 'seed' => $seed, 'blurb' => $blurb, 'links' => $links, 'meta' => $meta ) = $person;
		$meta = array_merge(
			$meta,
			array(
				'labmates_role'  => $role,
				'labmates_links' => $links,
			)
		);
		if ( $seed ) {
			$meta['_thumbnail_id']     = labmates_seed_portrait( $seed, $name );
			$meta['labmates_photo_ok'] = $meta['_thumbnail_id'];
		}
		// Invented people who agreed, to being listed and to their portraits,
		// as the form records it: the page shows nobody without a record.
		$meta += array(
			'labmates_listed_ok'      => true,
			'labmates_listed_ok_how'  => 'in_person',
			'labmates_listed_ok_date' => gmdate( 'c' ),
		);
		// Terms set apart: tax_input needs a user who may assign them, and WP-CLI has none.
		$id = wp_insert_post(
			array(
				'post_type'    => 'labmates_person',
				'post_status'  => 'publish',
				'post_title'   => $name,
				'post_excerpt' => $blurb,
				'menu_order'   => $order,
				'meta_input'   => $meta,
			)
		);
		wp_set_object_terms( $id, array( $section( $slug )->term_id ), 'labmates_section' );
	}

	$given = array();
	foreach ( $options as $option ) {
		list( $key, $value ) = array_pad( explode( '=', $option, 2 ), 2, '' );
		$given[ $key ]       = is_numeric( $value ) ? (int) $value : ( in_array( $value, array( 'true', 'false' ), true ) ? 'true' === $value : $value );
	}
	$defaults   = labmates_roster_options( array() );
	$attributes = array_filter( array_intersect_key( labmates_roster_options( $given ), $given ), static fn( $value, $key ) => $defaults[ $key ] !== $value, ARRAY_FILTER_USE_BOTH );
	if ( in_array( $given['align'] ?? '', array( 'wide', 'full' ), true ) ) {
		$attributes['align'] = $given['align']; // The block editor's own option, not ours to check.
	}
	$page = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'People',
			'post_name'    => 'people',
			'post_content' => wp_slash( "<!-- wp:paragraph -->\n<p>We study how salt and fresh water meet.  A paragraph of the page's own, so the roster can be measured against it.</p>\n<!-- /wp:paragraph -->\n\n" . '<!-- wp:labmates/roster ' . ( $attributes ? wp_json_encode( $attributes ) . ' ' : '' ) . '/-->' ),
		)
	);
	update_option( 'blogname', 'Brackish Water Lab' );
	labmates_redraw_copies();
	WP_CLI::success( 'Seeded ' . count( labmates_seed_people() ) . ' people.  ' . get_permalink( $page ) );
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WP-CLI's own variable for eval-file's arguments.
labmates_seed( isset( $args ) && is_array( $args ) ? $args : array() );
