<?php
/**
 * Stage 3b: the one guarded file (SPEC §7).  Whether teachPress is ready,
 * teachPress present but broken, and the one route of our own, which lists
 * its authors.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The guard and the route.
 */
class Test_Labmates_TeachPress extends Labmates_TeachPress_TestCase {

	/**
	 * The route, asked as whoever is signed in.
	 *
	 * @param string $search What was typed.
	 * @return WP_REST_Response
	 */
	private function ask( $search ) {
		$request = new WP_REST_Request( 'GET', '/labmates/v1/authors' );
		$request->set_param( 'search', $search );
		return rest_do_request( $request );
	}

	/**
	 * Ada, joined to one spelling with one paper, with a page.
	 *
	 * @return int
	 */
	private function ada() {
		$this->paper( 'An invented finding', 'Ada Inventa', '2025-03-01' );
		$ada = $this->person( 'Ada Inventa', 'principal-investigator', array( 'labmates_own_page' => true ) );
		$this->join( $ada, array( 'Ada Inventa' ) );
		return $ada;
	}

	/**
	 * The markup of Ada's page and of a roster that draws her in the
	 * Feature layout.
	 *
	 * @param int $ada Ada.
	 * @return string Both drawings.
	 */
	private function drawn( $ada ) {
		$this->go_to( get_permalink( $ada ) );
		the_post();
		$page = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own filter.
		labmates_used_ids( array() );
		return $page . do_blocks( '<!-- wp:labmates/roster /-->' );
	}

	public function test_a_zero_never_reaches_teachpress() {
		// teachPress reads author 0 as "no filter" and would hand back every
		// paper on the site.
		$this->ada();
		$this->assertSame( array(), labmates_teachpress_papers( 0 ) );
		$this->assertSame( array(), labmates_teachpress_papers( -3 ) );
		$this->assertSame(
			array(),
			labmates_sanitize_papers(
				array(
					array(
						'author' => 0,
						'name'   => 'Ada Inventa',
					),
				)
			)
		);
	}

	public function test_ready_when_teachpress_is_loaded() {
		$this->assertTrue( labmates_teachpress_ready() );
	}

	public function test_broken_its_tables_are_gone() {
		global $wpdb;
		$ada = $this->ada();
		$this->assertStringContainsString( 'An invented finding', $this->drawn( $ada ), 'drawn while whole' );
		// Gone, as to every query that names it: dropping it for real would
		// end the test's transaction.
		add_filter( 'query', static fn( $sql ) => str_replace( TEACHPRESS_AUTHORS, $wpdb->prefix . 'labmates_no_such_table', $sql ) );
		$this->expectOutputString( '' );
		$this->assertTrue( labmates_teachpress_ready(), 'its classes are there' );
		$this->assertStringNotContainsString( 'labmates-paper', $this->drawn( $ada ) );
		$this->assertSame( array(), $this->ask( 'Ada' )->get_data() );
	}

	public function test_broken_it_throws() {
		$ada = $this->ada();
		add_filter(
			'query',
			static function ( $sql ) {
				if ( str_contains( $sql, 'teachpress' ) ) {
					throw new RuntimeException( 'An invented failure inside teachPress.' );
				}
				return $sql;
			}
		);
		$this->expectOutputString( '' );
		$this->assertStringNotContainsString( 'labmates-paper', $this->drawn( $ada ) );
		$this->assertSame( array(), $this->ask( 'Ada' )->get_data() );
	}

	public function test_broken_it_answers_nonsense() {
		$ada = $this->ada();
		add_filter( 'query', static fn( $sql ) => str_contains( $sql, 'teachpress' ) && str_starts_with( ltrim( $sql ), 'SELECT' ) ? "SELECT 'nonsense' AS what" : $sql );
		$this->expectOutputString( '' );
		$this->assertStringNotContainsString( 'labmates-paper', $this->drawn( $ada ) );
		$this->assertSame( array(), $this->ask( 'Ada' )->get_data() );
	}

	public function test_the_route_is_refused_to_all_but_managers() {
		$this->paper( 'An invented finding', 'Ada Inventa', '2025-03-01' );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->ask( 'Ada' )->get_status(), 'a visitor' );
		foreach ( array( 'subscriber', 'contributor', 'author' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( 403, $this->ask( 'Ada' )->get_status(), $role );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = $this->ask( 'Ada' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'    => $this->author( 'Ada Inventa' ),
					'name'  => 'Ada Inventa',
					'count' => 1,
				),
			),
			$response->get_data()
		);
	}

	public function test_the_route_is_bounded_and_says_three_things() {
		for ( $i = 1; $i <= 30; $i++ ) {
			$this->paper( "Invented paper $i", "Bea Smithson$i", '2024-01-01' );
		}
		$this->paper( 'Invented paper 31', 'Bea Smithson1', '2024-01-01' );
		$found = $this->ask( 'smithson' )->get_data();
		$this->assertCount( 20, $found );
		$this->assertSame( 'Bea Smithson1', $found[0]['name'], 'the most papers first' );
		foreach ( $found as $author ) {
			$this->assertSame( array( 'id', 'name', 'count' ), array_keys( $author ) );
			$this->assertIsInt( $author['id'] );
			$this->assertIsInt( $author['count'] );
		}
		$this->assertSame( 400, $this->ask( str_repeat( 'a', 101 ) )->get_status(), 'a search of bounded length' );
		$this->assertSame( array(), $this->ask( '' )->get_data(), 'nothing typed, nothing listed' );
	}

	public function test_the_route_finds_each_word_so_every_spelling_shows() {
		$this->paper( 'One', 'Jane Smith', '2024-01-01' );
		$this->paper( 'Two', 'Smith, J.', '2024-01-01' );
		$this->paper( 'Three', 'Cy Other', '2024-01-01' );
		$names = wp_list_pluck( $this->ask( 'Jane Smith' )->get_data(), 'name' );
		$this->assertSame( array( 'Jane Smith', 'Smith, J.' ), $names, 'both words first, then one' );
	}

	public function test_a_name_as_a_reference_list_writes_it_finds_the_spelling() {
		// SPEC §13.5: every word typed, in any order, any case, commas and
		// full stops ignored.  Those holding every word come first.
		$this->paper( 'One', 'Jane Smith', '2024-01-01' );
		$this->paper( 'Two', 'Smithers, Jo', '2024-01-01' );
		$this->paper( 'Three', 'Cy Other', '2024-01-01' );
		foreach ( array( 'Smith, Jane', 'SMITH,JANE', 'smith. jane', 'jane   smith', 'Jane Smith.' ) as $typed ) {
			$names = wp_list_pluck( $this->ask( $typed )->get_data(), 'name' );
			$this->assertSame( 'Jane Smith', $names[0] ?? '', $typed );
			$this->assertNotContains( 'Cy Other', $names, $typed );
		}
	}

	public function test_what_is_typed_is_never_handed_to_teachpress() {
		$this->paper( 'One', 'Jane Smith', '2024-01-01' );
		$queries = array();
		add_filter(
			'query',
			static function ( $sql ) use ( &$queries ) {
				$queries[] = $sql;
				return $sql;
			}
		);
		$this->ask( "Smith' OR 1=1 -- " );
		$this->assertNotEmpty( $queries );
		foreach ( $queries as $sql ) {
			$this->assertStringNotContainsString( 'OR 1=1', $sql );
		}
	}

	public function test_an_author_name_is_text_whatever_teachpress_stored() {
		$this->paper( 'One', "Ana O'Invent", '2024-01-01' );
		$this->assertSame( array( "Ana O'Invent" ), wp_list_pluck( $this->ask( 'invent' )->get_data(), 'name' ), 'teachPress stores it encoded; we give it back as typed' );
	}
}
