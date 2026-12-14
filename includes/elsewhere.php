<?php
/**
 * Copies written somewhere else (SPEC §10): a roster copy without this
 * site's signature, from another site's export, a restored page or a block
 * typed by hand.  The people such a copy names who are not in the records
 * are "strangers".
 *
 * What this file decides: a redraw keeps a copy as it is while it names
 * strangers (labmates_strangers_to_keep()); a page that held such a copy
 * when the plugin first ran is shown to visitors as it was, from the
 * first-run snapshot (labmates_first_run_copy_html()); an editor can reset
 * a page's copy from the records; and a removal still wins, redrawing any
 * copy that names the person removed.  It also prints the People screen's
 * notices about these pages, and the words said once after a removal.
 *
 * Hooks: init (the first-run snapshot), transition_post_status and
 * before_delete_post (removals), admin_notices and load-edit.php (the
 * People screen).
 *
 * Options it owns: labmates_first_run (the snapshot), labmates_foreign
 * (pages keeping a copy from elsewhere, with their stranger counts),
 * labmates_adopted (pages to reset from the records at the next redraw),
 * labmates_dropped and labmates_removed_lately (what to say after a
 * removal).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Option: the first-run snapshot, a map of page => block digest => how many
 * strangers that block named when the plugin first ran here.  Not a flag.
 */
const LABMATES_FIRST_RUN_OPTION = 'labmates_first_run';

/**
 * Option: pages whose copies the next redraw resets from the records,
 * whoever they name.  Stored as "adopted".
 */
const LABMATES_RESET_PAGES_OPTION = 'labmates_adopted';

/**
 * The options this file keeps, for the uninstall to remove.
 *
 * @return string[]
 */
function labmates_elsewhere_options() {
	return array( LABMATES_FIRST_RUN_OPTION, 'labmates_foreign', LABMATES_RESET_PAGES_OPTION, 'labmates_dropped', 'labmates_removed_lately' );
}

/**
 * This site's signature, on every copy it writes, in the copy's
 * data-labmates-site attribute.  Not a secret, and nothing
 * rests on it: a forged one gets a copy redrawn like any other, and one left
 * off gets a copy kept and offered.  Made from the stored address (not
 * home_url(), which a language plugin may change per request) and the
 * site's salt, so two sites at one address differ.  When either changes,
 * this site's copies read as written elsewhere; they name nobody the records
 * lack, so the next redraw makes them ours again.
 *
 * @return string
 */
function labmates_site_signature() {
	return substr( hash_hmac( 'sha256', (string) get_option( 'home' ), wp_salt( 'auth' ) ), 0, 16 );
}

/**
 * A removed name as the record of a needed redraw keeps it, until a redraw
 * has finished cleanly.
 *
 * @param string $name A name.
 * @return string
 */
function labmates_removal_key( $name ) {
	return substr( hash_hmac( 'sha256', mb_strtolower( $name ), wp_salt( 'auth' ) ), 0, 32 ); // Keyed: it can outlive the person while a redraw is needed.
}

/**
 * The names removed (hidden, binned, deleted for good) whose redraw has not
 * yet finished cleanly.
 *
 * @return array<string,int>
 */
function labmates_removals_awaiting_redraw() {
	$needed = get_option( LABMATES_REDRAW_NEEDED_OPTION );
	return is_array( $needed ) && is_array( $needed['removed'] ?? null ) ? $needed['removed'] : array();
}

/**
 * Records that someone was removed, and that a redraw is needed.  By name:
 * at a retry they may be gone from the records, and must not read as a
 * stranger then; and a copy that names them under another address loses
 * them too.
 *
 * @param WP_Post $person The person.
 */
function labmates_record_removal( $person ) {
	$name = labmates_import_text( $person->post_title, 200 );
	if ( '' !== $name ) {
		labmates_record_redraw_needed( labmates_removal_key( $name ) );
		labmates_redraw_this_request( true );
		update_option( 'labmates_removed_lately', 1, false ); // Read once, by the words said after a removal.
	}
}

/**
 * How many strangers a copy names (people not in labmates_known_people()),
 * when the copy is to be kept as it is; 0 when it is to be redrawn.
 * Redrawn: one with this site's signature, one naming nobody, one on a page
 * an editor reset from the records ($force), and one naming someone just
 * removed (SPEC §9).
 *
 * @param string $inner A block's copy.
 * @param bool   $force Redraw whatever it holds.
 * @return int
 */
function labmates_strangers_to_keep( $inner, $force = false ) {
	if ( $force || str_contains( $inner, ' data-labmates-site="' . labmates_site_signature() . '"' ) || ! str_contains( $inner, 'data-labmates-person' ) ) {
		return 0;
	}
	$removed = labmates_removals_awaiting_redraw();
	$known   = labmates_known_people();
	$lack    = 0;
	$gone    = false;
	foreach ( labmates_read_copy( $inner )['people'] as $found ) {
		$name = labmates_import_text( $found['fields']['name'] ?? '', 200 );
		if ( '' !== $name && isset( $removed[ labmates_removal_key( $name ) ] ) ) {
			$gone = true;
			continue;
		}
		$lack += '' !== $name && ! isset( $known[ $found['slug'] . "\n" . $name ] ) ? 1 : 0;
	}
	if ( $gone ) {
		labmates_add_dropped_count( $lack ); // Removal wins, and what it cost is said (labmates_after_removal_words()).
		return 0;
	}
	return $lack;
}

/**
 * The digest of each roster block's copy in some content, without reading
 * any copy.
 *
 * @param string $content Post content.
 * @return array<string,true>
 */
function labmates_copy_digests( $content ) {
	$digests = array();
	$find    = static function ( $blocks ) use ( &$find, &$digests ) {
		foreach ( $blocks as $block ) {
			if ( 'labmates/roster' === $block['blockName'] ) {
				$digests[ hash( 'sha256', $block['innerHTML'] ) ] = true;
			}
			$find( $block['innerBlocks'] );
		}
	};
	$find( parse_blocks( $content ) );
	return $digests;
}

/**
 * The first-run snapshot, taken once, on the plugin's first run here and
 * before anything in that request can redraw: each page then holding a copy
 * written elsewhere that names strangers, with each such block's digest and
 * how many it names.  Not a first run: the snapshot is there already
 * (switched off and on again), or sections were seeded by a run from before
 * the snapshot existed.
 */
function labmates_take_first_run_snapshot() {
	if ( false !== get_option( LABMATES_FIRST_RUN_OPTION ) ) {
		return;
	}
	$snapshot = array();
	foreach ( get_option( 'labmates_sections_seeded' ) ? array() : labmates_roster_rows() as $row ) {
		$kept = array();
		if ( 'revision' !== $row->post_type && labmates_takes_copy( $row->post_type ) ) {
			labmates_put_copies( $row->post_content, false, false, $kept );
		}
		$snapshot += $kept ? array( (int) $row->ID => $kept ) : array();
	}
	add_option( LABMATES_FIRST_RUN_OPTION, $snapshot, '', true );
}

/**
 * For a visitor: a page in the first-run snapshot whose copy still has the
 * digest taken then is shown as it was, then this site's own line for
 * asking to be removed (the copy's own may point at the other site).
 * Nothing is parsed: the snapshot, and one digest.  Not while a removal is
 * still awaiting its redraw.
 *
 * Printed as WordPress prints a static block's content, untouched: it is the
 * page's own stored content, which passed WordPress's filtering for whoever
 * saved it, and is what WordPress shows on this page whenever the plugin is
 * not running.  Nothing is added inside it or taken out.
 *
 * @param string $content    The block's stored content.
 * @param array  $attributes Block attributes.
 * @return string The page as it was, or '' for the live roster.
 */
function labmates_first_run_copy_html( $content, $attributes ) {
	$snapshot = get_option( LABMATES_FIRST_RUN_OPTION );
	$page     = (int) get_the_ID();
	if ( empty( $snapshot[ $page ] ) || ! isset( $snapshot[ $page ][ hash( 'sha256', $content ) ] ) || labmates_removals_awaiting_redraw() ) {
		return '';
	}
	$removal = labmates_removal_page( $attributes );
	return $content . ( $removal ? labmates_removal_line( $removal ) : '' );
}

/**
 * How many strangers a page shows visitors from its first-run snapshot: 0
 * once its copy has changed, or while a removal awaits its redraw.
 *
 * @param int $page The page.
 * @return int
 */
function labmates_first_run_stranger_count( $page ) {
	$noted = get_option( LABMATES_FIRST_RUN_OPTION )[ $page ] ?? array();
	return $noted && ! labmates_removals_awaiting_redraw() ? array_sum( array_intersect_key( $noted, labmates_copy_digests( (string) get_post_field( 'post_content', $page, 'raw' ) ) ) ) : 0;
}

/**
 * Resets a page's copy from the records: redraws now, replacing every copy
 * in the page, whoever it names.
 *
 * @param int $page The page.
 */
function labmates_reset_copy_from_records( $page ) {
	update_option( LABMATES_RESET_PAGES_OPTION, array( $page => 1 ) + (array) get_option( LABMATES_RESET_PAGES_OPTION, array() ), false );
	labmates_redraw_copies();
}

/**
 * After a redraw, saves what the People screen needs, so it reads no page:
 * which pages keep a copy from elsewhere, and how many strangers each
 * names; the first-run snapshot, without a page whose copy has changed
 * since; and the reset pages, less those now written.
 *
 * @param array $kept    Page => [ digest => how many ].
 * @param array $content Page => its content now.
 * @param array $done    Pages written cleanly.
 */
function labmates_after_redraw( $kept, $content, $done ) {
	$save_if_changed = static fn( $name, $value, $autoload ) => get_option( $name ) === $value || update_option( $name, $value, $autoload );
	$snapshot        = array();
	$found           = array_map( 'array_sum', array_filter( $kept ) );
	foreach ( (array) get_option( LABMATES_FIRST_RUN_OPTION, array() ) as $page => $noted ) {
		$still     = isset( $content[ $page ] ) ? array_intersect_key( $noted, labmates_copy_digests( $content[ $page ] ) ) : array();
		$snapshot += $still ? array( $page => $still ) : array();
	}
	ksort( $found );
	$save_if_changed( 'labmates_foreign', $found, false );
	$save_if_changed( LABMATES_FIRST_RUN_OPTION, $snapshot, true );
	$save_if_changed( LABMATES_RESET_PAGES_OPTION, array_diff_key( (array) get_option( LABMATES_RESET_PAGES_OPTION, array() ), $done ), false );
}

/**
 * The People screen's two lists: pages shown to visitors as they were, and
 * every other page keeping a copy from elsewhere.  From what the redraw
 * saved; only the pages in the first-run snapshot are opened, to check
 * their digests.
 *
 * @return array{shown:array<int,int>,named:array<int,int>}
 */
function labmates_elsewhere_lists() {
	$shown   = array();
	$foreign = (array) get_option( 'labmates_foreign', array() );
	foreach ( array_keys( (array) get_option( LABMATES_FIRST_RUN_OPTION, array() ) ) as $page ) {
		$count = 'trash' === get_post_status( $page ) ? 0 : labmates_first_run_stranger_count( $page );
		// How many strangers it names now, as the last redraw counted them;
		// the snapshot's own count is from the first run.
		$shown += $count ? array( $page => empty( $foreign[ $page ] ) ? $count : (int) $foreign[ $page ] ) : array();
	}
	$named = array_diff_key( $foreign, $shown );
	$named = array_filter( $named, static fn( $count, $page ) => $count && get_post_status( $page ) && 'trash' !== get_post_status( $page ), ARRAY_FILTER_USE_BOTH );
	return compact( 'shown', 'named' );
}

/**
 * Above the People list, when there are any: both lists, each page linked
 * for editing where the user may edit it, with how many.
 */
function labmates_elsewhere_notice() {
	if ( 'edit-labmates_person' !== ( get_current_screen()->id ?? '' ) ) {
		return;
	}
	$titles = array(
		'shown' => __( 'These pages show people this site has no record of', 'labmates' ),
		'named' => __( 'These pages name people who are not in your records', 'labmates' ),
	);
	foreach ( labmates_after_removal_words() as $words ) {
		echo '<div class="notice notice-warning labmates-after-removal"><p>' . esc_html( $words ) . '</p></div>';
	}
	foreach ( array_filter( labmates_elsewhere_lists() ) as $list => $pages ) {
		echo '<div class="notice notice-warning labmates-elsewhere"><p><strong>' . esc_html( $titles[ $list ] ) . '</strong></p><ul>';
		foreach ( $pages as $page => $count ) {
			$link = current_user_can( 'edit_post', $page ) ? get_edit_post_link( $page ) : '';
			/* translators: %d: how many people. */
			$many = sprintf( _n( '%d person', '%d people', $count, 'labmates' ), $count );
			echo '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '">' : '' ) . esc_html( get_the_title( $page ) ) . ( $link ? '</a>' : '' ) . ' (' . esc_html( $many ) . ')</li>';
		}
		echo '</ul></div>';
	}
}

/**
 * A search of the People list that finds nobody does not read as "not
 * listed" while a page above names people who are not in the records.
 */
function labmates_elsewhere_search_words() {
	$searched = isset( $_GET['s'] ) && '' !== $_GET['s']; // phpcs:ignore WordPress.Security.NonceVerification -- a list's search, read only.
	if ( $searched && 'edit-labmates_person' === ( get_current_screen()->id ?? '' ) && array_filter( labmates_elsewhere_lists() ) ) {
		get_post_type_object( 'labmates_person' )->labels->not_found = __( 'Nobody in your records matches.  The pages above also show people who are not in your records; look there too.', 'labmates' );
	}
}

/**
 * Where the count of strangers dropped from copies is kept, between
 * labmates_add_dropped_count() and labmates_take_dropped_count().  Memory
 * only.
 *
 * @return int The count, by reference.
 */
function &labmates_dropped_count_store() {
	static $count = 0;
	return $count;
}

/**
 * Adds to the count of strangers dropped from a copy because a removal
 * won (labmates_strangers_to_keep()).
 *
 * @param int $add People just dropped.
 * @return int The count now.
 */
function labmates_add_dropped_count( $add ) {
	$count  = &labmates_dropped_count_store();
	$count += (int) $add;
	return $count;
}

/**
 * The count of strangers dropped since it was last taken, which empties
 * it.  The redraw takes it after each page, which is how a count gets its
 * page.
 *
 * @return int
 */
function labmates_take_dropped_count() {
	$count = &labmates_dropped_count_store();
	$taken = $count;
	$count = 0;
	return $taken;
}

/**
 * What whoever removed someone is told, once: which page a removal redrew
 * and how many people the records lack went with it (a count, no names),
 * and that a page listed under People may still name the person removed
 * under another spelling, which a match by name cannot see.  Printed on the
 * People screen and at the top of the roster in the editor, whichever is
 * seen first.
 *
 * @return string[] Sentences, not escaped.
 */
function labmates_after_removal_words() {
	$words = array();
	foreach ( (array) get_option( 'labmates_dropped', array() ) as $page => $count ) {
		/* translators: 1: a page's title, 2: how many people. */
		$words[] = sprintf( _n( 'Removing someone redrew %1$s and dropped %2$d person who was not in your records.', 'Removing someone redrew %1$s and dropped %2$d people who were not in your records.', $count, 'labmates' ), get_the_title( $page ), $count );
	}
	if ( get_option( 'labmates_removed_lately' ) && array_filter( labmates_elsewhere_lists() ) ) {
		$words[] = __( 'Someone was removed.  The pages listed under People that name people not in your records may still name them under another spelling: look there too.', 'labmates' );
	}
	delete_option( 'labmates_dropped' );
	delete_option( 'labmates_removed_lately' );
	return $words;
}

/**
 * Hooks the first-run snapshot, removals, and the People screen's lists.
 */
function labmates_watch_elsewhere() {
	// After the model (10), before the sections are seeded (20).
	add_action( 'init', 'labmates_take_first_run_snapshot', 19 );
	add_action(
		'transition_post_status',
		static function ( $now, $was, $post ) {
			if ( 'labmates_person' === $post->post_type && 'publish' !== $now && $now !== $was && ! in_array( $was, array( 'new', 'auto-draft' ), true ) ) {
				labmates_record_removal( $post );
			}
		},
		10,
		3
	);
	add_action( 'before_delete_post', static fn( $id, $post ) => 'labmates_person' === $post->post_type && labmates_record_removal( $post ), 10, 2 );
	add_action( 'admin_notices', 'labmates_elsewhere_notice' );
	add_action( 'load-edit.php', 'labmates_elsewhere_search_words' );
}
