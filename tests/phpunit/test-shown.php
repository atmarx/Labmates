<?php
/**
 * Stage 2d: the drawing decides who is shown (SPEC §6.20, §9).  The fourth
 * review found people shown with no agreement on record, by doors the REST
 * refusal does not stand at.  Each test here is one of its reproductions,
 * turned around.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Who is shown.
 */
class Test_Labmates_Shown extends Labmates_TestCase {

	/**
	 * A REST request with a JSON body, as the editor sends one.
	 *
	 * @param string $method Method.
	 * @param string $path   Route.
	 * @param array  $params Body.
	 * @return WP_REST_Response
	 */
	private function send( $method, $path, $params ) {
		$request = new WP_REST_Request( $method, $path );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $params ) );
		return rest_do_request( $request );
	}

	/**
	 * The editing drawing, as the editor fetches it.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	private function editing( $attributes = array() ) {
		return $this->rendered( $attributes )->get_data()['rendered'];
	}

	/**
	 * Asserts a name is nowhere a visitor can read it: the live page, or a
	 * page's plain copy.
	 *
	 * @param string $name A person's name.
	 * @param string $why  Message.
	 */
	private function assert_not_shown( $name, $why = '' ) {
		$this->assertStringNotContainsString( $name, $this->visitor_sees(), "$why: the page" );
		$this->assertStringNotContainsString( $name, $this->stored( $this->page() ), "$why: the copy" );
	}

	/**
	 * Fourth review, 1: a save that fails after core has written the post.
	 */
	public function test_a_save_that_fails_late_does_not_show_anyone() {
		$ada  = $this->waiting( 'Ada Testperson', 'staff', array(), array( 'post_status' => 'draft' ) );
		$late = $this->send(
			'POST',
			"/wp/v2/labmates_person/$ada",
			array(
				'status'             => 'publish',
				'labmates_agreement' => array(
					'listed' => true,
					'how'    => 'email',
				),
				'meta'               => array( 'labmates_listed_ok_date' => '2020-01-01' ), // A key the server refuses.
			)
		);
		$this->assertSame( 403, $late->get_status() );
		clean_post_cache( $ada );
		$this->assertSame( 'publish', get_post_status( $ada ), 'core wrote the post before the refusal' );
		$this->assertSame( '', labmates_listing_basis( $ada ), 'and nothing was recorded' );
		$this->assert_not_shown( 'Ada Testperson', 'so they are not shown' );
		// A drag afterwards goes through, and shows nobody.
		$this->assertSame( 200, $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'menu_order' => 3 ) )->get_status() );
		$this->assert_not_shown( 'Ada Testperson', 'nor after a drag' );
	}

	/**
	 * Fourth review, 2: the same on create.
	 */
	public function test_the_same_on_create() {
		$made = $this->send(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title'              => 'Bea Notreal',
				'status'             => 'publish',
				'labmates_section'   => array( $this->section( 'staff' )->term_id ),
				'labmates_agreement' => array(
					'listed' => true,
					'how'    => 'email',
				),
				'meta'               => array( 'labmates_listed_ok_date' => '2020-01-01' ),
			)
		);
		$this->assertSame( 403, $made->get_status() );
		$found = get_posts( array( 'post_type' => 'labmates_person', 'title' => 'Bea Notreal', 'fields' => 'ids' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertCount( 1, $found, 'core made the person' );
		$this->assert_not_shown( 'Bea Notreal' );
	}

	/**
	 * Fourth review, 3, and the doors it named by reading: the dashboard's
	 * own call, a scheduled person going live, an insert by a command or
	 * another plugin; and a photo set by the dashboard's route.
	 */
	public function test_no_other_door_shows_anyone_or_their_photo() {
		$cy = $this->waiting( 'Cy Formerly', 'staff', array(), array( 'post_status' => 'draft' ) );
		wp_update_post(
			array(
				'ID'          => $cy,
				'post_status' => 'publish',
			)
		);
		$this->assert_not_shown( 'Cy Formerly', 'the dashboard\'s call' );

		$di = $this->waiting( 'Di Scheduled', 'staff', array(), array( 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + 3600 ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		wp_publish_post( $di );
		$this->assertSame( 'publish', get_post_status( $di ) );
		$this->assert_not_shown( 'Di Scheduled', 'a scheduled person going live' );

		$this->waiting( 'Ed Inserted', 'staff' );
		$this->assert_not_shown( 'Ed Inserted', 'an insert by a command or a plugin' );

		$dee   = $this->person( 'Dee Invented', 'staff' );
		$photo = $this->photo( 'A picture nobody agreed to' );
		$this->assertSame( 400, $this->send( 'POST', "/wp/v2/labmates_person/$dee", array( 'featured_media' => $photo ) )->get_status() );
		set_post_thumbnail( $dee, $photo );
		$html = $this->visitor_sees();
		$this->assertStringContainsString( 'Dee Invented', $html, 'they are shown' );
		$this->assertStringNotContainsString( 'data-labmates-photo="' . $photo . '"', $html, 'their photo is not' );
		$this->assertStringContainsString( 'aria-hidden="true">DI</span>', $html, 'their initials stand in for it' );
		$this->assertStringNotContainsString( '<img', $this->stored( $this->page() ), 'nor in the copy' );

		// Their agreement to that very picture, and it is drawn.
		update_post_meta( $dee, 'labmates_photo_ok', $photo );
		$this->assertStringContainsString( 'data-labmates-photo="' . $photo . '"', $this->visitor_sees() );
		// A new picture is not the one agreed to.
		set_post_thumbnail( $dee, $this->photo() );
		$this->assertStringNotContainsString( '<img', $this->visitor_sees() );
	}

	public function test_the_editor_marks_who_is_waiting_and_a_photo_with_no_record() {
		$ada   = $this->waiting( 'Ada Waiting', 'staff' );
		$photo = $this->photo();
		set_post_thumbnail( $ada, $photo );
		$this->person( 'Bo Hidden', 'staff', array(), array( 'post_status' => 'draft' ) );
		$this->person( 'Cy Shown', 'staff' );

		$html = $this->editing();
		$this->assertMatchesRegularExpression( '~<li [^>]*data-labmates-id="' . $ada . '" data-labmates-waiting="1">(?:(?!</li>).)*<p class="labmates-person__waiting">Waiting for their agreement</p>\n</li>~s', $html );
		$this->assertStringNotContainsString( 'data-labmates-id="' . $ada . '" data-labmates-hidden', $html, 'not "Hidden"' );
		$this->assertMatchesRegularExpression( '~<img [^>]*data-labmates-photo-waiting="1"[^>]*data-labmates-photo="' . $photo . '"~', $html );
		$this->assertMatchesRegularExpression( '~data-labmates-hidden="1">(?:(?!</li>).)*<p class="labmates-person__hidden">Hidden</p>\n</li>~s', $html );
		$this->assertSame( 1, substr_count( $html, 'data-labmates-waiting' ), 'only the person waiting' );

		foreach ( array( $this->visitor_sees(), $this->stored( $this->page() ) ) as $public ) {
			$this->assertStringNotContainsString( 'Ada Waiting', $public );
			$this->assertStringNotContainsString( 'labmates-waiting', $public );
			$this->assertStringNotContainsString( 'photo-waiting', $public );
			$this->assertStringNotContainsString( 'Waiting for', $public );
			$this->assertStringContainsString( 'Cy Shown', $public );
		}

		// Ticking it and saving puts them on the page.
		$this->assertSame(
			200,
			$this->send(
				'POST',
				"/wp/v2/labmates_person/$ada",
				array(
					'labmates_agreement' => array(
						'listed' => true,
						'how'    => 'in_person',
						'photo'  => true,
					),
				)
			)->get_status()
		);
		$this->assertStringContainsString( 'data-labmates-photo="' . $photo . '"', $this->visitor_sees() );
		$this->assertStringNotContainsString( 'data-labmates-waiting', $this->editing() );
		$this->assertStringNotContainsString( 'data-labmates-photo-waiting', $this->editing() );
	}

	/**
	 * Everything that counts who is on the page agrees with the drawing.
	 */
	public function test_every_count_of_who_is_shown_leaves_out_who_is_waiting() {
		// A section whose only member is waiting is empty to a visitor, so the
		// first section a visitor sees is featured, as it is in the editor.
		$this->waiting( 'Ada Waiting', 'principal-investigator' );
		$this->person( 'Bea Shown', 'graduate-students' );
		$this->waiting( 'Cy Nosection', 'staff', array(), array( 'tax_input' => array() ) );
		$this->waiting( 'Ed Gone', 'staff', array( 'labmates_status' => 'alumni' ) );
		$html = $this->visitor_sees();
		$this->assertStringNotContainsString( 'Principal Investigator', $html );
		$this->assertStringNotContainsString( 'Members', $html, 'Members has only someone waiting' );
		$this->assertStringNotContainsString( 'Alumni', $html, 'and so has Alumni' );
		$this->assertStringContainsString( 'is-layout-feature', $html );
		$editing = $this->editing();
		$this->assertMatchesRegularExpression( '~data-labmates-group="graduate-students"[^>]*>\n<h2[^>]*>Graduate Students</h2>\n<ul class="labmates-people is-layout-feature"~', $editing, 'the editor lays it out the same' );

		// Chosen people: only those shown.
		$ids  = array_map( static fn( $name ) => get_posts( array( 'post_type' => 'labmates_person', 'title' => $name, 'fields' => 'ids' ) )[0], array( 'Ada Waiting', 'Bea Shown' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$html = $this->visitor_sees( '<!-- wp:labmates/roster {"people":[' . implode( ',', $ids ) . ']} /-->' );
		$this->assertStringContainsString( 'Bea Shown', $html );
		$this->assertStringNotContainsString( 'Ada Waiting', $html );

		// A roster of only people waiting is no roster, and has no removal line.
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$only = '<!-- wp:labmates/roster {"people":[' . $ids[0] . '],"removalPage":' . $page . '} /-->';
		$this->assertSame( '', $this->visitor_sees( $only ) );
		$read = labmates_read_copy( $this->stored( $this->page( $only ) ) );
		$this->assertSame( array(), $read['people'] );

		// The copy, read back, holds who a visitor sees and nobody else.
		$read = labmates_read_copy( $this->stored( $this->page() ) );
		$this->assertTrue( $read['complete'] );
		$this->assertSame( array( 'bea-shown' ), array_column( $read['people'], 'slug' ) );
	}

	/**
	 * The second kind of record (SPEC §9): written by one server function,
	 * never by a request; it shows them and their photo, and says so.
	 */
	public function test_already_listed_is_its_own_record_written_only_by_the_server() {
		$ada   = $this->waiting( 'Ada Carried', 'staff' );
		$photo = $this->photo();
		set_post_thumbnail( $ada, $photo );

		// Never through REST: not as "how", not through meta.
		$this->assertSame( 400, $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'status' => 'draft', 'labmates_agreement' => array( 'listed' => true, 'how' => 'carried' ) ) )->get_status() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$hidden = $this->waiting( 'Bo Hidden', 'staff', array(), array( 'post_status' => 'draft' ) );
		foreach ( array( 'labmates_listed_ok_how', 'labmates_photo_ok_how' ) as $key ) {
			$this->assertSame( 403, $this->send( 'POST', "/wp/v2/labmates_person/$hidden", array( 'meta' => array( $key => 'carried' ) ) )->get_status(), $key );
			$this->assertFalse( current_user_can( 'edit_post_meta', $ada, $key ), "$key: nor the custom-fields box" );
		}
		$this->assertSame( '', labmates_listing_basis( $hidden ) );
		$this->assertSame( '', labmates_listing_basis( $ada ) );

		// Only from a source on the list, naming an entry there: rule 7, which
		// team and which place in it, each a whole number above 0.
		$this->assertFalse( labmates_record_already_listed( $ada, 'somewhere-else', array( 12, 3 ), $photo ) );
		foreach ( array(
			42,
			0,
			array(),
			array( 12 ),
			array( 12, 0 ),
			array( 0, 3 ),
			array( 12, '3' ),
			'12:3',
			array( 12, 3, 4 ),
			array(
				'a' => 12,
				'b' => 3,
			),
		) as $entry ) {
			$this->assertFalse( labmates_record_already_listed( $ada, 'team-members', $entry, $photo ), wp_json_encode( $entry ) );
		}
		$this->assertSame( '', labmates_listing_basis( $ada ) );
		$this->assertTrue( labmates_record_already_listed( $ada, 'team-members', array( 12, 3 ), $photo ) );
		$this->assertSame( 'carried', labmates_listing_basis( $ada ) );
		$this->assertSame( get_current_user_id(), (int) get_post_meta( $ada, 'labmates_listed_ok_by', true ), 'who' );
		$this->assertEqualsWithDelta( time(), strtotime( get_post_meta( $ada, 'labmates_listed_ok_date', true ) ), 60, 'when' );
		$html = $this->visitor_sees();
		$this->assertStringContainsString( 'Ada Carried', $html );
		$this->assertStringContainsString( 'data-labmates-photo="' . $photo . '"', $html );
		$this->assertStringNotContainsString( 'data-labmates-waiting', $this->editing() );

		$said = $this->rest( 'GET', "/wp/v2/labmates_person/$ada", array( 'context' => 'edit' ) )->get_data()['labmates_agreement'];
		$this->assertFalse( $said['listed'], 'it is not an agreement' );
		$this->assertSame( array( 'source' => 'team-members', 'entry' => array( 12, 3 ) ), $said['carried_from'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		// Neither a move nor an undo writes it, renews it, or counts as the next change.
		$stamped = get_post_meta( $ada, 'labmates_listed_ok_date', true );
		$this->assertSame( 200, $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'menu_order' => 5 ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/labmates_person/$ada" )->get_status() );
		$this->assertSame( 200, $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'status' => 'publish' ) )->get_status() );
		$this->assertSame( 'carried', labmates_listing_basis( $ada ) );
		$this->assertSame( $stamped, get_post_meta( $ada, 'labmates_listed_ok_date', true ) );
		foreach ( array( 'labmates_listed_ok_source', 'labmates_listed_ok_entry' ) as $key ) {
			$this->assertSame( 403, $this->send( 'POST', "/wp/v2/labmates_person/$hidden", array( 'meta' => array( $key => 'labmates_listed_ok_source' === $key ? 'team-members' : '9:1' ) ) )->get_status(), $key );
			$this->assertFalse( current_user_can( 'edit_post_meta', $ada, $key ) );
		}
		// The record names its photo: a new photo is not drawn until ticked.
		$other = $this->photo();
		$this->assertSame( 'labmates_photo_agreement_required', $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'featured_media' => $other, 'labmates_agreement' => array( 'listed' => true, 'how' => 'email' ) ) )->get_data()['code'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		set_post_thumbnail( $ada, $other ); // By another door.
		$this->assertStringNotContainsString( 'data-labmates-photo="' . $other . '"', $this->visitor_sees() );
		$this->assertStringContainsString( 'Ada Carried', $this->visitor_sees() );
		set_post_thumbnail( $ada, $photo );
		$this->assertTrue( $said['carried'] );
		$this->assertFalse( $said['photo'] );
		$this->assertTrue( $said['photo_carried'] );

		// A change asks for both ticks; then they are agreements.
		$this->assertSame( 'labmates_listing_agreement_required', $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'title' => 'Ada Changed' ) )->get_data()['code'] );
		$this->assertSame( 'labmates_photo_agreement_required', $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'title' => 'Ada Changed', 'labmates_agreement' => array( 'listed' => true, 'how' => 'email' ) ) )->get_data()['code'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$ok = $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'title' => 'Ada Changed', 'labmates_agreement' => array( 'listed' => true, 'how' => 'email', 'photo' => true ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame( array( true, false, true, false ), array( $ok->get_data()['labmates_agreement']['listed'], $ok->get_data()['labmates_agreement']['carried'], $ok->get_data()['labmates_agreement']['photo'], $ok->get_data()['labmates_agreement']['photo_carried'] ) );

		// It never replaces an agreement, and is only for people.
		$this->assertFalse( labmates_record_already_listed( $ada, 'team-members', array( 12, 3 ) ) );
		$this->assertFalse( metadata_exists( 'post', $ada, 'labmates_listed_ok_source' ), 'the tick replaced it' );
		$this->assertSame( 'agreed', labmates_listing_basis( $ada ) );
		$this->assertFalse( labmates_record_already_listed( $this->page(), 'team-members', array( 1, 1 ) ) );
		// A photo that is not theirs now is not recorded.
		$bea = $this->waiting( 'Bea Carried', 'staff' );
		labmates_record_already_listed( $bea, 'team-members', array( 2, 1 ), $this->photo() );
		$this->assertFalse( metadata_exists( 'post', $bea, 'labmates_photo_ok' ) );
	}

	/**
	 * Unticking someone in the bin is not refused (they are not shown), and
	 * Undo then brings back no one: the drawing decides.
	 */
	public function test_unticked_in_the_bin_then_undone_is_not_shown() {
		$ada = $this->person( 'Ada Binned', 'staff' );
		$this->assertStringContainsString( 'Ada Binned', $this->visitor_sees() );
		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/labmates_person/$ada" )->get_status() );
		$this->assertSame( 200, $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'labmates_agreement' => array( 'listed' => false ) ) )->get_status() );
		$this->assertSame( 200, $this->send( 'POST', "/wp/v2/labmates_person/$ada", array( 'status' => 'publish' ) )->get_status() );
		$this->assertSame( 'publish', get_post_status( $ada ) );
		$this->assert_not_shown( 'Ada Binned', 'unticked, then undone' );
	}

	/**
	 * Deleting a section in the dashboard's own screen is not refused, as it
	 * is over REST: its people fall under "Members" and stay shown.  Nobody
	 * is lost and nobody is hidden.
	 */
	public function test_a_section_deleted_in_the_dashboard_leaves_its_people_shown_as_members() {
		$term = wp_insert_term( 'Visiting Scholars', 'labmates_section' );
		$ada  = $this->person( 'Ada Visitor', 'staff' );
		wp_set_object_terms( $ada, array( $term['term_id'] ), 'labmates_section' );
		$this->assertStringContainsString( 'Visiting Scholars', $this->visitor_sees() );

		$this->assertTrue( wp_delete_term( $term['term_id'], 'labmates_section' ) ); // What the term screen calls.
		clean_post_cache( $ada );
		$this->assertSame( 'publish', get_post_status( $ada ) );
		$html = $this->visitor_sees();
		$this->assertStringNotContainsString( 'Visiting Scholars', $html );
		$this->assertMatchesRegularExpression( '~data-labmates-group="">\n<h2[^>]*>Members</h2>\n<ul[^>]*>\n<li[^>]*data-labmates-person="ada-visitor"~', $html );
		$this->assertStringContainsString( 'Ada Visitor', $this->stored( $this->page() ) );
	}
}
