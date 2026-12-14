<?php
/**
 * The person, the section, and what is stored about each (SPEC §3).
 *
 * Registers, from labmates.php on init: the post type labmates_person
 * (one person), the taxonomy labmates_section (their section; one each),
 * every labmates_* meta key on a person and its cleaner, and the section
 * meta labmates_order and labmates_layout.  Seeds the five default
 * sections once (init, later).  Also who may manage people
 * (labmates_manage_capability()).
 *
 * Options it owns: labmates_sections_seeded.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The capability that lets a user manage people and sections.
 *
 * Mapped onto an existing capability rather than added to roles, so nothing
 * is written to the roles table and nothing is left behind (SPEC §6.9).
 *
 * @return string
 */
function labmates_manage_capability() {
	/**
	 * Filters the capability needed to manage people and sections.
	 *
	 * @param string $capability Default: whoever may edit other people's pages.
	 */
	return (string) apply_filters( 'labmates_manage_capability', 'edit_others_pages' );
}

/**
 * The kinds a link may be, with the label a visitor sees.
 *
 * @return array<string,string>
 */
function labmates_link_kinds() {
	return array(
		'website'        => __( 'Website', 'labmates' ),
		'orcid'          => __( 'ORCID', 'labmates' ),
		'google-scholar' => __( 'Google Scholar', 'labmates' ),
		'github'         => __( 'GitHub', 'labmates' ),
		'gitlab'         => __( 'GitLab', 'labmates' ),
		'linkedin'       => __( 'LinkedIn', 'labmates' ),
		'researchgate'   => __( 'ResearchGate', 'labmates' ),
		'bluesky'        => __( 'Bluesky', 'labmates' ),
		'mastodon'       => __( 'Mastodon', 'labmates' ),
	);
}

/**
 * The words the dashboard uses for people: never "post" (design/editing.md §9).
 *
 * @return array<string,string>
 */
function labmates_person_labels() {
	return array(
		'name'                     => __( 'People', 'labmates' ),
		'singular_name'            => __( 'Person', 'labmates' ),
		'menu_name'                => __( 'People', 'labmates' ),
		'all_items'                => __( 'People', 'labmates' ),
		'add_new'                  => __( 'Add person', 'labmates' ),
		'add_new_item'             => __( 'Add person', 'labmates' ),
		'edit_item'                => __( 'Edit person', 'labmates' ),
		'new_item'                 => __( 'New person', 'labmates' ),
		'view_item'                => __( 'See their page', 'labmates' ),
		'search_items'             => __( 'Search people', 'labmates' ),
		'not_found'                => __( 'Nobody found.', 'labmates' ),
		'not_found_in_trash'       => __( 'Nobody in the bin.', 'labmates' ),
		'item_published'           => __( 'Saved.', 'labmates' ),
		'item_updated'             => __( 'Saved.', 'labmates' ),
		'item_reverted_to_draft'   => __( 'Hidden.', 'labmates' ),
		'item_scheduled'           => __( 'Saved.', 'labmates' ),
		'item_published_privately' => __( 'Saved.', 'labmates' ),
		'item_link'                => __( 'Their page', 'labmates' ),
	);
}

/**
 * Registers the person post type, the section taxonomy and their fields.
 */
function labmates_register_model() {
	$cap = labmates_manage_capability();

	register_post_type(
		'labmates_person',
		array(
			'labels'                => labmates_person_labels(),
			// Not public: nobody is in search, feeds or menus.  Queryable, so a
			// person can have a page of their own; every door that opens is
			// closed again for anyone without one (own-page.php).
			'public'                => false,
			'show_ui'               => true,
			'show_in_menu'          => true,
			'show_in_rest'          => true,
			'rest_controller_class' => 'Labmates_People_Controller',
			'exclude_from_search'   => true,
			'publicly_queryable'    => true,
			'query_var'             => 'labmates_person',
			'rewrite'               => array(
				'slug'       => labmates_page_base(),
				'with_front' => false,
				'feeds'      => false,
				'pages'      => false,
			),
			'menu_icon'             => labmates_menu_icon(),
			'supports'              => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'custom-fields' ),
			'map_meta_cap'          => true,
			'capabilities'          => array_fill_keys(
				array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts' ),
				$cap
			),
		)
	);

	register_taxonomy(
		'labmates_section',
		'labmates_person',
		array(
			'labels'                => array(
				'name'          => __( 'Sections', 'labmates' ),
				'singular_name' => __( 'Section', 'labmates' ),
			),
			'public'                => false,
			'show_ui'               => true,
			'show_in_rest'          => true,
			'rest_controller_class' => 'Labmates_Sections_Controller',
			'show_admin_column'     => true,
			'query_var'             => false,
			'rewrite'               => false,
			'capabilities'          => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), $cap ),
		)
	);

	register_term_meta(
		'labmates_section',
		'labmates_order',
		array(
			'type'              => 'integer',
			'single'            => true,
			'default'           => 0,
			'sanitize_callback' => 'absint',
			'auth_callback'     => static fn( $allowed, $key, $term_id ) => current_user_can( 'edit_term', $term_id ),
			'show_in_rest'      => true,
		)
	);

	register_term_meta(
		'labmates_section',
		'labmates_layout',
		array(
			'type'              => 'string',
			'single'            => true,
			'default'           => 'auto',
			'sanitize_callback' => static fn( $layout ) => in_array( $layout, labmates_layouts(), true ) ? $layout : 'auto',
			'auth_callback'     => static fn( $allowed, $key, $term_id ) => current_user_can( 'edit_term', $term_id ),
			'show_in_rest'      => array(
				'schema' => array(
					'type' => 'string',
					'enum' => labmates_layouts(),
				),
			),
		)
	);

	foreach ( labmates_person_fields() as $key => $field ) {
		register_post_meta(
			'labmates_person',
			$key,
			array(
				'type'              => $field['schema']['type'],
				'single'            => true,
				'default'           => $field['schema']['default'],
				'sanitize_callback' => $field['sanitize'],
				'auth_callback'     => $field['auth'] ?? 'labmates_can_edit_person_meta',
				'show_in_rest'      => array( 'schema' => $field['schema'] ),
			)
		);
	}

	labmates_register_photo_meta();
	labmates_register_unfinished_meta();

	// Portrait, 4 by 5; square and circle are cut from it by the stylesheet.
	add_image_size( 'labmates-photo', 640, 800, true );
}

/**
 * Every stored field of a person, with its schema and its cleaner.
 *
 * @return array<string,array>
 */
function labmates_person_fields() {
	$text   = array(
		'schema'   => array(
			'type'    => 'string',
			'default' => '',
		),
		'sanitize' => 'sanitize_text_field',
	);
	$url    = array(
		'schema'   => array(
			'type'    => 'string',
			'default' => '',
		),
		'sanitize' => 'labmates_sanitize_url',
	);
	$flag   = array(
		'schema'   => array(
			'type'    => 'boolean',
			'default' => false,
		),
		'sanitize' => 'rest_sanitize_boolean',
	);
	$year   = array(
		'schema'   => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'sanitize' => 'labmates_sanitize_year',
	);
	$number = array(
		'schema'   => array(
			'type'    => 'integer',
			'default' => 0,
		),
		'sanitize' => 'absint',
	);
	$server = array( 'auth' => '__return_false' );

	return array(
		'labmates_role'             => $text,
		'labmates_pronouns'         => $text,
		'labmates_email'            => array(
			'schema'   => $text['schema'],
			'sanitize' => 'sanitize_email',
		),
		'labmates_show_email'       => $flag,
		'labmates_year_joined'      => $year,
		'labmates_status'           => array(
			'schema'   => array(
				'type'    => 'string',
				'enum'    => array( 'current', 'alumni' ),
				'default' => 'current',
			),
			'sanitize' => static fn( $v ) => 'alumni' === $v ? 'alumni' : 'current',
		),
		'labmates_year_left'        => $year,
		'labmates_now_at'           => $text,
		'labmates_now_at_url'       => $url,
		'labmates_own_page'         => $flag,
		'labmates_links'            => array(
			'schema'   => array(
				'type'    => 'array',
				'default' => array(),
				'items'   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'kind' => array(
							'type' => 'string',
							'enum' => array_keys( labmates_link_kinds() ),
						),
						'url'  => array( 'type' => 'string' ),
					),
				),
			),
			'sanitize' => 'labmates_sanitize_links',
		),
		'labmates_papers'           => array(
			'schema'   => array(
				'type'     => 'array',
				'default'  => array(),
				'maxItems' => 20,
				'items'    => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'author', 'name' ),
					'properties'           => array(
						'author' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'name'   => array(
							'type'      => 'string',
							'maxLength' => 200,
						),
					),
				),
			),
			'sanitize' => 'labmates_sanitize_papers',
		),
		// SPEC §9.  Written only through the person's labmates_agreement field
		// (editing.php), which stamps when and who, or, as "carried", by
		// labmates_record_already_listed() (agreement.php); never through meta.
		'labmates_listed_ok'        => array_merge( $flag, $server ),
		'labmates_listed_ok_how'    => labmates_how_field( labmates_agreement_ways() ),
		'labmates_listed_ok_date'   => array_merge( $text, $server ),
		'labmates_listed_ok_by'     => array_merge( $number, $server ),
		// What an "already listed" record was earned from: a source, and
		// "team:place" there (labmates_record_already_listed()).
		'labmates_listed_ok_source' => array_merge( $text, $server ),
		'labmates_listed_ok_entry'  => array_merge( $text, $server ),
		// Where someone brought in from Team Members ("tm") came from, shown or
		// hidden: "team:place:hash", the hash as labmates_import_hash()
		// (import.php).
		'labmates_tm_from'          => array_merge( $text, $server ),
		// The photo agreed to, by its attachment ID: a new photo asks again.
		'labmates_photo_ok'         => array_merge( $number, $server ),
		'labmates_photo_ok_how'     => labmates_how_field( array() ),
		'labmates_photo_ok_date'    => array_merge( $text, $server ),
		'labmates_photo_ok_by'      => array_merge( $number, $server ),
	);
}

/**
 * A record's "how": one of the given ways, or "carried"; written by the
 * server only.
 *
 * @param string[] $ways The ways an editor can choose.
 * @return array
 */
function labmates_how_field( $ways ) {
	$ways = array_merge( $ways, array( 'carried' ) );
	return array(
		'schema'   => array(
			'type'    => 'string',
			'enum'    => array_merge( array( '' ), $ways ),
			'default' => '',
		),
		'sanitize' => static fn( $v ) => in_array( $v, $ways, true ) ? $v : '',
		'auth'     => '__return_false',
	);
}

/**
 * Meta auth: the same rule as editing the person.
 *
 * @param bool   $allowed Unused.
 * @param string $key     Unused.
 * @param int    $post_id The person.
 * @return bool
 */
function labmates_can_edit_person_meta( $allowed, $key, $post_id ) {
	return current_user_can( 'edit_post', (int) $post_id );
}

/**
 * Only http and https survive (SPEC §6.7).
 *
 * @param mixed $url Anything.
 * @return string
 */
function labmates_sanitize_url( $url ) {
	return is_string( $url ) ? esc_url_raw( trim( $url ), array( 'http', 'https' ) ) : '';
}

/**
 * A plausible year, or 0 for none.
 *
 * @param mixed $year Anything.
 * @return int
 */
function labmates_sanitize_year( $year ) {
	$year = absint( $year );
	return ( $year >= 1900 && $year <= 2200 ) ? $year : 0;
}

/**
 * Cleans a list of links; a bare ORCID iD becomes its address once checked.
 *
 * @param mixed $links Anything.
 * @return array<int,array{kind:string,url:string}>
 */
function labmates_sanitize_links( $links ) {
	$clean = array();
	foreach ( is_array( $links ) ? $links : array() as $link ) {
		if ( ! is_array( $link ) || ! isset( $link['url'] ) || ! is_string( $link['url'] ) ) {
			continue;
		}
		$orcid = labmates_orcid( $link['url'] );
		$url   = $orcid ? 'https://orcid.org/' . $orcid : labmates_sanitize_url( $link['url'] );
		// Shaped like an ORCID iD but failing its check digit: a typo, not a link.
		if ( '' === $url || ( ! $orcid && preg_match( '~^(?:https?://(?:www\.)?orcid\.org/)?\d{4}-\d{4}-~i', trim( $link['url'] ) ) ) ) {
			continue;
		}
		$kind    = isset( $link['kind'] ) && is_string( $link['kind'] ) && isset( labmates_link_kinds()[ $link['kind'] ] ) ? $link['kind'] : labmates_link_kind_of( $url );
		$clean[] = array(
			'kind' => $kind,
			'url'  => $url,
		);
	}
	return $clean;
}

/**
 * Recognises a link's kind from its host.
 *
 * @param string $url A clean URL.
 * @return string
 */
function labmates_link_kind_of( $url ) {
	$host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$hosts = array(
		'orcid.org'            => 'orcid',
		'scholar.google.com'   => 'google-scholar',
		'github.com'           => 'github',
		'gitlab.com'           => 'gitlab',
		'linkedin.com'         => 'linkedin',
		'www.linkedin.com'     => 'linkedin',
		'researchgate.net'     => 'researchgate',
		'www.researchgate.net' => 'researchgate',
		'bsky.app'             => 'bluesky',
	);
	return $hosts[ $host ] ?? 'website';
}

/**
 * Returns the ORCID iD in a bare iD or orcid.org address, if its check digit holds.
 *
 * @param string $value A bare iD or an address.
 * @return string Empty when it is not an ORCID iD.
 */
function labmates_orcid( $value ) {
	if ( ! preg_match( '~^(?:https?://(?:www\.)?orcid\.org/)?(\d{4}-\d{4}-\d{4}-\d{3}[\dX])/?$~i', trim( $value ), $m ) ) {
		return '';
	}
	$id     = strtoupper( $m[1] );
	$digits = str_replace( '-', '', $id );
	$total  = 0;
	for ( $i = 0; $i < 15; $i++ ) {
		$total = ( $total + (int) $digits[ $i ] ) * 2;
	}
	$check = ( 12 - $total % 11 ) % 11;
	return ( 10 === $check ? 'X' : (string) $check ) === $digits[15] ? $id : '';
}

/**
 * Cleans the join to teachPress: author numbers and the names as picked.
 *
 * @param mixed $papers Anything.
 * @return array<int,array{author:int,name:string}>
 */
function labmates_sanitize_papers( $papers ) {
	$clean = array();
	foreach ( is_array( $papers ) ? $papers : array() as $paper ) {
		$author = is_array( $paper ) ? ( $paper['author'] ?? 0 ) : 0;
		// A whole number and nothing else: "3; DROP" is not 3.
		$author = is_int( $author ) || ( is_string( $author ) && ctype_digit( $author ) ) ? (int) $author : 0;
		if ( $author > 0 && count( $clean ) < 20 ) {
			$clean[] = array(
				'author' => $author,
				'name'   => mb_substr( sanitize_text_field( (string) ( $paper['name'] ?? '' ) ), 0, 200 ),
			);
		}
	}
	return $clean;
}

/**
 * The options this file keeps, for the uninstall to remove: that the
 * default sections were made.
 *
 * @return string[]
 */
function labmates_model_options() {
	return array( 'labmates_sections_seeded' );
}

/**
 * Creates the five default sections, once per site.
 */
function labmates_seed_sections() {
	if ( get_option( 'labmates_sections_seeded' ) ) {
		return;
	}
	$names = array(
		__( 'Principal Investigator', 'labmates' ),
		__( 'Postdoctoral Researchers', 'labmates' ),
		__( 'Graduate Students', 'labmates' ),
		__( 'Undergraduates', 'labmates' ),
		__( 'Staff', 'labmates' ),
	);
	foreach ( $names as $order => $name ) {
		$term = term_exists( $name, 'labmates_section' );
		$term = $term ? $term : wp_insert_term( $name, 'labmates_section' );
		if ( is_array( $term ) ) {
			update_term_meta( (int) $term['term_id'], 'labmates_order', $order );
		}
	}
	update_option( 'labmates_sections_seeded', 1, false );
}

/**
 * The People menu's icon: a person's card, with a head, a name and two lines.
 *
 * Drawn in outline on a 20-pixel grid, with 1.5-pixel lines like WordPress's
 * own menu icons, so it sits with them.  WordPress recolours a menu icon to match
 * the admin colour scheme only when it is given as a base64 data URI, which
 * is the one reason the readable SVG below is encoded.
 *
 * @return string A data URI for register_post_type()'s menu_icon.
 */
function labmates_menu_icon() {
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20">'
		. '<path fill="#000000" fill-rule="evenodd" d="M3 3H17A2 2 0 0 1 19 5V15A2 2 0 0 1 17 17H3A2 2 0 0 1 1 15V5A2 2 0 0 1 3 3ZM3.5 4.5A1 1 0 0 0 2.5 5.5V14.5A1 1 0 0 0 3.5 15.5H16.5A1 1 0 0 0 17.5 14.5V5.5A1 1 0 0 0 16.5 4.5ZM6.5 6A1.75 1.75 0 1 1 6.5 9.5A1.75 1.75 0 1 1 6.5 6ZM4 14V13C4 11.6 5 10.5 6.5 10.5S9 11.6 9 13V14ZM11 6.5H16V8H11ZM11 10H15V11H11ZM11 12H14V13H11Z"/>'
		. '</svg>';

	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress's documented format for a menu icon; the SVG is the literal above.
	return 'data:image/svg+xml;base64,' . base64_encode( $svg );
}
