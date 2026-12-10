<?php
/**
 * Stage 5: the Papers block (SPEC §7.1).  Its first use is a group's own
 * Publications page, with no roster on it and perhaps nobody on the people
 * list yet.  Invented authors and invented papers.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Papers block.
 */
class Test_Labmates_Papers_Block extends Labmates_TeachPress_TestCase {

	/**
	 * A page holding this content, as a visitor gets it through the_content.
	 *
	 * @param string $content Page content.
	 * @return string
	 */
	private function visit( $content ) {
		$id   = $this->page( $content );
		$user = get_current_user_id();
		wp_set_current_user( 0 );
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
	 * The block with these attributes, on a page of its own.
	 *
	 * @param array  $attributes Attributes.
	 * @param string $saved      What the block saved inside it.
	 * @return string
	 */
	private function block( $attributes = array(), $saved = '' ) {
		$json = $attributes ? wp_json_encode( $attributes ) . ' ' : '';
		return $this->visit( '' === $saved ? "<!-- wp:labmates/papers $json/-->" : "<!-- wp:labmates/papers $json-->\n$saved\n<!-- /wp:labmates/papers -->" );
	}

	/**
	 * The block as core's renderer draws it in the editor, for whoever is
	 * signed in.
	 *
	 * @param array $attributes Attributes.
	 * @return WP_REST_Response
	 */
	private function in_editor( $attributes = array() ) {
		return $this->rest(
			'GET',
			'/wp/v2/block-renderer/labmates/papers',
			array(
				'context'    => 'edit',
				'attributes' => $attributes,
			)
		);
	}

	/**
	 * Titles drawn, in order.
	 *
	 * @param string $html Markup.
	 * @return string[]
	 */
	private function titles( $html ) {
		preg_match_all( '~<span class="labmates-paper__title">(?:<a [^>]*>)?([^<]*)~', $html, $m );
		return $m[1];
	}

	/**
	 * Five invented papers over three years; two by authors nobody picked.
	 */
	private function papers() {
		$this->paper( 'Oldest invented paper', 'Jane Inventor', '2023-05-01' );
		$this->paper( 'Second invented paper', 'Inventor, J. and Cy Other', '2024-02-01' );
		$this->paper( 'Nobody here wrote this', 'Quill Stranger', '2024-09-01' );
		$this->paper( 'Both spellings at once', 'Jane Inventor and Inventor, J.', '2025-01-01' );
		$this->paper( 'Also by strangers', 'Quill Stranger and Cy Other', '2025-06-01' );
	}

	/**
	 * Jane, joined to both her spellings.
	 *
	 * @param array $meta More meta.
	 * @param array $post Post fields.
	 * @return int
	 */
	private function jane( $meta = array(), $post = array() ) {
		$jane = $this->person( 'Jane Inventor', 'staff', $meta, $post );
		$this->join( $jane, array( 'Jane Inventor', 'Inventor, J.' ) );
		return $jane;
	}

	public function test_the_whole_group_read_is_every_paper_teachpress_holds() {
		$this->papers();
		$all = labmates_teachpress_all_papers();
		$this->assertCount( 5, $all );
		$this->assertEqualsCanonicalizing( array( 'Oldest invented paper', 'Second invented paper', 'Nobody here wrote this', 'Both spellings at once', 'Also by strangers' ), array_column( $all, 'title' ) );
	}

	public function test_with_nobody_on_the_people_list_the_whole_group_draws() {
		$this->papers();
		$this->assertSame( array(), get_posts( array( 'post_type' => 'labmates_person' ) ), 'no people at all' );
		$this->expectOutputString( '' );
		$html = $this->block();
		$this->assertSame( array( 'Also by strangers', 'Both spellings at once', 'Nobody here wrote this', 'Second invented paper', 'Oldest invented paper' ), $this->titles( $html ), 'the default is the whole group, newest first, not filtered by people' );
		$this->assertStringNotContainsString( '<a ', $html, 'every name is plain text' );
		$this->assertStringContainsString( 'class="wp-block-labmates-papers"', $html );
		$this->assertStringNotContainsString( 'wp-block-labmates-roster', $html, 'no roster needed' );
		// The editor is told there is nobody to choose: it is given nobody.
		do_action( 'enqueue_block_editor_assets' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own action.
		$data = wp_scripts()->get_data( 'labmates-papers-editor-script', 'before' );
		$this->assertContains( 'window.labmatesPapers = {"ready":true,"people":[]};', $data, 'the editor says there is nobody to choose' );
	}

	public function test_one_person_is_their_own_pages_read() {
		$this->papers();
		$jane = $this->jane();
		$html = $this->block( array( 'person' => $jane ) );
		$this->assertSame( array( 'Both spellings at once', 'Second invented paper', 'Oldest invented paper' ), $this->titles( $html ) );
		$this->assertSame( array_column( labmates_papers_of( get_post( $jane ) ), 'title' ), $this->titles( $html ) );
	}

	public function test_someone_hidden_removed_or_deleted_draws_nothing() {
		$this->papers();
		$jane = $this->jane( array( 'labmates_own_page' => true ) );
		$this->assertNotEmpty( $this->titles( $this->block( array( 'person' => $jane ) ) ) );
		$waiting = $this->waiting( 'Wes Waiting', 'staff' );
		$this->join( $waiting, array( 'Jane Inventor' ) );
		$this->assertSame( '', $this->block( array( 'person' => $waiting ) ), 'no record: not shown' );
		wp_update_post(
			array(
				'ID'          => $jane,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( '', $this->block( array( 'person' => $jane ) ), 'hidden' );
		foreach ( array( 'editor', 'author' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$response = $this->in_editor( array( 'person' => $jane ) );
			$this->assertSame( 200, $response->get_status(), $role );
			$this->assertSame( array(), $this->titles( $response->get_data()['rendered'] ), "the editor's drawing leaks nothing to an $role" );
			$this->assertStringContainsString( 'No papers to list for this person.', $response->get_data()['rendered'] );
		}
		wp_update_post(
			array(
				'ID'          => $jane,
				'post_status' => 'publish',
			)
		);
		wp_trash_post( $jane );
		$this->assertSame( '', $this->block( array( 'person' => $jane ) ), 'removed' );
		wp_delete_post( $jane, true );
		$this->assertSame( '', $this->block( array( 'person' => $jane ) ), 'deleted' );
		$this->assertSame( '', $this->block( array( 'person' => 999999 ) ), 'never was' );
	}

	public function test_the_latest_few() {
		$this->papers();
		$this->assertSame( array( 'Also by strangers', 'Both spellings at once' ), $this->titles( $this->block( array( 'latest' => 2 ) ) ) );
		$this->assertCount( 5, $this->titles( $this->block( array( 'latest' => 0 ) ) ), '0 is all' );
		foreach ( array( -1, 301, '2', 2.5, true ) as $bad ) {
			$this->assertCount( 5, $this->titles( $this->block( array( 'latest' => $bad ) ) ), 'not on its list: all, ' . wp_json_encode( $bad ) );
		}
	}

	public function test_grouped_by_year_or_not() {
		$this->papers();
		$html = $this->block();
		preg_match_all( '~<h2 class="labmates-papers__year">(\d+)</h2>~', $html, $years );
		$this->assertSame( array( '2025', '2024', '2023' ), $years[1], 'by year is the default' );
		$this->assertSame( 3, substr_count( $html, '<ul class="labmates-papers__list"' ) );
		$html = $this->block( array( 'byYear' => false ) );
		$this->assertStringNotContainsString( 'labmates-papers__year', $html );
		$this->assertSame( 1, substr_count( $html, '<ul class="labmates-papers__list"' ) );
		$this->assertCount( 5, $this->titles( $html ) );
	}

	public function test_a_name_links_only_for_someone_shown_with_a_page() {
		$this->papers();
		$jane = $this->jane();
		$html = $this->block();
		$this->assertStringNotContainsString( '<a ', $html, 'shown, but no page: plain' );
		update_post_meta( $jane, 'labmates_own_page', true );
		$link = '<a href="' . esc_url( get_permalink( $jane ) ) . '">';
		$html = $this->block();
		$this->assertSame( 2, substr_count( $html, $link . 'Jane Inventor</a>' ), 'each paper with that spelling' );
		$this->assertSame( 2, substr_count( $html, $link . 'Inventor, J.</a>' ), 'and the other spelling' );
		$this->assertStringContainsString( 'Quill Stranger', $html );
		$this->assertStringNotContainsString( '>Quill Stranger</a>', $html, 'nobody picked it' );
		$this->assertStringNotContainsString( '>Cy Other</a>', $html );
		// A spelling two people picked is nobody's in particular.
		$twin = $this->person( 'Jane Twin', 'staff', array( 'labmates_own_page' => true ) );
		$this->join( $twin, array( 'Inventor, J.' ) );
		$html = $this->block();
		$this->assertStringNotContainsString( '>Inventor, J.</a>', $html );
		$this->assertStringContainsString( $link . 'Jane Inventor</a>', $html );
		wp_update_post(
			array(
				'ID'          => $jane,
				'post_status' => 'draft',
			)
		);
		$this->assertStringNotContainsString( $link, $this->block(), 'hidden: plain again' );
	}

	public function test_names_are_linked_in_one_pass() {
		global $wpdb;
		for ( $i = 1; $i <= 40; $i++ ) {
			$this->paper( "Invented paper $i", 'Jane Inventor and Cy Other and Quill Stranger', sprintf( '%d-01-01', 1900 + $i ) );
		}
		$this->jane( array( 'labmates_own_page' => true ) );
		$this->block( array( 'latest' => 1 ) );
		$wpdb->num_queries = 0;
		$few               = $this->block( array( 'latest' => 1 ) );
		$one               = $wpdb->num_queries;
		$wpdb->num_queries = 0;
		$many              = $this->block();
		$this->assertCount( 1, $this->titles( $few ) );
		$this->assertCount( 40, $this->titles( $many ) );
		$this->assertLessThanOrEqual( $one + 2, $wpdb->num_queries, 'forty papers of three names ask no more than one' );
	}

	public function test_a_bracket_in_the_block_is_text_and_the_saved_shortcode_is_never_run() {
		$this->paper( 'A list [tplist] in a title', 'Jane Inventor and Cy [tpsearch] Other', '2025-01-01', array( 'journal' => 'Journal of [tplist]' ) );
		$html = $this->block( array(), '[tplist headline="1" pagination="0" entries_per_page="0"]' );
		$this->assertSame( array( 'A list &#91;tplist&#93; in a title' ), $this->titles( $html ) );
		$this->assertStringContainsString( 'Cy &#91;tpsearch&#93; Other', $html );
		$this->assertStringContainsString( 'Journal of &#91;tplist&#93;', $html );
		$this->assertStringNotContainsString( '[tp', $html, 'neither the papers\' brackets nor the saved shortcode' );
		$this->assertDoesNotMatchRegularExpression( '~teachpress_pub_list|tp_publication|tp_search_input_field~', $html, 'teachPress\'s list is never run' );
	}

	public function test_the_editor_sees_the_servers_drawing() {
		$this->papers();
		$response = $this->in_editor( array( 'byYear' => false ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 5, $this->titles( $response->get_data()['rendered'] ) );
		$this->assertFalse( labmates_papers_in_editor(), 'the editor\'s sentences end with the call' );
		TP_Publications::delete_publications( array_column( labmates_teachpress_all_papers(), 'id' ) );
		$this->assertStringContainsString( 'No papers to list.', $this->in_editor()->get_data()['rendered'] );
		$this->assertSame( '', $this->block(), 'a visitor is told nothing' );
	}

	public function test_no_route_of_our_own() {
		$routes = array_filter( array_keys( rest_get_server()->get_routes() ), static fn( $route ) => str_starts_with( $route, '/labmates/' ) );
		$this->assertEqualsCanonicalizing( array( '/labmates/v1', '/labmates/v1/authors', '/labmates/v1/import' ), array_values( $routes ) );
	}

	/**
	 * What the editor is given, as this role.
	 *
	 * @param string $role A role.
	 * @return array
	 */
	private function editor_data( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		wp_scripts()->registered['labmates-papers-editor-script']->extra['before'] = array();
		labmates_papers_block_data();
		$line = implode( '', array_filter( wp_scripts()->get_data( 'labmates-papers-editor-script', 'before' ) ) );
		$this->assertMatchesRegularExpression( '~^window\.labmatesPapers = \{.*\};$~', $line );
		return json_decode( substr( $line, strlen( 'window.labmatesPapers = ' ), -1 ), true );
	}

	public function test_the_editor_is_given_shown_people_by_number_and_name_only() {
		$this->papers();
		$jane = $this->jane( array( 'labmates_own_page' => true ) );
		$hal  = $this->person( 'Hal Hidden', 'staff', array(), array( 'post_status' => 'draft' ) );
		$this->join( $hal, array( 'Jane Inventor' ) );
		$wes = $this->waiting( 'Wes Waiting', 'staff' );
		$this->join( $wes, array( 'Inventor, J.' ) );
		foreach ( array( 'editor', 'contributor' ) as $role ) {
			$this->assertSame(
				array(
					'ready'  => true,
					'people' => array(
						array(
							'id'   => $jane,
							'name' => 'Jane Inventor',
						),
					),
				),
				$this->editor_data( $role ),
				"as a $role: only Jane, and no numbers of teachPress's"
			);
		}
		$this->assertSame( array(), $this->editor_data( 'subscriber' )['people'], 'not for someone who may not edit' );
	}

	public function test_a_shared_spelling_links_to_neither_whoever_has_a_page() {
		$this->paper( 'A shared invented paper', 'Inventor, J. and Jane Inventor', '2025-01-01' );
		$jane = $this->jane( array( 'labmates_own_page' => true ) );
		$john = $this->person( 'John Inventor', 'staff' );
		$this->join( $john, array( 'Inventor, J.' ) );
		$html = $this->block();
		$this->assertStringNotContainsString( '>Inventor, J.</a>', $html, 'John, without a page, picked it too' );
		$this->assertStringContainsString( '<a href="' . esc_url( get_permalink( $jane ) ) . '">Jane Inventor</a>', $html, 'hers alone still links' );
		wp_update_post(
			array(
				'ID'          => $john,
				'post_status' => 'draft',
			)
		);
		$this->assertStringContainsString( '>Inventor, J.</a>', $this->block(), 'John hidden is not counted: counting him would give him away' );
	}

	public function test_an_authors_attribute_from_an_earlier_build_does_nothing() {
		$this->papers();
		$jane = $this->jane();
		$this->assertCount( 5, $this->titles( $this->block( array( 'authors' => array( 99999 ) ) ) ), 'the whole group' );
		$this->assertSame(
			array( 'Both spellings at once', 'Second invented paper', 'Oldest invented paper' ),
			$this->titles(
				$this->block(
					array(
						'person'  => $jane,
						'authors' => array( $this->author( 'Quill Stranger' ) ),
					),
					'[tplist author="' . $this->author( 'Quill Stranger' ) . '"]'
				)
			),
			'her papers, from her own spellings; the stored numbers and the saved text are not read'
		);
	}

	public function test_the_whole_group_is_bounded_and_says_how_many_there_are() {
		global $wpdb;
		for ( $i = 1; $i <= 302; $i++ ) {
			$this->paper( "Invented paper $i", 'Quill Stranger', sprintf( '%d-01-01', 1700 + $i ) );
		}
		$this->assertCount( LABMATES_PAPERS_MAX, labmates_teachpress_all_papers(), 'teachPress is asked for no more than a page draws' );
		$this->assertSame( 302, labmates_teachpress_paper_count() );
		$wpdb->queries = array();
		$html          = $this->block();
		$titles        = $this->titles( $html );
		$this->assertCount( 300, $titles );
		$this->assertSame( 'Invented paper 302', $titles[0], 'newest first' );
		$this->assertSame( 'Invented paper 3', $titles[299] );
		$this->assertStringContainsString( '<p class="labmates-papers__more">Showing the latest 300 of 302.</p>', $html );
		$this->assertStringNotContainsString( 'labmates-papers__more', $this->block( array( 'latest' => 10 ) ), 'not when a few were asked for' );
	}
}
