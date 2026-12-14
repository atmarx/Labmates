<?php
/**
 * A person's photo (SPEC §6.18, §6.21, §6.22, §9).  A picture uploaded for
 * a person is "owned" by them: the server writes their ID on it.  An owned
 * picture has its EXIF, XMP and IPTC blocks cut from every file as it
 * arrives, and is deleted when they are deleted for good, unless something
 * else is found using it.  Any other picture, one chosen from the library
 * included, is left byte for byte as it is.
 *
 * Hooks: added_post_meta and updated_post_meta (a picture's files change,
 * or a picture becomes a person's photo), before_delete_post and
 * after_delete_post (deleting a person), rest_after_insert_attachment (an
 * upload for a person) and wp_generate_attachment_metadata (an upload is
 * finished).
 *
 * Meta it owns, on attachments, written by the server alone:
 * _labmates_photo_owner (the owner's ID), _labmates_photo_check (what the
 * strip could not vouch for) and _labmates_orientation (see
 * image-metadata.php).
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The value _labmates_photo_check holds for a picture that was checked but
 * still carries something the strip does not cut
 * (labmates_jpeg_has_extra_data()).  Stored, and sent to the form as a
 * reason, as "attached"; nothing to do with WordPress's attachments.
 */
const LABMATES_PHOTO_HAS_EXTRA = 'attached';

/**
 * Whether an attachment is set as some person's photo (their featured
 * image), whoever owns it.
 *
 * @param int $attachment Attachment ID.
 * @return bool
 */
function labmates_is_set_as_photo( $attachment ) {
	return 'attachment' === get_post_type( $attachment ) && (bool) labmates_posts_featuring( $attachment, 'labmates_person' );
}

/**
 * Posts of a type, in any status, the bin included, that use an attachment
 * as their featured image.  Only that: labmates_photo_other_uses() looks
 * everywhere.
 *
 * @param int             $attachment Attachment ID.
 * @param string|string[] $post_type Post types.
 * @return int[]
 */
function labmates_posts_featuring( $attachment, $post_type ) {
	return get_posts(
		array(
			'post_type'      => $post_type,
			'post_status'    => array_keys( get_post_stati() ), // 'any' leaves out the bin.
			'fields'         => 'ids',
			'posts_per_page' => 20,
			'meta_key'       => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery -- one indexed key, on a change only.
			'meta_value'     => (int) $attachment, // phpcs:ignore WordPress.DB.SlowDBQuery -- as above.
		)
	);
}

/**
 * Whether a picture is owned by this person (SPEC §6.18, §6.21): it was
 * uploaded for them, and its _labmates_photo_owner meta names them.  Only
 * then is it ours to change or delete.  The owner is written by the server
 * alone, in two places: a REST upload made for the person by someone who
 * may edit them (labmates_photo_uploaded_for()), and the import.  A new
 * person is saved, unfinished, before their picture is uploaded, so there
 * is nothing to match up afterwards.  The picture's parent is not the
 * proof: anyone who may edit a picture may change it.
 *
 * @param int $attachment Attachment ID.
 * @param int $person     The person.
 * @return bool
 */
function labmates_photo_is_owned_by( $attachment, $person ) {
	return 'attachment' === get_post_type( $attachment ) && (int) $person > 0 && (int) get_post_meta( (int) $attachment, '_labmates_photo_owner', true ) === (int) $person;
}

/**
 * Records a picture's owner when it is created over REST with `post` set to
 * a person, by someone who may edit them.  Only on create
 * (core passes $creating), only on the media route itself, and only once core
 * has made the person its parent; core's own permission check has already
 * refused an upload to a post the uploader may not edit, and is asked again
 * here.  An update never sets an owner.
 *
 * @param WP_Post         $attachment The attachment.
 * @param WP_REST_Request $request    The request.
 * @param bool            $creating   Whether it was just created.
 */
function labmates_photo_uploaded_for( $attachment, $request, $creating ) {
	$person = (int) $request['post'];
	if ( $creating && '/wp/v2/media' === $request->get_route() && $person && 'labmates_person' === get_post_type( $person )
		&& (int) $attachment->post_parent === $person && wp_attachment_is_image( $attachment->ID ) && current_user_can( 'edit_post', $person ) ) {
		update_post_meta( $attachment->ID, '_labmates_photo_owner', $person );
		labmates_clear_embedded_fields( $attachment, $request );
	}
}

/**
 * Where else an attachment is found in use, as far as can be found: another
 * post of any kind and status (another person, one in the bin) has it as its
 * featured image; it is the site's logo or icon; or a post's content shows
 * it, by the class wp-image-{ID} that WordPress's image block and classic
 * editor put on it, by a gallery shortcode's ids or include, or by its file's address
 * (a cover or background image, a link to the file).  Revisions are not
 * counted: they are history, not use.  Nor are our own copies.
 *
 * Not seen, which is why ownership comes first: a number kept by a widget,
 * a theme setting other than the logo and icon, or another plugin's table.
 *
 * @param int $attachment Attachment ID.
 * @param int $person     The person.
 * @return array[] Each use: id (0 for a site setting), title and type.
 */
function labmates_photo_other_uses( $attachment, $person ) {
	global $wpdb;
	$attachment = (int) $attachment;
	// Every type: 'any' would leave out those kept out of search, people among them.
	$ids = array_diff( labmates_posts_featuring( $attachment, array_values( get_post_types() ) ), array( $person ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- finding an image in content by its number has no API; rare, and must not be cached.
	$shown = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'labmates_person' ) AND ( post_content REGEXP %s OR post_content REGEXP %s ) LIMIT 20",
			'wp-image-' . $attachment . '([^0-9]|$)',
			'(ids|include)=["\']?([0-9 ]*,)* *' . $attachment . ' *([^0-9]|$)'
		)
	);
	$uses  = array();
	foreach ( array_unique( array_map( 'intval', array_merge( $ids, $shown, labmates_photo_address_used( $attachment ) ) ) ) as $id ) {
		$uses[] = array(
			'id'    => $id,
			'title' => get_the_title( $id ),
			'type'  => (string) get_post_type( $id ),
		);
	}
	foreach ( array( 'site_logo', 'site_icon' ) as $setting ) {
		if ( (int) get_option( $setting ) === $attachment ) {
			$uses[] = array(
				'id'    => 0,
				'title' => $setting,
				'type'  => 'setting',
			);
		}
	}
	return $uses;
}

/**
 * The posts whose content holds the address of any of an attachment's files,
 * outside our own copies.  The address is matched from the folder in uploads
 * onward, so a different host or scheme still matches, with or without
 * JSON's escaped slashes, and with any size suffix and extension, so every
 * size the file has matches.
 *
 * @param int $attachment Attachment ID.
 * @return int[]
 */
function labmates_photo_address_used( $attachment ) {
	global $wpdb;
	$stored = (string) get_post_meta( $attachment, '_wp_attached_file', true );
	$stem   = pathinfo( wp_basename( (string) wp_get_original_image_path( $attachment ) ), PATHINFO_FILENAME );
	if ( '' === $stored || '' === $stem ) {
		return array();
	}
	$folder  = dirname( $stored );
	$parts   = array_merge( '.' === $folder ? array() : explode( '/', $folder ), array( $stem ) );
	$pattern = '~(?<![\w.%-])' . implode( '\\\\?/', array_map( static fn( $part ) => preg_quote( $part, '~' ), $parts ) ) . '(?:-(?:\d+x\d+|scaled|rotated|e\d+))*\.\w+~i';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- finding a file's address in content has no API; rare, and must not be cached.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'labmates_person' ) AND post_content LIKE %s",
			'%' . $wpdb->esc_like( $stem ) . '%'
		)
	);
	return array_values( array_filter( $ids, static fn( $id ) => preg_match( $pattern, labmates_put_copies( (string) get_post_field( 'post_content', (int) $id, 'raw' ), true ) ) ) );
}

/**
 * What happens to a person's photo when they are deleted for good, for the
 * removal dialog (SPEC §9): deleted, or kept and why.  Kept if it was not
 * uploaded for them (not_own), or if something else is found using it
 * (in_use, with where).  Where is named only if the current user may read
 * it; the rest are counted in others.  The editor's "keep it" is not asked
 * here.
 *
 * @param int|WP_Post $person The person.
 * @return array{photo:int,deleted:bool,reason:string,used_by:array[],others:int}
 */
function labmates_photo_removal( $person ) {
	$person = (int) ( $person instanceof WP_Post ? $person->ID : $person );
	$photo  = (int) get_post_thumbnail_id( $person );
	$answer = array(
		'photo'   => $photo,
		'deleted' => false,
		'reason'  => '',
		'used_by' => array(),
		'others'  => 0,
	);
	if ( ! $photo || 'attachment' !== get_post_type( $photo ) ) {
		return array_merge(
			$answer,
			array(
				'photo'  => 0,
				'reason' => 'no_photo',
			)
		);
	}
	if ( ! labmates_photo_is_owned_by( $photo, $person ) ) {
		$answer['reason'] = 'not_own';
		return $answer;
	}
	$uses              = labmates_photo_other_uses( $photo, $person );
	$answer            = array_merge( $answer, labmates_photo_places( $uses ) );
	$answer['reason']  = $uses ? 'in_use' : '';
	$answer['deleted'] = ! $uses;
	return $answer;
}

/**
 * Where a picture is used, split as the dialog words it: named where the
 * current user may read the place, counted where not.
 *
 * @param array[] $uses From labmates_photo_other_uses().
 * @return array{used_by:array[],others:int}
 */
function labmates_photo_places( $uses ) {
	$named = array_values( array_filter( $uses, static fn( $place ) => ! $place['id'] || current_user_can( 'read_post', $place['id'] ) ) );
	return array(
		'used_by' => $named,
		'others'  => count( $uses ) - count( $named ),
	);
}

/**
 * Every picture this person owns (SPEC §6.21), set as their photo or not.
 *
 * @param int $person The person.
 * @return int[]
 */
function labmates_owned_photos( $person ) {
	return get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_key'       => '_labmates_photo_owner', // phpcs:ignore WordPress.DB.SlowDBQuery -- on a deletion, or one person's record, only.
			'meta_value'     => (int) $person, // phpcs:ignore WordPress.DB.SlowDBQuery -- as above.
		)
	);
}

/**
 * Every other picture uploaded for a person, besides the one showing: one
 * replaced, or uploaded and never chosen (SPEC §6.22).  Each goes with them
 * unless something else is found using it; the editor's "keep" is not
 * asked of these, only of the photo they see.
 *
 * @param int $person The person.
 * @return array{deleted:int[],kept:array[]} What would go, and what would
 *               stay with where it is used.
 */
function labmates_photo_spares( $person ) {
	$answer = array(
		'deleted' => array(),
		'kept'    => array(),
	);
	foreach ( array_diff( labmates_owned_photos( $person ), array( (int) get_post_thumbnail_id( $person ) ) ) as $photo ) {
		$uses = labmates_photo_other_uses( $photo, $person );
		if ( $uses ) {
			$answer['kept'][] = array( 'photo' => $photo ) + labmates_photo_places( $uses );
		} else {
			$answer['deleted'][] = $photo;
		}
	}
	return $answer;
}

/**
 * The photos queued for deletion once the person being deleted is gone.
 * Filled by labmates_photo_before_delete() and emptied by
 * labmates_take_photos_to_delete().  Memory only.
 *
 * @return int[] The queue, by reference.
 */
function &labmates_photo_delete_queue() {
	static $queue = array();
	return $queue;
}

/**
 * Before a person is deleted for good (not trashed): queues their photo, if
 * they own it, nothing else is found using it, and nobody said to keep it;
 * and every other picture they own that nothing else is found using.
 * Decided before, because deleting a post moves its attachments up to its
 * own parent.
 *
 * @param int     $id   Post ID.
 * @param WP_Post $post The post.
 * @return int[] The photos queued so far.
 */
function labmates_photo_before_delete( $id, $post ) {
	$queue = &labmates_photo_delete_queue();
	if ( 'labmates_person' !== $post->post_type ) {
		return $queue;
	}
	$fate = labmates_photo_removal( $post );
	/**
	 * Filters whether a person's photo is deleted with them.  The people
	 * controller turns this off for a deletion where the editor ticked
	 * "keep the photo".  Only asked of a photo they own that is not in use.
	 *
	 * @param bool    $delete     Whether to delete it.  Default true.
	 * @param int     $attachment The photo's attachment ID.
	 * @param WP_Post $person     The person being deleted.
	 */
	if ( $fate['deleted'] && apply_filters( 'labmates_delete_photo_with_person', true, $fate['photo'], $post ) ) {
		$queue[] = $fate['photo'];
	}
	$queue = array_merge( $queue, labmates_photo_spares( $post->ID )['deleted'] );
	return $queue;
}

/**
 * The photos queued for deletion, which empties the queue.
 *
 * @return int[]
 */
function labmates_take_photos_to_delete() {
	$queue  = &labmates_photo_delete_queue();
	$photos = $queue;
	$queue  = array();
	return $photos;
}

/**
 * After the deletion: the photo goes, with every size and the original
 * upload (wp_delete_attachment() removes each file the attachment has).  A
 * picture that stays (in use, or kept by choice) loses its owner, so nobody
 * later takes it for someone's own.
 *
 * @param int     $id   Post ID.
 * @param WP_Post $post The post deleted.
 */
function labmates_photo_after_delete( $id, $post ) {
	if ( 'labmates_person' !== $post->post_type ) {
		return; // Its revisions are deleted first, and say so too.
	}
	foreach ( labmates_take_photos_to_delete() as $photo ) {
		wp_delete_attachment( $photo, true );
	}
	delete_metadata( 'post', 0, '_labmates_photo_owner', (int) $id, true );
}

/**
 * Every file an attachment has: what is shown, the original upload, each
 * size, and the backups an image edit keeps.
 *
 * @param int $attachment Attachment ID.
 * @return string[] Paths.
 */
function labmates_photo_files( $attachment ) {
	$file  = (string) get_attached_file( $attachment );
	$dir   = dirname( $file );
	$files = array( $file, (string) wp_get_original_image_path( $attachment ) );
	$sizes = array_merge( (array) ( wp_get_attachment_metadata( $attachment )['sizes'] ?? array() ), (array) get_post_meta( $attachment, '_wp_attachment_backup_sizes', true ) );
	foreach ( $sizes as $size ) {
		if ( ! empty( $size['file'] ) ) {
			$files[] = path_join( $dir, wp_basename( $size['file'] ) );
		}
	}
	return array_values( array_unique( array_filter( $files, 'is_file' ) ) );
}

/**
 * Takes out where a photo was taken, from every file it has (SPEC §9).
 * Called only for a picture a person owns; one chosen from the library is
 * not rewritten at all.
 *
 * A phone writes its location into the original upload, as EXIF and often
 * as XMP too.  WordPress leaves the original as it came.  The sizes it makes
 * are clean when GD makes them; Imagick, by design, keeps the EXIF, XMP and
 * IPTC blocks in every size it makes.  So every file is done, not just one.
 *
 * JPEG only, and losslessly: the EXIF, XMP and IPTC blocks (APP1 and APP13)
 * are cut out and nothing else.  Other marker blocks (an ICC profile, MPF,
 * content credentials, comments) and anything after the end of the picture
 * (a second picture, a "live" photo's video) are left.  The picture's own
 * bytes are not touched.  Each file is written whole to a temporary file
 * beside it and renamed over it, so it is replaced whole or not at all.
 * Orientation goes with the EXIF block; WordPress has already turned every
 * file it shows the right way up.
 *
 * Where core converted the upload (a phone's HEIC) to JPEG and kept the
 * unconverted original beside it, that original is deleted and the metadata
 * no longer names it: nothing shows it, and it carries the location.
 *
 * What it could not vouch for is recorded on the attachment for the form
 * (labmates_photo_check()): not_jpeg, or io (could not be read or written).
 *
 * While WordPress is still making the sizes, the unconverted original is
 * kept ($drop false): the sizes are made from it, and core writes its own
 * copy of the metadata again after each size.  It goes once the picture is
 * finished (labmates_photo_arrived(), or when it is chosen).
 *
 * The original's orientation is noted before its EXIF goes
 * (labmates_save_orientation()): core turns each size it makes from the
 * original by the original's own tag.
 *
 * @param int  $attachment Attachment ID.
 * @param bool $drop       Whether to delete an unconverted original.
 * @return string[] Files left as they were because they are not JPEGs, or
 *                  could not be read or written.
 */
function labmates_strip_location( $attachment, $drop = true ) {
	static $busy = false;
	if ( $busy ) {
		return array(); // Its own metadata write, seen by labmates_photo_files_changed().
	}
	$busy = true;
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
	$disk = new WP_Filesystem_Direct( null );
	labmates_save_orientation( $attachment );
	$left   = ! $drop || labmates_drop_unconverted( $attachment ) ? array() : array( (string) wp_get_original_image_path( $attachment ) );
	$reason = $left ? 'io' : '';
	$extra  = false;
	foreach ( labmates_photo_files( $attachment ) as $file ) {
		$bytes = $disk->get_contents( $file );
		$clean = false === $bytes ? null : labmates_jpeg_without_metadata( $bytes );
		$extra = $extra || ( null !== $clean && labmates_jpeg_has_extra_data( $clean ) );
		if ( null === $clean ) {
			$left[] = $file;
			$reason = $reason ? $reason : ( false === $bytes ? 'io' : 'not_jpeg' );
		} elseif ( $clean !== $bytes && ! labmates_replace_file( $disk, $file, $clean ) ) {
			$left[] = $file;
			$reason = 'io';
		}
	}
	update_post_meta( $attachment, '_labmates_photo_check', $reason ? $reason : ( $extra ? LABMATES_PHOTO_HAS_EXTRA : 'checked' ) );
	$busy = false;
	return array_values( array_unique( $left ) );
}

/**
 * Writes a file whole or not at all: to a temporary file beside it, then
 * renamed over it, which on one filesystem is all or nothing.
 *
 * @param WP_Filesystem_Direct $disk  The filesystem.
 * @param string               $file  Path.
 * @param string               $bytes What it should hold.
 * @return bool
 */
function labmates_replace_file( $disk, $file, $bytes ) {
	$temporary = $file . '.labmates-tmp';
	if ( ! $disk->is_dir( $temporary ) && $disk->put_contents( $temporary, $bytes, fileperms( $file ) & 0777 ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- WP_Filesystem's move() deletes the file before it renames, which is not all or nothing.
		if ( rename( $temporary, $file ) ) {
			return true;
		}
		wp_delete_file( $temporary );
	}
	return false;
}

/**
 * Deletes the unconverted original that core keeps when it converts an
 * upload to JPEG (it records the original's name as original_image), and
 * takes that name out of the metadata, so wp_get_original_image_path()
 * answers with the JPEG.  A JPEG original (one core scaled down) is not
 * this, and stays.
 *
 * @param int $attachment Attachment ID.
 * @return bool False if there was one and it could not be deleted.
 */
function labmates_drop_unconverted( $attachment ) {
	$meta     = wp_get_attachment_metadata( $attachment );
	$original = (string) wp_get_original_image_path( $attachment );
	if ( empty( $meta['original_image'] ) || ! preg_match( '~\.hei[cf]$~i', $original ) || ! preg_match( '~\.jpe?g$~i', (string) get_attached_file( $attachment ) ) ) {
		return true;
	}
	if ( is_file( $original ) ) {
		wp_delete_file( $original );
	}
	if ( is_file( $original ) ) {
		return false;
	}
	unset( $meta['original_image'] );
	wp_update_attachment_metadata( $attachment, $meta );
	return true;
}

/**
 * Whether a person's photo was checked for where it was taken, and if not,
 * why (SPEC §9).  Not checked, with reason: no_photo; not_own (chosen from
 * the library, so not touched); not_jpeg; io (could not be read or
 * written); unknown (never checked, as for a photo chosen while the plugin
 * was not running).  Checked, with reason '': nothing more to say.
 * Checked, with reason "attached" (LABMATES_PHOTO_HAS_EXTRA): the file
 * still carries something the strip does not cut, which nobody looked at
 * (labmates_jpeg_has_extra_data()).
 *
 * @param int|WP_Post $person The person.
 * @return array{checked:bool,reason:string}
 */
function labmates_photo_check( $person ) {
	$person = (int) ( $person instanceof WP_Post ? $person->ID : $person );
	$photo  = (int) get_post_thumbnail_id( $person );
	if ( ! $photo || 'attachment' !== get_post_type( $photo ) ) {
		$reason = 'no_photo';
	} elseif ( ! labmates_photo_is_owned_by( $photo, $person ) ) {
		$reason = 'not_own';
	} else {
		$reason = (string) get_post_meta( $photo, '_labmates_photo_check', true );
		$reason = 'checked' === $reason ? '' : ( $reason ? $reason : 'unknown' );
	}
	return array(
		'checked' => in_array( $reason, array( '', LABMATES_PHOTO_HAS_EXTRA ), true ),
		'reason'  => $reason,
	);
}

/**
 * What the server alone writes on a picture: what its check could not vouch
 * for, whose it is (SPEC §6.21), and which way up its original was.  Never shown over REST, refused through
 * REST's meta, the custom-fields box and every other route that asks.
 */
function labmates_register_photo_meta() {
	$keys = array(
		'_labmates_photo_check' => 'string',
		'_labmates_photo_owner' => 'integer',
		'_labmates_orientation' => 'integer',
	);
	foreach ( $keys as $key => $type ) {
		register_post_meta(
			'attachment',
			$key,
			array(
				'type'          => $type,
				'single'        => true,
				'show_in_rest'  => false,
				'auth_callback' => '__return_false',
			)
		);
	}
}

/**
 * A JPEG with its APP1 and APP13 blocks cut out.
 *
 * @param string $jpeg A file's bytes.
 * @return string|null The bytes without them; null if not a JPEG this reads.
 */
function labmates_jpeg_without_metadata( $jpeg ) {
	if ( ! str_starts_with( $jpeg, "\xFF\xD8" ) ) {
		return null;
	}
	$out = "\xFF\xD8";
	$at  = 2;
	$end = strlen( $jpeg );
	while ( $at + 4 <= $end && "\xFF" === $jpeg[ $at ] ) {
		$marker = ord( $jpeg[ $at + 1 ] );
		if ( 0xFF === $marker ) {
			++$at; // Fill byte.
			continue;
		}
		if ( 0xDA === $marker ) {
			return $out . substr( $jpeg, $at ); // Start of the picture: the rest is image data.
		}
		$length = unpack( 'n', $jpeg, $at + 2 )[1];
		if ( $length < 2 || $at + 2 + $length > $end ) {
			return null;
		}
		if ( 0xE1 !== $marker && 0xED !== $marker ) {
			$out .= substr( $jpeg, $at, 2 + $length );
		}
		$at += 2 + $length;
	}
	return null; // Never reached the picture.
}

/**
 * Whether a JPEG carries something the strip leaves and nobody looked at
 * (SPEC §9): a content-credentials block (APP11), or data after the end of
 * the picture, where a phone appends a second picture or a short video.
 * Zero padding after the end is not counted.  Said, never removed.
 *
 * @param string $jpeg A JPEG's bytes.
 * @return bool
 */
function labmates_jpeg_has_extra_data( $jpeg ) {
	$at   = 2;
	$size = strlen( $jpeg );
	while ( $at + 4 <= $size && "\xFF" === $jpeg[ $at ] ) {
		$marker = ord( $jpeg[ $at + 1 ] );
		if ( 0xEB === $marker ) {
			return true;
		}
		if ( 0xDA === $marker ) {
			// In the picture's data a 0xFF is always followed by 0x00 or a
			// restart marker, so the first end marker is the picture's own.
			$end = strpos( $jpeg, "\xFF\xD9", $at );
			return false !== $end && '' !== trim( substr( $jpeg, $end + 2 ), "\0" );
		}
		$at += 0xFF === $marker ? 1 : 2 + unpack( 'n', $jpeg, $at + 2 )[1];
	}
	return false;
}

/**
 * When a picture a person owns becomes their photo, it is checked again (it
 * was cleaned when it arrived; a picture the import gave an owner is
 * cleaned here).  One they do not own is left byte for byte.
 *
 * @param int    $meta_id Unused.
 * @param int    $post_id The post whose meta changed.
 * @param string $key     Meta key.
 * @param mixed  $value   Meta value.
 */
function labmates_photo_chosen( $meta_id, $post_id, $key, $value ) {
	if ( '_thumbnail_id' === $key && 'labmates_person' === get_post_type( $post_id ) && wp_attachment_is_image( (int) $value ) && labmates_photo_is_owned_by( (int) $value, (int) $post_id ) ) {
		labmates_strip_location( (int) $value );
	}
}

/**
 * A picture a person owns is cleaned as it arrives, chosen or not
 * (SPEC §6.22): once WordPress has finished with it, at the end of
 * wp_generate_attachment_metadata(), which the media route calls after the
 * upload's own hooks.  By then every size is made, a picture taken sideways
 * has been turned upright, and WordPress has read what it keeps of the
 * file's notes (credit, copyright, orientation) into its own record.  Cut
 * any earlier and it would never learn which way up the picture is.
 *
 * What WordPress has worked out is written first, so the strip sees every
 * file; what the strip changed in it (an unconverted original dropped) is
 * what is handed back.
 *
 * @param array $metadata   What WordPress made of the file.
 * @param int   $attachment Attachment ID.
 * @return array
 */
function labmates_photo_arrived( $metadata, $attachment ) {
	if ( ! is_array( $metadata ) || ! labmates_photo_owner( $attachment ) ) {
		return $metadata;
	}
	wp_update_attachment_metadata( $attachment, $metadata );
	labmates_strip_location( $attachment );
	return labmates_scrub_image_meta( wp_get_attachment_metadata( $attachment, true ), $attachment );
}

/**
 * Every write of a picture's metadata, for a picture a person owns (their
 * current photo or not), cleans every file it has (SPEC §6.22): the
 * first write as it arrives (core has read the notes and turned the full
 * picture upright by then), each size as it is made, core's own retry of
 * an upload that ran out of time, and an edit in WordPress's image editor.
 * A clean file is not rewritten.  The strip's own metadata write does not
 * start another: labmates_strip_location() does not nest.
 *
 * @param int    $meta_id    Unused.
 * @param int    $attachment The attachment whose meta changed.
 * @param string $key        Meta key.
 */
function labmates_photo_files_changed( $meta_id, $attachment, $key ) {
	if ( '_wp_attachment_metadata' === $key && labmates_photo_owner( $attachment ) ) {
		labmates_strip_location( $attachment, false );
	}
}

/**
 * The person who owns a picture, if they still exist.
 *
 * @param int $attachment Attachment ID.
 * @return int The person, or 0.
 */
function labmates_photo_owner( $attachment ) {
	$person = (int) get_post_meta( (int) $attachment, '_labmates_photo_owner', true );
	return $person && 'labmates_person' === get_post_type( $person ) ? $person : 0;
}

/**
 * Hooks a photo's life to its person's.
 */
function labmates_watch_photos() {
	add_action( 'updated_post_meta', 'labmates_photo_files_changed', 10, 3 );
	add_action( 'added_post_meta', 'labmates_photo_files_changed', 10, 3 );
	add_action( 'added_post_meta', 'labmates_photo_chosen', 10, 4 );
	add_action( 'updated_post_meta', 'labmates_photo_chosen', 10, 4 );
	add_action( 'before_delete_post', 'labmates_photo_before_delete', 10, 2 );
	add_action( 'after_delete_post', 'labmates_photo_after_delete', 10, 2 );
	add_action( 'rest_after_insert_attachment', 'labmates_photo_uploaded_for', 10, 3 );
	add_filter( 'wp_generate_attachment_metadata', 'labmates_photo_arrived', 1000, 2 );
}
