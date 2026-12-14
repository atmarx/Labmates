<?php
/**
 * The roster block, labmates/roster: its options, checked, and who it
 * shows (SPEC §4).  The drawing itself is in draw.php; the copy the block
 * keeps in the page is copy.php's.
 *
 * Registers the block from build/roster on init (from labmates.php), with
 * labmates_render_roster() as its render callback.  Owns no options.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the block from its built metadata.
 */
function labmates_register_block() {
	$block = register_block_type(
		dirname( __DIR__ ) . '/build/roster',
		array( 'render_callback' => 'labmates_render_roster' )
	);
	foreach ( $block ? $block->editor_script_handles : array() as $handle ) {
		wp_set_script_translations( $handle, 'labmates' );
	}
}

/**
 * The live roster.  The copy the block carries in the page is ignored here,
 * except for a page shown as it was (labmates_first_run_copy_html()).
 *
 * In editing mode the wrapper also carries data attributes for the editor;
 * docs/editing-api.md §1 is their contract.
 *
 * @param array  $attributes Block attributes.
 * @param string $content    The block's stored copy.
 * @return string
 */
function labmates_render_roster( $attributes, $content = '' ) {
	$options = labmates_roster_options( $attributes );
	$editing = labmates_editing();
	$as_was  = $editing ? '' : labmates_first_run_copy_html( (string) $content, $attributes );
	if ( '' !== $as_was ) {
		return $as_was;
	}
	if ( $editing ) {
		$options['editing'] = true;
	}
	$inner = labmates_draw_roster( $options, $attributes );
	if ( '' === $inner && ! $editing ) {
		return '';
	}
	$data_attributes = '';
	if ( $editing ) {
		// What a removal just cost, and where else to look, said once to
		// whoever sees it first (elsewhere.php).
		foreach ( labmates_after_removal_words() as $words ) {
			$inner = '<p class="labmates-after-removal" role="status">' . labmates_text( $words ) . '</p>' . $inner;
		}
		$needed          = get_option( LABMATES_REDRAW_NEEDED_OPTION );
		$data_attributes = ' data-labmates-editing="1"' . ( labmates_removal_page( $attributes ) ? '' : ' data-labmates-removal="missing"' )
			. ( is_array( $needed ) && ! empty( $needed['gave_up'] ) ? ' data-labmates-redraw="gave-up"' : '' );
		// The empty roster offers the import (design/editing.md §8).
		$import_count     = str_contains( $inner, 'data-labmates-id=' ) ? 0 : labmates_import_candidate_count();
		$data_attributes .= $import_count ? ' data-labmates-import="' . (int) $import_count . '"' : '';
		// Three counts of people in this page's own copy who are not in the
		// records, which overlap.  from-page: those who could still be
		// brought in (from-copy.php).  strangers: those named by copies the
		// page keeps as written elsewhere (elsewhere.php).  as-was: the same
		// count as strangers, given only while visitors see the page as it
		// was at the first run.
		$page   = (int) get_the_ID();
		$counts = array(
			'from-page' => labmates_copy_candidate_count( $page ),
			'strangers' => $page ? labmates_page_stranger_count( $page ) : 0,
			// Counted now, not as in the snapshot: some may since be in the records.
			'as-was'    => $page && labmates_first_run_stranger_count( $page ) ? labmates_page_stranger_count( $page ) : 0,
		);
		foreach ( array_filter( $counts ) as $key => $count ) {
			$data_attributes .= ' data-labmates-' . $key . '="' . (int) $count . '"';
		}
	}
	return '<div ' . get_block_wrapper_attributes( array( 'class' => labmates_option_classes( $options ) ) ) . $data_attributes . '>' . $inner . '</div>';
}

/**
 * The page a request to be removed goes to (SPEC §9): the block's
 * removalPage, if it is a published page.
 *
 * @param mixed $attributes Block attributes, from anywhere.
 * @return int Page ID, or 0 for none.
 */
function labmates_removal_page( $attributes ) {
	$id = is_array( $attributes ) && is_int( $attributes['removalPage'] ?? null ) ? $attributes['removalPage'] : 0;
	return $id > 0 && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
}

/**
 * The layouts a section can have.  The first is the default.
 *
 * @return string[]
 */
function labmates_layouts() {
	return array( 'auto', 'feature', 'cards', 'compact', 'list' );
}

/**
 * The block's options, each checked against its fixed list (SPEC §6.2).  A
 * value not on its list is not used: the option takes its default.
 *
 * @param mixed $attributes Block attributes, from anywhere.
 * @return array{photoShape:string,cardSize:string,showBlurb:bool,showLinks:bool,showYears:bool,alumni:string,alumniGroupBy:string,headingLevel:int,layout:string,sections:int[],people:int[]}
 */
function labmates_roster_options( $attributes ) {
	$given = is_array( $attributes ) ? $attributes : array();
	$pick  = static fn( $key, $allowed ) => in_array( $given[ $key ] ?? null, $allowed, true ) ? $given[ $key ] : $allowed[0];
	$flag  = static fn( $key ) => is_bool( $given[ $key ] ?? null ) ? $given[ $key ] : true;
	$ids   = static function ( $key ) use ( $given ) {
		$list = is_array( $given[ $key ] ?? null ) ? $given[ $key ] : array();
		$list = array_filter( $list, static fn( $id ) => is_int( $id ) && $id > 0 );
		return array_slice( array_values( array_unique( $list ) ), 0, 500 );
	};
	return array(
		'photoShape'    => $pick( 'photoShape', array( 'portrait', 'square', 'circle' ) ),
		'cardSize'      => $pick( 'cardSize', array( 'medium', 'small', 'large' ) ),
		'showBlurb'     => $flag( 'showBlurb' ),
		'showLinks'     => $flag( 'showLinks' ),
		'showYears'     => $flag( 'showYears' ),
		'alumni'        => $pick( 'alumni', array( 'list', 'cards', 'none' ) ),
		'alumniGroupBy' => $pick( 'alumniGroupBy', array( 'none', 'section' ) ),
		'headingLevel'  => $pick( 'headingLevel', array( 2, 3 ) ),
		'layout'        => $pick( 'layout', labmates_layouts() ),
		'sections'      => $ids( 'sections' ),
		'people'        => $ids( 'people' ),
	);
}

/**
 * The classes on the block that carry its photo shape and card size.
 *
 * @param array $options Checked options.
 * @return string
 */
function labmates_option_classes( $options ) {
	$classes = array(
		'portrait' => '',
		'square'   => 'is-photo-square',
		'circle'   => 'is-photo-circle',
		'medium'   => '',
		'small'    => 'is-size-small',
		'large'    => 'is-size-large',
	);
	return trim( $classes[ $options['photoShape'] ] . ' ' . $classes[ $options['cardSize'] ] );
}

/**
 * The groups a roster shows, in order: each named section with someone in
 * it, then "Members" for people with no section, then alumni.  Or, when the
 * block names its people, one list with no heading.
 *
 * Each group: slug (null for the headless list, '' for "Members"), name,
 * layout, alumni (bool), and either people or parts (alumni grouped by what
 * they were: a list of [ name, people ]).
 *
 * @param array $options Checked options.
 * @return array<int,array>
 */
function labmates_roster_groups( $options ) {
	$editing = ! empty( $options['editing'] );
	$query   = array(
		'post_type'      => 'labmates_person',
		// Editing mode shows hidden people too, flagged as hidden (editing.php).
		'post_status'    => $editing ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : 'publish',
		'posts_per_page' => -1,
		'orderby'        => array(
			'menu_order' => 'ASC',
			'title'      => 'ASC',
		),
	);
	// The drawing decides who is shown (SPEC §6.20): a visitor gets only
	// those published with a record on file, however they were published.
	// Editing mode keeps everyone, flagged by data attributes.
	$found = static fn( $query ) => $editing ? get_posts( $query ) : array_values( array_filter( get_posts( $query ), 'labmates_may_show' ) );
	if ( $options['people'] ) {
		$people = $found(
			array_merge(
				$query,
				array(
					'post__in' => $options['people'],
					'orderby'  => 'post__in',
				)
			)
		);
		return $people ? array( labmates_group( null, '', $people, labmates_layout_for( 'auto', 0, labmates_shown( $people ), $options ) ) ) : array();
	}

	$terms = labmates_sections( $options['sections'] );
	$named = array_fill_keys( array_keys( $terms ), array() );
	$none  = array();
	$gone  = array();
	foreach ( $found( $query ) as $person ) {
		$term = labmates_section_of( $person );
		$key  = $term ? $term->term_id : 0;
		if ( ( $key && ! isset( $terms[ $key ] ) ) || ( ! $key && $options['sections'] ) ) {
			continue; // A section this block does not show.
		}
		if ( 'alumni' === get_post_meta( $person->ID, 'labmates_status', true ) ) {
			$gone[] = $person;
		} elseif ( $key ) {
			$named[ $key ][] = $person;
		} else {
			$none[] = $person;
		}
	}

	// A section's place, for its automatic layout, counts only sections a
	// visitor sees, so the editor lays out the page as the visitor gets it.
	$groups = array();
	$index  = 0;
	foreach ( $editing ? $named : array_filter( $named ) as $key => $people ) {
		$term          = $terms[ $key ];
		$shown         = labmates_shown( $people );
		$group         = labmates_group( $term->slug, $term->name, $people, labmates_layout_for( get_term_meta( $key, 'labmates_layout', true ), $index, $shown, $options ) );
		$group['term'] = $key;
		$groups[]      = $group;
		$index        += $shown ? 1 : 0;
	}
	if ( $none ) {
		$groups[] = labmates_group( '', __( 'Members', 'labmates' ), $none, labmates_layout_for( 'auto', $index, labmates_shown( $none ), $options ) );
	}
	if ( $gone && 'none' !== $options['alumni'] ) {
		// Newest first; usort is stable, so ties keep the roster order.
		usort( $gone, static fn( $a, $b ) => (int) get_post_meta( $b->ID, 'labmates_year_left', true ) <=> (int) get_post_meta( $a->ID, 'labmates_year_left', true ) );
		$alumni           = labmates_group( 'alumni', __( 'Alumni', 'labmates' ), $gone, $options['alumni'] );
		$alumni['alumni'] = true;
		if ( 'section' === $options['alumniGroupBy'] ) {
			$alumni['parts'] = labmates_alumni_parts( $gone, $terms );
		}
		$groups[] = $alumni;
	}
	return $groups;
}

/**
 * One group, as labmates_roster_groups() describes it.
 *
 * @param string|null $slug   Slug.
 * @param string      $name   Heading.
 * @param WP_Post[]   $people People.
 * @param string      $layout Layout.
 * @return array
 */
function labmates_group( $slug, $name, $people, $layout ) {
	return array(
		'slug'   => $slug,
		'name'   => $name,
		'people' => $people,
		'layout' => $layout,
		'alumni' => false,
		'parts'  => array(),
		'term'   => 0,
	);
}

/**
 * How many of these people a visitor sees.
 *
 * @param WP_Post[] $people People.
 * @return int
 */
function labmates_shown( $people ) {
	return count( array_filter( $people, 'labmates_may_show' ) );
}

/**
 * Alumni grouped by the section they were in, in section order; those who
 * had none come last, under "Members".
 *
 * @param WP_Post[]           $people Alumni, newest first.
 * @param array<int, WP_Term> $terms  Sections shown, in order.
 * @return array<int,array{0:string,1:WP_Post[]}>
 */
function labmates_alumni_parts( $people, $terms ) {
	$by = array_fill_keys( array_merge( array_keys( $terms ), array( 0 ) ), array() );
	foreach ( $people as $person ) {
		$term                               = labmates_section_of( $person );
		$by[ $term ? $term->term_id : 0 ][] = $person;
	}
	$parts = array();
	foreach ( array_filter( $by ) as $key => $list ) {
		$parts[] = array( $key ? $terms[ $key ]->name : __( 'Members', 'labmates' ), $list );
	}
	return $parts;
}

/**
 * Which layout a section gets.  The block's choice wins, then the section's
 * own; on "auto" the first section shown, with one or two people, is
 * featured, a section over twenty is compact, and the rest are cards.
 *
 * @param mixed $own     The section's stored layout.
 * @param int   $index   Its place among the sections shown, from 0.
 * @param int   $count   How many people it shows.
 * @param array $options Checked options.
 * @return string
 */
function labmates_layout_for( $own, $index, $count, $options ) {
	if ( 'auto' !== $options['layout'] ) {
		return $options['layout'];
	}
	if ( 'auto' !== $own && in_array( $own, labmates_layouts(), true ) ) {
		return $own;
	}
	if ( 0 === $index && $count <= 2 ) {
		return 'feature';
	}
	return $count > 20 ? 'compact' : 'cards';
}

/**
 * The sections, in their order, keyed by ID; only the chosen ones if any are.
 *
 * @param int[] $only Term IDs, or none for all.
 * @return array<int,WP_Term>
 */
function labmates_sections( $only ) {
	$terms = get_terms(
		array(
			'taxonomy'   => 'labmates_section',
			'hide_empty' => false,
			'include'    => $only,
		)
	);
	$terms = is_array( $terms ) ? $terms : array();
	usort(
		$terms,
		static fn( $a, $b ) => array( (int) get_term_meta( $a->term_id, 'labmates_order', true ), $a->name )
			<=> array( (int) get_term_meta( $b->term_id, 'labmates_order', true ), $b->name )
	);
	return array_column( $terms, null, 'term_id' );
}

/**
 * A person's one section.
 *
 * @param WP_Post $person The person.
 * @return WP_Term|null
 */
function labmates_section_of( $person ) {
	$terms = get_the_terms( $person, 'labmates_section' );
	return is_array( $terms ) && $terms ? $terms[0] : null;
}

/**
 * Hands out an id once per page.  A second roster on the same page gets
 * numbered section ids, and no id at all on a person already given one.
 *
 * @param string $id       Wanted id.
 * @param bool   $numbered Number a repeat rather than drop it.
 * @return string The id to use, or '' for none.
 */
function labmates_unique_id( $id, $numbered ) {
	$used = labmates_used_ids();
	$base = $id;
	for ( $n = 2; isset( $used[ $id ] ); $n++ ) {
		if ( ! $numbered ) {
			return '';
		}
		$id = $base . '-' . $n;
	}
	$used[ $id ] = true;
	labmates_used_ids( $used );
	return $id;
}

/**
 * The ids handed out so far, for the page being drawn.
 *
 * @param array|null $replace New set, to start a new page or restore one.
 * @return array<string,bool> The set before any replacement.
 */
function labmates_used_ids( $replace = null ) {
	static $used = array();
	$was         = $used;
	if ( null !== $replace ) {
		$used = $replace;
	}
	return $was;
}
