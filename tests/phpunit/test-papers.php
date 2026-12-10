<?php
/**
 * Stage 3b: a person joined to their spellings in teachPress, and their
 * papers on their page and in the Feature layout (SPEC §7, design/own-page.md
 * §4).  Invented authors and invented papers.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Papers.
 */
class Test_Labmates_Papers extends Labmates_TeachPress_TestCase {

	/**
	 * Saves a person's spellings over REST, as the form does.
	 *
	 * @param int   $person The person.
	 * @param mixed $papers The value sent.
	 * @return WP_REST_Response
	 */
	private function save_papers( $person, $papers ) {
		$request = new WP_REST_Request( 'POST', "/wp/v2/labmates_person/$person" );
		$request->set_body_params( array( 'meta' => array( 'labmates_papers' => $papers ) ) );
		return rest_do_request( $request );
	}

	/**
	 * A person's own page, as a visitor sees its content.
	 *
	 * @param int $person The person.
	 * @return string
	 */
	private function own_page( $person ) {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $person ) );
		$html = '';
		if ( have_posts() ) {
			the_post();
			$html = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own filter.
		}
		wp_set_current_user( $user );
		return $html;
	}

	/**
	 * The live roster for a block with these attributes.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	private function live( $attributes = array() ) {
		labmates_used_ids( array() );
		$json = $attributes ? wp_json_encode( $attributes ) . ' ' : '';
		return do_blocks( '<!-- wp:labmates/roster ' . $json . '/-->' );
	}

	/**
	 * Jane, a principal investigator (so drawn in the Feature layout), with
	 * five papers over two of her spellings, one paper carrying both.
	 *
	 * @param array $meta More meta.
	 * @return int
	 */
	private function jane( $meta = array() ) {
		$this->paper( 'Oldest invented paper', 'Jane Inventor', '2023-05-01', array( 'journal' => 'Journal of Invented Results' ) );
		$this->paper( 'Second invented paper', 'Inventor, J. and Cy Other', '2024-02-01' );
		$this->paper( 'Third invented paper', 'Jane Inventor', '2024-09-01' );
		$this->paper( 'Both spellings at once', 'Jane Inventor and Inventor, J.', '2025-01-01', array( 'booktitle' => 'Proceedings of Invention' ) );
		$this->paper( 'Newest invented paper', 'Jane Inventor', '2025-06-01' );
		$this->paper( 'Not hers', 'Cy Other', '2025-07-01' );
		$jane = $this->person( 'Jane Inventor', 'principal-investigator', $meta );
		$this->join( $jane, array( 'Jane Inventor', 'Inventor, J.' ) );
		return $jane;
	}

	/**
	 * Titles of the papers drawn, in order.
	 *
	 * @param string $html Markup.
	 * @return string[]
	 */
	private function titles( $html ) {
		preg_match_all( '~<span class="labmates-paper__title">(?:<a [^>]*>)?([^<]*)~', $html, $m );
		return $m[1];
	}

	public function test_the_join_is_validated_on_the_way_in() {
		$jane = $this->person( 'Jane Inventor', 'staff' );
		$good = array(
			array(
				'author' => 12,
				'name'   => 'Jane Inventor',
			),
		);
		$this->assertSame( 200, $this->save_papers( $jane, $good )->get_status() );
		$this->assertSame( $good, get_post_meta( $jane, 'labmates_papers', true ) );
		$bad = array(
			'not a whole number' => array(
				array(
					'author' => 'twelve',
					'name'   => 'Jane',
				),
			),
			'zero'               => array(
				array(
					'author' => 0,
					'name'   => 'Jane',
				),
			),
			'a fraction'         => array(
				array(
					'author' => 1.5,
					'name'   => 'Jane',
				),
			),
			'a long name'        => array(
				array(
					'author' => 3,
					'name'   => str_repeat( 'a', 201 ),
				),
			),
			'no name'            => array( array( 'author' => 3 ) ),
			'another field'      => array(
				array(
					'author' => 3,
					'name'   => 'Jane',
					'url'    => 'https://example.org/',
				),
			),
			'too many'           => array_fill(
				0,
				21,
				array(
					'author' => 3,
					'name'   => 'Jane',
				)
			),
		);
		foreach ( $bad as $why => $papers ) {
			$this->assertSame( 400, $this->save_papers( $jane, $papers )->get_status(), $why );
		}
		$this->assertSame( $good, get_post_meta( $jane, 'labmates_papers', true ), 'nothing refused was written' );
		$this->assertSame( array(), labmates_sanitize_papers( array( array( 'author' => '3; DROP' ) ) ), 'the cleaner takes whole numbers only' );
	}

	public function test_only_who_may_edit_people_may_join() {
		$jane = $this->person( 'Jane Inventor', 'staff' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertGreaterThanOrEqual(
			401,
			$this->save_papers(
				$jane,
				array(
					array(
						'author' => 3,
						'name'   => 'X',
					),
				)
			)->get_status()
		);
		$this->assertEmpty( get_post_meta( $jane, 'labmates_papers', true ) );
	}

	public function test_own_page_all_papers_newest_first_by_year_once_each() {
		$jane = $this->jane( array( 'labmates_own_page' => true ) );
		$html = $this->own_page( $jane );
		$this->assertSame( array( 'Newest invented paper', 'Both spellings at once', 'Third invented paper', 'Second invented paper', 'Oldest invented paper' ), $this->titles( $html ) );
		$this->assertMatchesRegularExpression( '~<h2 class="labmates-papers__title" id="[^"]+">Papers</h2>~', $html, 'one level below the title' );
		preg_match_all( '~<h3 class="labmates-papers__year">(\d+)</h3>~', $html, $years );
		$this->assertSame( array( '2025', '2024', '2023' ), $years[1] );
		$this->assertStringContainsString( 'Journal of Invented Results', $html, 'the venue' );
		$this->assertStringContainsString( 'Proceedings of Invention', $html );
		$this->assertStringContainsString( 'Inventor, J.; Cy Other', $html, 'authors as teachPress has them; a semicolon where a name has its own comma' );
		$this->assertStringContainsString( '>Jane Inventor<', $html );
		$this->assertStringNotContainsString( 'Not hers', $html );
	}

	public function test_feature_three_and_a_link_only_with_a_page() {
		$jane = $this->jane();
		$html = $this->live();
		$this->assertSame( array( 'Newest invented paper', 'Both spellings at once', 'Third invented paper' ), $this->titles( $html ), 'the latest three' );
		$this->assertStringNotContainsString( 'All 5 papers', $html, 'no page, no link' );
		$this->assertStringContainsString( '<h4 class="labmates-person__papers-title">Recent papers</h4>', $html, 'a level below the name, as the design draws it' );
		$this->assertStringNotContainsString( 'labmates-paper__authors', $html, 'the design\'s Feature names no authors' );
		update_post_meta( $jane, 'labmates_own_page', true );
		$html = $this->live();
		$this->assertCount( 3, $this->titles( $html ) );
		$this->assertMatchesRegularExpression( '~<a href="' . preg_quote( get_permalink( $jane ), '~' ) . '">All 5 papers~', $html );
	}

	public function test_nowhere_but_feature_and_never_in_the_copy_or_the_editor() {
		$this->jane( array( 'labmates_own_page' => true ) );
		foreach ( array( 'cards', 'compact', 'list' ) as $layout ) {
			$this->assertSame( array(), $this->titles( $this->live( array( 'layout' => $layout ) ) ), $layout );
		}
		$this->assertNotEmpty( $this->titles( $this->live() ), 'feature has them' );
		$copy = labmates_draw_copy( array() );
		$this->assertStringContainsString( 'Jane Inventor', $copy );
		$this->assertStringNotContainsString( 'labmates-paper', $copy, 'the copy is the roster' );
		labmates_editing( true );
		$editing = $this->live();
		labmates_editing( false );
		$this->assertStringContainsString( 'Jane Inventor', $editing );
		$this->assertStringNotContainsString( 'labmates-paper', $editing );
	}

	public function test_a_number_reused_by_someone_else_shows_nothing() {
		global $wpdb;
		$jane = $this->jane( array( 'labmates_own_page' => true ) );
		$was  = $this->author( 'Inventor, J.' );
		// teachPress re-imported: the number now belongs to another name.
		TP_Authors::delete_authors( array( $was ) );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the fixture, as a re-import leaves it.
			TEACHPRESS_AUTHORS,
			array(
				'author_id' => $was,
				'name'      => 'Zed Stranger',
				'sort_name' => 'Stranger',
			)
		);
		$theirs = $this->paper( 'A stranger\'s invented paper', 'Cy Other', '2025-08-01' );
		TP_Authors::add_author_relation( $theirs, $was, 1, 0 );
		$titles = $this->titles( $this->own_page( $jane ) );
		$this->assertNotContains( 'A stranger\'s invented paper', $titles, 'never someone else\'s' );
		$this->assertNotContains( 'Second invented paper', $titles, 'that spelling counts no longer' );
		$this->assertContains( 'Newest invented paper', $titles, 'the spelling still there still counts' );
		$this->assertSame(
			array(
				array(
					'author' => $was,
					'name'   => 'Inventor, J.',
				),
			),
			labmates_papers_gone( get_post( $jane ) )
		);
		$this->assertCount( 2, get_post_meta( $jane, 'labmates_papers', true ), 'nothing is rewritten on its own' );
		$request = new WP_REST_Request( 'GET', "/wp/v2/labmates_person/$jane" );
		$request->set_param( 'context', 'edit' );
		$response = rest_do_request( $request );
		$this->assertSame( array( $was ), wp_list_pluck( $response->get_data()['labmates_papers_gone'], 'author' ), 'the form is told which went' );
	}

	public function test_what_teachpress_holds_comes_out_inert() {
		$this->paper(
			'<script>alert(1)</script> Invented',
			'Jane Inventor and <img src=x onerror=alert(2)>',
			'2025-01-01',
			array(
				'url'     => 'javascript:alert(3)',
				'journal' => '<b>Bold</b> Journal',
			)
		);
		$this->paper( 'Has a DOI', 'Jane Inventor', '2024-01-01', array( 'doi' => '10.12345/invented.1' ) );
		$this->paper( 'Has a bad DOI', 'Jane Inventor', '2023-01-01', array( 'doi' => 'javascript:alert(4)' ) );
		$this->paper( 'Has a link', 'Jane Inventor', '2022-01-01', array( 'url' => 'https://example.org/invented' ) );
		$jane = $this->person( 'Jane Inventor', 'principal-investigator', array( 'labmates_own_page' => true ) );
		$this->join( $jane, array( 'Jane Inventor' ) );
		$html = $this->own_page( $jane );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html, 'shown as the text it is' );
		$this->assertStringContainsString( 'href="https://doi.org/10.12345/invented.1"', $html );
		$this->assertStringContainsString( 'href="https://example.org/invented"', $html );
		$this->assertStringContainsString( '<span class="labmates-paper__title">Has a bad DOI</span>', $html, 'no link at all' );
	}

	public function test_someone_who_may_not_be_shown_has_no_papers_anywhere() {
		$this->paper( 'Invented', 'Wes Waiting and Hal Hidden', '2025-01-01' );
		$wes = $this->waiting( 'Wes Waiting', 'principal-investigator', array( 'labmates_own_page' => true ) );
		$hal = $this->person( 'Hal Hidden', 'principal-investigator', array( 'labmates_own_page' => true ), array( 'post_status' => 'draft' ) );
		$this->join( $wes, array( 'Wes Waiting' ) );
		$this->join( $hal, array( 'Hal Hidden' ) );
		$this->assertSame( array(), $this->titles( $this->live() ) );
		$this->assertSame( '', $this->own_page( $wes ) );
		$this->assertSame( '', $this->own_page( $hal ) );
	}

	public function test_a_page_draws_at_most_three_hundred() {
		$jane = $this->person( 'Jane Inventor', 'staff', array( 'labmates_own_page' => true ) );
		for ( $i = 1; $i <= 302; $i++ ) {
			$this->paper( "Invented paper $i", 'Jane Inventor', sprintf( '%d-01-01', 1700 + $i ) );
		}
		$this->join( $jane, array( 'Jane Inventor' ) );
		$html = $this->own_page( $jane );
		$this->assertCount( 300, $this->titles( $html ) );
		$this->assertSame( 'Invented paper 302', $this->titles( $html )[0] );
		$this->assertStringContainsString( 'The latest 300 of 302 papers are shown here.', $html );
	}
}
