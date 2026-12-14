<?php
/**
 * Stage 2d: whose a photo is, we write down ourselves (SPEC §6.21).  The
 * fifth review made a picture "uploaded for" a person by changing its parent
 * through the dashboard's own form; the parent is no longer the proof.
 *
 * @package Labmates
 */

defined( 'ABSPATH' ) || exit;

/**
 * The owner mark.
 */
class Test_Labmates_Owner extends Labmates_TestCase {

	/**
	 * Fifth review: an Author changes a picture's parent through the
	 * dashboard's form handler.  It no longer makes the picture anyone's.
	 */
	public function test_the_dashboard_form_with_parent_id_makes_nothing_anyones() {
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$ada    = $this->person( 'Ada Testperson', 'staff' );
		$editor = get_current_user_id();
		foreach ( array( 'author', 'editor' ) as $role ) {
			wp_set_current_user( 'editor' === $role ? $editor : self::factory()->user->create( array( 'role' => $role ) ) );
			$photo = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ) );
			$_POST = array(
				'post_ID'   => $photo,
				'post_type' => 'attachment',
				'parent_id' => $ada,
				'meta'      => array(
					array(
						'key'   => '_labmates_photo_owner',
						'value' => $ada,
					),
				),
			);
			edit_post( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- the dashboard's handler, as its form calls it.
			$_POST = array();
			clean_post_cache( $photo );
			$this->assertSame( $ada, wp_get_post_parent_id( $photo ), "$role: core changed the parent" );
			$this->assertFalse( labmates_photo_is_owned_by( $photo, $ada ), "$role: and it is not theirs" );
			$this->assertSame( '', get_post_meta( $photo, '_labmates_photo_owner', true ) );
			set_post_thumbnail( $ada, $photo );
			$this->assertSame( 'not_own', labmates_photo_removal( $ada )['reason'], "$role: nor deleted with them" );
		}
	}

	public function test_a_rest_upload_for_a_person_is_marked_only_for_who_may_edit_them() {
		$ada = $this->person( 'Ada Testperson', 'staff' );

		$made = $this->upload( $ada );
		$this->assertSame( 201, $made->get_status() );
		$this->assertTrue( labmates_photo_is_owned_by( $made->get_data()['id'], $ada ), 'the honest path' );

		// Uploaded for nobody, or for a page: no mark.
		$this->assertFalse( (bool) get_post_meta( $this->upload( 0 )->get_data()['id'], '_labmates_photo_owner', true ) );
		$this->assertFalse( (bool) get_post_meta( $this->upload( $this->page() )->get_data()['id'], '_labmates_photo_owner', true ) );

		// An update naming the person marks nothing.
		$library = $this->upload( 0 )->get_data()['id'];
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/media/$library", array( 'post' => $ada ) )->get_status() );
		$this->assertFalse( labmates_photo_is_owned_by( $library, $ada ) );

		// An Author may upload, but not for a person they cannot edit.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$before  = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => -1 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$refused = $this->upload( $ada );
		$this->assertSame( 403, $refused->get_status() );
		$after = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => -1 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( $before, $after, 'nothing made' );
		$this->assertSame( 0, count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids', 'meta_key' => '_labmates_photo_owner', 'meta_value' => $ada, 'post__not_in' => array( $made->get_data()['id'] ) ) ) ) ); // phpcs:ignore
	}

	public function test_the_mark_is_refused_everywhere_the_agreement_stamps_are() {
		$ada   = $this->person( 'Ada Testperson', 'staff' );
		$photo = $this->photo();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->assertFalse( current_user_can( 'edit_post_meta', $photo, '_labmates_photo_owner' ), 'the custom-fields box and every route that asks' );
		$this->assertFalse( current_user_can( 'add_post_meta', $photo, '_labmates_photo_owner' ) );
		$this->assertTrue( is_protected_meta( '_labmates_photo_owner', 'post' ) );
		$this->rest( 'POST', "/wp/v2/media/$photo", array( 'meta' => array( '_labmates_photo_owner' => $ada ) ) );
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$_POST = array(
			'metakeyinput' => '_labmates_photo_owner',
			'metavalue'    => (string) $ada,
		);
		$this->assertFalse( add_meta( $photo ) );
		$_POST = array();
		$this->assertSame( '', get_post_meta( $photo, '_labmates_photo_owner', true ) );
		$this->assertArrayNotHasKey( '_labmates_photo_owner', $this->rest( 'GET', "/wp/v2/media/$photo", array( 'context' => 'edit' ) )->get_data()['meta'] );
	}

	public function test_a_kept_photo_loses_the_mark_and_a_deleted_one_goes() {
		$ada  = $this->person( 'Ada Testperson', 'staff' );
		$gone = $this->own_photo( $ada );
		set_post_thumbnail( $ada, $gone );
		wp_delete_post( $ada, true );
		$this->assertNull( get_post( $gone ) );

		// In use elsewhere.
		$bea  = $this->person( 'Bea Testperson', 'staff' );
		$used = $this->own_photo( $bea );
		set_post_thumbnail( $bea, $used );
		self::factory()->post->create( array( 'post_content' => '<img class="wp-image-' . $used . '" src="x">' ) );
		// Kept by the editor's choice.
		$cy   = $this->person( 'Cy Testperson', 'staff' );
		$kept = $this->own_photo( $cy );
		set_post_thumbnail( $cy, $kept );
		// Uploaded for them, never made their photo, and used elsewhere.
		$di    = $this->person( 'Di Testperson', 'staff' );
		$spare = $this->own_photo( $di );
		self::factory()->post->create( array( 'post_content' => '<img class="wp-image-' . $spare . '" src="x">' ) );

		wp_delete_post( $bea, true );
		$this->assertSame( 200, $this->rest( 'DELETE', "/wp/v2/labmates_person/$cy", array( 'force' => true, 'labmates_keep_photo' => true ) )->get_status() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		wp_delete_post( $di, true );
		foreach ( array( $used, $kept, $spare ) as $photo ) {
			$this->assertSame( 'attachment', get_post_type( $photo ) );
			$this->assertFalse( metadata_exists( 'post', $photo, '_labmates_photo_owner' ), "$photo is nobody's now" );
		}
	}

	/**
	 * Rewritten from the claim, which was the mark's second door and is gone
	 * (SPEC §6.22): the server writes the mark on an upload for a person, and
	 * the import; no field of a person's save writes it.
	 */
	public function test_no_save_of_a_person_writes_the_mark() {
		$photo = self::factory()->attachment->create_upload_object( $this->gps_jpeg( 60, 75 ), 0 );
		$made  = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title'          => 'Ada Claimed',
				'featured_media' => $photo,
				'labmates_photo' => array( 'claim' => $photo ),
			)
		);
		$this->assertSame( 400, $made->get_status() );
		$made = $this->rest(
			'POST',
			'/wp/v2/labmates_person',
			array(
				'title'          => 'Ada Claimed',
				'featured_media' => $photo,
			)
		);
		$this->assertSame( 201, $made->get_status() );
		$this->assertSame( '', get_post_meta( $photo, '_labmates_photo_owner', true ) );
		$this->assertFalse( $made->get_data()['labmates_photo']['own'] );
	}
}
