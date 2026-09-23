<?php
/**
 * Who may browse and describe photos.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Media\MediaLibrary;
use Kanzoo\StoreManager\Media\MediaPresenter;
use Kanzoo\StoreManager\Media\MediaUploader;
use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Test_State;
use WP_Media_Test_State;

/**
 * The Store Manager role has upload_files and not edit_posts, which is how
 * WordPress decides who may edit an attachment they uploaded. So the role
 * could add a photo and then never describe it, while the editor offered the
 * button every time. And the photo picker listed only the person's own
 * uploads, hiding the photos whoever set the shop up had added — although a
 * product save accepts any photo the person may see.
 */
final class MediaPermissionsTest extends TestCase {

	/**
	 * The signed-in user's id, as the WP_User double has it.
	 */
	private const ME = 1;

	/**
	 * A shop with two photos: one the person uploaded, one somebody else did.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		Settings::flush();

		WP_Media_Test_State::add(
			301,
			'image/jpeg',
			array(
				'title'  => 'My mug',
				'author' => self::ME,
			)
		);
		WP_Media_Test_State::add(
			302,
			'image/jpeg',
			array(
				'title'  => 'Owner mug',
				'author' => 9,
			)
		);
	}

	/**
	 * A person may describe a photo they uploaded, and only theirs.
	 */
	public function test_a_store_manager_may_describe_their_own_uploads(): void {
		$this->assertTrue( Permissions::can( 'media.edit', 301 ) );
		$this->assertFalse( Permissions::can( 'media.edit', 302 ), 'Somebody else’s photo stays as it is.' );
		$this->assertFalse( Permissions::can( 'media.edit', 42 ), 'Only an attachment is a photo to describe.' );
	}

	/**
	 * Somebody WordPress lets edit a photo may describe it, whoever uploaded it.
	 */
	public function test_whoever_may_edit_a_photo_may_describe_it(): void {
		$GLOBALS['kzsm_test_object_caps']['edit_post'][302] = true;

		$this->assertTrue( Permissions::can( 'media.edit', 302 ) );
	}

	/**
	 * Without upload_files, not even their own.
	 */
	public function test_nobody_without_upload_files_may_describe_a_photo(): void {
		$GLOBALS['kzsm_test_caps'] = array_values( array_diff( $GLOBALS['kzsm_test_caps'], array( 'upload_files' ) ) );

		$this->assertFalse( Permissions::can( 'media.edit', 301 ) );
		$this->assertFalse( Permissions::can( 'media.edit' ) );
	}

	/**
	 * Describing a photo follows the same rule, and says so.
	 */
	public function test_describing_a_photo_follows_the_rule(): void {
		$uploader = new MediaUploader( new MediaPresenter() );

		$mine = $uploader->set_alt_text( 301, 'A blue mug on a sill' );

		$this->assertIsArray( $mine );
		$this->assertSame( 'A blue mug on a sill', WC_Test_State::$meta[301]['_wp_attachment_image_alt'] ?? null );

		$theirs = $uploader->set_alt_text( 302, 'Changed' );

		$this->assertInstanceOf( \WP_Error::class, $theirs );
		$this->assertSame( 'kzsm_cannot_edit_image', $theirs->get_error_code() );
		$this->assertArrayNotHasKey( '_wp_attachment_image_alt', WC_Test_State::$meta[302] ?? array() );
	}

	/**
	 * Each photo says whether it may be described, so the button can follow.
	 */
	public function test_each_photo_says_whether_it_may_be_described(): void {
		$presenter = new MediaPresenter();

		$this->assertTrue( $presenter->item( 301 )['canEdit'] );
		$this->assertFalse( $presenter->item( 302 )['canEdit'] );
	}

	/**
	 * The endpoint that describes a photo checks that photo before anything.
	 *
	 * Checked against the photo in the address, so a site's own rules about
	 * who may change which file are asked about the file itself.
	 */
	public function test_the_describe_endpoint_checks_the_photo_it_names(): void {
		$presenter = new MediaPresenter();

		( new \Kanzoo\StoreManager\Media\MediaController( new MediaLibrary( $presenter ), new MediaUploader( $presenter ) ) )->register_routes();

		$route = $GLOBALS['kzsm_test_routes']['/kanzoo-store-manager/v1/media/(?P<id>[\d]+)'] ?? array();
		$check = null;

		foreach ( $route as $endpoint ) {
			if ( is_array( $endpoint ) && \WP_REST_Server::EDITABLE === ( $endpoint['methods'] ?? '' ) ) {
				$check = $endpoint['permission_callback'];
			}
		}

		$this->assertIsCallable( $check );

		$request = new \WP_REST_Request( 'PATCH' );

		$request->set_param( 'id', 301 );
		$this->assertTrue( $check( $request ) );

		$request->set_param( 'id', 302 );
		$refused = $check( $request );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 403, $refused->get_error_data()['status'] ?? 0 );
	}

	/**
	 * Somebody who edits everybody's products sees everybody's photos.
	 *
	 * Product photos are usually uploaded by whoever set the shop up. Listing
	 * only the person's own left them nothing to choose from.
	 */
	public function test_the_picker_lists_every_photo_to_whoever_edits_all_products(): void {
		$library = new MediaLibrary( new MediaPresenter() );

		$this->assertSame( array( 301 ), array_column( $library->run()['items'], 'id' ), 'Without it, only their own.' );

		$GLOBALS['kzsm_test_caps'][] = 'edit_others_products';

		$this->assertSame( array( 302, 301 ), array_column( $library->run()['items'], 'id' ) );
		$this->assertArrayNotHasKey( 'author', \WP_Query::$last );
	}

	/**
	 * A shop whose administrator uploaded photos to a product nobody has
	 * published yet, and to a blog post nobody has published either.
	 *
	 * WordPress gives an uploaded file the status of the post it was
	 * uploaded to, so all of these are as private as their drafts, and
	 * reading somebody else's needs edit_others_posts, which the Store
	 * Manager role does not have.
	 */
	private function add_drafts_with_photos(): void {
		$draft = new \WC_Product_Simple( 500 );

		$draft->seed( 'status', 'draft' );
		WC_Test_State::$products[500] = $draft;

		$variation = new \WC_Product_Variation( 510 );

		$variation->seed( 'parent_id', 500 );
		WC_Test_State::$products[510] = $variation;

		WP_Media_Test_State::$posts[600] = array(
			'type'   => 'post',
			'status' => 'draft',
			'author' => 9,
		);

		// Each photo, and the post it was uploaded to.
		$uploads = array(
			501 => 500,
			502 => 500,
			511 => 510,
			601 => 600,
		);

		foreach ( $uploads as $id => $parent ) {
			WP_Media_Test_State::add(
				$id,
				'image/jpeg',
				array(
					'title'  => 'Draft photo ' . $id,
					'author' => 9,
					'parent' => $parent,
				)
			);
		}

		WP_Media_Test_State::add(
			503,
			'application/pdf',
			array(
				'title'  => 'Care sheet',
				'file'   => '/uploads/2026/09/care-sheet.pdf',
				'author' => 9,
				'parent' => 500,
			)
		);

		$GLOBALS['kzsm_test_caps'][] = 'edit_others_products';
	}

	/**
	 * The photos on a draft product the person may edit can be used on it.
	 *
	 * Opening the draft and adding one photo sends the whole gallery, the
	 * administrator's photos included. Refusing those left the draft
	 * impossible to finish, and the picker hid them.
	 */
	public function test_photos_on_a_draft_product_the_person_may_edit_can_be_used(): void {
		$this->add_drafts_with_photos();
		$GLOBALS['kzsm_test_object_caps']['edit_post'][500] = true;

		$this->assertFalse( current_user_can( 'read_post', 501 ), 'WordPress would not let them read it as such.' );

		$library = new MediaLibrary( new MediaPresenter() );

		$this->assertTrue( $library->validate_ids( array( 501, 502, 301 ) ) );
		$this->assertTrue( $library->validate_ids( array( 511 ) ), 'A variation\'s photo belongs to its product.' );
		$this->assertTrue( $library->validate_file_ids( array( 503 ), MediaLibrary::allowed_types( MediaLibrary::KIND_FILE ) ) );

		$listed = array_column( $library->run()['items'], 'id' );

		$this->assertContains( 501, $listed );
		$this->assertContains( 511, $listed );
	}

	/**
	 * Without permission to edit that product, they stay out of reach.
	 */
	public function test_photos_on_a_draft_product_the_person_may_not_edit_stay_private(): void {
		$this->add_drafts_with_photos();
		$GLOBALS['kzsm_test_object_caps']['edit_post'][500] = false;

		$library = new MediaLibrary( new MediaPresenter() );

		$this->assertInstanceOf( \WP_Error::class, $library->validate_ids( array( 501 ) ) );
		$this->assertInstanceOf( \WP_Error::class, $library->validate_ids( array( 511 ) ) );
		$this->assertNotContains( 501, array_column( $library->run()['items'], 'id' ) );
	}

	/**
	 * A photo uploaded to somebody else's unpublished blog post is still
	 * refused, and still not listed: only a product makes it the shop's.
	 */
	public function test_a_photo_on_an_unpublished_post_stays_private(): void {
		$this->add_drafts_with_photos();
		$GLOBALS['kzsm_test_caps'][] = 'edit_post';

		$library = new MediaLibrary( new MediaPresenter() );

		$refused = $library->validate_ids( array( 601 ) );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 'One of those images is not available to you.', $refused->get_error_message() );
		$this->assertNotContains( 601, array_column( $library->run()['items'], 'id' ) );
	}

	/**
	 * A photo the person may not see is never listed.
	 */
	public function test_a_photo_the_person_may_not_see_is_not_listed(): void {
		$GLOBALS['kzsm_test_caps'][]                        = 'edit_others_products';
		$GLOBALS['kzsm_test_object_caps']['read_post'][302] = false;

		$this->assertSame( array( 301 ), array_column( ( new MediaLibrary( new MediaPresenter() ) )->run()['items'], 'id' ) );
	}
}
