<?php
/**
 * Switching off deletes nothing, and deleting the plugin deletes nobody
 * (SPEC §10): only the plugin's own working data goes.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Switching off and on, and the uninstall.
 */
class Test_Leaving extends Labmates_TestCase {

	/**
	 * Every option named in the plugin's code, gathered from the source, so
	 * an option added later and forgotten by the uninstall fails here: each
	 * name written into an option call, and each kept in a constant whose
	 * name ends in _OPTION.
	 *
	 * @return string[]
	 */
	private function options_in_code() {
		$found = array();
		foreach ( glob( dirname( __DIR__, 2 ) . '/includes/*.php' ) as $file ) {
			$source = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reading our own source.
			preg_match_all( "/_option\\(\\s*'(labmates_[a-z_]+)'/", $source, $m );
			preg_match_all( "/const LABMATES_[A-Z_]+_OPTION = '(labmates_[a-z_]+)'/", $source, $c );
			$found = array_merge( $found, $m[1], $c[1] );
		}
		$found = array_unique( $found );
		sort( $found );
		return $found;
	}

	/**
	 * Switching off finishes a redraw that is owed, leaves nothing scheduled
	 * and nothing to run at the end of the request; switching on again books
	 * the sweep for anyone unfinished and draws as before.
	 */
	public function test_switching_off_and_on() {
		$page = $this->page();
		$id   = $this->person( 'Mo Example', 'staff' );
		$this->assertStringContainsString( 'Mo Example', $this->stored( $page ) );
		wp_trash_post( $id );
		$this->assertTrue( labmates_redraw_needed() );
		labmates_book_sweep( time() + 100 );
		wp_schedule_single_event( time() + 100, 'labmates_redraw_owed' );

		labmates_deactivate();
		clean_post_cache( $page );
		$this->assertStringNotContainsString( 'Mo Example', get_post( $page )->post_content, 'the owed removal is done before switching off' );
		$this->assertFalse( labmates_redraw_needed() );
		$this->assertFalse( wp_next_scheduled( 'labmates_sweep_unfinished' ) );
		$this->assertFalse( wp_next_scheduled( 'labmates_redraw_owed' ) );
		$this->assertFalse( has_action( 'shutdown', 'labmates_redraw_at_shutdown' ) );
		$this->assertNotNull( get_post( $id ), 'nobody is deleted' );

		$unfinished = $this->person( 'Unfinished', 'staff', array(), array( 'post_status' => 'auto-draft' ) );
		labmates_timestamp_unfinished( $unfinished );
		wp_clear_scheduled_hook( 'labmates_sweep_unfinished' );
		labmates_activate();
		$this->assertNotFalse( wp_next_scheduled( 'labmates_sweep_unfinished' ), 'the sweep resumes' );
		wp_untrash_post( $id );
		wp_publish_post( $id );
		$this->assertStringContainsString( 'Mo Example', $this->stored( $page ) );
	}

	/**
	 * The uninstall, run as WordPress runs it, removes every option the
	 * plugin made and its scheduled events, and leaves every person,
	 * section, picture, record and copy.
	 */
	public function test_uninstall_removes_only_working_data() {
		$listed = $this->options_in_code();
		$this->assertContains( 'labmates_imported', $listed );
		$this->assertSame( $listed, array_values( array_intersect( $listed, labmates_own_options() ) ), 'every option in the code is in the uninstall\'s list' );

		$page  = $this->page();
		$id    = $this->person( 'Ned Example', 'staff', array( 'labmates_email' => 'ned@example.org' ) );
		$photo = $this->own_photo( $id );
		$this->agreed_photo( $id, $photo );
		$copy = $this->stored( $page );
		$this->assertStringContainsString( 'Ned Example', $copy );
		foreach ( $listed as $name ) {
			update_option( $name, array( 'x' => 1 ) );
		}
		update_option( 'labmates_imported', array( 'key' => 'k' ) );
		wp_schedule_single_event( time() + 100, 'labmates_redraw_owed' );
		wp_schedule_single_event( time() + 100, 'labmates_sweep_unfinished' );
		$meta = get_post_meta( $id );

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		uninstall_plugin( 'labmates/labmates.php' );

		foreach ( $listed as $name ) {
			wp_cache_delete( $name, 'options' );
			$this->assertFalse( get_option( $name ), "$name is removed" );
		}
		$this->assertFalse( wp_next_scheduled( 'labmates_redraw_owed' ) );
		$this->assertFalse( wp_next_scheduled( 'labmates_sweep_unfinished' ) );
		$this->assertSame( 'Ned Example', get_post( $id )->post_title );
		$this->assertSame( $meta, get_post_meta( $id ) );
		$this->assertNotNull( get_post( $photo ) );
		$this->assertSame( (string) $id, get_post_meta( $photo, '_labmates_photo_owner', true ) );
		$this->assertNotFalse( $this->section( 'staff' ) );
		$this->assertSame( $copy, get_post( $page )->post_content );
	}
}
