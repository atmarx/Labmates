<?php
/**
 * Test environment only, never shipped.  Sets what was typed for people, as
 * the form would, then redraws every copy.
 *
 * Run: wp eval-file tests/e2e/fixtures/typed.php BASE64
 *
 * BASE64 is JSON, base64-encoded so the shell between leaves it alone:
 * [ { "id": 12, "title": "…", "excerpt": "…", "meta": { "key": "value" } } ].
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

foreach ( (array) json_decode( (string) base64_decode( $args[0] ?? '' ), true ) as $labmates_typed ) { // phpcs:ignore
	foreach ( (array) ( $labmates_typed['meta'] ?? array() ) as $labmates_key => $labmates_value ) {
		update_post_meta( (int) $labmates_typed['id'], $labmates_key, $labmates_value );
	}
	$labmates_post   = array( 'ID' => (int) $labmates_typed['id'] );
	$labmates_fields = array(
		'title'   => 'post_title',
		'excerpt' => 'post_excerpt',
	);
	foreach ( $labmates_fields as $labmates_from => $labmates_to ) {
		if ( isset( $labmates_typed[ $labmates_from ] ) ) {
			$labmates_post[ $labmates_to ] = $labmates_typed[ $labmates_from ];
		}
	}
	wp_update_post( wp_slash( $labmates_post ) );
}
labmates_redraw_copies();
echo 'done';
