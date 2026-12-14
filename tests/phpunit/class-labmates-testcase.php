<?php
/**
 * Shared helpers: invented people and a page that holds the roster.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Base test case.
 */
abstract class Labmates_TestCase extends WP_UnitTestCase {

	/**
	 * A page as the block editor writes it: blocks separated by a blank line,
	 * content on its own lines inside the delimiters.
	 */
	const PAGE = "<!-- wp:paragraph -->\n<p>Our group.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:labmates/roster /-->";

	/**
	 * Makes an editor the current user, so saves run as they would in the editor.
	 */
	public function set_up() {
		parent::set_up();
		// The test suite unregisters every meta key after each test.
		labmates_register_model();
		// And empties the terms table between classes.
		if ( ! $this->section( 'staff' ) ) {
			delete_option( 'labmates_sections_seeded' );
			labmates_seed_sections();
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	/**
	 * Leaves no redraw pending for the next test, or for the end of the run.
	 */
	public function tear_down() {
		labmates_redraw_this_request( false );
		parent::tear_down();
	}

	/**
	 * A section by its default slug.
	 *
	 * @param string $slug Section slug.
	 * @return WP_Term
	 */
	protected function section( $slug ) {
		return get_term_by( 'slug', $slug, 'labmates_section' );
	}

	/**
	 * Makes a person who agreed to be listed, as the form records it, and to
	 * the photo given in _thumbnail_id, unless the meta given says otherwise
	 * (labmates_listed_ok); waiting() makes one with no record.
	 *
	 * @param string $name    Name.
	 * @param string $section Section slug.
	 * @param array  $meta    Meta.
	 * @param array  $post    Extra post fields.
	 * @return int
	 */
	protected function person( $name, $section, $meta = array(), $post = array() ) {
		$agreed = $meta['labmates_listed_ok'] ?? true;
		unset( $meta['labmates_listed_ok'] );
		$meta += $agreed ? self::AGREED : array();
		if ( $agreed && isset( $meta['_thumbnail_id'] ) ) {
			$meta += array( 'labmates_photo_ok' => $meta['_thumbnail_id'] ); // And to the photo they are given.
		}
		return wp_insert_post(
			array_merge(
				array(
					'post_type'   => 'labmates_person',
					'post_status' => 'publish',
					'post_title'  => $name,
					'meta_input'  => $meta,
					'tax_input'   => array( 'labmates_section' => array( $this->section( $section )->term_id ) ),
				),
				$post
			)
		);
	}

	/**
	 * Makes a person published with no record that they may be listed, as
	 * any door but the form can (SPEC §6.20).
	 *
	 * @param string $name    Name.
	 * @param string $section Section slug.
	 * @param array  $meta    Meta.
	 * @param array  $post    Extra post fields.
	 * @return int
	 */
	protected function waiting( $name, $section, $meta = array(), $post = array() ) {
		return $this->person( $name, $section, $meta + array( 'labmates_listed_ok' => false ), $post );
	}

	/**
	 * Makes a picture a person's photo, with their agreement to it on record.
	 *
	 * @param int $person The person.
	 * @param int $photo  Attachment ID.
	 */
	protected function agreed_photo( $person, $photo ) {
		set_post_thumbnail( $person, $photo );
		update_post_meta( $person, 'labmates_photo_ok', $photo );
	}

	/**
	 * Makes a published page holding the roster.
	 *
	 * @param string $content Content.
	 * @return int
	 */
	protected function page( $content = self::PAGE ) {
		return wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'People',
				'post_content' => wp_slash( $content ),
			)
		);
	}

	/**
	 * A post's content as stored once the request that changed things has
	 * ended: the end-of-request redraw runs first, if one is pending.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	protected function stored( $id ) {
		labmates_redraw_at_shutdown();
		clean_post_cache( $id );
		return get_post( $id )->post_content;
	}

	/**
	 * A JPEG file as a phone writes one: an EXIF block with where it was
	 * taken (GPS latitude and longitude) and which way up it is, and an XMP
	 * block that says the same.  Made here, byte by byte; nothing downloaded.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return string Path to the file.
	 */
	protected function gps_jpeg( $width = 1200, $height = 1500 ) {
		$image = imagecreatetruecolor( $width, $height );
		imagefilledrectangle( $image, 0, 0, $width, $height, imagecolorallocate( $image, 90, 140, 200 ) );
		ob_start();
		imagejpeg( $image, null, 90 );
		$jpeg = (string) ob_get_clean();

		// TIFF, little-endian: IFD0 with Orientation and a GPS pointer, then
		// the GPS IFD (N 39°57'2", W 75°9'49": an invented spot), then its values.
		$entry    = static fn( $tag, $type, $count, $value ) => pack( 'vvV', $tag, $type, $count ) . $value;
		$rational = static fn( ...$parts ) => implode( '', array_map( static fn( $n ) => pack( 'VV', $n, 1 ), $parts ) );
		$ifd0     = pack( 'v', 2 ) . $entry( 0x0112, 3, 1, pack( 'vv', 1, 0 ) ) . $entry( 0x8825, 4, 1, pack( 'V', 38 ) ) . pack( 'V', 0 );
		$gps      = pack( 'v', 4 )
			. $entry( 0x0001, 2, 2, "N\0\0\0" ) . $entry( 0x0002, 5, 3, pack( 'V', 92 ) )
			. $entry( 0x0003, 2, 2, "W\0\0\0" ) . $entry( 0x0004, 5, 3, pack( 'V', 116 ) ) . pack( 'V', 0 );
		$tiff     = "II*\0" . pack( 'V', 8 ) . $ifd0 . $gps . $rational( 39, 57, 2 ) . $rational( 75, 9, 49 );
		$exif     = "Exif\0\0" . $tiff;
		$xmp      = "http://ns.adobe.com/xap/1.0/\0" . '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"><rdf:Description xmlns:exif="http://ns.adobe.com/exif/1.0/" exif:GPSLatitude="39,57.03N" exif:GPSLongitude="75,9.82W"/></rdf:RDF></x:xmpmeta>';
		$segment  = static fn( $body ) => "\xFF\xE1" . pack( 'n', strlen( $body ) + 2 ) . $body;

		$file = get_temp_dir() . 'labmates-gps-' . wp_rand() . '.jpg';
		file_put_contents( $file, substr( $jpeg, 0, 2 ) . $segment( $exif ) . $segment( $xmp ) . substr( $jpeg, 2 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a test fixture in the temp folder.
		return $file;
	}

	/**
	 * A JPEG made here, with blocks of our own put in after its start:
	 * each given as its marker byte and its body.
	 *
	 * @param resource|GdImage $image  The picture.
	 * @param array[]          $blocks Each a marker (0xE1, 0xED) and a body.
	 * @return string Path to the file.
	 */
	protected function jpeg_with( $image, $blocks ) {
		ob_start();
		imagejpeg( $image, null, 90 );
		$jpeg = (string) ob_get_clean();
		$head = '';
		foreach ( $blocks as $block ) {
			$head .= "\xFF" . chr( $block[0] ) . pack( 'n', strlen( $block[1] ) + 2 ) . $block[1];
		}
		$file = get_temp_dir() . 'labmates-made-' . wp_rand() . '.jpg';
		file_put_contents( $file, substr( $jpeg, 0, 2 ) . $head . substr( $jpeg, 2 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a test fixture in the temp folder.
		return $file;
	}

	/**
	 * Uploads a file through core's media route, as the person form does.
	 *
	 * @param int         $post The `post` it is uploaded for, or 0.
	 * @param string|null $file A JPEG; one with a location if not given.
	 * @return WP_REST_Response
	 */
	protected function upload( $post, $file = null ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', 'image/jpeg' );
		$request->set_header( 'Content-Disposition', 'attachment; filename=upload-' . wp_rand() . '.jpg' );
		if ( $post ) {
			$request->set_param( 'post', $post );
		}
		$request->set_body( (string) file_get_contents( $file ?? $this->gps_jpeg( 60, 75 ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file.
		return rest_do_request( $request );
	}

	/**
	 * Every file an attachment has on disk: original, scaled, and each size.
	 *
	 * @param int $id Attachment ID.
	 * @return string[]
	 */
	protected function files_of( $id ) {
		$file  = get_attached_file( $id );
		$files = array( $file, wp_get_original_image_path( $id ) );
		foreach ( wp_get_attachment_metadata( $id )['sizes'] ?? array() as $size ) {
			$files[] = path_join( dirname( $file ), $size['file'] );
		}
		return array_values( array_unique( array_filter( $files ) ) );
	}

	/**
	 * Whether a file says where it was taken, by EXIF or XMP.
	 *
	 * @param string $file Path.
	 * @return bool
	 */
	protected function has_location( $file ) {
		$exif  = @exif_read_data( $file, 'GPS' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a file with no EXIF warns.
		$bytes = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file.
		return ! empty( $exif['GPSLatitude'] ) || ! empty( $exif['GPSLongitude'] ) || str_contains( $bytes, 'GPSLatitude' ) || str_contains( $bytes, 'GPSLongitude' );
	}

	/**
	 * Meta for someone who agreed to be listed, as an import would store it.
	 */
	const AGREED = array(
		'labmates_listed_ok'     => true,
		'labmates_listed_ok_how' => 'email',
	);

	/**
	 * A request through the site's REST interface, as the current user.
	 *
	 * @param string $method Method.
	 * @param string $path   Route.
	 * @param array  $params Body (or query, for GET) parameters.
	 * @return WP_REST_Response
	 */
	protected function rest( $method, $path, $params = array() ) {
		$request = new WP_REST_Request( $method, $path );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		return rest_do_request( $request );
	}

	/**
	 * The roster as core's block renderer draws it for the current user.
	 *
	 * @param array $attributes Attributes.
	 * @return WP_REST_Response
	 */
	protected function rendered( $attributes = array() ) {
		labmates_used_ids( array() );
		return $this->rest(
			'GET',
			'/wp/v2/block-renderer/labmates/roster',
			array(
				'context'    => 'edit',
				'attributes' => $attributes,
			)
		);
	}

	/**
	 * The live roster as a visitor, signed out, gets it.
	 *
	 * @param string $block The block, as typed in a page.
	 * @return string
	 */
	protected function visitor_sees( $block = '<!-- wp:labmates/roster /-->' ) {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		labmates_used_ids( array() );
		$html = do_blocks( $block );
		wp_set_current_user( $user );
		return $html;
	}

	/**
	 * A small real image in the media library.
	 *
	 * @param string $alt Alt text.
	 * @return int
	 */
	protected function photo( $alt = '' ) {
		$file  = get_temp_dir() . 'labmates-photo-' . wp_rand() . '.png';
		$image = imagecreatetruecolor( 600, 600 );
		imagepng( $image, $file );
		$id = self::factory()->attachment->create_upload_object( $file );
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		return $id;
	}

	/**
	 * A picture uploaded for a person, as the person's form uploads it: its
	 * parent is the person and it carries our mark naming them (SPEC §6.21),
	 * as labmates_photo_uploaded_for() writes it.  A JPEG with a location,
	 * unless a file is given.
	 *
	 * @param int         $person The person.
	 * @param string|null $file   A file to upload.
	 * @return int
	 */
	protected function own_photo( $person, $file = null ) {
		if ( null !== $file && ! is_file( $file ) ) {
			imagepng( imagecreatetruecolor( 40, 40 ), $file );
		}
		$photo = self::factory()->attachment->create_upload_object( $file ?? $this->gps_jpeg( 600, 750 ), $person );
		update_post_meta( $photo, '_labmates_photo_owner', $person );
		return $photo;
	}
}
