<?php
/**
 * Stage 5: a square bracket in teachPress's text is printed so that
 * WordPress's shortcode pass over the page cannot read it as a shortcode
 * (SPEC §7.1).  Asked of the places stage 3b draws papers, as a visitor's
 * page gets them through the_content, with teachPress's own shortcodes
 * registered.  Invented papers.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Brackets.
 */
class Test_Labmates_Papers_Brackets extends Labmates_TeachPress_TestCase {

	/**
	 * Whatever teachPress's own list prints, and never our drawing.
	 */
	const EXPANDED = '~teachpress_pub_list|tp_publication|teachpress_publication_list|tp_search_input_field~';

	/**
	 * A page's content as a visitor gets it.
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
	 * Jane, in the Feature layout, with a page, and two papers whose titles
	 * and venues carry teachPress's own shortcodes.
	 *
	 * @return int
	 */
	private function jane() {
		$this->assertTrue( shortcode_exists( 'tplist' ) && shortcode_exists( 'tpsearch' ), 'teachPress\'s shortcodes are there to be run' );
		$this->paper( 'A list [tplist] in a title', 'Jane Inventor', '2025-01-01', array( 'journal' => 'Journal of [tpsearch]' ) );
		$this->paper( 'A search [tpsearch] in a title', 'Jane Inventor and Cy [tplist] Other', '2024-01-01' );
		$jane = $this->person( 'Jane Inventor', 'principal-investigator', array( 'labmates_own_page' => true ) );
		$this->join( $jane, array( 'Jane Inventor' ) );
		return $jane;
	}

	public function test_a_shortcode_in_a_title_is_not_run_on_their_own_page() {
		$html = $this->visit( $this->jane() );
		$this->assertStringContainsString( 'labmates-paper__title', $html, 'the papers are drawn' );
		$this->assertDoesNotMatchRegularExpression( self::EXPANDED, $html, 'teachPress\'s list is not run' );
		$this->assertStringContainsString( 'A list &#91;tplist&#93; in a title', $html );
		$this->assertStringContainsString( 'Journal of &#91;tpsearch&#93;', $html );
		$this->assertStringContainsString( 'Cy &#91;tplist&#93; Other', $html );
		$this->assertStringNotContainsString( '[tp', $html );
	}

	public function test_a_shortcode_in_a_title_is_not_run_in_the_feature_layout() {
		$this->jane();
		$html = $this->visit( $this->page( '<!-- wp:labmates/roster /-->' ) );
		$this->assertStringContainsString( 'labmates-paper__title', $html, 'the papers are drawn' );
		$this->assertDoesNotMatchRegularExpression( self::EXPANDED, $html, 'teachPress\'s list is not run' );
		$this->assertStringContainsString( 'A list &#91;tplist&#93; in a title', $html );
		$this->assertStringContainsString( 'Journal of &#91;tpsearch&#93;', $html );
		$this->assertStringNotContainsString( '[tp', $html );
	}
}
