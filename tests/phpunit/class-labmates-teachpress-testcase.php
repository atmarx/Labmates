<?php
/**
 * Tests with teachPress present: the copy of teachPress 9.0.13 that
 * .wp-env.json puts in the tests site's plugins folder, loaded into this
 * process the first time one of these tests runs, its tables made afresh
 * for each test (the test suite makes them temporary and drops them after).
 * Invented authors and invented papers, put in through teachPress's own
 * TP_Publications::add_publication().
 *
 * The bootstrap does not load teachPress: until one of these runs, the
 * process has no teachPress at all, as a site with it switched off.  The
 * tests of that case run in a process of their own (test-teachpress.php).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Base for tests that need teachPress.
 */
abstract class Labmates_TeachPress_TestCase extends Labmates_TestCase {

	/**
	 * Loads teachPress and makes its tables.
	 */
	public function set_up() {
		parent::set_up();
		self::load_teachpress();
		require_once WP_PLUGIN_DIR . '/teachpress/core/class-tables.php';
		TP_Tables::create();
		// On a site teachPress is loaded before the REST server is made; here
		// an earlier test may have made it first.  Made afresh, it asks again.
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own, emptied as core's tests empty it.
	}

	/**
	 * Loads teachPress's own main file, once per process.
	 */
	public static function load_teachpress() {
		if ( ! class_exists( 'TP_Authors', false ) ) {
			require_once WP_PLUGIN_DIR . '/teachpress/teachpress.php';
		}
	}

	/**
	 * Adds an invented paper through teachPress's own function.
	 *
	 * @param string $title   Title.
	 * @param string $authors Authors, BibTeX style ("A and B").
	 * @param string $date    Y-m-d.
	 * @param array  $more    More fields (journal, url, doi…).
	 * @return int The paper's number.
	 */
	protected function paper( $title, $authors, $date, $more = array() ) {
		static $key = 0;
		++$key;
		return (int) TP_Publications::add_publication(
			array_merge(
				array(
					'title'  => $title,
					'type'   => 'article',
					'author' => $authors,
					'date'   => $date,
					'bibtex' => 'invented' . $key,
				),
				$more
			),
			''
		);
	}

	/**
	 * An author's number in teachPress, by their exact name.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	protected function author( $name ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT author_id FROM ' . TEACHPRESS_AUTHORS . ' WHERE BINARY name = %s', $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- a test reading the fixture it made.
	}

	/**
	 * Joins a person to these spellings, as the form stores them.
	 *
	 * @param int      $person The person.
	 * @param string[] $names  Exact names in teachPress.
	 */
	protected function join( $person, $names ) {
		update_post_meta(
			$person,
			'labmates_papers',
			array_map(
				fn( $name ) => array(
					'author' => $this->author( $name ),
					'name'   => $name,
				),
				$names
			)
		);
	}
}
