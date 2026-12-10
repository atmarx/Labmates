<?php
/**
 * Plugin Name: Labmates test switch
 * Description: Test environment only, never shipped.  Takes Labmates away the ways a host would, for the plain-copy test; and keeps one post from the current user, for the removal dialog's test; and registers a shortcode of its own while a test asks.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

// A post the current user may not read, as on a site where they cannot.
add_filter(
	'map_meta_cap',
	static fn( $caps, $cap, $user, $args ) => 'read_post' === $cap && (int) ( $args[0] ?? 0 ) === (int) get_option( 'labmates_test_unreadable' ) ? array( 'do_not_allow' ) : $caps,
	10,
	4
);

switch ( get_option( 'labmates_test_switch' ) ) {
	case 'filtered':
		// What a host-level block does: the plugin is simply not in the list.
		add_filter(
			'option_active_plugins',
			static fn( $plugins ) => array_values( array_diff( (array) $plugins, array( 'labmates/labmates.php' ) ) )
		);
		break;
	case 'unregistered':
		add_action(
			'init',
			static function () {
				if ( WP_Block_Type_Registry::get_instance()->is_registered( 'labmates/roster' ) ) {
					unregister_block_type( 'labmates/roster' );
				}
			},
			100
		);
		break;
}

// A shortcode of the tests' own, for "Convert to plain blocks" (SPEC §13.1):
// while the test has it switched on, it prints a mark nobody could type.
if ( get_option( 'labmates_test_shortcode' ) ) {
	add_action(
		'init',
		static fn() => add_shortcode( 'labmates_test_mark', static fn() => '<b>SHORTCODE-RAN</b>' )
	);
}
