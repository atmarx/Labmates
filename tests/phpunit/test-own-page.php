<?php
/**
 * Stage 3a: a person's own page (design/own-page.md §1–§3, §6).  Who has
 * one, its address, and every door WordPress opens to it, each asked for
 * four people: one with a page, one shown with no page, one waiting
 * (published, no record) and one hidden; the last three with the switch on.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The page.
 */
class Test_Labmates_Own_Page extends Labmates_TestCase {

	/**
	 * The four people, by what they are.
	 *
	 * @var array<string,int>
	 */
	private $people;

	/**
	 * Pretty addresses, and the four people.
	 */
	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		labmates_register_model(); // Its rules are added only with pretty addresses on.
		flush_rewrite_rules( false );
		$on           = array( 'labmates_own_page' => true );
		$this->people = array(
			'page'    => $this->person( 'Ada Pagehaver', 'staff', $on + array( 'labmates_role' => 'Lab manager' ) ),
			'no_page' => $this->person( 'Bo Nopage', 'staff' ),
			'waiting' => $this->waiting( 'Cy Waiting', 'staff', $on ),
			'hidden'  => $this->person( 'Di Hidden', 'staff', $on, array( 'post_status' => 'draft' ) ),
		);
	}

	/**
	 * Undoes the pretty addresses.
	 */
	public function tear_down() {
		$this->set_permalink_structure( '' );
		parent::tear_down();
	}

	/**
	 * Whether the site's main query, as a visitor gets it at this address,
	 * hands back this person.
	 *
	 * @param string $url    Address.
	 * @param int    $person The person.
	 * @return bool
	 */
	private function answers( $url, $person ) {
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		$this->go_to( $url );
		wp_set_current_user( $user );
		return in_array( $person, array_map( 'intval', wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) ), true );
	}

	/**
	 * Asserts a door answers for the person with a page, and for nobody else.
	 *
	 * @param callable $url  ( id ) => the door's address for that person.
	 * @param string   $door Its name.
	 */
	private function assert_door( $url, $door ) {
		foreach ( $this->people as $who => $id ) {
			$this->assertSame( 'page' === $who, $this->answers( $url( $id ), $id ), "$door, $who" );
		}
	}

	/**
	 * Asserts a door answers for none of the four.
	 *
	 * @param callable $url  ( id ) => the door's address for that person.
	 * @param string   $door Its name.
	 */
	private function assert_door_shut( $url, $door ) {
		foreach ( $this->people as $who => $id ) {
			$this->assertFalse( $this->answers( $url( $id ), $id ), "$door, $who" );
		}
	}

	/**
	 * A slug for a person: a hidden one has none until shown, so made here.
	 *
	 * @param int $id The person.
	 * @return string
	 */
	private function slug( $id ) {
		$post = get_post( $id );
		return '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title );
	}


	public function test_only_someone_switched_on_shown_and_agreed_has_a_page() {
		$this->assertSame( array( 'page' ), array_keys( array_filter( array_map( 'labmates_has_page', $this->people ) ) ) );
		$carried = $this->waiting( 'Ed Carried', 'staff', array( 'labmates_own_page' => true ) );
		labmates_record_already_listed( $carried, 'team-members', array( 4, 1 ) );
		$this->assertTrue( labmates_may_show( $carried ), 'carried is shown' );
		$this->assertFalse( labmates_has_page( $carried ), 'but a carried record is not enough for a page' );
	}


	public function test_the_switch_is_refused_unless_they_agreed() {
		$waiting = $this->people['waiting'];
		delete_post_meta( $waiting, 'labmates_own_page' );
		$refused = $this->rest( 'POST', "/wp/v2/labmates_person/$waiting", array( 'meta' => array( 'labmates_own_page' => true ) ) );
		$this->assertSame( 'labmates_own_page_agreement_required', $refused->get_data()['code'] );
		$this->assertSame( 'They need to have agreed to be listed first.', $refused->get_data()['message'] );
		$this->assertEmpty( get_post_meta( $waiting, 'labmates_own_page', true ), 'nothing written' );

		$ticked = $this->rest(
			'POST',
			"/wp/v2/labmates_person/$waiting",
			array(
				'meta'               => array( 'labmates_own_page' => true ),
				'labmates_agreement' => array(
					'listed' => true,
					'how'    => 'in_person',
				),
			)
		);
		$this->assertSame( 200, $ticked->get_status(), 'ticked in the same save' );
		$this->assertTrue( labmates_has_page( $waiting ) );
	}

	public function test_a_carried_record_cannot_have_the_switch_turned_on() {
		$carried = $this->waiting( 'Ed Carried', 'staff' );
		labmates_record_already_listed( $carried, 'team-members', array( 4, 1 ) );
		$refused = $this->rest( 'POST', "/wp/v2/labmates_person/$carried", array( 'meta' => array( 'labmates_own_page' => true ) ) );
		$this->assertSame( 400, $refused->get_status() );
		$this->assertContains( $refused->get_data()['code'], array( 'labmates_own_page_agreement_required', 'labmates_listing_agreement_required' ) );
		$this->assertEmpty( get_post_meta( $carried, 'labmates_own_page', true ) );
		// Hidden, the listing rule asks nothing; the page's rule still does.
		$hidden = $this->rest(
			'POST',
			"/wp/v2/labmates_person/$carried",
			array(
				'status' => 'draft',
				'meta'   => array( 'labmates_own_page' => true ),
			)
		);
		$this->assertSame( 'labmates_own_page_agreement_required', $hidden->get_data()['code'] );
	}

	public function test_a_new_person_needs_the_agreement_for_a_page() {
		$refused = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title'  => 'Fay New',
				'status' => 'draft',
				'meta'   => array( 'labmates_own_page' => true ),
			)
		);
		$this->assertSame( 'labmates_own_page_agreement_required', $refused->get_data()['code'] );
	}

	public function test_the_custom_fields_box_cannot_turn_it_on() {
		$this->assertTrue( is_protected_meta( 'labmates_own_page', 'post' ) );
	}

	public function test_unticking_the_agreement_closes_the_page() {
		$ada = $this->people['page'];
		$url = get_permalink( $ada );
		$this->assertTrue( $this->answers( $url, $ada ) );
		$this->rest(
			'POST',
			"/wp/v2/labmates_person/$ada",
			array(
				'status'             => 'draft',
				'labmates_agreement' => array( 'listed' => false ),
			)
		);
		$this->rest( 'POST', "/wp/v2/labmates_person/$ada", array( 'status' => 'publish' ) ); // Refused: still waiting.
		$this->assertTrue( (bool) get_post_meta( $ada, 'labmates_own_page', true ), 'the switch stays' );
		$this->assertFalse( labmates_has_page( $ada ) );
		$this->assertFalse( $this->answers( $url, $ada ), 'the address stops answering' );
		wp_publish_post( $ada ); // Published by another door: shown is still not enough.
		$this->assertFalse( $this->answers( $url, $ada ) );
	}

	public function test_nothing_turns_it_on_as_a_side_effect() {
		$bo = $this->people['no_page'];
		$this->rest(
			'POST',
			"/wp/v2/labmates_person/$bo",
			array(
				'content' => '<p>A long biography.</p>',
				'excerpt' => 'Short.',
			)
		);
		$this->assertFalse( labmates_has_page( $bo ) );
	}


	public function test_the_address_is_people_and_a_filter_changes_it() {
		$ada = $this->people['page'];
		$this->assertSame( home_url( '/people/ada-pagehaver/' ), get_permalink( $ada ) );
		add_filter( 'labmates_page_base', static fn() => 'team' );
		$this->assertSame( 'team', labmates_page_base() );
		labmates_register_model();
		flush_rewrite_rules( false );
		$this->assertSame( home_url( '/team/ada-pagehaver/' ), get_permalink( $ada ) );
		$this->assertTrue( $this->answers( home_url( '/team/ada-pagehaver/' ), $ada ) );
	}

	public function test_a_page_called_people_and_its_children_keep_their_addresses() {
		$people = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'People',
				'post_name'  => 'people',
			)
		);
		$child  = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Alumni',
				'post_name'   => 'alumni',
				'post_parent' => $people,
			)
		);
		$this->go_to( home_url( '/people/' ) );
		$this->assertSame( $people, get_queried_object_id(), '/people/ is the page' );
		$this->go_to( home_url( '/people/alumni/' ) );
		$this->assertTrue( is_page() );
		$this->assertSame( $child, get_queried_object_id(), '/people/alumni/ is the child page' );
		$this->assertTrue( $this->answers( get_permalink( $this->people['page'] ), $this->people['page'] ), 'and people still have theirs' );
	}

	public function test_rules_are_flushed_when_the_version_changes_and_not_otherwise() {
		update_option( 'labmates_rewrite', LABMATES_VERSION . '|people' );
		$flushes = 0;
		add_action(
			'generate_rewrite_rules',
			static function () use ( &$flushes ) {
				++$flushes;
			}
		);
		labmates_flush_if_changed();
		labmates_flush_if_changed();
		$this->assertSame( 0, $flushes, 'not on every load' );
		update_option( 'labmates_rewrite', '0.0.0|people' );
		labmates_flush_if_changed();
		labmates_flush_if_changed();
		$this->assertSame( 1, $flushes, 'once for a new version' );
	}


	public function test_door_the_pretty_address() {
		$this->assert_door( fn( $id ) => home_url( '/people/' . $this->slug( $id ) . '/' ), 'pretty address' );
	}

	public function test_door_p_by_number() {
		$this->assert_door( static fn( $id ) => home_url( "/?p=$id&post_type=labmates_person" ), '?p=&post_type=' );
		$this->assert_door_shut( static fn( $id ) => home_url( "/?p=$id" ), '?p= alone' );
	}

	public function test_door_the_query_variable() {
		$this->assert_door( fn( $id ) => home_url( '/?labmates_person=' . $this->slug( $id ) ), '?labmates_person=' );
	}

	public function test_door_the_type_list() {
		$this->assert_door_shut( static fn() => home_url( '/?post_type=labmates_person' ), '?post_type= list' );
	}

	public function test_door_the_type_feed() {
		$this->assert_door_shut( static fn() => home_url( '/?post_type=labmates_person&feed=rss2' ), 'type feed' );
	}

	public function test_door_a_persons_comment_feed() {
		foreach ( $this->people as $who => $id ) {
			self::factory()->comment->create( array( 'comment_post_ID' => $id ) );
			$user = get_current_user_id();
			wp_set_current_user( 0 );
			$this->go_to( home_url( '/?labmates_person=' . $this->slug( $id ) . '&feed=rss2' ) );
			wp_set_current_user( $user );
			$this->assertTrue( is_comment_feed() || is_404(), $who );
			if ( 'page' !== $who ) {
				$this->assertEmpty( $GLOBALS['wp_query']->comments ?? array(), "comment feed, $who" );
			}
		}
	}

	public function test_door_the_date_archive() {
		$this->assert_door_shut( static fn( $id ) => home_url( '/?post_type=labmates_person&year=' . get_the_date( 'Y', $id ) ), 'date archive' );
	}

	public function test_door_the_author_archive() {
		$this->assert_door_shut( static fn( $id ) => home_url( '/?post_type=labmates_person&author=' . get_post_field( 'post_author', $id ) ), 'author archive' );
	}

	public function test_door_the_section_archive() {
		$this->assert_door_shut( static fn() => home_url( '/?taxonomy=labmates_section&term=staff' ), 'taxonomy archive' );
		$this->assert_door_shut( static fn() => home_url( '/?taxonomy=labmates_section&term=staff&post_type=labmates_person' ), 'taxonomy with type' );
	}

	public function test_door_search_never_page_or_no_page() {
		$this->assert_door_shut( static fn( $id ) => home_url( '/?s=' . rawurlencode( get_the_title( $id ) ) ), 'search' );
		$this->assert_door_shut( static fn( $id ) => home_url( '/?post_type=labmates_person&s=' . rawurlencode( get_the_title( $id ) ) ), 'search in the type' );
	}

	public function test_door_the_embed_view() {
		$this->assert_door( fn( $id ) => home_url( '/people/' . $this->slug( $id ) . '/embed/' ), 'embed view' );
	}

	/**
	 * Closed by core for everyone: a type that is not public is not
	 * embeddable, page or no page.
	 */
	public function test_door_oembed() {
		wp_set_current_user( 0 );
		foreach ( $this->people as $who => $id ) {
			$this->assertFalse( get_oembed_response_data( $id, 600 ), "oEmbed data, $who" );
			$response = $this->rest( 'GET', '/oembed/1.0/embed', array( 'url' => get_permalink( $id ) ) );
			$this->assertSame( 404, $response->get_status(), "oEmbed route, $who" );
		}
	}

	public function test_door_the_sitemap() {
		wp_set_current_user( 0 );
		$provider = new WP_Sitemaps_Posts();
		$this->assertArrayHasKey( 'labmates_person', $provider->get_object_subtypes() );
		$urls = wp_list_pluck( $provider->get_url_list( 1, 'labmates_person' ), 'loc' );
		$this->assertSame( array( get_permalink( $this->people['page'] ) ), $urls );
	}

	public function test_door_previous_and_next() {
		$this->go_to( get_permalink( $this->people['page'] ) );
		$this->assertEmpty( get_adjacent_post( false, '', true ) );
		$this->assertEmpty( get_adjacent_post( false, '', false ) );
	}

	public function test_door_rest_stays_closed() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'GET', '/wp/v2/labmates_person' )->get_status() );
		$this->assertSame( 401, $this->rest( 'GET', '/wp/v2/labmates_person/' . $this->people['page'] )->get_status() );
	}

	public function test_saving_people_makes_nobody_an_author_in_the_public_users_list() {
		$manager = self::factory()->user->create( array( 'role' => 'editor' ) );
		$writer  = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_update_post(
			array(
				'ID'          => $this->people['page'],
				'post_author' => $manager,
			)
		);
		self::factory()->post->create(
			array(
				'post_author' => $writer,
				'post_status' => 'publish',
			)
		);
		wp_set_current_user( 0 );
		$listed = wp_list_pluck( $this->rest( 'GET', '/wp/v2/users', array( 'per_page' => 100 ) )->get_data(), 'id' );
		$this->assertNotContains( $manager, $listed, 'someone who has only saved people is not listed' );
		$this->assertContains( $writer, $listed, 'someone who has written a post still is' );
		$this->assertSame( 401, $this->rest( 'GET', '/wp/v2/users/' . $manager )->get_status(), 'nor answered for by number' );
		$this->assertSame( 200, $this->rest( 'GET', '/wp/v2/users/' . $writer )->get_status() );
	}

	public function test_a_person_has_no_author_however_they_are_saved() {
		$manager = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $manager );
		$made = wp_insert_post(
			array(
				'post_type'   => 'labmates_person',
				'post_status' => 'draft',
				'post_title'  => 'Odalys Venn',
			)
		);
		$this->assertSame( 0, (int) get_post_field( 'post_author', $made ), 'made by code' );
		wp_update_post(
			array(
				'ID'          => $this->people['page'],
				'post_author' => $manager,
			)
		);
		$this->assertSame( 0, (int) get_post_field( 'post_author', $this->people['page'] ), 'given an author on purpose' );
		$over_rest = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title'  => 'Ilse Varga',
				'status' => 'draft',
			)
		);
		$this->assertSame( 201, $over_rest->get_status() );
		$this->assertSame( 0, (int) get_post_field( 'post_author', $over_rest->get_data()['id'] ), 'made over REST' );
		$this->assertTrue( current_user_can( 'edit_post', $made ), 'and whoever may manage people may still edit them' );

		// The numbered author address: core redirects ?author=N to an address
		// holding their sign-in name if they have any published entry of any
		// type.  A person is not one of theirs.
		wp_set_current_user( 0 );
		$_GET['author'] = (string) $manager;
		$this->go_to( home_url( '/?author=' . $manager ) );
		$this->assertStringNotContainsString( get_userdata( $manager )->user_nicename, (string) redirect_canonical( home_url( '/?author=' . $manager ), false ) );
		unset( $_GET['author'] );
	}

	public function test_door_preview_only_for_who_may_edit() {
		$preview = static fn( $id ) => home_url( "/?p=$id&post_type=labmates_person&preview=true" );
		$bo      = $this->people['no_page'];
		$this->assertFalse( $this->answers( $preview( $bo ), $bo ), 'a visitor' );
		$this->go_to( $preview( $bo ) );
		$this->assertSame( array( $bo ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ), 'an editor' );
		$this->go_to( home_url( '/people/bo-nopage/' ) );
		$this->assertEmpty( $GLOBALS['wp_query']->posts, 'not their address without preview' );
	}

	public function test_comments_are_closed_and_cannot_be_opened() {
		$ada = $this->people['page'];
		wp_update_post(
			array(
				'ID'             => $ada,
				'comment_status' => 'open',
				'ping_status'    => 'open',
			)
		);
		$this->assertFalse( comments_open( $ada ) );
		$this->assertFalse( pings_open( $ada ) );
		wp_set_current_user( 0 );
		$response = $this->rest(
			'POST',
			'/wp/v2/comments',
			array(
				'post'         => $ada,
				'content'      => 'Hello',
				'author_name'  => 'Visitor',
				'author_email' => 'visitor@example.org',
			)
		);
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
	}


	public function test_the_page_shows_the_head_the_biography_and_the_way_back() {
		$ada  = $this->people['page'];
		$home = $this->page( '<!-- wp:labmates/roster {"removalPage":' . $this->page( '' ) . '} /-->' );
		wp_update_post(
			array(
				'ID'           => $ada,
				'post_content' => '<p>Ada runs the lab.</p>',
			)
		);
		$this->go_to( get_permalink( $ada ) );
		the_post();
		$html = apply_filters( 'the_content', get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own filter, as a theme runs it.
		$this->assertStringContainsString( 'Lab manager', $html );
		$this->assertStringContainsString( 'Ada runs the lab.', $html );
		$this->assertStringNotContainsString( 'labmates-person__name', $html, 'the name is the theme\'s title' );
		$this->assertStringContainsString( 'labmates-person__photo--monogram', $html, 'initials with no photo' );
		$this->assertStringContainsString( 'href="' . get_permalink( $home ) . '"', $html );
		$this->assertStringContainsString( 'Everyone at', $html );
		$this->assertStringContainsString( 'labmates-removal', $html );
		$this->assertSame( '', get_the_post_thumbnail( $ada ), 'the theme\'s featured image stays empty' );
	}

	public function test_no_roster_page_means_no_way_back() {
		$this->go_to( get_permalink( $this->people['page'] ) );
		the_post();
		$this->assertStringNotContainsString( 'Everyone at', apply_filters( 'the_content', get_the_content() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own filter.
	}

	public function test_the_block_template_is_registered_for_people() {
		$template = get_block_template( 'labmates//single-labmates_person' );
		$this->assertNotNull( $template );
		$this->assertStringNotContainsString( 'post-date', $template->content );
		$this->assertStringNotContainsString( 'comments', $template->content );
		$this->assertStringNotContainsString( 'featured-image', $template->content );
	}


	public function test_a_name_with_a_page_is_a_link_on_the_roster_and_not_in_the_copy() {
		$page = $this->page();
		$live = $this->visitor_sees();
		$this->assertStringContainsString( '<a href="' . get_permalink( $this->people['page'] ) . '">Ada Pagehaver</a>', $live );
		$this->assertStringNotContainsString( '>Bo Nopage</a>', $live );
		$this->assertStringContainsString( '>Bo Nopage</h', $live );
		$copy = $this->stored( $page );
		$this->assertStringContainsString( 'Ada Pagehaver', $copy );
		$this->assertStringNotContainsString( '/people/', $copy, 'no address in the copy' );
	}
}
