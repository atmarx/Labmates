<?php
/**
 * What WordPress copied out of a picture's own notes before they were cut
 * (SPEC §9, §6.22), for a picture uploaded for a person.  Core reads the
 * file's notes into its own record of the picture, and the media route uses
 * the file's title, caption and alt text as the picture's own when none is
 * sent.  The credit and copyright stay in WordPress's record; the rest of
 * what was typed into the file does not.  A picture already in the library
 * is not touched.
 *
 * And which way up the original is: its EXIF goes with the cut, and core
 * turns each size it makes from the original by that tag.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Notes the original's EXIF orientation before the cut takes it, once, and
 * only for a picture that is not already the right way up: the list the
 * filter below searches is then the few pictures taken sideways, not every
 * person's photo.
 *
 * @param int $attachment Attachment ID.
 */
function labmates_note_orientation( $attachment ) {
	$original = (string) wp_get_original_image_path( $attachment );
	if ( metadata_exists( 'post', $attachment, '_labmates_orientation' ) || ! is_file( $original ) || ! preg_match( '~\.jpe?g$~i', $original ) ) {
		return;
	}
	$exif   = is_callable( 'exif_read_data' ) ? @exif_read_data( $original ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a file with no EXIF warns.
	$turned = (int) ( is_array( $exif ) ? ( $exif['Orientation'] ?? 1 ) : 1 );
	if ( $turned > 1 ) {
		update_post_meta( $attachment, '_labmates_orientation', $turned );
	}
}

/**
 * Core's image editor asks the file which way up it is before it makes a
 * size from the original.  For an original we have cut, the answer we
 * noted stands in for the tag that is gone.
 *
 * @param int|null $orientation What the file says.
 * @param string   $file        The file.
 * @return int|null
 */
function labmates_original_orientation( $orientation, $file ) {
	if ( $orientation ) {
		return $orientation;
	}
	$noted = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_key'       => '_labmates_orientation', // phpcs:ignore WordPress.DB.SlowDBQuery -- only while sizes are made.
		)
	);
	foreach ( $noted as $attachment ) {
		if ( realpath( (string) wp_get_original_image_path( $attachment ) ) === realpath( $file ) ) {
			return (int) get_post_meta( $attachment, '_labmates_orientation', true );
		}
	}
	return $orientation;
}

/**
 * The picture's record with what was typed into the file emptied, to
 * core's own empty values: caption, title, alt text and keywords.  The
 * credit, copyright and camera fields stay as core wrote them.  Runs on
 * every write, because core writes its own copy again after each size.
 *
 * @param array $metadata   The record.
 * @param int   $attachment Attachment ID.
 * @return array
 */
function labmates_photo_scrubbed( $metadata, $attachment ) {
	if ( is_array( $metadata ) && isset( $metadata['image_meta'] ) && is_array( $metadata['image_meta'] ) && labmates_photo_owner( $attachment ) ) {
		$metadata['image_meta'] = array_merge(
			$metadata['image_meta'],
			array(
				'caption'  => '',
				'title'    => '',
				'alt'      => '',
				'keywords' => array(),
			)
		);
	}
	return $metadata;
}

/**
 * On the upload's own fields, as the media route wrote them: a title,
 * caption or alt text that came from inside the file goes.  The title falls
 * back to what core uses for a file with no notes, its name.  Called once
 * the picture is marked, before its notes are cut.  The response is made
 * from the same object, so it says the same.
 *
 * @param WP_Post         $attachment The attachment.
 * @param WP_REST_Request $request    The upload.
 */
function labmates_photo_unnoted( $attachment, $request ) {
	$notes = wp_read_image_metadata( (string) get_attached_file( $attachment->ID ) );
	if ( ! $notes ) {
		return;
	}
	$named = wp_basename( (string) get_attached_file( $attachment->ID ) ); // The name it was saved under, cleaned by core; not the one the browser sent.
	$clean = array( 'ID' => $attachment->ID );
	if ( '' !== trim( $notes['title'] ) && $attachment->post_title === $notes['title'] ) {
		$clean['post_title'] = preg_replace( '/\.[^.]+$/', '', $named );
	}
	if ( '' !== trim( $notes['caption'] ) && $attachment->post_excerpt === $notes['caption'] ) {
		$clean['post_excerpt'] = '';
	}
	if ( count( $clean ) > 1 ) {
		wp_update_post( wp_slash( $clean ) );
		foreach ( $clean as $field => $value ) {
			$attachment->$field = $value;
		}
	}
	$alt = (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
	if ( ! isset( $request['alt_text'] ) && '' !== $alt && sanitize_text_field( $notes['alt'] ?? '' ) === $alt ) {
		delete_post_meta( $attachment->ID, '_wp_attachment_image_alt' );
	}
}

/**
 * Hooks the notes.
 */
function labmates_watch_notes() {
	add_filter( 'wp_image_maybe_exif_rotate', 'labmates_original_orientation', 10, 2 );
	add_filter( 'wp_update_attachment_metadata', 'labmates_photo_scrubbed', 10, 2 );
}
