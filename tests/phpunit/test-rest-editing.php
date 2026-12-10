<?php
/**
 * Deleting with the editor's choice (design §5), sections over REST (§6),
 * and moving (§3, §4) as single requests to WordPress's own routes.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST editing tests.
 */
class Test_Labmates_Rest_Editing extends Labmates_TestCase {

	/**
	 * Deletes a person for good, over REST.
	 *
	 * @param int   $id     Person.
	 * @param array $params More parameters.
	 * @return WP_REST_Response
	 */
	private function delete( $id, $params = array() ) {
		$request = new WP_REST_Request( 'DELETE', "/wp/v2/labmates_person/$id" );
		$request->set_query_params( array_merge( array( 'force' => true ), $params ) );
		return rest_do_request( $request );
	}

	public function test_deleting_for_good_says_what_became_of_the_photo() {
		$ada = $this->person( 'Ada Deleted', 'staff', self::AGREED );
		$own = $this->own_photo( $ada );
		set_post_thumbnail( $ada, $own );
		$response = $this->delete( $ada );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['deleted'] );
		$this->assertSame(
			array(
				'photo'   => $own,
				'outcome' => 'deleted',
				'used_by' => array(),
				'others'  => 0,
				'spares'  => array(
					'deleted' => array(),
					'kept'    => array(),
				),
			),
			$response->get_data()['labmates_photo_fate']
		);
		$this->assertNull( get_post( $own ) );

		$bea = $this->person( 'Bea Kept', 'staff', self::AGREED );
		$own = $this->own_photo( $bea );
		set_post_thumbnail( $bea, $own );
		$this->assertSame( 'kept_by_choice', $this->delete( $bea, array( 'labmates_keep_photo' => true ) )->get_data()['labmates_photo_fate']['outcome'] );
		$this->assertNotNull( get_post( $own ) );
		$this->assertFalse( has_filter( 'labmates_delete_photo_with_person', '__return_false' ), 'for that request only' );

		$cy  = $this->person( 'Cy Shared', 'staff', self::AGREED );
		$own = $this->own_photo( $cy );
		set_post_thumbnail( $cy, $own );
		$about = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'About the lab',
				'post_content' => '<img class="wp-image-' . $own . '" src="x.jpg">',
			)
		);
		$said  = $this->delete( $cy )->get_data()['labmates_photo_fate'];
		$this->assertSame( 'in_use', $said['outcome'] );
		$this->assertSame( 'About the lab', $said['used_by'][0]['title'] );
		$this->assertSame( $about, $said['used_by'][0]['id'] );
		$this->assertNotNull( get_post( $own ) );

		$di = $this->person( 'Di Library', 'staff', self::AGREED );
		set_post_thumbnail( $di, $this->photo() );
		$this->assertSame( 'not_own', $this->delete( $di )->get_data()['labmates_photo_fate']['outcome'] );
		$this->assertSame( 'no_photo', $this->delete( $this->person( 'Ed None', 'staff' ) )->get_data()['labmates_photo_fate']['outcome'] );

		$this->assertSame( 'rest_invalid_param', $this->delete( $this->person( 'Fy', 'staff' ), array( 'labmates_keep_photo' => 'banana' ) )->get_data()['code'] );
	}

	public function test_removing_keeps_the_photo_and_is_undone_over_rest() {
		$ada = $this->person( 'Ada Removed', 'staff', self::AGREED, array( 'post_name' => 'ada-removed' ) );
		$own = $this->own_photo( $ada );
		set_post_thumbnail( $ada, $own );
		update_post_meta( $ada, 'labmates_photo_ok', $own );
		$page = $this->page();

		$request = new WP_REST_Request( 'DELETE', "/wp/v2/labmates_person/$ada" );
		$trashed = rest_do_request( $request );
		$this->assertSame( 200, $trashed->get_status() );
		$this->assertSame( 'trash', get_post_status( $ada ) );
		$this->assertArrayNotHasKey( 'labmates_photo_fate', $trashed->get_data() );
		$this->assertSame( 'trash', $trashed->get_data()['status'] );
		$this->assertNotNull( get_post( $own ) );
		$this->assertStringNotContainsString( 'Ada Removed', $this->stored( $page ) );

		// Undo: the status it had, in one request; its address is its own again.
		$back = $this->rest( 'POST', "/wp/v2/labmates_person/$ada", array( 'status' => 'publish' ) );
		$this->assertSame( 200, $back->get_status() );
		$this->assertSame( 'publish', get_post_status( $ada ) );
		$this->assertSame( 'ada-removed', get_post( $ada )->post_name );
		$this->assertStringContainsString( 'Ada Removed', $this->stored( $page ) );
		$this->assertFalse( metadata_exists( 'post', $ada, '_wp_trash_meta_status' ) );

		// From the bin to shown, for someone hidden when binned, still asks
		// for the agreement (test-agreement.php has the rest of this rule).
		$bea = $this->waiting( 'Bea Unagreed', 'staff', array(), array( 'post_status' => 'draft' ) );
		wp_trash_post( $bea );
		$this->assertSame( 'labmates_listing_agreement_required', $this->rest( 'POST', "/wp/v2/labmates_person/$bea", array( 'status' => 'publish' ) )->get_data()['code'] );
		$this->assertSame( 'trash', get_post_status( $bea ) );
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/labmates_person/$bea", array( 'status' => 'draft' ) )->get_status() );
		$this->assertSame( 'draft', get_post_status( $bea ) );
	}

	public function test_a_manager_manages_sections_over_rest() {
		$made = $this->rest(
			'POST',
			'/wp/v2/labmates_section',
			array(
				'name' => 'Visiting Scholars',
				'meta' => array(
					'labmates_order'  => 7,
					'labmates_layout' => 'compact',
				),
			)
		);
		$this->assertSame( 201, $made->get_status() );
		$id = $made->get_data()['id'];
		$this->assertSame( 0, $made->get_data()['labmates_people'] );

		$changed = $this->rest(
			'POST',
			"/wp/v2/labmates_section/$id",
			array(
				'name' => 'Visitors',
				'meta' => array(
					'labmates_order'  => 2,
					'labmates_layout' => 'list',
				),
			)
		);
		$this->assertSame( 200, $changed->get_status() );
		$this->assertSame( 'Visitors', get_term( $id )->name );
		$this->assertSame( 2, (int) get_term_meta( $id, 'labmates_order', true ) );
		$this->assertSame( 'list', get_term_meta( $id, 'labmates_layout', true ) );
		$this->assertSame( 400, $this->rest( 'POST', "/wp/v2/labmates_section/$id", array( 'meta' => array( 'labmates_layout' => 'carousel' ) ) )->get_status() );

		$this->assertSame( 'rest_trash_not_supported', $this->rest( 'DELETE', "/wp/v2/labmates_section/$id" )->get_data()['code'] );
		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/labmates_section/$id", array( 'force' => true ) )->get_status() );
		$this->assertNull( get_term( $id ) );
	}

	public function test_a_section_with_anyone_in_it_is_not_deleted() {
		foreach ( array( 'publish', 'draft', 'trash' ) as $status ) {
			$term = wp_insert_term( "Holding $status", 'labmates_section' )['term_id'];
			$id   = $this->person( 'Ada', 'staff', array(), array( 'post_status' => 'publish' === $status ? 'publish' : 'draft' ) );
			wp_set_object_terms( $id, array( $term ), 'labmates_section' );
			if ( 'trash' === $status ) {
				wp_trash_post( $id );
			}
			$this->assertSame( 1, $this->rest( 'GET', "/wp/v2/labmates_section/$term" )->get_data()['labmates_people'], $status );
			$request = new WP_REST_Request( 'DELETE', "/wp/v2/labmates_section/$term" );
			$request->set_query_params( array( 'force' => true ) );
			$response = rest_do_request( $request );
			$this->assertSame( 409, $response->get_status(), $status );
			$this->assertSame( 'labmates_section_not_empty', $response->get_data()['code'], $status );
			$this->assertSame( 1, $response->get_data()['data']['people'], $status );
			$this->assertNotNull( get_term( $term ), $status );
		}
	}

	public function test_a_contributor_is_refused_every_section_change() {
		$staff = $this->section( 'staff' )->term_id;
		foreach ( array( 'contributor', 'author' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( 403, $this->rest( 'POST', '/wp/v2/labmates_section', array( 'name' => 'Mine' ) )->get_status(), "$role create" );
			$this->assertSame( 403, $this->rest( 'POST', "/wp/v2/labmates_section/$staff", array( 'name' => 'Mine' ) )->get_status(), "$role rename" );
			$this->assertSame( 403, $this->rest( 'POST', "/wp/v2/labmates_section/$staff", array( 'meta' => array( 'labmates_order' => 9 ) ) )->get_status(), "$role order" );
			$this->assertSame( 403, $this->rest( 'POST', "/wp/v2/labmates_section/$staff", array( 'meta' => array( 'labmates_layout' => 'list' ) ) )->get_status(), "$role layout" );
			$this->assertSame( 403, $this->rest( 'DELETE', "/wp/v2/labmates_section/$staff", array( 'force' => true ) )->get_status(), "$role delete" );
		}
		$this->assertSame( 'Staff', get_term( $staff )->name );
		$this->assertSame( 4, (int) get_term_meta( $staff, 'labmates_order', true ) );
		$this->assertSame( 'auto', get_term_meta( $staff, 'labmates_layout', true ) );
	}

	public function test_move_to_alumni_and_its_undo_are_one_request_each() {
		$ada    = $this->person(
			'Ada Leaving',
			'graduate-students',
			array_merge(
				self::AGREED,
				array(
					'labmates_role'        => 'PhD student',
					'labmates_year_joined' => 2021,
				)
			)
		);
		$fields = array( 'labmates_status', 'labmates_year_left', 'labmates_now_at', 'labmates_now_at_url', 'labmates_role' );
		$before = $this->rest( 'GET', "/wp/v2/labmates_person/$ada", array( 'context' => 'edit' ) )->get_data()['meta'];
		$before = array_intersect_key( $before, array_flip( $fields ) );

		$moved = $this->rest(
			'POST',
			"/wp/v2/labmates_person/$ada",
			array(
				'meta' => array(
					'labmates_status'     => 'alumni',
					'labmates_year_left'  => 2026,
					'labmates_now_at'     => 'Assistant Professor, Somewhere',
					'labmates_now_at_url' => 'https://example.org/',
					'labmates_role'       => 'PhD 2026',
				),
			)
		);
		$this->assertSame( 200, $moved->get_status() );
		$page = $this->stored( $this->page() );
		$this->assertMatchesRegularExpression( '~data-labmates-group="alumni".*Ada Leaving.*PhD 2026.*2021–2026.*Assistant Professor, Somewhere~s', $page );

		$undo = $this->rest( 'POST', "/wp/v2/labmates_person/$ada", array( 'meta' => $before ) );
		$this->assertSame( 200, $undo->get_status() );
		$this->assertSame( $before, array_intersect_key( $undo->get_data()['meta'], $before ) );
		$this->assertStringNotContainsString( 'data-labmates-group="alumni"', $this->stored( $this->page() ) );
	}

	public function test_move_to_another_section_at_a_place_is_one_request() {
		$postdocs = array();
		foreach ( array( 'Ada', 'Bea', 'Cy' ) as $i => $name ) {
			$postdocs[] = $this->person( "$name Postdoc", 'postdoctoral-researchers', self::AGREED, array( 'menu_order' => ( $i + 1 ) * 10 ) );
		}
		$di = $this->person( 'Di Moving', 'graduate-students', self::AGREED );

		$moved = $this->rest(
			'POST',
			"/wp/v2/labmates_person/$di",
			array(
				'labmates_section' => array( $this->section( 'postdoctoral-researchers' )->term_id ),
				'menu_order'       => 15,
			)
		);
		$this->assertSame( 200, $moved->get_status() );
		labmates_used_ids( array() );
		preg_match_all( '~>(\w+) (?:Postdoc|Moving)</h~', do_blocks( '<!-- wp:labmates/roster {"sections":[' . $this->section( 'postdoctoral-researchers' )->term_id . ']} /-->' ), $m );
		$this->assertSame( array( 'Ada', 'Di', 'Bea', 'Cy' ), $m[1] );

		// Renumbering a whole section is one batch of requests to the same route.
		$batch = new WP_REST_Request( 'POST', '/batch/v1' );
		$batch->set_body_params(
			array(
				'validation' => 'require-all-validate',
				'requests'   => array_map(
					static fn( $id, $order ) => array(
						'method' => 'POST',
						'path'   => "/wp/v2/labmates_person/$id",
						'body'   => array( 'menu_order' => $order ),
					),
					array( $postdocs[2], $di ),
					array( 1, 2 )
				),
			)
		);
		$result = rest_do_request( $batch );
		$this->assertSame( 207, $result->get_status() );
		$this->assertSame( array( 200, 200 ), array_column( $result->get_data()['responses'], 'status' ) );
		$this->assertSame( 1, get_post( $postdocs[2] )->menu_order );
	}
}
