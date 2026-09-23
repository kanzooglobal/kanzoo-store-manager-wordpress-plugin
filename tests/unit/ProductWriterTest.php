<?php
/**
 * Product writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Modules\Products\ProductWriter;
use PHPUnit\Framework\TestCase;
use WC_Product;
use WC_Product_Simple;
use WC_Test_State;

/**
 * The product editor's central promise is that saving it changes what the
 * person edited and nothing else. A merchant's gallery, attributes, shipping
 * class, visibility and every third-party plugin's metadata all depend on it,
 * and none of them are visible on the screen that could destroy them.
 *
 * These tests assert the property directly, by checking the change set the CRUD
 * object accumulates — which is exactly what WooCommerce writes.
 */
final class ProductWriterTest extends TestCase {

	/**
	 * Writer under test.
	 *
	 * @var ProductWriter
	 */
	private ProductWriter $writer;

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::add_term( 'product_cat', 11, 'Homeware' );
		WC_Test_State::add_term( 'product_cat', 12, 'Ceramics' );
		WC_Test_State::add_term( 'product_tag', 21, 'linen' );

		$this->writer = new ProductWriter();
	}

	/**
	 * A saved product with known values, as if loaded from the store.
	 *
	 * @param array<string, mixed> $overrides Property overrides.
	 */
	private function existing_product( array $overrides = array() ): WC_Product {
		$product = new WC_Product_Simple( 42 );

		$defaults = array(
			'name'              => 'Hand-thrown mug',
			'status'            => 'publish',
			'description'       => '<p>The full description.</p>',
			'short_description' => 'A short note.',
			'regular_price'     => '20.00',
			'sale_price'        => '',
			'sku'               => 'MUG-1',
			'manage_stock'      => true,
			'stock_quantity'    => 12,
			'stock_status'      => 'instock',
			'backorders'        => 'no',
			'category_ids'      => array( 11 ),
			'tag_ids'           => array( 21 ),
		);

		foreach ( array_merge( $defaults, $overrides ) as $prop => $value ) {
			$product->seed( $prop, $value );
		}

		WC_Test_State::$products[42]   = $product;
		WC_Test_State::$type_terms[42] = 'simple';
		WC_Test_State::$skus['MUG-1']  = 42;

		return $product;
	}

	/**
	 * A request carrying one field changes that field and no other.
	 *
	 * This is the whole point of the editor, asserted against the change set
	 * WooCommerce would actually write.
	 */
	public function test_a_single_field_change_touches_only_that_field(): void {
		$product = $this->existing_product();

		$result = $this->writer->update( $product, array( 'salePrice' => '15.00' ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( array( 'sale_price' ), array_keys( $product->get_changes() ) );
		$this->assertSame( '15', $product->get( 'sale_price' ) );
		$this->assertSame( '<p>The full description.</p>', $product->get( 'description' ), 'The description must be untouched.' );
		$this->assertSame( array( 11 ), $product->get( 'category_ids' ), 'Categories must be untouched.' );
	}

	/**
	 * Fields the editor does not manage are ignored however they are submitted.
	 *
	 * @dataProvider provide_unmanaged_fields
	 *
	 * @param string $key     Field an attacker might try.
	 * @param mixed  $value   Value they might send.
	 * @param string $because Why it must not land.
	 */
	public function test_unmanaged_fields_never_reach_a_setter( string $key, $value, string $because ): void {
		$product = $this->existing_product();

		$this->writer->update(
			$product,
			array(
				$key   => $value,
				'name' => 'Still fine',
			),
			''
		);

		$this->assertSame( array( 'name' ), array_keys( $product->get_changes() ), $because );
	}

	/**
	 * Fields outside the allow-list.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function provide_unmanaged_fields(): array {
		return array(
			'product type'       => array( 'type', 'variable', 'Changing the type would orphan every variation.' ),
			'featured'           => array( 'featured', true, 'Featuring a product is not this screen to decide.' ),
			'catalog visibility' => array( 'catalog_visibility', 'hidden', 'Visibility lives in a taxonomy shared with rating terms.' ),
			'gallery'            => array( 'gallery_image_ids', array( 1, 2 ), 'The gallery is Phase 3 and is not managed here.' ),
			'image'              => array( 'image_id', 99, 'The featured image is Phase 3.' ),
			'attributes'         => array( 'attributes', array( 'pa_colour' => 'red' ), 'Attributes are Phase 4.' ),
			'shipping class'     => array( 'shipping_class_id', 7, 'Shipping class is not on this screen.' ),
			'menu order'         => array( 'menu_order', 5, 'Ordering is not this screen to change.' ),
			'downloads'          => array( 'downloads', array( 'a' => 'b' ), 'Downloadable files are not managed here.' ),
			'arbitrary meta'     => array( 'meta_data', array( '_secret' => 'x' ), 'Arbitrary metadata must never be writable.' ),
			'snake case variant' => array( 'sale_price', '1.00', 'The write contract is camel case; a snake case key is not a field.' ),
		);
	}

	/**
	 * An empty category list clears categories, because that is what it means.
	 */
	public function test_an_empty_category_list_clears_categories(): void {
		$product = $this->existing_product();

		$this->writer->update( $product, array( 'categories' => array() ), '' );

		$this->assertSame( array(), $product->get( 'category_ids' ) );
		$this->assertArrayHasKey( 'category_ids', $product->get_changes() );
	}

	/**
	 * Omitting categories leaves them alone, which is the other half of the
	 * same distinction and the one that destroys data when it is wrong.
	 */
	public function test_omitting_categories_leaves_them_alone(): void {
		$product = $this->existing_product();

		$this->writer->update( $product, array( 'name' => 'Renamed' ), '' );

		$this->assertSame( array( 11 ), $product->get( 'category_ids' ) );
		$this->assertArrayNotHasKey( 'category_ids', $product->get_changes() );
	}

	/**
	 * A sale runs from the start of its first day to the end of its last.
	 */
	public function test_sale_dates_cover_whole_days(): void {
		$product = $this->existing_product();

		$this->writer->update(
			$product,
			array(
				'salePrice' => '15.00',
				'saleFrom'  => '2026-10-01',
				'saleTo'    => '2026-10-31',
			),
			''
		);

		$this->assertSame( '2026-10-01 00:00:00', $product->get( 'date_on_sale_from' ) );
		$this->assertSame( '2026-10-31 23:59:59', $product->get( 'date_on_sale_to' ), 'A bare end date would finish the sale a day early.' );
	}

	/**
	 * Clearing a schedule clears it, rather than writing a zero date.
	 */
	public function test_clearing_a_sale_schedule(): void {
		$product = $this->existing_product(
			array(
				'sale_price'        => '15.00',
				'date_on_sale_from' => '2026-10-01 00:00:00',
				'date_on_sale_to'   => '2026-10-31 23:59:59',
			)
		);

		$this->writer->update(
			$product,
			array(
				'saleFrom' => '',
				'saleTo'   => '',
			),
			''
		);

		$this->assertNull( $product->get( 'date_on_sale_from' ) );
		$this->assertNull( $product->get( 'date_on_sale_to' ) );
	}

	/**
	 * Values that would quietly produce a nonsense product are refused with a
	 * message attached to the field that caused them.
	 *
	 * @dataProvider provide_invalid_payloads
	 *
	 * @param array<string, mixed> $payload Submitted fields.
	 * @param string               $field   Field the error must land on.
	 */
	public function test_invalid_values_are_refused_against_their_field( array $payload, string $field ): void {
		$product = $this->existing_product();

		$result = $this->writer->update( $product, $payload, '' );

		$this->assertInstanceOf( \WP_Error::class, $result );

		$data = $result->get_error_data();

		$this->assertSame( 422, $data['status'] );
		$this->assertArrayHasKey( $field, $data['fields'] );
		$this->assertSame( array(), $product->get_changes(), 'Nothing may be written when validation fails.' );
	}

	/**
	 * Invalid payloads.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function provide_invalid_payloads(): array {
		return array(
			'empty name'          => array( array( 'name' => '   ' ), 'name' ),
			'price is words'      => array( array( 'regularPrice' => 'free' ), 'regularPrice' ),
			'negative price'      => array( array( 'regularPrice' => '-5' ), 'regularPrice' ),
			'sale above regular'  => array( array( 'salePrice' => '25.00' ), 'salePrice' ),
			'sale equals regular' => array( array( 'salePrice' => '20.00' ), 'salePrice' ),
			'sale ends first'     => array(
				array(
					'saleFrom' => '2026-10-31',
					'saleTo'   => '2026-10-01',
				),
				'saleTo',
			),
			'impossible date'     => array( array( 'saleFrom' => '2026-02-30' ), 'saleFrom' ),
			'fractional stock'    => array( array( 'stockQuantity' => '4.5' ), 'stockQuantity' ),
			'unknown status'      => array( array( 'status' => 'trash' ), 'status' ),
			'unknown backorder'   => array( array( 'backorders' => 'sometimes' ), 'backorders' ),
			'category elsewhere'  => array( array( 'categories' => array( 999 ) ), 'categories' ),
		);
	}

	/**
	 * A SKU another product already uses is refused rather than swallowed.
	 */
	public function test_duplicate_sku_is_refused(): void {
		$this->existing_product();
		WC_Test_State::$skus['TAKEN'] = 7;

		$product = WC_Test_State::$products[42];
		$result  = $this->writer->update( $product, array( 'sku' => 'TAKEN' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'sku', $result->get_error_data()['fields'] );
	}

	/**
	 * Publishing is a capability of its own, even for someone who may edit.
	 */
	public function test_publishing_requires_the_publish_capability(): void {
		$product                   = $this->existing_product( array( 'status' => 'draft' ) );
		$GLOBALS['kzsm_test_caps'] = array( 'edit_products' );

		$result = $this->writer->update( $product, array( 'status' => 'publish' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'status', $result->get_error_data()['fields'] );
		$this->assertSame( 'draft', $product->get( 'status' ) );
	}

	/**
	 * A product whose type WooCommerce cannot currently load is not written at
	 * all. Saving it would rewrite its type term and strip it of everything
	 * that type owns.
	 */
	public function test_a_product_of_an_unloadable_type_is_refused(): void {
		$product = $this->existing_product();

		// The stored term says subscription; the loaded object says simple,
		// which is what happens when the plugin registering it is inactive.
		WC_Test_State::$type_terms[42] = 'subscription';

		$result = $this->writer->update( $product, array( 'name' => 'Renamed' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_type_unavailable', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( array(), $product->get_changes() );
	}

	/**
	 * A product that moved since the editor loaded it is not overwritten.
	 */
	public function test_a_stale_version_is_refused(): void {
		$product = $this->existing_product();

		$result = $this->writer->update( $product, array( 'name' => 'Renamed' ), '1700000000:12' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_conflict', $result->get_error_code() );
		$this->assertSame( array(), $product->get_changes() );
	}

	/**
	 * Stock sold since the editor loaded does not block an unrelated save, but
	 * does block one that would write a stale quantity over it.
	 *
	 * A sale saves the product — wc_update_product_stock() writes the quantity
	 * and then calls save(), which writes the modified time — so the time in
	 * the token moves with every sale. A price edit made while somebody bought
	 * the product used to be refused as a conflict.
	 */
	public function test_stock_sold_meanwhile_blocks_only_a_stock_write(): void {
		$saves = array(
			'regularPrice'  => '24.00',
			'description'   => '<p>Now glazed.</p>',
			'name'          => 'Renamed',
			'backorders'    => 'notify',
			'stockQuantity' => '12',
			'manageStock'   => false,
			'stockStatus'   => 'outofstock',
		);

		foreach ( $saves as $field => $value ) {
			WC_Test_State::reset();

			$product = $this->existing_product();
			$token   = ProductPresenter::version_token( $product );

			WC_Test_State::sell( $product, 6 );

			$this->assertNotSame( explode( ':', $token )[0], explode( ':', ProductPresenter::version_token( $product ) )[0], 'The sale saved the product.' );

			$result = $this->writer->update( $product, array( $field => $value ), $token );

			if ( in_array( $field, array( 'stockQuantity', 'manageStock', 'stockStatus' ), true ) ) {
				$this->assertInstanceOf( \WP_Error::class, $result, 'A stock write over the sale is refused: ' . $field );
				$this->assertSame( 'kzsm_product_conflict', $result->get_error_code() );
				$this->assertSame( 6, $product->get( 'stock_quantity' ) );
			} else {
				$this->assertInstanceOf( WC_Product::class, $result, 'An unrelated save goes through: ' . $field );
			}
		}
	}

	/**
	 * Somebody else's edit still refuses the save, sale or no sale.
	 */
	public function test_an_edit_made_elsewhere_refuses_a_save_built_before_it(): void {
		$product = $this->existing_product();
		$token   = ProductPresenter::version_token( $product );

		// Somebody else changes the price, and then a customer buys one.
		$this->writer->update( $product, array( 'regularPrice' => '22.00' ), ProductPresenter::version_token( $product ) );
		WC_Test_State::sell( $product, 1 );

		$result = $this->writer->update( $product, array( 'description' => '<p>Mine.</p>' ), $token );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_conflict', $result->get_error_code() );
		$this->assertSame( '<p>The full description.</p>', $product->get( 'description' ) );
	}

	/**
	 * A save carrying custom fields is held to the modified time.
	 *
	 * The token does not cover custom fields, so it cannot vouch that a sale
	 * was the only thing that happened; somebody may have changed one.
	 */
	public function test_a_save_carrying_custom_fields_is_held_to_the_modified_time(): void {
		$product = $this->existing_product();
		$token   = ProductPresenter::version_token( $product );

		WC_Test_State::sell( $product, 1 );

		$result = $this->writer->update(
			$product,
			array(
				'name'         => 'Renamed',
				'customFields' => array( 'origin' => 'Spain' ),
			),
			$token
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_conflict', $result->get_error_code() );
	}

	/**
	 * The version a save hands back lets the same screen save again.
	 *
	 * The data store writes a save's modified time to the database and not
	 * to the object it saved, so the product is read back before its version
	 * is taken. Taken from the object that was saved, it would describe the
	 * product as it was loaded, and a second stock count from the same screen
	 * would be refused as somebody else's change.
	 */
	public function test_the_version_a_save_hands_back_lets_the_next_stock_save_through(): void {
		$product = $this->existing_product();
		$saved   = $this->writer->update( $product, array( 'stockQuantity' => '10' ), ProductPresenter::version_token( $product ) );

		$this->assertInstanceOf( WC_Product::class, $saved );

		// Taken as the reply is built, before anything reads the product again.
		$version = ProductPresenter::version_token( $saved );
		$next    = $this->writer->update( wc_get_product( 42 ), array( 'stockQuantity' => '14' ), $version );

		$this->assertInstanceOf( WC_Product::class, $next, 'Nobody else changed the product between the two saves.' );
		$this->assertSame( 14, $next->get( 'stock_quantity' ) );
	}

	/**
	 * A token from a screen opened before tokens carried their third part is
	 * compared as it was then.
	 */
	public function test_a_two_part_token_from_an_open_screen_behaves_as_before(): void {
		$cases = array(
			'nothing has moved'           => array( array( 'stockQuantity' => '11' ), '1700000000:12', true ),
			'only the stock moved'        => array( array( 'name' => 'Renamed' ), '1700000000:15', true ),
			'the stock moved under stock' => array( array( 'stockQuantity' => '9' ), '1700000000:15', false ),
			'the product was saved since' => array( array( 'name' => 'Renamed' ), '1690000000:12', false ),
		);

		foreach ( $cases as $case => list( $fields, $token, $accepted ) ) {
			WC_Test_State::reset();

			$product = $this->existing_product( array( 'date_modified' => new \WC_DateTime( '@1700000000' ) ) );
			$result  = $this->writer->update( $product, $fields, $token );

			$this->assertSame( $accepted, ! is_wp_error( $result ), $case );
		}
	}

	/**
	 * Descriptions are filtered, because the role deliberately lacks the
	 * capability to post unfiltered markup.
	 */
	public function test_descriptions_are_filtered(): void {
		$product = $this->existing_product();

		$this->writer->update(
			$product,
			array( 'description' => '<p>Fine</p><script>alert(1)</script>' ),
			''
		);

		$this->assertSame( '<p>Fine</p>', $product->get( 'description' ) );
	}

	/**
	 * A new tag is created; an existing one is reused rather than duplicated.
	 */
	public function test_tags_resolve_by_name(): void {
		$product = $this->existing_product();

		$this->writer->update( $product, array( 'tags' => array( 'linen', 'summer' ) ), '' );

		$ids = $product->get( 'tag_ids' );

		$this->assertContains( 21, $ids, 'An existing tag keeps its id.' );
		$this->assertCount( 2, $ids );
	}

	/**
	 * Undoing a create removes the tags that create made, and no others:
	 * not the ones that were already there, and not the ones another create
	 * made for a product that stays.
	 */
	public function test_undoing_a_create_removes_only_the_tags_it_made(): void {
		$kept    = $this->writer->create(
			array(
				'name' => 'Linen apron',
				'tags' => array( 'aprons' ),
			)
		);
		$undone  = $this->writer->create(
			array(
				'name' => 'Linen cloth',
				'tags' => array( 'linen', 'cloths' ),
			)
		);
		$removed = $this->writer->discard_created( $undone );

		$this->assertInstanceOf( WC_Product::class, $kept );
		$this->assertTrue( $removed );
		$this->assertFalse( get_term_by( 'name', 'cloths', 'product_tag' ), 'The tag the undone create made is gone.' );
		$this->assertInstanceOf( \WP_Term::class, get_term_by( 'name', 'linen', 'product_tag' ), 'A tag that was already there stays.' );
		$this->assertInstanceOf( \WP_Term::class, get_term_by( 'name', 'aprons', 'product_tag' ), 'The tag of a product that stays, stays.' );
	}

	/**
	 * A create that cannot be undone keeps its tags, because the draft it
	 * leaves behind still uses them.
	 */
	public function test_a_create_that_cannot_be_undone_keeps_its_tags(): void {
		$created = $this->writer->create(
			array(
				'name' => 'Linen cloth',
				'tags' => array( 'cloths' ),
			)
		);

		$this->assertInstanceOf( WC_Product::class, $created );

		$stuck = new class( $created->get_id() ) extends \WC_Product_Simple {
			/**
			 * A delete WooCommerce refused.
			 *
			 * @param bool $force Whether to delete permanently.
			 */
			public function delete( bool $force = false ): bool {
				return false;
			}
		};

		$this->assertFalse( $this->writer->discard_created( $stuck ) );
		$this->assertInstanceOf( \WP_Term::class, get_term_by( 'name', 'cloths', 'product_tag' ) );
	}

	/**
	 * Someone who cannot create terms is told, rather than silently losing the
	 * tag they typed.
	 */
	public function test_a_new_tag_without_permission_is_reported(): void {
		$product                   = $this->existing_product();
		$GLOBALS['kzsm_test_caps'] = array( 'edit_products', 'publish_products' );

		$result = $this->writer->update( $product, array( 'tags' => array( 'brand new tag' ) ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'tags', $result->get_error_data()['fields'] );
	}

	/**
	 * A request with nothing in it is a no-op rather than an error or a write.
	 */
	public function test_an_empty_payload_writes_nothing(): void {
		$product = $this->existing_product();

		$result = $this->writer->update( $product, array( 'somethingElse' => 1 ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( array(), $product->get_changes() );
		$this->assertSame( 0, $product->save_count, 'Nothing to save means no save.' );
	}

	/**
	 * Creating a product requires a name.
	 */
	public function test_creating_without_a_name_is_refused(): void {
		$result = $this->writer->create( array( 'regularPrice' => '10.00' ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'name', $result->get_error_data()['fields'] );
	}

	/**
	 * A variation is not a product this editor may act on.
	 *
	 * A variation is a `product_variation` post, `WC_Product_Variation` extends
	 * `WC_Product`, and WooCommerce registers that post type with
	 * `capability_type` set to `product` — so a variation id passes both the
	 * instance check and the capability check. Without a guard, trashing one
	 * would remove a single option from its parent and leave a variable product
	 * quietly missing a size.
	 */
	public function test_a_variation_cannot_be_trashed_through_the_product_writer(): void {
		$variation = new \WC_Product_Variation( 101 );

		WC_Test_State::$products[101] = $variation;

		$result = $this->writer->trash( $variation );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_type_unavailable', $result->get_error_code() );
		$this->assertArrayHasKey( 101, WC_Test_State::$products, 'The variation must still exist.' );
	}

	/**
	 * A copy keeps the sale schedule alongside the sale price.
	 *
	 * An expired sale still has its price stored until WooCommerce's daily cron
	 * clears it. A copy that kept the price and lost the dates would never come
	 * off sale.
	 */
	public function test_a_copy_keeps_the_sale_schedule_with_the_sale_price(): void {
		$product = $this->existing_product(
			array(
				'sale_price'        => '15.00',
				'date_on_sale_from' => '2025-11-24 00:00:00',
				'date_on_sale_to'   => '2025-11-30 23:59:59',
			)
		);

		$copy = $this->writer->duplicate( $product );

		$this->assertSame( '15.00', $copy->get( 'sale_price' ) );
		$this->assertSame( '2025-11-24 00:00:00', $copy->get( 'date_on_sale_from' ) );
		$this->assertSame( '2025-11-30 23:59:59', $copy->get( 'date_on_sale_to' ), 'Without the end date the copy would be on sale forever.' );
	}

	/**
	 * More categories than the writer will store is refused, not trimmed.
	 *
	 * Truncating would leave the merchant looking at a product they had just
	 * saved with categories silently missing from it.
	 */
	public function test_too_many_categories_is_refused_rather_than_trimmed(): void {
		$product = $this->existing_product();

		$result = $this->writer->update( $product, array( 'categories' => range( 1, 120 ) ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'categories', $result->get_error_data()['fields'] );
		$this->assertSame( array( 11 ), $product->get( 'category_ids' ), 'Nothing may be written.' );
	}

	/**
	 * Filing a product under categories is a capability of its own, which a
	 * site owner can withhold from a role that may still edit products.
	 *
	 * @dataProvider provide_term_fields
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Submitted value.
	 */
	public function test_assigning_terms_requires_the_capability( string $field, $value ): void {
		$product = $this->existing_product();

		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products', 'publish_products', 'manage_product_terms' );

		$result = $this->writer->update( $product, array( $field => $value ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( $field, $result->get_error_data()['fields'] );
		$this->assertSame( array(), $product->get_changes() );
	}

	/**
	 * Term fields.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function provide_term_fields(): array {
		return array(
			'categories' => array( 'categories', array( 12 ) ),
			'tags'       => array( 'tags', array( 'linen' ) ),
		);
	}

	/**
	 * A copy is a draft without a SKU, so it cannot go on sale by accident or
	 * collide with the original.
	 */
	public function test_a_copy_is_a_draft_without_a_sku(): void {
		$product = $this->existing_product();

		$copy = $this->writer->duplicate( $product );

		$this->assertInstanceOf( WC_Product::class, $copy );
		$this->assertSame( 'draft', $copy->get( 'status' ) );
		$this->assertSame( '', $copy->get( 'sku' ) );
		$this->assertStringContainsString( 'Hand-thrown mug', $copy->get( 'name' ) );
		$this->assertNotSame( 42, $copy->get_id() );
	}

	/**
	 * A product photo may only be an image the person can actually use.
	 *
	 * Attachment ids are sequential and not secret, so without this an edit
	 * could point a product at any post on the site.
	 */
	public function test_a_featured_image_must_be_an_image_attachment(): void {
		WC_Test_State::$attachments[500] = 'image/jpeg';
		WC_Test_State::$attachments[501] = 'application/pdf';

		$product = $this->existing_product();

		$accepted = $this->writer->update( $product, array( 'imageId' => 500 ), '' );
		$this->assertInstanceOf( WC_Product::class, $accepted );
		$this->assertSame( 500, $product->get( 'image_id' ) );

		foreach ( array( 501, 9999, 42 ) as $rejected ) {
			$fresh  = $this->existing_product();
			$result = $this->writer->update( $fresh, array( 'imageId' => $rejected ), '' );

			$this->assertInstanceOf( \WP_Error::class, $result, 'Id ' . $rejected . ' should be refused.' );
			$this->assertArrayHasKey( 'imageId', $result->get_error_data()['fields'] ?? array() );
		}
	}

	/**
	 * Clearing the featured image stores nothing rather than the id zero,
	 * which would leave a thumbnail reference pointing at no attachment.
	 */
	public function test_clearing_the_featured_image_stores_an_empty_value(): void {
		$product = $this->existing_product( array( 'image_id' => 500 ) );

		$result = $this->writer->update( $product, array( 'imageId' => 0 ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( '', $product->get( 'image_id' ) );
	}

	/**
	 * A gallery is a list of distinct, usable images and nothing else.
	 */
	public function test_the_gallery_refuses_duplicates_and_unusable_ids(): void {
		WC_Test_State::$attachments[500] = 'image/jpeg';
		WC_Test_State::$attachments[502] = 'image/png';

		$accepted = $this->existing_product();
		$result   = $this->writer->update( $accepted, array( 'galleryIds' => array( 500, 502 ) ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( array( 500, 502 ), $accepted->get( 'gallery_image_ids' ) );

		// The same photo twice is not a refusal: the repeat carries nothing,
		// so it collapses. A list cut short would lose photos, so it does not.
		$repeated = $this->existing_product();
		$this->writer->update( $repeated, array( 'galleryIds' => array( 500, 502, 500 ) ), '' );
		$this->assertSame( array( 500, 502 ), $repeated->get( 'gallery_image_ids' ) );

		$cases = array(
			'not an image' => array( 500, 42 ),
			'too many'     => range( 500, 500 + ProductWriter::MAX_GALLERY ),
		);

		foreach ( $cases as $label => $ids ) {
			$fresh  = $this->existing_product();
			$result = $this->writer->update( $fresh, array( 'galleryIds' => $ids ), '' );

			$this->assertInstanceOf( \WP_Error::class, $result, $label . ' should be refused.' );
			$this->assertArrayHasKey( 'galleryIds', $result->get_error_data()['fields'] ?? array() );
			$this->assertArrayNotHasKey( 'gallery_image_ids', $fresh->get_changes(), $label . ' should not have been written.' );
		}
	}

	/**
	 * A draft's gallery can be saved with the photos already on it.
	 *
	 * An administrator made the draft in wp-admin and uploaded photos to it,
	 * so WordPress treats those photos as private as the draft. A Store
	 * Manager who adds one photo of their own sends the whole gallery, and
	 * refusing the administrator's photos made the draft impossible to finish.
	 */
	public function test_a_drafts_gallery_keeps_the_photos_uploaded_to_it(): void {
		$product = $this->existing_product( array( 'status' => 'draft' ) );

		foreach ( array( 501, 502, 503 ) as $id ) {
			\WP_Media_Test_State::add(
				$id,
				'image/jpeg',
				array(
					'author' => 9,
					'parent' => 42,
				)
			);
		}

		\WP_Media_Test_State::add( 504, 'image/jpeg', array( 'author' => 1 ) );

		$GLOBALS['kzsm_test_caps'][]                       = 'edit_others_products';
		$GLOBALS['kzsm_test_object_caps']['edit_post'][42] = true;

		$result = $this->writer->update( $product, array( 'galleryIds' => array( 501, 502, 503, 504 ) ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( array( 501, 502, 503, 504 ), $product->get( 'gallery_image_ids' ) );
	}

	/**
	 * A save that does not mention the images leaves them alone. This is the
	 * same promise every other unsent field gets, and the one that matters
	 * most here: a gallery is not visible from the screen that could clear it.
	 */
	public function test_a_save_that_omits_the_images_leaves_them_alone(): void {
		$product = $this->existing_product(
			array(
				'image_id'          => 500,
				'gallery_image_ids' => array( 501, 502 ),
			)
		);

		$this->writer->update( $product, array( 'name' => 'Renamed' ), '' );

		$changes = $product->get_changes();

		$this->assertArrayNotHasKey( 'image_id', $changes );
		$this->assertArrayNotHasKey( 'gallery_image_ids', $changes );
		$this->assertSame( 500, $product->get( 'image_id' ) );
		$this->assertSame( array( 501, 502 ), $product->get( 'gallery_image_ids' ) );
	}

	/**
	 * A copy points at the same photographs rather than duplicating the files.
	 */
	public function test_a_copy_shares_the_original_photographs(): void {
		$product = $this->existing_product(
			array(
				'image_id'          => 500,
				'gallery_image_ids' => array( 501, 502 ),
			)
		);

		$copy = $this->writer->duplicate( $product );

		$this->assertInstanceOf( WC_Product::class, $copy );
		$this->assertSame( 500, $copy->get( 'image_id' ) );
		$this->assertSame( array( 501, 502 ), $copy->get( 'gallery_image_ids' ) );
	}
}
