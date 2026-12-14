<?php
/**
 * The agreement (SPEC §9, design §2), the photo's truth for the form, and
 * how a picture becomes a new person's (SPEC §6.18, §6.22).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Agreement tests.
 */
class Test_Labmates_Agreement extends Labmates_TestCase {

	/**
	 * A person's agreement as the form reads it.
	 *
	 * @param int $id Person.
	 * @return array
	 */
	private function agreement( $id ) {
		return $this->rest( 'GET', "/wp/v2/labmates_person/$id", array( 'context' => 'edit' ) )->get_data()['labmates_agreement'];
	}

	/**
	 * Asserts a refusal by its code, and that the person is as they were.
	 *
	 * @param string           $code     Error code.
	 * @param WP_REST_Response $response Response.
	 */
	private function assert_refused( $code, $response ) {
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
	}

	public function test_nobody_is_shown_without_agreeing_and_a_hidden_person_needs_none() {
		$count  = static fn() => count( get_posts( array( 'post_type' => 'labmates_person', 'post_status' => 'any', 'posts_per_page' => -1 ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$before = $count();
		$this->assert_refused( 'labmates_listing_agreement_required', $this->rest( 'POST', '/wp/v2/labmates_person', array( 'title' => 'Ada', 'status' => 'publish' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( $before, $count(), 'nothing written' );
		$this->assert_refused(
			'labmates_agreement_how_required',
			$this->rest( 'POST', '/wp/v2/labmates_person', array( 'title' => 'Ada', 'status' => 'publish', 'labmates_agreement' => array( 'listed' => true ) ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		);
		$this->assertSame( 400, $this->rest( 'POST', '/wp/v2/labmates_person', array( 'title' => 'Ada', 'labmates_agreement' => array( 'listed' => true, 'how' => 'by pigeon' ) ) )->get_status() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing

		$hidden = $this->rest( 'POST', '/wp/v2/labmates_person', array( 'title' => 'Ada', 'status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 201, $hidden->get_status() );
		$this->assertFalse( $hidden->get_data()['labmates_agreement']['listed'] );

		$shown = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title'              => 'Bea',
				'status'             => 'publish',
				'labmates_agreement' => array(
					'listed'    => true,
					'how'       => 'in_person',
					'listed_on' => '1999-01-01',
					'listed_by' => 'Somebody Else',
				),
			)
		);
		$this->assertSame( 201, $shown->get_status() );
		$said = $shown->get_data()['labmates_agreement'];
		$this->assertTrue( $said['listed'] );
		$this->assertSame( 'in_person', $said['how'] );
		$this->assertSame( wp_get_current_user()->display_name, $said['listed_by'], 'the server stamps who' );
		$this->assertEqualsWithDelta( time(), strtotime( $said['listed_on'] ), 60, 'and when' );
		$this->assertSame( get_current_user_id(), (int) get_post_meta( $shown->get_data()['id'], 'labmates_listed_ok_by', true ) );
	}

	public function test_a_photo_needs_its_own_agreement_and_a_new_photo_asks_again() {
		$photo = $this->photo();
		$base  = array(
			'title'              => 'Ada',
			'status'             => 'publish',
			'featured_media'     => $photo,
			'labmates_agreement' => array(
				'listed' => true,
				'how'    => 'writing',
			),
		);
		$this->assert_refused( 'labmates_photo_agreement_required', $this->rest( 'POST', '/wp/v2/labmates_person', $base ) );

		$base['labmates_agreement']['photo'] = true;
		$made                                = $this->rest( 'POST', '/wp/v2/labmates_person', $base );
		$this->assertSame( 201, $made->get_status() );
		$id = $made->get_data()['id'];
		$this->assertTrue( $made->get_data()['labmates_agreement']['photo'] );
		$this->assertSame( wp_get_current_user()->display_name, $made->get_data()['labmates_agreement']['photo_by'] );

		// The name changes: no need to tick again.
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'title' => 'Ada Renamed' ) )->get_status() );
		// Another photo: it asks again.
		$this->assert_refused( 'labmates_photo_agreement_required', $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'featured_media' => $this->photo() ) ) );
		$this->assertSame( $photo, (int) get_post_thumbnail_id( $id ), 'nothing changed' );
		// No photo: nothing to agree to.
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'featured_media' => 0 ) )->get_status() );
		$this->assertFalse( $this->agreement( $id )['photo'] );
	}

	/**
	 * Stage 2d: "already listed" is a record of its own (SPEC §9).  It shows
	 * them, says truthfully that nobody recorded an agreement, and the next
	 * change to what is said about them asks for the tick.  Before 2d this
	 * was any published person with no agreement; now that person is not
	 * shown at all (test-shown.php).
	 */
	public function test_someone_already_listed_stays_shown_until_next_saved() {
		$id = $this->waiting( 'Ada Imported', 'staff' );
		$this->assertTrue( labmates_record_already_listed( $id, 'team-members', array( 7, 1 ) ) );
		labmates_redraw_copies();
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertStringContainsString( 'Ada Imported', $this->visitor_sees() );
		$this->assertFalse( $this->agreement( $id )['listed'] );
		$this->assertTrue( $this->agreement( $id )['carried'] );

		$this->assert_refused( 'labmates_listing_agreement_required', $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'title' => 'Ada Changed' ) ) );
		$this->assertSame( 'publish', get_post_status( $id ), 'still shown' );
		$this->assertSame( 'Ada Imported', get_the_title( $id ) );

		// Moving them is not saying anything new about them: order and section go through.
		$moved = $this->rest(
			'POST',
			"/wp/v2/labmates_person/$id",
			array(
				'menu_order'       => 7,
				'labmates_section' => array( $this->section( 'graduate-students' )->term_id ),
			)
		);
		$this->assertSame( 200, $moved->get_status() );
		$this->assertSame( 7, (int) get_post_field( 'menu_order', $id ) );
		$this->assertFalse( $this->agreement( $id )['listed'], 'a move records no agreement' );
		$this->assertTrue( $this->agreement( $id )['carried'], 'and keeps the record they had' );
		// But a move cannot carry anything else in with it, and cannot show someone hidden.
		$this->assert_refused(
			'labmates_listing_agreement_required',
			$this->rest(
				'POST',
				"/wp/v2/labmates_person/$id",
				array(
					'menu_order' => 8,
					'meta'       => array( 'labmates_role' => 'Smuggled' ),
				)
			)
		);
		$hidden = $this->waiting( 'Bo Hidden', 'staff', array(), array( 'post_status' => 'draft' ) );
		$this->assert_refused(
			'labmates_listing_agreement_required',
			$this->rest(
				'POST',
				"/wp/v2/labmates_person/$hidden",
				array(
					'menu_order' => 1,
					'status'     => 'publish',
				)
			)
		);

		$ok = $this->rest(
			'POST',
			"/wp/v2/labmates_person/$id",
			array(
				'title'              => 'Ada Changed',
				'labmates_agreement' => array(
					'listed' => true,
					'how'    => 'email',
				),
			)
		);
		$this->assertSame( 200, $ok->get_status() );
		$this->assertTrue( $this->agreement( $id )['listed'] );
		$this->assertFalse( $this->agreement( $id )['carried'], 'the tick replaces the record' );
	}

	/**
	 * Stage 2d: the person has no record (waiting() where the helper used to
	 * make everyone so), and coming back from the bin does not show them.
	 */
	public function test_undoing_a_removal_puts_someone_back_as_they_were_and_no_more() {
		$id = $this->waiting( 'Ada Imported', 'staff' );
		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/labmates_person/$id" )->get_status() );
		$this->assertSame( 'publish', get_post_meta( $id, '_wp_trash_meta_status', true ), 'core records what they were' );

		// Not with anything else carried in: a role, a title, or the order.
		foreach ( array( array( 'meta' => array( 'labmates_role' => 'Smuggled' ) ), array( 'title' => 'Ada Changed' ), array( 'menu_order' => 3 ) ) as $extra ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$this->assert_refused( 'labmates_listing_agreement_required', $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'status' => 'publish' ) + $extra ) );
			$this->assertSame( 'trash', get_post_status( $id ), 'still in the bin' );
		}

		// The status they had, alone, is not saying anything new about them.
		$back = $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'status' => 'publish' ) );
		$this->assertSame( 200, $back->get_status() );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'Ada Imported', get_the_title( $id ) );
		$this->assertFalse( $this->agreement( $id )['listed'], 'and records no agreement' );
		$this->assertStringNotContainsString( 'Ada Imported', $this->visitor_sees(), 'so they are back, and not shown' );

		// Someone hidden when removed cannot be brought back shown this way.
		$hidden = $this->waiting( 'Bo Hidden', 'staff', array(), array( 'post_status' => 'draft' ) );
		$this->rest( 'DELETE', "/wp/v2/labmates_person/$hidden" );
		$this->assertSame( 'draft', get_post_meta( $hidden, '_wp_trash_meta_status', true ) );
		$this->assert_refused( 'labmates_listing_agreement_required', $this->rest( 'POST', "/wp/v2/labmates_person/$hidden", array( 'status' => 'publish' ) ) );
		$this->assertSame( 'trash', get_post_status( $hidden ) );
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/labmates_person/$hidden", array( 'status' => 'draft' ) )->get_status() );
		$this->assertSame( 'draft', get_post_status( $hidden ) );

		// And it is for someone in the bin only: a shown person's bare status save still asks.
		$this->assert_refused( 'labmates_listing_agreement_required', $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'status' => 'publish' ) ) );
	}

	public function test_unticking_goes_with_hiding() {
		$id = $this->person( 'Ada Testperson', 'staff', self::AGREED );
		update_post_meta( $id, 'labmates_listed_ok_by', 1 );
		$this->assert_refused( 'labmates_listing_agreement_required', $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'labmates_agreement' => array( 'listed' => false ) ) ) );
		$this->assertTrue( (bool) get_post_meta( $id, 'labmates_listed_ok', true ) );

		$hidden = $this->rest(
			'POST',
			"/wp/v2/labmates_person/$id",
			array(
				'status'             => 'draft',
				'labmates_agreement' => array( 'listed' => false ),
			)
		);
		$this->assertSame( 200, $hidden->get_status() );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertSame(
			array(
				'listed'    => false,
				'how'       => '',
				'carried'   => false,
				'listed_on' => '',
				'listed_by' => '',
			),
			array_slice( $hidden->get_data()['labmates_agreement'], 0, 5 )
		);
		$this->assertFalse( metadata_exists( 'post', $id, 'labmates_listed_ok_by' ), 'the stamps go with it' );
	}

	public function test_only_a_manager_may_record_an_agreement_and_never_through_meta() {
		$id = $this->waiting( 'Ada Testperson', 'staff', array(), array( 'post_status' => 'draft' ) );
		foreach ( array( 'labmates_listed_ok' => true, 'labmates_listed_ok_how' => 'email', 'labmates_photo_ok' => 5, 'labmates_photo_ok_by' => 1, 'labmates_photo_ok_date' => 'x', 'labmates_photo_ok_how' => 'carried' ) as $key => $value ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$this->assertSame( 403, $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'meta' => array( $key => $value ) ) )->get_status(), $key );
		}
		foreach ( array( 'author', 'contributor' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$response = $this->rest( 'POST', "/wp/v2/labmates_person/$id", array( 'labmates_agreement' => array( 'listed' => true, 'how' => 'email' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$this->assertSame( 403, $response->get_status(), $role );
		}
		$this->assertFalse( metadata_exists( 'post', $id, 'labmates_listed_ok' ) );
	}

	public function test_the_form_is_told_the_truth_about_the_photo_in_edit_context_only() {
		$own_id = $this->person( 'Ada Own', 'staff', self::AGREED );
		$own    = $this->own_photo( $own_id );
		set_post_thumbnail( $own_id, $own );
		$truth = $this->rest( 'GET', "/wp/v2/labmates_person/$own_id", array( 'context' => 'edit' ) )->get_data()['labmates_photo'];
		$this->assertSame(
			array(
				'own'       => true,
				'checked'   => true,
				'reason'    => '',
				'on_delete' => array(
					'deleted' => true,
					'reason'  => '',
					'used_by' => array(),
					'others'  => 0,
				),
			),
			$truth
		);
		$this->assertArrayNotHasKey( 'labmates_photo', $this->rest( 'GET', "/wp/v2/labmates_person/$own_id" )->get_data(), 'not in view context' );
		$this->assertArrayNotHasKey( 'labmates_agreement', $this->rest( 'GET', "/wp/v2/labmates_person/$own_id" )->get_data() );

		$about = $this->page( '<!-- wp:image {"id":' . $own . '} --><figure class="wp-block-image"><img src="x.jpg" class="wp-image-' . $own . '"/></figure><!-- /wp:image -->' );
		wp_update_post(
			array(
				'ID'         => $about,
				'post_title' => 'About the lab',
			)
		);
		$truth = $this->rest( 'GET', "/wp/v2/labmates_person/$own_id", array( 'context' => 'edit' ) )->get_data()['labmates_photo'];
		$this->assertSame( 'in_use', $truth['on_delete']['reason'] );
		$this->assertSame( 'About the lab', $truth['on_delete']['used_by'][0]['title'] );

		$library_id = $this->person( 'Bea Library', 'staff', self::AGREED );
		set_post_thumbnail( $library_id, $this->photo() );
		$truth = $this->rest( 'GET', "/wp/v2/labmates_person/$library_id", array( 'context' => 'edit' ) )->get_data()['labmates_photo'];
		$this->assertFalse( $truth['own'] );
		$this->assertFalse( $truth['checked'] );
		$this->assertSame( 'not_own', $truth['reason'] );
		$this->assertSame( 'not_own', $truth['on_delete']['reason'] );
		$this->assertFalse( $truth['on_delete']['deleted'] );
	}

	/**
	 * An upload made from the form, before the person exists: no parent,
	 * by the current user, just now.
	 *
	 * @return int
	 */
	private function library_upload() {
		return self::factory()->attachment->create_upload_object( $this->gps_jpeg( 600, 750 ), 0 );
	}

	/**
	 * Saves a new, hidden person with this photo, as the form saves someone
	 * who has no picture of their own.
	 *
	 * @param int $photo Featured image.
	 * @return int The person.
	 */
	private function with_library_photo( $photo ) {
		$response = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title'          => 'Ada Chosen',
				'featured_media' => $photo,
			)
		);
		$this->assertSame( 201, $response->get_status() );
		return $response->get_data()['id'];
	}

	/**
	 * Stage 2e, rewritten from the claim: a new person is saved, unfinished,
	 * before their picture is uploaded; the upload is theirs and cleaned as
	 * it arrives, and the save that finishes them keeps it so.
	 */
	public function test_an_upload_for_a_new_person_is_theirs_and_cleaned() {
		$made = $this->rest( 'POST', '/wp/v2/labmates_person', array( 'labmates_unfinished' => true ) );
		$this->assertSame( 201, $made->get_status() );
		$id    = $made->get_data()['id'];
		$photo = $this->upload( $id, $this->gps_jpeg( 600, 750 ) )->get_data()['id'];
		$this->assertSame( $id, wp_get_post_parent_id( $photo ) );
		$this->assertFalse( $this->has_location( wp_get_original_image_path( $photo ) ), 'cleaned before it is chosen' );
		$saved = $this->rest(
			'POST',
			"/wp/v2/labmates_person/$id",
			array(
				'title'          => 'Ada Uploaded',
				'status'         => 'draft',
				'featured_media' => $photo,
			)
		);
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertTrue( $this->rest( 'GET', "/wp/v2/labmates_person/$id", array( 'context' => 'edit' ) )->get_data()['labmates_photo']['own'] );
	}

	/**
	 * Rewritten from the claim: nothing but an upload made for the person
	 * makes a picture theirs.  A picture chosen from the library, however
	 * new, stays a library picture, byte for byte, and the claim is gone.
	 */
	public function test_a_library_picture_never_becomes_theirs() {
		$editor = get_current_user_id();
		$cases  = array(
			'has a parent'      => fn() => self::factory()->attachment->create_upload_object( $this->gps_jpeg( 600, 750 ), self::factory()->post->create() ),
			'uploaded just now' => fn() => $this->library_upload(),
			'in use elsewhere'  => function () {
				$id = $this->library_upload();
				$this->page( '<!-- wp:image --><figure><img class="wp-image-' . $id . '" src="x.jpg"/></figure><!-- /wp:image -->' );
				return $id;
			},
		);
		foreach ( $cases as $case => $make ) {
			wp_set_current_user( $editor );
			$photo  = $make();
			$before = get_post( $photo )->post_parent;
			$hash   = md5_file( get_attached_file( $photo ) );
			$id     = $this->with_library_photo( $photo );
			$this->assertSame( $before, get_post( $photo )->post_parent, $case );
			$this->assertSame( $hash, md5_file( get_attached_file( $photo ) ), "$case: the file is untouched" );
			$this->assertSame( 'not_own', labmates_photo_removal( $id )['reason'], "$case: not deleted with them" );
		}
		$photo   = $this->library_upload();
		$claimed = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title'          => 'Ada Claimed',
				'featured_media' => $photo,
				'labmates_photo' => array( 'claim' => $photo ),
			)
		);
		$this->assertSame( 400, $claimed->get_status(), 'there is no claim to send' );
		$this->assertFalse( function_exists( 'labmates_claim_photo' ) );
	}

	/**
	 * Third review, 2, rewritten from the claim: an Author may upload, but
	 * may neither start a person nor upload for one someone else started.
	 */
	public function test_an_author_can_neither_start_a_person_nor_upload_for_one() {
		$id = $this->rest( 'POST', '/wp/v2/labmates_person', array( 'labmates_unfinished' => true ) )->get_data()['id'];
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( 403, $this->rest( 'POST', '/wp/v2/labmates_person', array( 'labmates_unfinished' => true ) )->get_status() );
		$this->assertSame( 403, $this->upload( $id )->get_status() );
		$this->assertSame( array(), get_children( array( 'post_parent' => $id ) ) );
	}

	/**
	 * Third review, 2, by core's media route: an Author cannot make their
	 * own picture one uploaded for a person they cannot edit.
	 */
	public function test_only_who_may_edit_a_person_may_attach_a_picture_to_them() {
		$ada = $this->person( 'Ada Testperson', 'staff' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$photo = $this->library_upload();
		$this->assertSame( 403, $this->rest( 'POST', "/wp/v2/media/$photo", array( 'post' => $ada ) )->get_status() );
		clean_post_cache( $photo );
		$this->assertFalse( labmates_photo_is_owned_by( $photo, $ada ) );
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/media/$photo", array( 'alt_text' => 'Still theirs to edit' ) )->get_status() );
	}
}
