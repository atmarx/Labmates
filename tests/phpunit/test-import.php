<?php
/**
 * Stage 4a: the import from Team Members (SPEC §8).  Team Members' code is
 * not loaded here: its data is written as Team Members 5.4.2 writes it, so
 * every test is also the import working with the old plugin switched off.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The import.
 */
class Test_Import extends Labmates_TestCase {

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
	 * An entry as Team Members 5.4.2 saves one: every key, links unset.
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @param array  $more  Keys to change.
	 * @return array
	 */
	private function entry( $first, $last = '', $more = array() ) {
		$entry = array(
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
		return array_merge( $entry, $more );
	}

	/**
	 * A team, as Team Members keeps one: a post of its own type, with its
	 * people in one array.
	 *
	 * @param string $title   Its name.
	 * @param array  $entries Its people.
	 * @param string $status  Its status.
	 * @param int    $author  Who wrote it; the current user if 0.
	 * @return int
	 */
	private function team( $title, $entries, $status = 'publish', $author = 0 ) {
		$id = wp_insert_post(
			array(
				'post_type'   => 'tmm',
				'post_status' => $status,
				'post_title'  => $title,
				'post_name'   => sanitize_title( $title ),
				'post_author' => $author ? $author : get_current_user_id(),
			)
		);
		update_post_meta( $id, '_tmm_head', wp_slash( $entries ) );
		return $id;
	}

	/**
	 * A page or post holding a team's shortcode, as an editor pastes it.
	 *
	 * @param int    $team   The team.
	 * @param string $status The page's status.
	 * @param array  $more   Other fields.
	 * @return int
	 */
	private function placed( $team, $status = 'publish', $more = array() ) {
		return wp_insert_post(
			array_merge(
				array(
					'post_type'    => 'page',
					'post_status'  => $status,
					'post_title'   => 'Our team',
					'post_content' => "<!-- wp:shortcode -->\n[tmm name=\"" . get_post_field( 'post_name', $team ) . "\"]\n<!-- /wp:shortcode -->",
				),
				$more
			)
		);
	}

	/**
	 * The person the import made with this name.
	 *
	 * @param string $name Name.
	 * @return WP_Post|null
	 */
	private function made( $name ) {
		$found = get_posts(
			array(
				'post_type'   => 'labmates_person',
				'post_status' => 'any',
				'title'       => $name,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * How many people there are, in any status, the bin included.
	 *
	 * @return int
	 */
	private function people() {
		return count(
			get_posts(
				array(
					'post_type'      => 'labmates_person',
					'post_status'    => array( 'publish', 'draft', 'trash', 'auto-draft', 'private', 'pending', 'future' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			)
		);
	}

	/**
	 * Everything in the database and the uploads folder, as fingerprints.
	 *
	 * @return array
	 */
	private function snapshot() {
		global $wpdb;
		$shot = array();
		foreach ( array( 'posts', 'postmeta', 'terms', 'term_taxonomy', 'term_relationships', 'termmeta', 'options' ) as $table ) {
			$shot[ $table ] = md5( wp_json_encode( $wpdb->get_results( "SELECT * FROM {$wpdb->$table}", ARRAY_N ) ) ); // phpcs:ignore WordPress.DB
		}
		$dir   = wp_upload_dir()['basedir'];
		$files = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$files[ (string) $file ] = md5_file( (string) $file );
		}
		ksort( $files );
		$shot['files'] = $files;
		return $shot;
	}

	/**
	 * Rule 1: each placement that counts, and each that does not.
	 */
	public function test_rule_1_shown_only_where_the_server_sees_a_public_page() {
		$cases = array(
			'Draft Team'    => array( 'draft', 'publish', array(), false ),
			'Lonely Team'   => array( 'publish', null, array(), false ),
			'Drafted Page'  => array( 'publish', 'draft', array(), false ),
			'Private Page'  => array( 'publish', 'private', array(), false ),
			'Locked Page'   => array( 'publish', 'publish', array( 'post_password' => 'example' ), false ),
			'Binned Page'   => array( 'publish', 'trash', array(), false ),
			'Public Page'   => array( 'publish', 'publish', array(), true ),
			'Public Post'   => array( 'publish', 'publish', array( 'post_type' => 'post' ), true ),
			'Classic Page'  => array( 'publish', 'publish', array( 'post_content' => '<p>Meet us.</p> [tmm name="classic-page"]' ), true ),
			'Escaped Page'  => array( 'publish', 'publish', array( 'post_content' => 'Type [[tmm name="escaped-page"]] to show a team.' ), false ),
			'Other Name'    => array( 'publish', 'publish', array( 'post_content' => '[tmm name="somebody-else"]' ), false ),
			'Unnamed Code'  => array( 'publish', 'publish', array( 'post_content' => '[tmm]' ), false ),
			'Reusable Team' => array( 'publish', 'publish', array( 'post_type' => 'wp_block' ), false ),
		);
		foreach ( $cases as $title => $case ) {
			$team = $this->team( $title, array( $this->entry( 'Member of', $title ) ), $case[0] );
			if ( null !== $case[1] ) {
				$this->placed( $team, $case[1], $case[2] );
			}
		}
		// Placed by a widget: the import cannot tell, so hidden.
		$widget = $this->team( 'Widget Team', array( $this->entry( 'Member of', 'Widget Team' ) ) );
		update_option( 'widget_text', array( 2 => array( 'text' => '[tmm name="widget-team"]' ) ) );
		$cases['Widget Team'] = array( 'publish', null, array(), false );

		$list = labmates_import();

		foreach ( $cases as $title => $case ) {
			$person = $this->made( "Member of $title" );
			$this->assertNotNull( $person, $title );
			if ( $case[3] ) {
				$this->assertSame( 'publish', $person->post_status, $title );
				$this->assertSame( 'carried', labmates_listing_basis( $person ), $title );
				$this->assertTrue( labmates_may_show( $person ), $title );
				$this->assertContains( "Member of $title", $list['shown'], $title );
			} else {
				$this->assertSame( 'draft', $person->post_status, $title );
				$this->assertSame( '', labmates_listing_basis( $person ), "$title: nothing recorded" );
				$this->assertSame( '', (string) get_post_meta( $person->ID, 'labmates_listed_ok_date', true ), $title );
				$this->assertContains( "Member of $title", $list['hidden'], $title );
			}
		}
		$this->assertStringContainsString( 'Member of Public Page', $this->visitor_sees() );
		$this->assertStringNotContainsString( 'Member of Private Page', $this->visitor_sees() );
		$this->assertGreaterThan( 0, $widget );
	}

	/**
	 * Rule 7: the record says what it was earned from, team and place.
	 */
	public function test_rule_7_the_record_names_the_team_and_the_entry() {
		$team = $this->team( 'Lab', array( $this->entry( 'Ada', 'Example' ), $this->entry( 'Bo', 'Example' ) ) );
		$this->placed( $team );
		labmates_import();
		$bo = $this->made( 'Bo Example' );
		$this->assertSame( 'team-members', get_post_meta( $bo->ID, 'labmates_listed_ok_source', true ) );
		$this->assertSame( "$team:2", get_post_meta( $bo->ID, 'labmates_listed_ok_entry', true ) );
		$said = $this->rest( 'GET', "/wp/v2/labmates_person/{$bo->ID}", array( 'context' => 'edit' ) )->get_data()['labmates_agreement'];
		$this->assertSame(
			array(
				'source' => 'team-members',
				'entry'  => array( $team, 2 ),
			),
			$said['carried_from']
		);
		$this->assertTrue( $said['carried'] );
		$this->assertFalse( $said['listed'] );
	}

	/**
	 * What an entry becomes, and rule 3: nothing more visible than it was.
	 */
	public function test_rule_3_nothing_becomes_more_visible_than_it_was() {
		$team = $this->team(
			'Graduate Students',
			array(
				$this->entry(
					'Cy',
					'Example',
					array(
						'_tmm_job'       => '<strong>PhD</strong> student',
						'_tmm_desc'      => '<p>Works on <em>things</em>.</p> [gallery ids="1"]',
						'_tmm_photo_url' => 'https://example.org/cy-elsewhere',
						'_tmm_sc_type1'  => 'email',
						'_tmm_sc_url1'   => 'cy@example.org',
						'_tmm_sc_type2'  => 'phone',
						'_tmm_sc_url2'   => '+1 555 0100',
						'_tmm_sc_type3'  => 'linkedin',
						'_tmm_sc_url3'   => 'https://www.linkedin.com/in/cy-example',
					)
				),
				// A link with no kind chosen: Team Members does not draw it.
				$this->entry(
					'Di',
					'Example',
					array(
						'_tmm_sc_type1' => 'nada',
						'_tmm_sc_url1'  => 'https://example.org/di',
						'_tmm_sc_type2' => 'website',
						'_tmm_sc_url2'  => 'https://example.org/di-site',
					)
				),
				// Written by some other version, with a key 5.4.2 never writes:
				// whether it was drawn cannot be told, so they arrive hidden.
				$this->entry( 'Eve', 'Example', array( '_tmm_hide' => 'yes' ) ),
			)
		);
		$this->placed( $team );
		labmates_import();

		$cy = $this->made( 'Cy Example' );
		$this->assertSame( 'PhD student', get_post_meta( $cy->ID, 'labmates_role', true ) );
		$this->assertSame( 'Works on things.', $cy->post_excerpt );
		$this->assertSame( 'cy@example.org', get_post_meta( $cy->ID, 'labmates_email', true ), 'stored' );
		$this->assertFalse( (bool) get_post_meta( $cy->ID, 'labmates_show_email', true ), 'not shown' );
		$this->assertFalse( (bool) get_post_meta( $cy->ID, 'labmates_own_page', true ), 'no page of their own' );
		$this->assertSame(
			array(
				array(
					'kind' => 'linkedin',
					'url'  => 'https://www.linkedin.com/in/cy-example',
				),
			),
			get_post_meta( $cy->ID, 'labmates_links', true ),
			'no phone, no link on the photo'
		);
		$this->assertSame( 'graduate-students', wp_get_object_terms( $cy->ID, 'labmates_section' )[0]->slug, 'a section with the same name' );
		$html = $this->visitor_sees();
		$this->assertStringNotContainsString( 'cy@example.org', $html );
		$this->assertStringNotContainsString( '555', $html );

		$di = $this->made( 'Di Example' );
		$this->assertSame( array( 'https://example.org/di-site' ), wp_list_pluck( get_post_meta( $di->ID, 'labmates_links', true ), 'url' ) );

		$eve = $this->made( 'Eve Example' );
		$this->assertSame( 'draft', $eve->post_status );
		$this->assertSame( '', labmates_listing_basis( $eve ) );
	}

	/**
	 * Teams become sections, a new one in the teams' order; order kept.
	 */
	public function test_each_team_becomes_a_section_in_order() {
		$first  = $this->team( 'Visiting Scholars', array( $this->entry( 'Zed', 'Example' ), $this->entry( 'Amy', 'Example' ) ) );
		$second = $this->team( 'Technicians', array( $this->entry( 'Max', 'Example' ) ) );
		$this->placed( $first );
		$this->placed( $second );
		labmates_import();
		$visiting = get_term_by( 'name', 'Visiting Scholars', 'labmates_section' );
		$techs    = get_term_by( 'name', 'Technicians', 'labmates_section' );
		$this->assertNotFalse( $visiting );
		$this->assertLessThan( (int) get_term_meta( $techs->term_id, 'labmates_order', true ), (int) get_term_meta( $visiting->term_id, 'labmates_order', true ) );
		$this->assertLessThan( $this->made( 'Amy Example' )->menu_order, $this->made( 'Zed Example' )->menu_order );
		$this->assertSame( $techs->term_id, wp_get_object_terms( $this->made( 'Max Example' )->ID, 'labmates_section' )[0]->term_id );
	}

	/**
	 * Photo, theirs alone: marked, cleaned as an upload is, recorded.
	 */
	public function test_a_picture_nothing_else_uses_is_taken_marked_and_cleaned() {
		$photo                         = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 600, 750 ) );
		$meta                          = wp_get_attachment_metadata( $photo );
		$meta['image_meta']['caption'] = 'At home';
		wp_update_attachment_metadata( $photo, $meta );
		$this->assertTrue( $this->has_location( get_attached_file( $photo ) ), 'the fixture has one' );
		$team = $this->team( 'Lab', array( $this->entry( 'Fay', 'Example', array( '_tmm_photo' => wp_get_attachment_url( $photo ) ) ) ) );
		wp_update_post(
			array(
				'ID'          => $photo,
				'post_parent' => $team,
			)
		); // Uploaded while editing the team (stage 4a-fix).
		$this->placed( $team );

		$list = labmates_import();

		$fay = $this->made( 'Fay Example' );
		$this->assertSame( $photo, (int) get_post_thumbnail_id( $fay ) );
		$this->assertTrue( labmates_photo_is_owned_by( $photo, $fay->ID ), 'marked theirs' );
		$this->assertSame( $photo, labmates_photo_agreed( $fay ), 'the record names it' );
		$this->assertSame( 'carried', get_post_meta( $fay->ID, 'labmates_photo_ok_how', true ) );
		foreach ( $this->files_of( $photo ) as $file ) {
			$this->assertFalse( $this->has_location( $file ), $file );
		}
		$this->assertSame( '', wp_get_attachment_metadata( $photo )['image_meta']['caption'], 'as image-metadata.php does' );
		$this->assertSame( 'Fay Example', $list['taken'][0]['person'] );
		$this->assertTrue( $list['taken'][0]['checked'] );
	}

	/**
	 * Fingerprints of a picture: every file, its row and its fields.
	 *
	 * @param int $photo Attachment ID.
	 * @return array
	 */
	private function picture( $photo ) {
		return array(
			array_map( 'md5_file', $this->files_of( $photo ) ),
			get_post( $photo, ARRAY_A ),
			get_post_meta( $photo ),
		);
	}

	/**
	 * Photo, used elsewhere: left byte for byte and field for field, set,
	 * recorded, and listed with what to do.
	 */
	public function test_a_picture_used_elsewhere_is_left_as_it_was() {
		$photo = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 600, 750 ) );
		$this->placed( 0, 'publish', array( 'post_content' => '<!-- wp:image --><figure class="wp-block-image"><img class="wp-image-' . $photo . '" src="x.jpg" alt=""/></figure><!-- /wp:image -->' ) );
		$before = $this->picture( $photo );
		$team   = $this->team( 'Lab', array( $this->entry( 'Gus', 'Example', array( '_tmm_photo' => wp_get_attachment_url( $photo ) ) ) ) );
		$this->placed( $team );

		$list = labmates_import();

		$gus = $this->made( 'Gus Example' );
		$this->assertSame( $photo, (int) get_post_thumbnail_id( $gus ) );
		$this->assertSame( $photo, labmates_photo_agreed( $gus ) );
		$this->assertFalse( labmates_photo_is_owned_by( $photo, $gus->ID ) );
		$this->assertSame( $before, $this->picture( $photo ), 'byte for byte, field for field' );
		$this->assertSame( 'Gus Example', $list['left'][0]['person'] );
		$words = wp_json_encode( $list['words'] );
		$this->assertStringContainsString( 'may still carry the place it was taken', $words );
		$this->assertStringContainsString( 'upload a copy as their photo', $words );
	}

	/**
	 * Photo, not in this site's library, or not a picture: none, listed,
	 * nothing fetched (set_up fails the test if anything is).
	 */
	public function test_a_photo_not_in_the_library_is_named_and_not_fetched() {
		$text = self::factory()->attachment->create_object(
			'notes.txt',
			0,
			array( 'post_mime_type' => 'text/plain' )
		);
		$team = $this->team(
			'Lab',
			array(
				$this->entry( 'Hal', 'Example', array( '_tmm_photo' => 'https://elsewhere.example/hal.jpg' ) ),
				$this->entry( 'Ivy', 'Example', array( '_tmm_photo' => wp_get_attachment_url( $text ) ) ),
			)
		);
		$this->placed( $team );
		$list = labmates_import();
		foreach ( array( 'Hal Example', 'Ivy Example' ) as $name ) {
			$this->assertSame( 0, (int) get_post_thumbnail_id( $this->made( $name ) ), $name );
		}
		$this->assertSame( array( 'Hal Example', 'Ivy Example' ), wp_list_pluck( $list['missing'], 'person' ) );
		$this->assertSame( 'https://elsewhere.example/hal.jpg', $list['missing'][0]['address'] );
		$this->assertSame( '', (string) get_post_meta( $text, '_labmates_photo_owner', true ) );
	}

	/**
	 * Team Members' data is read, never written.
	 */
	public function test_team_members_data_is_the_same_after() {
		global $wpdb;
		$photo = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ) );
		$team  = $this->team( 'Lab', array( $this->entry( 'Jo', 'Example', array( '_tmm_photo' => wp_get_attachment_url( $photo ) ) ), $this->entry( '' ) ) );
		$this->placed( $team );
		$raw    = fn() => array(
			$wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID", 'tmm' ), ARRAY_A ), // phpcs:ignore WordPress.DB
			$wpdb->get_results( $wpdb->prepare( "SELECT m.* FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = %s ORDER BY m.meta_id", 'tmm' ), ARRAY_A ), // phpcs:ignore WordPress.DB
		);
		$before = $raw();
		labmates_import();
		labmates_import();
		$this->assertSame( $before, $raw() );
	}

	/**
	 * Twice makes nobody twice; deleted for good does not come back.
	 */
	public function test_twice_makes_nobody_twice_and_deleted_stays_deleted() {
		$team = $this->team( 'Lab', array( $this->entry( 'Kim', 'Example' ), $this->entry( 'Lu', 'Example' ), $this->entry( 'Kim', 'Example' ) ) );
		$this->placed( $team );
		$first = labmates_import();
		$this->assertCount( 3, $first['shown'], 'two people may share a name' );
		$this->assertSame( 3, $this->people() );
		$this->assertSame( 0, labmates_import_candidate_count() );

		$again = labmates_import();
		$this->assertSame( array(), $again['shown'] );
		$this->assertSame( 3, $this->people() );

		// Lu asked to be removed.
		wp_delete_post( $this->made( 'Lu Example' )->ID, true );
		labmates_import();
		$this->assertNull( $this->made( 'Lu Example' ) );

		// What is kept is not a list of names.
		// Everything remembered but the key, which is random letters and can spell a short name by chance.
		$kept = wp_json_encode( array_diff_key( (array) get_option( 'labmates_imported' ), array( 'key' => 1 ) ) );
		foreach ( array( 'Kim', 'Lu', 'Example' ) as $word ) {
			$this->assertStringNotContainsString( $word, $kept );
		}

		// Reordered in Team Members: nobody new.  Renamed: they are new to us.
		update_post_meta( $team, '_tmm_head', array( $this->entry( 'Lu', 'Example' ), $this->entry( 'Kim', 'Example' ), $this->entry( 'Kim', 'Example' ) ) );
		$this->assertSame( array(), labmates_import()['shown'] );
		update_post_meta( $team, '_tmm_head', array( $this->entry( 'Lu', 'Example' ), $this->entry( 'Kimberly', 'Example' ), $this->entry( 'Kim', 'Example' ) ) );
		$this->assertSame( array( 'Kimberly Example' ), labmates_import()['later'], 'hidden since stage 4a-fix: a second pass shows nobody' );

		// Deliberately, from the command only: bring Lu back, hidden (stage 4a-fix).
		$this->assertSame( array( 'Lu Example' ), labmates_import( array( 'again' => "$team:1" ) )['later'] );
	}

	/**
	 * A dry run writes nothing at all: no person, field, section, option or file.
	 */
	public function test_a_dry_run_writes_nothing() {
		$photo = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ) );
		$team  = $this->team( 'A New Section', array( $this->entry( 'Mo', 'Example', array( '_tmm_photo' => wp_get_attachment_url( $photo ) ) ), $this->entry( 'Ned', 'Example' ) ) );
		wp_update_post(
			array(
				'ID'          => $photo,
				'post_parent' => $team,
			)
		); // Uploaded while editing the team (stage 4a-fix).
		$this->placed( $team );
		delete_option( 'labmates_imported' );
		$before = $this->snapshot();
		$list   = labmates_import( array( 'dry' => true ) );
		$this->assertSame( $before, $this->snapshot() );
		$this->assertSame( array( 'Mo Example', 'Ned Example' ), $list['shown'], 'it says what would happen' );
		$this->assertSame( 'Mo Example', $list['taken'][0]['person'] );
		$this->assertTrue( $list['dry'] );
		$this->assertSame( 2, labmates_import_candidate_count() );
	}

	/**
	 * A stranger's text, every way it can be wrong.
	 */
	public function test_hostile_entries_arrive_as_plain_text() {
		$script = '<script>alert(1)</script>';
		$team   = $this->team(
			'Lab' . $script,
			array(
				$this->entry( str_repeat( 'N', 5000 ), '' ),
				$this->entry(
					'Ola' . $script,
					'Example' . $script,
					array(
						'_tmm_job'      => $script . 'Role',
						'_tmm_desc'     => $script . 'Blurb',
						'_tmm_photo'    => 'javascript:alert(1)',
						'_tmm_sc_type1' => 'website',
						'_tmm_sc_url1'  => 'javascript:alert(1)',
						'_tmm_sc_type2' => 'customlink',
						'_tmm_sc_url2'  => 'data:text/html,<script>alert(1)</script>',
						'_tmm_sc_type3' => 'email',
						'_tmm_sc_url3'  => '"><script>@example.org',
					)
				),
				$this->entry(
					array( 'Pat' ),
					array( 'x' => 'y' ),
					array(
						'_tmm_job'      => array( 'z' ),
						'_tmm_sc_type1' => array( 'website' ),
					)
				),
				'not an entry',
				$this->entry( '', '', array( '_tmm_job' => 'Nobody' ) ),
			)
		);
		$this->placed( $team );
		$list = labmates_import();

		$people = get_posts(
			array(
				'post_type'   => 'labmates_person',
				'post_status' => 'any',
			)
		);
		$this->assertCount( 2, $people );
		foreach ( $people as $person ) {
			$this->assertLessThanOrEqual( 200, mb_strlen( $person->post_title ) );
			$all = wp_json_encode( array( $person->post_title, $person->post_excerpt, get_post_meta( $person->ID ) ) );
			$this->assertStringNotContainsString( '<script', $all );
			$this->assertStringNotContainsString( 'javascript:', $all );
			$this->assertStringNotContainsString( 'data:text', $all );
		}
		$ola = $this->made( 'Ola Example' );
		$this->assertNotNull( $ola );
		$this->assertSame( 'Role', get_post_meta( $ola->ID, 'labmates_role', true ) );
		$this->assertSame( 'Blurb', $ola->post_excerpt );
		$this->assertSame( array(), get_post_meta( $ola->ID, 'labmates_links', true ) );
		$this->assertSame( '', get_post_meta( $ola->ID, 'labmates_email', true ) );
		$this->assertStringNotContainsString( '<script', wp_json_encode( $list ) );
		$this->assertNotFalse( get_term_by( 'name', 'Lab', 'labmates_section' ), 'the team\'s name, as text' );
		$this->assertCount( 3, $list['skipped'], 'an array for a name, not an entry, no name' );
	}

	/**
	 * A team of two thousand: a ceiling a run, and the next run continues.
	 */
	public function test_a_team_of_two_thousand_is_brought_in_a_hundred_at_a_time() {
		$entries = array();
		for ( $i = 1; $i <= 2000; $i++ ) {
			$entries[] = $this->entry( "Member $i", 'Example' );
		}
		$this->placed( $this->team( 'Huge', $entries ) );
		$first = labmates_import();
		$this->assertCount( 100, $first['shown'] );
		$this->assertSame( 1900, $first['more'] );
		$this->assertStringContainsString( '1900', wp_json_encode( $first['words'] ) );
		$second = labmates_import();
		$this->assertSame( 'Member 101 Example', $second['shown'][0] );
		$this->assertSame( 1800, $second['more'] );
	}

	/**
	 * Rule 4, built in stage 2, holds for someone imported.
	 */
	public function test_rule_4_a_new_fact_asks_for_the_tick_a_move_does_not() {
		$this->placed( $this->team( 'Lab', array( $this->entry( 'Quin', 'Example', array( '_tmm_desc' => 'Before.' ) ) ) ) );
		labmates_import();
		$quin = $this->made( 'Quin Example' )->ID;
		$send = function ( $body ) use ( $quin ) {
			$request = new WP_REST_Request( 'POST', "/wp/v2/labmates_person/$quin" );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
			return rest_do_request( $request );
		};
		$this->assertSame( 'labmates_listing_agreement_required', $send( array( 'excerpt' => 'After.' ) )->get_data()['code'] );
		$this->assertSame( 'labmates_listing_agreement_required', $send( array( 'meta' => array( 'labmates_role' => 'New' ) ) )->get_data()['code'] );
		$this->assertSame(
			200,
			$send(
				array(
					'menu_order'       => 9,
					'labmates_section' => array( $this->section( 'staff' )->term_id ),
				)
			)->get_status()
		);
		$this->assertSame( 'carried', labmates_listing_basis( $quin ) );
		$this->assertSame( 'Before.', get_post_field( 'post_excerpt', $quin ) );
	}

	/**
	 * The route: who may run it, and it is there only with something to bring.
	 */
	public function test_the_route_is_for_managers_and_only_with_data() {
		global $wp_rest_server; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own.
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a fresh server registers the routes again.
		$this->assertArrayHasKey( '/labmates/v1/import', rest_get_server()->get_routes(), 'there with no data too (stage 4b: any page may hold a copy)' );
		$this->assertSame( array(), $this->rest( 'POST', '/labmates/v1/import' )->get_data()['shown'], 'and brings nobody' );

		$this->placed( $this->team( 'Lab', array( $this->entry( 'Ray', 'Example' ) ) ) );
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a fresh server registers the routes again.
		$this->assertArrayHasKey( '/labmates/v1/import', rest_get_server()->get_routes() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'POST', '/labmates/v1/import' )->get_status() );
		foreach ( array( 'subscriber', 'author' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( 403, $this->rest( 'POST', '/labmates/v1/import' )->get_status(), $role );
		}
		$this->assertSame( 0, $this->people() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$dry = $this->rest( 'POST', '/labmates/v1/import', array( 'dry' => true ) );
		$this->assertSame( 200, $dry->get_status() );
		$this->assertSame( 0, $this->people() );
		$done = $this->rest( 'POST', '/labmates/v1/import' );
		$this->assertSame( array( 'Ray Example' ), $done->get_data()['shown'] );
		$this->assertSame( 400, $this->rest( 'POST', '/labmates/v1/import', array( 'dry' => 'maybe' ) )->get_status() );
		$wp_rest_server = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a fresh server registers the routes again.
	}

	/**
	 * Rule 5: the closing list names everyone and every picture, in an
	 * editor's words.
	 */
	public function test_rule_5_the_closing_list_names_every_part() {
		$own  = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ) );
		$used = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ) );
		update_option( 'site_icon', $used );
		$lab = $this->team(
			'Lab',
			array(
				$this->entry( 'Sal', 'Example', array( '_tmm_photo' => wp_get_attachment_url( $own ) ) ),
				$this->entry( 'Tam', 'Example', array( '_tmm_photo' => wp_get_attachment_url( $used ) ) ),
				$this->entry( 'Uma', 'Example', array( '_tmm_photo' => 'https://elsewhere.example/uma.jpg' ) ),
				$this->entry( '' ),
			)
		);
		$this->placed( $lab );
		wp_update_post(
			array(
				'ID'          => $own,
				'post_parent' => $lab,
			)
		); // Uploaded while editing the team (stage 4a-fix).
		$this->team( 'Hidden Team', array( $this->entry( 'Vic', 'Example' ) ), 'draft' );
		$list = labmates_import();

		$this->assertSame( array( 'Sal Example', 'Tam Example', 'Uma Example' ), $list['shown'] );
		$this->assertSame( array( 'Vic Example' ), $list['hidden'] );
		$this->assertSame( 'Sal Example', $list['taken'][0]['person'] );
		$this->assertSame( 'Tam Example', $list['left'][0]['person'] );
		$this->assertSame( 'Uma Example', $list['missing'][0]['person'] );
		$this->assertSame( 'no_name', $list['skipped'][0]['why'] );
		$this->assertSame( 0, $list['more'] );
		$this->assertFalse( $list['dry'] );

		$words = wp_json_encode( $list['words'] );
		foreach ( array( 'Sal Example', 'Vic Example', 'We could not see that they were on a public page', 'may still carry the place it was taken', 'upload a copy as their photo', 'https:\/\/elsewhere.example\/uma.jpg', 'no name' ) as $said ) {
			$this->assertStringContainsString( $said, $words );
		}
		foreach ( array( 'post', 'meta', 'term', 'shortcode' ) as $word ) {
			$this->assertDoesNotMatchRegularExpression( '/\b' . $word . '/i', wp_json_encode( wp_list_pluck( $list['words'], 'title' ) ) . wp_json_encode( wp_list_pluck( $list['words'], 'note' ) ), $word );
		}
	}

	/**
	 * The People list keeps the job in front of the editor.
	 */
	public function test_the_people_list_says_no_agreement_recorded_and_filters_by_it() {
		$this->placed( $this->team( 'Lab', array( $this->entry( 'Wes', 'Example' ) ) ) );
		labmates_import();
		$wes    = $this->made( 'Wes Example' );
		$agreed = get_post( $this->person( 'Xia Agreed', 'staff' ) );
		$this->assertSame( array( 'shown', 'unagreed' ), labmates_status_tags( $wes ) );
		$this->assertSame( array( 'shown' ), labmates_status_tags( $agreed ) );
		ob_start();
		labmates_list_cell( 'labmates_standing', $wes->ID );
		$this->assertSame( 'Shown · No agreement recorded', ob_get_clean() );
		ob_start();
		labmates_list_filter( 'labmates_person' );
		$this->assertStringContainsString( '<option value="unagreed">Shown · No agreement recorded</option>', ob_get_clean() );
	}

	/**
	 * The empty roster learns the count from the editing drawing itself.
	 */
	public function test_the_empty_roster_is_told_how_many_are_waiting() {
		$this->assertStringNotContainsString( 'data-labmates-import', $this->rendered()->get_data()['rendered'] );
		$this->team( 'Lab', array( $this->entry( 'Yan', 'Example' ), $this->entry( 'Zoe', 'Example' ), $this->entry( '' ) ) );
		$this->assertStringContainsString( 'data-labmates-import="2"', $this->rendered()->get_data()['rendered'] );
		$this->assertStringNotContainsString( 'data-labmates-import', $this->visitor_sees() );
		labmates_import();
		$this->assertStringNotContainsString( 'data-labmates-import', $this->rendered()->get_data()['rendered'] );
	}

	/**
	 * Rule 6: delete for good works on them as on anyone, photo and all.
	 */
	public function test_rule_6_delete_for_good_takes_their_own_photo() {
		$photo = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ) );
		$team  = $this->team( 'Lab', array( $this->entry( 'Abe', 'Example', array( '_tmm_photo' => wp_get_attachment_url( $photo ) ) ) ) );
		wp_update_post(
			array(
				'ID'          => $photo,
				'post_parent' => $team,
			)
		); // Uploaded while editing the team (stage 4a-fix).
		$this->placed( $team );
		labmates_import();
		$this->assertSame( 200, $this->rest( 'DELETE', '/wp/v2/labmates_person/' . $this->made( 'Abe Example' )->ID, array( 'force' => true ) )->get_status() );
		$this->assertNull( get_post( $photo ) );
	}

	/**
	 * A user of a kind: a manager (an Editor), an Author, one since deleted,
	 * or an Editor since demoted (call demote() after their posts exist).
	 *
	 * @param string $kind manager, author, deleted or demoted.
	 * @return int
	 */
	private function user( $kind ) {
		$id = self::factory()->user->create( array( 'role' => 'author' === $kind ? 'author' : 'editor' ) );
		if ( 'deleted' === $kind ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $id );
		}
		return $id;
	}

	/**
	 * The security finding, exactly: an Author's team and an Author's post;
	 * the site's header picture, used only through a theme setting, with a
	 * location in it.  An Editor brings Team Members in, then deletes the
	 * stranger for good.
	 */
	public function test_the_finding_an_authors_team_shows_nobody_and_takes_no_picture() {
		$header = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 600, 200 ) );
		set_theme_mod( 'header_image', wp_get_attachment_url( $header ) );
		set_theme_mod(
			'header_image_data',
			(object) array(
				'attachment_id' => $header,
				'url'           => wp_get_attachment_url( $header ),
			)
		);
		$this->assertTrue( $this->has_location( get_attached_file( $header ) ), 'the fixture has one' );
		$this->assertSame( array(), labmates_photo_other_uses( $header, 0 ), 'a theme setting is not seen' );
		$before = $this->picture( $header );
		$author = $this->user( 'author' );
		$team   = $this->team( 'Friends', array( $this->entry( 'Ivy', 'Invented', array( '_tmm_photo' => wp_get_attachment_url( $header ) ) ) ), 'publish', $author );
		$this->placed(
			$team,
			'publish',
			array(
				'post_type'   => 'post',
				'post_author' => $author,
			)
		);

		$list = labmates_import();

		$ivy = $this->made( 'Ivy Invented' );
		$this->assertSame( 'draft', $ivy->post_status );
		$this->assertSame( '', labmates_listing_basis( $ivy ), 'no record' );
		$this->assertSame( '', (string) get_post_meta( $ivy->ID, 'labmates_listed_ok_date', true ) );
		$this->assertSame( array( 'Ivy Invented' ), $list['hidden'] );
		$this->assertSame( array(), $list['taken'] );
		$this->assertSame( '', (string) get_post_meta( $header, '_labmates_photo_owner', true ), 'no owner mark' );
		$this->assertSame( $before, $this->picture( $header ), 'byte for byte, field for field' );

		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/labmates_person/{$ivy->ID}", array( 'force' => true ) )->get_status() );
		$this->assertNotNull( get_post( $header ), 'still in the library' );
		$this->assertSame( $before, $this->picture( $header ) );
		$this->assertSame( wp_get_attachment_url( $header ), get_theme_mod( 'header_image' ) );
	}

	/**
	 * Rule 1's new half: the team's author and a placing page's author must
	 * each be able to manage people, asked at the time of the import.
	 */
	public function test_shown_only_where_managers_wrote_the_team_and_the_page() {
		$kinds   = array( 'manager', 'author', 'deleted', 'demoted' );
		$users   = array();
		$expects = array();
		foreach ( $kinds as $kind ) {
			$users[ $kind ] = $this->user( $kind );
		}
		foreach ( $kinds as $by_team ) {
			foreach ( $kinds as $by_page ) {
				$title = "Team $by_team $by_page";
				$team  = $this->team( $title, array( $this->entry( 'Member of', $title ) ), 'publish', $users[ $by_team ] );
				$this->placed( $team, 'publish', array( 'post_author' => $users[ $by_page ] ) );
				$expects[ $title ] = 'manager' === $by_team && 'manager' === $by_page;
			}
		}
		$both = $this->team( 'Team Both', array( $this->entry( 'Member of', 'Team Both' ) ), 'publish', $users['manager'] );
		$this->placed(
			$both,
			'publish',
			array(
				'post_type'   => 'post',
				'post_author' => $users['author'],
			)
		);
		$this->placed( $both, 'publish', array( 'post_author' => $users['manager'] ) );
		$expects['Team Both'] = true;
		( new WP_User( $users['demoted'] ) )->set_role( 'author' );

		$list = labmates_import();

		foreach ( $expects as $title => $shown ) {
			$person = $this->made( "Member of $title" );
			$this->assertSame( $shown ? 'publish' : 'draft', $person->post_status, $title );
			$this->assertSame( $shown ? 'carried' : '', labmates_listing_basis( $person ), $title );
			$this->assertContains( "Member of $title", $list[ $shown ? 'shown' : 'hidden' ], $title );
		}
	}

	/**
	 * A team with one entry whose photo is a picture uploaded while editing
	 * that team (attached to it), or not.
	 *
	 * @param string   $title  The team's name.
	 * @param int|null $owner  The picture's parent: null for the team itself.
	 * @return array{0:int,1:int} The team and the picture.
	 */
	private function team_with_picture( $title, $owner = null ) {
		$team  = $this->team( $title, array() );
		$photo = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ), $owner ?? $team );
		update_post_meta( $team, '_tmm_head', array( $this->entry( 'Pic', $title, array( '_tmm_photo' => wp_get_attachment_url( $photo ) ) ) ) );
		$this->placed( $team );
		return array( $team, $photo );
	}

	/**
	 * Rule 2 of this stage: a picture is taken only if attached to the very
	 * team, the team's people arrive shown, and nothing else uses it.  A
	 * typed address is not enough, whoever typed it.
	 */
	public function test_the_last_to_save_a_team_or_its_page_must_also_be_someone_who_may() {
		// Not a state WordPress's own roles allow (an Author cannot save
		// into an Editor's team or page), which is the point: where a trace
		// says someone who may not manage people saved it last, it is not
		// counted, however that came about.
		$author = $this->user( 'author' );

		$saved = $this->team( 'Saved By Another', array( $this->entry( 'Tess', 'Saved' ) ) );
		$this->placed( $saved );
		update_post_meta( $saved, '_edit_last', $author );

		$revised = $this->team( 'Page Revised', array( $this->entry( 'Rhys', 'Revised' ) ) );
		$page    = $this->placed( $revised );
		wp_insert_post(
			array(
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $page,
				'post_author' => $author,
				'post_title'  => 'Revised',
				'post_name'   => $page . '-revision-v1',
			)
		);

		$kept = $this->team( 'Kept', array( $this->entry( 'Kit', 'Kept' ) ) );
		$this->placed( $kept );

		labmates_import();

		$this->assertSame( 'draft', $this->made( 'Tess Saved' )->post_status, 'the team was last saved by someone who may not' );
		$this->assertSame( 'draft', $this->made( 'Rhys Revised' )->post_status, 'the page was last revised by someone who may not' );
		$this->assertSame( 'publish', $this->made( 'Kit Kept' )->post_status, 'written and last saved by someone who may' );
	}

	/**
	 * Where anyone may edit other people's posts or pages without being
	 * allowed to manage people, the import cannot know whose doing a public
	 * page is: publishing a manager's draft over REST leaves no revision and
	 * no "last saved by", and with revisions off an edit leaves none either.
	 * So nobody arrives shown, and the list says why.
	 *
	 * @dataProvider sites_where_others_may_edit
	 * @param callable $arrange Makes the site so.
	 */
	public function test_where_someone_who_may_not_manage_people_can_edit_pages_nobody_arrives_shown( $arrange ) {
		$arrange();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$team = $this->team( 'All Theirs', array( $this->entry( 'Una', 'Theirs' ) ), 'publish', $admin );
		$this->placed( $team, 'publish', array( 'post_author' => $admin ) );

		$list = labmates_import();

		$this->assertSame( 'draft', $this->made( 'Una Theirs' )->post_status );
		$this->assertSame( '', labmates_listing_basis( $this->made( 'Una Theirs' ) ) );
		$this->assertSame( array(), $list['shown'] );
		$this->assertContains( 'On this site people who may not manage people can edit its pages, so nobody was brought in shown.', wp_list_pluck( $list['words'], 'note' ) );
		remove_role( 'labmates_odd' );
	}

	/**
	 * Two such sites.
	 *
	 * @return array[]
	 */
	public function sites_where_others_may_edit() {
		return array(
			'only administrators manage people' => array( static fn() => add_filter( 'labmates_manage_capability', static fn() => 'manage_options' ) ),
			'a role made by hand'               => array(
				static fn() => add_role(
					'labmates_odd',
					'Odd',
					array(
						'read'              => true,
						'edit_posts'        => true,
						'edit_others_posts' => true,
					)
				),
			),
		);
	}

	public function test_a_picture_someone_else_uploaded_and_attached_is_not_taken() {
		// Anyone who may edit a picture may point it at any post, so an Author
		// can attach their own upload to a manager's team.
		$author               = $this->user( 'author' );
		list( $team, $photo ) = $this->team_with_picture( 'Borrowed' );
		wp_update_post(
			array(
				'ID'          => $photo,
				'post_author' => $author,
			)
		);
		$before = $this->picture( $photo );

		$list = labmates_import();

		$this->assertSame( array(), $list['taken'] );
		$this->assertSame( array( 'Pic Borrowed' ), wp_list_pluck( $list['left'], 'person' ) );
		$this->assertSame( $before, $this->picture( $photo ), 'byte for byte, field for field' );
		$this->assertFalse( labmates_photo_is_owned_by( $photo, $this->made( 'Pic Borrowed' )->ID ) );
	}

	public function test_a_picture_is_taken_only_if_attached_to_that_team() {
		$loose = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ) );
		$team  = $this->team( 'Typed', array( $this->entry( 'Pic', 'Typed', array( '_tmm_photo' => wp_get_attachment_url( $loose ) ) ) ) );
		$this->placed( $team );
		list( , $attached )  = $this->team_with_picture( 'Attached' );
		$other               = $this->team( 'Another', array() );
		list( , $elsewhere ) = $this->team_with_picture( 'Elsewhere', $other );
		list( , $used )      = $this->team_with_picture( 'Used' );
		$this->placed( 0, 'publish', array( 'post_content' => '<!-- wp:image --><figure class="wp-block-image"><img class="wp-image-' . $used . '" src="x.jpg" alt=""/></figure><!-- /wp:image -->' ) );
		$hidden = $this->team( 'Unplaced', array() );
		$quiet  = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ), $hidden );
		update_post_meta( $hidden, '_tmm_head', array( $this->entry( 'Pic', 'Unplaced', array( '_tmm_photo' => wp_get_attachment_url( $quiet ) ) ) ) );
		$before = array_map( array( $this, 'picture' ), compact( 'loose', 'elsewhere', 'used', 'quiet' ) );

		$list = labmates_import();

		$this->assertSame( array( 'Pic Attached' ), wp_list_pluck( $list['taken'], 'person' ) );
		$this->assertTrue( labmates_photo_is_owned_by( $attached, $this->made( 'Pic Attached' )->ID ) );
		$this->assertSame( $attached, labmates_photo_agreed( $this->made( 'Pic Attached' ) ), 'recorded' );
		foreach ( $this->files_of( $attached ) as $file ) {
			$this->assertFalse( $this->has_location( $file ), $file );
		}
		$this->assertSame( array( 'Pic Typed', 'Pic Elsewhere', 'Pic Used', 'Pic Unplaced' ), wp_list_pluck( $list['left'], 'person' ) );
		$this->assertSame( $before, array_map( array( $this, 'picture' ), compact( 'loose', 'elsewhere', 'used', 'quiet' ) ), 'byte for byte, field for field' );
		$this->assertSame( $loose, (int) get_post_thumbnail_id( $this->made( 'Pic Typed' ) ), 'still set as their photo' );
	}

	/**
	 * A code inside an HTML comment is never run, nor one a code block
	 * escaped; one in a <pre> or <code> is run by WordPress, so it counts.
	 */
	public function test_a_code_wordpress_would_not_run_is_not_a_placement() {
		$cases = array(
			'In Comment'   => array( '<!-- [tmm name="in-comment"] -->', false ),
			'In Delimiter' => array( '<!-- wp:paragraph {"note":"[tmm name="in-delimiter"]"} --><p>Hi</p><!-- /wp:paragraph -->', false ),
			'Unclosed'     => array( '<p>Hi</p><!-- [tmm name="unclosed"]', false ),
			'Code Block'   => array( '<!-- wp:code --><pre class="wp-block-code"><code>&#91;tmm name="code-block"]</code></pre><!-- /wp:code -->', false ),
			'In Pre'       => array( '<pre>[tmm name="in-pre"]</pre>', true ),
			'In Code'      => array( '<p><code>[tmm name="in-code"]</code></p>', true ),
		);
		foreach ( $cases as $title => $case ) {
			$this->placed( $this->team( $title, array( $this->entry( 'Member of', $title ) ) ), 'publish', array( 'post_content' => $case[0] ) );
		}
		$list = labmates_import();
		foreach ( $cases as $title => $case ) {
			$this->assertContains( "Member of $title", $list[ $case[1] ? 'shown' : 'hidden' ], $title );
		}
	}

	/**
	 * Rule 4 of this stage: once a team has been brought in completely, an
	 * entry of it that turns up new arrives hidden, whatever rule 1 says.
	 */
	public function test_a_second_pass_never_shows_anyone() {
		$entries = array();
		for ( $i = 1; $i <= 150; $i++ ) {
			$entries[] = $this->entry( "Member $i", 'Example' );
		}
		$team = $this->team( 'Lab', $entries );
		$this->placed( $team );
		$this->assertCount( 100, labmates_import( array( 'dry' => true ) )['shown'], 'a dry run is not a pass' );
		$this->assertCount( 100, labmates_import()['shown'] );
		$second = labmates_import();
		$this->assertCount( 50, $second['shown'], 'finishing the first pass is the first pass' );
		$this->assertSame( array(), $second['later'] );

		// Member 3 asked to be removed; then they are retyped in Team Members.
		wp_delete_post( $this->made( 'Member 3 Example' )->ID, true );
		$entries[2] = $this->entry( 'Member Three', 'Example' );
		$entries[]  = $this->entry( 'Newcomer', 'Example' );
		update_post_meta( $team, '_tmm_head', $entries );
		$this->placed( $this->team( 'Visitors', array( $this->entry( 'Guest', 'Example' ) ) ) );

		$later = labmates_import();

		$this->assertSame( array( 'Member Three Example', 'Newcomer Example' ), $later['later'] );
		$this->assertSame( array( 'Guest Example' ), $later['shown'], 'a team first seen now follows rule 1' );
		foreach ( array( 'Member Three Example', 'Newcomer Example' ) as $name ) {
			$this->assertSame( 'draft', $this->made( $name )->post_status, $name );
			$this->assertSame( '', labmates_listing_basis( $this->made( $name ) ), $name );
		}
		$this->assertStringContainsString( 'They were added or renamed in Team Members after it was first brought in.  We cannot tell them from someone who was removed here.', wp_json_encode( $later['words'] ) );
		$this->assertSame( array( 'Member Three Example' ), labmates_import( array( 'again' => "$team:3" ) )['later'], 'not even on purpose' );
	}

	/**
	 * Where each person came from, shown or hidden: a server-only mark.
	 */
	public function test_everyone_brought_in_carries_where_they_came_from() {
		$shown  = $this->team( 'Lab', array( $this->entry( 'Ada', 'Example' ), $this->entry( 'Bo', 'Example' ) ) );
		$hidden = $this->team( 'Drafts', array( $this->entry( 'Cy', 'Example' ) ), 'draft' );
		$this->placed( $shown );
		labmates_import();
		$bo = $this->made( 'Bo Example' )->ID;
		$this->assertStringStartsWith( "$shown:2:", get_post_meta( $bo, 'labmates_tm_from', true ) );
		$this->assertStringStartsWith( "$hidden:1:", get_post_meta( $this->made( 'Cy Example' )->ID, 'labmates_tm_from', true ) );
		$this->assertStringNotContainsString( 'Bo', get_post_meta( $bo, 'labmates_tm_from', true ) );

		$mark = get_post_meta( $bo, 'labmates_tm_from', true );
		$this->assertGreaterThanOrEqual( 400, $this->rest( 'POST', "/wp/v2/labmates_person/$bo", array( 'meta' => array( 'labmates_tm_from' => '1:1:x' ) ) )->get_status() );
		$this->rest( 'POST', "/wp/v2/labmates_person/$bo", array( 'labmates_team_members' => array( 'still' => false ) ) );
		$this->assertSame( $mark, get_post_meta( $bo, 'labmates_tm_from', true ) );
		$this->assertFalse( current_user_can( 'edit_post_meta', $bo, 'labmates_tm_from' ) );
		$this->assertFalse( current_user_can( 'add_post_meta', $bo, 'labmates_tm_from' ) );
		$made = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title' => 'Dee Example',
				'meta'  => array( 'labmates_tm_from' => "$shown:1:x" ),
			)
		);
		$this->assertGreaterThanOrEqual( 400, $made->get_status() );
		$dee = $this->made( 'Dee Example' ); // Core saves the post before it refuses the meta.
		$this->assertSame( '', $dee ? get_post_meta( $dee->ID, 'labmates_tm_from', true ) : '' );
		$this->assertSame( '', get_post_meta( $this->person( 'Eve Example', 'staff' ), 'labmates_tm_from', true ), 'never imported' );
	}

	/**
	 * Delete for good does not reach Team Members, and the person's editing
	 * data and the delete answer say so, naming the pages that still show
	 * the old team to whoever may read them.
	 */
	public function test_deleting_someone_still_in_team_members_says_so() {
		$team = $this->team( 'Lab', array( $this->entry( 'Ada', 'Example' ), $this->entry( 'Bo', 'Example' ), $this->entry( 'Cy', 'Example' ) ) );
		$page = $this->placed( $team, 'publish', array( 'post_title' => 'About us' ) );
		$gone = $this->team( 'Gone', array( $this->entry( 'Di', 'Example' ) ) );
		labmates_import();
		$ids     = array_map( fn( $name ) => $this->made( "$name Example" )->ID, array( 'Ada', 'Bo', 'Cy', 'Di' ) );
		$ids[]   = $this->person( 'Eve Example', 'staff' );
		$said    = fn( $id ) => $this->rest( 'GET', "/wp/v2/labmates_person/$id", array( 'context' => 'edit' ) )->get_data()['labmates_team_members'];
		$still   = array(
			'still'   => true,
			'used_by' => array(
				array(
					'id'    => $page,
					'title' => 'About us',
					'type'  => 'page',
				),
			),
			'others'  => 0,
		);
		$nothing = array(
			'still'   => false,
			'used_by' => array(),
			'others'  => 0,
		);
		$this->assertSame( $still, labmates_team_members_still_listed( $ids[0] ) );
		$this->assertSame( $still, $said( $ids[0] ) );

		// Bo's entry is gone from the team; Di's team is gone; Eve was never imported.
		update_post_meta( $team, '_tmm_head', array( $this->entry( 'Ada', 'Example' ), $this->entry( 'Cy', 'Example' ) ) );
		wp_delete_post( $gone, true );
		foreach ( array( 1, 3, 4 ) as $i ) {
			$this->assertSame( $nothing, $said( $ids[ $i ] ), "person $i" );
			$this->assertSame( $nothing, $this->rest( 'DELETE', "/wp/v2/labmates_person/{$ids[ $i ]}", array( 'force' => true ) )->get_data()['labmates_team_members'], "person $i" );
		}
		$this->assertSame( $still, $this->rest( 'DELETE', "/wp/v2/labmates_person/{$ids[0]}", array( 'force' => true ) )->get_data()['labmates_team_members'] );

		// Named only for whoever may read the page; counted otherwise.
		add_filter( 'map_meta_cap', static fn( $caps, $cap, $user, $args ) => 'read_post' === $cap && (int) ( $args[0] ?? 0 ) === $page ? array( 'do_not_allow' ) : $caps, 10, 4 );
		$this->assertSame(
			array(
				'still'   => true,
				'used_by' => array(),
				'others'  => 1,
			),
			$said( $ids[2] )
		);
		$this->assertNull( $this->rest( 'GET', "/wp/v2/labmates_person/{$ids[2]}" )->get_data()['labmates_team_members'] ?? null, 'not in view context' );
	}

	/**
	 * The closing list names where each shown team was shown, and every page
	 * that still places a team, whoever wrote it.
	 */
	public function test_the_closing_list_names_the_old_teams_pages() {
		$lab    = $this->team( 'Lab', array( $this->entry( 'Ada', 'Example' ) ) );
		$author = $this->user( 'author' );
		$this->placed( $lab, 'publish', array( 'post_title' => 'About us' ) );
		$this->placed(
			$this->team( 'Friends', array( $this->entry( 'Ivy', 'Invented' ) ), 'publish', $author ),
			'publish',
			array(
				'post_title'  => 'Our friends',
				'post_author' => $author,
			)
		);
		$words = labmates_import()['words'];
		$parts = array_column( $words, 'items', 'title' );
		$this->assertSame( array( 'Lab: About us' ), $parts['Shown because they were on these pages'] );
		$this->assertSame( array( 'Lab: About us', 'Friends: Our friends' ), $parts['The old team is still on these pages'] );
		$this->assertStringContainsString( 'Take it off each page, then delete the team in Team Members once you are satisfied.', wp_json_encode( $words ) );
	}
}
