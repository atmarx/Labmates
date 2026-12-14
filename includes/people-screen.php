<?php
/**
 * The dashboard's People screen (design/own-page.md §5): a list for finding
 * someone and seeing where they stand, and a person's own screen, which is
 * the editor, for writing their page.  Everything else about a person is
 * the form's, opened from that screen: nothing is edited in two places.
 *
 * "Where they stand" is a list of status tags (labmates_status_tags()).
 * The list's column, and its filter's query argument, are both named
 * labmates_standing, as they always have been.
 *
 * Hooks: the People list's columns, cells, filter, query, row actions,
 * bulk actions, views and post states; the person's editor screen
 * (enqueue_block_editor_assets); admin_enqueue_scripts; and the person's
 * meta boxes.  Owns no options or meta.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The label for each status tag, by key.
 *
 * @return array<string,string>
 */
function labmates_status_tag_labels() {
	return array(
		'shown'    => __( 'Shown', 'labmates' ),
		'unagreed' => __( 'No agreement recorded', 'labmates' ),
		'hidden'   => __( 'Hidden', 'labmates' ),
		'binned'   => __( 'In the bin', 'labmates' ),
		'waiting'  => __( 'Waiting for their agreement', 'labmates' ),
		'alumni'   => __( 'Alumni', 'labmates' ),
		'page'     => __( 'Has a page', 'labmates' ),
	);
}

/**
 * Where a person stands, as status tags.  The first is one of binned,
 * hidden, waiting (published, no record), alumni or shown; "unagreed"
 * follows when they are shown on a "carried" record alone (SPEC §8, rule
 * 5: the job stays in front of the editor); and "page" when they have a
 * page.
 *
 * @param WP_Post $person The person.
 * @return string[] Keys of labmates_status_tag_labels().
 */
function labmates_status_tags( $person ) {
	if ( 'trash' === $person->post_status ) {
		$word = 'binned';
	} elseif ( 'publish' !== $person->post_status ) {
		$word = 'hidden';
	} elseif ( ! labmates_may_show( $person ) ) {
		$word = 'waiting';
	} else {
		$word = 'alumni' === get_post_meta( $person->ID, 'labmates_status', true ) ? 'alumni' : 'shown';
	}
	$words = array( $word );
	if ( in_array( $word, array( 'shown', 'alumni' ), true ) && 'carried' === labmates_listing_basis( $person ) ) {
		$words[] = 'unagreed';
	}
	if ( labmates_has_page( $person ) ) {
		$words[] = 'page';
	}
	return $words;
}

/**
 * Where a person stands, as the list and their record say it; someone in
 * the bin with the days left before WordPress empties it.
 *
 * @param WP_Post $person The person.
 * @return string
 */
function labmates_status_text( $person ) {
	$words = array_map( static fn( $key ) => labmates_status_tag_labels()[ $key ], labmates_status_tags( $person ) );
	if ( 'binned' === labmates_status_tags( $person )[0] ) {
		$left = max( 0, EMPTY_TRASH_DAYS - (int) floor( ( time() - (int) get_post_meta( $person->ID, '_wp_trash_meta_time', true ) ) / DAY_IN_SECONDS ) );
		/* translators: %d: days before the bin is emptied. */
		$words[0] = sprintf( _n( 'In the bin (%d day left)', 'In the bin (%d days left)', $left, 'labmates' ), $left );
	}
	return implode( ' · ', $words );
}

/**
 * The list's columns: photo, name, section, and where they stand.
 *
 * @return array<string,string>
 */
function labmates_list_columns() {
	return array(
		'cb'                        => '<input type="checkbox" />',
		'labmates_photo'            => '<span class="screen-reader-text">' . esc_html__( 'Photo', 'labmates' ) . '</span>',
		'title'                     => esc_html__( 'Name', 'labmates' ),
		'taxonomy-labmates_section' => esc_html__( 'Section', 'labmates' ),
		'labmates_standing'         => esc_html__( 'Where they stand', 'labmates' ),
	);
}

/**
 * One cell of ours.
 *
 * @param string $column Column.
 * @param int    $id     The person.
 */
function labmates_list_cell( $column, $id ) {
	$person = get_post( $id );
	if ( 'labmates_photo' === $column ) {
		$photo = labmates_photo_agreed( $person );
		echo $photo
			? wp_get_attachment_image( $photo, array( 40, 40 ), false, array( 'alt' => '' ) )
			: '<span class="labmates-initials" aria-hidden="true">' . esc_html( labmates_initials( $person->post_title ) ) . '</span>';
	} elseif ( 'labmates_standing' === $column ) {
		echo esc_html( labmates_status_text( $person ) );
	}
}

/**
 * The filter by status tag, above the list.
 *
 * @param string $post_type The list's type.
 */
function labmates_list_filter( $post_type ) {
	if ( 'labmates_person' !== $post_type ) {
		return;
	}
	$now = labmates_list_status_filter();
	echo '<label class="screen-reader-text" for="labmates-standing">' . esc_html__( 'Where they stand', 'labmates' ) . '</label><select name="labmates_standing" id="labmates-standing">';
	echo '<option value="">' . esc_html__( 'Everyone', 'labmates' ) . '</option>';
	foreach ( labmates_status_tag_labels() as $key => $word ) {
		$word = 'unagreed' === $key ? labmates_status_tag_labels()['shown'] . ' · ' . $word : $word;
		printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $now, $key, false ), esc_html( $word ) );
	}
	echo '</select>';
}

/**
 * The status tag the list's filter asks for, if it is one.
 *
 * @return string
 */
function labmates_list_status_filter() {
	$asked = isset( $_GET['labmates_standing'] ) ? sanitize_key( wp_unslash( $_GET['labmates_standing'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- a filter on a list, read only.
	return isset( labmates_status_tag_labels()[ $asked ] ) ? $asked : '';
}

/**
 * The list searches names only, and narrows to a status tag.  Worked out
 * from the records, as everywhere: a lab is a few hundred people at most.
 * A search, or a filter, covers everyone still stored (SPEC §9): shown,
 * hidden, waiting, alumni and the bin; never the unfinished.
 *
 * @param WP_Query $query The query.
 */
function labmates_list_query( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'labmates_person' !== $query->get( 'post_type' ) || 'edit-labmates_person' !== ( get_current_screen()->id ?? '' ) ) {
		return;
	}
	$query->set( 'search_columns', array( 'post_title' ) );
	$tag      = labmates_list_status_filter();
	$statuses = array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ); // Everyone but the unfinished.
	if ( ( '' !== (string) $query->get( 's' ) || '' !== $tag ) && ! $query->get( 'post_status' ) ) {
		$query->set( 'post_status', $statuses );
	}
	if ( '' !== $tag ) {
		$people = get_posts(
			array(
				'post_type'      => 'labmates_person',
				'post_status'    => $statuses,
				'posts_per_page' => -1,
			)
		);
		$people = array_filter( $people, static fn( $person ) => in_array( $tag, labmates_status_tags( $person ), true ) );
		$query->set( 'post__in', array_merge( array( 0 ), wp_list_pluck( $people, 'ID' ) ) );
	}
}

/**
 * A row's actions: no Quick Edit, and "See their page" only when there is
 * one.  For whoever may edit them, "Download what is held about them", and
 * "Delete for good", which opens the same dialog as the People page (core's
 * own deletes without saying what stays).  Both are buttons for
 * build/people-list.
 *
 * @param array   $actions Actions.
 * @param WP_Post $post    The row.
 * @return array
 */
function labmates_list_actions( $actions, $post ) {
	if ( 'labmates_person' === $post->post_type ) {
		unset( $actions['inline hide-if-no-js'] );
		if ( ! labmates_has_page( $post ) ) {
			unset( $actions['view'] );
		}
		unset( $actions['delete'] );
		$button = static fn( $what, $words ) => sprintf( '<button type="button" class="button-link" data-labmates-%s="%d">%s</button>', $what, $post->ID, esc_html( $words ) );
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			$actions['labmates_held']   = $button( 'held', __( 'Download what is held about them', 'labmates' ) );
			$actions['labmates_delete'] = $button( 'delete', __( 'Delete for good', 'labmates' ) );
		}
	}
	return $actions;
}

/**
 * The person's own screen: their editor, for their biography, with the
 * panel that opens the People page's form (build/person-screen).
 */
function labmates_person_screen_script() {
	$screen = get_current_screen();
	$asset  = dirname( __DIR__ ) . '/build/person-screen/index.asset.php';
	if ( ! $screen || 'labmates_person' !== $screen->post_type || ! is_file( $asset ) ) {
		return;
	}
	$asset = require $asset;
	wp_enqueue_script( 'labmates-person-screen', plugins_url( 'build/person-screen/index.js', __DIR__ ), $asset['dependencies'], $asset['version'], true );
	wp_set_script_translations( 'labmates-person-screen', 'labmates' );
	wp_enqueue_style( 'labmates-roster-editor-style' );
}

/**
 * The list's script and style: the download, the dialog (build/people-list)
 * and the photo column's size.  On the People list only.
 */
function labmates_list_script() {
	if ( 'edit-labmates_person' !== ( get_current_screen()->id ?? '' ) ) {
		return;
	}
	// The photo column's size, for this list only.
	wp_register_style( 'labmates-people-list', false, array(), LABMATES_VERSION );
	wp_enqueue_style( 'labmates-people-list' );
	wp_add_inline_style( 'labmates-people-list', '.column-labmates_photo{width:48px}.column-labmates_photo img,.labmates-initials{display:grid;place-items:center;width:40px;height:40px;object-fit:cover;border-radius:2px;background:#dcdcde;font-weight:600}' );
	$asset = dirname( __DIR__ ) . '/build/people-list/index.asset.php';
	if ( is_file( $asset ) ) {
		$asset = require $asset;
		wp_enqueue_script( 'labmates-people-list', plugins_url( 'build/people-list/index.js', __DIR__ ), $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'labmates-people-list', 'labmates' );
		wp_enqueue_style( 'wp-components' );
	}
}

/**
 * Hooks the list and the screen.
 */
function labmates_watch_people_screen() {
	add_filter( 'manage_labmates_person_posts_columns', 'labmates_list_columns' );
	add_action( 'manage_labmates_person_posts_custom_column', 'labmates_list_cell', 10, 2 );
	add_action( 'restrict_manage_posts', 'labmates_list_filter' );
	add_action( 'pre_get_posts', 'labmates_list_query' );
	add_filter( 'post_row_actions', 'labmates_list_actions', 10, 2 );
	add_filter( 'bulk_actions-edit-labmates_person', static fn( $actions ) => array_diff_key( $actions, array( 'edit' => 1 ) ) );
	// Core's status links say "Published" and "Drafts": the filter says it better.
	add_filter( 'views_edit-labmates_person', static fn( $views ) => array_intersect_key( $views, array_flip( array( 'all', 'trash' ) ) ) );
	// The "Where they stand" column says it in our words: no "Draft", no dates.
	add_filter( 'display_post_states', static fn( $states, $post ) => 'labmates_person' === $post->post_type ? array() : $states, 10, 2 );
	add_filter( 'disable_months_dropdown', static fn( $off, $type ) => 'labmates_person' === $type ? true : $off, 10, 2 );
	add_action( 'enqueue_block_editor_assets', 'labmates_person_screen_script' );
	add_action( 'admin_enqueue_scripts', 'labmates_list_script' );
	add_action( 'add_meta_boxes_labmates_person', static fn() => remove_meta_box( 'postcustom', 'labmates_person', 'normal' ) );
}
