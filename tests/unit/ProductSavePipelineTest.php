<?php
/**
 * The order in which a product save checks and writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Fields\FieldDefinition;
use Kanzoo\StoreManager\Fields\FieldRegistry;
use Kanzoo\StoreManager\Fields\FieldValues;
use Kanzoo\StoreManager\Fields\ProductFieldProviderInterface;
use Kanzoo\StoreManager\Fields\Providers\MetaFieldProvider;
use Kanzoo\StoreManager\Integrations\Acf\AcfFieldProvider;
use Kanzoo\StoreManager\Modules\Products\AttributePresenter;
use Kanzoo\StoreManager\Modules\Products\ProductOptions;
use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Modules\Products\ProductQuery;
use Kanzoo\StoreManager\Modules\Products\ProductsController;
use Kanzoo\StoreManager\Modules\Products\ProductWriter;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Test_State;

/**
 * A save is checked in full before anything is written, and then either
 * happens or does not. These tests drive the products endpoint the way
 * WordPress does, against the WooCommerce and ACF doubles, and read back what
 * was stored.
 *
 * What they cannot show is a real database: these are the controller's rules,
 * tested end to end through the plugin's own code, not WooCommerce's.
 */
final class ProductSavePipelineTest extends TestCase {

	/**
	 * A provider that breaks when asked for its fields, when told to.
	 *
	 * @var ProductFieldProviderInterface
	 */
	private ProductFieldProviderInterface $breaking;

	/**
	 * Whether the breaking provider throws.
	 *
	 * @var bool
	 */
	public static bool $break = false;

	/**
	 * Whether the breaking provider throws every time it is asked about a
	 * stored product.
	 *
	 * @var bool
	 */
	public static bool $break_always = false;

	/**
	 * Reset every double and approve the ACF fields the tests use.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		\ACF_Test_State::reset();
		\WC_Test_State::$options['kzsm_settings'] = array();
		Settings::flush();
		self::$break        = false;
		self::$break_always = false;

		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products', 'publish_products', 'edit_post', 'delete_post', 'assign_product_terms' );

		\ACF_Test_State::$groups = array(
			array(
				'key'      => 'group_info',
				'title'    => 'Product Information',
				'location' => array(
					array(
						array(
							'param' => 'post_type',
							'value' => 'product',
						),
					),
				),
				'fields'   => array(
					array(
						'key'   => 'field_origin',
						'name'  => 'origin',
						'label' => 'Country of origin',
						'type'  => 'text',
					),
					array(
						'key'   => 'field_batch',
						'name'  => 'batch',
						'label' => 'Batch',
						'type'  => 'number',
						'min'   => 1,
					),
				),
			),
		);

		\acf_test_approve( array( 'field_origin', 'field_batch' ) );
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_caps'] );

		parent::tearDown();
	}

	/**
	 * The controller, wired the way the plugin wires it.
	 */
	private function controller(): ProductsController {
		$registry  = new FieldRegistry();
		$acf       = new AcfFieldProvider();
		$presenter = new ProductPresenter();

		$registry->add_provider( new MetaFieldProvider() );
		$registry->add_provider( $acf );
		$registry->add_section_source( array( $acf, 'register_sections' ) );

		$this->breaking = new class() implements ProductFieldProviderInterface {
			/** Provider id. */
			public function id(): string {
				return 'breaking';
			}

			/** Always present. */
			public function is_available(): bool {
				return true;
			}

			/**
			 * Throws when the test says so.
			 *
			 * @param int    $object_id Object id.
			 * @param string $scope     Scope.
			 *
			 * @throws \RuntimeException When the test asks it to break.
			 */
			public function get_fields( int $object_id = 0, string $scope = FieldDefinition::SCOPE_PRODUCT ): array {
				/*
				 * Once only. A failure that happened again at save time would
				 * be caught there too, and would hide a check that waved the
				 * save through; one that does not recur cannot hide it.
				 */
				if ( ProductSavePipelineTest::$break ) {
					ProductSavePipelineTest::$break = false;

					throw new \RuntimeException( 'A field plugin broke.' );
				}

				// Reading a stored product back, after it has been saved.
				if ( ProductSavePipelineTest::$break_always && $object_id > 0 ) {
					throw new \RuntimeException( 'A field plugin is broken.' );
				}

				return array();
			}

			/**
			 * Never called.
			 *
			 * @param int             $object_id Object id.
			 * @param FieldDefinition $field     Field.
			 */
			public function get_value( int $object_id, FieldDefinition $field ) {
				return '';
			}

			/**
			 * Never called.
			 *
			 * @param int             $object_id Object id.
			 * @param FieldDefinition $field     Field.
			 * @param mixed           $value     Value.
			 */
			public function save_value( int $object_id, FieldDefinition $field, $value ) {
				return true;
			}
		};

		$registry->add_provider( $this->breaking );

		return new ProductsController(
			new ProductQuery( $presenter ),
			new ProductWriter(),
			new ProductOptions( $presenter ),
			$presenter,
			new FieldValues( $registry ),
			new AttributePresenter()
		);
	}

	/**
	 * A request carrying a JSON body.
	 *
	 * @param array<string, mixed> $body Body.
	 * @param int                  $id   Product id, for an update.
	 */
	private function request( array $body, int $id = 0 ): \WP_REST_Request {
		$request = new \WP_REST_Request( $id ? 'PATCH' : 'POST', '/kanzoo-store-manager/v1/products' );

		$request->set_body( (string) wp_json_encode( $body ) );

		if ( $id ) {
			$request->set_param( 'id', $id );
		}

		return $request;
	}

	/**
	 * A stored simple product.
	 */
	private function stored(): \WC_Product {
		$product = new \WC_Product_Simple( 42 );

		$product->seed( 'name', 'Old name' );
		$product->seed( 'status', 'publish' );

		WC_Test_State::$products[42]   = $product;
		WC_Test_State::$type_terms[42] = 'simple';
		\ACF_Test_State::$post_types   = array( 42 => 'product' );
		\ACF_Test_State::$values       = array(
			'42:field_origin' => 'Portugal',
			'42:field_batch'  => '7',
		);

		return $product;
	}

	/**
	 * Every problem is reported at once, and nothing is created.
	 */
	public function test_a_create_with_problems_everywhere_reports_them_all_and_writes_nothing(): void {
		$before = WC_Test_State::$next_id;

		$result = $this->controller()->create_product(
			$this->request(
				array(
					'name'         => '',
					'customFields' => array( 'batch' => '0' ),
				)
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 422, $result->get_error_data()['status'] );
		$this->assertArrayHasKey( 'name', $result->get_error_data()['fields'] );
		$this->assertArrayHasKey( 'batch', $result->get_error_data()['customFields'], 'The custom field was checked before the product was made.' );
		$this->assertSame( $before, WC_Test_State::$next_id, 'No product was created.' );
		$this->assertSame( array(), \ACF_Test_State::$written_with );
	}

	/**
	 * A published create with custom fields is a draft until they are saved.
	 */
	public function test_a_published_create_is_a_draft_until_its_custom_fields_are_saved(): void {
		$result = $this->controller()->create_product(
			$this->request(
				array(
					'name'         => 'Linen apron',
					'status'       => 'publish',
					'customFields' => array( 'origin' => 'Portugal' ),
				)
			)
		);

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 201, $result->get_status() );

		$id      = (int) $result->get_data()['data']['id'];
		$product = WC_Test_State::$products[ $id ];

		$this->assertSame( array( 'draft', 'publish' ), $product->saved_statuses, 'Stored as a draft first, then published once complete.' );
		$this->assertSame( 'Portugal', \ACF_Test_State::$values[ $id . ':field_origin' ] );
	}

	/**
	 * A create whose custom field cannot be stored leaves nothing behind.
	 */
	public function test_a_create_whose_custom_field_fails_is_undone(): void {
		\ACF_Test_State::$refuse['field_origin'] = true;

		$result = $this->controller()->create_product(
			$this->request(
				array(
					'name'         => 'Linen apron',
					'status'       => 'publish',
					'customFields' => array( 'origin' => 'Portugal' ),
				)
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_not_created', $result->get_error_code() );
		$this->assertArrayHasKey( 'origin', $result->get_error_data()['customFields'] );
		$this->assertSame( array(), WC_Test_State::$products, 'The product made for this request was removed again.' );
	}

	/**
	 * A create undone because its custom field could not be stored takes
	 * away the tag it made, and leaves the tag that was already there.
	 */
	public function test_a_create_that_is_undone_takes_its_new_tags_with_it(): void {
		$GLOBALS['kzsm_test_caps'][] = 'manage_product_terms';

		WC_Test_State::add_term( 'product_tag', 21, 'linen' );

		\ACF_Test_State::$refuse['field_origin'] = true;

		$result = $this->controller()->create_product(
			$this->request(
				array(
					'name'         => 'Linen apron',
					'status'       => 'publish',
					'tags'         => array( 'linen', 'brand-new-tag' ),
					'customFields' => array( 'origin' => 'Portugal' ),
				)
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_not_created', $result->get_error_code() );
		$this->assertSame( array(), WC_Test_State::$products );
		$this->assertFalse( get_term_by( 'name', 'brand-new-tag', 'product_tag' ), 'The tag made for the product went with it.' );
		$this->assertInstanceOf( \WP_Term::class, get_term_by( 'name', 'linen', 'product_tag' ), 'A tag that was already there stays.' );
	}

	/**
	 * An update is all or nothing when a custom field fails.
	 */
	public function test_an_update_whose_custom_field_fails_changes_nothing(): void {
		$product = $this->stored();

		\ACF_Test_State::$refuse['field_batch'] = true;

		$result = $this->controller()->update_product(
			$this->request(
				array(
					'name'         => 'New name',
					'customFields' => array(
						'origin' => 'Spain',
						'batch'  => '9',
					),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_not_saved', $result->get_error_code() );
		$this->assertSame( 0, $product->save_count, 'The product itself was not written.' );
		$this->assertSame( 'Old name', $product->get_name() );
		$this->assertSame( 'Portugal', \ACF_Test_State::$values['42:field_origin'], 'The field written before the failure was put back.' );
	}

	/**
	 * When the product fails to save, its custom fields are put back.
	 *
	 * @dataProvider provide_product_failures
	 *
	 * @param string $how How the save fails.
	 */
	public function test_custom_fields_are_put_back_when_the_product_fails_to_save( string $how ): void {
		$this->stored();

		WC_Test_State::$fail_save = $how;

		$result = $this->controller()->update_product(
			$this->request(
				array(
					'name'         => 'New name',
					'customFields' => array( 'origin' => 'Spain' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'Portugal', \ACF_Test_State::$values['42:field_origin'] );
	}

	/**
	 * A save of custom fields alone saves the product too, so that its
	 * version moves; when that save fails the custom fields are put back just
	 * the same.
	 *
	 * @dataProvider provide_product_failures
	 *
	 * @param string $how How the save fails.
	 */
	public function test_custom_fields_saved_alone_are_put_back_when_the_product_fails_to_save( string $how ): void {
		$this->stored();

		WC_Test_State::$fail_save = $how;

		$result = $this->controller()->update_product( $this->request( array( 'customFields' => array( 'origin' => 'Spain' ) ), 42 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'Portugal', \ACF_Test_State::$values['42:field_origin'] );
	}

	/**
	 * The ways a product save can fail after its checks passed.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_product_failures(): array {
		return array(
			'refused by WooCommerce' => array( 'data' ),
			'no id came back'        => array( 'zero' ),
			'something unexpected'   => array( 'throw' ),
		);
	}

	/**
	 * A check that breaks refuses the save; it is not read as "no errors".
	 */
	public function test_a_broken_check_refuses_the_save(): void {
		$product = $this->stored();

		self::$break = true;

		$result = $this->controller()->update_product(
			$this->request(
				array(
					'name'         => 'New name',
					'customFields' => array( 'origin' => 'Spain' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 500, $result->get_error_data()['status'] );
		$this->assertStringNotContainsString( 'A field plugin broke', $result->get_error_message(), 'The technical detail stays in the log.' );
		$this->assertSame( 0, $product->save_count );
		$this->assertSame( array(), \ACF_Test_State::$written_with );
	}

	/**
	 * A save that happened is answered as one, even when the custom fields
	 * cannot be read back for the answer. A fatal error in its place would say
	 * the create failed, and trying again would make a second product.
	 */
	public function test_a_saved_product_is_answered_even_when_its_custom_fields_cannot_be_read(): void {
		self::$break_always = true;

		$result = $this->controller()->create_product( $this->request( array( 'name' => 'Linen apron' ) ) );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 201, $result->get_status() );

		$data = $result->get_data()['data'];

		$this->assertSame( 'Linen apron', $data['name'] );
		$this->assertTrue( $data['customFieldsUnavailable'] );
		$this->assertSame( array(), $data['customFields'], 'Nothing is offered that could be written blind.' );
		$this->assertCount( 1, WC_Test_State::$products );
	}

	/**
	 * A trashed product cannot be published straight out of the trash by an
	 * ordinary save, which would skip WordPress's own restore.
	 */
	public function test_a_trashed_product_cannot_be_changed(): void {
		$product = $this->stored();

		$product->seed( 'status', 'trash' );

		$result = $this->controller()->update_product( $this->request( array( 'status' => 'publish' ), 42 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 404, $result->get_error_data()['status'] );
		$this->assertSame( 0, $product->save_count );
		$this->assertSame( 'trash', $product->get_status() );
	}

	/**
	 * A stale screen cannot save its custom fields over newer work.
	 */
	public function test_a_custom_field_only_save_from_a_stale_screen_is_refused(): void {
		$this->stored();

		$result = $this->controller()->update_product(
			$this->request(
				array(
					'version'      => '1:stale',
					'customFields' => array( 'origin' => 'Spain' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_conflict', $result->get_error_code() );
		$this->assertSame( array(), \ACF_Test_State::$written_with );
	}

	/**
	 * Of two screens that loaded the same product, the one that saves its
	 * custom fields second is refused rather than writing over the first.
	 *
	 * A save of custom fields alone used to leave the product's version where
	 * it was, so the second screen still compared as unchanged and its value
	 * replaced the first without a word.
	 */
	public function test_a_custom_field_only_save_moves_the_version(): void {
		$loaded = ProductPresenter::version_token( $this->stored() );

		$first = $this->controller()->update_product(
			$this->request(
				array(
					'version'      => $loaded,
					'customFields' => array( 'origin' => 'Spain' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_REST_Response::class, $first );

		$version = $first->get_data()['data']['version'];

		$this->assertNotSame( $loaded, $version, 'The save moved the version.' );

		$second = $this->controller()->update_product(
			$this->request(
				array(
					'version'      => $loaded,
					'customFields' => array( 'origin' => 'France' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $second );
		$this->assertSame( 'kzsm_product_conflict', $second->get_error_code() );
		$this->assertSame( 'Spain', \ACF_Test_State::$values['42:field_origin'] );

		// The first screen carries on, on the version its save handed back.
		$again = $this->controller()->update_product(
			$this->request(
				array(
					'version'      => $version,
					'customFields' => array( 'origin' => 'Italy' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_REST_Response::class, $again );
		$this->assertSame( 'Italy', \ACF_Test_State::$values['42:field_origin'] );
	}

	/**
	 * A sale made while the editor was open does not refuse a price edit, but
	 * a save carrying custom fields is still held to the product's modified
	 * time: the token cannot vouch for them.
	 */
	public function test_a_sale_lets_a_price_edit_through_but_not_custom_fields(): void {
		$product = $this->stored();

		$product->seed( 'manage_stock', true );
		$product->seed( 'stock_quantity', 12 );
		$product->seed( 'regular_price', '20.00' );

		$token = ProductPresenter::version_token( $product );

		WC_Test_State::sell( $product, 1 );

		$held = $this->controller()->update_product(
			$this->request(
				array(
					'version'      => $token,
					'regularPrice' => '21.00',
					'customFields' => array( 'origin' => 'Spain' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $held );
		$this->assertSame( 'kzsm_product_conflict', $held->get_error_code() );
		$this->assertSame( array(), \ACF_Test_State::$written_with );

		$priced = $this->controller()->update_product(
			$this->request(
				array(
					'version'      => $token,
					'regularPrice' => '21.00',
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_REST_Response::class, $priced );
		$this->assertSame( '21', $product->get( 'regular_price' ) );
	}

	/**
	 * A tag nobody may create is refused before anything is written.
	 */
	public function test_a_tag_that_may_not_be_created_is_refused_before_anything_is_written(): void {
		$product = $this->stored();
		$before  = WC_Test_State::$next_id;

		$result = $this->controller()->update_product(
			$this->request(
				array(
					'name'         => 'New name',
					'tags'         => array( 'brand-new-tag' ),
					'customFields' => array( 'origin' => 'Spain' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'tags', $result->get_error_data()['fields'] );
		$this->assertSame( $before, WC_Test_State::$next_id, 'No tag was created.' );
		$this->assertSame( 0, $product->save_count );
		$this->assertSame( array(), \ACF_Test_State::$written_with, 'Refused in the check, before any custom field was written.' );
	}

	/**
	 * Tags made for a save that then fails are removed again.
	 *
	 * @dataProvider provide_quiet_failures
	 *
	 * @param string $how How the save fails.
	 */
	public function test_tags_made_for_a_failed_save_are_removed( string $how ): void {
		$this->stored();

		$GLOBALS['kzsm_test_caps'][] = 'manage_product_terms';
		WC_Test_State::$fail_save    = $how;

		$result = $this->controller()->update_product(
			$this->request(
				array(
					'tags' => array( 'summer-sale' ),
				),
				42
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertFalse( get_term_by( 'name', 'summer-sale', 'product_tag' ), 'The tag made for the failed save is gone.' );
	}

	/**
	 * The ways a save fails that the writer itself answers for.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_quiet_failures(): array {
		return array(
			'refused by WooCommerce' => array( 'data' ),
			'no id came back'        => array( 'zero' ),
		);
	}
}
