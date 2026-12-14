<?php
/**
 * The plain copy (SPEC §10), server side.  The browser half is tests/e2e.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plain-copy tests.
 */
class Test_Labmates_Copy extends Labmates_TestCase {

	/**
	 * A small invented lab: two sections with people, alumni, a hidden person,
	 * private fields that must stay private.
	 *
	 * @return array<string,int>
	 */
	private function lab() {
		return array(
			'pi'     => $this->person(
				'Ada Testperson',
				'principal-investigator',
				array(
					'labmates_role'       => 'Professor & group lead',
					'labmates_pronouns'   => 'she/her',
					'labmates_email'      => 'ada@example.org',
					'labmates_show_email' => true,
					'labmates_links'      => array(
						array( 'url' => '0000-0002-1825-0097' ),
						array( 'url' => 'https://example.org/ada' ),
					),
					'labmates_listed_ok'  => true,
					'labmates_papers'     => array(
						array(
							'author' => 57,
							'name'   => 'Testperson, A.',
						),
					),
					'_thumbnail_id'       => $this->photo( 'Ada at the bench' ),
				),
				array( 'post_excerpt' => 'Studies imaginary crystals <script>alert(1)</script>.' )
			),
			'grad2'  => $this->person(
				'Zed Madeup',
				'graduate-students',
				array(
					'labmates_role'       => 'PhD candidate',
					'labmates_email'      => 'zed@example.org',
					'labmates_show_email' => false,
				),
				array( 'menu_order' => 2 )
			),
			'grad1'  => $this->person( 'Bea Notreal', 'graduate-students', array( 'labmates_role' => 'PhD student' ), array( 'menu_order' => 1 ) ),
			'hidden' => $this->person( 'Hidden Draftperson', 'staff', array(), array( 'post_status' => 'draft' ) ),
			'old'    => $this->person(
				'Cy Formerly',
				'postdoctoral-researchers',
				array(
					'labmates_status'      => 'alumni',
					'labmates_year_joined' => 2019,
					'labmates_year_left'   => 2023,
					'labmates_now_at'      => 'Imaginary Institute',
					'labmates_now_at_url'  => 'https://example.org/institute',
				)
			),
			'older'  => $this->person(
				'Di Gonebefore',
				'graduate-students',
				array(
					'labmates_status'    => 'alumni',
					'labmates_year_left' => 2020,
					'labmates_now_at'    => 'Elsewhere Ltd',
				)
			),
		);
	}

	public function test_saving_a_page_writes_a_copy_of_what_the_page_shows() {
		$this->lab();
		$page    = $this->page();
		$content = $this->stored( $page );

		$this->assertStringStartsWith( "<!-- wp:paragraph -->\n<p>Our group.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:labmates/roster -->\n<div class=\"wp-block-labmates-roster\" data-labmates-copy=\"1\" data-labmates-site=\"" . labmates_site_signature() . '">', $content );
		$this->assertStringEndsWith( "</div>\n<!-- /wp:labmates/roster -->", $content );
		foreach ( array( 'Ada Testperson', 'Bea Notreal', 'Zed Madeup', 'Cy Formerly', 'Di Gonebefore', 'Professor &amp; group lead' ) as $shown ) {
			$this->assertStringContainsString( $shown, $content );
		}
		// Not in the copy: a hidden person, an unshown email, consent, the teachPress join, script.
		foreach ( array( 'Hidden Draftperson', 'zed@example.org', 'listed', 'Testperson, A.', '<script' ) as $kept_out ) {
			$this->assertStringNotContainsString( $kept_out, $content, $kept_out );
		}
		// Sections with nobody in them are omitted, heading and all; alumni come last.
		$this->assertStringNotContainsString( 'Undergraduates', $content );
		$this->assertStringNotContainsString( 'data-labmates-group="staff"', $content );
		$this->assertLessThan( strpos( $content, 'Bea Notreal' ), strpos( $content, 'Ada Testperson' ) );
		$this->assertLessThan( strpos( $content, 'Zed Madeup' ), strpos( $content, 'Bea Notreal' ) );
		$this->assertLessThan( strpos( $content, 'data-labmates-group="alumni"' ), strpos( $content, 'Zed Madeup' ) );
		$this->assertLessThan( strpos( $content, 'Di Gonebefore' ), strpos( $content, 'Cy Formerly' ), 'newest alumni first' );
		$this->assertStringNotContainsString( '<table', $content );
	}

	public function test_the_copy_is_the_same_every_time_it_is_drawn() {
		$this->lab();
		$page  = $this->page();
		$first = $this->stored( $page );
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => wp_slash( $first ),
			)
		);
		$this->assertSame( $first, $this->stored( $page ) );
		$this->assertSame( $first, labmates_put_copies( $first ) );
	}

	public function test_the_live_roster_ignores_the_copy() {
		$this->lab();
		$page    = $this->page();
		$planted = str_replace( 'Ada Testperson</h3>', 'Planted Name</h3>', $this->stored( $page ) );
		$html    = do_blocks( $planted );
		$this->assertStringNotContainsString( 'Planted Name', $html );
		$this->assertStringNotContainsString( 'data-labmates-copy', $html );
		$this->assertStringContainsString( 'Ada Testperson', $html );
	}

	/**
	 * SPEC §10 test (b).
	 */
	public function test_b_saving_a_person_redraws_the_copy_in_every_page() {
		$lab   = $this->lab();
		$page  = $this->page();
		$other = $this->page( "<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:labmates/roster /--></div>\n<!-- /wp:group -->" );

		wp_update_post(
			array(
				'ID'         => $lab['grad1'],
				'post_title' => 'Bea Renamed',
			)
		);
		update_post_meta( $lab['grad2'], 'labmates_role', 'Lab manager' );
		foreach ( array( $page, $other ) as $id ) {
			$this->assertStringContainsString( 'Bea Renamed', $this->stored( $id ) );
			$this->assertStringNotContainsString( 'Bea Notreal', $this->stored( $id ) );
			$this->assertStringContainsString( 'Lab manager', $this->stored( $id ) );
		}

		$new = $this->person( 'Ed Brandnew', 'undergraduates' );
		$this->assertStringContainsString( 'Ed Brandnew', $this->stored( $page ) );
		$this->assertStringContainsString( 'Undergraduates', $this->stored( $page ) );

		wp_update_term( $this->section( 'undergraduates' )->term_id, 'labmates_section', array( 'name' => 'Undergraduate Researchers' ) );
		$this->assertStringContainsString( 'Undergraduate Researchers', $this->stored( $page ) );

		update_term_meta( $this->section( 'principal-investigator' )->term_id, 'labmates_order', 9 );
		$this->assertLessThan( strpos( $this->stored( $page ), 'Ada Testperson' ), strpos( $this->stored( $page ), 'Ed Brandnew' ) );

		wp_update_post(
			array(
				'ID'          => $new,
				'post_status' => 'draft',
			)
		);
		$this->assertStringNotContainsString( 'Ed Brandnew', $this->stored( $page ) );
	}

	/**
	 * SPEC §10 test (c) and (d), at the level of WordPress's block renderer.
	 * The browser test does it again through a real front end.
	 */
	public function test_c_d_without_the_block_the_page_shows_the_copy_and_with_it_the_live_roster() {
		$this->lab();
		$content = $this->stored( $this->page() );
		$type    = WP_Block_Type_Registry::get_instance()->get_registered( 'labmates/roster' );

		unregister_block_type( 'labmates/roster' );
		$without = do_blocks( $content );
		$this->assertStringContainsString( 'data-labmates-copy="1"', $without );
		$this->assertStringContainsString( 'Ada Testperson', $without );
		$this->assertStringContainsString( '<span class="labmates-person__now-label">now </span><a data-labmates-field="now-at"', $without );

		register_block_type( $type );
		$with = do_blocks( $content );
		$this->assertStringNotContainsString( 'data-labmates-copy', $with );
		$this->assertStringContainsString( 'Ada Testperson', $with );
	}

	/**
	 * SPEC §10 test (e).
	 */
	public function test_e_a_copy_reads_back_to_what_went_in() {
		$lab  = $this->lab();
		$read = labmates_read_copy( $this->stored( $this->page() ) );

		$this->assertTrue( $read['complete'] );
		$this->assertSame(
			array(
				array(
					'slug' => 'principal-investigator',
					'name' => 'Principal Investigator',
				),
				array(
					'slug' => 'graduate-students',
					'name' => 'Graduate Students',
				),
			),
			$read['sections']
		);
		$this->assertSame( array( 'ada-testperson', 'bea-notreal', 'zed-madeup', 'cy-formerly', 'di-gonebefore' ), array_column( $read['people'], 'slug' ) );
		$this->assertSame( array( 'principal-investigator', 'graduate-students', 'graduate-students', 'postdoctoral-researchers', 'graduate-students' ), array_column( $read['people'], 'section' ) );
		$this->assertSame( array( 0, 1, 2, 0, 0 ), array_column( $read['people'], 'order' ) );
		$this->assertSame( array( 'current', 'current', 'current', 'alumni', 'alumni' ), array_column( $read['people'], 'status' ) );

		$ada = $read['people'][0]['fields'];
		$this->assertSame( 'Ada Testperson', $ada['name'] );
		$this->assertSame( 'she/her', $ada['pronouns'] );
		$this->assertSame( 'Professor & group lead', $ada['role'] );
		$this->assertSame( sanitize_text_field( get_post( $lab['pi'] )->post_excerpt ), $ada['blurb'] );
		$this->assertSame( 'ada@example.org', $ada['email'] );
		$this->assertSame( get_post_meta( $lab['pi'], 'labmates_links', true ), $ada['links'] );
		$this->assertSame( (int) get_post_thumbnail_id( $lab['pi'] ), $ada['photo']['id'] );
		$this->assertSame( 'Ada at the bench', $ada['photo']['alt'] );
		$this->assertStringStartsWith( 'http', $ada['photo']['src'] );

		$this->assertSame(
			array(
				'name'        => 'Cy Formerly',
				'year_joined' => 2019,
				'year_left'   => 2023,
				'now_at_url'  => 'https://example.org/institute',
				'now_at'      => 'Imaginary Institute',
			),
			$read['people'][3]['fields']
		);
		$this->assertSame( 'Elsewhere Ltd', $read['people'][4]['fields']['now_at'] );
		$this->assertArrayNotHasKey( 'email', $read['people'][2]['fields'], 'an unshown email is not in the copy' );
	}

	public function test_the_reader_treats_a_copy_as_untrusted() {
		$html = '<div data-labmates-copy="1"><section data-labmates-group="x&quot;><script>"><h2>Sec<script>alert(1)</script>tion</h2><ul>'
			. '<li data-labmates-person="<b>evil</b>" data-labmates-order="1e9" data-labmates-status="root">'
			. '<h3 data-labmates-field="name">Mal <img src=x onerror=alert(1)> Lory</h3>'
			. '<ul data-labmates-field="links"><li><a href="javascript:alert(1)" data-labmates-link="website">x</a></li><li><a href="https://example.org/" data-labmates-link="../../etc">y</a></li></ul>'
			. '<p><a data-labmates-field="email" href="mailto:not-an-address">z</a></p>'
			. '</li></ul></section></div>';
		$read = labmates_read_copy( $html );

		$this->assertSame( 'x', $read['sections'][0]['slug'] );
		$this->assertSame( 'evil', $read['people'][0]['slug'] );
		$this->assertSame( 'current', $read['people'][0]['status'] );
		$this->assertSame( 'Mal Lory', $read['people'][0]['fields']['name'] );
		$this->assertArrayNotHasKey( 'links', $read['people'][0]['fields'] );
		$this->assertArrayNotHasKey( 'email', $read['people'][0]['fields'] );
		$this->assertSame(
			array(
				'complete' => true,
				'sections' => array(),
				'people'   => array(),
			),
			labmates_read_copy( '' )
		);
	}

	/**
	 * SPEC §10 test (f), and: page revisions do not keep copies.
	 */
	public function test_f_a_removed_person_is_gone_from_every_copy_and_every_revision() {
		$lab   = $this->lab();
		$page  = $this->page();
		$other = $this->page();
		foreach ( array(
			'Our group.' => 'Draft one.',
			'Draft one.' => 'Draft two.',
		) as $was => $now ) {
			wp_update_post(
				array(
					'ID'           => $page,
					'post_content' => wp_slash( str_replace( $was, $now, $this->stored( $page ) ) ),
				)
			);
		}
		$revisions = wp_get_post_revisions( $page );
		$this->assertGreaterThanOrEqual( 2, count( $revisions ) );
		foreach ( $revisions as $revision ) {
			$this->assertStringContainsString( '<!-- wp:labmates/roster /-->', $revision->post_content );
			$this->assertStringNotContainsString( 'Ada Testperson', $revision->post_content );
		}

		wp_trash_post( $lab['grad2'] );
		$this->assertStringNotContainsString( 'Zed Madeup', $this->stored( $page ) );
		wp_delete_post( $lab['grad1'], true );
		wp_delete_post( $lab['pi'], true );
		foreach ( array( $page, $other ) as $id ) {
			foreach ( array_merge( array( get_post( $id ) ), wp_get_post_revisions( $id ) ) as $post ) {
				foreach ( array( 'Zed Madeup', 'Bea Notreal', 'Ada Testperson' ) as $gone ) {
					$this->assertStringNotContainsString( $gone, $this->stored( $post->ID ), "$gone in {$post->post_type} {$post->ID}" );
				}
			}
			$this->assertStringContainsString( 'Cy Formerly', $this->stored( $id ) );
		}
	}

	public function test_a_save_that_changes_nothing_but_the_copy_makes_no_revision() {
		$lab  = $this->lab();
		$page = $this->page();
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => wp_slash( str_replace( 'Our group.', 'Changed.', $this->stored( $page ) ) ),
			)
		);
		$count = count( wp_get_post_revisions( $page ) );
		update_post_meta( $lab['grad1'], 'labmates_role', 'Lab manager' );
		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => wp_slash( $this->stored( $page ) ),
			)
		);
		$this->assertSame( $count, count( wp_get_post_revisions( $page ) ) );
	}

	/**
	 * Redrawing goes through parse_blocks() and serialize_blocks(); what is
	 * around the roster must come back unchanged.
	 */
	/**
	 * WordPress's own block writer is not lossless: an empty object comes back
	 * as an empty list, 1.0 as 1, and "\/" as "/".  A redraw must not do that to
	 * a neighbour, or to the roster block's own settings.
	 */
	public function test_redrawing_does_not_re_encode_any_block_settings() {
		$before = "<!-- wp:group {\"style\":{\"typography\":{}},\"ratio\":1.0,\"path\":\"a\\/b\"} -->\n<div class=\"wp-block-group\">"
			. '<!-- wp:labmates/roster {"future":{},"n":2.0} /-->'
			. "</div>\n<!-- /wp:group -->\n\n";
		$after  = "<!-- wp:spacer {\"height\":\"1.0rem\",\"x\":{}} -->\n<div style=\"height:1.0rem\" aria-hidden=\"true\" class=\"wp-block-spacer\"></div>\n<!-- /wp:spacer -->";
		$this->lab();
		$stored = $this->stored( $this->page( $before . "<!-- wp:labmates/roster /-->\n\n" . $after ) );

		$this->assertStringStartsWith( "<!-- wp:group {\"style\":{\"typography\":{}},\"ratio\":1.0,\"path\":\"a\\/b\"} -->\n<div class=\"wp-block-group\"><!-- wp:labmates/roster {\"future\":{},\"n\":2.0} -->\n", $stored );
		$this->assertStringEndsWith( "<!-- /wp:labmates/roster -->\n\n" . $after, $stored );
		$this->assertSame( 2, substr_count( $stored, 'data-labmates-copy="1"' ), 'Both roster blocks carry a copy.' );

		// And back to bare, as a revision is kept: byte for byte what was typed.
		$this->assertSame( $before . "<!-- wp:labmates/roster /-->\n\n" . $after, labmates_put_copies( $stored, true ) );
	}

	public function test_redrawing_leaves_the_rest_of_the_page_alone() {
		$around = "<!-- wp:heading {\"level\":3,\"className\":\"is-style-x\"} -->\n<h3 class=\"wp-block-heading is-style-x\">Ünïcødé — “quotes” &amp; &lt;b&gt;</h3>\n<!-- /wp:heading -->\n\n"
			. "<p>Classic text, no block.</p>\n\n"
			. "<!-- wp:paragraph {\"metadata\":{\"name\":\"A \\u003cnote\\u003e \\u0026 \\u0022quote\\u0022\"}} -->\n<p>Para</p>\n<!-- /wp:paragraph -->\n\n";
		$this->lab();
		$stored = $this->stored( $this->page( $around . "<!-- wp:labmates/roster /-->\n\n<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->" ) );
		$this->assertStringStartsWith( $around . "<!-- wp:labmates/roster -->\n", $stored );
		$this->assertStringEndsWith( "<!-- /wp:labmates/roster -->\n\n<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->", $stored );
	}
}
