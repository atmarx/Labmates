<?php
/**
 * People read back out of a page's plain copy (SPEC §10) who are not in
 * this site's records: a page brought in from another site, or a site that
 * lost its people.  Brought in by the import's own machinery (import.php),
 * always hidden, with no record of either kind (SPEC §8, rule 2): a copy is
 * whatever somebody typed into a page.
 *
 * Of the three copy files: copy.php writes copies; read.php reads one
 * copy's markup back; this file reads a whole page's copies and decides
 * who in them is not in the records.  It hooks nothing and owns no
 * options.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * What the copies in a page hold: every roster block's, read together.
 * Only inside our own block; data-labmates-* attributes typed anywhere else
 * in the page are not read.  A page whose roster was converted to plain blocks holds none.
 *
 * @param int $page The page.
 * @return array From labmates_read_copy().
 */
function labmates_page_copy( $page ) {
	$copies = '';
	$find   = static function ( $blocks ) use ( &$find, &$copies ) {
		foreach ( $blocks as $block ) {
			$copies .= 'labmates/roster' === $block['blockName'] ? $block['innerHTML'] : '';
			$find( $block['innerBlocks'] );
		}
	};
	$find( parse_blocks( (string) get_post_field( 'post_content', $page, 'raw' ) ) );
	return labmates_read_copy( $copies );
}

/**
 * Who in this site's records a copy may name (rule A): a person with the
 * slug the copy gives (data-labmates-person) and the same name, in any
 * status, the bin included.  The slug alone proves nothing: on the site
 * that wrote the copy it was someone else's, perhaps.  Nobody here is ever
 * changed because a copy named them.  Anyone a copy names who is not here
 * is a "stranger".
 *
 * @return array<string,true> "slug\nname" => true.
 */
function labmates_known_people() {
	$known = array();
	foreach ( get_posts( array( 'post_type' => 'labmates_person', 'post_status' => array_keys( get_post_stati() ), 'posts_per_page' => -1 ) ) as $person ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$slug = preg_replace( '/__trashed$/', '', $person->post_name ); // The bin renames them.
		if ( '' !== $slug ) {
			$known[ $slug . "\n" . labmates_import_text( $person->post_title, 200 ) ] = true;
		}
	}
	return $known;
}

/**
 * The candidates in a page's copy: everyone not in the records and not
 * brought in before, in the import's own shape
 * (labmates_import_candidates()), without its teams.
 *
 * @param array $memory From labmates_import_memory().
 * @param int   $page   The page.
 * @return array{candidates:array[],skipped:array[],complete:bool} The
 *               people to bring in; those that cannot be, with why; and
 *               whether the copy was read to the end.
 */
function labmates_copy_candidates( $memory, $page ) {
	$read       = labmates_page_copy( $page );
	$known      = labmates_known_people();
	$sections   = array_column( $read['sections'], 'name', 'slug' );
	$candidates = array();
	$skipped    = array();
	$names      = array();
	// A section is named by its heading; one not drawn (only alumni in it) by its slug, if one here has it.
	$here = static fn( $slug ) => '' !== $slug && get_term_by( 'slug', $slug, 'labmates_section' ) ? get_term_by( 'slug', $slug, 'labmates_section' )->name : '';
	foreach ( $read['people'] as $i => $found ) {
		$fields = $found['fields'];
		$name   = labmates_import_text( $fields['name'] ?? '', 200 );
		if ( '' === $name ) {
			$skipped[] = array(
				'team'  => __( 'This page', 'labmates' ),
				'place' => $i + 1,
				'why'   => 'no_name',
			);
			continue;
		}
		$fold           = mb_strtolower( $name );
		$names[ $fold ] = ( $names[ $fold ] ?? 0 ) + 1;
		$hash           = labmates_import_hash( $memory['key'], '', $name, $names[ $fold ], 'copy' );
		if ( isset( $known[ $found['slug'] . "\n" . $name ] ) || isset( $memory['seen'][ $hash ] ) ) {
			continue;
		}
		$text         = static fn( $key ) => labmates_import_text( $fields[ $key ] ?? '', 200 );
		$candidates[] = array(
			'team'  => array(
				'id'     => 'copy:' . $found['section'],
				'name'   => labmates_import_text( $sections[ $found['section'] ] ?? $here( $found['section'] ), 200 ),
				'public' => false, // Rule 2.
			),
			'place' => $i + 1,
			'name'  => $name,
			'hash'  => $hash,
			'entry' => array(
				'role'  => $fields['role'] ?? '',
				'blurb' => $fields['blurb'] ?? '',
				'photo' => $fields['photo']['src'] ?? '',
				'found' => $fields['photo']['id'] ?? 0,
				'links' => $fields['links'] ?? array(),
				'email' => $fields['email'] ?? '',
				'known' => false,
				'meta'  => array(
					'labmates_pronouns'    => $text( 'pronouns' ),
					'labmates_status'      => $found['status'],
					'labmates_year_joined' => $fields['year_joined'] ?? 0,
					'labmates_year_left'   => $fields['year_left'] ?? 0,
					'labmates_now_at'      => $text( 'now_at' ),
					'labmates_now_at_url'  => $fields['now_at_url'] ?? '',
				),
			),
		);
	}
	return array(
		'candidates' => $candidates,
		'skipped'    => $skipped,
		'complete'   => $read['complete'],
	);
}

/**
 * How many strangers are named by the copies a page keeps as written
 * elsewhere (labmates_strangers_to_keep()).
 *
 * @param int $page The page.
 * @return int
 */
function labmates_page_stranger_count( $page ) {
	$kept = array();
	labmates_put_copies( (string) get_post_field( 'post_content', $page, 'raw' ), false, false, $kept );
	return array_sum( $kept );
}

/**
 * How many candidates a page's copy holds: people not in the records who
 * were never brought in, for the roster in the editor.
 *
 * @param int $page The page.
 * @return int
 */
function labmates_copy_candidate_count( $page ) {
	return $page && has_block( 'labmates/roster', (int) $page ) ? count( labmates_copy_candidates( labmates_import_memory(), $page )['candidates'] ) : 0;
}
