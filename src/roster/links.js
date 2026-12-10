/**
 * Knowing what a pasted link is (design §2, SPEC §5): the same hosts the
 * server knows (labmates_link_kind_of() in includes/model.php), plus a
 * guess at Mastodon from its /@name addresses, which can be on any host.
 * The server cleans every link again on save and drops anything that is
 * not http or https; this only spares the person a select.
 */
import { __ } from '@wordpress/i18n';

export const KINDS = () => [
	[ 'website', __( 'Website', 'labmates' ) ],
	[ 'google-scholar', __( 'Google Scholar', 'labmates' ) ],
	[ 'orcid', __( 'ORCID', 'labmates' ) ],
	[ 'github', __( 'GitHub', 'labmates' ) ],
	[ 'gitlab', __( 'GitLab', 'labmates' ) ],
	[ 'linkedin', __( 'LinkedIn', 'labmates' ) ],
	[ 'researchgate', __( 'ResearchGate', 'labmates' ) ],
	[ 'bluesky', __( 'Bluesky', 'labmates' ) ],
	[ 'mastodon', __( 'Mastodon', 'labmates' ) ],
];

const HOSTS = {
	'orcid.org': 'orcid',
	'scholar.google.com': 'google-scholar',
	'github.com': 'github',
	'gitlab.com': 'gitlab',
	'linkedin.com': 'linkedin',
	'researchgate.net': 'researchgate',
	'bsky.app': 'bluesky',
};

const ORCID = /^(\d{4}-\d{4}-\d{4}-\d{3}[\dX])$/i;

/**
 * A link from what was pasted or typed, or null when it is not a web
 * address.  A bare ORCID iD becomes its orcid.org address; a bare
 * domain gets https.
 *
 * @param {string} text What was given.
 * @return {{kind:string, url:string}|null} The link.
 */
export function linkFrom( text ) {
	const given = String( text || '' ).trim();
	if ( ORCID.test( given ) ) {
		return {
			kind: 'orcid',
			url: `https://orcid.org/${ given.toUpperCase() }`,
		};
	}
	let address = given;
	if ( ! /^https?:\/\//i.test( address ) ) {
		if ( ! /^[\w-]+(\.[\w-]+)+(:\d+)?([/?#]\S*)?$/.test( address ) ) {
			return null;
		}
		address = `https://${ address }`;
	}
	let url;
	try {
		url = new window.URL( address );
	} catch {
		return null;
	}
	if ( ! url.hostname.includes( '.' ) || /\s/.test( given ) ) {
		return null;
	}
	const host = url.hostname.toLowerCase().replace( /^www\./, '' );
	let kind = HOSTS[ host ] || 'website';
	if ( kind === 'website' && /^\/@[\w.]+\/?$/.test( url.pathname ) ) {
		kind = 'mastodon';
	}
	return { kind, url: url.href };
}
