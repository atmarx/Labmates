<?php
/**
 * The one drawing of a roster, used by the live page and the plain copy alike
 * (SPEC §4, §10), to the picture in design/.
 *
 * Every value is escaped here, for every role.  Each person and each field
 * carries data attributes (data-labmates-*) saying what it is, so a copy can
 * be read back (read.php); they are the same on the live page.  Editing mode
 * adds a few more for the editor (labmates_editing_data_attributes()).
 * Hooks nothing and owns no options.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Text for the page, from a person, a section, a copy, an import or
 * teachPress: escaped, and its square brackets written as entities, so
 * WordPress's shortcode pass over the page cannot read "[tplist]" in a
 * name as a shortcode and run it.  A reader of the page, or of the copy
 * (read.php), gets the brackets back as typed.
 *
 * @param mixed $text Text.
 * @return string
 */
function labmates_text( $text ) {
	return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), esc_html( (string) $text ) );
}

/**
 * An address typed for a person, for an href: escaped, and its square
 * brackets written as %5B and %5D, which is the same address.  The shortcode
 * pass reads attributes too, and an entity in an address would be read back
 * as a bracket by the copy's reader and the editor alike.
 *
 * @param string $url An address.
 * @return string
 */
function labmates_url( $url ) {
	return str_replace( array( '[', ']' ), array( '%5B', '%5D' ), esc_url( (string) $url, array( 'http', 'https' ) ) );
}

/**
 * Draws the roster's inner markup, ending with where to ask to be removed
 * when the block names a published page for it (SPEC §9).
 *
 * @param array $options    Checked options (labmates_roster_options()).
 * @param array $attributes Block attributes, for the removal page.
 * @return string
 */
function labmates_draw_roster( $options, $attributes = array() ) {
	$html = '';
	foreach ( labmates_roster_groups( $options ) as $group ) {
		$html .= labmates_draw_group( $group, $options );
	}
	$page = labmates_removal_page( $attributes );
	return '' !== $html && $page ? $html . labmates_removal_line( $page ) : $html;
}

/**
 * Where to ask to be removed, on this site.
 *
 * @param int $page The removal page.
 * @return string
 */
function labmates_removal_line( $page ) {
	$link = '<a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'ask here', 'labmates' ) . '</a>';
	/* translators: %s: a link whose text is "ask here". */
	return '<p class="labmates-removal">' . sprintf( esc_html__( 'To be removed from this page, %s.', 'labmates' ), $link ) . "</p>\n";
}

/**
 * The data attributes editing mode adds to a section or a person, so the
 * interface can act on them: its term or post ID, and whether it is empty
 * or hidden.  None outside editing mode.
 *
 * @param array $options Checked options.
 * @param array $data    Name after data-labmates- => value; a false value is
 *                       left out.
 * @return string
 */
function labmates_editing_data_attributes( $options, $data ) {
	$html = '';
	foreach ( empty( $options['editing'] ) ? array() : array_filter( $data, static fn( $v ) => false !== $v ) as $name => $value ) {
		$html .= sprintf( ' data-labmates-%s="%s"', $name, esc_attr( (string) $value ) );
	}
	return $html;
}

/**
 * One section: its heading and its list.  The headless list, when the block
 * names its people, is the list alone.
 *
 * @param array $group   A group from labmates_roster_groups().
 * @param array $options Checked options.
 * @return string
 */
function labmates_draw_group( $group, $options ) {
	$level = $options['headingLevel'];
	if ( null === $group['slug'] ) {
		// No section heading above them, so the names take its level: a page's
		// h1 then h3 names would skip a level.
		return labmates_draw_list( $group, $group['people'], $level, $options );
	}
	$body = '';
	if ( $group['parts'] ) {
		foreach ( $group['parts'] as list( $name, $people ) ) {
			$body .= sprintf( "<h%1\$d class=\"labmates-section__subtitle\">%2\$s</h%1\$d>\n", $level + 1, labmates_text( $name ) )
				. labmates_draw_list( $group, $people, $level + 2, $options );
		}
	} else {
		$body = labmates_draw_list( $group, $group['people'], $level + 1, $options );
	}
	$id   = labmates_unique_id( 'labmates-s-' . ( '' === $group['slug'] ? 'members' : $group['slug'] ), true );
	$data = array(
		'term'          => $group['alumni'] ? false : $group['term'],
		'empty'         => $group['people'] ? false : 1,
		// Alumni drawn as a list show no photos.  How many of them would show
		// one as cards, for the editor's quiet line under the list (SPEC
		// §13.7); a data attribute, so editing mode only, never the page or
		// the copy.
		'alumni-photos' => $group['alumni'] && 'list' === $group['layout'] ? labmates_alumni_photos( $group['people'] ) : false,
	);
	return sprintf(
		"<section class=\"labmates-section%1\$s\" aria-labelledby=\"%2\$s\" data-labmates-group=\"%3\$s\"%7\$s>\n<h%4\$d class=\"labmates-section__title\" id=\"%2\$s\">%5\$s</h%4\$d>\n%6\$s</section>\n",
		$group['alumni'] ? ' labmates-section--alumni' : '',
		esc_attr( $id ),
		esc_attr( $group['slug'] ),
		$level,
		labmates_text( $group['name'] ),
		$body,
		labmates_editing_data_attributes( $options, $data )
	);
}

/**
 * How many of these people a visitor would see with a photo, were they drawn
 * with photos: shown, and a record names their picture (SPEC §6.20).
 *
 * @param WP_Post[] $people People.
 * @return int|false The count, or false for none.
 */
function labmates_alumni_photos( $people ) {
	$count = count( array_filter( $people, static fn( $person ) => labmates_may_show( $person ) && labmates_photo_agreed( $person ) ) );
	return $count ? $count : false;
}

/**
 * A list of people in one layout.
 *
 * @param array     $group   The group they are in.
 * @param WP_Post[] $people  People.
 * @param int       $level   Heading level of their names.
 * @param array     $options Checked options.
 * @return string
 */
function labmates_draw_list( $group, $people, $level, $options ) {
	$items = '';
	foreach ( $people as $person ) {
		$items .= labmates_draw_person( $person, $group['layout'], $level, $options );
	}
	return sprintf( "<ul class=\"labmates-people is-layout-%s\" role=\"list\">\n%s</ul>\n", esc_attr( $group['layout'] ), $items );
}

/**
 * One person, in one layout.  An empty field draws nothing.
 *
 * Feature: photo beside name, pronouns, role, blurb, links.  Cards: the same,
 * stacked.  Compact: photo, name, role.  List: no photo; name, what they
 * were with years, where they are now.  A former member shows "what they
 * were" and "now" in place of the role in every layout.
 *
 * Level 0 draws the person with no name, as a div and not a list item: the
 * head of their own page, under the theme's title (own-page.php).
 *
 * @param WP_Post $person  The person.
 * @param string  $layout  Layout.
 * @param int     $level   Heading level of the name.
 * @param array   $options Checked options.
 * @return string
 */
function labmates_draw_person( $person, $layout, $level, $options ) {
	$editing = ! empty( $options['editing'] );
	if ( ! $editing && ! labmates_may_show( $person ) ) {
		return ''; // The groups have left them out already; this is the last word.
	}
	$id     = $person->ID;
	$meta   = static fn( $key ) => (string) get_post_meta( $id, $key, true );
	$alumni = 'alumni' === $meta( 'labmates_status' );
	$title  = labmates_text( $person->post_title );
	// Never in the plain copy: the copy is what is left when the plugin is
	// gone, and the address of their page goes with the plugin.
	if ( $level && ! $editing && empty( $options['copy'] ) && labmates_has_page( $person ) ) {
		$title = '<a href="' . esc_url( get_permalink( $person ) ) . '">' . $title . '</a>';
	}
	$name  = $level ? sprintf( '<h%1$d class="labmates-person__name" data-labmates-field="name">%2$s</h%1$d>', $level, $title ) : '';
	$years = $options['showYears'] ? array( (int) $meta( 'labmates_year_joined' ), (int) $meta( 'labmates_year_left' ) ) : array( 0, 0 );
	$role  = $alumni
		? implode( "\n", array_filter( array( labmates_draw_was( $meta( 'labmates_role' ), ...$years ), labmates_draw_now( $meta( 'labmates_now_at' ), $meta( 'labmates_now_at_url' ) ) ) ) )
		: labmates_draw_text( 'role', $meta( 'labmates_role' ) );

	if ( 'list' === $layout ) {
		$parts = array( $name, $role );
	} elseif ( 'compact' === $layout ) {
		$parts = array( labmates_draw_photo( $person, $options ), "<div>\n" . $name . "\n" . $role . "\n</div>" );
	} else {
		// Beside the name; on their own page, where the theme's title is the
		// name, under the role instead of floating above it.
		$pronouns = labmates_draw_text( 'pronouns', $meta( 'labmates_pronouns' ), $level ? 'span' : 'p' );
		$head     = $level ? '<div class="labmates-person__head">' . $name . $pronouns . '</div>' : '';
		$parts    = array(
			$head,
			$role,
			$level ? '' : $pronouns,
			$options['showBlurb'] ? labmates_draw_text( 'blurb', $person->post_excerpt ) : '',
			$options['showLinks'] ? labmates_draw_links( (array) get_post_meta( $id, 'labmates_links', true ), $meta( 'labmates_show_email' ) ? $meta( 'labmates_email' ) : '', $person->post_title ) : '',
			// Their latest papers ride inside the drawing, so whoever may be
			// drawn decides who has them (SPEC §6.20).  Not in the plain copy:
			// another plugin's papers change without telling anyone, so a copy
			// would go stale silently (design/own-page.md §4).  Not in editing
			// mode, which links nothing; nor at the head of their own page.
			'feature' === $layout && $level && ! $editing && empty( $options['copy'] ) ? labmates_draw_feature_papers( $person, $level ) : '',
		);
		if ( 'feature' === $layout ) {
			$parts = array( "<div class=\"labmates-person__body\">\n" . implode( "\n", array_filter( $parts ) ) . "\n</div>" );
		}
		array_unshift( $parts, labmates_draw_photo( $person, $options ) );
	}

	$hidden  = 'publish' !== $person->post_status;
	$waiting = ! $hidden && '' === labmates_listing_basis( $person );
	// Last, under the name: the editor's toolbar sits at a person's top corner
	// and would cover a label put there.
	if ( $hidden && $editing ) {
		$parts[] = '<p class="labmates-person__hidden">' . esc_html__( 'Hidden', 'labmates' ) . '</p>';
	} elseif ( $waiting && $editing ) {
		$parts[] = '<p class="labmates-person__waiting">' . esc_html__( 'Waiting for their agreement', 'labmates' ) . '</p>';
	}
	$term   = labmates_section_of( $person );
	$anchor = labmates_unique_id( $person->post_name, false );
	$data   = array(
		'id'      => $id,
		'hidden'  => $hidden ? 1 : false,
		'waiting' => $waiting ? 1 : false,
	);
	return sprintf(
		"<%8\$s class=\"labmates-person\"%1\$s data-labmates-person=\"%2\$s\" data-labmates-section=\"%3\$s\" data-labmates-status=\"%4\$s\" data-labmates-order=\"%5\$d\"%7\$s>\n%6\$s\n</%8\$s>\n",
		'' === $anchor ? '' : ' id="' . esc_attr( $anchor ) . '"',
		esc_attr( $person->post_name ),
		esc_attr( $term ? $term->slug : '' ),
		$alumni ? 'alumni' : 'current',
		(int) $person->menu_order,
		implode( "\n", array_filter( $parts ) ),
		labmates_editing_data_attributes( $options, $data ),
		$level ? 'li' : 'div'
	);
}

/**
 * A plain text field, or nothing.
 *
 * @param string $field Field name.
 * @param string $value Its value.
 * @param string $tag   Element.
 * @return string
 */
function labmates_draw_text( $field, $value, $tag = 'p' ) {
	return '' === (string) $value ? '' : sprintf( '<%1$s class="labmates-person__%2$s" data-labmates-field="%2$s">%3$s</%1$s>', $tag, $field, labmates_text( $value ) );
}

/**
 * A person's photo, or their initials on a tile when there is none.  The
 * plain copy has no tile: with no stylesheet, "DO" printed above "Dmitri
 * Oyelaran-Voss" is noise.  The one difference from the live drawing besides
 * the wrapper.
 *
 * A photo is drawn only if a record names that very picture (SPEC §6.20);
 * otherwise they are drawn as someone with none.  Editing mode draws it
 * anyway, with data-labmates-photo-waiting, for the interface to explain.
 *
 * @param WP_Post $person  The person.
 * @param array   $options Checked options; 'copy' set when drawing the copy.
 * @return string
 */
function labmates_draw_photo( $person, $options = array() ) {
	$agreed  = labmates_photo_agreed( $person );
	$photo   = empty( $options['editing'] ) ? $agreed : (int) get_post_thumbnail_id( $person );
	$waiting = $photo && ! $agreed ? array( 'data-labmates-photo-waiting' => '1' ) : array();
	$image   = '';
	if ( $photo ) {
		$alt = (string) get_post_meta( $photo, '_wp_attachment_image_alt', true );
		/* translators: %s: a person's name. */
		$alt = '' !== $alt ? $alt : sprintf( __( 'Photo of %s', 'labmates' ), $person->post_title );
		// The shortcode pass reads attributes too.  esc_attr() leaves an
		// entity as it is, and a reader decodes it.
		$alt = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $alt );
		// Marked at a modest size, so a copy shown with none of our styles is a
		// list of people and not a column of posters (SPEC §10).  The file, and
		// srcset, stay large for sharp screens; our stylesheet sizes the image.
		$src   = wp_get_attachment_image_src( $photo, 'labmates-photo' );
		$wide  = $src ? min( 240, (int) $src[1] ) : 0;
		$image = wp_get_attachment_image(
			$photo,
			'labmates-photo',
			false,
			$waiting + array(
				'width'               => $wide,
				'height'              => $src && $src[1] ? (int) round( $wide * $src[2] / $src[1] ) : 0,
				'class'               => 'labmates-person__photo',
				'alt'                 => $alt,
				// Fixed, so the copy is the same however and wherever it is drawn.
				'loading'             => 'lazy',
				'decoding'            => 'async',
				'data-labmates-field' => 'photo',
				'data-labmates-photo' => (string) $photo,
			)
		);
	}
	if ( '' !== $image || ! empty( $options['copy'] ) ) {
		return $image;
	}
	return '<span class="labmates-person__photo labmates-person__photo--monogram" aria-hidden="true">' . labmates_text( labmates_initials( $person->post_title ) ) . '</span>';
}

/**
 * The first letters of the first and last words of a name, past a title
 * before it ("Dr. Jane Doe" is JD) and letters after it ("Jane Doe, PhD"
 * is JD).  The whole name's first letters when nothing else is left.
 *
 * @param string $name A name.
 * @return string
 */
function labmates_initials( $name ) {
	$words = preg_split( '/[\s,]+/u', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
	if ( ! $words ) {
		return '';
	}
	$bare   = static fn( $word ) => strtolower( rtrim( $word, '.' ) );
	$titles = array( 'dr', 'prof', 'professor', 'mr', 'mrs', 'ms', 'miss', 'mx' );
	$after  = array( 'phd', 'ph.d', 'md', 'm.d', 'jr', 'sr', 'ii', 'iii', 'iv' );
	$first  = 0;
	$final  = count( $words ) - 1;
	while ( $first < $final && in_array( $bare( $words[ $first ] ), $titles, true ) ) {
		++$first;
	}
	while ( $final > $first && in_array( $bare( $words[ $final ] ), $after, true ) ) {
		--$final;
	}
	$words = array_slice( $words, $first, $final - $first + 1 );
	$last  = count( $words ) > 1 ? mb_substr( end( $words ), 0, 1 ) : '';
	return mb_substr( $words[0], 0, 1 ) . $last;
}

/**
 * What a former member was, and their years: "PhD 2019–2024".  A role that
 * already says the years ("PhD 2024", left 2024) is not followed by them
 * again; the years' element stays, empty, for a copy to be read back from.
 *
 * @param string $role   Their role line.
 * @param int    $joined Year joined, or 0.
 * @param int    $left   Year left, or 0.
 * @return string
 */
function labmates_draw_was( $role, $joined, $left ) {
	$years = '';
	if ( $joined || $left ) {
		$years = sprintf(
			'<span class="labmates-person__years" data-labmates-field="years" data-labmates-joined="%d" data-labmates-left="%d">%s</span>',
			$joined,
			$left,
			labmates_years_text( $role, $joined, $left )
		);
	}
	$role = '' === $role ? '' : '<span data-labmates-field="role">' . labmates_text( $role ) . '</span>';
	if ( '' === $role . $years ) {
		return '';
	}
	return '<p class="labmates-person__was">' . trim( $role . ' ' . $years ) . '</p>';
}

/**
 * The years as printed: "2019–2024", "2024" when both are the same, and
 * nothing when the role already says exactly that.
 *
 * @param string $role   Their role line.
 * @param int    $joined Year joined, or 0.
 * @param int    $left   Year left, or 0.
 * @return string
 */
function labmates_years_text( $role, $joined, $left ) {
	$years = implode( '–', array_unique( array_filter( array( (int) $joined, (int) $left ) ) ) );
	if ( preg_match( '/(?<!\d)' . preg_quote( $years, '/' ) . '(?!\d)/u', (string) $role ) ) {
		return '';
	}
	return labmates_text( $years );
}

/**
 * Where a former member is now: a quiet "now", then what the lab typed,
 * linked when it has a link.  Not "Now at %s": what is typed is often a
 * job, not a place.
 *
 * @param string $now_at What was typed.
 * @param string $url    Its link.
 * @return string
 */
function labmates_draw_now( $now_at, $url ) {
	if ( '' === $now_at ) {
		return '';
	}
	$url   = labmates_sanitize_url( $url );
	$where = '' !== $url
		? sprintf( '<a data-labmates-field="now-at" href="%s">%s</a>', labmates_url( $url ), labmates_text( $now_at ) )
		: sprintf( '<span data-labmates-field="now-at">%s</span>', labmates_text( $now_at ) );
	/* translators: Before where a former member is now, as in "now Assistant Professor, Some University".  Keep the trailing space if your language needs one. */
	$label = esc_html_x( 'now ', 'alumni line', 'labmates' );
	if ( labmates_says_now( $now_at, $label ) ) {
		return '<p class="labmates-person__now">' . $where . '</p>';
	}
	return '<p class="labmates-person__now"><span class="labmates-person__now-label">' . $label . '</span>' . $where . '</p>';
}

/**
 * Whether what was typed for where a former member is now already begins
 * with "now", in any case, as a word of its own ("Now a data scientist…",
 * not "Nowak Institute"); or with the label in the site's language.  Then
 * the line does not add another (SPEC §13.3).  What was typed is never
 * changed.
 *
 * @param string $now_at What was typed.
 * @param string $label  The label, as translated.
 * @return bool
 */
function labmates_says_now( $now_at, $label ) {
	foreach ( array_unique( array( 'now', trim( html_entity_decode( $label, ENT_QUOTES, 'UTF-8' ) ) ) ) as $word ) {
		if ( '' !== $word && preg_match( '/^\s*' . preg_quote( $word, '/' ) . '(?![\p{L}\p{N}])/iu', $now_at ) ) {
			return true;
		}
	}
	return false;
}

/**
 * A person's links, labelled by kind, then their email if it is shown.
 *
 * Each link also says whose it is, in text hidden from sight: twenty links
 * called "Google Scholar" mean nothing in a screen reader's list of links.
 * Hidden text and not aria-label: it is ordinary text, so a page translator
 * translates it and the theme's own screen-reader-text rule (which every
 * theme carries) hides it in the plain copy with none of our styles.
 *
 * @param array  $links Stored links.
 * @param string $email An address to show, or ''.
 * @param string $name  Whose links they are.
 * @return string
 */
function labmates_draw_links( $links, $email, $name = '' ) {
	$kinds = labmates_link_kinds();
	$items = '';
	/* translators: Hidden text read after a link's label to say whose it is, as in "ORCID, Jane Doe".  %s: a person's name. */
	$whose = '' === $name ? '' : '<span class="screen-reader-text">' . labmates_text( sprintf( __( ', %s', 'labmates' ), $name ) ) . '</span>';
	foreach ( labmates_sanitize_links( $links ) as $link ) {
		$items .= sprintf(
			'<li><a href="%s" data-labmates-link="%s">%s%s</a></li>',
			labmates_url( $link['url'] ),
			esc_attr( $link['kind'] ),
			labmates_text( $kinds[ $link['kind'] ] ),
			$whose
		);
	}
	if ( is_email( $email ) ) {
		$items .= sprintf( '<li><a data-labmates-field="email" href="mailto:%s">%s%s</a></li>', esc_attr( labmates_encode_email( $email ) ), esc_html__( 'Email', 'labmates' ), $whose );
	}
	return '' === $items ? '' : '<ul class="labmates-person__links" role="list" data-labmates-field="links">' . $items . '</ul>';
}

/**
 * An address with every character written as a numeric entity.  The same
 * address always comes out the same, so a redraw that says nothing new
 * changes nothing; a browser, and the reader, decode it as ever.
 *
 * @param string $email A valid address; is_email() allows ASCII only.
 * @return string
 */
function labmates_encode_email( $email ) {
	$encoded = '';
	foreach ( str_split( $email ) as $character ) {
		$encoded .= sprintf( '&#%03d;', ord( $character ) ); // Three digits: as esc_attr() would leave it.
	}
	return $encoded;
}
