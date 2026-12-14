<?php
/**
 * What stage 1d's report carried into stage 2: deactivation, the race on
 * clearing an owed redraw (SPEC §6.19), and a photo edited afterwards (§9).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Carried tests.
 */
class Test_Labmates_Carried extends Labmates_TestCase {

	public function test_deactivating_leaves_no_scheduled_redraw_and_deletes_nobody() {
		$ada = $this->person( 'Ada Testperson', 'staff' );
		wp_schedule_single_event( time(), 'labmates_redraw_owed' );
		do_action( 'deactivate_' . plugin_basename( dirname( __DIR__, 2 ) . '/labmates.php' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's hook, as deactivating fires it.
		$this->assertFalse( wp_next_scheduled( 'labmates_redraw_owed' ) );
		$this->assertSame( 'publish', get_post_status( $ada ) );
	}

	/**
	 * Request A redraws; while it is drawing, request B changes a person and
	 * writes down that a redraw is owed.  A finishes cleanly, but must not
	 * clear what B wrote: A drew the pages before B's change.
	 */
	public function test_a_redraw_does_not_clear_a_change_marked_while_it_drew() {
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();
		labmates_redraw_copies();
		labmates_queue_redraw(); // Request A's own change.
		$this->assertNotFalse( get_option( 'labmates_redraw_pending' ) );

		$b = static function ( $takes ) use ( $ada ) {
			static $once = false;
			if ( ! $once ) {
				$once = true;
				global $wpdb;
				// Request B: its change, which A's rows predate, then its record.
				$wpdb->update( $wpdb->posts, array( 'post_title' => 'Ada Renamed' ), array( 'ID' => $ada ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another request's write.
				clean_post_cache( $ada );
				labmates_record_redraw_needed();
			}
			return $takes;
		};
		add_filter( 'labmates_takes_copy', $b );
		labmates_redraw_at_shutdown(); // Request A's end.
		remove_filter( 'labmates_takes_copy', $b );

		$this->assertNotFalse( get_option( 'labmates_redraw_pending' ), 'B\'s record survives A\'s clear' );
		labmates_resume_needed_redraw(); // The next signed-in request.
		$this->assertStringContainsString( 'Ada Renamed', $this->stored( $page ) );
		$this->assertFalse( get_option( 'labmates_redraw_pending' ), 'and that one clears it' );
	}

	public function test_a_clean_redraw_with_no_mark_on_record_still_clears() {
		$this->person( 'Ada Testperson', 'staff' );
		$this->page();
		labmates_redraw_copies();
		delete_option( 'labmates_redraw_mark' ); // As on a site from before the mark.
		update_option( 'labmates_redraw_pending', array( 'failed' => 0, 'gave_up' => false ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		labmates_redraw_copies();
		$this->assertFalse( get_option( 'labmates_redraw_pending' ) );
	}

	/**
	 * WordPress's image editor writes new files and then the metadata that
	 * names them; done here as it does it, with a file that has a location.
	 */
	public function test_their_own_photo_edited_afterwards_is_checked_again() {
		$ada   = $this->person( 'Ada Testperson', 'staff' );
		$photo = $this->own_photo( $ada );
		set_post_thumbnail( $ada, $photo );
		$this->assertFalse( $this->has_location( get_attached_file( $photo ) ) );

		$meta   = wp_get_attachment_metadata( $photo );
		$edited = preg_replace( '~\.jpg$~', '-e1700000000.jpg', get_attached_file( $photo ) );
		copy( $this->gps_jpeg( 600, 750 ), $edited );
		$this->assertTrue( $this->has_location( $edited ) );
		update_attached_file( $photo, $edited );
		$meta['file'] = _wp_relative_upload_path( $edited );
		wp_update_attachment_metadata( $photo, $meta );

		$this->assertFalse( $this->has_location( $edited ) );
		$this->assertSame( '', labmates_photo_check( $ada )['reason'] );

		// A picture that is not their own photo is not touched when edited.
		$library = $this->photo();
		$bea     = $this->person( 'Bea Testperson', 'staff' );
		set_post_thumbnail( $bea, $library );
		$other = preg_replace( '~\.png$~', '-e1700000000.jpg', get_attached_file( $library ) );
		copy( $this->gps_jpeg( 600, 750 ), $other );
		update_attached_file( $library, $other );
		$meta         = wp_get_attachment_metadata( $library );
		$meta['file'] = _wp_relative_upload_path( $other );
		wp_update_attachment_metadata( $library, $meta );
		$this->assertTrue( $this->has_location( $other ) );
	}
}
