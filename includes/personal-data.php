<?php
/**
 * Finding what is held about someone (SPEC §9): their personal data, the
 * record the code and the stored names call "held".  One record says it
 * all (labmates_personal_data()); the People list's download, WordPress's
 * exporter and the eraser's messages all print from it.  People listed
 * here are mostly not users and often have no email address, so the search
 * by name, under People, is the first way; WordPress's own tools are the
 * second.
 *
 * Hooks: rest_api_init (the labmates_held REST field, the download),
 * wp_privacy_personal_data_exporters and wp_privacy_personal_data_erasers,
 * admin_notices (the Tools screens' line) and admin_init (the suggested
 * privacy-policy text).  Fires the action labmates_held_read.
 *
 * Owns no options or meta: it reads what the other files store.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every stored field, in the record's words: a label, or null where the
 * agreement record or the "brought in" line says it.  A field missing here
 * fails a test.
 *
 * @return array<string,string|null>
 */
function labmates_personal_data_fields() {
	return array(
		'labmates_role'        => __( 'Role', 'labmates' ),
		'labmates_pronouns'    => __( 'Pronouns', 'labmates' ),
		'labmates_email'       => __( 'Email address', 'labmates' ),
		'labmates_show_email'  => __( 'Email shown on the page', 'labmates' ),
		'labmates_year_joined' => __( 'Year joined', 'labmates' ),
		'labmates_status'      => __( 'Former member', 'labmates' ),
		'labmates_year_left'   => __( 'Year left', 'labmates' ),
		'labmates_now_at'      => __( 'Where they are now', 'labmates' ),
		'labmates_now_at_url'  => __( 'Where they are now, address', 'labmates' ),
		'labmates_own_page'    => __( 'Page of their own switched on', 'labmates' ),
		'labmates_links'       => __( 'Link', 'labmates' ),
		'labmates_papers'      => __( 'Spelling joined to their papers', 'labmates' ),
	) + array_fill_keys( array( 'labmates_listed_ok', 'labmates_listed_ok_how', 'labmates_listed_ok_date', 'labmates_listed_ok_by', 'labmates_listed_ok_source', 'labmates_listed_ok_entry', 'labmates_tm_from', 'labmates_photo_ok', 'labmates_photo_ok_how', 'labmates_photo_ok_date', 'labmates_photo_ok_by' ), null );
}

/**
 * Who recorded something, by display name only: never a sign-in name or an
 * address, so a display name that is one of those is not printed either.
 *
 * @param mixed $user User ID.
 * @return string
 */
function labmates_recorded_by( $user ) {
	$user = (int) $user ? get_userdata( (int) $user ) : null;
	if ( ! $user ) {
		return null === $user ? __( 'nobody signed in (a command run on the server)', 'labmates' ) : __( 'someone no longer on this site', 'labmates' );
	}
	$name = trim( $user->display_name );
	return '' === $name || in_array( strtolower( $name ), array_map( 'strtolower', array( $user->user_login, $user->user_email, $user->user_nicename ) ), true )
		? __( 'an editor of this site with no display name of their own', 'labmates' ) : $name;
}

/**
 * A record's line: what, when, and who.
 *
 * @param int    $id     The person.
 * @param string $prefix labmates_listed_ok or labmates_photo_ok.
 * @param string $what   What the record says, as a sentence.
 * @return string
 */
function labmates_record_line( $id, $prefix, $what ) {
	$date = strtotime( (string) get_post_meta( $id, $prefix . '_date', true ) );
	/* translators: 1: what was recorded; 2: a date; 3: an editor's display name. */
	return sprintf( __( '%1$s  Recorded %2$s by %3$s.', 'labmates' ), $what, $date ? wp_date( 'j F Y', $date ) : __( 'on an unknown date', 'labmates' ), labmates_recorded_by( get_post_meta( $id, $prefix . '_by', true ) ) );
}

/**
 * Pages by title and address, and how many more the user may not read.
 *
 * @param array[] $used_by Each {id, title, type}.
 * @param int     $others  How many more.
 * @return string
 */
function labmates_places_text( $used_by, $others = 0 ) {
	$setting = array(
		'site_logo' => __( 'the site logo', 'labmates' ),
		'site_icon' => __( 'the site icon', 'labmates' ),
	);
	$named   = array_map( static fn( $place ) => 'setting' === $place['type'] ? $setting[ $place['title'] ] ?? $place['title'] : '“' . $place['title'] . '”', $used_by );
	/* translators: %d: how many other places, which the user may not see. */
	return implode( ', ', array_merge( $named, $others ? array( sprintf( _n( '%d other place', '%d other places', $others, 'labmates' ), $others ) ) : array() ) );
}

/**
 * Everything held about one person, in order, in an editor's and a
 * reader's words, with nothing about anyone else and no internal names.
 *
 * @param WP_Post $person The person.
 * @return array<int,array{label:string,value:string}>
 */
function labmates_personal_data( $person ) {
	$id    = $person->ID;
	$meta  = static fn( $key ) => get_post_meta( $id, $key, true );
	$items = array();
	$add   = static function ( $label, $value ) use ( &$items ) {
		$items[] = array(
			'label' => $label,
			'value' => '' === (string) $value ? __( '(none)', 'labmates' ) : (string) $value,
		);
	};
	$yes   = static fn( $on ) => $on ? __( 'yes', 'labmates' ) : __( 'no', 'labmates' );
	/**
	 * Fires when someone's personal-data record is read, before it is
	 * built.  The tests use it to count reads.
	 *
	 * @param WP_Post $person The person.
	 */
	do_action( 'labmates_held_read', $person );
	$add( __( 'Name', 'labmates' ), $person->post_title );
	$add( __( 'Where they stand', 'labmates' ), labmates_status_text( $person ) );
	$section = labmates_section_of( $person );
	$add( __( 'Section', 'labmates' ), $section ? $section->name : '' );
	$add( __( 'In a sentence or two', 'labmates' ), $person->post_excerpt );
	foreach ( array_filter( labmates_personal_data_fields() ) as $key => $label ) {
		$value = $meta( $key );
		if ( 'labmates_links' === $key ) {
			$kinds = labmates_link_kinds();
			$value = array_map( static fn( $link ) => ( $kinds[ $link['kind'] ] ?? '' ) . ': ' . $link['url'], (array) $value );
		} elseif ( 'labmates_papers' === $key ) {
			$value = array_column( (array) $value, 'name' );
		} elseif ( 'labmates_show_email' === $key ) {
			$value = $value ? __( 'yes', 'labmates' ) : __( 'no, not shown on the page', 'labmates' );
		} elseif ( in_array( $key, array( 'labmates_status', 'labmates_own_page' ), true ) ) {
			$value = $yes( 'labmates_own_page' === $key ? $value : 'alumni' === $value );
		}
		foreach ( is_array( $value ) && $value ? $value : array( $value ? $value : '' ) as $one ) {
			$add( $label, $one );
		}
	}
	$add( __( 'Biography', 'labmates' ), trim( wp_strip_all_tags( $person->post_content ) ) );
	$pages = labmates_may_show( $person ) ? array_map( static fn( $page ) => get_the_title( $page ) . ' (' . get_permalink( $page ) . ')', array_keys( labmates_rosters_of( $person ) ) ) : array();
	$add( __( 'Appears on', 'labmates' ), $pages ? implode( ', ', $pages ) : __( 'No page found; posts are not checked.', 'labmates' ) );
	$add( __( 'Their own page', 'labmates' ), labmates_has_page( $person ) ? get_permalink( $person ) : '' );

	$showing  = (int) get_post_thumbnail_id( $id );
	$owned    = labmates_owned_photos( $id );
	$pictures = array_map( static fn( $photo ) => wp_get_attachment_url( $photo ) . ( $photo === $showing ? __( ' (their photo)', 'labmates' ) : __( ' (theirs, not showing)', 'labmates' ) ), $owned );
	if ( $showing && ! in_array( $showing, $owned, true ) ) {
		$pictures[] = wp_get_attachment_url( $showing ) . __( ' (set as their photo; it was already in the media library and is not theirs)', 'labmates' );
	}
	foreach ( $pictures ? $pictures : array( '' ) as $picture ) {
		$add( __( 'Picture', 'labmates' ), $picture );
	}

	$ways = array(
		'in_person' => __( 'in person', 'labmates' ),
		'email'     => __( 'by email', 'labmates' ),
		'writing'   => __( 'in writing', 'labmates' ),
	);
	$kind = labmates_listing_basis( $id );
	/* translators: %s: how, as "by email". */
	$agreed = 'agreed' === $kind ? sprintf( __( 'They agreed to be listed, %s.', 'labmates' ), $ways[ $meta( 'labmates_listed_ok_how' ) ] ) : __( 'Nobody has recorded that they agreed.  They were already listed here before this plugin.', 'labmates' );
	$add( __( 'Agreement to be listed', 'labmates' ), $kind ? labmates_record_line( $id, 'labmates_listed_ok', $agreed ) : __( 'No record.  They are not shown until there is one.', 'labmates' ) );
	$photo = 'carried' === $meta( 'labmates_photo_ok_how' ) ? __( 'Their photo was already shown with them before this plugin.', 'labmates' ) : __( 'They agreed to their photo.', 'labmates' );
	$add( __( 'Agreement to their photo', 'labmates' ), labmates_photo_agreed( $id ) ? labmates_record_line( $id, 'labmates_photo_ok', $photo ) : '' );

	$from = explode( ':', (string) $meta( 'labmates_tm_from' ) );
	if ( 3 === count( $from ) ) {
		$team = get_post( (int) $from[0] );
		/* translators: 1: a team's name; 2: a place in it, counted from 1. */
		$add( __( 'Brought in from', 'labmates' ), sprintf( __( 'Team Members, the team “%1$s”, place %2$d', 'labmates' ), $team ? $team->post_title : __( 'no longer there', 'labmates' ), (int) $from[1] ) );
		$still = labmates_team_members_still_listed( $person );
		$where = labmates_places_text( $still['used_by'], $still['others'] );
		/* translators: %s: pages, as "About us". */
		$add( __( 'Still in Team Members', 'labmates' ), $still['still'] ? ( $where ? sprintf( __( 'yes, on %s.', 'labmates' ), str_replace( array( '“', '”' ), '', $where ) ) : __( 'yes.', 'labmates' ) ) . '  ' . __( 'This plugin does not hold or change that entry.', 'labmates' ) : __( 'no', 'labmates' ) );
	}
	return $items;
}

/**
 * The record as a plain text file, headed with who it is about and to whom
 * it may be sent.
 *
 * @param WP_Post $person The person.
 * @return string
 */
function labmates_personal_data_text( $person ) {
	/* translators: %s: a person's name. */
	$text = sprintf( __( 'What this site holds about %s', 'labmates' ), $person->post_title ) . "\n" . get_bloginfo( 'name' ) . ', ' . wp_date( 'j F Y' ) . "\n"
		. __( 'Send this only to the person it is about, at an address you already know is theirs.', 'labmates' ) . "\n\n";
	foreach ( labmates_personal_data( $person ) as $item ) {
		$text .= $item['label'] . ': ' . $item['value'] . "\n";
	}
	// The heading says "holds"; the file is the People list and no more.
	return $text . "\n" . __( 'This file covers this site\'s People list only.  The site may also hold an older Team Members entry for them, which can include details that were not brought across, such as a phone number; other pages that mention them; and backups.', 'labmates' ) . "\n";
}

/**
 * The people stored with an address: exactly it, trimmed, in any case.
 * Everyone still stored, the bin included; never the unfinished.
 *
 * @param string $email An address.
 * @return int[]
 */
function labmates_people_with_email( $email ) {
	$email = strtolower( trim( (string) $email ) );
	$ids   = '' === $email ? array() : get_posts(
		array(
			'post_type'      => 'labmates_person',
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ),
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_key'       => 'labmates_email', // phpcs:ignore WordPress.DB.SlowDBQuery -- on a request from WordPress's tools only.
		)
	);
	return array_values( array_filter( $ids, static fn( $id ) => strtolower( trim( (string) get_post_meta( $id, 'labmates_email', true ) ) ) === $email ) );
}

/**
 * WordPress's exporter: the record of exactly one person with the address,
 * or one line to the person who asked, never an empty report.
 *
 * @param string $email The address asked about.
 * @return array
 */
function labmates_export_personal_data( $email ) {
	$ids  = labmates_people_with_email( $email );
	$data = array(
		array(
			'name'  => __( 'Note', 'labmates' ),
			'value' => $ids ? __( 'More than one person is listed here with this address, so nothing is included.  Ask the site\'s owners to check by name.', 'labmates' ) : __( 'People can be listed on this site without an email address, so this does not show whether you are listed.  Ask the site\'s owners to check by name.', 'labmates' ),
		),
	);
	if ( 1 === count( $ids ) ) {
		$data = array_map(
			static fn( $item ) => array(
				'name'  => $item['label'],
				'value' => $item['value'],
			),
			labmates_personal_data( get_post( $ids[0] ) )
		);
	}
	return array(
		'data' => array(
			array(
				'group_id'    => 'labmates',
				'group_label' => __( 'People page', 'labmates' ),
				'item_id'     => 'labmates-' . ( 1 === count( $ids ) ? $ids[0] : 'note' ),
				'data'        => $data,
			),
		),
		'done' => true,
	);
}

/**
 * WordPress's eraser: exactly one person with the address is deleted for
 * good through their own route, as the dialog does it, and the messages
 * tell the administrator what remains.  Two or more: nobody.
 *
 * @param string $email The address asked about.
 * @return array
 */
function labmates_erase_personal_data( $email ) {
	$ids    = labmates_people_with_email( $email );
	$answer = array(
		'items_removed'  => false,
		'items_retained' => count( $ids ) > 1,
		'messages'       => array( __( 'No person is listed here with this address.  People listed without one are found by name, under People.', 'labmates' ) ),
		'done'           => true,
	);
	if ( count( $ids ) > 1 ) {
		/* translators: %d: how many people. */
		$answer['messages'] = array( sprintf( __( '%d people are listed here with this address, so nobody was deleted.  Find them by name, under People, and delete the right one there.', 'labmates' ), count( $ids ) ) );
	} elseif ( $ids ) {
		$name    = get_the_title( $ids[0] );
		$request = new WP_REST_Request( 'DELETE', '/wp/v2/labmates_person/' . $ids[0] );
		$request->set_param( 'force', true );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			$answer['items_retained'] = true;
			/* translators: 1: a person's name; 2: why. */
			$answer['messages'] = array( sprintf( __( '%1$s could not be deleted: %2$s', 'labmates' ), $name, $response->as_error()->get_error_message() ) );
			return $answer;
		}
		$data     = $response->get_data();
		$fate     = $data['labmates_photo_fate'];
		$team     = $data['labmates_team_members'];
		$messages = array( sprintf( /* translators: %s: a person's name. */ __( '%s was deleted for good.', 'labmates' ), $name ) );
		if ( 'in_use' === $fate['outcome'] ) {
			/* translators: %s: where, as "“Open day”". */
			$messages[] = sprintf( __( 'Their photo is still used on %s, so it was kept.', 'labmates' ), labmates_places_text( $fate['used_by'], $fate['others'] ) );
		} elseif ( 'not_own' === $fate['outcome'] ) {
			$messages[] = __( 'Their photo was already in the media library before they were added, so it was kept.', 'labmates' );
		}
		foreach ( $fate['spares']['kept'] as $kept ) {
			/* translators: %s: where, as "“Open day”". */
			$messages[] = sprintf( __( 'Another picture of theirs is still used on %s, so it was kept.', 'labmates' ), labmates_places_text( $kept['used_by'], $kept['others'] ) );
		}
		if ( $team['still'] ) {
			$where = labmates_places_text( $team['used_by'], $team['others'] );
			/* translators: %s: pages, as "“About us”". */
			$messages[] = __( 'They are also still in Team Members.  Remove them there too, or they may still be shown.', 'labmates' ) . ( $where ? '  ' . sprintf( __( 'They are still shown on %s.', 'labmates' ), $where ) : '' );
		}
		$answer = array_merge( $answer, array( 'items_removed' => true ), compact( 'messages' ) );
	}
	return $answer;
}

/**
 * On WordPress's two Tools screens, a line for the administrator.
 */
function labmates_tools_notice() {
	if ( ! in_array( get_current_screen()->id ?? '', array( 'export-personal-data', 'erase-personal-data' ), true ) ) {
		return;
	}
	/* translators: %s: a link to People. */
	$line  = sprintf( esc_html__( 'People listed by Labmates often have no email address stored.  To find someone by name, use %s.', 'labmates' ), '<a href="' . esc_url( admin_url( 'edit.php?post_type=labmates_person' ) ) . '">' . esc_html__( 'People', 'labmates' ) . '</a>' );
	$line .= '  ' . esc_html__( 'Before you send or erase, check that this address belongs to that one person.  An editor typed it; nobody has confirmed it.', 'labmates' );
	echo '<div class="notice notice-info"><p>' . wp_kses( $line, array( 'a' => array( 'href' => true ) ) ) . '</p></div>';
}

/**
 * The suggested text for the site's privacy policy.
 *
 * @return string
 */
function labmates_privacy_text() {
	$said = array(
		__( 'Our People page is made with the Labmates plugin.  For each person listed it stores what this site\'s editors enter: their name, role, section, a sentence or two about them, pronouns, links, an email address (shown on the page only if an editor switches that on), the years they joined and left, where a former member is now, a biography, and a photograph.  It is entered by the site\'s editors and is not collected from visitors.', 'labmates' ),
		__( 'Nobody is shown until an editor records that they agreed to be listed, how (in person, by email or in writing), when, and which editor recorded it, and the same for their photograph.  Someone this site already listed before the plugin was added may instead carry a record saying so, which is not a record that they agreed.  A page that already carried a roster from another site when the plugin arrived is shown as it was until an editor acts.  These records are never shown on the site.', 'labmates' ),
		__( 'When a photograph is uploaded for a person, it is cleaned.  Notes stored inside the file are removed, including where it was taken and any photographer\'s credit.  This is done for JPEG files only, and a picture that was already in the media library is not changed.', 'labmates' ),
		__( 'To be removed, ask the site\'s owners; the People page links to where to ask.  Removal takes a person off every page at once.  Their details are kept for 30 days so that this can be undone; deleting for good removes them at once.  Deleting them for good also deletes a photograph uploaded for them, unless it is used elsewhere on the site or an editor keeps it.  Backups kept by the site\'s host are not reached.', 'labmates' ),
		__( 'The plugin sends nothing to any other site and loads nothing from one.', 'labmates' ),
	);
	return '<p>' . implode( '</p><p>', array_map( 'wp_kses_post', $said ) ) . '</p>';
}

/**
 * Hooks the field, WordPress's tools, the notice and the policy text.
 */
function labmates_watch_personal_data() {
	add_action(
		'rest_api_init',
		static fn() => register_rest_field(
			'labmates_person',
			'labmates_held', // The personal-data download; the name is the REST field's.
			array(
				// Computed only on a single read: the controller leaves it out of lists and saves.
				'get_callback' => static fn( $data ) => current_user_can( 'edit_post', (int) $data['id'] ) ? array(
					'file' => ( sanitize_title( get_the_title( (int) $data['id'] ) ) ?: 'person' ) . '-' . gmdate( 'Y-m-d' ) . '.txt', // phpcs:ignore Universal.Operators.DisallowShortTernary
					'text' => labmates_personal_data_text( get_post( (int) $data['id'] ) ),
				) : null,
				'schema'       => array(
					'description' => __( 'Everything held about the person, as a plain text file.  On a single read only.', 'labmates' ),
					'type'        => 'object',
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		)
	);
	add_filter(
		'wp_privacy_personal_data_exporters',
		static fn( $all ) => $all + array(
			'labmates' => array(
				'exporter_friendly_name' => __( 'People (Labmates)', 'labmates' ),
				'callback'               => 'labmates_export_personal_data',
			),
		)
	);
	add_filter(
		'wp_privacy_personal_data_erasers',
		static fn( $all ) => $all + array(
			'labmates' => array(
				'eraser_friendly_name' => __( 'People (Labmates)', 'labmates' ),
				'callback'             => 'labmates_erase_personal_data',
			),
		)
	);
	add_action( 'admin_notices', 'labmates_tools_notice' );
	add_action( 'admin_init', static fn() => wp_add_privacy_policy_content( 'Labmates', labmates_privacy_text() ) );
}
