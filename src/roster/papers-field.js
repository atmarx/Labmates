/**
 * "Their papers" (design/own-page.md §4): a search of teachPress's authors,
 * each with its count, and a tick for each spelling that is this person.
 * Offered only when the server's route answers; when teachPress is not
 * ready the route is not there (404) and the field draws nothing.  The
 * matching is the server's; this only shows what it says.
 */
import { CheckboxControl, Spinner, TextControl } from '@wordpress/components';
import {
	createInterpolateElement,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { speak } from '@wordpress/a11y';

import { searchAuthors } from './api';

const same = ( a, b ) => a.author === b.author && a.name === b.name;

/**
 * @param {Object}   props          Props.
 * @param {Array}    props.papers   [{author, name}] as picked.
 * @param {Array}    props.gone     [{author, name}] that teachPress no
 *                                  longer has.
 * @param {string}   props.name     The person's name, searched for first.
 * @param {Function} props.onChange ( papers ).
 * @return {Element|null} The field, or nothing without teachPress.
 */
export default function PapersField( { papers, gone, name, onChange } ) {
	// The first time, with nothing picked, their own name is searched for.
	const [ text, setText ] = useState( papers.length ? '' : name );
	const [ found, setFound ] = useState( [] );
	const [ ready, setReady ] = useState( null );
	const [ searching, setSearching ] = useState( false );
	const asked = useRef( 0 );

	useEffect( () => {
		const ask = ++asked.current;
		const timer = window.setTimeout(
			async () => {
				setSearching( true );
				try {
					const authors = await searchAuthors( text.trim() );
					if ( ask !== asked.current ) {
						return;
					}
					setReady( true );
					setFound( authors );
					if ( text.trim() ) {
						speak(
							authors.length
								? sprintf(
										/* translators: %d: how many spellings were found. */
										_n(
											'%d spelling found.',
											'%d spellings found.',
											authors.length,
											'labmates'
										),
										authors.length
									)
								: __(
										'No author by that name in teachPress.',
										'labmates'
									)
						);
					}
				} catch ( error ) {
					if ( ask === asked.current ) {
						// 404: teachPress is not ready, so there is no picker.
						setReady( error?.data?.status === 404 ? false : true );
						setFound( [] );
					}
				} finally {
					if ( ask === asked.current ) {
						setSearching( false );
					}
				}
			},
			ready === null ? 0 : 300
		);
		return () => window.clearTimeout( timer );
		// Only what is typed starts a search.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ text ] );

	if ( ! ready ) {
		return null;
	}

	const picked = ( pair ) => papers.some( ( other ) => same( other, pair ) );
	const toggle = ( pair, on ) =>
		onChange(
			on
				? [ ...papers, { author: pair.author, name: pair.name } ]
				: papers.filter( ( other ) => ! same( other, pair ) )
		);
	// What is ticked first, then what the search found that is not.
	const rows = [
		...papers.map( ( pair ) => ( {
			...pair,
			count: found.find( ( author ) =>
				same( { author: author.id, name: author.name }, pair )
			)?.count,
		} ) ),
		...found
			.map( ( author ) => ( {
				author: author.id,
				name: author.name,
				count: author.count,
			} ) )
			.filter( ( pair ) => ! picked( pair ) ),
	];

	return (
		<fieldset className="labmates-form__papers">
			<legend>{ __( 'Their papers', 'labmates' ) }</legend>
			<p className="labmates-form__note">
				{ __(
					'teachPress treats each spelling of a name as a different author.',
					'labmates'
				) }
			</p>
			<TextControl
				__next40pxDefaultSize
				type="search"
				label={ __( 'Their name as it appears on papers', 'labmates' ) }
				value={ text }
				onChange={ setText }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' ) {
						// Enter searches; it does not save the form.
						event.preventDefault();
					}
				} }
			/>
			{ searching && <Spinner /> }
			{ rows.length > 0 && (
				<ul className="labmates-form__paper-rows">
					{ rows.map( ( pair ) => {
						const lost = gone.some( ( other ) =>
							same( other, pair )
						);
						return (
							<li key={ `${ pair.author }-${ pair.name }` }>
								<CheckboxControl
									label={
										pair.count === undefined
											? pair.name
											: sprintf(
													/* translators: 1: a name as it appears on papers, 2: how many papers. */
													__(
														'%1$s (%2$d)',
														'labmates'
													),
													pair.name,
													pair.count
												)
									}
									checked={ picked( pair ) }
									onChange={ ( on ) => toggle( pair, on ) }
								/>
								{ lost && (
									<p className="labmates-form__refusal">
										{ createInterpolateElement(
											sprintf(
												/* translators: %s: a name as it was picked. */
												__(
													'<em>%s</em> is no longer in teachPress.  Search again to find them.',
													'labmates'
												),
												pair.name.replace( /[<>]/g, '' )
											),
											{ em: <em /> }
										) }
									</p>
								) }
							</li>
						);
					} ) }
				</ul>
			) }
		</fieldset>
	);
}
