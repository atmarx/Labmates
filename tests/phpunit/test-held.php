<?php
/**
 * Finding what is held about someone (SPEC §9): the record, by name in the
 * People list, and by email in WordPress's own tools.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The personal-data tools.
 */
class Test_Held extends Labmates_TestCase {

	/**
	 * The text of someone's record.
	 *
	 * @param int $id The person.
	 * @return string
	 */
	private function text( $id ) {
		return labmates_personal_data_text( get_post( $id ) );
	}

	/**
	 * A user with a sign-in name and email unlike their display name.
	 *
	 * @param string $display Display name.
	 * @param string $role    Role.
	 * @return int
	 */
	private function recorder( $display, $role = 'editor' ) {
		return self::factory()->user->create(
			array(
				'role'         => $role,
				'user_login'   => 'signin' . wp_rand(),
				'user_email'   => 'recorder' . wp_rand() . '@example.org',
				'display_name' => $display,
			)
		);
	}

	/**
	 * A team in Team Members, placed on a published page.
	 *
	 * @param string $name  The one entry's full name.
	 * @param string $title The page's title.
	 * @return array{0:int,1:int} Team and page.
	 */
	private function team_of( $name, $title ) {
		list( $first, $last ) = explode( ' ', $name );
		$entry                = array(
			'_tmm_firstname' => $first,
			'_tmm_lastname'  => $last,
			'_tmm_job'       => '',
			'_tmm_desc'      => '',
			'_tmm_photo'     => '',
			'_tmm_photo_url' => '',
		);
		foreach ( array( 1, 2, 3 ) as $i ) {
			$entry += array(
				"_tmm_sc_type$i"  => 'nada',
				"_tmm_sc_title$i" => '',
				"_tmm_sc_url$i"   => '',
			);
		}
		$team = wp_insert_post(
			array(
				'post_type'   => 'tmm',
				'post_status' => 'publish',
				'post_title'  => 'Lab',
				'post_name'   => 'lab',
			)
		);
		update_post_meta( $team, '_tmm_head', wp_slash( array( $entry ) ) );
		$page = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => "<!-- wp:shortcode -->\n[tmm name=\"lab\"]\n<!-- /wp:shortcode -->",
			)
		);
		return array( $team, $page );
	}

	/**
	 * Every registered field is said in the record: a field added later and
	 * forgotten fails here.  Shown or not.
	 */
	public function test_every_field_is_in_the_record() {
		$said = labmates_personal_data_fields();
		foreach ( array_keys( labmates_person_fields() ) as $key ) {
			$this->assertArrayHasKey( $key, $said, "$key is not said in the record" );
		}
		$id   = $this->person(
			'Ada Example',
			'staff',
			array(
				'labmates_role'        => 'Research Fellow',
				'labmates_pronouns'    => 'she/her',
				'labmates_email'       => 'ada@example.org',
				'labmates_show_email'  => false,
				'labmates_year_joined' => 2019,
				'labmates_status'      => 'alumni',
				'labmates_year_left'   => 2024,
				'labmates_now_at'      => 'Somewhere Institute',
				'labmates_now_at_url'  => 'https://now.example.org/',
				'labmates_own_page'    => true,
				'labmates_links'       => array(
					array(
						'kind' => 'github',
						'url'  => 'https://github.com/ada-example',
					),
				),
				'labmates_papers'      => array(
					array(
						'author' => 4,
						'name'   => 'Example, A.',
					),
				),
			),
			array(
				'post_excerpt' => 'Studies small things.',
				'post_content' => '<!-- wp:paragraph --><p>A long biography.</p><!-- /wp:paragraph -->',
			)
		);
		$text = $this->text( $id );
		foreach ( array( 'Ada Example', 'Research Fellow', 'Staff', 'Studies small things.', 'she/her', 'ada@example.org', 'not shown on the page', 'https://github.com/ada-example', '2019', '2024', 'Somewhere Institute', 'https://now.example.org/', 'A long biography.', 'Example, A.', 'Former member: yes', get_permalink( $id ) ) as $value ) {
			$this->assertStringContainsString( $value, $text );
		}
		$this->assertDoesNotMatchRegularExpression( '/labmates_(?!person=)|_tmm|_thumbnail/', $text, 'no internal key names' );
		$this->assertStringNotContainsString( '<p>', $text );
	}

	/**
	 * Pictures: the one showing, a spare, and one set as theirs that is not
	 * theirs; where they appear; both kinds of record, the recorder by
	 * display name only, and one since deleted.
	 */
	public function test_pictures_places_and_records() {
		$page  = $this->page();
		$id    = $this->person( 'Bo Example', 'staff' );
		$shown = $this->own_photo( $id );
		$spare = $this->own_photo( $id );
		$this->agreed_photo( $id, $shown );
		$by = $this->recorder( 'Cal Recorder' );
		update_post_meta( $id, 'labmates_listed_ok_by', $by );
		update_post_meta( $id, 'labmates_listed_ok_date', '2026-01-02T10:00:00+00:00' );
		update_post_meta( $id, 'labmates_photo_ok_by', $by );
		$text = $this->text( $id );
		$this->assertStringContainsString( wp_get_attachment_url( $shown ), $text );
		$this->assertStringContainsString( wp_get_attachment_url( $spare ), $text );
		$this->assertStringContainsString( 'Appears on: People (' . get_permalink( $page ) . ')', $text );
		$this->assertStringContainsString( 'They agreed to be listed, by email', $text );
		$this->assertStringContainsString( 'Cal Recorder', $text );
		$user = get_userdata( $by );
		$this->assertStringNotContainsString( $user->user_login, $text );
		$this->assertStringNotContainsString( $user->user_email, $text );

		// A picture set as theirs that is not marked as theirs.
		$library = $this->photo();
		set_post_thumbnail( $id, $library );
		$this->assertStringContainsString( wp_get_attachment_url( $library ) . ' (set as their photo; it was already in the media library and is not theirs)', $this->text( $id ) );

		// The recorder gone; a display name that is the sign-in name is not printed.
		wp_delete_user( $by );
		$this->assertStringContainsString( 'someone no longer on this site', $this->text( $id ) );
		$same = self::factory()->user->create(
			array(
				'role'         => 'editor',
				'user_login'   => 'samename',
				'display_name' => 'samename',
			)
		);
		update_post_meta( $id, 'labmates_listed_ok_by', $same );
		$this->assertStringNotContainsString( 'samename', $this->text( $id ) );

		// Hidden: shown on no page.
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		$this->assertStringContainsString( 'Appears on: No page found; posts are not checked.', $this->text( $id ) );
		$this->assertStringContainsString( 'This file covers this site\'s People list only.', $this->text( $id ), 'the heading says holds; the file says what it does not cover' );
	}

	/**
	 * The "already listed" record, where they came from, and that they are
	 * still in Team Members and where; nothing of anyone else's.
	 */
	public function test_already_listed_and_still_in_team_members() {
		list( $team, $page ) = $this->team_of( 'Di Example', 'About us' );
		labmates_import();
		$di    = get_posts(
			array(
				'post_type'   => 'labmates_person',
				'title'       => 'Di Example',
				'post_status' => 'any',
			)
		)[0];
		$other = $this->person(
			'Eve Other',
			'staff',
			array(
				'labmates_email' => 'eve@example.org',
				'labmates_role'  => 'Other Role',
			)
		);
		$text  = $this->text( $di->ID );
		$this->assertStringContainsString( 'Nobody has recorded that they agreed.  They were already listed here before this plugin', $text );
		$this->assertStringContainsString( 'Brought in from: Team Members, the team “Lab”, place 1', $text );
		$this->assertStringContainsString( 'Still in Team Members: yes, on About us.  This plugin does not hold or change that entry.', $text );
		foreach ( array( 'Eve Other', 'eve@example.org', 'Other Role' ) as $theirs ) {
			$this->assertStringNotContainsString( $theirs, $text );
		}
		$this->assertStringNotContainsString( 'Di Example', $this->text( $other ) );
		$this->assertSame( $page, labmates_team_members_still_listed( $di )['used_by'][0]['id'] );
		unset( $team );
	}

	/**
	 * The field: refused to a visitor, a Subscriber and an Author; absent
	 * from a list read; present for an Editor's single read, with the file's
	 * name and its first lines.
	 */
	public function test_the_field_is_for_one_read_by_someone_who_may_edit() {
		$id   = $this->person( 'Fay Example', 'staff' );
		$path = "/wp/v2/labmates_person/$id";
		$read = $this->rest( 'GET', $path, array( 'context' => 'edit' ) )->get_data();
		$this->assertStringStartsWith( 'fay-example-' . gmdate( 'Y-m-d' ), $read['labmates_held']['file'] );
		$this->assertStringEndsWith( '.txt', $read['labmates_held']['file'] );
		$this->assertStringContainsString( 'Send this only to the person it is about, at an address you already know is theirs.', strtok( $read['labmates_held']['text'], "\n" ) . "\n" . substr( $read['labmates_held']['text'], 0, 400 ) );
		$this->assertArrayNotHasKey( 'labmates_held', $this->rest( 'GET', $path )->get_data(), 'not in view context' );

		$computed = 0;
		add_action(
			'labmates_held_read',
			static function () use ( &$computed ) {
				++$computed;
			}
		);
		remove_filter( 'posts_results', 'labmates_drop_people_without_page' ); // A test is not a REST request to WordPress; a real list read is.
		$list = $this->rest( 'GET', '/wp/v2/labmates_person', array( 'context' => 'edit' ) )->get_data();
		$this->assertNotEmpty( $list );
		$this->assertArrayNotHasKey( 'labmates_held', $list[0] );
		$this->assertSame( 0, $computed, 'not computed on a list read' );
		$this->rest( 'POST', $path, array( 'excerpt' => 'Changed.' ) );
		$this->assertSame( 0, $computed, 'nor on a save' );

		foreach ( array( 0, 'subscriber', 'author' ) as $role ) {
			wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );
			$response = $this->rest( 'GET', $path, array( 'context' => 'edit' ) );
			$this->assertGreaterThanOrEqual( 401, $response->get_status(), "refused: $role" );
			$this->assertArrayNotHasKey( 'labmates_held', (array) $response->get_data() );
		}
	}

	/**
	 * The People list's search: shown, hidden, waiting, alumni and in the
	 * bin, never unfinished; two of one name both.
	 *
	 * @param string $words What is typed.
	 * @return string[] Titles found.
	 */
	private function searched( $words ) {
		set_current_screen( 'edit-labmates_person' );
		$_GET = array(
			'post_type' => 'labmates_person',
			's'         => $words,
		);
		require_once ABSPATH . 'wp-admin/includes/post.php';
		wp_edit_posts_query();
		$found = wp_list_pluck( $GLOBALS['wp_query']->posts, 'post_title' );
		$_GET  = array();
		set_current_screen( 'front' );
		sort( $found );
		return $found;
	}

	/**
	 * Search covers everyone still held.
	 */
	public function test_the_search_covers_everyone_still_held() {
		$this->person( 'Gil Shown', 'staff' );
		$this->person( 'Gil Hidden', 'staff', array(), array( 'post_status' => 'draft' ) );
		$this->waiting( 'Gil Waiting', 'staff' );
		$this->person( 'Gil Alumni', 'staff', array( 'labmates_status' => 'alumni' ) );
		$binned = $this->person( 'Gil Binned', 'staff' );
		wp_trash_post( $binned );
		$this->person( 'Gil Unfinished', 'staff', array(), array( 'post_status' => 'auto-draft' ) );
		$this->person( 'Gil Twin', 'staff' );
		$this->person( 'Gil Twin', 'staff', array(), array( 'post_status' => 'draft' ) );
		$this->assertSame( array( 'Gil Alumni', 'Gil Binned', 'Gil Hidden', 'Gil Shown', 'Gil Twin', 'Gil Twin', 'Gil Waiting' ), $this->searched( 'Gil' ) );

		ob_start();
		labmates_list_cell( 'labmates_standing', $binned );
		$this->assertSame( 'In the bin (30 days left)', ob_get_clean() );
	}

	/**
	 * The exporter and eraser registered with WordPress's tools.
	 *
	 * @param string $kind exporters or erasers.
	 * @return callable
	 */
	private function tool( $kind ) {
		$tools = apply_filters( "wp_privacy_personal_data_$kind", array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own filter, asked as its tools ask it.
		$this->assertArrayHasKey( 'labmates', $tools );
		return $tools['labmates']['callback'];
	}

	/**
	 * The exporter's three cases; case and spaces do not matter, a part of
	 * an address does not match.
	 */
	public function test_the_exporter() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$export = $this->tool( 'exporters' );
		$this->person(
			'Hal Example',
			'staff',
			array(
				'labmates_email' => 'hal@example.org',
				'labmates_role'  => 'Technician',
			)
		);
		$one = $export( '  HAL@Example.org ', 1 );
		$this->assertTrue( $one['done'] );
		$this->assertCount( 1, $one['data'] );
		$values = wp_list_pluck( $one['data'][0]['data'], 'value' );
		$this->assertContains( 'Hal Example', $values );
		$this->assertContains( 'Technician', $values );

		$nobody = $export( 'al@example.org', 1 );
		$this->assertSame( 'People can be listed on this site without an email address, so this does not show whether you are listed.  Ask the site\'s owners to check by name.', $nobody['data'][0]['data'][0]['value'] );
		$this->assertNotContains( 'Hal Example', wp_list_pluck( $nobody['data'][0]['data'], 'value' ) );

		$this->person( 'Ivy Example', 'staff', array( 'labmates_email' => 'Hal@example.org' ) );
		$two  = $export( 'hal@example.org', 1 );
		$said = wp_json_encode( $two );
		$this->assertCount( 1, $two['data'][0]['data'] );
		$this->assertSame( 'More than one person is listed here with this address, so nothing is included.  Ask the site\'s owners to check by name.', $two['data'][0]['data'][0]['value'] );
		$this->assertStringNotContainsString( 'Hal Example', $said );
		$this->assertStringNotContainsString( 'Ivy', $said );
	}

	/**
	 * The eraser deletes for good and says what remains; two matches delete
	 * nobody; nobody says where to look.
	 */
	public function test_the_eraser() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$erase = $this->tool( 'erasers' );
		$page  = $this->page();
		$id    = $this->person( 'Jo Example', 'staff', array( 'labmates_email' => 'jo@example.org' ) );
		$own   = $this->own_photo( $id );
		$spare = $this->own_photo( $id );
		$this->agreed_photo( $id, $own );
		$kept = $this->own_photo( $id );
		$used = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Open day',
				'post_content' => '<img class="wp-image-' . $kept . '" src="x.jpg">',
			)
		);
		$this->assertStringContainsString( 'Jo Example', $this->stored( $page ) );
		wp_save_post_revision( $page );

		$none = $erase( 'j@example.org', 1 );
		$this->assertFalse( $none['items_removed'] );
		$this->assertSame( array( 'No person is listed here with this address.  People listed without one are found by name, under People.' ), $none['messages'] );

		$gone = $erase( ' JO@example.org', 1 );
		$this->assertTrue( $gone['items_removed'] );
		$this->assertTrue( $gone['done'] );
		$this->assertNull( get_post( $id ) );
		$this->assertNull( get_post( $own ) );
		$this->assertNull( get_post( $spare ) );
		$this->assertNotNull( get_post( $kept ) );
		$this->assertStringContainsString( 'Open day', implode( ' ', $gone['messages'] ) );
		$this->assertStringNotContainsString( 'Jo Example', $this->stored( $page ) );
		foreach ( wp_get_post_revisions( $page ) as $revision ) {
			$this->assertStringNotContainsString( 'Jo Example', $revision->post_content );
		}
		unset( $used );

		$a    = $this->person( 'Kim Example', 'staff', array( 'labmates_email' => 'kim@example.org' ) );
		$b    = $this->person( 'Kim Other', 'staff', array( 'labmates_email' => 'kim@example.org' ) );
		$both = $erase( 'kim@example.org', 1 );
		$this->assertFalse( $both['items_removed'] );
		$this->assertTrue( $both['items_retained'] );
		$this->assertNotEmpty( $both['messages'] );
		$this->assertNotNull( get_post( $a ) );
		$this->assertNotNull( get_post( $b ) );
	}

	/**
	 * Still in Team Members: the eraser tells the administrator, by page.
	 */
	public function test_the_eraser_says_they_are_still_in_team_members() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->team_of( 'Lu Example', 'About us' );
		labmates_import();
		$lu = get_posts(
			array(
				'post_type'   => 'labmates_person',
				'title'       => 'Lu Example',
				'post_status' => 'any',
			)
		)[0];
		update_post_meta( $lu->ID, 'labmates_email', 'lu@example.org' );
		$gone = $this->tool( 'erasers' )( 'lu@example.org', 1 );
		$this->assertNull( get_post( $lu->ID ) );
		$this->assertStringContainsString( 'They are also still in Team Members.  Remove them there too, or they may still be shown.  They are still shown on “About us”.', implode( ' ', $gone['messages'] ) );
	}

	/**
	 * The Tools screens' notice, and the suggested policy text.
	 */
	public function test_the_tools_screens_say_to_look_by_name() {
		foreach ( array( 'export-personal-data', 'erase-personal-data', 'edit-page' ) as $screen ) {
			set_current_screen( $screen );
			ob_start();
			labmates_tools_notice();
			$html = ob_get_clean();
			if ( 'edit-page' === $screen ) {
				$this->assertSame( '', $html );
				continue;
			}
			$this->assertStringContainsString( 'Before you send or erase, check that this address belongs to that one person.  An editor typed it; nobody has confirmed it.', $html );
			$this->assertStringContainsString( 'People listed by Labmates often have no email address stored.  To find someone by name, use <a href="' . esc_url( admin_url( 'edit.php?post_type=labmates_person' ) ) . '">People</a>.', $html );
		}
		set_current_screen( 'front' );
		$policy = labmates_privacy_text();
		foreach ( array( 'Notes stored inside the file are removed, including where it was taken and any photographer\'s credit.', 'not collected from visitors', 'sends nothing' ) as $words ) {
			$this->assertStringContainsString( $words, $policy );
		}
	}
	/**
	 * The People list's own style is enqueued on that list only, never
	 * printed as a tag, and never on another list.
	 */
	public function test_the_lists_style_is_enqueued_on_the_people_list_only() {
		foreach ( array( 'edit-post', 'edit-page', 'edit-labmates_person' ) as $screen ) {
			wp_styles()->remove( 'labmates-people-list' );
			set_current_screen( $screen );
			ob_start();
			// WordPress's own hooks, fired as the list screen fires them.
			do_action( 'admin_enqueue_scripts', 'edit.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action( 'admin_head-edit.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores
			$printed = ob_get_clean();
			$this->assertStringNotContainsString( '<style', $printed, $screen );
			$this->assertSame( 'edit-labmates_person' === $screen, wp_style_is( 'labmates-people-list', 'enqueued' ), $screen );
		}
		$this->assertStringContainsString( '.column-labmates_photo{width:48px}', implode( '', (array) wp_styles()->get_data( 'labmates-people-list', 'after' ) ) );
		set_current_screen( 'front' );
	}
}
