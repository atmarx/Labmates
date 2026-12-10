<?php
/**
 * Stage 3b: teachPress absent, as on a site where it is switched off (SPEC
 * §7).  In a process of its own, which never loads it: the other tests load
 * teachPress into theirs, and a class once loaded cannot be unloaded.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Without teachPress.
 */
class Test_Labmates_TeachPress_Absent extends Labmates_TestCase {

	/**
	 * The route, asked as whoever is signed in.
	 *
	 * @param string $search What was typed.
	 * @return WP_REST_Response
	 */
	private function ask( $search ) {
		$request = new WP_REST_Request( 'GET', '/labmates/v1/authors' );
		$request->set_param( 'search', $search );
		return rest_do_request( $request );
	}

	/**
	 * Without teachPress, as when it is switched off: this process never
	 * loads it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_absent_is_not_ready_and_everything_is_quiet() {
		$this->assertFalse( class_exists( 'TP_Authors', false ) );
		$this->assertFalse( labmates_teachpress_ready() );
		$ada = $this->person( 'Ada Inventa', 'principal-investigator', array( 'labmates_own_page' => true ) );
		update_post_meta(
			$ada,
			'labmates_papers',
			array(
				array(
					'author' => 7,
					'name'   => 'Ada Inventa',
				),
			)
		);
		$this->assertSame( 404, $this->ask( 'Ada' )->get_status(), 'the route is not there' );
		$this->assertSame( array(), labmates_papers_of( get_post( $ada ) ) );
		$request = new WP_REST_Request( 'GET', "/wp/v2/labmates_person/$ada" );
		$request->set_param( 'context', 'edit' );
		$person = rest_do_request( $request );
		$this->assertNull( $person->get_data()['labmates_papers_gone'], 'the form is told there is no picker' );
		$this->assertSame( 7, get_post_meta( $ada, 'labmates_papers', true )[0]['author'], 'the stored numbers wait' );
		$this->expectOutputString( '' );
		$this->go_to( get_permalink( $ada ) );
		the_post();
		$this->assertStringNotContainsString( 'labmates-papers', apply_filters( 'the_content', get_the_content() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own filter.
	}

	/**
	 * The Papers block without teachPress: registered still, so a page that
	 * holds it says why in the editor, and draws nothing for a visitor; and
	 * not offered in the inserter.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_absent_the_papers_block_draws_nothing_and_the_editor_says_why() {
		$this->assertFalse( labmates_teachpress_ready() );
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'labmates/papers' ) );
		$this->expectOutputString( '' );
		$this->assertSame( '', do_blocks( '<!-- wp:labmates/papers -->' . "\n" . '[tplist]' . "\n" . '<!-- /wp:labmates/papers -->' ) );
		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/labmates/papers' );
		$request->set_param( 'context', 'edit' );
		$rendered = rest_do_request( $request )->get_data()['rendered'];
		$this->assertStringContainsString( 'teachPress is not active, so there are no papers to list.', $rendered );
		do_action( 'enqueue_block_editor_assets' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core's own action.
		$this->assertContains( 'window.labmatesPapers = {"ready":false,"people":[]};', wp_scripts()->get_data( 'labmates-papers-editor-script', 'before' ) );
	}
}
