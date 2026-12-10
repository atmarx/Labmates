<?php
/**
 * Reading a copy back (SPEC §6.17): it says when it could not read it all,
 * and believes a photo's number only for this site's file.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reader tests.
 */
class Test_Labmates_Reader extends Labmates_TestCase {
	/**
	 * Fault 7, SPEC §6.17: a field mark with no value is no field.
	 */
	public function test_a_field_mark_with_no_value_is_not_a_photo() {
		$read = labmates_read_copy( '<ul><li data-labmates-person="ada"><p data-labmates-field>x</p></li></ul>' );
		$this->assertTrue( $read['complete'] );
		$this->assertSame( array(), $read['people'][0]['fields'] );
	}

	/**
	 * Fault 7: hand-edit mistakes the HTML reader gives up on are reported.
	 */
	public function test_the_reader_says_when_it_could_not_read_everything() {
		$ada   = '<li data-labmates-person="ada"><h3 data-labmates-field="name">Ada</h3></li>';
		$bea   = '<li data-labmates-person="bea"><h3 data-labmates-field="name">Bea</h3></li>';
		$whole = labmates_read_copy( "<ul>$ada$bea</ul>" );
		$this->assertTrue( $whole['complete'] );
		$this->assertCount( 2, $whole['people'] );

		foreach ( array(
			'bold across two paragraphs' => "<ul>$ada</ul><p><b>One</p><p>two</b></p><ul>$bea</ul>",
			'a link in a link'           => "<ul>$ada</ul><p><a href=\"https://example.org\">a <a href=\"https://example.org\">b</a></a></p><ul>$bea</ul>",
			'stray text in a table'      => "<ul>$ada</ul><table>stray<tr><td>x</td></tr></table><ul>$bea</ul>",
			'cut off mid-tag'            => "<ul>$ada$bea</ul><p data-x=\"",
		) as $mistake => $html ) {
			$read = labmates_read_copy( $html );
			$this->assertFalse( $read['complete'], $mistake );
			$this->assertLessThanOrEqual( 2, count( $read['people'] ), $mistake );
		}
	}

	/**
	 * Fault 7: a photo's number is believed only if the file is this site's.
	 */
	public function test_a_photo_number_is_believed_only_for_this_sites_file() {
		$photo = $this->photo();
		$src   = wp_get_attachment_image_url( $photo, 'labmates-photo' );
		$other = $this->photo();
		$read  = static function ( $id, $src ) {
			$html = sprintf( '<ul><li data-labmates-person="ada"><img data-labmates-field="photo" data-labmates-photo="%d" src="%s" alt="Ada"></li></ul>', $id, esc_url( $src ) );
			return labmates_read_copy( $html )['people'][0]['fields']['photo'];
		};

		$this->assertSame( $photo, $read( $photo, $src )['id'], 'this site, matching file' );
		$this->assertSame( $src, $read( $photo, $src )['src'] );
		$this->assertSame( 0, $read( $other, $src )['id'], 'another attachment\'s number' );
		$this->assertSame( 0, $read( 999999, $src )['id'], 'no such attachment' );
		$this->assertSame( 0, $read( $photo, 'https://elsewhere.example.org/ada.jpg' )['id'], 'another site\'s file' );
		$this->assertSame( 'https://elsewhere.example.org/ada.jpg', $read( $photo, 'https://elsewhere.example.org/ada.jpg' )['src'] );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( 0, $read( $page, $src )['id'], 'a number that is not an attachment' );
	}
}
