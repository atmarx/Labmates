<?php
/**
 * Reading a plain copy back (SPEC §10): who is in it, their section, their
 * order and each field, from the data-labmates-* attributes draw.php
 * writes.  Everything read is untrusted.  Used by the import from a page
 * (from-copy.php) and by the check for strangers (elsewhere.php).  Hooks
 * nothing and owns no options.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads a copy back into structured data, with WordPress's HTML API.
 *
 * Everything read is untrusted: a copy may have been edited by hand, or have
 * come from another site.  Each value is cleaned as if typed into a form.
 *
 * WordPress's HTML reader stops at markup it does not support, and ordinary
 * hand-edit mistakes are among it (bold opened in one paragraph and closed in
 * the next, a link inside a link, stray text in a table).  So the result says
 * whether the whole copy was read (SPEC §6.17); when 'complete' is false, the
 * people in it are only those before the place it stopped, and a caller must
 * not treat them as all of them.
 *
 * @param string $html A copy, or a whole page holding one.
 * @return array{complete: bool, sections: array<int,array{slug:string,name:string}>, people: array<int,array>}
 */
function labmates_read_copy( $html ) {
	/**
	 * Fires when a copy is read.  A visitor's page view never reads one.
	 */
	do_action( 'labmates_reading_copy' );
	$read      = array(
		'complete' => false,
		'sections' => array(),
		'people'   => array(),
	);
	$processor = WP_HTML_Processor::create_fragment( (string) $html );
	if ( ! $processor ) {
		return $read;
	}
	$kinds   = labmates_link_kinds();
	$person  = null;
	$named   = false; // Inside a section's group, whose heading names it.
	$capture = null; // [ field name, depth it opened at, text so far ].

	while ( $processor->next_token() ) {
		$depth = $processor->get_current_depth();
		if ( $capture && $depth < $capture[1] ) {
			labmates_read_store( $read, $person, $capture );
			$capture = null;
		}
		if ( '#text' === $processor->get_token_type() ) {
			if ( $capture ) {
				$capture[2] .= $processor->get_modifiable_text();
			}
			continue;
		}
		if ( '#tag' !== $processor->get_token_type() || $processor->is_tag_closer() ) {
			continue;
		}

		$group = $processor->get_attribute( 'data-labmates-group' );
		if ( is_string( $group ) ) {
			$person = null;
			$named  = '' !== $group && 'alumni' !== $group; // Not "Members", not alumni.
			if ( $named ) {
				$read['sections'][] = array(
					'slug' => sanitize_title( $group ),
					'name' => '',
				);
			}
		}
		if ( $named && null === $person && $read['sections'] && $processor->has_class( 'labmates-section__title' ) ) {
			$capture = array( '#section', $depth, '' );
		}

		$slug = $processor->get_attribute( 'data-labmates-person' );
		if ( is_string( $slug ) ) {
			$read['people'][] = array(
				'slug'    => sanitize_title( $slug ),
				'section' => sanitize_title( (string) $processor->get_attribute( 'data-labmates-section' ) ),
				'status'  => 'alumni' === $processor->get_attribute( 'data-labmates-status' ) ? 'alumni' : 'current',
				'order'   => (int) $processor->get_attribute( 'data-labmates-order' ),
				'fields'  => array(),
			);
			$person           = array_key_last( $read['people'] );
			continue;
		}
		if ( null === $person ) {
			continue;
		}

		$fields = &$read['people'][ $person ]['fields'];
		$kind   = $processor->get_attribute( 'data-labmates-link' );
		if ( is_string( $kind ) && isset( $kinds[ $kind ] ) ) {
			$url = labmates_sanitize_url( (string) $processor->get_attribute( 'href' ) );
			if ( '' !== $url ) {
				$fields['links'][] = array(
					'kind' => $kind,
					'url'  => $url,
				);
			}
		}
		// An attribute with no value reads as true, and true == 'photo' in a switch.
		$field = $processor->get_attribute( 'data-labmates-field' );
		switch ( is_string( $field ) ? $field : '' ) {
			case 'photo':
				$src             = labmates_sanitize_url( (string) $processor->get_attribute( 'src' ) );
				$fields['photo'] = array(
					'id'  => labmates_read_photo_id( $processor->get_attribute( 'data-labmates-photo' ), $src ),
					'src' => $src,
					'alt' => sanitize_text_field( (string) $processor->get_attribute( 'alt' ) ),
				);
				break;
			case 'email':
				$raw   = rawurldecode( preg_replace( '/^mailto:/i', '', (string) $processor->get_attribute( 'href' ) ) );
				$email = sanitize_email( $raw );
				if ( $email === $raw && is_email( $email ) ) { // Not one made out of something else.
					$fields['email'] = $email;
				}
				break;
			case 'years':
				$fields['year_joined'] = labmates_sanitize_year( $processor->get_attribute( 'data-labmates-joined' ) );
				$fields['year_left']   = labmates_sanitize_year( $processor->get_attribute( 'data-labmates-left' ) );
				break;
			case 'now-at':
				$fields['now_at_url'] = labmates_sanitize_url( (string) $processor->get_attribute( 'href' ) );
				$capture              = array( 'now_at', $depth, '' );
				break;
			case 'name':
			case 'pronouns':
			case 'role':
			case 'blurb':
				$capture = array( $field, $depth, '' );
				break;
		}
		unset( $fields );
	}
	if ( $capture ) {
		labmates_read_store( $read, $person, $capture );
	}
	$read['complete'] = null === $processor->get_last_error() && ! $processor->paused_at_incomplete_token();
	return $read;
}

/**
 * Stores a captured text field, cleaned.
 *
 * @param array    $read    What has been read so far.
 * @param int|null $person  Index of the person being read.
 * @param array    $capture [ field name, depth, text ].
 */
function labmates_read_store( &$read, $person, $capture ) {
	$text = sanitize_text_field( $capture[2] );
	if ( '#section' === $capture[0] ) {
		$read['sections'][ array_key_last( $read['sections'] ) ]['name'] = $text;
	} elseif ( null !== $person ) {
		$read['people'][ $person ]['fields'][ str_replace( '-', '_', $capture[0] ) ] = $text;
	}
}

/**
 * A photo's number from a copy, believed only if it is an image in this
 * site's media library and the copy's address is one of that image's own
 * files (SPEC §6.17).  A copy from another site, or edited by hand, may
 * carry any number; taken on trust it would put someone else's picture, or
 * a file never meant for the page, beside a person's name.
 *
 * @param mixed  $id  The number in the copy.
 * @param string $src The address in the copy, cleaned.
 * @return int The number, or 0.
 */
function labmates_read_photo_id( $id, $src ) {
	$id = is_string( $id ) && ctype_digit( $id ) ? (int) $id : 0;
	if ( ! $id || '' === $src || ! wp_attachment_is_image( $id ) ) {
		return 0;
	}
	$bare  = static fn( $url ) => preg_replace( '~^https?:~i', '', (string) $url ); // The same file over http or https.
	$files = array( wp_get_attachment_url( $id ) );
	foreach ( array_keys( wp_get_attachment_metadata( $id )['sizes'] ?? array() ) as $size ) {
		$files[] = wp_get_attachment_image_url( $id, $size );
	}
	return in_array( $bare( $src ), array_map( $bare, $files ), true ) ? $id : 0;
}
