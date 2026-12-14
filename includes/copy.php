<?php
/**
 * The plain copy (SPEC §10): the roster as ordinary HTML inside the block, in
 * the page's own content, so the page still reads when the plugin is not
 * running.  The server writes it; the editor only carries it.
 *
 * A "redraw" rewrites every copy straight into the database rows.  Any
 * change to what a roster shows queues one for the end of the request and
 * records that one is needed, so a request that dies does not lose it.
 *
 * Hooks: wp_insert_post_data (the copy on each save, emptied in
 * revisions), wp_save_post_revision_post_has_changed, init (a needed
 * redraw resumed), the scheduled retry event, shutdown, and every change
 * to a person, their meta, a photo's description or a section.  Also the
 * plugin's deactivation, and the lists of options and events the
 * uninstall removes.
 *
 * Options it owns: labmates_redraw_pending and labmates_redraw_mark (see
 * the constants below).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Option: the record that a redraw is still needed, kept across requests so
 * a request that dies does not lose it.  Stored as "redraw_pending".
 */
const LABMATES_REDRAW_NEEDED_OPTION = 'labmates_redraw_pending';

/**
 * Option: the redraw token, a value rewritten with every recorded change, so
 * a redraw that started before the change does not clear the record of it.
 * Stored as "redraw_mark".
 */
const LABMATES_REDRAW_TOKEN_OPTION = 'labmates_redraw_mark';

/**
 * Scheduled event: a retry of a needed redraw, booked when only a visitor
 * is there to notice it.  Stored by WordPress under this hook name.
 */
const LABMATES_REDRAW_RETRY_EVENT = 'labmates_redraw_owed';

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
	return '<div class="' . esc_attr( $classes ) . '" data-labmates-copy="1" data-labmates-site="' . esc_attr( labmates_site_signature() ) . '">' . "\n" . labmates_draw_roster( $options, $attributes ) . '</div>';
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
 * A copy written elsewhere that names strangers (people the records lack)
 * is left as it is (labmates_strangers_to_keep()), and reported in $kept.
 *
 * @param string $content Post content.
 * @param bool   $bare    Leave the blocks without a copy.
 * @param bool   $force   Redraw copies written elsewhere too (a page reset
 *                        from the records).
 * @param array  $kept    Gets each copy left as it is: digest => how many
 *                        strangers it names.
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
			$keep  = $bare ? 0 : labmates_strangers_to_keep( $inner, $force );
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
 * On a save of content the block editor edits: a newly drawn copy.  For a
 * revision of such content, none, so a person removed on request does not
 * live on in a page's history.
 *
 * When the save keeps a copy written elsewhere, or the page is in the
 * first-run snapshot, a redraw is queued as well: only a redraw brings the
 * People screen's lists of such pages up to date (labmates_after_redraw()).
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
	$data['post_content'] = wp_slash( labmates_put_copies( wp_unslash( $data['post_content'] ), $revision, isset( get_option( LABMATES_RESET_PAGES_OPTION, array() )[ $id ] ), $kept ) );
	if ( $kept || isset( get_option( LABMATES_FIRST_RUN_OPTION, array() )[ $id ] ) ) {
		labmates_queue_redraw();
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
 * Whether a redraw is queued for the end of this request.  However many
 * changes a request makes, it redraws once.  Memory only;
 * labmates_queue_redraw() also records the need in the database.
 *
 * @param bool|null $queued Queue (true) or cancel (false); null only asks.
 * @return bool Whether one was queued before this call.
 */
function labmates_redraw_this_request( $queued = null ) {
	static $is = false;
	$was       = $is;
	if ( null !== $queued ) {
		$is = (bool) $queued;
		if ( $is && ! has_action( 'shutdown', 'labmates_redraw_at_shutdown' ) ) {
			add_action( 'shutdown', 'labmates_redraw_at_shutdown' );
		}
	}
	return $was;
}

/**
 * Something a roster shows has changed.  Queues a redraw for the end of
 * this request and, the first time in a request, records that one is
 * needed (SPEC §6.19), so a request that dies before its end does not lose
 * it.  Recording it also ends a give-up: something is different, so it is
 * worth trying again.  Used as a hook callback.
 */
function labmates_queue_redraw() {
	$already_queued = labmates_redraw_this_request( true );
	if ( ! $already_queued ) {
		labmates_record_redraw_needed();
	}
}

/**
 * Records that a redraw is needed, and writes a new redraw token.  A redraw
 * that read the pages before this change will find the token changed, and
 * leaves the record in place (labmates_clear_redraw_needed()).  A removal's
 * name key goes into the record first, so only a redraw that saw the
 * removal can clear it (labmates_strangers_to_keep()).
 *
 * @param string $removed A removed name's key, or ''.
 */
function labmates_record_redraw_needed( $removed = '' ) {
	$needed = get_option( LABMATES_REDRAW_NEEDED_OPTION );
	$live   = is_array( $needed ) && empty( $needed['gave_up'] );
	if ( ! $live || '' !== $removed ) {
		$needed = $live ? $needed : array(
			'failed'  => 0,
			'gave_up' => false,
		) + array_intersect_key( (array) $needed, array( 'removed' => 1 ) );
		if ( '' !== $removed ) {
			$needed['removed'][ $removed ] = 1;
		}
		update_option( LABMATES_REDRAW_NEEDED_OPTION, $needed, true );
	}
	update_option( LABMATES_REDRAW_TOKEN_OPTION, wp_generate_uuid4(), false );
}

/**
 * The redraw token as it is in the database now, not as this request
 * cached it.  Made if there is none, so a clear always has one to compare.
 *
 * @return string
 */
function labmates_redraw_token() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- another request's write must be seen; no cache.
	$token = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", LABMATES_REDRAW_TOKEN_OPTION ) );
	if ( null === $token ) {
		$token = wp_generate_uuid4();
		add_option( LABMATES_REDRAW_TOKEN_OPTION, $token, '', false );
	}
	return (string) $token;
}

/**
 * Clears the record that a redraw is needed, in one statement, and only if
 * the token is still the one read before the redraw began.  If another
 * request recorded a change meanwhile, the record stays, and that change is
 * redrawn later.
 *
 * @param string $token The token read before the redraw.
 */
function labmates_clear_redraw_needed( $token ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a compare-and-delete has no API; the caches are cleaned next.
	$wpdb->query( $wpdb->prepare( "DELETE needed FROM {$wpdb->options} needed JOIN {$wpdb->options} token ON token.option_name = %s AND token.option_value = %s WHERE needed.option_name = %s", LABMATES_REDRAW_TOKEN_OPTION, $token, LABMATES_REDRAW_NEEDED_OPTION ) );
	foreach ( array( LABMATES_REDRAW_NEEDED_OPTION, 'alloptions', 'notoptions' ) as $key ) {
		wp_cache_delete( $key, 'options' );
	}
}

/**
 * The options this file keeps, for the uninstall to remove: the record that
 * a redraw is needed, and the redraw token.
 *
 * @return string[]
 */
function labmates_copy_options() {
	return array( LABMATES_REDRAW_NEEDED_OPTION, LABMATES_REDRAW_TOKEN_OPTION );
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
	return array( LABMATES_REDRAW_RETRY_EVENT, 'labmates_sweep_unfinished' );
}

/**
 * On deactivation: a needed redraw is done now, so a removal is not left
 * standing in a copy that WordPress will show without us; then no
 * scheduled event or end-of-request redraw is left behind, and no address
 * of a person's page (a /people/{name}/ rule left behind would answer with
 * the home page).  Nobody is deleted (SPEC §10).  Switching on again books
 * the sweep (labmates_activate()); a needed redraw that failed here is
 * picked up as any other is.
 */
function labmates_deactivate() {
	if ( labmates_redraw_needed() || labmates_redraw_this_request() ) {
		labmates_redraw_copies();
	}
	remove_action( 'shutdown', 'labmates_redraw_at_shutdown' );
	array_map( 'wp_clear_scheduled_hook', labmates_own_events() );
	unregister_post_type( 'labmates_person' );
	delete_option( 'labmates_rewrite' );
	flush_rewrite_rules( false );
}

/**
 * At shutdown: the redraw this request queued, if it is still queued.
 */
function labmates_redraw_at_shutdown() {
	if ( labmates_redraw_this_request() ) {
		labmates_redraw_copies();
	}
}

/**
 * Whether a redraw is recorded as needed and has not been given up.
 *
 * @return bool
 */
function labmates_redraw_needed() {
	$needed = get_option( LABMATES_REDRAW_NEEDED_OPTION );
	return $needed && empty( $needed['gave_up'] );
}

/**
 * Run early in each request.  A redraw still needed (a request died, or a
 * write missed) is done at the end of this one, if someone is signed in or
 * this is a scheduled run.  A visitor's page view never redraws; it only
 * makes sure a scheduled retry is booked, so the copy is out of date at
 * most until then.
 */
function labmates_resume_needed_redraw() {
	if ( ! labmates_redraw_needed() ) {
		return;
	}
	if ( is_user_logged_in() || wp_doing_cron() ) {
		labmates_redraw_this_request( true );
	} elseif ( ! wp_next_scheduled( LABMATES_REDRAW_RETRY_EVENT ) ) {
		wp_schedule_single_event( time(), LABMATES_REDRAW_RETRY_EVENT );
	}
}

/**
 * The scheduled retry: redraws if a redraw is still needed.
 */
function labmates_retry_redraw_if_needed() {
	if ( labmates_redraw_needed() ) {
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
 * A miss leaves the redraw recorded as needed, for the next request.  After three runs that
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
	labmates_take_first_run_snapshot();
	labmates_redraw_this_request( false );
	$token = labmates_redraw_token();
	$rows  = labmates_roster_rows();
	$reset = (array) get_option( LABMATES_RESET_PAGES_OPTION, array() );
	$found = array(
		'kept'    => array(), // Page => its copies left as written elsewhere.
		'content' => array(), // Page => its content after this redraw.
		'written' => array(), // Page => whether it was written cleanly.
	);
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
		$content = labmates_put_copies( $row->post_content, $revision, isset( $reset[ $id ] ), $kept );
		$written = $content === $row->post_content
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above; the cache is cleaned next.
			|| $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = %s WHERE ID = %d AND SHA2( post_content, 256 ) = %s", $content, $id, (string) $row->digest ) );
		$missed  = $missed || ! $written;
		$dropped = labmates_take_dropped_count();
		if ( $dropped && $written && ! $revision ) {
			update_option( 'labmates_dropped', array( $id => $dropped ) + (array) get_option( 'labmates_dropped', array() ), false );
		}
		if ( $content !== $row->post_content ) {
			clean_post_cache( $id );
		}
		if ( ! $revision ) {
			$found['kept'][ $id ]    = $kept;
			$found['content'][ $id ] = $written ? $content : $row->post_content;
			$found['written'][ $id ] = $written;
		}
	}
	if ( $read ) {
		labmates_after_redraw( $found['kept'], $found['content'], array_filter( $found['written'] ) );
	}
	$needed = get_option( LABMATES_REDRAW_NEEDED_OPTION );
	if ( $missed ) {
		$failed = ( is_array( $needed ) ? (int) $needed['failed'] : 0 ) + 1;
		update_option(
			LABMATES_REDRAW_NEEDED_OPTION,
			array(
				'failed'  => $failed,
				'gave_up' => $failed >= 3,
			) + (array) $needed,
			true
		);
	} elseif ( false !== $needed ) {
		labmates_clear_redraw_needed( $token );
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
	add_action( 'init', 'labmates_resume_needed_redraw' );
	add_action( LABMATES_REDRAW_RETRY_EVENT, 'labmates_retry_redraw_if_needed' );

	$if_person = static function ( $post ) {
		if ( 'labmates_person' === get_post_type( $post ) ) {
			labmates_queue_redraw();
		}
	};
	add_action( 'save_post_labmates_person', 'labmates_queue_redraw' );
	add_action( 'rest_after_insert_labmates_person', 'labmates_queue_redraw' );
	add_action( 'trashed_post', $if_person );
	add_action( 'untrashed_post', $if_person );
	add_action( 'deleted_post', static fn( $id, $post ) => $if_person( $post ), 10, 2 );

	$if_person_meta = static function ( $meta_id, $post_id, $key ) use ( $if_person ) {
		if ( str_starts_with( $key, 'labmates_' ) || '_thumbnail_id' === $key ) {
			$if_person( $post_id );
		} elseif ( '_wp_attachment_image_alt' === $key && labmates_is_set_as_photo( $post_id ) ) {
			labmates_queue_redraw(); // A photo's description is in the copy.
		}
	};
	foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
		add_action( $hook, $if_person_meta, 10, 3 );
	}
	add_action(
		'delete_attachment',
		static fn( $id ) => labmates_is_set_as_photo( $id ) && labmates_queue_redraw()
	);
	add_action(
		'set_object_terms',
		static fn( $id, $terms, $tt_ids, $taxonomy ) => 'labmates_section' === $taxonomy && labmates_queue_redraw(),
		10,
		4
	);

	foreach ( array( 'created_labmates_section', 'edited_labmates_section', 'delete_labmates_section' ) as $hook ) {
		add_action( $hook, 'labmates_queue_redraw' );
	}
	$if_section_meta = static function ( $meta_id, $term_id, $key ) {
		if ( str_starts_with( $key, 'labmates_' ) ) {
			labmates_queue_redraw();
		}
	};
	foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
		add_action( $hook, $if_section_meta, 10, 3 );
	}
}
