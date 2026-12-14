<?php
/**
 * The import (SPEC §8), also called "bring in": people brought in from
 * Team Members, or from a page's plain copy (from-copy.php), with their
 * photos, and the closing list the import ends with.  What Team Members
 * keeps is read in team-members.php alone.
 *
 * Nobody imported has agreed to anything.  Someone the server can see was
 * on a public page arrives shown, on a "carried" record (written by
 * labmates_record_already_listed(), its only writer); everyone else
 * arrives hidden with nothing recorded, and can be shown only by the real
 * tick.  Nothing is fetched from anywhere, and nothing of Team Members' is
 * written.
 *
 * Hooks: the route POST /labmates/v1/import, registered on rest_api_init
 * from labmates.php.  The WP-CLI command is in commands.php.
 *
 * Options it owns: labmates_imported, the import's memory.  Meta it writes
 * on each person it makes from Team Members: labmates_tm_from.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * How many people one run brings in.  The list says how many more are
 * left; the next run continues.
 */
const LABMATES_IMPORT_CEILING = 100;

/**
 * The spacing between the menu_order values of people in a section, so
 * that moving someone between two others normally writes one person.  The
 * editor uses the same number (GAP in src/roster/moves.js).
 */
const LABMATES_ORDER_GAP = 1024;

/**
 * The options this file keeps, for the uninstall to remove: the import's
 * memory of who was brought in, and its key, which lives inside it.
 *
 * @return string[]
 */
function labmates_import_options() {
	return array( 'labmates_imported' );
}

/**
 * A stranger's text as plain text: tags and their scripts out, entities
 * read, cleaned as a REST save of ours cleans it, and cut to a length.
 *
 * @param mixed $value Anything.
 * @param int   $max   Most characters kept.
 * @param bool  $lines Whether line breaks are kept.
 * @return string
 */
function labmates_import_text( $value, $max, $lines = false ) {
	$value = html_entity_decode( wp_strip_all_tags( is_string( $value ) ? $value : '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return mb_substr( $lines ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ), 0, $max );
}

/**
 * What the import remembers, so twice makes nobody twice and someone
 * deleted for good does not come back.  Not a list of names: a key made
 * for this site the first time anyone is brought in, and a keyed hash of
 * each entry brought in (labmates_import_hash()).  The key lives with the
 * hashes, not in the site's salts, because salts are changed (on a move to
 * another host, by a security plugin), and a changed salt would forget
 * everyone deleted and bring them back.  "done" lists the teams brought in
 * whole, once there are any (labmates_import()).
 *
 * @return array{key:string,seen:array<string,int>,done?:array<int,int>}
 */
function labmates_import_memory() {
	$memory = get_option( 'labmates_imported' );
	$valid  = is_array( $memory ) && is_string( $memory['key'] ?? null ) && 64 === strlen( $memory['key'] ) && is_array( $memory['seen'] ?? null );
	return $valid ? $memory : array(
		'key'  => wp_generate_password( 64, false, false ),
		'seen' => array(),
	);
}

/**
 * An entry's hash, as the import's memory keeps it: where it came from, the
 * team's number, the name as
 * brought in (folded to lower case), and which of that name in the team it
 * is (the second "Kim Example" is 2).  Not its place: a team reordered
 * brings nobody twice.  A name changed in Team Members is someone new to
 * us.  From a page's copy (from-copy.php) the source is "copy" and there is
 * no team: the same name in two pages' copies is one person.
 *
 * @param string     $key    The site's key.
 * @param int|string $team   The team's number, or ''.
 * @param string     $name   The name.
 * @param int        $count  Which of that name.
 * @param string     $source "team-members" or "copy".
 * @return string
 */
function labmates_import_hash( $key, $team, $name, $count, $source = 'team-members' ) {
	return substr( hash_hmac( 'sha256', "$source\n$team\n" . mb_strtolower( $name ) . "\n$count", $key ), 0, 32 );
}

/**
 * The candidates in Team Members: every entry not yet brought in, in order,
 * and every one that cannot be.
 *
 * @param array  $memory From labmates_import_memory().
 * @param string $again  "team:place" of one entry to bring in again, or ''.
 * @return array{candidates:array[],skipped:array[],complete:bool,teams:array[]}
 *               The entries to bring in; those that cannot be, with why;
 *               whether everything was read (always, here); every team.
 */
function labmates_import_candidates( $memory, $again = '' ) {
	$candidates = array();
	$skipped    = array();
	$teams      = labmates_team_members_teams();
	foreach ( $teams as $team ) {
		foreach ( labmates_team_members_entries( $memory['key'], $team['id'], $team['entries'] ) as $found ) {
			if ( '' === $found['name'] ) {
				$skipped[] = array(
					'team'  => $team['name'],
					'place' => $found['place'],
					'why'   => $found['entry'] ? 'no_name' : 'unreadable',
				);
			} elseif ( ! isset( $memory['seen'][ $found['hash'] ] ) || "{$team['id']}:{$found['place']}" === $again ) {
				$candidates[] = array( 'team' => $team ) + $found;
			}
		}
	}
	return array(
		'candidates' => $candidates,
		'skipped'    => $skipped,
		'complete'   => true,
		'teams'      => $teams,
	);
}

/**
 * How many people the import from Team Members would bring in, for the
 * empty roster's offer.
 *
 * @return int
 */
function labmates_import_candidate_count() {
	return labmates_import_has_data() ? count( labmates_import_candidates( labmates_import_memory() )['candidates'] ) : 0;
}

/**
 * Brings people in, at most LABMATES_IMPORT_CEILING a run, and says what it
 * did (rule 5).  A dry run decides everything and writes nothing at all.
 * Given a page, from that page's copy and not from Team Members: everyone
 * arrives hidden, with no record (rule 2).  A page brought in whole, or one
 * an editor resets from the records (records), is ours from then on: its
 * copy is redrawn from the records, whoever it names (elsewhere.php).
 *
 * @param array $args dry (bool); again ("team:place", from the command only);
 *                    page (a post whose content may hold a copy); records
 *                    (bool, with page: bring nobody in, drop them).
 * @return array|WP_Error The closing list: dry, from, partial, shown, hidden,
 *               taken, left, missing, skipped, more, and words.
 */
function labmates_import( $args = array() ) {
	$dry    = ! empty( $args['dry'] );
	$page   = (int) ( $args['page'] ?? 0 );
	$memory = labmates_import_memory();
	if ( $page && ( ! get_post( $page ) || ! labmates_takes_copy( get_post_type( $page ) ) ) ) {
		return new WP_Error( 'labmates_not_a_page', __( 'That is not a page that can hold your people.', 'labmates' ), array( 'status' => 400 ) );
	}
	if ( $page && ! empty( $args['records'] ) ) {
		if ( ! $dry ) {
			labmates_reset_copy_from_records( $page );
		}
		return compact( 'dry', 'page' ) + array( 'records' => true );
	}
	$found          = $page ? labmates_copy_candidates( $memory, $page ) : labmates_import_candidates( $memory, is_string( $args['again'] ?? null ) ? $args['again'] : '' );
	$done           = is_array( $memory['done'] ?? null ) ? $memory['done'] : array();
	$memory['done'] = $done;
	// The closing list (docs/editing-api.md §6).  dry and from say what ran.
	// partial: a page's copy was not read to the end.  guarded: nobody could
	// arrive shown (labmates_only_managers_edit_others()).  shown, hidden and
	// later: names, by how they arrived.  taken, left and missing: photos, by
	// what became of them.  placed and shown_on: pages that still place a
	// team.  skipped: entries not brought in, with why.  more: how many are
	// left for the next run.  words is added last.
	$list            = array(
		'dry'     => $dry,
		'from'    => $page ? 'page' : 'team-members',
		'partial' => $page && ! $found['complete'],
		'guarded' => ! $page && ! labmates_only_managers_edit_others(),
	) + array_fill_keys( array( 'shown', 'hidden', 'later', 'taken', 'left', 'missing', 'placed', 'shown_on' ), array() ) + array(
		'skipped' => $found['skipped'],
		'more'    => max( 0, count( $found['candidates'] ) - LABMATES_IMPORT_CEILING ),
	);
	$claimed         = array();
	$places          = array();
	$teams_left_over = array(); // Teams with someone not brought in this run.
	$shown_from      = array();
	foreach ( array_slice( $found['candidates'], LABMATES_IMPORT_CEILING ) as $item ) {
		$teams_left_over[ $item['team']['id'] ] = true;
	}
	foreach ( array_slice( $found['candidates'], 0, LABMATES_IMPORT_CEILING ) as $item ) {
		$team  = $item['team'];
		$entry = $item['entry'];
		// Rule 4 of the legal reading: once a team was brought in whole, someone new in it may be someone deleted here, renamed.
		$later = ! $page && isset( $done[ $team['id'] ] );
		$shown = ! $page && ! $later && $team['public'] && $entry['known'];
		if ( ! isset( $places[ $team['id'] ] ) ) {
			$places[ $team['id'] ] = labmates_import_section( $team['name'], $dry );
		}
		$person = $dry ? 0 : labmates_import_person( $item, $shown, $places[ $team['id'] ] );
		if ( is_wp_error( $person ) ) {
			$list['skipped'][]              = array(
				'team'  => $team['name'],
				'place' => $item['place'],
				'why'   => 'unsaved',
			);
			$teams_left_over[ $team['id'] ] = true;
			continue;
		}
		if ( ! $dry ) { // Remembered as soon as they exist: a run that dies later makes nobody twice.
			$memory['seen'][ $item['hash'] ] = 1;
			update_option( 'labmates_imported', $memory, false );
		}
		$photo = labmates_import_photo( $entry['photo'], $person, $dry, $claimed, (int) ( $entry['found'] ?? 0 ), $shown ? $team['id'] : 0 );
		if ( $photo[0] ) {
			$list[ $photo[0] ][] = array(
				'person'  => $item['name'],
				'picture' => $photo[1] ? wp_basename( (string) get_attached_file( $photo[1] ) ) : '',
				'address' => 'missing' === $photo[0] ? labmates_import_text( $entry['photo'], 300 ) : '',
				'checked' => $photo[1] && ! $dry ? labmates_photo_check( $person )['checked'] : false,
			);
		}
		if ( $shown ) {
			$shown_from[ $team['id'] ] = true;
		}
		if ( $shown && ! $dry ) {
			labmates_record_already_listed( $person, 'team-members', array( $team['id'], $item['place'] ), $photo[1] );
		}
		$list[ $shown ? 'shown' : ( $later ? 'later' : 'hidden' ) ][] = $item['name'];
	}
	foreach ( $found['teams'] ?? array() as $team ) {
		/* translators: 1: a team's name, 2: the title of a page or post that places it. */
		$pair             = static fn( $id ) => sprintf( __( '%1$s: %2$s', 'labmates' ), $team['name'], labmates_import_text( get_post_field( 'post_title', $id ), 200 ) );
		$list['placed']   = array_merge( $list['placed'], array_map( $pair, $team['pages'] ) );
		$list['shown_on'] = array_merge( $list['shown_on'], isset( $shown_from[ $team['id'] ] ) ? array_map( $pair, $team['shown_on'] ) : array() );
		if ( ! $dry && ! isset( $teams_left_over[ $team['id'] ] ) && ! isset( $memory['done'][ $team['id'] ] ) ) {
			$memory['done'][ $team['id'] ] = 1; // Brought in whole: from now on, anyone new in it is a later pass.
			update_option( 'labmates_imported', $memory, false );
		}
	}
	if ( $page && ! $dry && ! $list['more'] && ! $list['partial'] && ! in_array( 'unsaved', array_column( $list['skipped'], 'why' ), true ) ) {
		labmates_reset_copy_from_records( $page ); // Brought in whole: nobody left over.
	}
	$list['words'] = labmates_import_words( $list );
	return $list;
}

/**
 * A team's section, and where its people go in it: one of ours with the
 * same name, else a new one after every other.  None for a team with no
 * name: they go with "Members".
 *
 * @param string $name The team's name.
 * @param bool   $dry  Whether nothing may be written.
 * @return array{0:int,1:int} The section, and the order after its last person.
 */
function labmates_import_section( $name, $dry ) {
	$term = '' === $name ? false : get_term_by( 'name', $name, 'labmates_section' );
	if ( ! $term && '' !== $name && ! $dry ) {
		$orders = array_map(
			'intval',
			get_terms(
				array(
					'taxonomy'   => 'labmates_section',
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			)
		);
		$orders = array_map( static fn( $id ) => (int) get_term_meta( $id, 'labmates_order', true ), $orders );
		$made   = wp_insert_term( wp_slash( $name ), 'labmates_section' );
		$term   = is_wp_error( $made ) ? false : get_term( $made['term_id'], 'labmates_section' );
		if ( $term ) {
			update_term_meta( $term->term_id, 'labmates_order', $orders ? max( $orders ) + 1 : 0 );
		}
	}
	$last = $term ? get_posts(
		array(
			'post_type'      => 'labmates_person',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'orderby'        => 'menu_order',
			'order'          => 'DESC',
			'tax_query'      => array( array( 'taxonomy' => 'labmates_section', 'terms' => $term->term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery, WordPress.Arrays.ArrayDeclarationSpacing -- once per team.
		)
	) : array();
	return array( $term ? $term->term_id : 0, $last ? $last[0]->menu_order : 0 );
}

/**
 * Makes one person, shown or hidden, with what the entry said, cleaned as
 * the person route cleans it (the registered fields' own cleaners run).
 * Email is kept and never shown; nobody gets a page of their own.
 *
 * @param array $item    From labmates_import_candidates().
 * @param bool  $shown   Whether they arrive shown.
 * @param array $section From labmates_import_section(), moved on by one.
 * @return int|WP_Error
 */
function labmates_import_person( $item, $shown, &$section ) {
	$entry      = $item['entry'];
	$section[1] = $section[1] + LABMATES_ORDER_GAP;
	$links      = array_map(
		static fn( $link ) => array(
			'kind' => is_array( $link ) ? $link['kind'] : '',
			'url'  => mb_strlen( is_array( $link ) ? $link['url'] : $link ) > 2000 ? '' : ( is_array( $link ) ? $link['url'] : $link ),
		),
		$entry['links']
	);
	$person     = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'labmates_person',
				'post_status'  => $shown ? 'publish' : 'draft',
				'post_title'   => $item['name'],
				// Team Members ran shortcodes in a blurb, so they are cut; a copy's
				// brackets were text (labmates_text()), so they are kept.
				'post_excerpt' => labmates_import_text( isset( $entry['meta'] ) ? $entry['blurb'] : strip_shortcodes( $entry['blurb'] ), 2000, true ),
				'menu_order'   => $section[1],
				// Where they came from, shown or hidden (labmates_team_members_still_listed()); not from a copy.
				'meta_input'   => ( $entry['meta'] ?? array( 'labmates_tm_from' => "{$item['team']['id']}:{$item['place']}:{$item['hash']}" ) ) + array(
					'labmates_role'       => labmates_import_text( $entry['role'], 200 ),
					'labmates_links'      => array_slice( labmates_sanitize_links( $links ), 0, 3 ),
					'labmates_email'      => strlen( $entry['email'] ) <= 254 && is_email( $entry['email'] ) ? $entry['email'] : '',
					'labmates_own_page'   => false,
					'labmates_show_email' => false,
				),
			)
		),
		true
	);
	if ( ! is_wp_error( $person ) ) {
		wp_set_object_terms( $person, $section[0] ? array( $section[0] ) : array(), 'labmates_section' );
	}
	return $person;
}

/**
 * The photo (SPEC §8, "Imported photographs"): found in this site's media
 * library by its address, never fetched, and set as their photo.  Taken as
 * theirs (they become its owner, and it is cleaned exactly as an upload
 * is) only if it was uploaded while editing the very team their people
 * arrive shown from (its parent is that team), it has no owner, nobody
 * else was given it this run, and nothing else is found using it
 * (labmates_photo_other_uses()).
 * Any other picture is not touched.  A typed address is never enough, whoever
 * typed it: the search for other uses cannot see a theme setting, a widget
 * or another plugin's field, so the site's header could be named.
 *
 * @param string $address  The address Team Members kept.
 * @param int    $person   The person (0 in a dry run).
 * @param bool   $dry      Whether nothing may be written.
 * @param array  $claimed  Pictures already given to someone this run.
 * @param int    $found    The picture already found by its address
 *                         (labmates_read_photo_id()), or 0.
 * @param int    $team     The team it may be taken from: one whose people
 *                         arrive shown.  0 for none, and always 0 from a
 *                         page's copy, which is whatever somebody typed.
 * @return array{0:string,1:int} taken, left, missing or '' for none; the picture.
 */
function labmates_import_photo( $address, $person, $dry, &$claimed, $found = 0, $team = 0 ) {
	if ( '' === trim( $address ) ) {
		return array( '', 0 );
	}
	$photo = $found ? $found : attachment_url_to_postid( $address ); // Matched against this site's uploads; nothing is fetched.
	if ( ! $photo || ! wp_attachment_is_image( $photo ) ) {
		return array( 'missing', 0 );
	}
	$may_claim         = $team && (int) get_post_field( 'post_parent', $photo ) === (int) $team && labmates_written_by_managers( $photo, get_post_field( 'post_author', $photo ) ) && ! isset( $claimed[ $photo ] ) && ! get_post_meta( $photo, '_labmates_photo_owner', true ) && ! labmates_photo_other_uses( $photo, $person );
	$claimed[ $photo ] = true;
	if ( $may_claim && ! $dry ) {
		// SPEC §6.21: the import is the second and last writer of a picture's
		// owner, after labmates_photo_uploaded_for().  Then cleaned as an upload is:
		// the fields WordPress copied from the file's notes, its record of
		// them (labmates_scrub_image_meta() runs on this write), and every file
		// when it becomes their photo (labmates_photo_chosen()).
		update_post_meta( $photo, '_labmates_photo_owner', $person );
		require_once ABSPATH . 'wp-admin/includes/image.php'; // The media route has it; ours and the command need it.
		labmates_clear_embedded_fields( get_post( $photo ), new WP_REST_Request() );
		wp_update_attachment_metadata( $photo, wp_get_attachment_metadata( $photo, true ) );
	}
	if ( ! $dry ) {
		set_post_thumbnail( $person, $photo );
	}
	return array( $may_claim ? 'taken' : 'left', $photo );
}

/**
 * The closing list in an editor's words, part by part; a part with nobody
 * in it is left out.
 *
 * @param array $said The list.
 * @return array[] Each: title, note, items.
 */
function labmates_import_words( $said ) {
	$part = static fn( $title, $note, $items, $always = false ) => $items || $always ? array( compact( 'title', 'note', 'items' ) ) : array();
	/* translators: 1: a person's name, 2: a picture's file name or address. */
	$pair  = static fn( $rows, $key ) => array_map( static fn( $row ) => sprintf( __( '%1$s: %2$s', 'labmates' ), $row['person'], $row[ $key ] ), $rows );
	$taken = array_map(
		/* translators: 1: a person's name, 2: a picture's file name. */
		static fn( $row ) => sprintf( $row['checked'] || $said['dry'] ? __( '%1$s: %2$s', 'labmates' ) : __( '%1$s: %2$s (not a JPEG, so it could not be checked)', 'labmates' ), $row['person'], $row['picture'] ),
		$said['taken']
	);
	$skips = array_map(
		/* translators: 1: a team's name, 2: the entry's place in it. */
		static fn( $row ) => sprintf( 'no_name' === $row['why'] ? __( '%1$s, entry %2$d: it has no name.', 'labmates' ) : ( 'unsaved' === $row['why'] ? __( '%1$s, entry %2$d: it could not be saved.', 'labmates' ) : __( '%1$s, entry %2$d: it could not be read.', 'labmates' ) ), $row['team'], $row['place'] ),
		$said['skipped']
	);
	$page = 'page' === ( $said['from'] ?? '' );
	return array_merge(
		$said['dry'] ? $part( __( 'Nothing has been changed yet', 'labmates' ), __( 'This is what bringing them in would do.', 'labmates' ), array(), true ) : array(),
		$part( __( 'Shown, with no agreement recorded', 'labmates' ), __( 'They were on a public page before.  Nobody has recorded that they agreed to be listed: ask each of them, then tick the box in their form.', 'labmates' ), $said['shown'] ),
		$part( __( 'Shown because they were on these pages', 'labmates' ), '', $said['shown_on'] ?? array() ),
		$part( __( 'Brought in hidden', 'labmates' ), $page ? __( 'They were read from this page as it was typed.  Nobody here has recorded that they agreed to be listed: ask each of them, then tick the box in their form.', 'labmates' ) : __( 'We could not see that they were on a public page, put there by someone who may manage people.', 'labmates' ), $said['hidden'] ),
		$part( __( 'Nobody was brought in shown', 'labmates' ), __( 'On this site people who may not manage people can edit its pages, so nobody was brought in shown.', 'labmates' ), array(), ! empty( $said['guarded'] ) && (bool) $said['hidden'] ),
		$part( __( 'Brought in hidden, and kept hidden', 'labmates' ), __( 'They were added or renamed in Team Members after it was first brought in.  We cannot tell them from someone who was removed here.', 'labmates' ), $said['later'] ?? array() ),
		$page && $said['hidden'] ? $part( __( 'What a page never holds', 'labmates' ), __( 'Nothing came across that this page did not show: an email address that was not shown, who agreed and when, anyone who was hidden, and their papers.  Those were kept only where this page came from.', 'labmates' ), array(), true ) : array(),
		$said['partial'] ?? false ? $part( __( 'This page was not read to the end', 'labmates' ), __( 'Something in it could not be read, so only the people before that point were brought in.  Anyone after it is still only on the page.', 'labmates' ), array(), true ) : array(),
		$part( __( 'Photos taken as theirs and cleaned', 'labmates' ), $said['dry'] ? __( 'Each was uploaded for their team in Team Members and nothing else on the site was found using it, so each would become theirs alone: notes stored inside the file would be removed, including where it was taken and any photographer\'s credit, and it would go with them if they are deleted for good.', 'labmates' ) : __( 'Each was uploaded for their team in Team Members and nothing else on the site was found using it, so each is now theirs alone: notes stored inside the file were removed, including where it was taken and any photographer\'s credit, and it goes with them if they are deleted for good.', 'labmates' ), $taken ),
		$part( __( 'Photos left as they were', 'labmates' ), $page ? __( 'A picture named on a page is set as their photo and never changed.  Each may still carry the place it was taken: upload a copy as their photo.', 'labmates' ) : __( 'These pictures are not changed.  A picture is taken as someone\'s own only if it was uploaded for their team by someone who may manage people, nothing else on the site uses it, and they arrive shown.  Each may still carry the place it was taken: upload a copy as their photo.', 'labmates' ), $pair( $said['left'], 'picture' ) ),
		$part( __( 'Photos not found in your media library', 'labmates' ), __( 'Nothing was fetched from anywhere.  They have no photo for now.', 'labmates' ), $pair( $said['missing'], 'address' ) ),
		$part( __( 'The old team is still on these pages', 'labmates' ), __( 'Take it off each page, then delete the team in Team Members once you are satisfied.', 'labmates' ), $said['placed'] ?? array() ),
		$part( __( 'What was left behind', 'labmates' ), __( 'Phone numbers, a link on a picture, and links Team Members was told not to show are not brought in.  Email addresses are kept and switched off: turn one on in that person\'s form.', 'labmates' ), array(), 'team-members' === ( $said['from'] ?? '' ) && ( $said['shown'] || $said['hidden'] || $said['later'] ) ),
		$part( __( 'Not brought in', 'labmates' ), '', $skips ),
		/* translators: %d: how many people are still to bring in. */
		$said['more'] ? $part( __( 'More to bring in', 'labmates' ), sprintf( _n( '%d more is waiting.  Bring them in again to continue.', '%d more are waiting.  Bring them in again to continue.', $said['more'], 'labmates' ), $said['more'] ), array(), true ) : array()
	);
}

/**
 * One of the plugin's two routes of its own (SPEC §6.5; the other is
 * teachpress.php's authors route): runs the import and answers the closing
 * list.  For whoever may manage people, with WordPress's REST token as for
 * any signed-in write; takes only `dry`, `page` and `records`.  Given a
 * page, it reads that page's copy, and only for someone who may edit that
 * page.  Always there: any page may hold a copy, and finding out on every
 * request would cost a search of them all.
 */
function labmates_register_import_route() {
	register_rest_route(
		'labmates/v1',
		'/import',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => static fn( $request ) => rest_ensure_response(
				labmates_import(
					array(
						'dry'     => (bool) $request['dry'],
						'page'    => (int) $request['page'],
						'records' => (bool) $request['records'],
					)
				)
			),
			'permission_callback' => static fn( $request ) => current_user_can( labmates_manage_capability() ) && ( ! $request['page'] || current_user_can( 'edit_post', (int) $request['page'] ) )
				? true
				: new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to bring people in.', 'labmates' ), array( 'status' => rest_authorization_required_code() ) ),
			'args'                => array(
				'page'    => array(
					'description'       => __( 'Bring in the people in this page\'s copy who are not in your records.', 'labmates' ),
					'type'              => 'integer',
					'minimum'           => 1,
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'rest_sanitize_request_arg',
				),
				'records' => array(
					'description'       => __( 'With page: bring nobody in, and redraw the page\'s copy from your records, dropping the people who are not in them.', 'labmates' ),
					'type'              => 'boolean',
					'default'           => false,
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'rest_sanitize_request_arg',
				),
				'dry'     => array(
					'description'       => __( 'Say what would happen, and change nothing.', 'labmates' ),
					'type'              => 'boolean',
					'default'           => false,
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'rest_sanitize_request_arg',
				),
			),
		)
	);
}
