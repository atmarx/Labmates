<?php
/**
 * Beside teachPress (SPEC §7): the one file that names its functions,
 * classes or tables.  Read only, never written.
 *
 * Read from teachPress 9.0.13's own source, not its version string
 * (get_tp_version() there says 9.0.12).  Two of its functions are called:
 * TP_Authors::get_authors_occurence() with no arguments, and
 * TP_Publications::get_publications() with WordPress's ARRAY_A and either
 * an author's number, a whole number, or nothing else at all.  Nothing
 * typed by anyone is handed to it: names are matched here, in PHP.  No
 * query of its tables is ours.
 *
 * Whatever comes back is untrusted text from whoever imported a BibTeX
 * file.  It is checked for shape here and escaped where it is drawn
 * (papers.php).  If teachPress throws, warns, prints, fails a query or
 * answers in a shape we do not know, the read gives nothing and the papers
 * go quiet: one maintainer, no promised interface, so this is the line.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether teachPress is here with the very things we call.  Everything else
 * asks this first.
 *
 * @return bool
 */
function labmates_teachpress_ready() {
	return class_exists( 'TP_Authors', false ) && class_exists( 'TP_Publications', false )
		&& is_callable( array( 'TP_Authors', 'get_authors_occurence' ) )
		&& is_callable( array( 'TP_Publications', 'get_publications' ) );
}

/**
 * Runs one read of teachPress with nothing let out: no database error
 * printed, no warning, no output, no exception.  Gives null when anything
 * went wrong or the answer is not a list.
 *
 * @param callable $read The read.
 * @return array|null
 */
function labmates_teachpress_quietly( $read ) {
	global $wpdb;
	if ( ! labmates_teachpress_ready() ) {
		return null;
	}
	$quiet            = $wpdb->suppress_errors( true );
	$wpdb->last_error = '';
	set_error_handler( '__return_true' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- a warning from teachPress is a failed read here, not output; restored below.
	ob_start();
	try {
		$rows = $read();
	} catch ( Throwable $e ) {
		$rows = null;
	} finally {
		ob_end_clean();
		restore_error_handler();
		$wpdb->suppress_errors( $quiet );
	}
	return '' === $wpdb->last_error && is_array( $rows ) ? $rows : null;
}

/**
 * Text from teachPress as plain text: its author names are stored with HTML
 * entities (O&#039;Brien), so they are decoded and then cleaned as any text
 * of ours is.  The same function makes the name the form stores and the one
 * it is compared with.
 *
 * @param mixed $text Anything.
 * @return string
 */
function labmates_teachpress_text( $text ) {
	return mb_substr( sanitize_text_field( html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), 0, 200 );
}

/**
 * Every author teachPress has, with how many papers each is on (as an
 * author or an editor; teachPress counts both).
 *
 * @return array<int,array{name:string,count:int}>|null Null if it could not be read.
 */
function labmates_teachpress_authors() {
	$rows    = labmates_teachpress_quietly( static fn() => TP_Authors::get_authors_occurence() );
	$authors = array();
	foreach ( $rows ?? array() as $row ) {
		if ( ! is_array( $row ) || ! is_numeric( $row['author_id'] ?? null ) || ! is_numeric( $row['count'] ?? null ) || ! is_scalar( $row['name'] ?? null ) ) {
			return null; // Not the shape 9.0.13 answers in.
		}
		$authors[ (int) $row['author_id'] ] = array(
			'name'  => labmates_teachpress_text( $row['name'] ),
			'count' => (int) $row['count'],
		);
	}
	return null === $rows ? null : $authors;
}

/**
 * One author's papers, as raw text in a shape of our own.
 *
 * @param int $author An author's number.
 * @return array[]|null Null if they could not be read.
 */
function labmates_teachpress_papers( $author ) {
	$author = (int) $author;
	if ( $author < 1 ) {
		return array(); // teachPress reads 0 as "no filter": every paper on the site.
	}
	return labmates_teachpress_shaped(
		labmates_teachpress_quietly(
			static fn() => TP_Publications::get_publications(
				array(
					'author_id'   => $author,
					'output_type' => ARRAY_A,
				)
			)
		)
	);
}

/**
 * The newest papers teachPress holds, for the Papers block's whole group
 * (SPEC §7.1), at most LABMATES_PAPERS_MAX of them.  The same function
 * with no filter at all; its limit and order are ours, fixed, and nothing
 * typed by anyone reaches it.  It gives the same columns whatever is asked,
 * so the read cannot be narrowed.
 *
 * @return array[]|null Null if they could not be read.
 */
function labmates_teachpress_all_papers() {
	return labmates_teachpress_shaped(
		labmates_teachpress_quietly(
			static fn() => TP_Publications::get_publications(
				array(
					'order'       => 'date DESC, title ASC',
					'limit'       => '0,' . (int) LABMATES_PAPERS_MAX,
					'output_type' => ARRAY_A,
				)
			)
		)
	);
}

/**
 * How many papers teachPress holds, from its own count (the same function
 * with its count flag: one COUNT over the same selection, no rows).
 *
 * @return int|null Null if it could not be read.
 */
function labmates_teachpress_paper_count() {
	$count = labmates_teachpress_quietly( static fn() => array( TP_Publications::get_publications( array(), true ) ) );
	return null !== $count && is_numeric( $count[0] ) ? (int) $count[0] : null;
}

/**
 * Rows of papers from teachPress in a shape of our own; null for a row
 * of a shape we do not know.
 *
 * @param array|null $rows What a read gave.
 * @return array[]|null
 */
function labmates_teachpress_shaped( $rows ) {
	$papers = array();
	$text   = static fn( $row, $key ) => is_scalar( $row[ $key ] ?? null ) ? trim( (string) $row[ $key ] ) : '';
	foreach ( $rows ?? array() as $row ) {
		if ( ! is_array( $row ) || ! is_numeric( $row['pub_id'] ?? null ) ) {
			return null;
		}
		$venue    = array_filter( array_map( static fn( $key ) => $text( $row, $key ), array( 'journal', 'booktitle', 'publisher', 'school', 'institution', 'howpublished' ) ) );
		$papers[] = array(
			'id'      => (int) $row['pub_id'],
			'title'   => $text( $row, 'title' ),
			'authors' => $text( $row, 'author' ),
			'venue'   => (string) reset( $venue ),
			'date'    => preg_match( '/^\d{4}-\d{2}-\d{2}/', $text( $row, 'date' ) ) ? substr( $text( $row, 'date' ), 0, 10 ) : '0000-00-00',
			'url'     => $text( $row, 'url' ),
			'doi'     => $text( $row, 'doi' ),
		);
	}
	return null === $rows ? null : $papers;
}

/**
 * The route the picker searches (SPEC §6.5): teachPress's authors whose
 * names hold any word typed, those holding the most words first, then the
 * most papers.  Any order and any case, commas and full stops ignored, so
 * "Smith, Jane" finds Jane Smith first (§13.5), and her other spellings
 * ("Smith, J.") still show under it.  Matched here, in our own code:
 * nothing typed by anyone is handed to teachPress.  Read only; for whoever
 * may manage people; not there at all when teachPress is not ready.
 */
function labmates_register_authors_route() {
	if ( ! labmates_teachpress_ready() ) {
		return;
	}
	register_rest_route(
		'labmates/v1',
		'/authors',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'labmates_authors_route',
			'permission_callback' => static fn() => current_user_can( labmates_manage_capability() )
				? true
				: new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to see people.', 'labmates' ), array( 'status' => rest_authorization_required_code() ) ),
			'args'                => array(
				'search' => array(
					'description'       => __( 'Their name as it appears on papers.', 'labmates' ),
					'type'              => 'string',
					'default'           => '',
					'maxLength'         => 100,
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}

/**
 * At most twenty authors, each {id, name, count} and nothing else.
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response
 */
function labmates_authors_route( $request ) {
	$fold  = static fn( $text ) => mb_strtolower( remove_accents( (string) $text ) );
	$words = array_filter( preg_split( '/[\s,.;]+/u', $fold( $request['search'] ) ), static fn( $word ) => mb_strlen( $word ) > 1 );
	$found = array();
	foreach ( $words ? labmates_teachpress_authors() ?? array() : array() as $id => $author ) {
		$hits = count( array_filter( $words, static fn( $word ) => str_contains( $fold( $author['name'] ), $word ) ) );
		if ( $hits ) {
			$found[] = array( $hits, $author['count'], $author['name'], $id );
		}
	}
	usort( $found, static fn( $a, $b ) => array( $b[0], $b[1], $a[2] ) <=> array( $a[0], $a[1], $b[2] ) );
	$answer = array_map(
		static fn( $hit ) => array(
			'id'    => $hit[3],
			'name'  => $hit[2],
			'count' => $hit[1],
		),
		array_slice( $found, 0, 20 )
	);
	return rest_ensure_response( $answer );
}
