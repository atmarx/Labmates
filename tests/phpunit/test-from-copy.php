<?php
/**
 * Stage 4b: people read back out of a page's plain copy (SPEC §10), who
 * are not in this site's records.  They arrive hidden (SPEC §8, rule 2).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bringing people in from a page's copy.
 */
class Test_From_Copy extends Labmates_TestCase {

	/**
	 * Nothing is fetched from anywhere, in any test here.
	 */
	public function set_up() {
		parent::set_up();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->fail( "Fetched $url" );
			},
			1,
			3
		);
	}

	/**
	 * A copy as another site's server wrote it: these people drawn, then
	 * gone from this site's records for good, as if they had never been.
	 *
	 * @param callable $make Makes the people; given this test.
	 * @param array    $attributes The block's settings.
	 * @return string The copy.
	 */
	private function copy_of( $make, $attributes = array() ) {
		$make( $this );
		$copy = labmates_draw_copy( $attributes );
		$this->forget_people();
		return $copy;
	}

	/**
	 * Deletes everyone for good, and the import's memory, and leaves no
	 * redraw owed.
	 */
	private function forget_people() {
		foreach ( get_posts( array( 'post_type' => 'labmates_person', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			wp_delete_post( $id, true );
		}
		delete_option( 'labmates_imported' );
		labmates_redraw_this_request( false );
	}

	/**
	 * A page holding the roster with this copy, written straight to its row
	 * as an export file brings it in where the plugin was not yet running.
	 *
	 * @param string $copy The copy.
	 * @param string $type The post type.
	 * @return int
	 */
	public function holding( $copy, $type = 'page' ) {
		global $wpdb;
		$id = wp_insert_post(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'post_title'  => 'People',
			)
		);
		$wpdb->update( $wpdb->posts, array( 'post_content' => "<!-- wp:paragraph -->\n<p>Our group.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:labmates/roster -->\n$copy\n<!-- /wp:labmates/roster -->" ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $id );
		return $id;
	}

	/**
	 * One person as the copy marks them, by hand.
	 *
	 * @param string $slug  Their mark.
	 * @param string $inner What is inside.
	 * @return string
	 */
	private function li( $slug, $inner ) {
		return '<li class="labmates-person" data-labmates-person="' . $slug . '" data-labmates-section="" data-labmates-status="current" data-labmates-order="0">' . $inner . '</li>';
	}

	/**
	 * A name, marked.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private function named( $name ) {
		return '<h3 data-labmates-field="name">' . $name . '</h3>';
	}

	/**
	 * Everyone in any status, the bin included.
	 *
	 * @return WP_Post[]
	 */
	private function everyone() {
		return get_posts(
			array(
				'post_type'      => 'labmates_person',
				'post_status'    => array( 'publish', 'draft', 'trash', 'auto-draft', 'private', 'pending', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * The person brought in with this name.
	 *
	 * @param string $name Name.
	 * @return WP_Post|null
	 */
	private function made( $name ) {
		foreach ( $this->everyone() as $person ) {
			if ( $name === $person->post_title ) {
				return $person;
			}
		}
		return null;
	}

	/**
	 * A: the mark in a copy proves nothing here.  Someone is in the records
	 * only if a person with that mark exists, in any status including the
	 * bin, and has the same name.
	 */
	public function test_a_mark_in_a_copy_is_believed_only_with_the_same_name() {
		$page = $this->holding(
			'<ul>' . $this->li( 'about', $this->named( 'Ann Example' ) )
			. $this->li( 'bo-example', $this->named( 'Bo Example' ) )
			. $this->li( 'cy-example', $this->named( 'Cy Example' ) )
			. $this->li( 'di-example', $this->named( 'Di Example' ) )
			. $this->li( 'ed-example', $this->named( 'Ed Example' ) )
			. $this->li( '', $this->named( 'Flo Example' ) ) . '</ul>'
		);
		wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'About', 'post_name' => 'about' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->person( 'Somebody Else', 'staff', array(), array( 'post_name' => 'bo-example' ) );
		wp_trash_post( $this->person( 'Cy Example', 'staff' ) );
		$this->person( 'Di Example', 'staff' );
		$before = count( $this->everyone() );

		$this->assertSame( 4, labmates_copy_candidate_count( $page ), 'Ann, Bo, Ed and Flo' );
		$list = labmates_import( array( 'page' => $page ) );
		$this->assertSame( array( 'Ann Example', 'Bo Example', 'Ed Example', 'Flo Example' ), $list['hidden'] );
		$this->assertCount( $before + 4, $this->everyone() );
		$this->assertSame( 'Somebody Else', get_the_title( get_page_by_path( 'bo-example', OBJECT, 'labmates_person' ) ), 'nobody existing is touched' );
		$this->assertSame( 'About', get_the_title( get_page_by_path( 'about' ) ) );
	}

	/**
	 * Rule 2: everyone from a copy arrives hidden, with no record of either
	 * kind, and nothing in the request can change that.
	 */
	public function test_rule_2_from_a_copy_hidden_with_no_record_whatever_is_asked() {
		$copy    = $this->copy_of(
			static function ( $t ) {
				$t->person( 'Gil Example', 'staff' );
			}
		);
		$page    = $this->holding( $copy );
		$sources = labmates_carried_sources();
		$done    = $this->rest(
			'POST',
			'/labmates/v1/import',
			array(
				'page'    => $page,
				'shown'   => true,
				'again'   => '1:1',
				'public'  => true,
				'carried' => 'team-members',
			)
		);
		$this->assertSame( 200, $done->get_status() );
		$this->assertSame( array(), $done->get_data()['shown'] );
		$this->assertSame( array( 'Gil Example' ), $done->get_data()['hidden'] );
		$gil = $this->made( 'Gil Example' );
		$this->assertSame( 'draft', $gil->post_status );
		$this->assertSame( '', labmates_listing_basis( $gil ) );
		foreach ( array( 'labmates_listed_ok', 'labmates_listed_ok_source', 'labmates_listed_ok_entry', 'labmates_photo_ok' ) as $key ) {
			$this->assertEmpty( get_post_meta( $gil->ID, $key, true ), $key );
		}
		$this->assertSame( $sources, labmates_carried_sources() );
		$this->assertStringNotContainsString( 'Gil Example', $this->visitor_sees() );
	}

	/**
	 * Every field that comes across, and every one that cannot.
	 */
	public function test_what_comes_across_and_what_cannot() {
		$copy = $this->copy_of(
			static function ( $t ) {
				$t->person(
					'Hal Example',
					'postdoctoral-researchers',
					array(
						'labmates_role'        => 'Postdoctoral fellow',
						'labmates_pronouns'    => 'he/him',
						'labmates_links'       => array( array( 'kind' => 'website', 'url' => 'https://hal.example/' ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
						'labmates_email'       => 'hal@example.org',
						'labmates_show_email'  => true,
						'labmates_year_joined' => 2021,
						'labmates_papers'      => array( 3 ),
					),
					array(
						'post_excerpt' => 'Works on soft matter.',
						'menu_order'   => 5,
					)
				);
				$t->person( 'Ivy Example', 'postdoctoral-researchers', array( 'labmates_email' => 'ivy@example.org' ), array( 'menu_order' => 9 ) );
				$t->person(
					'Jo Example',
					'staff',
					array(
						'labmates_status'      => 'alumni',
						'labmates_year_joined' => 2019,
						'labmates_year_left'   => 2023,
						'labmates_now_at'      => 'Elsewhere Institute',
						'labmates_now_at_url'  => 'https://elsewhere.example/',
					)
				);
				$t->person( 'Kai Hidden', 'staff', array(), array( 'post_status' => 'draft' ) );
			}
		);
		$this->assertStringNotContainsString( 'Kai Hidden', $copy );
		wp_delete_term( $this->section( 'postdoctoral-researchers' )->term_id, 'labmates_section' );
		$page = $this->holding( $copy );
		labmates_import( array( 'page' => $page ) );

		$hal = $this->made( 'Hal Example' );
		$this->assertSame( 'Postdoctoral fellow', get_post_meta( $hal->ID, 'labmates_role', true ) );
		$this->assertSame( 'he/him', get_post_meta( $hal->ID, 'labmates_pronouns', true ) );
		$this->assertSame( 'Works on soft matter.', $hal->post_excerpt );
		$this->assertSame( 'https://hal.example/', get_post_meta( $hal->ID, 'labmates_links', true )[0]['url'] );
		$this->assertSame( 'hal@example.org', get_post_meta( $hal->ID, 'labmates_email', true ), 'shown there, so stored' );
		$this->assertFalse( (bool) get_post_meta( $hal->ID, 'labmates_show_email', true ), 'and not shown' );
		$this->assertFalse( (bool) get_post_meta( $hal->ID, 'labmates_own_page', true ) );
		$this->assertEmpty( get_post_meta( $hal->ID, 'labmates_papers', true ), 'papers are not in a copy' );
		$this->assertSame( 'Postdoctoral Researchers', wp_get_object_terms( $hal->ID, 'labmates_section' )[0]->name, 'the section is made again by its name' );

		$ivy = $this->made( 'Ivy Example' );
		$this->assertSame( '', get_post_meta( $ivy->ID, 'labmates_email', true ), 'an email not shown is not in the copy' );
		$this->assertGreaterThan( $hal->menu_order, $ivy->menu_order, 'order' );

		$jo = $this->made( 'Jo Example' );
		$this->assertSame( 'alumni', get_post_meta( $jo->ID, 'labmates_status', true ) );
		$this->assertSame( 2019, (int) get_post_meta( $jo->ID, 'labmates_year_joined', true ) );
		$this->assertSame( 2023, (int) get_post_meta( $jo->ID, 'labmates_year_left', true ) );
		$this->assertSame( 'Elsewhere Institute', get_post_meta( $jo->ID, 'labmates_now_at', true ) );
		$this->assertSame( 'https://elsewhere.example/', get_post_meta( $jo->ID, 'labmates_now_at_url', true ) );
		$this->assertSame( 'staff', wp_get_object_terms( $jo->ID, 'labmates_section' )[0]->slug );
		$this->assertNull( $this->made( 'Kai Hidden' ), 'someone hidden was never in the copy' );
	}

	/**
	 * Photos by the import's own rule: found here by address, taken only if
	 * nothing else uses it, else left; another host's address is missing.
	 */
	public function test_a_picture_from_a_copy_is_never_taken_as_theirs() {
		$alone = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 600, 750 ) );
		$used  = $this->photo();
		update_option( 'site_icon', $used );
		$copy  = $this->copy_of(
			function ( $t ) use ( $alone, $used ) {
				$this->agreed_photo( $t->person( 'Lea Example', 'staff' ), $alone );
				$this->agreed_photo( $t->person( 'Max Example', 'staff' ), $used );
			}
		);
		$copy .= '<ul>' . $this->li( 'ned', $this->named( 'Ned Example' ) . '<img data-labmates-field="photo" data-labmates-photo="' . $alone . '" src="https://elsewhere.example/ned.jpg" alt="">' ) . '</ul>';
		$files = array_map( 'md5_file', $this->files_of( $alone ) );
		$meta  = get_post_meta( $alone );
		$post  = get_post( $alone, ARRAY_A );
		$list  = labmates_import( array( 'page' => $this->holding( $copy ) ) );

		$this->assertSame( array(), $list['taken'] );
		$this->assertSame( array( 'Lea Example', 'Max Example' ), wp_list_pluck( $list['left'], 'person' ) );
		$this->assertStringNotContainsString( 'taken as theirs', wp_json_encode( $list['words'] ) );
		$lea = $this->made( 'Lea Example' );
		$this->assertSame( $alone, (int) get_post_thumbnail_id( $lea ), 'set as their photo' );
		$this->assertSame( $files, array_map( 'md5_file', $this->files_of( $alone ) ), 'byte for byte' );
		$this->assertSame( $meta, get_post_meta( $alone ), 'field for field' );
		$this->assertSame( $post, get_post( $alone, ARRAY_A ) );
		$this->assertEmpty( get_post_meta( $alone, '_labmates_photo_owner', true ) );
		$this->assertSame( 'Ned Example', $list['missing'][0]['person'] );
		$this->assertSame( 'https://elsewhere.example/ned.jpg', $list['missing'][0]['address'] );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $this->made( 'Ned Example' ) ), 'a number with another host\'s address is not believed' );

		$this->assertSame( 200, $this->rest( 'DELETE', '/wp/v2/labmates_person/' . $lea->ID, array( 'force' => true ) )->get_status() );
		$this->assertNotNull( get_post( $alone ), 'deleting them for good leaves the picture' );
		$this->assertSame( $files, array_map( 'md5_file', $this->files_of( $alone ) ) );
	}

	/**
	 * A hostile copy: plain text, cut to length, no script, no unsafe link,
	 * a copy cut off half-way, and a copy claiming two thousand people.
	 */
	public function test_a_hostile_copy() {
		$script = '<script>alert(1)</script>';
		$people = $this->li( 'long', $this->named( str_repeat( 'N', 5000 ) ) )
			. $this->li(
				'ola',
				$this->named( "Ola$script Example" ) . '<p data-labmates-field="role"><b>Role</b>' . $script . '</p><p data-labmates-field="blurb">Blurb<img src=x onerror=alert(1)></p>'
				. '<ul data-labmates-field="links"><li><a href="javascript:alert(1)" data-labmates-link="website">x</a></li><li><a href="data:text/html,x" data-labmates-link="website">y</a></li><li><a data-labmates-field="email" href="mailto:%22%3E%3Cscript%3E@example.org">e</a></li></ul>'
				. '<a data-labmates-field="now-at" href="javascript:alert(1)">Now' . $script . '</a>'
			)
			. $this->li( 'nameless', '<p data-labmates-field="role">Nobody</p>' );
		$list   = labmates_import( array( 'page' => $this->holding( "<ul>$people</ul>" ) ) );
		$this->assertCount( 2, $this->everyone() );
		foreach ( $this->everyone() as $person ) {
			$this->assertLessThanOrEqual( 200, mb_strlen( $person->post_title ) );
			$all = wp_json_encode( array( $person->post_title, $person->post_excerpt, get_post_meta( $person->ID ) ) );
			foreach ( array( '<script', 'javascript:', 'data:text', 'onerror', '<b>' ) as $bad ) {
				$this->assertStringNotContainsString( $bad, $all );
			}
		}
		$ola = $this->made( 'Olaalert(1) Example' ) ?? $this->made( 'Ola Example' );
		$this->assertNotNull( $ola );
		$this->assertSame( array(), get_post_meta( $ola->ID, 'labmates_links', true ) );
		$this->assertSame( '', get_post_meta( $ola->ID, 'labmates_email', true ) );
		$this->assertStringNotContainsString( '<script', wp_json_encode( $list ) );
		$this->assertSame( 'no_name', $list['skipped'][0]['why'] );

		// Cut off half-way: who was read is brought in, and the list says so.
		$cut  = $this->li( 'pia', $this->named( 'Pia Example' ) ) . '</ul><p><b>One</p><p>two</b></p><ul>' . $this->li( 'quin', $this->named( 'Quin Example' ) );
		$list = labmates_import( array( 'page' => $this->holding( "<ul>$cut</ul>" ) ) );
		$this->assertSame( array( 'Pia Example' ), $list['hidden'] );
		$this->assertTrue( $list['partial'] );
		$this->assertStringContainsString( 'not read to the end', wp_json_encode( $list['words'] ) );

		// Two thousand: a hundred a run, and the next run continues.
		$many = '';
		for ( $i = 1; $i <= 2000; $i++ ) {
			$many .= $this->li( "m$i", $this->named( "Member $i" ) );
		}
		$page  = $this->holding( "<ul>$many</ul>" );
		$first = labmates_import( array( 'page' => $page ) );
		$this->assertCount( 100, $first['hidden'] );
		$this->assertSame( 1900, $first['more'] );
		$this->assertSame( 'Member 101', labmates_import( array( 'page' => $page ) )['hidden'][0] );
	}

	/**
	 * Twice makes nobody twice, deleted for good does not come back, and a
	 * dry run writes nothing.
	 */
	public function test_twice_nobody_twice_deleted_stays_deleted_and_dry_writes_nothing() {
		$page = $this->holding( '<ul>' . $this->li( 'rae', $this->named( 'Rae Example' ) ) . $this->li( 'sol', $this->named( 'Sol Example' ) ) . '</ul>' );
		$dry  = labmates_import(
			array(
				'page' => $page,
				'dry'  => true,
			)
		);
		$this->assertSame( array( 'Rae Example', 'Sol Example' ), $dry['hidden'] );
		$this->assertCount( 0, $this->everyone() );
		$this->assertFalse( get_option( 'labmates_imported' ) );

		labmates_import( array( 'page' => $page ) );
		$this->assertSame( 0, labmates_copy_candidate_count( $page ) );
		$this->assertSame( array(), labmates_import( array( 'page' => $page ) )['hidden'] );
		wp_delete_post( $this->made( 'Rae Example' )->ID, true );
		$this->assertSame( array(), labmates_import( array( 'page' => $page ) )['hidden'] );
		$this->assertNull( $this->made( 'Rae Example' ) );
		$this->assertCount( 1, $this->everyone() );

		// The same people on a second page are the same people.
		$this->assertSame( 0, labmates_copy_candidate_count( $this->holding( '<ul>' . $this->li( 'sol', $this->named( 'Sol Example' ) ) . '</ul>' ) ) );
	}

	/**
	 * A Team Members entry and a copy entry of the same name are different
	 * things: both are brought in.
	 */
	public function test_a_team_members_entry_and_a_copy_entry_of_one_name_are_both_brought_in() {
		$team = wp_insert_post( array( 'post_type' => 'tmm', 'post_status' => 'draft', 'post_title' => 'Lab' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		update_post_meta( $team, '_tmm_head', array( array( '_tmm_firstname' => 'Tess', '_tmm_lastname' => 'Example' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( array( 'Tess Example' ), labmates_import()['hidden'] );
		$this->assertSame( array( 'Tess Example' ), labmates_import( array( 'page' => $this->holding( '<ul>' . $this->li( 'tess-example', $this->named( 'Tess Example' ) ) . '</ul>' ) ) )['hidden'] );
		$this->assertCount( 2, $this->everyone() );
	}

	/**
	 * The route: who may ask, about which page.
	 */
	public function test_the_route_for_a_page() {
		global $wp_rest_server; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own.
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a fresh server registers the routes again.
		$this->assertArrayHasKey( '/labmates/v1/import', rest_get_server()->get_routes(), 'there with nothing of Team Members\'' );
		$page = $this->holding( '<ul>' . $this->li( 'uma', $this->named( 'Uma Example' ) ) . '</ul>' );
		$ask  = fn( $page ) => $this->rest( 'POST', '/labmates/v1/import', array( 'page' => $page ) );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $ask( $page )->get_status() );
		foreach ( array( 'subscriber', 'author' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( 403, $ask( $page )->get_status(), $role );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $ask( $this->holding( '<ul>' . $this->li( 'vic', $this->named( 'Vic Example' ) ) . '</ul>', 'wp_template' ) )->get_status(), 'a template an Editor may not edit' );
		$this->assertSame( 400, $ask( 'two' )->get_status() );
		$this->assertSame( 400, $ask( $this->person( 'Wes Example', 'staff' ) )->get_status(), 'a person is not a page' );
		$this->assertSame( 400, $ask( $this->photo() )->get_status(), 'nor is a picture' );
		$this->assertSame( 403, $ask( 999999 )->get_status(), 'nor is nothing' );
		$plain = $ask( wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Plain' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( 200, $plain->get_status(), 'a page with no roster' );
		$this->assertSame( array(), $plain->get_data()['hidden'] );
		$this->assertSame( 0, count( $this->everyone() ) - 1 );
		$this->assertSame( array( 'Uma Example' ), $ask( $page )->get_data()['hidden'] );
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a fresh server registers the routes again.
	}

	/**
	 * The closing list, in an editor's words, every part.
	 */
	public function test_the_closing_list_says_every_part() {
		$used = $this->photo();
		update_option( 'site_icon', $used );
		$copy  = $this->copy_of(
			function ( $t ) use ( $used ) {
				$this->agreed_photo( $t->person( 'Xia Example', 'staff' ), $used );
			}
		);
		$copy .= '<ul>' . $this->li( 'yan', $this->named( 'Yan Example' ) . '<img data-labmates-field="photo" src="https://elsewhere.example/yan.jpg" alt="">' ) . '</ul><p><b>a</p><p>b</b></p>';
		$list  = labmates_import( array( 'page' => $this->holding( $copy ) ) );
		$words = wp_json_encode( $list['words'] );
		foreach ( array(
			'Xia Example',
			'Yan Example',
			'They were read from this page as it was typed.  Nobody here has recorded that they agreed to be listed: ask each of them, then tick the box in their form.',
			'an email address that was not shown, who agreed and when, anyone who was hidden, and their papers',
			'Those were kept only where this page came from.',
			'may still carry the place it was taken',
			'https:\/\/elsewhere.example\/yan.jpg',
			'not read to the end',
		) as $said ) {
			$this->assertStringContainsString( $said, $words );
		}
		$this->assertStringNotContainsString( 'Shown', $words );
		foreach ( array( 'post', 'meta', 'term', 'block', 'html' ) as $word ) {
			$this->assertDoesNotMatchRegularExpression( '/\b' . $word . '/i', wp_json_encode( wp_list_pluck( $list['words'], 'title' ) ) . wp_json_encode( wp_list_pluck( $list['words'], 'note' ) ), $word );
		}
	}

	/**
	 * The editor learns the count from its own drawing, with people in the
	 * roster or not; a visitor never; and a page converted to plain blocks,
	 * which has none of our marks, offers nothing.
	 */
	public function test_the_editing_drawing_says_how_many_the_page_holds() {
		$draw = function ( $page ) {
			labmates_used_ids( array() );
			return $this->rest(
				'GET',
				'/wp/v2/block-renderer/labmates/roster',
				array(
					'context' => 'edit',
					'post_id' => $page,
				)
			)->get_data()['rendered'];
		};
		$page = $this->holding( '<ul>' . $this->li( 'zed', $this->named( 'Zed Example' ) ) . $this->li( 'abe', $this->named( 'Abe Example' ) ) . '</ul>' );
		$this->assertStringContainsString( 'data-labmates-from-page="2"', $draw( $page ) );
		$this->person( 'Present Example', 'staff' );
		$this->assertStringContainsString( 'data-labmates-from-page="2"', $draw( $page ), 'whether or not the roster is empty' );
		$this->assertStringNotContainsString( 'data-labmates-from-page', $this->visitor_sees() );
		labmates_import( array( 'page' => $page ) );
		$this->assertStringNotContainsString( 'data-labmates-from-page', $draw( $page ) );

		$converted = $this->holding( '<h2>Staff</h2><ul><li><h3>Bea Example</h3><p>Role</p></li></ul>' );
		$this->assertSame( 0, labmates_copy_candidate_count( $converted ) );
	}
}
