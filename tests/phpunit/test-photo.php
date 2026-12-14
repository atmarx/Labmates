<?php
/**
 * A person's photo (SPEC §9): it goes with them, unless something else uses
 * it or the editor says to keep it.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Photo tests.
 */
class Test_Labmates_Photo extends Labmates_TestCase {
	/**
	 * Fault 6, SPEC §9: the photo, original upload included, goes with them.
	 */
	public function test_deleting_a_person_deletes_their_photo() {
		$photo = $this->photo( 'Photo of Ada Testperson' );
		$ada   = $this->person( 'Ada Testperson', 'staff' );
		update_post_meta( $photo, '_labmates_photo_owner', $ada ); // Uploaded for them (SPEC §6.21).
		set_post_thumbnail( $ada, $photo );
		$files = $this->files_of( $photo );
		$this->assertGreaterThan( 1, count( $files ) );

		wp_trash_post( $ada );
		$this->assertSame( 'attachment', get_post_type( $photo ), 'trashing keeps the photo' );
		foreach ( $files as $file ) {
			$this->assertFileExists( $file );
		}

		wp_delete_post( $ada, true );
		$this->assertNull( get_post( $photo ) );
		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
		wp_set_current_user( 0 );
		$this->assertSame( 404, rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/media/$photo" ) )->get_status() );
	}

	/**
	 * Fault 6: a photo something else uses stays, and the editor can say keep it.
	 */
	public function test_a_photo_in_use_elsewhere_or_kept_stays() {
		$cases = array();

		$shared                  = $this->photo();
		$cases['another person'] = array( $shared, $this->person( 'Ada Testperson', 'staff', array( '_thumbnail_id' => $shared ) ) );
		$this->person( 'Bea Notreal', 'staff', array( '_thumbnail_id' => $shared ) );

		$featured                          = $this->photo();
		$cases['a post\'s featured image'] = array( $featured, $this->person( 'Cy Formerly', 'staff', array( '_thumbnail_id' => $featured ) ) );
		self::factory()->post->create( array( 'meta_input' => array( '_thumbnail_id' => $featured ) ) );

		$attached                    = $this->photo();
		$cases['attached to a post'] = array( $attached, $this->person( 'Di Gonebefore', 'staff', array( '_thumbnail_id' => $attached ) ) );
		wp_update_post(
			array(
				'ID'          => $attached,
				'post_parent' => self::factory()->post->create(),
			)
		);

		$inline                        = $this->photo();
		$cases['in a post\'s content'] = array( $inline, $this->person( 'Ed Example', 'staff', array( '_thumbnail_id' => $inline ) ) );
		self::factory()->post->create( array( 'post_content' => '<!-- wp:image {"id":' . $inline . '} --><figure class="wp-block-image"><img src="x.png" class="wp-image-' . $inline . '"/></figure><!-- /wp:image -->' ) );

		$cover                          = $this->photo();
		$cases['a cover\'s background'] = array( $cover, $this->person( 'Gus Madeup', 'staff', array( '_thumbnail_id' => $cover ) ) );
		$medium                         = wp_get_attachment_image_url( $cover, 'medium' );
		self::factory()->post->create( array( 'post_content' => '<!-- wp:cover {"url":"' . $medium . '","dimRatio":50} --><div class="wp-block-cover"><img class="wp-block-cover__image-background" src="' . $medium . '"/></div><!-- /wp:cover -->' ) );

		$linked                     = $this->photo();
		$cases['a bare link to it'] = array( $linked, $this->person( 'Hal Invented', 'staff', array( '_thumbnail_id' => $linked ) ) );
		self::factory()->post->create( array( 'post_content' => '<p>See <a href="' . wp_get_attachment_url( $linked ) . '">the picture</a>.</p>' ) );

		$styled                         = $this->photo();
		$cases['a background, in JSON'] = array( $styled, $this->person( 'Ivy Imagined', 'staff', array( '_thumbnail_id' => $styled ) ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				// Slashed: wp_insert_post() unslashes, and the escaped slashes are the point.
				'post_content' => wp_slash( '<!-- wp:group {"style":{"background":{"backgroundImage":{"url":"' . str_replace( '/', '\\/', wp_get_attachment_url( $styled ) ) . '"}}}} --><div class="wp-block-group"></div><!-- /wp:group -->' ),
			)
		);

		$kept                     = $this->photo();
		$cases['kept on request'] = array( $kept, $this->person( 'Flo Fictional', 'staff', array( '_thumbnail_id' => $kept ) ) );

		// Each was uploaded for its person, so only the second gate keeps it.
		foreach ( $cases as $case => list( $photo, $person ) ) {
			if ( 'attached to a post' !== $case ) {
				update_post_meta( $photo, '_labmates_photo_owner', $person );
			}
		}
		$keep = static fn( $delete, $attachment ) => $attachment === $kept ? false : $delete;
		add_filter( 'labmates_delete_photo_with_person', $keep, 10, 2 );
		foreach ( $cases as $case => list( $photo, $person ) ) {
			wp_delete_post( $person, true );
			$this->assertSame( 'attachment', get_post_type( $photo ), $case );
			$this->assertFileExists( get_attached_file( $photo ), $case );
		}
		remove_filter( 'labmates_delete_photo_with_person', $keep, 10 );
	}

	/**
	 * Our own copies always show the photo; that alone is not a use.  Nor is
	 * a file whose name only begins the same way.
	 */
	public function test_a_photo_only_in_our_own_copy_is_deleted() {
		$ada   = $this->person( 'Ada Testperson', 'staff' );
		$photo = $this->own_photo( $ada, get_temp_dir() . 'labmates-photo-' . wp_rand() . '.png' );
		$this->agreed_photo( $ada, $photo );
		$page   = $this->page();
		$stored = $this->stored( $page );
		$this->assertStringContainsString( wp_basename( wp_get_attachment_url( $photo ), '.png' ), $stored, 'the copy shows it' );
		$this->assertSame( array(), labmates_photo_other_uses( $photo, $ada ) );

		$near = preg_replace( '~\.png$~', '-2.png', wp_get_attachment_url( $photo ) );
		self::factory()->post->create( array( 'post_content' => '<p><a href="' . $near . '">Another file</a></p>' ) );
		$this->assertSame( array(), labmates_photo_other_uses( $photo, $ada ), 'a different file' );

		wp_delete_post( $ada, true );
		$this->assertNull( get_post( $photo ) );
	}

	/**
	 * Item 9, SPEC §9: a photo's location is gone from every file once it is
	 * someone's photo.  Small (shown as uploaded) and large (WordPress shows a
	 * scaled copy and keeps the original).  One size is made to carry the
	 * location too, as Imagick's sizes do: core's Imagick editor keeps EXIF
	 * and XMP in what it makes, and the test site has GD.
	 */
	public function test_a_photo_loses_its_location_when_it_becomes_someones() {
		foreach ( array(
			'small' => array( 1200, 1500 ),
			'large' => array( 3000, 3750 ),
		) as $kind => $dims ) {
			$ada   = $this->person( 'Ada Testperson', 'staff' );
			$photo = $this->own_photo( $ada, $this->gps_jpeg( ...$dims ) );
			$files = $this->files_of( $photo );
			$this->assertTrue( $this->has_location( wp_get_original_image_path( $photo ) ), "$kind: the original came with a location" );
			$sizes = wp_get_attachment_metadata( $photo )['sizes'];
			$size  = path_join( dirname( get_attached_file( $photo ) ), $sizes['medium']['file'] );
			copy( $this->gps_jpeg( $sizes['medium']['width'], $sizes['medium']['height'] ), $size );
			$this->assertTrue( $this->has_location( $size ) );
			$before = array_map( 'getimagesize', $files );

			set_post_thumbnail( $ada, $photo );
			foreach ( $files as $i => $file ) {
				$this->assertFalse( $this->has_location( $file ), "$kind: " . basename( $file ) );
				$this->assertSame( array_slice( $before[ $i ], 0, 3 ), array_slice( (array) getimagesize( $file ), 0, 3 ), "$kind: still the same picture" );
				$this->assertNotFalse( imagecreatefromjpeg( $file ), "$kind: still a JPEG that decodes" );
			}
		}

		// Becoming the photo by set_post_thumbnail(), as the editor does it.
		$bea   = $this->person( 'Bea Notreal', 'staff' );
		$photo = $this->own_photo( $bea );
		set_post_thumbnail( $bea, $photo );
		$this->assertFalse( $this->has_location( wp_get_original_image_path( $photo ) ) );

		// A file it cannot vouch for is named, not passed over in silence.
		$png = $this->photo();
		$this->assertContains( get_attached_file( $png ), labmates_strip_location( $png ) );
		$this->assertSame( array(), labmates_strip_location( $photo ) );
	}

	public function test_an_image_that_is_not_someones_photo_is_left_alone() {
		$photo = self::factory()->attachment->create_upload_object( $this->gps_jpeg() );
		self::factory()->post->create( array( 'meta_input' => array( '_thumbnail_id' => $photo ) ) );
		$this->assertTrue( $this->has_location( wp_get_original_image_path( $photo ) ) );
	}

	/**
	 * A JPEG block: marker, length, data.
	 *
	 * @param int    $marker Marker byte.
	 * @param string $data   Data.
	 * @return string
	 */
	private function block( $marker, $data ) {
		return "\xFF" . chr( $marker ) . pack( 'n', strlen( $data ) + 2 ) . $data;
	}

	/**
	 * A small JPEG's bytes after its start marker.
	 *
	 * @return string
	 */
	private function jpeg_body() {
		ob_start();
		imagejpeg( imagecreatetruecolor( 16, 16 ) );
		return substr( (string) ob_get_clean(), 2 );
	}

	/**
	 * Every file of an attachment, by path, with a hash of its bytes.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string,string>
	 */
	private function hashes( $id ) {
		$out = array();
		foreach ( $this->files_of( $id ) as $file ) {
			$out[ $file ] = md5_file( $file );
		}
		return $out;
	}

	/**
	 * Reattack D, SPEC §6.18: a photo something still needs stays.  Someone in
	 * the bin has it; a gallery shortcode shows it by number; it was never
	 * uploaded for the person at all.
	 */
	public function test_a_photo_something_still_needs_is_kept() {
		$ada   = $this->person( 'Ada Testperson', 'staff' );
		$bea   = $this->person( 'Bea Notreal', 'staff' );
		$photo = $this->own_photo( $ada );
		set_post_thumbnail( $ada, $photo );
		set_post_thumbnail( $bea, $photo );
		wp_trash_post( $bea );
		wp_delete_post( $ada, true );
		$this->assertSame( 'attachment', get_post_type( $photo ), 'someone in the bin has it' );
		wp_untrash_post( $bea );
		$this->assertSame( $photo, (int) get_post_thumbnail_id( $bea ) );
		$this->assertFileExists( get_attached_file( $photo ) );

		foreach ( array( 'theirs', 'not theirs' ) as $case ) {
			$cy    = $this->person( 'Cy Formerly', 'staff' );
			$photo = 'theirs' === $case ? $this->own_photo( $cy ) : $this->photo();
			self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_content' => '[gallery columns="2" ids="7,' . $photo . '"]',
				)
			);
			set_post_thumbnail( $cy, $photo );
			wp_delete_post( $cy, true );
			$this->assertSame( 'attachment', get_post_type( $photo ), "a gallery shows it, $case" );
		}

		$di    = $this->person( 'Di Gonebefore', 'staff' );
		$photo = $this->photo();
		set_post_thumbnail( $di, $photo );
		wp_delete_post( $di, true );
		$this->assertSame( 'attachment', get_post_type( $photo ), 'not uploaded for her' );
	}

	/**
	 * Reattack F, SPEC §6.18: choosing a picture that was not uploaded for the
	 * person changes nothing in any of its files, a credit line included.
	 */
	public function test_choosing_a_picture_not_uploaded_for_them_changes_nothing() {
		$file = get_temp_dir() . 'labmates-credit-' . wp_rand() . '.jpg';
		file_put_contents( $file, "\xFF\xD8" . $this->block( 0xED, "Photoshop 3.0\0Credit: Jo Photographer." ) . $this->jpeg_body() ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a test fixture.
		$photo = self::factory()->attachment->create_upload_object( $file );
		self::factory()->post->create( array( 'post_content' => '<img class="wp-image-' . $photo . '" src="x">' ) );
		$before = $this->hashes( $photo );

		$ada = $this->person( 'Ada Testperson', 'staff' );
		set_post_thumbnail( $ada, $photo );
		$this->assertSame( $before, $this->hashes( $photo ) );
		$this->assertStringContainsString( 'Jo Photographer', (string) file_get_contents( get_attached_file( $photo ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file.
		$this->assertSame(
			array(
				'checked' => false,
				'reason'  => 'not_own',
			),
			labmates_photo_check( $ada )
		);
	}

	/**
	 * SPEC §9: what could not be checked is recorded and can be asked about;
	 * a file is replaced whole or not at all; the record clears once checked.
	 */
	public function test_what_could_not_be_checked_is_recorded() {
		$ada = $this->person( 'Ada Testperson', 'staff' );
		$this->assertSame(
			array(
				'checked' => false,
				'reason'  => 'no_photo',
			),
			labmates_photo_check( $ada )
		);

		$png = $this->own_photo( $ada, get_temp_dir() . 'labmates-' . wp_rand() . '.png' );
		set_post_thumbnail( $ada, $png );
		$this->assertSame(
			array(
				'checked' => false,
				'reason'  => 'not_jpeg',
			),
			labmates_photo_check( $ada )
		);

		$bea   = $this->person( 'Bea Notreal', 'staff' );
		$photo = $this->own_photo( $bea );
		// Its temporary file cannot be made: the write fails before the rename.
		$blocked = get_attached_file( $photo ) . '.labmates-tmp';
		mkdir( $blocked ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a test fixture.
		$before = md5_file( get_attached_file( $photo ) );
		set_post_thumbnail( $bea, $photo );
		$this->assertSame( $before, md5_file( get_attached_file( $photo ) ), 'left whole' );
		$this->assertTrue( $this->has_location( get_attached_file( $photo ) ), 'left as it was, and said so' );
		$this->assertSame(
			array(
				'checked' => false,
				'reason'  => 'io',
			),
			labmates_photo_check( $bea )
		);

		rmdir( $blocked ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a test fixture.
		delete_post_thumbnail( $bea );
		set_post_thumbnail( $bea, $photo );
		$this->assertSame(
			array(
				'checked' => true,
				'reason'  => '',
			),
			labmates_photo_check( $bea )
		);
		$this->assertFalse( $this->has_location( get_attached_file( $photo ) ) );
		$this->assertSame( array(), glob( dirname( get_attached_file( $photo ) ) . '/*.labmates-tmp' ) );
		$this->assertFalse( registered_meta_key_exists( 'post', '_labmates_photo_check', 'attachment' ) && get_registered_meta_keys( 'post', 'attachment' )['_labmates_photo_check']['show_in_rest'] );
	}

	/**
	 * SPEC §9: a phone's HEIC original, kept by core beside the JPEG it made,
	 * goes when the picture is the person's own, and the metadata stops
	 * naming it.  No HEIC can be made here (no image library reads it), so a
	 * stand-in file is recorded the way core records one: original_image.
	 */
	public function test_the_unconverted_original_of_their_own_photo_goes() {
		foreach ( array( 'theirs', 'not theirs' ) as $case ) {
			$ada   = $this->person( 'Ada Testperson', 'staff' );
			$photo = 'theirs' === $case ? $this->own_photo( $ada ) : self::factory()->attachment->create_upload_object( $this->gps_jpeg() );
			$heic  = preg_replace( '~\.jpe?g$~', '.heic', get_attached_file( $photo ) );
			file_put_contents( $heic, "\0\0\0\x18ftypheic\0\0\0\0mif1heicGPS" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a test fixture.
			$meta                   = wp_get_attachment_metadata( $photo );
			$meta['original_image'] = wp_basename( $heic );
			wp_update_attachment_metadata( $photo, $meta );
			$this->assertSame( $heic, wp_get_original_image_path( $photo ) );

			set_post_thumbnail( $ada, $photo );
			if ( 'theirs' === $case ) {
				$this->assertFileDoesNotExist( $heic );
				$this->assertArrayNotHasKey( 'original_image', wp_get_attachment_metadata( $photo ) );
				$this->assertSame( get_attached_file( $photo ), wp_get_original_image_path( $photo ) );
				$this->assertFileExists( wp_get_original_image_path( $photo ) );
				$this->assertSame(
					array(
						'checked' => true,
						'reason'  => '',
					),
					labmates_photo_check( $ada )
				);
			} else {
				$this->assertFileExists( $heic );
				$this->assertSame( $heic, wp_get_original_image_path( $photo ) );
			}
		}
	}

	/**
	 * SPEC §9: the strip cuts the EXIF, XMP and IPTC blocks and promises
	 * nothing else.  What it leaves is pinned so the docblock stays true.
	 */
	public function test_the_strip_cuts_three_blocks_and_no_more() {
		$body  = $this->jpeg_body();
		$jpeg  = "\xFF\xD8" . $this->block( 0xE1, "Exif\0\0IN-EXIF" ) . $this->block( 0xE1, "http://ns.adobe.com/xap/1.0/\0IN-XMP" )
			. $this->block( 0xED, "Photoshop 3.0\0IN-IPTC" ) . $this->block( 0xE2, "MPF\0IN-APP2" ) . $this->block( 0xFE, 'IN-COMMENT' ) . $body;
		$after = "\xFF\xD8" . $this->block( 0xE1, "Exif\0\0IN-SECOND" ) . $body . 'IN-APPENDED';
		$out   = (string) labmates_jpeg_without_metadata( $jpeg . $after );
		foreach ( array( 'EXIF', 'XMP', 'IPTC' ) as $cut ) {
			$this->assertStringNotContainsString( "IN-$cut", $out );
		}
		foreach ( array( 'APP2', 'COMMENT', 'SECOND', 'APPENDED' ) as $kept ) {
			$this->assertStringContainsString( "IN-$kept", $out );
		}
	}

	/**
	 * SPEC §9: the removal dialog is told whether the photo goes with them,
	 * and if not, why, and where it is still used.
	 */
	public function test_the_removal_dialog_is_told_what_happens_to_the_photo() {
		$ada = $this->person( 'Ada Testperson', 'staff' );
		$this->assertSame(
			array(
				'photo'   => 0,
				'deleted' => false,
				'reason'  => 'no_photo',
				'used_by' => array(),
				'others'  => 0,
			),
			labmates_photo_removal( $ada )
		);

		$photo = $this->own_photo( $ada );
		set_post_thumbnail( $ada, $photo );
		$this->assertSame(
			array(
				'photo'   => $photo,
				'deleted' => true,
				'reason'  => '',
				'used_by' => array(),
				'others'  => 0,
			),
			labmates_photo_removal( $ada )
		);

		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Lab day',
				'post_content' => '<img class="wp-image-' . $photo . '" src="x">',
			)
		);
		$bea  = $this->person( 'Bea Notreal', 'staff', array(), array( 'post_status' => 'trash' ) );
		update_post_meta( $bea, '_thumbnail_id', $photo );
		$answer = labmates_photo_removal( $ada );
		$this->assertFalse( $answer['deleted'] );
		$this->assertSame( 'in_use', $answer['reason'] );
		$this->assertEqualsCanonicalizing(
			array(
				array(
					'id'    => $page,
					'title' => 'Lab day',
					'type'  => 'page',
				),
				array(
					'id'    => $bea,
					'title' => 'Bea Notreal',
					'type'  => 'labmates_person',
				),
			),
			$answer['used_by']
		);

		$cy = $this->person( 'Cy Formerly', 'staff' );
		set_post_thumbnail( $cy, $photo );
		$this->assertSame(
			array(
				'photo'   => $photo,
				'deleted' => false,
				'reason'  => 'not_own',
				'used_by' => array(),
				'others'  => 0,
			),
			labmates_photo_removal( $cy )
		);
	}

	/**
	 * Third review, 3: a file that still carries content credentials (APP11)
	 * or data after the end of the picture (a phone's second picture or short
	 * video) is checked, with something attached that was not looked at.
	 * That data is left in place.
	 */
	public function test_something_attached_that_the_strip_does_not_cut_is_said() {
		$cases = array(
			'content credentials' => "\xFF\xD8" . $this->block( 0xE1, "Exif\0\0IN-EXIF" ) . $this->block( 0xEB, "JP\0\0IN-C2PA" ) . $this->jpeg_body(),
			'a second picture'    => "\xFF\xD8" . $this->jpeg_body() . "\xFF\xD8" . $this->block( 0xE1, "Exif\0\0IN-SECOND" ) . $this->jpeg_body(),
			'nothing else'        => "\xFF\xD8" . $this->block( 0xE1, "Exif\0\0IN-EXIF" ) . $this->jpeg_body() . "\0\0\0",
		);
		foreach ( $cases as $case => $bytes ) {
			$ada  = $this->person( "Ada $case", 'staff' );
			$file = get_temp_dir() . 'labmates-attached-' . wp_rand() . '.jpg';
			file_put_contents( $file, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a test fixture.
			$photo = $this->own_photo( $ada, $file );
			set_post_thumbnail( $ada, $photo );
			$kept = (string) file_get_contents( get_attached_file( $photo ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file.
			$this->assertStringNotContainsString( 'IN-EXIF', $kept, $case );
			$this->assertSame(
				array(
					'checked' => true,
					'reason'  => 'nothing else' === $case ? '' : 'attached',
				),
				labmates_photo_check( $ada ),
				$case
			);
			$still = array(
				'content credentials' => 'IN-C2PA',
				'a second picture'    => 'IN-SECOND',
				'nothing else'        => 'JFIF',
			);
			$this->assertStringContainsString( $still[ $case ], $kept, "$case: left in place" );
		}
	}

	/**
	 * Third review: a gallery that names its pictures with include= uses them.
	 */
	public function test_a_gallery_that_includes_the_photo_uses_it() {
		$ada   = $this->person( 'Ada Testperson', 'staff' );
		$photo = $this->own_photo( $ada );
		set_post_thumbnail( $ada, $photo );
		$page = $this->page( '<!-- wp:shortcode -->[gallery include="' . $photo . '"]<!-- /wp:shortcode -->' );
		$this->assertSame( array( $page ), array_column( labmates_photo_other_uses( $photo, $ada ), 'id' ) );
	}

	/**
	 * Where a photo is used is named only if the user may read it; any other
	 * place is counted (design §5).
	 */
	public function test_a_place_the_user_may_not_read_is_counted_not_named() {
		$ada   = $this->person( 'Ada Testperson', 'staff' );
		$photo = $this->own_photo( $ada );
		set_post_thumbnail( $ada, $photo );
		$open   = self::factory()->post->create( array( 'post_title' => 'About the lab', 'post_content' => '<img class="wp-image-' . $photo . '" src="x">' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$secret = self::factory()->post->create( array( 'post_title' => 'Secret plans', 'post_content' => '<img class="wp-image-' . $photo . '" src="x">' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$deny   = static fn( $caps, $cap, $user, $args ) => 'read_post' === $cap && (int) ( $args[0] ?? 0 ) === $secret ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		$fate   = $this->rest( 'GET', "/wp/v2/labmates_person/$ada", array( 'context' => 'edit' ) )->get_data()['labmates_photo']['on_delete'];
		$this->assertSame( 'in_use', $fate['reason'] );
		$this->assertSame( array( $open ), array_column( $fate['used_by'], 'id' ) );
		$this->assertSame( 1, $fate['others'] );
		$this->assertStringNotContainsString( 'Secret plans', wp_json_encode( $fate ) );

		$gone = $this->rest( 'DELETE', "/wp/v2/labmates_person/$ada", array( 'force' => true ) )->get_data()['labmates_photo_fate'];
		remove_filter( 'map_meta_cap', $deny, 10 );
		$this->assertSame( 'in_use', $gone['outcome'] );
		$this->assertSame( 1, $gone['others'] );
		$this->assertStringNotContainsString( 'Secret plans', wp_json_encode( $gone ) );
	}
}
