<?php
/**
 * A person's own page (design/own-page.md §1–§3): who has one, its address,
 * every door WordPress opens to it, and what a visitor sees there.
 *
 * Who has a page is worked out from the records each time
 * (labmates_has_page()); the switch is the only thing stored.
 *
 * Hooks: init (rewrite rules flushed when they change; the page's block
 * template), request, posts_results (people without a page are dropped
 * from front-end queries), the_content (the page's body), the sitemap's
 * filters, comments and pings, adjacent posts, the featured image, the
 * stylesheet and a few theme filters.  Also the plugin's activation.
 *
 * Options it owns: labmates_rewrite (the version and address the rewrite
 * rules were last flushed for).  Meta: labmates_own_page, the switch,
 * registered in model.php.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a person has a page a visitor can reach: the switch is on, they
 * are shown (SPEC §6.20), and the record is an agreement, not one carried
 * over by an import (design §1).  Asked by the page, the roster's link, the
 * sitemap and every other door; nothing else decides.
 *
 * @param int|WP_Post $person The person.
 * @return bool
 */
function labmates_has_page( $person ) {
	$person = get_post( $person );
	return $person && labmates_may_show( $person ) && 'agreed' === labmates_listing_basis( $person )
		&& (bool) get_post_meta( $person->ID, 'labmates_own_page', true );
}

/**
 * The first word of a page's address: /people/{name}/.
 *
 * @return string
 */
function labmates_page_base() {
	/**
	 * Filters the first word of the address of a person's own page.
	 *
	 * @param string $base Default: "people", translated.
	 */
	$base = sanitize_title( (string) apply_filters( 'labmates_page_base', _x( 'people', 'the first word of the address of a person\'s own page', 'labmates' ) ) );
	return '' === $base ? 'people' : $base;
}

/**
 * The options this file keeps, for the uninstall to remove: the version and
 * first word the address rules were last written for.
 *
 * @return string[]
 */
function labmates_own_page_options() {
	return array( 'labmates_rewrite' );
}

/**
 * Rewrite rules are flushed when the plugin is turned on, and when its
 * version or the address's first word has changed; never on every load.
 */
function labmates_flush_if_changed() {
	$version = LABMATES_VERSION . '|' . labmates_page_base();
	if ( get_option( 'labmates_rewrite' ) !== $version ) {
		flush_rewrite_rules( false );
		update_option( 'labmates_rewrite', $version, true );
	}
}

/**
 * On activation, the rules are written at once, and the sweep of anyone
 * left unfinished is booked again (switching off cleared it).
 */
function labmates_activate() {
	labmates_register_model();
	labmates_book_sweep( time() );
	labmates_take_first_run_snapshot();
	delete_option( 'labmates_rewrite' );
	labmates_flush_if_changed();
}

/**
 * A child page of a page whose address is the same first word
 * (/people/alumni/) would be taken by our rule.  Where such a page exists
 * it wins, and is served as the page it is.
 *
 * @param array $vars Query variables from the request.
 * @return array
 */
function labmates_child_page_wins( $vars ) {
	if ( isset( $vars['labmates_person'] ) && is_string( $vars['labmates_person'] ) ) {
		$path = labmates_page_base() . '/' . $vars['labmates_person'];
		$page = get_page_by_path( $path );
		if ( $page && 'publish' === $page->post_status ) {
			unset( $vars['labmates_person'], $vars['post_type'], $vars['name'] );
			$vars['pagename'] = $path;
		}
	}
	return $vars;
}

/**
 * Whether a front-end query may hand back this person.  Only a query for
 * that one person, and only if they have a page; or WordPress's own preview
 * for whoever may edit them.  A search never may, page or no page (design
 * §2).  Nor may any list or feed, even of people who all have pages: a list
 * of people is the roster's job, and a feed would print the editor who saved
 * each one as its author.  The sitemap's own query is the one list let
 * through, flagged by labmates_sitemap_args() with the labmates_sitemap
 * query variable; a visitor cannot set that flag from an address, since it
 * is not a public query variable.
 *
 * @param WP_Post  $person The person.
 * @param WP_Query $query  The query that found them.
 * @return bool
 */
function labmates_person_open( $person, $query ) {
	if ( $query->is_search() || $query->is_feed() || ! ( $query->is_singular() || $query->get( 'labmates_sitemap' ) ) ) {
		return false;
	}
	return labmates_has_page( $person ) || ( $query->is_preview() && $query->is_singular() && current_user_can( 'edit_post', $person->ID ) );
}

/**
 * Every door WordPress opens to a publicly queryable type goes by post
 * status alone: the address, ?p= and ?labmates_person=, ?post_type= lists,
 * feeds and comment feeds, archives, search, the embed view, the sitemap's
 * own query, and any secondary front-end query (a Query Loop block).  So the
 * rule is applied once, to what front-end queries return, as
 * labmates_drop_blocked_photos() does for pictures.  A singular query left
 * with nothing is WordPress's own 404.  Our own queries (get_posts) suppress
 * filters and are not touched; the dashboard, REST (closed by the
 * controller), cron and the command line are not visitors.
 *
 * @param WP_Post[] $posts What the query found.
 * @param WP_Query  $query The query.
 * @return WP_Post[]
 */
function labmates_drop_people_without_page( $posts, $query ) {
	if ( is_admin() || wp_is_serving_rest_request() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return $posts;
	}
	return array_values( array_filter( (array) $posts, static fn( $post ) => 'labmates_person' !== $post->post_type || labmates_person_open( $post, $query ) ) );
}

/**
 * The page that holds the roster a person is on, for "Everyone at …": the
 * oldest of labmates_rosters_of().  None, and there is no link.
 *
 * @param WP_Post $person The person.
 * @return array{0:int,1:array} The page and that block's attributes, or [0, []].
 */
function labmates_home_of( $person ) {
	$rosters = labmates_rosters_of( $person, true );
	return $rosters ? array( array_key_first( $rosters ), reset( $rosters ) ) : array( 0, array() );
}

/**
 * Each published page with a roster block that draws a person (by its
 * people, its sections, and whether it shows alumni), oldest first, with
 * that block's attributes.  Whether they may be shown at all is asked
 * elsewhere.
 *
 * @param WP_Post $person The person.
 * @param bool    $first  Stop at the first.
 * @return array<int,array> Page => the first such block's attributes.
 */
function labmates_rosters_of( $person, $first = false ) {
	$section = labmates_section_of( $person );
	$alumni  = 'alumni' === get_post_meta( $person->ID, 'labmates_status', true );
	$found   = array();
	$pages   = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			's'              => '<!-- wp:labmates/roster',
			'sentence'       => true,
		)
	);
	foreach ( $pages as $page ) {
		$blocks = parse_blocks( $page->post_content );
		while ( $blocks && ! isset( $found[ $page->ID ] ) ) {
			$block  = array_shift( $blocks );
			$blocks = array_merge( $blocks, $block['innerBlocks'] );
			if ( 'labmates/roster' !== $block['blockName'] ) {
				continue;
			}
			$options = labmates_roster_options( $block['attrs'] );
			$shows   = $options['people']
				? in_array( $person->ID, $options['people'], true )
				: ( ! $options['sections'] || ( $section && in_array( $section->term_id, $options['sections'], true ) ) ) && ! ( $alumni && 'none' === $options['alumni'] );
			if ( $shows ) {
				$found[ $page->ID ] = $block['attrs'];
				if ( $first ) {
					return $found;
				}
			}
		}
	}
	return $found;
}

/**
 * Where the papers go on a person's page (design §4).  papers.php fills it
 * from teachPress, through the filter below; with teachPress not ready it
 * stays empty.
 *
 * @param WP_Post $person The person.
 * @return string Markup, escaped.
 */
function labmates_page_papers( $person ) {
	/**
	 * Filters the papers on a person's own page.  Empty by default;
	 * labmates_papers_on_page() adds them.
	 *
	 * @param string  $html   Escaped markup.
	 * @param WP_Post $person The person.
	 */
	return (string) apply_filters( 'labmates_page_papers', '', $person );
}

/**
 * Whether this is the body of a person's own page being drawn: the main
 * query's one person, in the loop.
 *
 * @return WP_Post|null The person.
 */
function labmates_page_person() {
	$person = get_post();
	return is_singular( 'labmates_person' ) && in_the_loop() && $person && (int) get_queried_object_id() === $person->ID ? $person : null;
}

/**
 * What a visitor sees under the theme's title (design §3): the roster's
 * Feature drawing without the name, their biography (or, with none written,
 * the blurb from their card), where their papers go, the way back to
 * everyone, and where to ask to be removed.
 *
 * @param string $content The biography, filtered by WordPress.
 * @return string
 */
function labmates_page_content( $content ) {
	$person = labmates_page_person();
	if ( ! $person || doing_filter( 'get_the_excerpt' ) ) {
		return $content;
	}
	$options              = labmates_roster_options( array() );
	$options['showBlurb'] = '' === trim( $person->post_content );
	labmates_used_ids( array() );
	$head                      = '<div class="labmates-people is-layout-feature">' . labmates_draw_person( $person, 'feature', 0, $options ) . '</div>';
	$tail                      = labmates_page_papers( $person );
	list( $home, $attributes ) = labmates_home_of( $person );
	if ( $home ) {
		/* translators: %s: the site's name. */
		$back  = sprintf( __( '← Everyone at %s', 'labmates' ), get_bloginfo( 'name' ) );
		$tail .= '<p class="labmates-page__back"><a href="' . esc_url( get_permalink( $home ) ) . '">' . labmates_text( $back ) . '</a></p>';
		$page  = labmates_removal_page( $attributes );
		if ( $page ) {
			$link = '<a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'ask here', 'labmates' ) . '</a>';
			/* translators: %s: a link whose text is "ask here". */
			$tail .= '<p class="labmates-removal">' . sprintf( esc_html__( 'To be removed from this page, %s.', 'labmates' ), $link ) . '</p>';
		}
	}
	$wrap = static fn( $html ) => '' === $html ? '' : '<div class="wp-block-labmates-roster labmates-page">' . $html . "</div>\n";
	return $wrap( $head ) . $content . $wrap( $tail );
}

/**
 * The template for a person in a block theme: the theme's header and
 * footer, the name as the one top heading, the content; no date, author,
 * comments or featured image.  Registered through WordPress's own API;
 * nothing is written to the theme or the database.  A theme with its own
 * single-labmates_person template keeps it.
 */
function labmates_register_page_template() {
	if ( ! function_exists( 'register_block_template' ) ) {
		return;
	}
	register_block_template(
		'labmates//single-labmates_person',
		array(
			'title'       => __( 'A person\'s own page', 'labmates' ),
			'description' => __( 'Their name, then their photo, role, links and biography.', 'labmates' ),
			'post_types'  => array( 'labmates_person' ),
			'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
				. '<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group">'
				. '<!-- wp:post-title {"level":1} /--><!-- wp:post-content {"layout":{"type":"constrained"}} /-->'
				. '</main><!-- /wp:group -->'
				. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
		)
	);
}

/**
 * A person with a page is in the sitemap; nobody else.
 *
 * @param array  $args      Query arguments.
 * @param string $post_type Post type.
 * @return array
 */
function labmates_sitemap_args( $args, $post_type ) {
	if ( 'labmates_person' === $post_type ) {
		$ids                      = get_posts(
			array(
				'post_type'      => 'labmates_person',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);
		$args['post__in']         = array_merge( array( 0 ), array_values( array_filter( $ids, 'labmates_has_page' ) ) );
		$args['labmates_sitemap'] = true; // Read by labmates_person_open().
	}
	return $args;
}

/**
 * Refuses a REST save that would turn the switch on for someone whose
 * record, once this save is written, is not an agreement (design §1).  A
 * switch already on stays on; whether it answers is labmates_has_page().
 *
 * @param WP_Post|null    $post    The person, or null when creating.
 * @param WP_REST_Request $request The request.
 * @return WP_Error|null
 */
function labmates_own_page_refusal( $post, $request ) {
	$meta = $request['meta'];
	if ( ! is_array( $meta ) || empty( $meta['labmates_own_page'] ) || ( $post && get_post_meta( $post->ID, 'labmates_own_page', true ) ) ) {
		return null;
	}
	$given  = is_array( $request['labmates_agreement'] ) ? $request['labmates_agreement'] : array();
	$agreed = $post && 'agreed' === labmates_listing_basis( $post );
	$how    = (string) ( $given['how'] ?? ( $agreed ? get_post_meta( $post->ID, 'labmates_listed_ok_how', true ) : '' ) );
	$listed = array_key_exists( 'listed', $given ) ? (bool) $given['listed'] : $agreed;
	if ( $listed && in_array( $how, labmates_agreement_ways(), true ) ) {
		return null;
	}
	return new WP_Error( 'labmates_own_page_agreement_required', __( 'They need to have agreed to be listed first.', 'labmates' ), array( 'status' => 400 ) );
}

/**
 * Hooks the address, the doors and the page.
 */
function labmates_watch_own_page() {
	add_action( 'init', 'labmates_flush_if_changed', 30 );
	add_action( 'init', 'labmates_register_page_template' );
	add_filter( 'request', 'labmates_child_page_wins' );
	add_filter( 'posts_results', 'labmates_drop_people_without_page', 10, 2 );
	add_filter( 'the_content', 'labmates_page_content', 20 );
	add_filter( 'wp_sitemaps_post_types', static fn( $types ) => $types + array( 'labmates_person' => get_post_type_object( 'labmates_person' ) ) );
	add_filter( 'wp_sitemaps_posts_query_args', 'labmates_sitemap_args', 10, 2 );
	// A person is not an article: no comments, no pings, whatever is stored.
	$closed = static fn( $open, $id ) => 'labmates_person' === get_post_type( $id ) ? false : $open;
	add_filter( 'comments_open', $closed, 10, 2 );
	add_filter( 'pings_open', $closed, 10, 2 );
	// No previous and next person: they would lead to people with no page.
	$none = static fn( $where, $in_same_term, $excluded, $taxonomy, $post ) => 'labmates_person' === $post->post_type ? $where . ' AND 1 = 0' : $where;
	add_filter( 'get_previous_post_where', $none, 10, 5 );
	add_filter( 'get_next_post_where', $none, 10, 5 );
	// The photo is in our drawing; the theme's featured-image slot stays empty.
	$page = static fn( $id ) => ! is_admin() && 'labmates_person' === get_post_type( $id );
	add_filter( 'post_thumbnail_html', static fn( $html, $id ) => $page( $id ) ? '' : $html, 10, 2 );
	add_filter( 'has_post_thumbnail', static fn( $has, $id ) => $page( $id ) ? false : $has, 10, 2 );
	add_action( 'wp_enqueue_scripts', static fn() => is_singular( 'labmates_person' ) && wp_enqueue_style( 'labmates-roster-style' ) );
	// The one line here written for a theme.  Astra prints "By {author} / {date}"
	// under every title from its own per-type setting, which no WordPress
	// filter or support reaches; on a person's page that is the editor who
	// saved them and the day they were added.  The filter is Astra's own, and
	// does nothing where Astra is not the theme.
	add_filter( 'astra_single_post_meta', static fn( $meta ) => is_singular( 'labmates_person' ) ? '' : $meta );
	// A person has no author.  WordPress fills that field with whoever saved
	// them, and every place that reads it then names the editor: a feed, a
	// theme's byline, the public users list, their own entry there, the
	// numbered author address.  Nothing of ours reads it; who recorded an
	// agreement is in its own stamp.  So it is nobody, on every save by every
	// door.  Managing people needs the same right whether they are "yours" or
	// "someone else's", so nothing about who may edit changes.
	add_filter(
		'wp_insert_post_data',
		static function ( $data ) {
			if ( 'labmates_person' === ( $data['post_type'] ?? '' ) ) {
				$data['post_author'] = 0;
			}
			return $data;
		},
		99
	);
	add_filter( 'is_protected_meta', static fn( $is_protected, $key ) => 'labmates_own_page' === $key ? true : $is_protected, 10, 2 );
}
