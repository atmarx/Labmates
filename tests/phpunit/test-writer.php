<?php
/**
 * The copy's writer under attack (SPEC §6.14–16): where it writes, what it
 * overwrites, and what it leaves in history.  Each test was first a reviewer's
 * test that passed while the weakness was there.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writer tests.
 */
class Test_Labmates_Writer extends Labmates_TestCase {


	/**
	 * Where the save filters were, so they can be put back as they were.
	 *
	 * @var array<string,int|false>
	 */
	private $hooked = array();

	/**
	 * The plugin not running for a request, as a host-level block does it.
	 */
	private function away() {
		$this->hooked = array(
			'save'    => has_filter( 'wp_insert_post_data', 'labmates_copy_on_save' ),
			'changed' => has_filter( 'wp_save_post_revision_post_has_changed', 'labmates_revision_changed' ),
		);
		remove_filter( 'wp_insert_post_data', 'labmates_copy_on_save', $this->hooked['save'] );
		remove_filter( 'wp_save_post_revision_post_has_changed', 'labmates_revision_changed', $this->hooked['changed'] );
	}

	/**
	 * And back.
	 */
	private function back() {
		add_filter( 'wp_insert_post_data', 'labmates_copy_on_save', $this->hooked['save'] );
		add_filter( 'wp_save_post_revision_post_has_changed', 'labmates_revision_changed', $this->hooked['changed'], 3 );
	}

	/**
	 * Revisions of a post that name someone.
	 *
	 * @param int    $post Post ID.
	 * @param string $name A name.
	 * @return int[]
	 */
	private function revisions_naming( $post, $name ) {
		$kept = array();
		foreach ( wp_get_post_revisions( $post ) as $revision ) {
			if ( str_contains( $this->stored( $revision->ID ), $name ) ) {
				$kept[] = $revision->ID;
			}
		}
		return $kept;
	}

	/**
	 * Fault 1, SPEC §6.16.
	 */
	public function test_a_revision_made_while_the_plugin_was_away_loses_a_removed_person() {
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();

		$this->away();
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => wp_slash( str_replace( 'Our group.', 'Edited while away.', $this->stored( $page ) ) ),
			)
		);
		$this->back();
		$this->assertNotEmpty( $this->revisions_naming( $page, 'Ada Testperson' ), 'the away save made a revision holding the copy' );

		wp_delete_post( $ada, true );
		$this->assertStringNotContainsString( 'Ada Testperson', $this->stored( $page ) );
		$this->assertSame( array(), $this->revisions_naming( $page, 'Ada Testperson' ) );
		$texts = implode( '', wp_list_pluck( wp_get_post_revisions( $page ), 'post_content' ) );
		$this->assertStringContainsString( 'Edited while away.', $texts, 'only the copy was emptied' );
	}

	/**
	 * Fault 1, the cost: a redraw rewrites no revision that holds no copy.
	 */
	public function test_a_redraw_rewrites_no_revision_that_is_already_empty() {
		$this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();
		foreach ( array( 'One.', 'Two.', 'Three.' ) as $text ) {
			wp_update_post(
				array(
					'ID'           => $page,
					'post_content' => wp_slash( preg_replace( '~<p>[^<]*</p>~', "<p>$text</p>", $this->stored( $page ), 1 ) ),
				)
			);
		}
		$this->assertGreaterThanOrEqual( 3, count( wp_get_post_revisions( $page ) ) );

		$writes = array();
		$count  = static function ( $query ) use ( &$writes ) {
			if ( preg_match( '~^\s*UPDATE~i', $query ) ) {
				$writes[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $count );
		$this->person( 'Bea Notreal', 'staff' );
		labmates_redraw_at_shutdown();
		remove_filter( 'query', $count );

		$this->assertStringContainsString( 'Bea Notreal', $this->stored( $page ) );
		$ours = array_filter( $writes, static fn( $q ) => str_contains( $q, 'post_content' ) );
		$this->assertCount( 1, $ours, 'one write: the page, and no revision' );
	}

	/**
	 * Fault 2, SPEC §6.15.
	 */
	public function test_a_redraw_does_not_undo_a_save_made_meanwhile() {
		global $wpdb;
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();

		// Make the stored copy stale without any hook running.
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Ada Renamed' ), array( 'ID' => $ada ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a change no hook sees.
		clean_post_cache( $ada );

		$done  = false;
		$saver = function ( $q ) use ( $page, &$done ) {
			if ( $done || 'labmates_person' !== $q->get( 'post_type' ) ) {
				return;
			}
			$done = true; // "Another request" saves the page while the redraw is drawing.
			$this->away();
			wp_update_post(
				array(
					'ID'           => $page,
					'post_content' => wp_slash( str_replace( 'Our group.', 'A colleague just saved this.', get_post( $page )->post_content ) ),
				)
			);
			$this->back();
		};
		add_action( 'pre_get_posts', $saver );
		labmates_redraw_copies();
		remove_action( 'pre_get_posts', $saver );

		$this->assertTrue( $done );
		$after = $this->stored( $page );
		$this->assertStringContainsString( 'A colleague just saved this.', $after );
		$this->assertStringNotContainsString( 'Our group.', $after );
		$this->assertStringNotContainsString( 'Ada Renamed', $after, 'the miss was left alone' );

		// The miss left the copies marked stale for the next request.
		$this->assertTrue( (bool) get_option( 'labmates_redraw_pending' ) );
		labmates_resume_needed_redraw();
		$after = $this->stored( $page );
		$this->assertStringContainsString( 'Ada Renamed', $after );
		$this->assertStringContainsString( 'A colleague just saved this.', $after );
		$this->assertFalse( (bool) get_option( 'labmates_redraw_pending' ) );
	}

	/**
	 * Fault 2: the check is byte for byte, not by the table's collation.
	 */
	public function test_a_save_that_changes_only_letter_case_is_not_undone() {
		global $wpdb;
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Ada Renamed' ), array( 'ID' => $ada ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a change no hook sees.
		clean_post_cache( $ada );

		$done  = false;
		$saver = static function ( $q ) use ( $page, &$done ) {
			if ( ! $done && 'labmates_person' === $q->get( 'post_type' ) ) {
				$done = true;
				$wpdb = $GLOBALS['wpdb'];
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another request's save, made under the redraw.
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE( post_content, 'Our group.', 'OUR GROUP.' ) WHERE ID = %d", $page ) );
			}
		};
		add_action( 'pre_get_posts', $saver );
		labmates_redraw_copies();
		remove_action( 'pre_get_posts', $saver );
		$this->assertStringContainsString( 'OUR GROUP.', $this->stored( $page ) );
	}

	/**
	 * Fault 3, SPEC §6.14.
	 */
	public function test_the_copy_goes_only_into_content_the_block_editor_edits() {
		register_post_type( 'labmates_test_msg', array( 'public' => false ) ); // As a form plugin keeps what a visitor sent.
		register_post_type(
			'labmates_test_note',
			array(
				'public'       => false,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor' ),
			)
		);
		$this->person( 'Ada Testperson', 'staff' );
		$content = "Hello from a visitor.\n<!-- wp:labmates/roster /-->";

		wp_set_current_user( 0 );
		$ids = array();
		foreach ( array( 'labmates_test_msg', 'labmates_test_note', 'nav_menu_item', 'wp_global_styles' ) as $type ) {
			$ids[ $type ] = wp_insert_post(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'post_title'   => 'msg',
					'post_content' => wp_slash( $content ),
				)
			);
		}
		foreach ( $ids as $type => $id ) {
			$this->assertSame( $content, $this->stored( $id ), "$type on insert" );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->person( 'Bea Notreal', 'staff' );
		labmates_redraw_copies();
		foreach ( $ids as $type => $id ) {
			$this->assertSame( $content, $this->stored( $id ), "$type on redraw" );
		}

		// And where a roster legitimately lives, it is written.
		foreach ( array( 'post', 'page', 'wp_block', 'wp_template', 'wp_template_part' ) as $type ) {
			$id = wp_insert_post(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'post_title'   => "A $type",
					'post_name'    => "a-$type",
					'post_content' => wp_slash( $content ),
				)
			);
			$this->assertStringContainsString( 'Bea Notreal', $this->stored( $id ), $type );
		}
	}

	/**
	 * Fault 4: core's check of revisioned meta runs after ours, so a
	 * footnote-only change makes a revision on a page with the block too.
	 */
	public function test_a_footnote_only_edit_makes_a_revision() {
		if ( function_exists( 'register_block_core_footnotes_post_meta' ) ) {
			register_block_core_footnotes_post_meta();
		}
		$this->assertContains( 'footnotes', wp_post_revision_meta_keys( 'page' ), 'footnotes are revisioned for pages' );
		$this->person( 'Ada Testperson', 'staff' );

		foreach ( array(
			'plain'  => "<!-- wp:paragraph -->\n<p>Our group.</p>\n<!-- /wp:paragraph -->",
			'roster' => self::PAGE,
		) as $kind => $content ) {
			$page = $this->page( $content );
			update_post_meta( $page, 'footnotes', wp_slash( '[{"id":"a","content":"one"}]' ) );
			wp_update_post(
				array(
					'ID'           => $page,
					'post_content' => wp_slash( str_replace( 'Our group.', 'Our group, edited.', $this->stored( $page ) ) ),
				)
			);
			$before = count( wp_get_post_revisions( $page ) );
			update_post_meta( $page, 'footnotes', wp_slash( '[{"id":"a","content":"two"}]' ) );
			wp_update_post( array( 'ID' => $page ) );
			$this->assertSame( 1, count( wp_get_post_revisions( $page ) ) - $before, $kind );

			// And a save that changes only the copy still makes none.
			$before = count( wp_get_post_revisions( $page ) );
			wp_update_post( array( 'ID' => $page ) );
			$this->assertSame( 0, count( wp_get_post_revisions( $page ) ) - $before, "$kind, nothing changed" );
		}
	}

	/**
	 * A redraw that the database will always refuse, as one over its packet
	 * limit would be.
	 *
	 * @param string $query A query.
	 * @return string
	 */
	public static function refuse_redraw( $query ) {
		global $wpdb;
		return str_starts_with( ltrim( $query ), "UPDATE {$wpdb->posts} SET post_content" ) ? 'SELECT 1 FROM DUAL WHERE 1 = 0' : $query;
	}

	/**
	 * Reattack A, SPEC §6.19: a redraw owed is written down when the change
	 * happens, so a request that dies before its end does not lose it.
	 */
	public function test_a_redraw_owed_outlives_a_request_that_dies() {
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();
		labmates_redraw_copies();
		$this->assertFalse( get_option( 'labmates_redraw_pending' ) );

		$writes = 0;
		$count  = static function () use ( &$writes ) {
			++$writes;
		};
		add_action( 'add_option_labmates_redraw_pending', $count );
		add_action( 'update_option_labmates_redraw_pending', $count );
		wp_delete_post( $ada, true );
		for ( $i = 0; $i < 20; $i++ ) {
			labmates_queue_redraw();
		}
		$this->assertSame( 1, $writes, 'written once, however many changes' );

		labmates_redraw_this_request( false ); // The request dies: no shutdown.
		$this->assertTrue( (bool) get_option( 'labmates_redraw_pending' ) );
		labmates_resume_needed_redraw(); // The next request, an editor's.
		$this->assertTrue( labmates_redraw_this_request() );
		$this->assertStringNotContainsString( 'Ada Testperson', $this->stored( $page ) );
		$this->assertFalse( get_option( 'labmates_redraw_pending' ), 'cleared once done' );
	}

	/**
	 * Reattack B, SPEC §6.19: a write that keeps failing is tried a few times
	 * and then given up until something next changes; a visitor's page view
	 * never tries it.
	 */
	public function test_a_write_that_keeps_failing_gives_up() {
		global $wpdb;
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Ada Renamed' ), array( 'ID' => $ada ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a change no hook sees.
		clean_post_cache( $ada );
		$editor  = get_current_user_id();
		$redraws = 0;
		add_action(
			'labmates_copies_redrawn',
			static function () use ( &$redraws ) {
				++$redraws;
			}
		);
		add_filter( 'query', array( __CLASS__, 'refuse_redraw' ) );
		labmates_queue_redraw();
		labmates_redraw_at_shutdown();
		$this->assertSame( 1, $redraws );

		wp_set_current_user( 0 );
		for ( $request = 1; $request <= 5; $request++ ) {
			labmates_resume_needed_redraw();
			labmates_redraw_at_shutdown();
		}
		$this->assertSame( 1, $redraws, 'no visitor tried it' );
		$this->assertNotFalse( wp_next_scheduled( 'labmates_redraw_owed' ), 'it waits for the next scheduled run' );

		wp_set_current_user( $editor );
		for ( $request = 1; $request <= 5; $request++ ) {
			labmates_resume_needed_redraw();
			labmates_redraw_at_shutdown();
		}
		do_action( 'labmates_redraw_owed' );
		$this->assertSame( 3, $redraws, 'three goes, then it stops' );
		$this->assertSame(
			array(
				'failed'  => 3,
				'gave_up' => true,
			),
			get_option( 'labmates_redraw_pending' )
		);

		remove_filter( 'query', array( __CLASS__, 'refuse_redraw' ) );
		labmates_resume_needed_redraw();
		labmates_redraw_at_shutdown();
		$this->assertSame( 3, $redraws, 'not even once it could succeed' );
		labmates_queue_redraw(); // Something changes: it tries again.
		$this->assertStringContainsString( 'Ada Renamed', $this->stored( $page ) );
		$this->assertSame( 4, $redraws );
		$this->assertFalse( get_option( 'labmates_redraw_pending' ) );
	}

	/**
	 * Reattack B's cause: the conditional write carried the page twice, so a
	 * page over half the database's packet limit saved but never redrew.  It
	 * now carries the page once, and the database's own hash of what it read.
	 */
	public function test_the_conditional_write_carries_the_page_once() {
		global $wpdb;
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$page = $this->page( self::PAGE . "\n\n<!-- wp:paragraph -->\n<p>" . str_repeat( 'Long. ', 20000 ) . "</p>\n<!-- /wp:paragraph -->" );
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Ada Renamed' ), array( 'ID' => $ada ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a change no hook sees.
		clean_post_cache( $ada );
		$sizes = array();
		$watch = static function ( $query ) use ( &$sizes, $wpdb ) {
			if ( str_starts_with( ltrim( $query ), "UPDATE {$wpdb->posts} SET post_content" ) ) {
				$sizes[] = strlen( $query );
			}
			return $query;
		};
		add_filter( 'query', $watch );
		labmates_redraw_copies();
		remove_filter( 'query', $watch );
		$after = $this->stored( $page );
		$this->assertStringContainsString( 'Ada Renamed', $after );
		$this->assertCount( 1, $sizes );
		$this->assertLessThan( strlen( $after ) + 1000, $sizes[0] );
	}

	/**
	 * Third review, 1: a redraw whose read fails (a timeout, a dropped
	 * connection) has written nothing, so it is a miss, not a clean finish.
	 */
	public function test_a_redraw_whose_read_fails_is_still_owed() {
		global $wpdb;
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();
		labmates_redraw_copies();
		wp_delete_post( $ada, true );
		$this->assertIsArray( get_option( 'labmates_redraw_pending' ) );
		$fail = static fn( $query ) => str_contains( $query, 'SHA2( p.post_content' ) ? "SELECT nothing FROM {$wpdb->prefix}labmates_no_such_table" : $query;
		add_filter( 'query', $fail );
		$wpdb->suppress_errors( true );
		labmates_redraw_copies();
		$wpdb->suppress_errors( false );
		remove_filter( 'query', $fail );
		$owed = get_option( 'labmates_redraw_pending' );
		$this->assertSame(
			array(
				'failed'  => 1,
				'gave_up' => false,
			),
			array_intersect_key( $owed, array_flip( array( 'failed', 'gave_up' ) ) ),
			'still owed, and counted as a miss'
		);
		$this->assertCount( 1, $owed['removed'], 'and the removal with it (stage 4b-fix)' );
		$this->assertStringContainsString( 'Ada Testperson', $this->stored( $page ), 'nothing was written' );
		labmates_redraw_copies();
		$this->assertStringNotContainsString( 'Ada Testperson', $this->stored( $page ), 'the next redraw does it' );
		$this->assertFalse( get_option( 'labmates_redraw_pending' ) );
	}
}
