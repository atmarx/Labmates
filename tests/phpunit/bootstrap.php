<?php
/**
 * PHPUnit bootstrap: WordPress's own test suite, with Labmates loaded.
 *
 * This file runs before WordPress exists, so it cannot use the ABSPATH guard;
 * it refuses to run outside the command line instead.
 *
 * @package Labmates
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$labmates_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $labmates_tests_dir ) {
	$labmates_tests_dir = '/wordpress-phpunit';
}

require_once dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $labmates_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/labmates.php';
	}
);

require $labmates_tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/class-labmates-testcase.php';
require __DIR__ . '/class-labmates-teachpress-testcase.php';
