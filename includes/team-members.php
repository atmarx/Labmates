<?php
/**
 * Coming from Team Members (SPEC §8): the one file that names its post
 * type, its meta keys or its shortcode.  Read only, never written, and
 * read through WordPress's own functions, so it needs Team Members' data
 * and not its code: a host may have blocked the plugin first.
 *
 * Read from Team Members 5.4.2's own source:
 *
 * - A team is a post of type `tmm` (not public, title only).  Its people
 *   are one array in the meta key `_tmm_head`, in the order shown; the
 *   array's keys may have gaps, so the place is counted, not read.
 * - Each entry holds strings: `_tmm_firstname`, `_tmm_lastname`, `_tmm_job`
 *   (HTML), `_tmm_desc` (HTML, shortcodes run when shown), `_tmm_photo`
 *   (the picture's address, not its number), `_tmm_photo_url` (a link on
 *   the picture), and three links, each `_tmm_sc_typeN`, `_tmm_sc_titleN`,
 *   `_tmm_sc_urlN`.  A link of type `nada` is not drawn; `email` is drawn
 *   as a mail link, `phone` as a call link.  An empty first name is saved
 *   as "Untitled".
 * - There is no setting that hides a field or a person: the team's other
 *   keys are columns, colour, alignment, font, link behaviour and order
 *   (`random` shuffles at each view).  Its paid version, which is not read
 *   here, can hide a person; an entry holding any key 5.4.2 does not write
 *   is treated as one that may have been hidden.
 * - A team reaches a page only by the shortcode `[tmm name="slug"]`, which
 *   draws it only if the team is published.  The shortcode can be typed
 *   into a post's or page's content (classic, Shortcode block, paragraph),
 *   a reusable block, a template, a widget, or run by a theme's PHP.  There
 *   is no block and no widget of its own.
 *
 * Which placements count (rule 1): the team is published, has a slug, and
 * `[tmm name="{that slug}"]`, not escaped as `[[tmm …]]`, is in the content
 * of a post or page that is published with no password.  Nothing else
 * counts: not a widget, a template, a reusable block, PHP, a private,
 * draft, scheduled or protected page, or `[tmm]` with no name (which draws
 * the five newest teams).  Nor a code inside an HTML comment, a block's
 * delimiters among them: WordPress never runs one there.  (One in a `<pre>`
 * or `<code>` it does run, and counts; a code block saves `[` as `&#91;`,
 * which is no code.)  Whether Team Members is running now is not asked: a
 * host may have switched it off on the day it mattered.
 *
 * And who did it: Team Members gives its teams ordinary post rights, so an
 * Author, who may not manage people here, can publish a team and a post
 * placing it.  So a team counts only if its recorded author may manage
 * people, and at least one page placing it has an author who may, both
 * asked as the import runs (labmates_written_by_managers()).
 *
 * The import itself is in import.php.  This file hooks nothing and owns no
 * options; its own functions are named labmates_team_members_*.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every key Team Members 5.4.2 writes on an entry.
 *
 * @return string[]
 */
function labmates_team_members_entry_keys() {
	$keys = array( '_tmm_firstname', '_tmm_lastname', '_tmm_job', '_tmm_desc', '_tmm_photo', '_tmm_photo_url' );
	foreach ( array( 1, 2, 3 ) as $i ) {
		array_push( $keys, "_tmm_sc_type$i", "_tmm_sc_title$i", "_tmm_sc_url$i" );
	}
	return $keys;
}

/**
 * Whether there is anything of Team Members' to bring in.
 *
 * @return bool
 */
function labmates_import_has_data() {
	return (bool) get_posts( labmates_team_members_query( array( 'posts_per_page' => 1 ) ) );
}

/**
 * What finds the teams: every one holding people, oldest first, in any
 * status but the bin.  A team in the bin is left where it is.
 *
 * @param array $more Query arguments to add.
 * @return array
 */
function labmates_team_members_query( $more = array() ) {
	return array_merge(
		array(
			'post_type'      => 'tmm',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => -1,
			'orderby'        => array(
				'date' => 'ASC',
				'ID'   => 'ASC',
			),
			'meta_key'       => '_tmm_head', // phpcs:ignore WordPress.DB.SlowDBQuery -- a handful of teams.
			'no_found_rows'  => true,
		),
		$more
	);
}

/**
 * Whether a team, a page or a picture is the work of people who may manage
 * people, asked now: its recorded author, whoever last saved it in the
 * dashboard, and whoever made its latest revision.  One deleted or demoted
 * may not.  The author alone is not enough where a site keeps managing
 * people for fewer roles than may edit one another's posts: there, someone
 * who may not manage people can still save into a manager's team or page.
 *
 * What this cannot see, and SPEC §8 says so: a deleted user's posts handed
 * to a manager read as the manager's from then on.
 *
 * @param int        $post   The team, page, post or picture.
 * @param int|string $author Its recorded author.
 * @return bool
 */
function labmates_written_by_managers( $post, $author ) {
	$may      = static fn( $user ) => (int) $user > 0 && user_can( (int) $user, labmates_manage_capability() );
	$last     = (string) get_post_meta( $post, '_edit_last', true );
	$revision = get_posts(
		array(
			'post_type'      => 'revision',
			'post_status'    => 'inherit',
			'post_parent'    => (int) $post,
			'posts_per_page' => 1,
			'orderby'        => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
		)
	);
	return $may( $author ) && ( '' === $last || $may( $last ) ) && ( ! $revision || $may( $revision[0]->post_author ) );
}

/**
 * Whether everyone on this site who may edit other people's posts or pages
 * may also manage people.  On WordPress's own roles with the capability as
 * shipped, yes.  Where it is no (managing people kept for fewer roles, or a
 * role made by hand), the import cannot know whose doing a public page is:
 * publishing a manager's draft over REST, or editing a page with revisions
 * switched off, leaves no trace for labmates_written_by_managers() to ask.  Then
 * nobody arrives shown.
 *
 * Not seen: a right given to one user and not through a role.
 *
 * @return bool
 */
function labmates_only_managers_edit_others() {
	foreach ( wp_roles()->role_objects as $role ) {
		if ( ( $role->has_cap( 'edit_others_posts' ) || $role->has_cap( 'edit_others_pages' ) ) && ! $role->has_cap( labmates_manage_capability() ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The teams, oldest first: id, name (plain text), public (rule 1), the
 * posts placing it (pages, whoever wrote them; shown_on, those whose
 * author may manage people) and the entries as stored, in order.  Nothing
 * is unserialized here: WordPress's own get_post_meta() reads the array.
 *
 * @return array[]
 */
function labmates_team_members_teams() {
	$placed = labmates_team_members_placements();
	$agree  = labmates_only_managers_edit_others();
	$teams  = array();
	foreach ( get_posts( labmates_team_members_query() ) as $team ) {
		$head     = get_post_meta( $team->ID, '_tmm_head', true );
		$where    = '' === $team->post_name ? array() : $placed[ $team->post_name ] ?? array();
		$shown_on = array_keys( array_filter( $where ) );
		$teams[]  = array(
			'id'       => $team->ID,
			'name'     => labmates_import_text( $team->post_title, 200 ),
			'public'   => $agree && 'publish' === $team->post_status && $shown_on && labmates_written_by_managers( $team->ID, $team->post_author ),
			'pages'    => array_keys( $where ),
			'shown_on' => $shown_on,
			'entries'  => is_array( $head ) ? array_values( $head ) : array(),
		);
	}
	return $teams;
}

/**
 * The slugs named by a team shortcode in a published post or page with no
 * password, as Team Members would look them up, outside HTML comments.
 *
 * @return array<string,array<int,bool>> Slug => each placing post => whether its author may manage people.
 */
function labmates_team_members_placements() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- finding a shortcode in content has no API; on an import only.
	$rows   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_author, post_content FROM {$wpdb->posts} WHERE post_type IN ( 'post', 'page' ) AND post_status = 'publish' AND post_password = '' AND post_content LIKE %s ORDER BY ID",
			'%' . $wpdb->esc_like( '[tmm' ) . '%'
		)
	);
	$placed = array();
	foreach ( $rows as $row ) {
		// As wp_html_split() reads one: a comment with no end runs to the end.
		preg_match_all( '/' . get_shortcode_regex( array( 'tmm' ) ) . '/', (string) preg_replace( '/<!--.*?(?:-->|$)/s', '', $row->post_content ), $found, PREG_SET_ORDER );
		foreach ( $found as $code ) {
			$atts = shortcode_parse_atts( $code[3] );
			$slug = is_array( $atts ) && is_string( $atts['name'] ?? null ) ? sanitize_title_for_query( $atts['name'] ) : '';
			if ( ! ( '[' === $code[1] && ']' === $code[6] ) && '' !== $slug ) {
				$placed[ $slug ][ (int) $row->ID ] = labmates_written_by_managers( (int) $row->ID, $row->post_author );
			}
		}
	}
	return $placed;
}

/**
 * A team's entries as the import counts them: place, entry, name and the
 * hash that remembers it (labmates_import_hash()); name '' for one that
 * has none or cannot be read.
 *
 * @param string $key     The site's key.
 * @param int    $team    The team.
 * @param array  $entries As stored.
 * @return array[]
 */
function labmates_team_members_entries( $key, $team, $entries ) {
	$names = array();
	$out   = array();
	foreach ( $entries as $i => $raw ) {
		$entry = labmates_team_members_entry( $raw );
		$name  = $entry ? labmates_import_text( $entry['name'], 200 ) : '';
		$fold  = mb_strtolower( $name );
		if ( '' !== $name ) {
			$names[ $fold ] = ( $names[ $fold ] ?? 0 ) + 1;
		}
		$out[] = array(
			'place' => $i + 1,
			'entry' => $entry,
			'name'  => $name,
			'hash'  => '' === $name ? '' : labmates_import_hash( $key, $team, $name, $names[ $fold ] ),
		);
	}
	return $out;
}

/**
 * Whether someone brought in from Team Members is still in it, and where
 * that is shown (SPEC §9: delete for good does not reach Team Members).
 * Still in it: their team exists, in any status, and holds an entry of
 * the name they were brought in under.  Shown on: each published page or
 * post placing that team while it is published, named where the current
 * user may read it and counted where not.  For the delete dialog and the
 * personal-data record ("Download what is held about them").
 *
 * @param int|WP_Post $person The person.
 * @return array{still:bool,used_by:array[],others:int}
 */
function labmates_team_members_still_listed( $person ) {
	$from = explode( ':', (string) get_post_meta( (int) ( $person instanceof WP_Post ? $person->ID : $person ), 'labmates_tm_from', true ) );
	$team = 3 === count( $from ) ? get_post( (int) $from[0] ) : null;
	$key  = get_option( 'labmates_imported' )['key'] ?? '';
	if ( ! $team || 'tmm' !== $team->post_type || ! is_string( $key ) || ! in_array( $from[2], array_column( labmates_team_members_entries( $key, $team->ID, array_values( (array) get_post_meta( $team->ID, '_tmm_head', true ) ) ), 'hash' ), true ) ) {
		return array(
			'still'   => false,
			'used_by' => array(),
			'others'  => 0,
		);
	}
	$pages = 'publish' === $team->post_status && '' !== $team->post_name ? array_keys( labmates_team_members_placements()[ $team->post_name ] ?? array() ) : array();
	return array( 'still' => true ) + labmates_photo_places(
		array_map(
			static fn( $id ) => array(
				'id'    => $id,
				'title' => labmates_import_text( get_post_field( 'post_title', $id ), 200 ),
				'type'  => (string) get_post_type( $id ),
			),
			$pages
		)
	);
}

/**
 * One entry, in a shape of our own, every value a string as found or ''.
 * Rule 3: only what the old page drew.  A link of type `nada` was not
 * drawn and is not taken; a phone number has nowhere to go and is not
 * taken; the link on the picture and the links' titles are not taken; the
 * first email address is kept, never shown.
 *
 * @param mixed $raw The entry as stored.
 * @return array|null Null if it is not an entry at all.
 */
function labmates_team_members_entry( $raw ) {
	if ( ! is_array( $raw ) ) {
		return null;
	}
	$text  = static fn( $key ) => isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? $raw[ $key ] : '';
	$links = array();
	$email = '';
	foreach ( array( 1, 2, 3 ) as $i ) {
		$type = $text( "_tmm_sc_type$i" );
		if ( 'email' === $type && '' === $email ) {
			$email = $text( "_tmm_sc_url$i" );
		} elseif ( ! in_array( $type, array( 'nada', 'email', 'phone' ), true ) ) {
			$links[] = $text( "_tmm_sc_url$i" );
		}
	}
	$first = $text( '_tmm_firstname' );
	return array(
		'name'  => ( 'Untitled' === $first ? '' : $first ) . ' ' . $text( '_tmm_lastname' ),
		'role'  => $text( '_tmm_job' ),
		'blurb' => $text( '_tmm_desc' ),
		'photo' => $text( '_tmm_photo' ),
		'links' => $links,
		'email' => $email,
		'known' => ! array_diff( array_keys( $raw ), labmates_team_members_entry_keys() ),
	);
}
