<?php
/**
 * The records that let a person, and their photo, be shown (SPEC §6.20, §9).
 * The drawing reads them; nothing else decides who is on a page.
 *
 * Two kinds, never confused: "agreed", ticked by an editor in the form, with
 * how, when and who; and "carried", for someone a site was already showing
 * before this plugin arrived, written only by labmates_record_already_listed().
 *
 * The records are person meta, registered in model.php: labmates_listed_ok
 * and labmates_photo_ok, each with _how, _date and _by, and for a carried
 * record labmates_listed_ok_source and _entry.  The form writes "agreed"
 * through the labmates_agreement REST field (editing.php).  Hooks nothing.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The ways a person can have agreed to be listed, as the form offers them.
 * "carried" is not one: it is not an agreement.
 *
 * @return string[]
 */
function labmates_agreement_ways() {
	return array( 'in_person', 'email', 'writing' );
}

/**
 * Which kind of record lets a person be listed: their listing basis.
 *
 * @param int|WP_Post $person The person.
 * @return string 'agreed', 'carried', or '' for none.
 */
function labmates_listing_basis( $person ) {
	$id = (int) ( $person instanceof WP_Post ? $person->ID : $person );
	if ( ! $id || ! get_post_meta( $id, 'labmates_listed_ok', true ) ) {
		return '';
	}
	$how = (string) get_post_meta( $id, 'labmates_listed_ok_how', true );
	if ( 'carried' === $how ) {
		return 'carried';
	}
	return in_array( $how, labmates_agreement_ways(), true ) ? 'agreed' : '';
}

/**
 * Whether a visitor may see this person: published, and a record on file.
 * However they came to be published (SPEC §6.20).
 *
 * @param int|WP_Post $person The person.
 * @return bool
 */
function labmates_may_show( $person ) {
	$person = get_post( $person );
	return $person && 'labmates_person' === $person->post_type && 'publish' === $person->post_status && '' !== labmates_listing_basis( $person );
}

/**
 * The person's photo, if a record names that very picture; otherwise 0.
 *
 * @param int|WP_Post $person The person.
 * @return int Attachment ID, or 0.
 */
function labmates_photo_agreed( $person ) {
	$id    = (int) ( $person instanceof WP_Post ? $person->ID : $person );
	$photo = (int) get_post_thumbnail_id( $id );
	return $photo && (int) get_post_meta( $id, 'labmates_photo_ok', true ) === $photo ? $photo : 0;
}

/**
 * Where an "already listed" record may say it came from: the plugins whose
 * people the import brings in.  Each is checked by the import, not here.
 *
 * @return string[]
 */
function labmates_carried_sources() {
	return array( 'team-members' );
}

/**
 * Records that a person was already listed on this site before the plugin
 * arrived (SPEC §9, the second kind of record), so they stay shown; and, if
 * given, that their current photo was already shown with them.  Stamped with
 * when and who (the current user, who ran the import).
 *
 * The only writer of this record.  For server-side code bringing in people a
 * site already showed (the import); never reachable from a request:
 * the meta keys refuse every write over REST and through meta, and the form
 * offers no such choice.  It never replaces an agreement on record, and is
 * never shown as one: the form says "Nobody has recorded that {name} agreed
 * to be listed", and the next change to what is said about them asks for the
 * tick.
 *
 * The record says what it was earned from (SPEC §8, rule 7): a source on
 * the fixed list (labmates_carried_sources()) and which entry there, as two
 * whole numbers above 0: for Team Members, the team's number and the
 * entry's place in it, counted from 1.  They are stored as "team:place".
 * A source not on the list, or an entry not of that shape, is refused.
 * Nothing renews it: a move or an undo writes nothing, and the tick
 * replaces it.
 *
 * @param int    $person The person.
 * @param string $source Where they were listed, from labmates_carried_sources().
 * @param int[]  $entry  The entry there they came from: array( team, place ).
 * @param int    $photo  Their photo as it was shown, or 0.  Recorded, naming
 *                       that attachment, only if it is their photo now.
 * @return bool Whether a record was written.
 */
function labmates_record_already_listed( $person, $source, $entry, $photo = 0 ) {
	$person = (int) $person;
	if ( 'labmates_person' !== get_post_type( $person ) || 'agreed' === labmates_listing_basis( $person )
		|| ! in_array( $source, labmates_carried_sources(), true ) || ! is_array( $entry ) || array_keys( $entry ) !== array( 0, 1 )
		|| ! is_int( $entry[0] ) || ! is_int( $entry[1] ) || min( $entry ) < 1 ) {
		return false;
	}
	update_post_meta( $person, 'labmates_listed_ok_source', $source );
	update_post_meta( $person, 'labmates_listed_ok_entry', implode( ':', $entry ) );
	$stamp = static function ( $prefix, $value ) use ( $person ) {
		update_post_meta( $person, $prefix, $value );
		update_post_meta( $person, $prefix . '_how', 'carried' );
		update_post_meta( $person, $prefix . '_date', gmdate( 'c' ) );
		update_post_meta( $person, $prefix . '_by', get_current_user_id() );
	};
	$stamp( 'labmates_listed_ok', true );
	if ( (int) $photo && (int) get_post_thumbnail_id( $person ) === (int) $photo && ! labmates_photo_agreed( $person ) ) {
		$stamp( 'labmates_photo_ok', (int) $photo );
	}
	return true;
}
