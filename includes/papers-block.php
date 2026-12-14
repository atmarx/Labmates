<?php
/**
 * The Papers block (SPEC §7.1): a list of the papers teachPress holds,
 * placed like any block and drawn by us, with the drawing a person's own
 * page uses (papers.php).  Three options, each checked here; any other
 * attribute in a page is not read.  For the whole group the block saves
 * teachPress's own shortcode for the same list, for when Labmates is gone;
 * for one person it saves nothing.  While Labmates is here the saved text
 * is never run.
 *
 * Hooks: init (the block, labmates/papers), enqueue_block_editor_assets
 * (the people the editor may pick), and rest_dispatch_request with
 * rest_request_after_callbacks (the editor's preview).  Owns no options.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the block.  It is registered with teachPress or without, so a
 * page that holds it can say why it is empty; the editor offers it only
 * while teachPress is ready (the inserter reads labmatesPapers.ready).
 */
function labmates_register_papers_block() {
	$block = register_block_type(
		dirname( __DIR__ ) . '/build/papers',
		array( 'render_callback' => 'labmates_render_papers' )
	);
	foreach ( $block ? $block->editor_script_handles : array() as $handle ) {
		wp_set_script_translations( $handle, 'labmates' );
	}
}

/**
 * What the editor needs to know, before the block's script: whether
 * teachPress is ready, and the people who may be chosen, by number and
 * name only.  Only people who are shown, whose names are on the public
 * roster already.  Nothing of teachPress's leaves the server here.
 */
function labmates_papers_block_data() {
	$ready = labmates_teachpress_ready();
	$data  = array(
		'ready'  => $ready,
		'people' => array(),
	);
	if ( $ready && current_user_can( 'edit_posts' ) ) {
		foreach ( labmates_papers_people() as $person ) {
			$data['people'][] = array(
				'id'   => $person->ID,
				'name' => $person->post_title,
			);
		}
	}
	wp_add_inline_script( 'labmates-papers-editor-script', 'window.labmatesPapers = ' . wp_json_encode( $data ) . ';', 'before' );
}

/**
 * Everyone shown, by name.
 *
 * @return WP_Post[]
 */
function labmates_papers_people() {
	$people = get_posts(
		array(
			'post_type'      => 'labmates_person',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	return array_values( array_filter( $people, 'labmates_may_show' ) );
}

/**
 * A person's picked spellings that teachPress still has, number and name.
 *
 * @param WP_Post $person  The person.
 * @param array   $authors teachPress's authors (labmates_teachpress_authors()).
 * @return array<int,string> Number => name.
 */
function labmates_papers_matching( $person, $authors ) {
	$found = array();
	foreach ( labmates_picked_spellings( $person ) as $pair ) {
		if ( ( $authors[ $pair['author'] ]['name'] ?? null ) === $pair['name'] ) {
			$found[ $pair['author'] ] = $pair['name'];
		}
	}
	return $found;
}

/**
 * The block's options, each checked against its list (SPEC §6.2): whose (a
 * person's number, or 0 for the whole group), by year, and how many (0 for
 * all, else the latest that many, at most LABMATES_PAPERS_MAX).
 *
 * @param mixed $attributes Block attributes, from anywhere.
 * @return array{person:int,byYear:bool,latest:int}
 */
function labmates_papers_options( $attributes ) {
	$given  = is_array( $attributes ) ? $attributes : array();
	$person = $given['person'] ?? 0;
	$latest = $given['latest'] ?? 0;
	return array(
		'person' => is_int( $person ) && $person > 0 ? $person : 0,
		'byYear' => is_bool( $given['byYear'] ?? null ) ? $given['byYear'] : true,
		'latest' => is_int( $latest ) && $latest > 0 && $latest <= LABMATES_PAPERS_MAX ? $latest : 0,
	);
}

/**
 * The papers a block lists, newest first, and how many there are in all.
 * One person: their own page's read, and nothing at all unless they are
 * shown now (SPEC §4).  The whole group: the newest papers teachPress
 * holds, as many as a page draws, and teachPress's own count.
 *
 * @param array $options Checked options.
 * @return array{0:array[],1:int}
 */
function labmates_papers_listed( $options ) {
	if ( $options['person'] ) {
		$person = get_post( $options['person'] );
		$papers = $person && labmates_may_show( $person ) ? labmates_papers_of( $person ) : array();
		return array( $papers, count( $papers ) );
	}
	$papers = labmates_teachpress_all_papers() ?? array();
	usort( $papers, static fn( $a, $b ) => array( $b['date'], $a['title'] ) <=> array( $a['date'], $b['title'] ) );
	return array( $papers, max( count( $papers ), (int) labmates_teachpress_paper_count() ) );
}

/**
 * Which exact spellings link to whose page, worked out once for the whole
 * list.  Each spelling is counted over everyone shown (nobody hidden is
 * counted, which would give them away); it links only when exactly one
 * shown person picked it, teachPress still has it, and they have a page.
 *
 * @return array<string,string> Name => address.
 */
function labmates_papers_pages() {
	$authors = labmates_teachpress_authors();
	$whose   = array();
	foreach ( null === $authors ? array() : labmates_papers_people() as $person ) {
		foreach ( labmates_papers_matching( $person, $authors ) as $name ) {
			$whose[ $name ][ $person->ID ] = $person;
		}
	}
	$pages = array();
	foreach ( $whose as $name => $people ) {
		$person = reset( $people );
		if ( 1 === count( $people ) && labmates_has_page( $person ) ) {
			$pages[ $name ] = get_permalink( $person );
		}
	}
	return $pages;
}

/**
 * Whether this drawing is for the editor: core's block renderer, drawing
 * this block.  The editor is told in a sentence why a list is empty; a
 * visitor is told nothing.
 *
 * @param bool|null $on Set, or null to ask.
 * @return bool
 */
function labmates_papers_in_editor( $on = null ) {
	static $is = false;
	if ( null !== $on ) {
		$is = (bool) $on;
	}
	return $is;
}

/**
 * The block on the page.  The text it saved, teachPress's shortcode, is
 * never used here: it is dropped, so WordPress's shortcode pass, which
 * comes after the blocks are drawn, never sees it.
 *
 * @param array  $attributes Block attributes.
 * @param string $content    The saved fallback, unused.
 * @return string
 */
function labmates_render_papers( $attributes, $content = '' ) {
	unset( $content );
	$editor = labmates_papers_in_editor();
	$say    = static fn( $words ) => $editor ? '<div ' . get_block_wrapper_attributes() . '><p class="labmates-papers__none">' . esc_html( $words ) . '</p></div>' : '';
	if ( ! labmates_teachpress_ready() ) {
		return $say( __( 'teachPress is not active, so there are no papers to list.', 'labmates' ) );
	}
	$options                = labmates_papers_options( $attributes );
	list( $papers, $count ) = labmates_papers_listed( $options );
	if ( ! $papers ) {
		return $say( $options['person'] ? __( 'No papers to list for this person.', 'labmates' ) : __( 'No papers to list.', 'labmates' ) );
	}
	$shown = array_slice( $papers, 0, $options['latest'] ? $options['latest'] : LABMATES_PAPERS_MAX );
	$pages = labmates_papers_pages();
	$lists = array();
	foreach ( $shown as $paper ) {
		$year             = $options['byYear'] ? substr( $paper['date'], 0, 4 ) : '';
		$lists[ $year ][] = labmates_draw_paper( $paper, true, $pages );
	}
	$out = '';
	foreach ( $lists as $year => $items ) {
		if ( $options['byYear'] ) {
			$year = (int) $year ? (string) (int) $year : __( 'Undated', 'labmates' );
			$out .= '<h2 class="labmates-papers__year">' . esc_html( $year ) . "</h2>\n";
		}
		$out .= "<ul class=\"labmates-papers__list\" role=\"list\">\n" . implode( '', $items ) . "</ul>\n";
	}
	if ( ! $options['latest'] && $count > count( $shown ) ) {
		/* translators: 1: how many papers are shown, 2: how many there are. */
		$out .= '<p class="labmates-papers__more">' . esc_html( sprintf( __( 'Showing the latest %1$d of %2$d.', 'labmates' ), count( $shown ), $count ) ) . "</p>\n";
	}
	return '<div ' . get_block_wrapper_attributes() . '>' . $out . "</div>\n";
}

/**
 * Turns the editor's sentences on for core's block renderer drawing this
 * block, once its own permission check has passed; off when it ends.
 *
 * @param mixed           $result  A short-circuit result, if any.
 * @param WP_REST_Request $request The request.
 * @return mixed
 */
function labmates_papers_editor_begin( $result, $request ) {
	labmates_papers_in_editor( null === $result && '/wp/v2/block-renderer/labmates/papers' === $request->get_route() );
	return $result;
}

/**
 * The editor's sentences end with the call that began them.
 *
 * @param mixed $response The response.
 * @return mixed
 */
function labmates_papers_editor_end( $response ) {
	labmates_papers_in_editor( false );
	return $response;
}

/**
 * Hooks the block.
 */
function labmates_watch_papers_block() {
	add_action( 'init', 'labmates_register_papers_block' );
	add_action( 'enqueue_block_editor_assets', 'labmates_papers_block_data' );
	add_filter( 'rest_dispatch_request', 'labmates_papers_editor_begin', 1000, 2 );
	add_filter( 'rest_request_after_callbacks', 'labmates_papers_editor_end' );
}
