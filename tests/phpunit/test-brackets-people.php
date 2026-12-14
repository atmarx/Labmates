<?php
/**
 * Stage 5 review: a square bracket in people's own text is printed so that
 * WordPress's shortcode pass over the page cannot run it, on the roster and
 * on a person's own page; and a name with brackets survives the round trip
 * through the plain copy and back, unchanged and never escaped twice.
 * teachPress is loaded so that its shortcodes are there to be run.
 * Invented people.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Brackets in people's text.
 */
class Test_Labmates_Brackets_People extends Labmates_TeachPress_TestCase {

	/**
	 * What teachPress's own lists print, and never our drawing.
	 */
	const EXPANDED = '~teachpress_pub_list|tp_publication|teachpress_publication_list|tp_search_input_field~';

	/**
	 * A post's content as a visitor gets it.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	private function visit( $id ) {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		labmates_used_ids( array() );
		$this->go_to( get_permalink( $id ) );
		$html = '';
		if ( have_posts() ) {
			the_post();
			$html = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own filter.
		}
		wp_reset_postdata();
		wp_set_current_user( $user );
		return $html;
	}

	/**
	 * Jane, in the Feature layout with a page, and an alumna, every piece of
	 * their text carrying teachPress's shortcodes; and a section's name.
	 *
	 * @return int[] Jane, Jo.
	 */
	private function people() {
		$this->assertTrue( shortcode_exists( 'tplist' ) && shortcode_exists( 'tpsearch' ) );
		wp_update_term( $this->section( 'staff' )->term_id, 'labmates_section', array( 'name' => 'Staff [tpsearch]' ) );
		$jane = $this->person(
			'Jane [tplist] Inventor',
			'principal-investigator',
			array(
				'labmates_role'     => 'Professor [tplist]',
				'labmates_pronouns' => 'she/[tpsearch]',
				'labmates_own_page' => true,
				'labmates_links'    => array(
					array(
						'kind' => 'website',
						'url'  => 'https://jane.example/',
					),
				),
			),
			array( 'post_excerpt' => 'Studies [tpsearch] and [tplist].' )
		);
		$this->person( 'Sam [tplist] Staff', 'staff' );
		$jo = $this->person(
			'Jo [tpsearch] Former',
			'staff',
			array(
				'labmates_status'     => 'alumni',
				'labmates_year_left'  => 2023,
				'labmates_now_at'     => 'Elsewhere [tplist] Institute',
				'labmates_now_at_url' => 'https://elsewhere.example/',
				'labmates_role'       => 'Postdoc [tpsearch]',
			)
		);
		return array( $jane, $jo );
	}

	public function test_no_shortcode_runs_in_peoples_text_on_the_roster() {
		$this->people();
		$html = $this->visit( $this->page( '<!-- wp:labmates/roster /-->' ) );
		$this->assertDoesNotMatchRegularExpression( self::EXPANDED, $html );
		$this->assertStringNotContainsString( '[tp', $html );
		foreach ( array( 'Jane &#91;tplist&#93; Inventor', 'Professor &#91;tplist&#93;', 'she/&#91;tpsearch&#93;', 'Studies &#91;tpsearch&#93; and &#91;tplist&#93;.', 'Staff &#91;tpsearch&#93;', 'Sam &#91;tplist&#93; Staff', 'Jo &#91;tpsearch&#93; Former', 'Elsewhere &#91;tplist&#93; Institute', 'Postdoc &#91;tpsearch&#93;' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
		$this->assertStringContainsString( '<span class="screen-reader-text">, Jane &#91;tplist&#93; Inventor</span>', $html, 'the hidden text after a link names her too' );
	}

	public function test_no_shortcode_runs_in_peoples_text_on_their_own_page() {
		list( $jane ) = $this->people();
		$html         = $this->visit( $jane );
		$this->assertStringContainsString( 'Professor &#91;tplist&#93;', $html );
		$this->assertDoesNotMatchRegularExpression( self::EXPANDED, $html );
		$this->assertStringNotContainsString( '[tp', $html );
	}

	public function test_a_name_with_brackets_survives_the_copy_and_back_unchanged() {
		$this->people();
		labmates_used_ids( array() );
		$copy = labmates_draw_copy( array() );
		$this->assertStringContainsString( 'Jane &#91;tplist&#93; Inventor', $copy, 'the copy holds the entities' );
		labmates_used_ids( array() );
		$this->assertSame( $copy, labmates_draw_copy( array() ), 'drawn twice, byte for byte the same' );
		$read = labmates_read_copy( $copy );
		$this->assertContains( 'Jane [tplist] Inventor', array_column( array_column( $read['people'], 'fields' ), 'name' ), 'read back as typed, once decoded' );

		// Forgotten here, then brought back from the copy in a page.
		foreach ( get_posts( array( 'post_type' => 'labmates_person', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			wp_delete_post( $id, true );
		}
		delete_option( 'labmates_imported' );
		labmates_redraw_this_request( false );
		global $wpdb;
		$page = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'People',
			)
		);
		$wpdb->update( $wpdb->posts, array( 'post_content' => "<!-- wp:labmates/roster -->\n$copy\n<!-- /wp:labmates/roster -->" ), array( 'ID' => $page ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $page );
		labmates_import( array( 'page' => $page ) );
		$made = get_posts(
			array(
				'post_type'   => 'labmates_person',
				'post_status' => 'any',
				'title'       => 'Jane [tplist] Inventor',
			)
		);
		$this->assertCount( 1, $made, 'brought back with her name as typed' );
		$jane = $made[0];
		$this->assertSame( 'Professor [tplist]', get_post_meta( $jane->ID, 'labmates_role', true ) );
		$this->assertSame( 'Studies [tpsearch] and [tplist].', $jane->post_excerpt );

		// The form reads her over REST: brackets as typed, no entity anywhere.
		$person = $this->rest( 'GET', "/wp/v2/labmates_person/{$jane->ID}", array( 'context' => 'edit' ) )->get_data();
		$this->assertSame( 'Jane [tplist] Inventor', $person['title']['raw'] );
		$this->assertSame( 'Professor [tplist]', $person['meta']['labmates_role'] );
		$this->assertStringNotContainsString( '&#91;', wp_json_encode( $person ) );
		$this->assertStringNotContainsString( '&amp;#91;', wp_json_encode( $person ) );

		// And the editor's drawing, which the form's overlay reads, escapes once.
		$drawing = $this->rendered()->get_data()['rendered'];
		$this->assertStringContainsString( 'Jane &#91;tplist&#93; Inventor', $drawing );
		$this->assertStringNotContainsString( '&amp;#91;', $drawing );
	}
}
