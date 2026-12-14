<?php
/**
 * The data model (SPEC §3), who may manage it (§6.9) and who may read it (§6.4).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Model tests.
 */
class Test_Labmates_Model extends Labmates_TestCase {

	public function test_the_five_sections_exist_in_order() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'labmates_section',
				'hide_empty' => false,
			)
		);
		$order = array();
		foreach ( $terms as $term ) {
			$order[ (int) get_term_meta( $term->term_id, 'labmates_order', true ) ] = $term->name;
		}
		ksort( $order );
		$this->assertSame( array( 'Principal Investigator', 'Postdoctoral Researchers', 'Graduate Students', 'Undergraduates', 'Staff' ), $order );

		// Once only: a lab that deleted one does not get it back.
		wp_delete_term( $this->section( 'staff' )->term_id, 'labmates_section' );
		labmates_seed_sections();
		$this->assertFalse( $this->section( 'staff' ) );
	}

	public function test_people_are_not_public_and_not_searched() {
		$type = get_post_type_object( 'labmates_person' );
		// Four of WordPress's doors to a person are shut by these two settings
		// and nothing else: the oEmbed route (embeddable follows public), the
		// ?p= redirect on a 404 and REST's own search with the editor's link
		// search (public), and the 404 that guesses a slug (excluded from
		// search).  Do not make the type public for a menu item or a search
		// result; the page has its own switch (own-page.php).
		$this->assertFalse( $type->public );
		$this->assertTrue( $type->exclude_from_search );
		$this->assertTrue( $type->show_in_rest );
		foreach ( array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'custom-fields' ) as $feature ) {
			$this->assertTrue( post_type_supports( 'labmates_person', $feature ), $feature );
		}
	}

	/**
	 * The dashboard's People screen is back (design/own-page.md §5).
	 */
	public function test_people_have_a_dashboard_menu() {
		$type = get_post_type_object( 'labmates_person' );
		$this->assertTrue( $type->show_ui );
		$this->assertTrue( $type->show_in_menu );
	}

	public function test_the_menu_icon_is_a_plain_svg_card_wordpress_can_recolour() {
		$icon   = get_post_type_object( 'labmates_person' )->menu_icon;
		$prefix = 'data:image/svg+xml;base64,';
		$this->assertStringStartsWith( $prefix, $icon );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reading back the icon's own data URI.
		$svg = base64_decode( substr( $icon, strlen( $prefix ) ), true );
		$this->assertIsString( $svg );
		$this->assertStringStartsWith( '<svg xmlns="http://www.w3.org/2000/svg"', $svg );
		$this->assertStringContainsString( 'viewBox="0 0 20 20"', $svg );
		// One shape, no script, no outside reference.
		$this->assertSame( 1, substr_count( $svg, '<path' ) );
		$this->assertDoesNotMatchRegularExpression( '/<script|href|url\(|on[a-z]+=/i', $svg );
	}

	public function test_editors_manage_people_authors_do_not_and_roles_are_untouched() {
		$roles_before = wp_json_encode( wp_roles()->roles );
		$person       = $this->person( 'Ada Testperson', 'staff' );

		foreach ( array(
			'administrator' => true,
			'editor'        => true,
			'author'        => false,
			'contributor'   => false,
		) as $role => $can ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( $can, current_user_can( 'edit_post', $person ), $role );
			$this->assertSame( $can, current_user_can( 'delete_post', $person ), $role );
			$this->assertSame( $can, current_user_can( get_post_type_object( 'labmates_person' )->cap->create_posts ), $role );
			$this->assertSame( $can, current_user_can( 'edit_term', $this->section( 'staff' )->term_id ), $role );
		}
		$this->assertSame( $roles_before, wp_json_encode( wp_roles()->roles ) );
	}

	public function test_a_host_can_change_who_manages_people() {
		add_filter( 'labmates_manage_capability', static fn() => 'edit_published_posts' );
		labmates_register_model();
		$person = $this->person( 'Ada Testperson', 'staff' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertTrue( current_user_can( 'edit_post', $person ) );

		remove_all_filters( 'labmates_manage_capability' );
		labmates_register_model();
		$this->assertFalse( current_user_can( 'edit_post', $person ) );
	}

	public function test_every_field_is_registered_with_type_cleaner_auth_and_schema() {
		$registered = get_registered_meta_keys( 'post', 'labmates_person' );
		foreach ( array( 'labmates_role', 'labmates_pronouns', 'labmates_email', 'labmates_show_email', 'labmates_year_joined', 'labmates_status', 'labmates_year_left', 'labmates_now_at', 'labmates_now_at_url', 'labmates_own_page', 'labmates_links', 'labmates_papers', 'labmates_listed_ok', 'labmates_listed_ok_date', 'labmates_listed_ok_by' ) as $key ) {
			$this->assertArrayHasKey( $key, $registered, $key );
			$this->assertNotEmpty( $registered[ $key ]['sanitize_callback'], $key );
			$this->assertNotEmpty( $registered[ $key ]['auth_callback'], $key );
			$this->assertIsArray( $registered[ $key ]['show_in_rest']['schema'], $key );
			$this->assertSame( $registered[ $key ]['type'], $registered[ $key ]['show_in_rest']['schema']['type'], $key );
		}
		$this->assertFalse( (bool) get_post_meta( $this->person( 'Ada Testperson', 'staff' ), 'labmates_show_email', true ), 'email is off unless switched on' );
	}

	public function test_links_keep_http_and_https_only_and_check_orcid() {
		$id = $this->person(
			'Ada Testperson',
			'staff',
			array(
				'labmates_links'      => array(
					array( 'url' => 'javascript:alert(1)' ),
					array( 'url' => 'data:text/html;base64,PHNjcmlwdD4=' ),
					array( 'url' => 'https://scholar.google.com/citations?user=abc' ),
					array( 'url' => '0000-0002-1825-0097' ),
					array( 'url' => '0000-0002-1825-0098' ),
					array(
						'kind' => 'nonsense',
						'url'  => 'http://example.org/',
					),
				),
				'labmates_now_at_url' => 'javascript:alert(1)',
				'labmates_email'      => 'not an email',
				'labmates_status'     => 'emperor',
				'labmates_year_left'  => '<b>1</b>',
			)
		);
		$this->assertSame(
			array(
				array(
					'kind' => 'google-scholar',
					'url'  => 'https://scholar.google.com/citations?user=abc',
				),
				array(
					'kind' => 'orcid',
					'url'  => 'https://orcid.org/0000-0002-1825-0097',
				),
				array(
					'kind' => 'website',
					'url'  => 'http://example.org/',
				),
			),
			get_post_meta( $id, 'labmates_links', true )
		);
		$this->assertSame( '', get_post_meta( $id, 'labmates_now_at_url', true ) );
		$this->assertSame( '', get_post_meta( $id, 'labmates_email', true ) );
		$this->assertSame( 'current', get_post_meta( $id, 'labmates_status', true ) );
		$this->assertSame( 0, (int) get_post_meta( $id, 'labmates_year_left', true ) );
	}

	/**
	 * SPEC §6.4.  A published person, private fields and all, is not readable
	 * by an anonymous request, nor by anyone who cannot edit people.
	 */
	public function test_people_over_rest_need_the_right_to_edit_them() {
		$id = $this->person(
			'Ada Testperson',
			'staff',
			array(
				'labmates_email'      => 'ada@example.org',
				'labmates_listed_ok'  => true,
				'labmates_show_email' => false,
			)
		);

		wp_set_current_user( 0 );
		foreach ( array( '/wp/v2/labmates_person', "/wp/v2/labmates_person/$id", "/wp/v2/labmates_person/$id/revisions" ) as $route ) {
			$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
			$this->assertContains( $response->get_status(), array( 401, 404 ), $route );
			$this->assertStringNotContainsString( 'ada@example.org', wp_json_encode( $response->get_data() ), $route );
		}
		$search = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/search' ) );
		$this->assertStringNotContainsString( 'Ada Testperson', wp_json_encode( $search->get_data() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/labmates_person/$id" ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/labmates_person' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/labmates_person/$id" ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'ada@example.org', $response->get_data()['meta']['labmates_email'] );
	}

	public function test_the_server_stamps_consent_not_the_request() {
		// Hidden, so the agreement rule (400) does not answer first.
		$id      = $this->person( 'Ada Testperson', 'staff', array(), array( 'post_status' => 'draft' ) );
		$request = new WP_REST_Request( 'POST', "/wp/v2/labmates_person/$id" );
		$request->set_body_params( array( 'meta' => array( 'labmates_listed_ok_by' => 1 ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	/**
	 * Fault 5, SPEC §6.4.
	 */
	public function test_sections_over_rest_need_the_right_to_manage_people() {
		$this->person( 'Ada Testperson', 'staff' );
		wp_insert_term( 'Leaving in the spring', 'labmates_section' );
		$staff = $this->section( 'staff' )->term_id;

		$read = static fn( $path ) => rest_do_request( new WP_REST_Request( 'GET', $path ) );
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'author' ) ) ) as $user ) {
			wp_set_current_user( $user );
			foreach ( array( '/wp/v2/labmates_section', "/wp/v2/labmates_section/$staff" ) as $path ) {
				$response = $read( $path );
				$this->assertSame( $user ? 403 : 401, $response->get_status(), "user $user, $path" );
				$this->assertStringNotContainsString( 'Leaving in the spring', wp_json_encode( $response->get_data() ) );
			}
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$response = $read( '/wp/v2/labmates_section' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'Leaving in the spring', wp_json_encode( $response->get_data() ) );
		$this->assertSame( 200, $read( "/wp/v2/labmates_section/$staff" )->get_status() );
	}

	/**
	 * Reattack C, SPEC §6.4: what is promised is that sections are closed to
	 * visitors, by every route that can list them, core's block renderer
	 * included.  Not promised: that a signed-in author cannot learn them.
	 */
	public function test_sections_are_closed_to_visitors() {
		wp_insert_term( 'Leaving in the spring', 'labmates_section' );
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/labmates_section' ) )->get_status() );
		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/core/categories' );
		$request->set_param( 'context', 'edit' );
		$request->set_param(
			'attributes',
			array(
				'taxonomy'  => 'labmates_section',
				'showEmpty' => true,
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 401, $response->get_status() );
		$this->assertStringNotContainsString( 'Leaving in the spring', wp_json_encode( $response->get_data() ) );
	}
}
