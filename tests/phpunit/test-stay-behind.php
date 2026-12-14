<?php
/**
 * Stage 4a: the two commands for a hosting team.  WP-CLI is not loaded
 * under PHPUnit, so a stand-in records what the commands say and turns an
 * error into an exception, as WP-CLI's own error() ends the run.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_CLI', false ) ) {
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Generic.Classes.OpeningBraceSameLine.ContentAfterBrace
	/**
	 * Stand-in for WP-CLI.
	 */
	class WP_CLI {
		/**
		 * Lines printed.
		 *
		 * @var string[]
		 */
		public static $said = array();

		/**
		 * Prints a line.
		 *
		 * @param string $line Line.
		 */
		public static function line( $line = '' ) {
			self::$said[] = $line;
		}

		/**
		 * Ends the run with a non-zero exit.
		 *
		 * @param string $message Message.
		 * @throws RuntimeException Always.
		 */
		public static function error( $message ) {
			throw new RuntimeException( (string) $message ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
	// phpcs:enable
}
require_once dirname( __DIR__, 2 ) . '/includes/commands.php';

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- the stand-in above exists only without WP-CLI.
/**
 * What must not travel, and the commands.
 */
class Test_Stay_Behind extends Labmates_TestCase {

	/**
	 * A clean slate for what the commands print.
	 */
	public function set_up() {
		parent::set_up();
		WP_CLI::$said = array();
	}

	/**
	 * Paths under uploads.
	 *
	 * @param int $photo Attachment ID.
	 * @return string[]
	 */
	private function relative( $photo ) {
		$base = trailingslashit( wp_upload_dir()['basedir'] );
		$all  = array_map( static fn( $file ) => substr( $file, strlen( $base ) ), labmates_photo_files( $photo ) );
		sort( $all );
		return $all;
	}

	/**
	 * Binned and unfinished are listed with their own files; shown, hidden
	 * and a shared picture are not; nothing changes.
	 */
	public function test_who_stays_behind_and_which_files() {
		$shown  = $this->person( 'Ada Shown', 'staff' );
		$hidden = $this->person( 'Bo Hidden', 'staff', array(), array( 'post_status' => 'draft' ) );
		$this->own_photo( $shown );
		$this->own_photo( $hidden );

		$binned = $this->person( 'Cy Binned', 'staff' );
		$sole   = $this->own_photo( $binned );
		$shared = $this->own_photo( $binned );
		$this->page( '<!-- wp:image --><figure><img class="wp-image-' . $shared . '" alt=""/></figure><!-- /wp:image -->' );
		wp_trash_post( $binned );

		$unfinished = $this->person( 'Unfinished', 'staff', array(), array( 'post_status' => 'auto-draft' ) );
		labmates_timestamp_unfinished( $unfinished );
		$started = $this->own_photo( $unfinished );

		$before = wp_json_encode( array( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'posts_per_page' => -1 ) ), get_option( 'cron' ) ) ); // phpcs:ignore
		$left   = labmates_stay_behind();
		$this->assertSame( $before, wp_json_encode( array( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'posts_per_page' => -1 ) ), get_option( 'cron' ) ) ), 'changes nothing' ); // phpcs:ignore

		$this->assertSame( array( $binned, $unfinished ), wp_list_pluck( $left['people'], 'id' ) );
		$this->assertSame( array( 'bin', 'unfinished' ), wp_list_pluck( $left['people'], 'state' ) );
		$this->assertSame( $this->relative( $sole ), $left['people'][0]['files'] );
		$this->assertGreaterThan( 1, count( $left['people'][0]['files'] ), 'every size' );
		$this->assertSame( $this->relative( $started ), $left['people'][1]['files'] );
		foreach ( $this->relative( $shared ) as $file ) {
			$this->assertNotContains( $file, $left['people'][0]['files'], 'shared' );
		}
		foreach ( $left['people'][0]['files'] as $file ) {
			$this->assertFileExists( trailingslashit( wp_upload_dir()['basedir'] ) . $file );
			$this->assertStringStartsNotWith( '/', $file );
		}
	}

	/**
	 * The command prints the same list, as JSON, and fails loudly.
	 */
	public function test_the_command_prints_json_and_fails_with_nothing_that_looks_complete() {
		$binned = $this->person( 'Di Binned', 'staff' );
		wp_trash_post( $binned );
		labmates_stay_behind_command( array(), array( 'format' => 'json' ) );
		$this->assertSame( labmates_stay_behind(), json_decode( implode( "\n", WP_CLI::$said ), true ) );

		WP_CLI::$said = array();
		add_filter( 'upload_dir', static fn( $dir ) => array_merge( $dir, array( 'error' => 'Unwritable.' ) ) );
		$this->assertInstanceOf( WP_Error::class, labmates_stay_behind() );
		try {
			labmates_stay_behind_command( array(), array( 'format' => 'json' ) );
			$this->fail( 'It must end the run.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( array(), WP_CLI::$said, 'nothing printed' );
		}
	}

	/**
	 * The import command: its list, and a dry run writes nothing.
	 */
	public function test_the_import_command_dry_run_and_who_it_stamps() {
		$team = wp_insert_post(
			array(
				'post_type'   => 'tmm',
				'post_status' => 'publish',
				'post_title'  => 'Lab',
				'post_name'   => 'lab',
			)
		);
		update_post_meta(
			$team,
			'_tmm_head',
			array(
				array(
					'_tmm_firstname' => 'Eve',
					'_tmm_lastname'  => 'Example',
				),
			)
		);
		$this->page( '[tmm name="lab"]' );
		wp_set_current_user( 0 );
		labmates_import_command( array(), array( 'dry-run' => true ) );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_type'   => 'labmates_person',
					'post_status' => 'any',
				)
			)
		);
		$this->assertStringContainsString( 'Eve Example', implode( "\n", WP_CLI::$said ) );

		WP_CLI::$said = array();
		labmates_import_command( array(), array( 'format' => 'json' ) );
		$list = json_decode( implode( "\n", WP_CLI::$said ), true );
		$this->assertSame( array( 'Eve Example' ), $list['shown'] );
		$eve = get_posts( array( 'post_type' => 'labmates_person' ) )[0];
		$this->assertSame( 0, (int) get_post_meta( $eve->ID, 'labmates_listed_ok_by', true ), 'user 0 without --user' );
	}

	public function test_the_command_will_not_record_someone_who_may_not_manage_people_as_having_brought_them_in() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		WP_CLI::$said = array();
		labmates_import_command( array(), array( 'dry-run' => true ) ); // Looking is allowed.
		try {
			labmates_import_command( array(), array() );
			$this->fail( 'a real run was allowed' );
		} catch ( RuntimeException $refused ) {
			$this->assertStringContainsString( 'may not manage people', $refused->getMessage() );
		}
		$this->assertFalse( get_option( 'labmates_imported' ), 'and nothing was written' );
	}
}
