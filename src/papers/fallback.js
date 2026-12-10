/**
 * What the block saves in the page (SPEC §7.1).  For the whole group,
 * teachPress's own shortcode for the same list, so that when Labmates is
 * gone the page falls back to teachPress's list.  For one person, nothing:
 * her author numbers would be frozen into the page, go stale when
 * teachPress is re-imported, and outlive her being hidden.  While Labmates
 * is here the server drops the saved text unread.
 *
 * Read in teachPress 9.0.13, core/shortcodes.php: tp_list_shortcode()
 * passes its attributes to tp_publist_shortcode(); "headline" 1 is by
 * year, 0 none; "pagination" 0 with "entries_per_page" N is the first N,
 * with 0 all.
 *
 * @param {Object} attributes The block's attributes.
 * @return {string} The shortcode, or '' for one person.
 */
export default function fallback( attributes ) {
	const { person, byYear, latest } = attributes;
	if ( person ) {
		return '';
	}
	const count = Number.isInteger( latest ) && latest > 0 ? latest : 0;
	return `[tplist headline="${
		byYear ? 1 : 0
	}" pagination="0" entries_per_page="${ count }"]`;
}
