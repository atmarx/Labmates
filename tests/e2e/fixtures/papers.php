<?php
/**
 * Test environment only, never shipped.  Empties teachPress on the
 * development site and fills it with invented papers, through teachPress's
 * own functions, and prints its authors' numbers as JSON.  Run after
 * lab.php, with teachPress active.
 *
 * Run: wp eval-file tests/e2e/fixtures/papers.php [gone]
 *
 * Solveig Marrow has five papers over two spellings, one paper carrying
 * both; "gone" then deletes the spelling "Marrow, S." through teachPress's
 * own function, as a re-import leaves a picked spelling.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

if ( in_array( 'gone', $args ?? array(), true ) ) {
	foreach ( TP_Authors::get_authors_occurence() as $labmates_author ) {
		if ( 'Marrow, S.' === $labmates_author['name'] ) {
			TP_Authors::delete_authors( array( (int) $labmates_author['author_id'] ) );
		}
	}
	echo '{}';
	return;
}

TP_Publications::delete_publications( array_column( TP_Publications::get_publications( array( 'output_type' => ARRAY_A ) ), 'pub_id' ) );
TP_Authors::delete_authors( array_column( TP_Authors::get_authors_occurence(), 'author_id' ) );

$labmates_papers = array(
	array( 'Sulfate, salt and the slow burial of marsh carbon', 'Solveig Marrow and Tavita Faleolo', '2026-03-01', 'Estuarine Letters', 'https://example.org/papers/sulfate' ),
	array( 'A decade of sediment cores from one tidal creek', 'Marrow, S. and Mirembe Nakato', '2025-09-01', 'Journal of Coastal Microbiology', '' ),
	array( 'Both spellings: how a marsh keeps pace with the tide', 'Solveig Marrow and Marrow, S.', '2025-02-01', 'Proceedings of the Invented Marsh Society', '' ),
	array( 'Brackish water and who eats the carbon', 'Solveig Marrow', '2024-06-01', 'Estuarine Letters', '' ),
	array( 'One boat and a borrowed freezer: a field method', 'Solveig Marrow', '2023-01-01', 'Field Methods Notes', '' ),
	array( 'Not hers: a paper by someone else', 'Noor El-Hadary', '2026-04-01', 'Estuarine Letters', '' ),
);
foreach ( $labmates_papers as $labmates_n => list( $labmates_title, $labmates_authors, $labmates_date, $labmates_journal, $labmates_url ) ) {
	TP_Publications::add_publication(
		array(
			'title'   => $labmates_title,
			'type'    => 'article',
			'author'  => $labmates_authors,
			'date'    => $labmates_date,
			'journal' => $labmates_journal,
			'url'     => $labmates_url,
			'doi'     => 1 === $labmates_n ? '10.12345/invented.2025' : '',
			'bibtex'  => 'invented' . $labmates_n,
		),
		''
	);
}
echo wp_json_encode( array_column( TP_Authors::get_authors_occurence(), 'author_id', 'name' ) );
