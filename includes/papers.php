<?php
/**
 * A person's papers (SPEC §7, design/own-page.md §4): which of teachPress's
 * spellings are theirs, and their papers on their own page and in the
 * Feature layout.  Every read of teachPress is in teachpress.php; this file
 * only draws what that one hands back, laid out by us in the theme's type.
 *
 * A "spelling" is one teachPress author record, a number and a name; the
 * ones picked for a person are stored in their labmates_papers meta.
 *
 * Hooks: the filter labmates_page_papers (their own page), and
 * rest_api_init (the labmates_papers_gone field, and teachpress.php's
 * authors route).  Owns no options.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The most papers drawn on a page.  Past it, a line says how many more
 * there are.
 */
const LABMATES_PAPERS_MAX = 300;

/**
 * The spellings picked as this person: {author, name} pairs, each a
 * teachPress author number and the name it had when picked.
 *
 * @param WP_Post $person The person.
 * @return array<int,array{author:int,name:string}>
 */
function labmates_picked_spellings( $person ) {
	return labmates_sanitize_papers( get_post_meta( $person->ID, 'labmates_papers', true ) );
}

/**
 * Picked spellings that no longer match: teachPress has no author with that
 * number and that exact name (re-imported, so numbers changed).  Nothing is
 * rewritten or deleted on its own; the form says which name went.  Empty
 * when teachPress cannot be read: then nothing can be said.
 *
 * @param WP_Post $person The person.
 * @return array<int,array{author:int,name:string}>
 */
function labmates_papers_gone( $person ) {
	$authors = labmates_teachpress_authors();
	if ( null === $authors ) {
		return array();
	}
	return array_values( array_filter( labmates_picked_spellings( $person ), static fn( $pair ) => ( $authors[ $pair['author'] ]['name'] ?? null ) !== $pair['name'] ) );
}

/**
 * A person's papers, newest first, each once however many of their
 * spellings it carries.  A pair counts only while it still matches, so a
 * number reused by someone else shows nothing.  Empty when teachPress is
 * not ready or could not be read, whole or in part.
 *
 * @param WP_Post $person The person.
 * @return array[]
 */
function labmates_papers_of( $person ) {
	$authors = labmates_teachpress_ready() ? labmates_teachpress_authors() : null;
	$papers  = array();
	foreach ( null === $authors ? array() : labmates_picked_spellings( $person ) as $pair ) {
		if ( ( $authors[ $pair['author'] ]['name'] ?? null ) !== $pair['name'] ) {
			continue;
		}
		$theirs = labmates_teachpress_papers( $pair['author'] );
		if ( null === $theirs ) {
			return array();
		}
		foreach ( $theirs as $paper ) {
			$papers[ $paper['id'] ] = $paper;
		}
	}
	usort( $papers, static fn( $a, $b ) => array( $b['date'], $a['title'] ) <=> array( $a['date'], $b['title'] ) );
	return $papers;
}

/**
 * Where a paper's title links: its address if it is http or https, else
 * its DOI if it has a DOI's shape, else nowhere.
 *
 * @param array $paper A paper.
 * @return string An address, or ''.
 */
function labmates_paper_link( $paper ) {
	$url = (string) strtok( $paper['url'], " \t\r\n" );
	if ( in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true ) ) {
		return labmates_url( $url );
	}
	if ( preg_match( '~^(?:https?://(?:dx\.)?doi\.org/)?(10\.\d{4,9}/[^\s"<>]+)$~i', $paper['doi'], $doi ) ) {
		return str_replace( array( '[', ']' ), array( '%5B', '%5D' ), esc_url( 'https://doi.org/' . $doi[1], array( 'https' ) ) );
	}
	return '';
}

/**
 * One paper: title (linked when it can be), authors as teachPress has
 * them, venue, year; as design/index.html draws it.  All of it is text:
 * nothing from teachPress is printed as HTML.  The Feature layout leaves
 * the authors out, as the design does.
 *
 * @param array                $paper   A paper.
 * @param bool                 $authors Whether to name the authors.
 * @param array<string,string> $pages   Exact spellings that link to a page, and the page's address.
 * @return string
 */
function labmates_draw_paper( $paper, $authors = true, $pages = array() ) {
	$stop  = static fn( $text ) => preg_match( '/[.?!]$/u', $text ) ? '' : '.';
	$title = labmates_text( $paper['title'] );
	$link  = labmates_paper_link( $paper );
	$title = '' === $link ? $title : '<a href="' . $link . '">' . $title . '</a>';
	$year  = (int) substr( $paper['date'], 0, 4 );
	// BibTeX's "A and B", as a list; a semicolon where a name has its own comma.
	$names = array_map( 'trim', explode( ' and ', $authors ? $paper['authors'] : '' ) );
	$names = array_filter( $names );
	$who   = implode( str_contains( $paper['authors'], ',' ) ? '; ' : ', ', $names );
	// A name links when it is, as the form stores a spelling, one in $pages.
	$link  = static function ( $name ) use ( $pages ) {
		$page = $pages ? $pages[ labmates_teachpress_text( $name ) ] ?? '' : '';
		return '' === $page ? labmates_text( $name ) : '<a href="' . esc_url( $page ) . '">' . labmates_text( $name ) . '</a>';
	};
	$parts = array( '<span class="labmates-paper__title">' . $title . '</span>' . $stop( $paper['title'] ) );
	if ( '' !== $who ) {
		$drawn   = implode( str_contains( $paper['authors'], ',' ) ? '; ' : ', ', array_map( $link, $names ) );
		$parts[] = '<span class="labmates-paper__authors">' . $drawn . '</span>' . $stop( $who );
	}
	$where = '' === $paper['venue'] ? '' : '<em class="labmates-paper__venue">' . labmates_text( $paper['venue'] ) . '</em>';
	$where = implode( ', ', array_filter( array( $where, $year ? (string) $year : '' ) ) );
	if ( '' !== $where ) {
		$parts[] = $where . '.';
	}
	return '<li class="labmates-paper">' . implode( ' ', $parts ) . "</li>\n";
}

/**
 * Their papers on their own page: a "Papers" heading one level below the
 * theme's title, then each year, newest first.  Through the filter in
 * labmates_page_papers(); the page answers only for someone shown.
 *
 * @param string  $html   What is there already.
 * @param WP_Post $person The person.
 * @return string
 */
function labmates_papers_on_page( $html, $person ) {
	$papers = labmates_papers_of( $person );
	if ( ! $papers ) {
		return $html;
	}
	$years = array();
	foreach ( array_slice( $papers, 0, LABMATES_PAPERS_MAX ) as $paper ) {
		$years[ substr( $paper['date'], 0, 4 ) ][] = labmates_draw_paper( $paper );
	}
	$out = "<section class=\"labmates-papers\" aria-labelledby=\"labmates-papers\">\n<h2 class=\"labmates-papers__title\" id=\"labmates-papers\">" . esc_html__( 'Papers', 'labmates' ) . "</h2>\n";
	foreach ( $years as $year => $items ) {
		$year = (int) $year ? (string) (int) $year : __( 'Undated', 'labmates' );
		$out .= '<h3 class="labmates-papers__year">' . esc_html( $year ) . "</h3>\n<ul class=\"labmates-papers__list\" role=\"list\">\n" . implode( '', $items ) . "</ul>\n";
	}
	if ( count( $papers ) > LABMATES_PAPERS_MAX ) {
		/* translators: 1: how many papers are shown, 2: how many there are. */
		$out .= '<p class="labmates-papers__more">' . esc_html( sprintf( __( 'The latest %1$d of %2$d papers are shown here.', 'labmates' ), LABMATES_PAPERS_MAX, count( $papers ) ) ) . "</p>\n";
	}
	return $html . $out . "</section>\n";
}

/**
 * The Feature layout's latest three under "Recent papers", then "All 64
 * papers" linking to their page if they have one; without a page, just the
 * three.  As design/index.html draws it.
 *
 * @param WP_Post $person The person.
 * @param int     $level  Heading level of their name.
 * @return string
 */
function labmates_draw_feature_papers( $person, $level ) {
	$papers = labmates_papers_of( $person );
	if ( ! $papers ) {
		return '';
	}
	$items = implode( '', array_map( static fn( $paper ) => labmates_draw_paper( $paper, false ), array_slice( $papers, 0, 3 ) ) );
	$count = count( $papers );
	if ( $count > 3 && labmates_has_page( $person ) ) {
		/* translators: %d: how many papers. */
		$all = sprintf( _n( 'All %d paper', 'All %d papers', $count, 'labmates' ), $count );
		/* translators: Hidden text read after "All 64 papers" to say whose, as in "All 64 papers, Jane Doe".  %s: a person's name. */
		$whose  = sprintf( __( ', %s', 'labmates' ), $person->post_title );
		$items .= '<li><a href="' . esc_url( get_permalink( $person ) ) . '">' . esc_html( $all ) . '<span class="screen-reader-text">' . labmates_text( $whose ) . "</span></a></li>\n";
	}
	$level = min( 6, $level + 1 );
	return sprintf( "<h%1\$d class=\"labmates-person__papers-title\">%2\$s</h%1\$d>\n<ul class=\"labmates-person__papers\" role=\"list\">\n%3\$s</ul>", $level, esc_html__( 'Recent papers', 'labmates' ), $items );
}

/**
 * Which picked spellings have gone, for the form: null when teachPress is
 * not ready, so the form offers no picker.
 */
function labmates_register_papers_field() {
	register_rest_field(
		'labmates_person',
		'labmates_papers_gone',
		array(
			'get_callback' => static fn( $data ) => labmates_teachpress_ready() && current_user_can( 'edit_post', (int) $data['id'] ) ? labmates_papers_gone( get_post( (int) $data['id'] ) ) : null,
			'schema'       => array(
				'description' => __( 'Spellings picked for this person that teachPress no longer has.  Null when teachPress is not ready.', 'labmates' ),
				'type'        => array( 'array', 'null' ),
				'context'     => array( 'edit' ),
				'readonly'    => true,
			),
		)
	);
}

/**
 * Hooks the page's papers, the form's field and the picker's route.
 */
function labmates_watch_papers() {
	add_filter( 'labmates_page_papers', 'labmates_papers_on_page', 10, 2 );
	add_action( 'rest_api_init', 'labmates_register_papers_field' );
	add_action( 'rest_api_init', 'labmates_register_authors_route' );
}
