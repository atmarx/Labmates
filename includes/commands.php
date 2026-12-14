<?php
/**
 * Two commands for a hosting team (SPEC §8, §9), loaded only when WP-CLI
 * is running: `wp labmates import`, and `wp labmates stay-behind`, the
 * list of who must not travel when a site is copied away (docs/commands.md).
 * Owns no options.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the commands.  Their help is each function's own docblock,
 * which WP-CLI reads.
 */
function labmates_register_commands() {
	WP_CLI::add_command( 'labmates import', 'labmates_import_command' );
	WP_CLI::add_command( 'labmates stay-behind', 'labmates_stay_behind_command' );
}

/**
 * Brings people in from Team Members, as the empty roster's button does, and prints the closing list.
 *
 * Someone the site can see was on a public page arrives shown, on a record
 * that says they were already listed: nobody has recorded that they agreed.
 * Everyone else arrives hidden.  At most 100 people a run; run it again to
 * continue.  Team Members' own data is never changed, and nothing is
 * fetched from anywhere.
 *
 * The record of who brought them in names the user given with --user;
 * without --user, it is user 0.  A real run is refused for a --user who
 * may not manage people; a dry run is not.
 *
 * ## OPTIONS
 *
 * [--dry-run]
 * : Say what would happen, and write nothing at all.
 *
 * [--format=<format>]
 * : How to print the list.
 * ---
 * default: text
 * options:
 *   - text
 *   - json
 * ---
 *
 * [--page=<id>]
 * : Instead of Team Members, bring in the people named in this page's plain
 * copy who are not in this site's records, as the roster's "Bring them in"
 * does in the editor.  They all arrive hidden, with no record.
 *
 * [--again=<entry>]
 * : Bring in one entry again although it was brought in before, as
 * team:place (the two numbers its record names).  For someone deleted by
 * mistake; never offered on the page.
 *
 * @param array $args  Unused.
 * @param array $assoc Options.
 */
function labmates_import_command( $args, $assoc ) {
	// Whoever runs the command is recorded as the one who brought them in.
	// Nobody (the hosting side, with no --user) is an honest answer; someone
	// who may not manage people is not.  Looking, with --dry-run, is allowed.
	if ( empty( $assoc['dry-run'] ) && get_current_user_id() && ! current_user_can( labmates_manage_capability() ) ) {
		WP_CLI::error( __( 'That user may not manage people, so they cannot be the one recorded as bringing them in.  Run it with no --user, or as someone who may.', 'labmates' ) );
	}
	$list = labmates_import(
		array(
			'dry'   => ! empty( $assoc['dry-run'] ),
			'again' => (string) ( $assoc['again'] ?? '' ),
			'page'  => (int) ( $assoc['page'] ?? 0 ),
		)
	);
	if ( is_wp_error( $list ) ) {
		WP_CLI::error( $list->get_error_message() );
	}
	if ( 'json' === ( $assoc['format'] ?? 'text' ) ) {
		WP_CLI::line( (string) wp_json_encode( $list ) );
		return;
	}
	if ( ! $list['words'] ) {
		WP_CLI::line( 'Nobody to bring in.' );
	}
	foreach ( $list['words'] as $part ) {
		WP_CLI::line( $part['title'] );
		foreach ( array_filter( array_merge( array( $part['note'] ), $part['items'] ) ) as $line ) {
			WP_CLI::line( '  ' . $line );
		}
	}
}

/**
 * Who must not travel (SPEC §9): everyone in the bin and everyone left
 * unfinished, each with the files under uploads that are theirs alone:
 * every picture they own that nothing else is found using, with
 * every size and any original kept, as paths relative to the uploads
 * folder.  Reads only.
 *
 * @return array{people:array[]}|WP_Error An error rather than a part of the list.
 */
function labmates_stay_behind() {
	global $wpdb;
	$wpdb->last_error = '';
	try {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return new WP_Error( 'labmates_uploads', 'The uploads folder could not be found.' );
		}
		$base   = trailingslashit( wp_normalize_path( $uploads['basedir'] ) );
		$people = array();
		$ask    = static fn( $query ) => get_posts( $query + array( 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		foreach ( $ask( array( 'post_type' => 'labmates_person', 'post_status' => array( 'trash', 'auto-draft' ) ) ) as $person ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$files = array();
			foreach ( $ask( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids', 'meta_key' => '_labmates_photo_owner', 'meta_value' => $person->ID ) ) as $photo ) { // phpcs:ignore WordPress.DB.SlowDBQuery, WordPress.Arrays.ArrayDeclarationSpacing
				foreach ( labmates_photo_other_uses( $photo, $person->ID ) ? array() : labmates_photo_files( $photo ) as $file ) {
					$file = wp_normalize_path( $file );
					if ( ! str_starts_with( $file, $base ) ) {
						return new WP_Error( 'labmates_outside', 'A file of theirs is outside the uploads folder.' );
					}
					$files[] = substr( $file, strlen( $base ) );
				}
			}
			$files = array_values( array_unique( $files ) );
			sort( $files );
			$people[] = array(
				'id'    => $person->ID,
				'name'  => $person->post_title,
				'state' => 'trash' === $person->post_status ? 'bin' : 'unfinished',
				'files' => $files,
			);
		}
	} catch ( Throwable $e ) {
		return new WP_Error( 'labmates_failed', $e->getMessage() );
	}
	return '' === $wpdb->last_error ? array( 'people' => $people ) : new WP_Error( 'labmates_database', 'The database did not answer.' );
}

/**
 * Lists who must not travel when the site is copied away, and the files under uploads that are theirs alone.
 *
 * Those in the bin and those left unfinished, each with every picture
 * marked as theirs that nothing else is found using: every size and any
 * original kept, relative to the uploads folder.  Changes nothing.  If
 * anything cannot be worked out it prints no list and exits non-zero.
 *
 * ## OPTIONS
 *
 * [--format=<format>]
 * : How to print the list.
 * ---
 * default: text
 * options:
 *   - text
 *   - json
 * ---
 *
 * @param array $args  Unused.
 * @param array $assoc Options.
 */
function labmates_stay_behind_command( $args, $assoc ) {
	$left = labmates_stay_behind();
	if ( is_wp_error( $left ) ) {
		WP_CLI::error( $left->get_error_message() );
	}
	if ( 'json' === ( $assoc['format'] ?? 'text' ) ) {
		WP_CLI::line( (string) wp_json_encode( $left ) );
		return;
	}
	foreach ( $left['people'] as $person ) {
		WP_CLI::line( "{$person['id']}\t{$person['state']}\t{$person['name']}" );
		foreach ( $person['files'] as $file ) {
			WP_CLI::line( "\t$file" );
		}
	}
	WP_CLI::line( count( $left['people'] ) . ' people stay behind.' );
}
