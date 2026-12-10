<?php
/**
 * A square bracket in an attribute of ours: a photo's description, a link's
 * address, where an alumnus went.  WordPress's shortcode pass over the page
 * reads attributes as well as text, so the drawing writes a bracket there
 * as an entity (a description) or as %5B and %5D (an address).  The
 * shortcode is the test's own.  Invented people.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Brackets in attributes.
 */
class Test_Labmates_Brackets_Attributes extends Labmates_TestCase {

	/**
	 * Registers the test's own shortcode.
	 */
	public function set_up() {
		parent::set_up();
		add_shortcode( 'labmates_test_mark', static fn() => 'SHORTCODE-RAN' );
	}

	/**
	 * Takes it away again.
	 */
	public function tear_down() {
		remove_shortcode( 'labmates_test_mark' );
		parent::tear_down();
	}

	public function test_no_shortcode_runs_in_a_description_or_an_address() {
		$ada = $this->person(
			'Ada [labmates_test_mark] Example',
			'principal-investigator',
			array(
				'labmates_links' => array(
					array(
						'kind' => 'website',
						'url'  => 'https://ada.example/[labmates_test_mark]/',
					),
				),
			)
		);
		$this->agreed_photo( $ada, $this->photo() );
		$this->person(
			'Bo Former',
			'staff',
			array(
				'labmates_status'     => 'alumni',
				'labmates_now_at'     => 'Elsewhere',
				'labmates_now_at_url' => 'https://elsewhere.example/?q=[labmates_test_mark]',
			)
		);
		$html = do_shortcode( $this->visitor_sees() );
		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $html );
		$this->assertStringNotContainsString( '[labmates_test_mark]', $html );
		$this->assertStringContainsString( 'alt="Photo of Ada &#091;labmates_test_mark&#093; Example"', $html );
		$this->assertStringContainsString( 'href="https://ada.example/%5Blabmates_test_mark%5D/"', $html );
		$this->assertStringContainsString( 'href="https://elsewhere.example/?q=%5Blabmates_test_mark%5D"', $html );
	}
}
