<?php
/**
 * Stage 4b-fix: a copy written somewhere else (SPEC §10).  A redraw does not
 * wipe a copy from elsewhere while it names anyone the records lack; a page
 * that was in the site when the plugin first ran is shown to visitors as it
 * was; removal still wins.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Copies from elsewhere.
 */
class Test_Elsewhere extends Labmates_TestCase {

	/**
	 * Nothing is fetched from anywhere; the plugin has run here before.
	 */
	public function set_up() {
		parent::set_up();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->fail( "Fetched $url" );
			},
			1,
			3
		);
		update_option( 'labmates_first_run', array() );
		delete_option( 'labmates_foreign' );
		delete_option( 'labmates_adopted' );
		delete_option( 'labmates_redraw_pending' );
	}

	/**
	 * A copy as another site's server wrote it, naming these people.
	 *
	 * @param string[] $names Names.
	 * @param string   $mark  The site mark it carries, if any.
	 * @param string   $tail  Anything after the people, inside the copy.
	 * @return string
	 */
	private function elsewhere( $names, $mark = 'a0a0a0a0a0a0a0a0', $tail = '' ) {
		$people = '';
		foreach ( $names as $name ) {
			$people .= '<li class="labmates-person" data-labmates-person="' . sanitize_title( $name ) . '" data-labmates-section="" data-labmates-status="current" data-labmates-order="0"><h3 data-labmates-field="name">' . $name . '</h3></li>';
		}
		return '<div class="wp-block-labmates-roster" data-labmates-copy="1"' . ( '' === $mark ? '' : ' data-labmates-site="' . $mark . '"' ) . ">\n<ul class=\"labmates-people\">$people</ul>\n$tail</div>";
	}

	/**
	 * A page holding the roster with this copy, written straight to its row
	 * as an export file brings it in where the plugin was not yet running.
	 *
	 * @param string $copy   The copy.
	 * @param string $type   Post type.
	 * @param array  $attrs  The block's settings.
	 * @param int    $author Its author.
	 * @return int
	 */
	private function holding( $copy, $type = 'page', $attrs = array(), $author = 0 ) {
		global $wpdb;
		$id   = wp_insert_post(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'post_title'  => 'People',
				'post_author' => $author ? $author : get_current_user_id(),
			)
		);
		$json = $attrs ? wp_json_encode( $attrs ) . ' ' : '';
		$wpdb->update( $wpdb->posts, array( 'post_content' => "<!-- wp:paragraph -->\n<p>Our group.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:labmates/roster $json-->\n$copy\n<!-- /wp:labmates/roster -->" ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $id );
		return $id;
	}

	/**
	 * The plugin's first run on this site, as a host switches it on with no
	 * activation hook: the first request's own init, in order.
	 */
	private function first_run() {
		delete_option( 'labmates_first_run' );
		delete_option( 'labmates_sections_seeded' );
		labmates_take_first_run_snapshot();
		labmates_seed_sections();
	}

	/**
	 * The page as a signed-out visitor gets it.
	 *
	 * @param int $page The page.
	 * @return string
	 */
	private function view( $page ) {
		global $post;
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$post = get_post( $page ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the loop, as a page view sets it.
		setup_postdata( $post );
		labmates_used_ids( array() );
		$html = do_blocks( $post->post_content );
		wp_reset_postdata();
		wp_set_current_user( $user );
		return $html;
	}

	/**
	 * The roster block's copy in a page as stored now.
	 *
	 * @param int $page The page.
	 * @return string
	 */
	private function copy_in( $page ) {
		foreach ( parse_blocks( $this->stored( $page ) ) as $block ) {
			if ( 'labmates/roster' === $block['blockName'] ) {
				return $block['innerHTML'];
			}
		}
		return '';
	}

	/**
	 * Asserts the copy still names each of them.
	 *
	 * @param int      $page  The page.
	 * @param string[] $names Names.
	 * @param string   $when  What just happened.
	 */
	private function still_names( $page, $names, $when ) {
		$copy = $this->copy_in( $page );
		foreach ( $names as $name ) {
			$this->assertStringContainsString( $name, $copy, "$name is still in the copy after: $when" );
		}
	}

	/**
	 * Every kind of redraw, each on its own.
	 *
	 * @return array
	 */
	public function redraws() {
		return array(
			'a section is added'              => array( static fn() => wp_insert_term( 'Visitors', 'labmates_section' ) ),
			'a person is saved'               => array( static fn( $page, $test ) => $test->person( 'Ada Testperson', 'staff' ) ),
			'the page is saved in the editor' => array( static fn( $page, $test ) => $test->rest( 'POST', '/wp/v2/pages/' . $page, array( 'content' => get_post( $page )->post_content ) ) ),
			'the page is saved by code'       => array(
				static fn( $page ) => wp_update_post(
					array(
						'ID'         => $page,
						'post_title' => 'Our people',
					)
				),
			),
			'the owed redraw is picked up'    => array(
				static function () {
					labmates_record_redraw_needed();
					labmates_resume_needed_redraw();
				},
			),
			'the plugin is activated'         => array(
				static function () {
					// A site where the plugin never ran: no sections yet.
					foreach ( get_terms( array( 'taxonomy' => 'labmates_section', 'hide_empty' => false, 'fields' => 'ids' ) ) as $term ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
						wp_delete_term( $term, 'labmates_section' );
					}
					labmates_redraw_this_request( false );
					delete_option( 'labmates_redraw_pending' );
					delete_option( 'labmates_first_run' );
					delete_option( 'labmates_sections_seeded' );
					labmates_activate();
					labmates_seed_sections();
				},
			),
		);
	}

	/**
	 * The fault: each kind of redraw wiped a copy from elsewhere.
	 *
	 * @dataProvider redraws
	 * @param callable $redraw What happens.
	 */
	public function test_the_fault_a_copy_from_elsewhere_survives_every_redraw( $redraw ) {
		$three = array( 'Uma Example', 'Vic Example', 'Wen Example' );
		$page  = $this->holding( $this->elsewhere( $three ) );
		$redraw( $page, $this );
		$this->still_names( $page, $three, $this->dataName() );
	}

	/**
	 * WordPress's importer saves a page through wp_insert_post: kept.
	 */
	public function test_a_page_saved_by_the_importer_keeps_its_copy() {
		$copy = $this->elsewhere( array( 'Uma Example', 'Vic Example' ) );
		$page = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'People',
					'post_content' => "<!-- wp:labmates/roster -->\n$copy\n<!-- /wp:labmates/roster -->",
				)
			)
		);
		$this->assertSame( "\n$copy\n", $this->copy_in( $page ) );
		$this->assertSame( array( $page => 2 ), get_option( 'labmates_foreign' ), 'listed for the People screen' );
	}

	/**
	 * 1: every copy the writer writes carries the mark; a forged mark is
	 * redrawn; a changed address or salt makes copies read as from
	 * elsewhere, which name nobody missing and are ours at the next redraw.
	 */
	public function test_1_the_mark() {
		$this->person( 'Ada Testperson', 'staff' );
		$page = $this->page();
		$mark = labmates_site_signature();
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', $mark );
		$this->assertStringContainsString( 'data-labmates-site="' . $mark . '"', $this->copy_in( $page ) );
		$this->assertStringContainsString( 'data-labmates-site="' . $mark . '"', labmates_draw_copy( array() ) );

		$forged = $this->holding( $this->elsewhere( array( 'Uma Example' ), $mark ) );
		labmates_queue_redraw();
		$this->assertStringNotContainsString( 'Uma Example', $this->copy_in( $forged ), 'a forged mark is redrawn like any other' );

		$ours = $this->copy_in( $page );
		add_filter( 'option_home', static fn() => 'https://moved.example', 99 ); // Over the test site's constant.
		$this->assertNotSame( $mark, labmates_site_signature() );
		$this->assertSame( 0, labmates_strangers_to_keep( $ours ), 'read as from elsewhere, it names nobody the records lack' );
		labmates_queue_redraw();
		$this->assertStringContainsString( 'data-labmates-site="' . labmates_site_signature() . '"', $this->copy_in( $page ), 'ours again' );

		$moved = labmates_site_signature();
		add_filter( 'salt', static fn( $salt ) => 'changed' . $salt );
		$this->assertNotSame( $moved, labmates_site_signature() );
		labmates_queue_redraw();
		$this->assertStringContainsString( 'data-labmates-site="' . labmates_site_signature() . '"', $this->copy_in( $page ) );
	}

	/**
	 * 3: a copy from elsewhere naming nobody the records lack becomes ours.
	 */
	public function test_3_a_copy_naming_nobody_missing_becomes_ours() {
		$this->person( 'Ada Testperson', 'staff' );
		$page = $this->holding( $this->elsewhere( array( 'Ada Testperson' ) ) );
		labmates_queue_redraw();
		$this->assertStringContainsString( 'data-labmates-site="' . labmates_site_signature() . '"', $this->copy_in( $page ) );
		$this->person( 'Bo Testperson', 'staff' );
		$this->assertStringContainsString( 'Bo Testperson', $this->copy_in( $page ), 'redrawn like any other' );
	}

	/**
	 * 3: brought in from that page, leaving none waiting: ours, even when
	 * one of them was brought in before and deleted for good.
	 */
	public function test_3_brought_in_from_the_page_it_becomes_ours() {
		$page = $this->holding( $this->elsewhere( array( 'Uma Example', 'Vic Example', 'Wen Example' ) ) );
		labmates_import( array( 'page' => $page ) );
		wp_delete_post( $this->made( 'Wen Example' ), true );
		labmates_redraw_this_request( false );
		delete_option( 'labmates_redraw_pending' );

		$other = $this->holding( $this->elsewhere( array( 'Uma Example', 'Wen Example' ) ) );
		labmates_queue_redraw();
		$this->assertStringContainsString( 'Wen Example', $this->copy_in( $other ), 'Wen is not in the records: kept' );
		$this->assertSame( 0, labmates_copy_candidate_count( $other ), 'and not waiting: deleted for good stays deleted' );

		labmates_import( array( 'page' => $other ) );
		$copy = $this->copy_in( $other );
		$this->assertStringNotContainsString( 'Wen Example', $copy );
		$this->assertStringContainsString( 'data-labmates-site="' . labmates_site_signature() . '"', $copy );
		$this->assertFalse( isset( get_option( 'labmates_adopted' )[ $other ] ), 'done with' );

		$this->person( 'Bo Testperson', 'staff' );
		$this->assertStringContainsString( 'Bo Testperson', $this->copy_in( $other ), 'redrawn like any other' );
	}

	/**
	 * 3: "Use your records instead", through the import route's one boolean.
	 */
	public function test_3_use_your_records_instead() {
		$page = $this->holding( $this->elsewhere( array( 'Uma Example', 'Vic Example' ) ) );
		$this->person( 'Ada Testperson', 'staff' );
		$answer = $this->rest(
			'POST',
			'/labmates/v1/import',
			array(
				'page'    => $page,
				'records' => true,
			)
		);
		$this->assertSame( 200, $answer->get_status() );
		$copy = $this->copy_in( $page );
		$this->assertStringNotContainsString( 'Uma Example', $copy );
		$this->assertStringContainsString( 'Ada Testperson', $copy );
		$this->assertStringContainsString( 'data-labmates-site="' . labmates_site_signature() . '"', $copy );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_type'   => 'labmates_person',
					'post_status' => 'draft',
				)
			),
			'nobody was brought in'
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$other = $this->holding( $this->elsewhere( array( 'Uma Example' ) ) );
		$this->assertSame(
			403,
			$this->rest(
				'POST',
				'/labmates/v1/import',
				array(
					'page'    => $other,
					'records' => true,
				)
			)->get_status()
		);
	}

	/**
	 * 4: someone a copy from elsewhere names, who is in the records, is
	 * hidden, binned or deleted for good: that copy is redrawn in the same
	 * request, strangers and all, and the page comes off the note.
	 */
	public function test_4_removal_wins() {
		foreach ( array( 'hide', 'bin', 'delete' ) as $how ) {
			$ann  = $this->person( "Ann $how", 'staff' );
			$page = $this->holding( $this->elsewhere( array( "Ann $how", 'Uma Example', 'Vic Example' ) ) );
			$this->first_run();
			$this->assertArrayHasKey( $page, get_option( 'labmates_first_run' ) );
			labmates_redraw_this_request( false );
			if ( 'hide' === $how ) {
				wp_update_post(
					array(
						'ID'          => $ann,
						'post_status' => 'draft',
					)
				);
			} elseif ( 'bin' === $how ) {
				wp_trash_post( $ann );
			} else {
				wp_delete_post( $ann, true );
			}
			$copy = $this->copy_in( $page );
			$this->assertStringNotContainsString( "Ann $how", $copy, $how );
			$this->assertStringNotContainsString( 'Uma Example', $copy, "$how: removal wins over the strangers" );
			$this->assertArrayNotHasKey( $page, get_option( 'labmates_first_run' ), "$how: off the note" );
			$this->assertStringNotContainsString( "Ann $how", $this->view( $page ) );
		}
	}

	public function test_the_people_screen_counts_who_the_records_lack_now_not_at_the_first_run() {
		$page = $this->holding( $this->elsewhere( array( 'Una Counted', 'Uma Example', 'Vic Example' ) ) );
		$this->first_run();
		labmates_redraw_this_request( false );
		$this->assertSame( 3, labmates_elsewhere_lists()['shown'][ $page ] );

		$this->person( 'Una Counted', 'staff' ); // Now in the records; the page still names two who are not.
		$this->copy_in( $page );

		$this->assertSame( 2, labmates_elsewhere_lists()['shown'][ $page ] );
	}

	public function test_whoever_removes_someone_is_told_what_it_cost_and_where_else_to_look() {
		$ann   = $this->person( 'Ann Costly', 'staff' );
		$page  = $this->holding( $this->elsewhere( array( 'Ann Costly', 'Uma Example', 'Vic Example' ) ) );
		$other = $this->holding( $this->elsewhere( array( 'Ann Q. Costly', 'Wes Example' ) ) );
		$this->first_run();
		labmates_redraw_this_request( false );
		$this->assertSame( array(), labmates_after_removal_words(), 'nothing to say before anyone is removed' );

		wp_delete_post( $ann, true );
		$this->copy_in( $page ); // The redraw.

		$words = implode( "\n", labmates_after_removal_words() );
		$this->assertStringContainsString( get_the_title( $page ), $words, 'which page' );
		$this->assertStringContainsString( 'dropped 2 people who were not in your records', $words, 'and how many: a count, no names' );
		$this->assertStringNotContainsString( 'Uma', $words );
		$this->assertStringContainsString( 'under another spelling', $words, 'the other page still names her another way' );
		$this->assertStringContainsString( 'Ann Q. Costly', $this->copy_in( $other ), 'which is why it must be said' );
		$this->assertSame( array(), labmates_after_removal_words(), 'said once' );
	}

	/**
	 * 4, through the owed redraw: a removal whose redraw failed still wins
	 * when it is retried, though the person is no longer in the records, and
	 * no visitor is shown the copy as it was meanwhile.
	 */
	public function test_4_removal_wins_through_an_owed_redraw() {
		$ann  = $this->person( 'Ann Example', 'staff' );
		$page = $this->holding( $this->elsewhere( array( 'Ann Example', 'Uma Example' ) ) );
		$this->first_run();
		labmates_redraw_this_request( false );
		add_filter( 'query', array( 'Test_Labmates_Writer', 'refuse_redraw' ) );
		wp_delete_post( $ann, true );
		labmates_redraw_at_shutdown();
		remove_filter( 'query', array( 'Test_Labmates_Writer', 'refuse_redraw' ) );
		$this->assertStringContainsString( 'Ann Example', get_post( $page )->post_content, 'the write failed' );
		$this->assertSame( 1, get_option( 'labmates_redraw_pending' )['failed'] );
		$this->assertStringNotContainsString( 'Ann Example', $this->view( $page ), 'not printed while owed' );

		labmates_resume_needed_redraw();
		$copy = $this->copy_in( $page );
		$this->assertStringNotContainsString( 'Ann Example', $copy );
		$this->assertStringNotContainsString( 'Uma Example', $copy );
		$this->assertFalse( get_option( 'labmates_redraw_pending' ), 'cleared, removals and all' );
	}

	/**
	 * Hostile: a copy whose block also names this site's removed person by
	 * a different address.  Removal goes by the name.
	 */
	public function test_4_a_removed_person_named_by_another_address() {
		$ann  = $this->person( 'Ann Example', 'staff' );
		$page = $this->holding( $this->elsewhere( array( 'Uma Example' ), 'a0a0a0a0a0a0a0a0', '<p data-labmates-person="ann-somewhere"><span data-labmates-field="name">Ann Example</span></p>' ) );
		$this->first_run();
		wp_trash_post( $ann );
		$this->assertStringNotContainsString( 'Ann Example', $this->copy_in( $page ) );
	}

	/**
	 * 5: on the note and matching, a visitor gets the copy byte for byte,
	 * and this site's removal line after it; one byte changed, the live
	 * roster.  A visitor's view reads no copy.
	 */
	public function test_5_a_page_there_at_the_first_run_is_shown_as_it_was() {
		$contact = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Contact',
			)
		);
		$theirs  = '<p class="labmates-removal">To be removed from this page, <a href="https://other.example/contact/">ask here</a>.</p>';
		$copy    = $this->elsewhere( array( 'Uma Example', 'Vic Example', 'Wen Example' ), 'a0a0a0a0a0a0a0a0', $theirs );
		$page    = $this->holding( $copy, 'page', array( 'removalPage' => $contact ) );
		$this->first_run();
		$this->person( 'Ada Testperson', 'staff' );
		$this->stored( $page );
		$this->assertSame( array( $page => array( hash( 'sha256', "\n$copy\n" ) => 3 ) ), get_option( 'labmates_first_run' ) );

		add_action( 'labmates_reading_copy', fn() => $this->fail( 'A visitor\'s view read a copy.' ) );
		$seen = $this->view( $page );
		remove_all_actions( 'labmates_reading_copy' );
		$ours = '<p class="labmates-removal">To be removed from this page, <a href="' . esc_url( get_permalink( $contact ) ) . '">ask here</a>.</p>';
		$this->assertStringContainsString( "\n$copy\n$ours", $seen, 'byte for byte, then ours' );
		$this->assertStringNotContainsString( 'Ada Testperson', $seen, 'not the live roster' );

		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_content' => str_replace( 'Wen Example', 'Wen Exampl', get_post( $page )->post_content ) ), array( 'ID' => $page ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $page );
		$seen = $this->view( $page );
		$this->assertStringContainsString( 'Ada Testperson', $seen, 'one byte changed: the live roster' );
		$this->assertStringNotContainsString( 'Uma Example', $seen );
	}

	/**
	 * 5: the same copy turning up after the first run gets the live roster,
	 * and keeps its copy.
	 */
	public function test_5_a_page_that_arrived_later_gets_the_live_roster() {
		$copy = $this->elsewhere( array( 'Uma Example' ) );
		$this->holding( $copy );
		$this->first_run();
		$later = $this->holding( $copy );
		$this->person( 'Ada Testperson', 'staff' );
		$seen = $this->view( $later );
		$this->assertStringContainsString( 'Ada Testperson', $seen );
		$this->assertStringNotContainsString( 'Uma Example', $seen );
		$this->assertStringContainsString( 'Uma Example', $this->copy_in( $later ), 'kept' );
	}

	/**
	 * 5: switched off and on again is not a first run; the note is made
	 * before the first request's seeding can redraw; and the first init's
	 * hook comes before the seeding's.
	 */
	public function test_5_what_a_first_run_is() {
		$this->assertLessThan( has_action( 'init', 'labmates_seed_sections' ), has_action( 'init', 'labmates_take_first_run_snapshot' ) );

		$page = $this->holding( $this->elsewhere( array( 'Uma Example' ) ) );
		labmates_deactivate();
		labmates_activate();
		labmates_take_first_run_snapshot();
		$this->assertSame( array(), get_option( 'labmates_first_run' ), 'off and on again: nothing new' );

		delete_option( 'labmates_first_run' );
		labmates_take_first_run_snapshot();
		$this->assertSame( array(), get_option( 'labmates_first_run' ), 'a site the plugin ran on before this note existed' );

		delete_option( 'labmates_first_run' );
		delete_option( 'labmates_sections_seeded' );
		labmates_activate();
		$this->assertArrayHasKey( $page, get_option( 'labmates_first_run' ), 'activated the ordinary way' );
		labmates_seed_sections();
		$this->assertStringContainsString( 'Uma Example', $this->view( $page ) );
	}

	/**
	 * Hostile: two thousand people; one cut off half-way; one in an
	 * Author's post, after the first run and at it.
	 */
	public function test_hostile_copies() {
		$names = array();
		for ( $i = 1; $i <= 2000; $i++ ) {
			$names[] = "Member $i";
		}
		$many = $this->holding( $this->elsewhere( $names ) );
		$two  = $this->elsewhere( array( 'Pia Example', 'Quin Example' ) );
		$cut  = $this->holding( substr( $two, 0, strpos( $two, '<li', strpos( $two, 'Pia' ) ) + 20 ) );
		$this->first_run();
		$note = get_option( 'labmates_first_run' );
		$this->assertSame( array( 2000 ), array_values( $note[ $many ] ) );
		$this->assertSame( array( 1 ), array_values( $note[ $cut ] ), 'who was read before the cut' );
		$this->assertStringContainsString( 'Member 2000', $this->view( $many ) );

		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$later  = $this->holding( $this->elsewhere( array( 'Uma Example' ) ), 'post', array(), $author );
		labmates_queue_redraw();
		$this->assertStringContainsString( 'Uma Example', $this->copy_in( $later ), 'kept' );
		$this->assertStringNotContainsString( 'Uma Example', $this->view( $later ), 'not printed' );
		$this->assertSame( 1, get_option( 'labmates_foreign' )[ $later ] );

		$before = $this->holding( $this->elsewhere( array( 'Vic Example' ) ), 'post', array(), $author );
		$this->first_run();
		$this->assertStringContainsString( 'Vic Example', $this->view( $before ), 'their own content, there at the first run' );
		$this->assertArrayHasKey( $before, labmates_elsewhere_lists()['shown'] );
	}

	/**
	 * 6: both lists on the People screen, with counts, links only where the
	 * user may edit, the empty search's words, and no page read but those.
	 */
	public function test_6_the_people_screen() {
		$shown = $this->holding( $this->elsewhere( array( 'Uma Example', 'Vic Example' ) ) );
		$this->first_run();
		$named = $this->holding( $this->elsewhere( array( 'Wen Example' ) ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$other = $this->holding( $this->elsewhere( array( 'Xia Example' ) ), 'post', array(), $admin );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->page();
		}
		labmates_queue_redraw();
		$this->stored( $shown );
		$this->assertSame(
			array(
				'shown' => array( $shown => 2 ),
				'named' => array(
					$named => 1,
					$other => 1,
				),
			),
			labmates_elsewhere_lists()
		);

		// This editor may not edit the one post (a host's rule, say).
		add_filter( 'map_meta_cap', static fn( $caps, $cap, $user, $args ) => 'edit_post' === $cap && (int) ( $args[0] ?? 0 ) === $other ? array( 'do_not_allow' ) : $caps, 10, 4 );
		$reads   = 0;
		$queries = array();
		add_action(
			'labmates_reading_copy',
			static function () use ( &$reads ) {
				++$reads;
			}
		);
		$watch = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $watch );
		set_current_screen( 'edit-labmates_person' );
		ob_start();
		labmates_elsewhere_notice();
		$html = ob_get_clean();
		remove_filter( 'query', $watch );
		$this->assertSame( 0, $reads, 'no copy is parsed' );
		$this->assertSame( array(), array_filter( $queries, static fn( $sql ) => str_contains( $sql, 'LIKE' ) && str_contains( $sql, 'post_content' ) ), 'no search of every page' );
		$this->assertStringContainsString( 'These pages show people this site has no record of', $html );
		$this->assertStringContainsString( 'These pages name people who are not in your records', $html );
		$this->assertStringContainsString( 'post.php?post=' . $shown . '&#038;action=edit">People</a> (2 people)', $html );
		$this->assertStringContainsString( 'post.php?post=' . $named . '&#038;action=edit">People</a> (1 person)', $html );
		$this->assertStringNotContainsString( 'post.php?post=' . $other . '&', $html, 'no link where the user may not edit' );
		$this->assertStringContainsString( '<li>People (1 person)</li>', $html );

		$_GET['s'] = 'Nobody';
		labmates_elsewhere_search_words();
		unset( $_GET['s'] );
		$this->assertSame( 'Nobody in your records matches.  The pages above also show people who are not in your records; look there too.', get_post_type_object( 'labmates_person' )->labels->not_found );
	}

	/**
	 * 7 and 8: the words the editor's drawing carries for the block.
	 */
	public function test_7_8_the_block_in_the_editor_says_so() {
		$page = $this->holding( $this->elsewhere( array( 'Uma Example', 'Vic Example' ) ) );
		$this->first_run();
		$draw = $this->rest(
			'GET',
			'/wp/v2/block-renderer/labmates/roster',
			array(
				'context' => 'edit',
				'post_id' => $page,
			)
		)->get_data()['rendered'];
		$this->assertStringContainsString( 'data-labmates-as-was="2"', $draw );
		$this->assertStringContainsString( 'data-labmates-strangers="2"', $draw );
		$this->assertStringContainsString( 'data-labmates-from-page="2"', $draw );
	}

	/**
	 * The options this stage adds, for the uninstall to remove.
	 */
	public function test_the_options_are_listed_for_uninstall() {
		$this->assertSame( array( 'labmates_first_run', 'labmates_foreign', 'labmates_adopted', 'labmates_dropped', 'labmates_removed_lately' ), labmates_elsewhere_options() );
	}

	/**
	 * The person brought in with this name.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	private function made( $name ) {
		foreach ( get_posts( array( 'post_type' => 'labmates_person', 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $person ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			if ( $name === $person->post_title ) {
				return $person->ID;
			}
		}
		return 0;
	}
}
