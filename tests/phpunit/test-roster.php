<?php
/**
 * The public page (SPEC §4): layouts, options, the alumni line, initials,
 * and what stage 1 carried from stage 0 (§10).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Roster tests.
 */
class Test_Labmates_Roster extends Labmates_TestCase {

	/**
	 * The live roster for a block with these attributes.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	private function live( $attributes = array() ) {
		labmates_used_ids( array() );
		$json = $attributes ? wp_json_encode( $attributes ) . ' ' : '';
		return do_blocks( '<!-- wp:labmates/roster ' . $json . '/-->' );
	}

	/**
	 * The layout class each section's list gets, by section slug.
	 *
	 * @param string $html A roster.
	 * @return array<string,string>
	 */
	private function layouts( $html ) {
		preg_match_all( '~data-labmates-group="([^"]*)">\n<h\d[^>]*>[^<]*</h\d>\n<ul class="labmates-people is-layout-(\w+)"~', $html, $m );
		return array_combine( $m[1], $m[2] );
	}

	public function test_bad_options_fall_back_to_their_defaults() {
		$defaults = labmates_roster_options( array() );
		$this->assertSame(
			array(
				'photoShape'    => 'portrait',
				'cardSize'      => 'medium',
				'showBlurb'     => true,
				'showLinks'     => true,
				'showYears'     => true,
				'alumni'        => 'list',
				'alumniGroupBy' => 'none',
				'headingLevel'  => 2,
				'layout'        => 'auto',
				'sections'      => array(),
				'people'        => array(),
			),
			$defaults
		);
		$bad = array(
			'photoShape'    => 'circle" onload="alert(1)',
			'cardSize'      => array( 'large' ),
			'showBlurb'     => 'no',
			'showLinks'     => 0,
			'showYears'     => null,
			'alumni'        => 'LIST',
			'alumniGroupBy' => 'year',
			'headingLevel'  => '3',
			'layout'        => '<script>',
			'sections'      => 'all',
			'people'        => array( '7', -1, 1.5, 'x', array( 3 ) ),
			'unknown'       => 'ignored',
		);
		$this->assertSame( $defaults, labmates_roster_options( $bad ) );
		$this->assertSame( $defaults, labmates_roster_options( 'not an array' ) );
		$this->assertSame( array( 4, 9 ), labmates_roster_options( array( 'sections' => array( 4, 9, 4, 0, '5' ) ) )['sections'] );

		// Through the block, and through the copy, which reads the attributes as typed.
		$this->person( 'Ada Testperson', 'staff', array( 'labmates_role' => 'Lab manager' ) );
		$html = $this->live( $bad );
		$this->assertStringNotContainsString( 'onload', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertMatchesRegularExpression( '~<div class="wp-block-labmates-roster">~', $html );
		$copy = $this->stored( $this->page( '<!-- wp:labmates/roster ' . wp_json_encode( $bad ) . ' /-->' ) );
		$this->assertStringContainsString( '<div class="wp-block-labmates-roster" data-labmates-copy="1" data-labmates-site="' . labmates_site_signature() . '">', $copy );
		$this->assertStringNotContainsString( 'onload', preg_replace( '~<!--.*?-->~s', '', $copy ), 'only in the settings as typed, not in the drawing' );
	}

	public function test_good_options_reach_the_page_and_the_copy() {
		$this->person( 'Ada Testperson', 'staff' );
		$attributes = array(
			'photoShape' => 'circle',
			'cardSize'   => 'large',
		);
		$this->assertMatchesRegularExpression( '~<div class="is-photo-circle is-size-large wp-block-labmates-roster">~', $this->live( $attributes ) );
		$copy = $this->stored( $this->page( '<!-- wp:labmates/roster ' . wp_json_encode( $attributes ) . ' /-->' ) );
		$this->assertStringContainsString( '<div class="wp-block-labmates-roster is-photo-circle is-size-large" data-labmates-copy="1" data-labmates-site="' . labmates_site_signature() . '">', $copy );
		$this->assertMatchesRegularExpression(
			'~class="is-photo-square is-size-small wp-block-labmates-roster~',
			$this->live(
				array(
					'photoShape' => 'square',
					'cardSize'   => 'small',
				)
			)
		);
	}

	public function test_the_block_declares_its_options_and_the_editors_own_supports() {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'labmates/roster' );
		foreach ( array( 'photoShape', 'cardSize', 'showBlurb', 'showLinks', 'showYears', 'alumni', 'alumniGroupBy', 'headingLevel', 'layout', 'sections', 'people' ) as $key ) {
			$this->assertArrayHasKey( $key, $type->attributes, $key );
			$this->assertSame( labmates_roster_options( array() )[ $key ], $type->attributes[ $key ]['default'], $key );
		}
		$ours = wp_json_file_decode( dirname( __DIR__, 2 ) . '/src/roster/block.json', array( 'associative' => true ) )['attributes'];
		unset( $ours['copy'] );
		foreach ( $ours as $key => $schema ) {
			$this->assertTrue( isset( $schema['enum'] ) || in_array( $schema['type'], array( 'boolean', 'integer' ), true ) || ( 'array' === $schema['type'] && 'integer' === $schema['items']['type'] ), "$key is free text" );
		}
		$this->assertCount( 12, $ours ); // Stage 2 added removalPage, a page ID.
		$this->assertSame( array( 'wide', 'full' ), $type->supports['align'] );
		$this->assertTrue( $type->supports['color']['background'] );
		$this->assertTrue( $type->supports['spacing']['padding'] );
		$this->assertTrue( $type->supports['typography']['fontSize'] );

		// The editor's choices land on the wrapper.
		$this->person( 'Ada Testperson', 'staff' );
		$html = $this->live(
			array(
				'align'           => 'wide',
				'backgroundColor' => 'accent-1',
				'style'           => array( 'spacing' => array( 'padding' => array( 'top' => '2rem' ) ) ),
			)
		);
		$this->assertStringStartsWith( '<div style="padding-top:2rem" class="alignwide wp-block-labmates-roster has-background has-accent-1-background-color">', $html );
	}

	public function test_auto_layouts_feature_cards_compact_and_list() {
		$this->person( 'Ada Testperson', 'principal-investigator' );
		$this->person( 'Ben Testperson', 'principal-investigator' );
		$this->person( 'Cy Postdoc', 'postdoctoral-researchers' );
		foreach ( range( 1, 21 ) as $n ) {
			$this->person( "Under Grad$n", 'undergraduates' );
		}
		foreach ( range( 1, 3 ) as $n ) {
			$this->person( "Grad Student$n", 'graduate-students' );
		}
		$this->person( 'Di Gone', 'staff', array( 'labmates_status' => 'alumni' ) );
		$this->assertSame(
			array(
				'principal-investigator'   => 'feature',
				'postdoctoral-researchers' => 'cards', // One person, but not the first section.
				'graduate-students'        => 'cards',
				'undergraduates'           => 'compact',
				'alumni'                   => 'list',
			),
			$this->layouts( $this->live() )
		);

		// A third person in the first section: cards.
		$this->person( 'Eve Third', 'principal-investigator' );
		$this->assertSame( 'cards', $this->layouts( $this->live() )['principal-investigator'] );

		// A section's own layout beats auto; the block's beats both, but not the alumni's own.
		update_term_meta( $this->section( 'graduate-students' )->term_id, 'labmates_layout', 'list' );
		update_term_meta( $this->section( 'undergraduates' )->term_id, 'labmates_layout', 'nonsense' );
		$this->assertSame( 'auto', get_term_meta( $this->section( 'undergraduates' )->term_id, 'labmates_layout', true ), 'cleaned on save' );
		$layouts = $this->layouts( $this->live() );
		$this->assertSame( 'list', $layouts['graduate-students'] );
		$this->assertSame( 'compact', $layouts['undergraduates'] );
		$this->assertSame( array( 'compact', 'compact', 'compact', 'compact', 'list' ), array_values( $this->layouts( $this->live( array( 'layout' => 'compact' ) ) ) ) );
		$this->assertSame( 'cards', $this->layouts( $this->live( array( 'alumni' => 'cards' ) ) )['alumni'] );
		$this->assertArrayNotHasKey( 'alumni', $this->layouts( $this->live( array( 'alumni' => 'none' ) ) ) );
	}

	public function test_the_section_layout_is_registered_meta() {
		$registered = get_registered_meta_keys( 'term', 'labmates_section' );
		$this->assertSame( 'auto', $registered['labmates_layout']['default'] );
		$this->assertSame( labmates_layouts(), $registered['labmates_layout']['show_in_rest']['schema']['enum'] );
	}

	public function test_the_drawing_has_the_designs_structure() {
		$this->person(
			'Imogen Vasquez-Thorne',
			'principal-investigator',
			array(
				'labmates_role'     => 'Professor',
				'labmates_pronouns' => 'she/her',
				'labmates_links'    => array( array( 'url' => 'https://example.org/' ) ),
				'_thumbnail_id'     => $this->photo(),
			),
			array( 'post_excerpt' => 'Studies carbon.' )
		);
		$this->person( 'Dmitri Oyelaran-Voss', 'graduate-students', array( 'labmates_role' => 'PhD student' ) );
		$html = $this->live();

		$this->assertStringContainsString( '<section class="labmates-section" aria-labelledby="labmates-s-principal-investigator" data-labmates-group="principal-investigator">' . "\n" . '<h2 class="labmates-section__title" id="labmates-s-principal-investigator">Principal Investigator</h2>' . "\n" . '<ul class="labmates-people is-layout-feature" role="list">', $html );
		$this->assertMatchesRegularExpression( '~<li class="labmates-person" id="imogen-vasquez-thorne" [^>]*>\n<img [^>]*class="labmates-person__photo"[^>]*alt="Photo of Imogen Vasquez-Thorne"[^>]*>\n<div class="labmates-person__body">\n<div class="labmates-person__head"><h3 class="labmates-person__name" data-labmates-field="name">Imogen Vasquez-Thorne</h3><span class="labmates-person__pronouns" data-labmates-field="pronouns">she/her</span></div>\n<p class="labmates-person__role" data-labmates-field="role">Professor</p>\n<p class="labmates-person__blurb" data-labmates-field="blurb">Studies carbon.</p>\n<ul class="labmates-person__links" role="list" data-labmates-field="links"><li><a href="https://example.org/" data-labmates-link="website">Website<span class="screen-reader-text">, Imogen Vasquez-Thorne</span></a></li></ul>\n</div>\n</li>~', $html );
		// No photo: initials, hidden from screen readers, where the photo would be.
		$this->assertStringContainsString( '<li class="labmates-person" id="dmitri-oyelaran-voss" data-labmates-person="dmitri-oyelaran-voss" data-labmates-section="graduate-students" data-labmates-status="current" data-labmates-order="0">' . "\n" . '<span class="labmates-person__photo labmates-person__photo--monogram" aria-hidden="true">DO</span>' . "\n" . '<div class="labmates-person__head">', $html );
		$this->assertStringNotContainsString( '<table', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public function test_initials_in_cards_feature_and_compact_and_no_photos_in_a_list() {
		$this->assertSame( 'DO', labmates_initials( 'Dmitri Oyelaran-Voss' ) );
		$this->assertSame( 'IP', labmates_initials( '  Ignatius  de la  Park ' ) );
		$this->assertSame( 'Á', labmates_initials( 'Ádám' ) );
		$this->assertSame( 'ÉÖ', labmates_initials( 'Émile Öztürk' ) );
		$this->assertSame( '', labmates_initials( ' ' ) );
		// 0.2.2: a title before the name, and letters after it, are not initials.
		$this->assertSame( 'JD', labmates_initials( 'Dr. Jane Doe' ) );
		$this->assertSame( 'JD', labmates_initials( 'Prof Jane Doe' ) );
		$this->assertSame( 'JD', labmates_initials( 'Jane Doe, PhD' ) );
		$this->assertSame( 'JD', labmates_initials( 'Dr. Jane Doe, Ph.D.' ) );
		$this->assertSame( 'MK', labmates_initials( 'Martin King Jr.' ) );
		$this->assertSame( 'D', labmates_initials( 'Dr.' ) );
		$this->assertSame( 'S', labmates_initials( 'Dr Seuss' ) );

		$this->person( 'Oluwaseun Brandt', 'staff' );
		$this->person(
			'Mei-Lin Darrow',
			'staff',
			array(
				'labmates_status' => 'alumni',
				'_thumbnail_id'   => $this->photo(),
			)
		);
		foreach ( array( 'feature', 'cards', 'compact' ) as $layout ) {
			$this->assertStringContainsString( '<span class="labmates-person__photo labmates-person__photo--monogram" aria-hidden="true">OB</span>', $this->live( array( 'layout' => $layout ) ), $layout );
		}
		$list = $this->live( array( 'layout' => 'list' ) );
		$this->assertStringNotContainsString( 'labmates-person__photo', $list );
		$this->assertStringNotContainsString( '<img', $list, 'the alumni list has no photos, even where there is one' );
		// Compact: photo, then name and role together.
		$this->assertMatchesRegularExpression( '~aria-hidden="true">OB</span>\n<div>\n<h3 class="labmates-person__name" data-labmates-field="name">Oluwaseun Brandt</h3>\n\n?</div>~', $this->live( array( 'layout' => 'compact' ) ) );
	}

	public function test_the_alumni_line_reads_now_and_then_what_was_typed() {
		$this->person(
			'Henrik Sato-Bello',
			'graduate-students',
			array(
				'labmates_status'      => 'alumni',
				'labmates_role'        => 'PhD',
				'labmates_year_joined' => 2019,
				'labmates_year_left'   => 2024,
				'labmates_now_at'      => 'Assistant Professor, Halvering Institute',
				'labmates_now_at_url'  => 'https://example.org/halvering',
			)
		);
		$this->person(
			'Lucia Fenwick',
			'postdoctoral-researchers',
			array(
				'labmates_status'    => 'alumni',
				'labmates_role'      => 'Postdoc',
				'labmates_year_left' => 2023,
				'labmates_now_at'    => 'Research scientist & <b>analyst</b>',
			)
		);
		$this->person( 'Mei-Lin Darrow', 'staff', array( 'labmates_status' => 'alumni' ) );
		$html = $this->live();

		$this->assertStringContainsString( '<h3 class="labmates-person__name" data-labmates-field="name">Henrik Sato-Bello</h3>' . "\n" . '<p class="labmates-person__was"><span data-labmates-field="role">PhD</span> <span class="labmates-person__years" data-labmates-field="years" data-labmates-joined="2019" data-labmates-left="2024">2019–2024</span></p>' . "\n" . '<p class="labmates-person__now"><span class="labmates-person__now-label">now </span><a data-labmates-field="now-at" href="https://example.org/halvering">Assistant Professor, Halvering Institute</a></p>', $html );
		$this->assertStringContainsString( '<p class="labmates-person__now"><span class="labmates-person__now-label">now </span><span data-labmates-field="now-at">Research scientist &amp; analyst</span></p>', $html );
		$this->assertStringNotContainsString( 'Now at', $html );
		// Nothing typed, nothing drawn: a name alone.
		$this->assertMatchesRegularExpression( '~data-labmates-status="alumni"[^>]*>\n<h3 class="labmates-person__name" data-labmates-field="name">Mei-Lin Darrow</h3>\n</li>~', $html );
		// Newest first.
		$this->assertLessThan( strpos( $html, 'Lucia Fenwick' ), strpos( $html, 'Henrik Sato-Bello' ) );

		$without = $this->live( array( 'showYears' => false ) );
		$this->assertStringNotContainsString( '2019', $without );
		$this->assertStringContainsString( '<p class="labmates-person__was"><span data-labmates-field="role">PhD</span></p>', $without );
	}

	public function test_now_is_never_printed_twice() {
		$typed = array(
			'Ines Oduya'     => 'Now a data scientist at a harbour trust',
			'Pavo Lindqvist' => 'NOW: Lecturer, Some University',
			'Rua Tamsin'     => '  now at a museum',
			'Sol Nowak'      => 'Nowak Institute for Tides',
		);
		foreach ( $typed as $name => $now_at ) {
			$this->person(
				$name,
				'staff',
				array(
					'labmates_status' => 'alumni',
					'labmates_now_at' => $now_at,
				)
			);
		}
		$html = $this->live();
		$this->assertStringContainsString( '<p class="labmates-person__now"><span data-labmates-field="now-at">Now a data scientist at a harbour trust</span></p>', $html );
		$this->assertStringContainsString( '<p class="labmates-person__now"><span data-labmates-field="now-at">NOW: Lecturer, Some University</span></p>', $html );
		$this->assertStringContainsString( '<p class="labmates-person__now"><span data-labmates-field="now-at">now at a museum</span></p>', $html );
		// A word that only starts with the letters is not "now".
		$this->assertStringContainsString( '<p class="labmates-person__now"><span class="labmates-person__now-label">now </span><span data-labmates-field="now-at">Nowak Institute for Tides</span></p>', $html );
		// What was typed is not changed, beyond the save's own trimming.
		foreach ( $typed as $now_at ) {
			$this->assertContains(
				trim( $now_at ),
				array_map(
					static fn( $p ) => get_post_meta( $p->ID, 'labmates_now_at', true ),
					get_posts(
						array(
							'post_type'      => 'labmates_person',
							'posts_per_page' => -1,
						)
					)
				)
			);
		}
	}

	public function test_a_year_already_in_the_role_is_not_printed_again() {
		$this->person(
			'Lucia Fenwick',
			'staff',
			array(
				'labmates_status'    => 'alumni',
				'labmates_role'      => 'PhD 2024',
				'labmates_year_left' => 2024,
			)
		);
		$this->person(
			'Bashir Tindall',
			'staff',
			array(
				'labmates_status'      => 'alumni',
				'labmates_role'        => 'MS 2019',
				'labmates_year_joined' => 2017,
				'labmates_year_left'   => 2019,
			)
		);
		$this->person(
			'Ines Oduya',
			'staff',
			array(
				'labmates_status'      => 'alumni',
				'labmates_role'        => 'Visiting scholar',
				'labmates_year_joined' => 2023,
				'labmates_year_left'   => 2023,
			)
		);
		$this->person(
			'Pavo Lindqvist',
			'staff',
			array(
				'labmates_status'      => 'alumni',
				'labmates_role'        => 'Room 20245',
				'labmates_year_joined' => 2020,
				'labmates_year_left'   => 2024,
			)
		);
		$html = $this->live();
		$this->assertStringContainsString( '<span data-labmates-field="role">PhD 2024</span> <span class="labmates-person__years" data-labmates-field="years" data-labmates-joined="0" data-labmates-left="2024"></span>', $html );
		// A role that says only one of two years keeps both: nothing is lost.
		$this->assertStringContainsString( '<span data-labmates-field="role">MS 2019</span> <span class="labmates-person__years" data-labmates-field="years" data-labmates-joined="2017" data-labmates-left="2019">2017–2019</span>', $html );
		$this->assertStringContainsString( 'data-labmates-joined="2023" data-labmates-left="2023">2023</span>', $html );
		// A year inside a longer number is not that year.
		$this->assertStringContainsString( 'data-labmates-joined="2020" data-labmates-left="2024">2020–2024</span>', $html );
		$this->assertStringNotContainsString( '2024 2024', wp_strip_all_tags( $html ) );

		// The years still read back from a copy, though not printed.
		$read  = labmates_read_copy( $this->stored( $this->page() ) );
		$years = array_column( array_column( $read['people'], 'fields' ), 'year_left', 'name' );
		$this->assertSame( 2024, $years['Lucia Fenwick'] );
		$this->assertSame( 2019, $years['Bashir Tindall'] );
	}

	public function test_alumni_grouped_by_what_they_were() {
		$this->person( 'Ada Current', 'staff' );
		$this->person( 'Bo Wasgrad', 'graduate-students', array( 'labmates_status' => 'alumni' ) );
		$this->person( 'Cy Waspostdoc', 'postdoctoral-researchers', array( 'labmates_status' => 'alumni' ) );
		$html = $this->live( array( 'alumniGroupBy' => 'section' ) );
		$this->assertMatchesRegularExpression( '~<h2 class="labmates-section__title" id="labmates-s-alumni">Alumni</h2>\n<h3 class="labmates-section__subtitle">Postdoctoral Researchers</h3>\n<ul class="labmates-people is-layout-list" role="list">\n<li[^>]*>\n<h4 class="labmates-person__name" data-labmates-field="name">Cy Waspostdoc</h4>\n</li>\n</ul>\n<h3 class="labmates-section__subtitle">Graduate Students</h3>~', $html );
		$this->assertStringNotContainsString( 'labmates-section__subtitle', $this->live() );
	}

	public function test_empty_sections_are_omitted_and_people_with_none_are_members() {
		$this->person( 'Ada Testperson', 'staff' );
		$nobody = wp_insert_post(
			array(
				'post_type'   => 'labmates_person',
				'post_status' => 'publish',
				'post_title'  => 'Nora Nosection',
				'meta_input'  => self::AGREED,
			)
		);
		$this->person( 'Ola Gone', 'staff', array( 'labmates_status' => 'alumni' ) );
		$html = $this->live();
		$this->assertSame( array( 'staff', '', 'alumni' ), array_keys( $this->layouts( $html ) ) );
		foreach ( array( 'Principal Investigator', 'Postdoctoral', 'Graduate', 'Undergraduates' ) as $empty ) {
			$this->assertStringNotContainsString( $empty, $html );
		}
		$this->assertStringContainsString( '<section class="labmates-section" aria-labelledby="labmates-s-members" data-labmates-group="">' . "\n" . '<h2 class="labmates-section__title" id="labmates-s-members">Members</h2>', $html );
		$this->assertLessThan( strpos( $html, 'Nora Nosection' ), strpos( $html, 'Ada Testperson' ) );
		$this->assertLessThan( strpos( $html, 'Ola Gone' ), strpos( $html, 'Nora Nosection' ) );

		// Read back, "Members" is not a section, and Nora has none.
		$read = labmates_read_copy( $this->stored( $this->page() ) );
		$this->assertSame( array( 'staff' ), array_column( $read['sections'], 'slug' ) );
		$this->assertSame( '', $read['people'][1]['section'] );
		$this->assertSame( 'Nora Nosection', $read['people'][1]['fields']['name'] );
		unset( $nobody );
	}

	public function test_heading_levels_show_and_hide_and_which_sections() {
		$this->person( 'Ada Testperson', 'staff', array( 'labmates_links' => array( array( 'url' => 'https://example.org/' ) ) ), array( 'post_excerpt' => 'A blurb.' ) );
		$this->person( 'Bea Notreal', 'graduate-students' );
		$this->person( 'Cy Was', 'staff', array( 'labmates_status' => 'alumni' ) );
		$this->person( 'Di Was', 'graduate-students', array( 'labmates_status' => 'alumni' ) );

		$three = $this->live( array( 'headingLevel' => 3 ) );
		$this->assertStringContainsString( '<h3 class="labmates-section__title" id="labmates-s-staff">Staff</h3>', $three );
		$this->assertStringContainsString( '<h4 class="labmates-person__name" data-labmates-field="name">Ada Testperson</h4>', $three );
		$this->assertStringNotContainsString( '<h2', $three );

		$hidden = $this->live(
			array(
				'showBlurb' => false,
				'showLinks' => false,
			)
		);
		$this->assertStringNotContainsString( 'A blurb.', $hidden );
		$this->assertStringNotContainsString( 'labmates-person__links', $hidden );

		$staff = $this->live( array( 'sections' => array( $this->section( 'staff' )->term_id ) ) );
		$this->assertStringContainsString( 'Ada Testperson', $staff );
		$this->assertStringContainsString( 'Cy Was', $staff, "the section's own alumni" );
		$this->assertStringNotContainsString( 'Bea Notreal', $staff );
		$this->assertStringNotContainsString( 'Di Was', $staff );
	}

	public function test_named_people_in_their_order_with_no_headings() {
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$bea  = $this->person( 'Bea Notreal', 'graduate-students' );
		$cy   = $this->person( 'Cy Was', 'staff', array( 'labmates_status' => 'alumni' ) );
		$hide = $this->person( 'Hidden Draftperson', 'staff', array(), array( 'post_status' => 'draft' ) );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$html = $this->live( array( 'people' => array( $cy, $hide, $page, $bea, $ada ) ) );

		$this->assertStringNotContainsString( '<section', $html );
		$this->assertStringNotContainsString( 'labmates-section__title', $html );
		$this->assertStringNotContainsString( 'Hidden Draftperson', $html );
		$this->assertSame( 3, substr_count( $html, 'data-labmates-person=' ) );
		$this->assertLessThan( strpos( $html, 'Bea Notreal' ), strpos( $html, 'Cy Was' ) );
		$this->assertLessThan( strpos( $html, 'Ada Testperson' ), strpos( $html, 'Bea Notreal' ) );
		$this->assertStringContainsString( '<ul class="labmates-people is-layout-cards" role="list">', $html );
		$this->assertStringContainsString( 'is-layout-feature', $this->live( array( 'people' => array( $ada ) ) ) );
		$this->assertSame( '', $this->live( array( 'people' => array( $hide ) ) ), 'nobody to show, nothing drawn' );
	}

	public function test_a_shown_email_is_encoded_the_same_every_time_and_reads_back() {
		$ada  = $this->person(
			'Ada Testperson',
			'staff',
			array(
				'labmates_email'      => 'ada.t+lab@example.org',
				'labmates_show_email' => true,
			)
		);
		$page = $this->page();
		$copy = $this->stored( $page );
		$this->assertStringNotContainsString( 'ada.t+lab@example.org', $copy );
		$this->assertStringNotContainsString( 'example.org', $copy, 'every character encoded' );
		$this->assertStringContainsString( '<li><a data-labmates-field="email" href="mailto:&#097;&#100;&#097;&#046;&#116;&#043;', $copy );
		$this->assertStringContainsString( '>Email<span class="screen-reader-text">, Ada Testperson</span></a></li>', $copy );
		$this->assertSame( labmates_encode_email( 'ada.t+lab@example.org' ), labmates_encode_email( 'ada.t+lab@example.org' ) );
		$this->assertSame( 'ada.t+lab@example.org', html_entity_decode( labmates_encode_email( 'ada.t+lab@example.org' ) ) );

		// Drawn again: the same bytes.
		labmates_redraw_copies();
		$this->assertSame( $copy, $this->stored( $page ) );
		$this->assertSame( 'ada.t+lab@example.org', labmates_read_copy( $copy )['people'][0]['fields']['email'] );

		// No longer shown: gone from the copy.
		update_post_meta( $ada, 'labmates_show_email', false );
		$this->assertStringNotContainsString( 'data-labmates-field="email"', $this->stored( $page ) );
	}

	public function test_one_redraw_per_request() {
		$page   = $this->page();
		$before = did_action( 'labmates_copies_redrawn' );

		$ada = $this->person( 'Ada Testperson', 'staff', array( 'labmates_role' => 'One' ) );
		update_post_meta( $ada, 'labmates_role', 'Two' );
		update_post_meta( $ada, 'labmates_pronouns', 'she/her' );
		wp_set_object_terms( $ada, array( $this->section( 'graduate-students' )->term_id ), 'labmates_section' );
		wp_update_term( $this->section( 'staff' )->term_id, 'labmates_section', array( 'name' => 'Our Staff' ) );
		update_term_meta( $this->section( 'staff' )->term_id, 'labmates_layout', 'list' );

		$this->assertSame( $before, did_action( 'labmates_copies_redrawn' ), 'nothing redrawn mid-request' );
		$this->assertTrue( labmates_redraw_this_request() );
		$this->assertSame( 10, has_action( 'shutdown', 'labmates_redraw_at_shutdown' ), 'the redraw waits for the end of the request' );

		// The end of the request.
		labmates_redraw_at_shutdown();
		$this->assertSame( $before + 1, did_action( 'labmates_copies_redrawn' ) );
		$this->assertStringContainsString( 'Two', $this->stored( $page ) );
		labmates_redraw_at_shutdown();
		$this->assertSame( $before + 1, did_action( 'labmates_copies_redrawn' ), 'and only once' );

		// Forced, for a caller that needs it now.
		labmates_redraw_copies();
		$this->assertSame( $before + 2, did_action( 'labmates_copies_redrawn' ) );
	}

	public function test_changing_a_photos_description_redraws() {
		$photo = $this->photo( 'Ada at the bench' );
		$this->person( 'Ada Testperson', 'staff', array( '_thumbnail_id' => $photo ) );
		$page = $this->page();
		$this->assertStringContainsString( 'alt="Ada at the bench"', $this->stored( $page ) );

		update_post_meta( $photo, '_wp_attachment_image_alt', 'Ada in the field' );
		$this->assertTrue( labmates_redraw_this_request() );
		$this->assertStringContainsString( 'alt="Ada in the field"', $this->stored( $page ) );

		// Someone else's image changing is no reason to redraw.
		update_post_meta( $this->photo(), '_wp_attachment_image_alt', 'A diagram' );
		$this->assertFalse( labmates_redraw_this_request() );

		// Deleting the photo takes it out of the copy.  The live page puts the
		// initials in its place; the copy has none (they are noise unstyled).
		wp_delete_attachment( $photo, true );
		$this->assertStringNotContainsString( '<img', $this->stored( $page ) );
		$this->assertStringNotContainsString( 'labmates-person__photo', $this->stored( $page ) );
		$this->assertStringContainsString( 'aria-hidden="true">AT</span>', $this->live() );
	}

	/**
	 * Stage 1c: each link says whose it is, in hidden text inside the link,
	 * which the reader ignores; the copy carries it too.
	 */
	public function test_each_link_says_whose_it_is() {
		$ada  = $this->person(
			'Ada Testperson',
			'staff',
			array(
				'labmates_links'      => array( array( 'url' => 'https://scholar.google.com/citations?user=abc' ) ),
				'labmates_email'      => 'ada@example.org',
				'labmates_show_email' => true,
			)
		);
		$live = $this->live();
		$this->assertStringContainsString( 'data-labmates-link="google-scholar">Google Scholar<span class="screen-reader-text">, Ada Testperson</span></a>', $live );
		$this->assertMatchesRegularExpression( '~data-labmates-field="email" href="mailto:[^"]+">Email<span class="screen-reader-text">, Ada Testperson</span></a>~', $live );
		$copy = $this->stored( $this->page() );
		$this->assertStringContainsString( 'Google Scholar<span class="screen-reader-text">, Ada Testperson</span>', $copy );
		$read = labmates_read_copy( $copy )['people'][0]['fields'];
		$this->assertSame( 'Ada Testperson', $read['name'] );
		$this->assertSame( 'google-scholar', $read['links'][0]['kind'] );
		$this->assertSame( 'ada@example.org', $read['email'] );
		unset( $ada );
	}

	/**
	 * Stage 1c: with no section heading above them, names take the section
	 * level, so nothing is skipped under the page's h1.
	 */
	public function test_named_people_take_the_section_heading_level() {
		$ada = $this->person( 'Ada Testperson', 'staff' );
		$this->assertStringContainsString( '<h2 class="labmates-person__name"', $this->live( array( 'people' => array( $ada ) ) ) );
		$this->assertStringContainsString(
			'<h3 class="labmates-person__name"',
			$this->live(
				array(
					'people'       => array( $ada ),
					'headingLevel' => 3,
				)
			)
		);
	}

	/**
	 * Carried from 1b: the copy has no initials tile; the live page keeps it.
	 * Nothing else differs but the wrapper.
	 */
	public function test_the_copy_leaves_out_the_initials_and_nothing_else() {
		$this->person( 'Dmitri Oyelaran-Voss', 'staff', array( 'labmates_role' => 'PhD student' ) );
		$live = $this->live();
		$copy = $this->stored( $this->page() );
		$this->assertStringContainsString( 'aria-hidden="true">DO</span>', $live );
		$this->assertStringNotContainsString( 'monogram', $copy );
		$inner = static fn( $html ) => preg_replace( '~^.*?<div [^>]*>\n?|</div>\s*(<!-- /wp:labmates/roster -->)?\s*$~s', '', $html );
		$this->assertSame(
			str_replace( "<span class=\"labmates-person__photo labmates-person__photo--monogram\" aria-hidden=\"true\">DO</span>\n", '', $inner( $live ) ),
			$inner( preg_replace( '~^.*?-->\n~s', '', $copy ) )
		);
	}

	public function test_no_id_twice_on_a_page() {
		$this->person( 'Ada Testperson', 'staff' );
		$this->person( 'Bo Was', 'staff', array( 'labmates_status' => 'alumni' ) );
		$two = "<!-- wp:labmates/roster /-->\n\n<!-- wp:labmates/roster {\"headingLevel\":3} /-->";

		labmates_used_ids( array() );
		foreach ( array( do_blocks( $two ), $this->stored( $this->page( $two ) ) ) as $html ) {
			preg_match_all( '~\sid="([^"]+)"~', $html, $m );
			$this->assertSame( $m[1], array_unique( $m[1] ), 'no id twice' );
			$this->assertSame( array( 'labmates-s-staff', 'ada-testperson', 'labmates-s-alumni', 'bo-was', 'labmates-s-staff-2', 'labmates-s-alumni-2' ), $m[1] );
			$this->assertSame( 2, substr_count( $html, 'aria-labelledby="labmates-s-staff-2"' ) + substr_count( $html, 'aria-labelledby="labmates-s-alumni-2"' ) );
			$this->assertSame( 4, substr_count( $html, 'data-labmates-person=' ), 'both rosters show both people' );
		}
		// Every copy hands out its own: two pages each get the plain ids.
		$this->assertStringContainsString( 'id="ada-testperson"', $this->stored( $this->page() ) );
	}

	public function test_the_stylesheet_is_the_blocks_and_loads_with_it() {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'labmates/roster' );
		$this->assertSame( array( 'labmates-roster-style' ), $type->style_handles );
		wp_dequeue_style( 'labmates-roster-style' );
		$this->assertFalse( wp_style_is( 'labmates-roster-style', 'enqueued' ) );

		add_filter( 'should_load_block_assets_on_demand', '__return_true' );
		do_blocks( "<!-- wp:paragraph -->\n<p>No roster here.</p>\n<!-- /wp:paragraph -->" );
		$this->assertFalse( wp_style_is( 'labmates-roster-style', 'enqueued' ) );
		$this->person( 'Ada Testperson', 'staff' );
		$this->live();
		$this->assertTrue( wp_style_is( 'labmates-roster-style', 'enqueued' ) );
		wp_dequeue_style( 'labmates-roster-style' );
	}
}
