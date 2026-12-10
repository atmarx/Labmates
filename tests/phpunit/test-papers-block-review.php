<?php
/**
 * Stage 5 review: a spelling picked by two shown people is nobody's in
 * particular, whether or not the other one has a page (SPEC §7.1).
 * Invented authors and invented papers.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * A shared spelling.
 */
class Test_Labmates_Papers_Block_Review extends Labmates_TeachPress_TestCase {

	public function test_a_spelling_shared_with_someone_shown_without_a_page_links_to_neither() {
		$this->paper( 'A shared invented paper', 'Inventor, J.', '2025-01-01' );
		$jane = $this->person( 'Jane Inventor', 'staff', array( 'labmates_own_page' => true ) );
		$this->join( $jane, array( 'Inventor, J.' ) );
		$john = $this->person( 'John Inventor', 'staff' );
		$this->join( $john, array( 'Inventor, J.' ) );
		$id = $this->page( '<!-- wp:labmates/papers /-->' );
		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $id ) );
		the_post();
		$html = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own filter.
		wp_reset_postdata();
		$this->assertStringContainsString( 'Inventor, J.', $html, 'the paper is drawn' );
		$this->assertStringNotContainsString( '>Inventor, J.</a>', $html, 'John picked it too: it is not plainly Jane\'s' );
	}
}
