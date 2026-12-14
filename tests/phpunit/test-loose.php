<?php
/**
 * A picture uploaded for a person is never loose (SPEC §6.22): the
 * unfinished person and their sweep (unfinished.php), and blocked pictures
 * (photo-access.php).  The first three tests are a security review's three
 * findings, as reproduced before they were fixed.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loose pictures, unfinished people, and WordPress's own doors.
 */
class Test_Labmates_Loose extends Labmates_TestCase {

	/**
	 * Starts a person the way the form does when a photo is first uploaded.
	 *
	 * @return int The unfinished person.
	 */
	private function start() {
		$made = $this->rest( 'POST', '/wp/v2/labmates_person', array( 'labmates_unfinished' => true ) );
		$this->assertSame( 201, $made->get_status(), wp_json_encode( $made->get_data() ) );
		return $made->get_data()['id'];
	}

	/**
	 * A request as a visitor, signed out.
	 *
	 * @param string $path   Route.
	 * @param array  $params Query.
	 * @return WP_REST_Response
	 */
	private function as_visitor( $path, $params = array() ) {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$response = $this->rest( 'GET', $path, $params );
		wp_set_current_user( $user );
		return $response;
	}

	/**
	 * Finding 1: uploaded for an existing person, the form cancelled.  The
	 * picture is cleaned as it arrives, and goes when they are deleted.
	 */
	public function test_finding_1_an_upload_for_someone_never_chosen_is_cleaned_and_goes_with_them() {
		$ada   = $this->person( 'Ada Cancelled', 'staff' );
		$photo = $this->upload( $ada, $this->gps_jpeg( 600, 750 ) )->get_data()['id'];
		$this->assertTrue( labmates_photo_is_owned_by( $photo, $ada ) );
		foreach ( $this->files_of( $photo ) as $file ) {
			$this->assertFalse( $this->has_location( $file ), basename( $file ) . ' is cleaned on arrival' );
		}
		$this->assertSame( 'checked', get_post_meta( $photo, '_labmates_photo_check', true ) );
		$files = $this->files_of( $photo );
		wp_delete_post( $ada, true );
		$this->assertNull( get_post( $photo ), 'it goes with them' );
		foreach ( $files as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
	}

	/**
	 * Finding 2: uploaded for a new person, the form cancelled.  The new
	 * person existed, unfinished, before the upload, so the picture was
	 * theirs, and the cancel deletes both.
	 */
	public function test_finding_2_a_new_person_cancelled_leaves_no_picture() {
		$id = $this->start();
		$this->assertSame( 'auto-draft', get_post_status( $id ), 'saved unfinished' );
		$photo = $this->upload( $id, $this->gps_jpeg( 600, 750 ) )->get_data()['id'];
		$this->assertTrue( labmates_photo_is_owned_by( $photo, $id ) );
		$this->assertFalse( $this->has_location( wp_get_original_image_path( $photo ) ) );
		$this->assertSame( 404, $this->as_visitor( "/wp/v2/media/$photo" )->get_status(), 'never open to a visitor' );

		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/labmates_person/$id", array( 'force' => true ) )->get_status() );
		$this->assertNull( get_post( $id ) );
		$this->assertNull( get_post( $photo ) );
	}

	/**
	 * Finding 3: someone published with no record is not on the page, and
	 * now neither is their photo's own entry.
	 */
	public function test_finding_3_a_waiting_persons_photo_is_closed_to_visitors() {
		$bea   = $this->waiting( 'Bea Waiting', 'staff' );
		$photo = $this->upload( $bea )->get_data()['id'];
		set_post_thumbnail( $bea, $photo );
		update_post_meta( $bea, 'labmates_photo_ok', $photo ); // Even a photo record: no listing record.
		$this->assertSame( 404, $this->as_visitor( "/wp/v2/media/$photo" )->get_status() );
		$this->assertSame( 200, $this->rest( 'GET', "/wp/v2/media/$photo" )->get_status(), 'an editor still reads it' );
	}

	/**
	 * Every door WordPress has to a marked picture answers a visitor only
	 * while a record lets that very picture be drawn.
	 */
	public function test_wordpress_doors_open_only_for_a_drawn_photo() {
		$cy     = $this->person( 'Cy Agreed', 'staff' );
		$old    = $this->upload( $cy )->get_data()['id'];
		$shown  = $this->upload( $cy )->get_data()['id'];
		$spare  = $this->upload( $cy )->get_data()['id'];
		$plain  = $this->photo();
		$closed = array( $old, $spare );
		$this->agreed_photo( $cy, $old );
		$this->agreed_photo( $cy, $shown ); // Replaced: $old is not drawn any more.

		$this->assertSame( 200, $this->as_visitor( "/wp/v2/media/$shown" )->get_status(), 'the drawn photo stays open' );
		$this->assertSame( 200, $this->as_visitor( "/wp/v2/media/$plain" )->get_status(), 'a library picture is not ours' );
		foreach ( $closed as $photo ) {
			$this->assertSame( 404, $this->as_visitor( "/wp/v2/media/$photo" )->get_status(), "item $photo" );
		}
		$ids = static fn( $response ) => wp_list_pluck( $response->get_data(), 'id' );
		foreach ( array(
			'list'    => array(),
			'parent'  => array( 'parent' => $cy ),
			'include' => array( 'include' => array( $old, $shown, $spare ) ),
			'search'  => array( 'search' => 'upload' ),
		) as $door => $query ) {
			$seen = $ids( $this->as_visitor( '/wp/v2/media', $query + array( 'per_page' => 100 ) ) );
			$this->assertSame( array(), array_values( array_intersect( $closed, $seen ) ), $door . wp_json_encode( array( $closed, $seen ) ) );
			$this->assertContains( $shown, $seen, "$door still lists the drawn one" );
		}
		$this->assertCount( 3, $ids( $this->rest( 'GET', '/wp/v2/media', array( 'parent' => $cy ) ) ), 'an editor sees all three' );

		// The attachment's own page, plain and pretty, with pages on.
		update_option( 'wp_attachment_pages_enabled', '1' );
		wp_set_current_user( 0 );
		$this->go_to( add_query_arg( 'attachment_id', $spare, home_url( '/' ) ) );
		$this->assertTrue( is_404(), 'attachment_id' );
		$this->go_to( add_query_arg( 'attachment_id', $shown, home_url( '/' ) ) );
		$this->assertTrue( is_attachment(), 'the drawn one has its page' );
		$this->set_permalink_structure( '/%postname%/' );
		$this->go_to( get_attachment_link( $spare ) );
		$this->assertTrue( is_404(), 'pretty permalink ' . get_attachment_link( $spare ) );
		$this->assertFalse( get_oembed_response_data( $spare, 600 ), 'oEmbed' );

		// Hidden: nothing of theirs is open.
		wp_update_post(
			array(
				'ID'          => $cy,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( 404, $this->as_visitor( "/wp/v2/media/$shown" )->get_status(), 'hidden' );
	}

	/**
	 * The unfinished person is not on a page, in a copy, in the editing
	 * drawing, in a section's count, or in the people picker.
	 */
	public function test_an_unfinished_person_is_unseen_everywhere() {
		$this->person( 'Dee Finished', 'staff' );
		$staff = $this->section( 'staff' )->term_id;
		$count = labmates_section_people( $staff );
		$id    = $this->start();
		wp_set_object_terms( $id, array( $staff ), 'labmates_section' );
		$this->upload( $id );
		$page = $this->page();

		$this->assertStringNotContainsString( 'data-labmates-id="' . $id . '"', $this->rendered()->get_data()['rendered'], 'the editing drawing' );
		$this->assertStringNotContainsString( 'labmates-person__hidden', $this->rendered()->get_data()['rendered'], 'no empty Hidden card' );
		$this->assertSame( $count, labmates_section_people( $staff ), 'the section count' );
		$this->assertSame( $count, $this->rest( 'GET', "/wp/v2/labmates_section/$staff", array( 'context' => 'edit' ) )->get_data()['labmates_people'] );
		$picker = $this->rest(
			'GET',
			'/wp/v2/labmates_person',
			array(
				'context'  => 'edit',
				'per_page' => 100,
				'status'   => 'publish,draft,pending,future,private',
			)
		);
		$this->assertNotContains( $id, wp_list_pluck( $picker->get_data(), 'id' ), 'the people picker' );
		$this->assertNotContains( $id, wp_list_pluck( $this->rest( 'GET', '/wp/v2/labmates_person', array( 'context' => 'edit' ) )->get_data(), 'id' ) );
		$this->assertStringContainsString( 'Dee Finished', $this->visitor_sees() );
		$this->assertStringNotContainsString( 'data-labmates-id', $this->visitor_sees() );
		$this->assertSame( 1, substr_count( $this->stored( $page ), 'labmates-person"' ), 'the copy has the one finished person' );
	}

	/**
	 * A person left unfinished (the tab closed) is deleted for good a day
	 * later, their pictures with them.  Only someone the form started and
	 * nobody finished: marked by the server, a day old, still unfinished,
	 * with no record of either kind.  Anything else waits for WordPress's
	 * own seven-day cleanup.
	 */
	public function test_only_a_person_the_form_left_unfinished_a_day_ago_is_swept() {
		$aged  = static function ( $id, $hours ) {
			update_post_meta( $id, '_labmates_unfinished', time() - $hours * HOUR_IN_SECONDS );
		};
		$left  = $this->start();
		$photo = $this->upload( $left )->get_data()['id'];
		$this->assertNotFalse( wp_next_scheduled( 'labmates_sweep_unfinished' ), 'a sweep is booked' );
		$this->assertGreaterThanOrEqual( time() + DAY_IN_SECONDS - 60, wp_next_scheduled( 'labmates_sweep_unfinished' ), 'a day on' );
		$aged( $left, 25 );

		$young = $this->start();
		$aged( $young, 23 );
		$agreed = $this->start();
		$aged( $agreed, 25 );
		update_post_meta( $agreed, 'labmates_listed_ok', true );
		update_post_meta( $agreed, 'labmates_listed_ok_how', 'email' );
		// The dashboard's own "Add new": an auto-draft of ours, two days old, no mark.
		$dashboard = wp_insert_post(
			array(
				'post_type'   => 'labmates_person',
				'post_status' => 'auto-draft',
				'post_title'  => 'Auto Draft',
				'post_date'   => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ),
			)
		);
		$this->assertFalse( metadata_exists( 'post', $dashboard, '_labmates_unfinished' ) );
		$done = $this->person( 'Eve Finished', 'staff' );

		wp_set_current_user( 0 ); // Cron runs as nobody.
		do_action( 'labmates_sweep_unfinished' );
		$this->assertNull( get_post( $left ), '25 hours, marked: gone' );
		$this->assertNull( get_post( $photo ), 'with their picture' );
		$this->assertSame( 'auto-draft', get_post_status( $young ), '23 hours: stays' );
		$this->assertSame( 'auto-draft', get_post_status( $agreed ), 'a record: stays' );
		$this->assertSame( 'auto-draft', get_post_status( $dashboard ), 'not ours to sweep' );
		$this->assertSame( 'publish', get_post_status( $done ) );
		$this->assertNotFalse( wp_next_scheduled( 'labmates_sweep_unfinished' ), 'the next sweep is booked' );
	}

	/**
	 * The unfinished mark is the server's alone, and the save that finishes
	 * them takes it away.
	 */
	public function test_the_unfinished_mark_is_the_servers_and_goes_on_save() {
		$id = $this->start();
		$this->assertGreaterThan( time() - 60, (int) get_post_meta( $id, '_labmates_unfinished', true ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->assertTrue( is_protected_meta( '_labmates_unfinished', 'post' ) );
		$this->assertFalse( current_user_can( 'edit_post_meta', $id, '_labmates_unfinished' ) );
		$this->assertArrayNotHasKey( '_labmates_unfinished', (array) $this->rest( 'GET', "/wp/v2/labmates_person/$id", array( 'context' => 'edit' ) )->get_data()['meta'] );
		$made = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title' => 'Ivy Plain',
				'meta'  => array( '_labmates_unfinished' => time() ),
			)
		);
		$this->assertFalse( metadata_exists( 'post', (int) ( $made->get_data()['id'] ?? 0 ), '_labmates_unfinished' ), 'no request writes it' );

		$this->assertSame(
			200,
			$this->rest(
				'POST',
				"/wp/v2/labmates_person/$id",
				array(
					'title'  => 'Ivy Finished',
					'status' => 'draft',
				)
			)->get_status()
		);
		$this->assertFalse( metadata_exists( 'post', $id, '_labmates_unfinished' ) );
	}

	/**
	 * Delete for good takes every picture marked as theirs that nothing else
	 * uses; the editor's "keep" is about the chosen one only.
	 */
	public function test_deleting_for_good_takes_every_picture_of_theirs() {
		$fay    = $this->person( 'Fay Several', 'staff' );
		$chosen = $this->upload( $fay )->get_data()['id'];
		$spare  = $this->upload( $fay )->get_data()['id'];
		$used   = $this->upload( $fay )->get_data()['id'];
		$this->agreed_photo( $fay, $chosen );
		$post = self::factory()->post->create( array( 'post_content' => '<img class="wp-image-' . $used . '" src="x">' ) );

		$gone = $this->rest(
			'DELETE',
			"/wp/v2/labmates_person/$fay",
			array(
				'force'               => true,
				'labmates_keep_photo' => true,
			)
		);
		$this->assertSame( 200, $gone->get_status() );
		$fate = $gone->get_data()['labmates_photo_fate'];
		$this->assertSame( 'kept_by_choice', $fate['outcome'] );
		$this->assertSame( 'attachment', get_post_type( $chosen ) );
		$this->assertNull( get_post( $spare ), 'a spare goes' );
		$this->assertSame( 'attachment', get_post_type( $used ), 'one in use stays' );
		$this->assertSame( array( $spare ), $fate['spares']['deleted'] );
		$this->assertSame( $used, $fate['spares']['kept'][0]['photo'] );
		$this->assertSame( $post, $fate['spares']['kept'][0]['used_by'][0]['id'] );
		$this->assertFalse( metadata_exists( 'post', $used, '_labmates_photo_owner' ) );
	}

	/**
	 * F, sideways: a picture taken with the phone on its side comes out
	 * upright on the roster once cleaned.
	 */
	public function test_a_sideways_picture_is_drawn_upright_after_the_cut() {
		$gus   = $this->person( 'Gus Sideways', 'staff' );
		$photo = $this->upload( $gus, $this->sideways_jpeg() )->get_data()['id'];
		$this->agreed_photo( $gus, $photo );

		$this->assertSame( 'checked', get_post_meta( $photo, '_labmates_photo_check', true ) );
		$this->assertStringContainsString( 'data-labmates-photo="' . $photo . '"', $this->visitor_sees() );
		$src   = wp_get_attachment_image_src( $photo, 'labmates-photo' );
		$drawn = path_join( dirname( get_attached_file( $photo ) ), wp_basename( $src[0] ) );
		$this->assert_clean_and_upright( array( $drawn, get_attached_file( $photo ) ) );
	}

	/**
	 * A JPEG 1200 by 600, red on the left and blue on the right, whose EXIF
	 * says Orientation 6: turn 90° clockwise to view.
	 *
	 * @return string Path.
	 */
	private function sideways_jpeg() {
		$image = imagecreatetruecolor( 1200, 600 );
		imagefilledrectangle( $image, 0, 0, 599, 599, imagecolorallocate( $image, 220, 20, 20 ) );
		imagefilledrectangle( $image, 600, 0, 1199, 599, imagecolorallocate( $image, 20, 20, 220 ) );
		$tiff = "II*\0" . pack( 'V', 8 ) . pack( 'v', 1 ) . pack( 'vvV', 0x0112, 3, 1 ) . pack( 'vv', 6, 0 ) . pack( 'V', 0 );
		return $this->jpeg_with( $image, array( array( 0xE1, "Exif\0\0" . $tiff ) ) );
	}

	/**
	 * Each file: no EXIF block, no orientation tag, and the right way up
	 * (red on top, blue at the bottom).
	 *
	 * @param string[] $files Paths.
	 */
	private function assert_clean_and_upright( $files ) {
		foreach ( array_unique( $files ) as $shown ) {
			$bytes = (string) file_get_contents( $shown ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file.
			$this->assertSame( $bytes, labmates_jpeg_without_metadata( $bytes ), basename( $shown ) . ': no EXIF left' );
			$exif = @exif_read_data( $shown ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a file with no EXIF warns.
			$this->assertEmpty( is_array( $exif ) ? ( $exif['Orientation'] ?? null ) : null, 'no orientation tag' );
			$pixels = imagecreatefromjpeg( $shown );
			$width  = imagesx( $pixels );
			$height = imagesy( $pixels );
			$this->assertGreaterThanOrEqual( $width, $height, basename( $shown ) . ': upright, not wider than tall' );
			foreach ( array( 5, $width - 5 ) as $x ) {
				$top    = imagecolorat( $pixels, $x, 5 );
				$bottom = imagecolorat( $pixels, $x, $height - 5 );
				$this->assertGreaterThan( 150, ( $top >> 16 ) & 0xFF, basename( $shown ) . ": red across the top at $x (the left, turned clockwise)" );
				$this->assertGreaterThan( 150, $bottom & 0xFF, basename( $shown ) . ": blue across the bottom at $x" );
			}
		}
	}

	/**
	 * Round 2, 1a: sizes made by wp_create_image_subsizes() itself, with no
	 * wp_generate_attachment_metadata at the end (an upload that ran out of
	 * time, finished by core's retry), still end clean and upright.
	 */
	public function test_sizes_made_without_the_generate_filter_are_cleaned_and_upright() {
		$jo   = $this->person( 'Jo Retried', 'staff' );
		$dir  = wp_upload_dir()['path'];
		$file = wp_unique_filename( $dir, 'retried.jpg' );
		copy( $this->sideways_jpeg(), "$dir/$file" );
		$photo = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'retried',
				'post_status'    => 'inherit',
			),
			"$dir/$file",
			$jo
		);
		update_post_meta( $photo, '_labmates_photo_owner', $jo );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_create_image_subsizes( "$dir/$file", $photo );

		$files = $this->files_of( $photo );
		$this->assertGreaterThan( 2, count( $files ) );
		foreach ( $files as $each ) {
			$bytes = (string) file_get_contents( $each ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a local file.
			$this->assertSame( $bytes, labmates_jpeg_without_metadata( $bytes ), basename( $each ) . ': clean' );
		}
		$this->assert_clean_and_upright( array_diff( $files, array( wp_get_original_image_path( $photo ) ) ) );
		$this->assertSame( 'checked', get_post_meta( $photo, '_labmates_photo_check', true ) );

		// And core's retry, for a size that went missing, is turned upright too.
		$meta = wp_get_attachment_metadata( $photo );
		wp_delete_file( path_join( dirname( get_attached_file( $photo ) ), $meta['sizes']['medium']['file'] ) );
		unset( $meta['sizes']['medium'] );
		wp_update_attachment_metadata( $photo, $meta );
		wp_update_image_subsizes( $photo );
		$medium = path_join( dirname( get_attached_file( $photo ) ), wp_get_attachment_metadata( $photo )['sizes']['medium']['file'] );
		$this->assert_clean_and_upright( array( $medium ) );
	}

	/**
	 * Round 2, 1b: a spare, not the current photo, whose files change (as
	 * the image editor changes them) is cleaned again, every file.
	 */
	public function test_a_spare_whose_files_change_is_cleaned_again() {
		$kim   = $this->person( 'Kim Spare', 'staff' );
		$spare = $this->upload( $kim, $this->gps_jpeg( 600, 750 ) )->get_data()['id'];
		$this->assertNotSame( $spare, (int) get_post_thumbnail_id( $kim ) );
		$meta  = wp_get_attachment_metadata( $spare );
		$dir   = dirname( get_attached_file( $spare ) );
		$dirty = 'edited-' . wp_rand() . '.jpg';
		copy( $this->gps_jpeg( 300, 375 ), "$dir/$dirty" );
		$this->assertTrue( $this->has_location( "$dir/$dirty" ) );
		$meta['sizes']['labmates-edited'] = array(
			'file'      => $dirty,
			'width'     => 300,
			'height'    => 375,
			'mime-type' => 'image/jpeg',
		);
		wp_update_attachment_metadata( $spare, $meta );
		$this->assertFalse( $this->has_location( "$dir/$dirty" ) );
	}

	/**
	 * F, credit, and round 2, 3: what WordPress copied out of the file before
	 * the cut.  Credit and copyright stay in its own record; caption, title
	 * and keywords go from it, and nothing typed in the file becomes the
	 * picture's title, caption, description or alt text.
	 */
	public function test_what_wordpress_kept_of_a_credit_after_the_cut() {
		$iptc = '';
		$tags = array(
			110 => 'Invented Credit Studio',
			116 => 'Copyright Invented Holder',
			80  => 'Invented Photographer',
			105 => 'Invented Headline Here',
			120 => 'Invented Caption Words',
			25  => 'Invented Town',
		);
		foreach ( $tags as $tag => $value ) {
			$iptc .= "\x1C\x02" . chr( $tag ) . pack( 'n', strlen( $value ) ) . $value;
		}
		$plain = $this->jpeg_with( imagecreatetruecolor( 300, 300 ), array() );
		$file  = get_temp_dir() . 'labmates-credit-' . wp_rand() . '.jpg';
		file_put_contents( $file, iptcembed( $iptc, $plain ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a test fixture in the temp folder.
		$before = wp_read_image_metadata( $file );
		$this->assertSame( 'Invented Credit Studio', $before['credit'], 'the file carries a credit' );
		$this->assertSame( array( 'Invented Town' ), $before['keywords'] );

		// A library picture: core's own copying, untouched.
		$library = $this->upload( 0, $file )->get_data()['id'];
		$this->assertSame( 'Invented Headline Here', get_the_title( $library ) );
		$this->assertSame( array( 'Invented Town' ), wp_get_attachment_metadata( $library )['image_meta']['keywords'] );

		$hal      = $this->person( 'Hal Credited', 'staff' );
		$response = $this->upload( $hal, $file );
		$photo    = $response->get_data()['id'];
		foreach ( $this->files_of( $photo ) as $each ) {
			$this->assertStringNotContainsString( 'Invented Credit Studio', (string) file_get_contents( $each ), basename( $each ) . ': gone from the file' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$meta = wp_get_attachment_metadata( $photo )['image_meta'];
		$this->assertSame( 'Invented Credit Studio', $meta['credit'], 'credit still in image_meta' );
		$this->assertSame( 'Copyright Invented Holder', $meta['copyright'], 'copyright still in image_meta' );
		$this->assertSame( array(), $meta['keywords'] );
		$this->assertSame( '', $meta['caption'] );
		$this->assertSame( '', $meta['title'] );
		$post = get_post( $photo );
		$this->assertSame( preg_replace( '/\.[^.]+$/', '', wp_basename( get_attached_file( $photo ) ) ), $post->post_title, 'titled by its file name' );
		$this->assertSame( '', $post->post_excerpt );
		$this->assertSame( '', $post->post_content );
		$this->assertSame( '', get_post_meta( $photo, '_wp_attachment_image_alt', true ) );
		$read = wp_json_encode( $this->rest( 'GET', "/wp/v2/media/$photo", array( 'context' => 'edit' ) )->get_data() );
		foreach ( array( 'Invented Caption', 'Invented Town', 'Invented Headline' ) as $word ) {
			$this->assertStringNotContainsString( $word, $read, "$word, as an Editor reads it" );
			$this->assertStringNotContainsString( $word, wp_json_encode( $response->get_data() ), "$word, in the upload's own answer" );
		}

		// EXIF Artist and Copyright, with no IPTC.
		$ascii  = static fn( $text ) => $text . "\0";
		$artist = $ascii( 'Invented Artist' );
		$right  = $ascii( 'Invented Copyright' );
		$at     = 8 + 2 + 2 * 12 + 4;
		$tiff   = "II*\0" . pack( 'V', 8 ) . pack( 'v', 2 )
			. pack( 'vvVV', 0x013B, 2, strlen( $artist ), $at ) . pack( 'vvVV', 0x8298, 2, strlen( $right ), $at + strlen( $artist ) ) . pack( 'V', 0 )
			. $artist . $right;
		$exif   = $this->jpeg_with( imagecreatetruecolor( 300, 300 ), array( array( 0xE1, "Exif\0\0" . $tiff ) ) );
		$this->assertSame( 'Invented Artist', wp_read_image_metadata( $exif )['credit'], 'core reads Artist as the credit' );
		$photo = $this->upload( $hal, $exif )->get_data()['id'];
		$meta  = wp_get_attachment_metadata( $photo )['image_meta'];
		$this->assertSame( 'Invented Artist', $meta['credit'], 'Artist kept as the credit' );
		$this->assertSame( 'Invented Copyright', $meta['copyright'], 'EXIF copyright kept' );
		foreach ( $this->files_of( $photo ) as $each ) {
			$this->assertStringNotContainsString( 'Invented Artist', (string) file_get_contents( $each ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}
}
