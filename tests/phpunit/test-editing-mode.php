<?php
/**
 * The drawing in editing mode (stage 2), decided by the server only, and the
 * line that says where to ask to be removed (SPEC §9).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Editing mode tests.
 */
class Test_Labmates_Editing_Mode extends Labmates_TestCase {

	/**
	 * An invented lab: a shown and a hidden student, an empty section put
	 * first, and an alumna.
	 *
	 * @return array<string,int>
	 */
	private function lab() {
		$empty = wp_insert_term( 'Visiting Scholars', 'labmates_section' );
		update_term_meta( $empty['term_id'], 'labmates_order', -1 );
		return array(
			'empty'  => $empty['term_id'],
			'shown'  => $this->person( 'Ada Shown', 'graduate-students' ),
			'hidden' => $this->person( 'Bea Hidden', 'graduate-students', array(), array( 'post_status' => 'draft' ) ),
			'pi'     => $this->person( 'Cy Leader', 'principal-investigator' ),
			'alumna' => $this->person( 'Di Gone', 'staff', array( 'labmates_status' => 'alumni' ) ),
		);
	}

	/**
	 * Whether a drawing has anything editing mode adds.
	 *
	 * @param string $html A drawing.
	 */
	private function assert_public( $html ) {
		foreach ( array( 'data-labmates-editing', 'data-labmates-id', 'data-labmates-term', 'data-labmates-empty', 'data-labmates-hidden', 'data-labmates-removal', 'Bea Hidden', 'Visiting Scholars', 'labmates-person__hidden' ) as $absent ) {
			$this->assertStringNotContainsString( $absent, $html, $absent );
		}
		$this->assertStringContainsString( 'Ada Shown', $html );
	}

	public function test_a_manager_through_the_block_renderer_gets_the_editing_drawing() {
		$lab      = $this->lab();
		$response = $this->rendered();
		$this->assertSame( 200, $response->get_status() );
		$html = $response->get_data()['rendered'];

		$this->assertStringContainsString( ' data-labmates-editing="1" data-labmates-removal="missing">', $html );
		$this->assertMatchesRegularExpression( '~data-labmates-group="visiting-scholars" data-labmates-term="' . $lab['empty'] . '" data-labmates-empty="1">\n<h2[^>]*>Visiting Scholars</h2>\n<ul class="labmates-people is-layout-\w+" role="list">\n</ul>~', $html );
		$this->assertMatchesRegularExpression( '~data-labmates-group="graduate-students" data-labmates-term="' . $this->section( 'graduate-students' )->term_id . '">~', $html );
		$this->assertStringContainsString( 'data-labmates-id="' . $lab['hidden'] . '" data-labmates-hidden="1">', $html );
		$this->assertMatchesRegularExpression( '~data-labmates-hidden="1">(?:(?!</li>).)*<p class="labmates-person__hidden">Hidden</p>\n</li>~s', $html );
		foreach ( array( 'shown', 'pi', 'alumna' ) as $who ) {
			$this->assertStringContainsString( 'data-labmates-id="' . $lab[ $who ] . '">', $html, $who );
		}
		$this->assertStringNotContainsString( 'data-labmates-term', substr( $html, strpos( $html, 'data-labmates-group="alumni"' ), 40 ), 'alumni is no section' );
		$this->assertFalse( labmates_editing(), 'it ends with the call' );
	}

	public function test_alumni_photos_a_list_does_not_show_are_counted_for_the_editor_only() {
		$lab = $this->lab();
		$this->agreed_photo( $lab['alumna'], $this->photo() );
		// A photo nobody agreed to would not show as a card either.
		$waiting = $this->person( 'Ed Gone', 'staff', array( 'labmates_status' => 'alumni' ) );
		set_post_thumbnail( $waiting, $this->photo() );
		$group = static fn( $html ) => substr( $html, strpos( $html, 'data-labmates-group="alumni"' ), 80 );

		$html = $this->rendered()->get_data()['rendered'];
		$this->assertStringContainsString( 'data-labmates-group="alumni" data-labmates-alumni-photos="1">', $group( $html ) );
		$this->assertStringNotContainsString( 'alumni-photos', $this->rendered( array( 'alumni' => 'cards' ) )->get_data()['rendered'], 'cards show them' );
		$this->assertStringNotContainsString( 'alumni-photos', $this->visitor_sees(), 'never on the page' );
		$page = $this->page();
		$this->assertStringNotContainsString( 'alumni-photos', $this->stored( $page ), 'never in the copy' );

		delete_post_meta( $lab['alumna'], 'labmates_photo_ok' );
		$this->assertStringNotContainsString( 'alumni-photos', $this->rendered()->get_data()['rendered'], 'none to show' );
	}

	public function test_the_editor_lays_sections_out_as_the_visitor_gets_them() {
		$this->lab();
		$layouts = static function ( $html ) {
			preg_match_all( '~data-labmates-group="([^"]*)"[^>]*>\n<h\d[^>]*>[^<]*</h\d>\n<ul class="labmates-people is-layout-(\w+)"~', $html, $m );
			return array_combine( $m[1], $m[2] );
		};
		labmates_used_ids( array() );
		$public  = $layouts( do_blocks( '<!-- wp:labmates/roster /-->' ) );
		$editing = $layouts( $this->rendered()->get_data()['rendered'] );
		$this->assertSame( 'feature', $public['principal-investigator'], 'the first shown section, though an empty one comes before it' );
		$this->assertSame( $public, array_intersect_key( $editing, $public ) );
	}

	public function test_nobody_else_and_nothing_else_gets_editing_mode() {
		$this->lab();
		$page = $this->page();

		// A page view, by a manager.
		labmates_used_ids( array() );
		$this->assert_public( do_blocks( '<!-- wp:labmates/roster /-->' ) );
		$this->go_to( get_permalink( $page ) );
		$this->assert_public( apply_filters( 'the_content', get_post( $page )->post_content ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's filter, as a page view runs it.

		// A feed.
		$this->go_to( get_feed_link() );
		$this->assertTrue( is_feed() );
		$this->assert_public( do_blocks( '<!-- wp:labmates/roster /-->' ) );

		// The plain copy, even if drawn while editing mode is on.
		$this->assert_public( $this->stored( $page ) );
		labmates_editing( true );
		$this->assert_public( labmates_draw_copy( array() ) );
		labmates_editing( false );

		// Something stored in content cannot ask for it.
		$this->assert_public( do_blocks( '<!-- wp:labmates/roster {"editing":true,"options":{"editing":true}} /-->' ) );

		// The block renderer for anyone who may not manage people.
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rendered()->get_status() );
		foreach ( array( 'author', 'contributor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$response = $this->rendered();
			$this->assertSame( 200, $response->get_status(), $role );
			$this->assert_public( $response->get_data()['rendered'] );
		}

		// Nor through the block renderer of another block.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( labmates_editing() );
		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/core/archives' );
		$request->set_param( 'context', 'edit' );
		rest_do_request( $request );
		$this->assertFalse( labmates_editing() );
		$this->assertSame( 400, $this->rendered( array( 'editing' => false ) )->get_status(), 'no such attribute' );
	}

	public function test_an_empty_roster_in_editing_mode_still_draws_its_wrapper() {
		foreach ( get_terms(
			array(
				'taxonomy'   => 'labmates_section',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		) as $term ) {
			wp_delete_term( $term, 'labmates_section' );
		}
		$html = $this->rendered()->get_data()['rendered'];
		$this->assertMatchesRegularExpression( '~^<div class="wp-block-labmates-roster" data-labmates-editing="1" data-labmates-removal="missing"></div>$~', $html );
		labmates_used_ids( array() );
		$this->assertSame( '', do_blocks( '<!-- wp:labmates/roster /-->' ) );
	}

	public function test_the_removal_line_links_a_published_page_on_the_page_and_in_the_copy() {
		$this->lab();
		$contact = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Contact',
			)
		);
		$line    = '<p class="labmates-removal">To be removed from this page, <a href="' . esc_url( get_permalink( $contact ) ) . '">ask here</a>.</p>';
		$block   = '<!-- wp:labmates/roster {"removalPage":' . $contact . '} /-->';

		labmates_used_ids( array() );
		$live = do_blocks( $block );
		$this->assertStringEndsWith( "</section>\n" . $line . "\n</div>", $live );

		$page   = $this->page( $block );
		$stored = $this->stored( $page );
		$this->assertStringContainsString( "</section>\n" . $line . "\n</div>", $stored );

		// The reader reads the same people with the line as without it.
		$plain = $this->stored( $this->page() );
		$this->assertSame( labmates_read_copy( $plain ), labmates_read_copy( $stored ) );

		$html = $this->rendered( array( 'removalPage' => $contact ) )->get_data()['rendered'];
		$this->assertStringContainsString( $line, $html );
		$this->assertStringNotContainsString( 'data-labmates-removal', $html, 'no nudge once chosen' );
	}

	public function test_no_removal_line_for_a_page_that_is_not_there_or_not_published() {
		$this->lab();
		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$post  = self::factory()->post->create();
		foreach ( array( $draft, $post, 999999, -3, 0, '"' . $post . '"' ) as $id ) {
			labmates_used_ids( array() );
			$html = do_blocks( '<!-- wp:labmates/roster {"removalPage":' . $id . '} /-->' );
			$this->assertStringNotContainsString( 'labmates-removal', $html, (string) $id );
			$this->assertStringContainsString( 'Ada Shown', $html );
		}
		$this->assertStringContainsString( 'data-labmates-removal="missing"', $this->rendered( array( 'removalPage' => $draft ) )->get_data()['rendered'] );
	}

	/**
	 * Third review, 4: a redraw that gave up is not silent.  The editing
	 * drawing carries a mark the interface turns into a notice; nobody else
	 * sees it.
	 */
	public function test_a_redraw_that_gave_up_is_marked_in_the_editing_drawing() {
		$this->lab();
		$this->assertStringNotContainsString( 'data-labmates-redraw', $this->rendered()->get_data()['rendered'] );
		update_option(
			'labmates_redraw_pending',
			array(
				'failed'  => 3,
				'gave_up' => true,
			)
		);
		$this->assertStringContainsString( ' data-labmates-redraw="gave-up"', $this->rendered()->get_data()['rendered'] );
		labmates_used_ids( array() );
		$this->assertStringNotContainsString( 'data-labmates-redraw', do_blocks( '<!-- wp:labmates/roster /-->' ) );
	}
}
