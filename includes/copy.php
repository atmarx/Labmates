<?php
/**
 * The plain copy (SPEC §10): the roster as ordinary HTML inside the block, in
 * the page's own content, so the page still reads when the plugin is not
 * running.  The server writes it; the editor only carries it.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The copy as it goes inside a block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function labmates_draw_copy( $attributes ) {
	$options         = labmates_roster_options( $attributes );
	$options['copy'] = true;
	$classes         = trim( 'wp-block-labmates-roster ' . labmates_option_classes( $options ) );
	return '<div class="' . esc_attr( $classes ) . '" data-labmates-copy="1" data-labmates-site="' . esc_attr( labmates_site_mark() ) . '">' . "\n" . labmates_draw_roster( $options, $attributes ) . '</div>';
}

/**
 * Redraws (or, for revisions, empties) every roster block's copy in a page.
 *
 * Only the bytes of our own block are rewritten.  Reading a whole page with
 * parse_blocks() and writing it back with serialize_blocks() is not lossless:
 * it turns an empty object into an empty list, 1.0 into 1 and "\/" into "/",
 * in every block on the page.  A redraw must leave a neighbour exactly as it
 * was, and leave our own block's settings as they were typed.
 *
 * The opening pattern is WordPress's own block-delimiter grammar, narrowed to
 * this block.  The block has no inner blocks, so its closer is the next one.
 *
 * A copy written elsewhere that names people the records lack is left as it
 * is (labmates_copy_keep()), and said in $kept.
 *
 * @param string $content Post content.
 * @param bool   $bare    Leave the blocks without a copy.
 * @param bool   $force   Redraw copies written elsewhere too.
 * @param array  $kept    Gets each copy left as it is: digest => how many
 *                        people it names whom the records lack.
 * @return string
 */
function labmates_put_copies( $content, $bare = false, $force = false, &$kept = array() ) {
	if ( ! has_block( 'labmates/roster', $content ) ) {
		return $content;
	}
	$opener = '~<!--\s+wp:labmates/roster\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+/?-->).)*+)?}\s+)?(?P<void>/)?-->~s';
	$closer = '~<!--\s+/wp:labmates/roster\s+-->~';
	$out    = '';
	$at     = 0;
	$ids    = labmates_used_ids( array() ); // Each page hands out its own ids.
	while ( preg_match( $opener, $content, $open, PREG_OFFSET_CAPTURE, $at ) ) {
		$start = $open[0][1];
		$end   = $start + strlen( $open[0][0] );
		if ( empty( $open['void'][0] ) ) {
			if ( ! preg_match( $closer, $content, $close, PREG_OFFSET_CAPTURE, $end ) ) {
				break; // An opener with no closer is not ours to mend.
			}
			$inner = substr( $content, $end, $close[0][1] - $end );
			$keep  = $bare ? 0 : labmates_copy_keep( $inner, $force );
			$end   = $close[0][1] + strlen( $close[0][0] );
			if ( $keep ) {
				$kept[ hash( 'sha256', $inner ) ] = $keep;
				$out                             .= substr( $content, $at, $end - $at );
				$at                               = $end;
				continue;
			}
		}
		$json  = isset( $open['attrs'] ) ? trim( $open['attrs'][0] ) : '';
		$attrs = '' === $json ? array() : json_decode( $json, true );
		$head  = '<!-- wp:labmates/roster ' . ( '' === $json ? '' : $json . ' ' );
		// The newlines are where the block editor puts them, so a copy the
		// editor carries back is byte for byte the one written here.
		$block = $bare
			? $head . '/-->'
			: $head . "-->\n" . labmates_draw_copy( is_array( $attrs ) ? $attrs : array() ) . "\n<!-- /wp:labmates/roster -->";
		$out  .= substr( $content, $at, $start - $at ) . $block;
		$at    = $end;
	}
	labmates_used_ids( $ids );
	return $out . substr( $content, $at );
}

/**
 * Whether a post type's content may carry the copy (SPEC §6.14): content
 * the block editor edits, and nothing else.
 *
 * WordPress's posts and pages, and the three kinds a roster lives in on a
 * block theme: synced patterns and saved templates and template parts.
 * Besides those, any other type that is public and edited in the block
 * editor.  Not people.  Not a type that is not public: a plugin that keeps
 * what a visitor typed as a post (a message, an entry) may well give it the
 * editor too, and that row must never be one the server rewrites.  Not
 * nav_menu_item or wp_global_styles either, though core says the block
 * editor edits them: neither holds blocks.
 *
 * @param string $post_type Post type.
 * @return bool
 */
function labmates_takes_copy( $post_type ) {
	$object = get_post_type_object( $post_type );
	$takes  = in_array( $post_type, array( 'post', 'page', 'wp_block', 'wp_template', 'wp_template_part' ), true )
		|| ( $object && $object->public && ! $object->_builtin && 'labmates_person' !== $post_type && use_block_editor_for_post_type( $post_type ) );
	/**
	 * Filters whether a post type's content may carry the roster's copy.
	 *
	 * @param bool   $takes     Whether it may.
	 * @param string $post_type Post type.
	 */
	return (bool) apply_filters( 'labmates_takes_copy', $takes, $post_type );
}

/**
 * On a save of content the block editor edits: a fresh copy.  For a
 * revision of such content, none, so a person removed on request does not
 * live on in a page's history.
 *
 * A copy written elsewhere and kept, or a page on the first run's note,
 * asks for the end-of-request redraw, which keeps their lists.
 *
 * @param array $data    Slashed post data about to be written.
 * @param array $postarr The post as given, for its ID.
 * @return array
 */
function labmates_copy_on_save( $data, $postarr = array() ) {
	$revision = 'revision' === $data['post_type'];
	$type     = $revision ? get_post_type( (int) $data['post_parent'] ) : $data['post_type'];
	if ( ! $type || ! labmates_takes_copy( $type ) || ! has_block( 'labmates/roster', wp_unslash( $data['post_content'] ) ) ) {
		return $data;
	}
	$id                   = (int) ( $postarr['ID'] ?? 0 );
	$kept                 = array();
	$data['post_content'] = wp_slash( labmates_put_copies( wp_unslash( $data['post_content'] ), $revision, isset( get_option( 'labmates_adopted', array() )[ $id ] ), $kept ) );
	if ( $kept || isset( get_option( 'labmates_first_run', array() )[ $id ] ) ) {
		labmates_mark_stale();
	}
	return $data;
}

/**
 * A page whose only difference from its last revision is the copy has not
 * changed; without this every save would make a revision.
 *
 * @param bool    $changed  Core's answer.
 * @param WP_Post $revision The last revision.
 * @param WP_Post $post     The post.
 * @return bool
 */
function labmates_revision_changed( $changed, $revision, $post ) {
	if ( ! $changed || ! has_block( 'labmates/roster', $post->post_content ) ) {
		return $changed;
	}
	// Core's revisioned fields.  The private function that lists them is not
	// for plugins; a field another plugin adds is not compared here.
	foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
		$now = 'post_content' === $field ? labmates_put_copies( $post->post_content, true ) : $post->$field;
		if ( normalize_whitespace( $now ) !== normalize_whitespace( $revision->$field ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the copies are out of date in this request.  Marking them so asks
 * for one redraw at the end of the request, however many changes the
 * request makes.  Memory only; labmates_mark_stale() also writes it down.
 *
 * @param bool|null $stale Mark (true) or clear (false); null only asks.
 * @return bool Whether they were stale before this call.
 */
function labmates_copies_stale( $stale = null ) {
	static $is = false;
	$was       = $is;
	if ( null !== $stale ) {
		$is = (bool) $stale;
		if ( $is && ! has_action( 'shutdown', 'labmates_redraw_if_stale' ) ) {
			add_action( 'shutdown', 'labmates_redraw_if_stale' );
		}
	}
	return $was;
}

/**
 * Marks the copies out of date, and writes down that a redraw is owed
 * (SPEC §6.19), so a request that dies before its end does not lose it.
 * Written once per request, not once per change.  A change also ends a
 * give-up: something is different, so it is worth trying again.  For use as
 * a hook callback.
 */
function labmates_mark_stale() {
	if ( ! labmates_copies_stale( true ) ) {
		labmates_owe_redraw();
	}
}

/**
 * Writes down that a redraw is owed, and a fresh mark: a redraw that read
 * the pages before this change will see the mark has moved and not clear
 * the record (labmates_clear_owed()).  A removal's name goes in the record
 * first, so it is cleared only by a redraw that saw it (labmates_copy_keep()).
 *
 * @param string $removed A removed name's key, or ''.
 */
function labmates_owe_redraw( $removed = '' ) {
	$owed = get_option( 'labmates_redraw_pending' );
	$live = is_array( $owed ) && empty( $owed['gave_up'] );
	if ( ! $live || '' !== $removed ) {
		$owed = $live ? $owed : array(
			'failed'  => 0,
			'gave_up' => false,
		) + array_intersect_key( (array) $owed, array( 'removed' => 1 ) );
		if ( '' !== $removed ) {
			$owed['removed'][ $removed ] = 1;
		}
		update_option( 'labmates_redraw_pending', $owed, true );
	}
	update_option( 'labmates_redraw_mark', wp_generate_uuid4(), false );
}

/**
 * The mark as it is in the database now, not as this request cached it.
 * Made if there is none, so a clear always has one to compare.
 *
 * @return string
 */
function labmates_redraw_mark() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another request's write must be seen; no cache.
	$mark = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'labmates_redraw_mark'" );
	if ( null === $mark ) {
		$mark = wp_generate_uuid4();
		add_option( 'labmates_redraw_mark', $mark, '', false );
	}
	return (string) $mark;
}

/**
 * Clears the record of a redraw owed, in one statement, only if the mark is
 * still the one read before the redraw began.  If another request marked a
 * change meanwhile, the record stays, and that change is redrawn later.
 *
 * @param string $mark The mark read before the redraw.
 */
function labmates_clear_owed( $mark ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a compare-and-delete has no API; the caches are cleaned next.
	$wpdb->query( $wpdb->prepare( "DELETE owed FROM {$wpdb->options} owed JOIN {$wpdb->options} mark ON mark.option_name = 'labmates_redraw_mark' AND mark.option_value = %s WHERE owed.option_name = 'labmates_redraw_pending'", $mark ) );
	foreach ( array( 'labmates_redraw_pending', 'alloptions', 'notoptions' ) as $key ) {
		wp_cache_delete( $key, 'options' );
	}
}

/**
 * The options this file keeps, for the uninstall to remove: the record of
 * a redraw owed, and its mark.
 *
 * @return string[]
 */
function labmates_copy_options() {
	return array( 'labmates_redraw_pending', 'labmates_redraw_mark' );
}

/**
 * Every option the plugin makes, gathered from each file's own list, and
 * the events it schedules.  What the uninstall removes, and all it removes.
 *
 * @return string[]
 */
function labmates_own_options() {
	return array_merge( labmates_model_options(), labmates_copy_options(), labmates_own_page_options(), labmates_import_options(), labmates_elsewhere_options() );
}

/**
 * The events the plugin schedules.
 *
 * @return string[]
 */
function labmates_own_events() {
	return array( 'labmates_redraw_owed', 'labmates_sweep_unfinished' );
}

/**
 * On deactivation: a redraw that is owed is done now, so a removal is not
 * left standing in a copy that WordPress will show without us; then no
 * scheduled event or end-of-request redraw is left behind, and no address
 * of a person's page (a /people/{name}/ rule left behind would answer with
 * the home page).  Nobody is deleted (SPEC §10).  Switching on again books
 * the sweep (labmates_activate()); an owed redraw that failed here is
 * picked up as any other is.
 */
function labmates_deactivate() {
	if ( labmates_redraw_owed() || labmates_copies_stale() ) {
		labmates_redraw_copies();
	}
	remove_action( 'shutdown', 'labmates_redraw_if_stale' );
	array_map( 'wp_clear_scheduled_hook', labmates_own_events() );
	unregister_post_type( 'labmates_person' );
	delete_option( 'labmates_rewrite' );
	flush_rewrite_rules( false );
}

/**
 * The end-of-request redraw: only if something changed.
 */
function labmates_redraw_if_stale() {
	if ( labmates_copies_stale() ) {
		labmates_redraw_copies();
	}
}

/**
 * A redraw owed and not given up.
 *
 * @return bool
 */
function labmates_redraw_owed() {
	$owed = get_option( 'labmates_redraw_pending' );
	return $owed && empty( $owed['gave_up'] );
}

/**
 * Run early in each request: a redraw still owed (a request died, or a write
 * missed) is done at the end of this one, if someone is signed in or this is
 * a scheduled run.  A visitor's page view never redraws; it only makes sure
 * a scheduled run is coming, so the copy is stale at most until then.
 */
function labmates_resume_pending_redraw() {
	if ( ! labmates_redraw_owed() ) {
		return;
	}
	if ( is_user_logged_in() || wp_doing_cron() ) {
		labmates_copies_stale( true );
	} elseif ( ! wp_next_scheduled( 'labmates_redraw_owed' ) ) {
		wp_schedule_single_event( time(), 'labmates_redraw_owed' );
	}
}

/**
 * The scheduled run's redraw, if one is still owed.
 */
function labmates_redraw_if_owed() {
	if ( labmates_redraw_owed() ) {
		labmates_redraw_copies();
	}
}

/**
 * Redraws the copy in every post that holds the block, and empties it from
 * every revision that holds one, now.  Callers that need the copies current
 * before the request ends may call it directly.
 *
 * Written straight to the row: a redrawn copy is not an edit, so it makes no
 * revision, moves no modified date, and runs no save hooks.  And written only
 * if the row is still, byte for byte, what was read (SPEC §6.15): a save that
 * landed while this one was drawing is newer than anything here.  The check
 * is the database's own SHA-256 of the stored bytes, taken when the row was
 * read, so the write carries the page once (twice would put a page over half
 * the packet limit beyond redrawing) and no character set stands between
 * what is hashed and what is stored.
 *
 * A miss leaves the redraw owed for the next request.  After three runs that
 * each missed, it gives up and says so in the record, until something next
 * changes (SPEC §6.19).  It is cleared only once a run writes every page.
 *
 * Revisions (SPEC §6.16): one made while the plugin was not running holds a
 * full copy.  Our save filter empties every revision it sees, so only those
 * hold a closing delimiter; the query asks for revisions with one and no
 * others.  It is the same one pass over the table the pages already need, and
 * a revision once emptied is not read or written again.
 */
function labmates_redraw_copies() {
	global $wpdb;
	labmates_note_first_run();
	labmates_copies_stale( false );
	$mark    = labmates_redraw_mark();
	$rows    = labmates_roster_rows();
	$adopted = (array) get_option( 'labmates_adopted', array() );
	$found   = array( array(), array(), array() ); // Kept, content now, written cleanly.
	// A read the database failed has written nothing: a miss, not a clean finish.
	$read   = '' === $wpdb->last_error && is_array( $rows );
	$missed = ! $read;
	foreach ( (array) $rows as $row ) {
		$revision = 'revision' === $row->post_type;
		if ( ! labmates_takes_copy( (string) ( $revision ? $row->parent_type : $row->post_type ) ) ) {
			continue;
		}
		$id      = (int) $row->ID;
		$kept    = array();
		$content = labmates_put_copies( $row->post_content, $revision, isset( $adopted[ $id ] ), $kept );
		$written = $content === $row->post_content
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above; the cache is cleaned next.
			|| $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = %s WHERE ID = %d AND SHA2( post_content, 256 ) = %s", $content, $id, (string) $row->digest ) );
		$missed = $missed || ! $written;
		$lost   = labmates_lost();
		if ( $lost && $written && ! $revision ) {
			update_option( 'labmates_dropped', array( $id => $lost ) + (array) get_option( 'labmates_dropped', array() ), false );
		}
		if ( $content !== $row->post_content ) {
			clean_post_cache( $id );
		}
		if ( ! $revision ) {
			$found[0][ $id ] = $kept;
			$found[1][ $id ] = $written ? $content : $row->post_content;
			$found[2][ $id ] = $written;
		}
	}
	if ( $read ) {
		labmates_after_redraw( $found[0], $found[1], array_filter( $found[2] ) );
	}
	$owed = get_option( 'labmates_redraw_pending' );
	if ( $missed ) {
		$failed = ( is_array( $owed ) ? (int) $owed['failed'] : 0 ) + 1;
		update_option(
			'labmates_redraw_pending',
			array(
				'failed'  => $failed,
				'gave_up' => $failed >= 3,
			) + (array) $owed,
			true
		);
	} elseif ( false !== $owed ) {
		labmates_clear_owed( $mark );
	}
	/**
	 * Fires after the copies have been redrawn.
	 */
	do_action( 'labmates_copies_redrawn' );
}

/**
 * Every row holding the block, and every revision holding a copy, with the
 * database's own digest of each, read uncached.
 *
 * @return array|null Rows: ID, post_type, post_content, digest, parent_type.
 */
function labmates_roster_rows() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- finding block content by text has no API; the result must not be cached.
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.ID, p.post_type, p.post_content, SHA2( p.post_content, 256 ) AS digest, parent.post_type AS parent_type FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->posts} parent ON p.post_type = 'revision' AND parent.ID = p.post_parent
			WHERE p.post_content LIKE %s AND ( p.post_type <> 'revision' OR p.post_content LIKE %s )",
			'%' . $wpdb->esc_like( '<!-- wp:labmates/roster' ) . '%',
			'%' . $wpdb->esc_like( '<!-- /wp:labmates/roster' ) . '%'
		)
	);
}

/**
 * Hooks the copy to every change that can alter what a roster shows.
 */
function labmates_watch_for_changes() {
	add_filter( 'wp_insert_post_data', 'labmates_copy_on_save', 20, 2 );
	// At 9, before core's check of revisioned meta (footnotes) at 10: ours may
	// say "only the copy changed", and core's may still say "the meta did".
	add_filter( 'wp_save_post_revision_post_has_changed', 'labmates_revision_changed', 9, 3 );
	add_action( 'init', 'labmates_resume_pending_redraw' );
	add_action( 'labmates_redraw_owed', 'labmates_redraw_if_owed' );

	$if_person = static function ( $post ) {
		if ( 'labmates_person' === get_post_type( $post ) ) {
			labmates_mark_stale();
		}
	};
	add_action( 'save_post_labmates_person', 'labmates_mark_stale' );
	add_action( 'rest_after_insert_labmates_person', 'labmates_mark_stale' );
	add_action( 'trashed_post', $if_person );
	add_action( 'untrashed_post', $if_person );
	add_action( 'deleted_post', static fn( $id, $post ) => $if_person( $post ), 10, 2 );

	$if_person_meta = static function ( $meta_id, $post_id, $key ) use ( $if_person ) {
		if ( str_starts_with( $key, 'labmates_' ) || '_thumbnail_id' === $key ) {
			$if_person( $post_id );
		} elseif ( '_wp_attachment_image_alt' === $key && labmates_is_photo( $post_id ) ) {
			labmates_mark_stale(); // A photo's description is in the copy.
		}
	};
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
		add_action( $hook, $if_person_meta, 10, 3 );
	}
	add_action(
		'delete_attachment',
		static fn( $id ) => labmates_is_photo( $id ) && labmates_mark_stale()
	);
	add_action(
		'set_object_terms',
		static fn( $id, $terms, $tt_ids, $taxonomy ) => 'labmates_section' === $taxonomy && labmates_mark_stale(),
		10,
		4
	);

	foreach ( array( 'created_labmates_section', 'edited_labmates_section', 'delete_labmates_section' ) as $hook ) {
		add_action( $hook, 'labmates_mark_stale' );
	}
	$if_section_meta = static function ( $meta_id, $term_id, $key ) {
		if ( str_starts_with( $key, 'labmates_' ) ) {
			labmates_mark_stale();
		}
	};
	foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
		add_action( $hook, $if_section_meta, 10, 3 );
	}
}
