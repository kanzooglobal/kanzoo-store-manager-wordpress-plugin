<?php
/**
 * Stock writes.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Inventory\InventoryWriter;
use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use PHPUnit\Framework\TestCase;
use WC_Product;
use WC_Product_Simple;
use WC_Test_State;

/**
 * The stock screen is used with a tablet while walking shelves, which makes it
 * the screen most likely to be open for a long time while the store keeps
 * selling. Two properties matter more here than anywhere else: it must reach
 * nothing but stock, and it must refuse a save built on numbers that have since
 * moved.
 */
final class InventoryWriterTest extends TestCase {

	/**
	 * Writer under test.
	 *
	 * @var InventoryWriter
	 */
	private InventoryWriter $writer;

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();

		$this->writer = new InventoryWriter();
	}

	/**
	 * A product with known stock, as if loaded from the store.
	 *
	 * @param array<string, mixed> $overrides Property overrides.
	 */
	private function product( array $overrides = array() ): WC_Product {
		$product = new WC_Product_Simple( 42 );

		$defaults = array(
			'name'             => 'Hand-thrown mug',
			'regular_price'    => '20.00',
			'sku'              => 'WS-0042',
			'manage_stock'     => true,
			'stock_quantity'   => 5,
			'stock_status'     => 'instock',
			'low_stock_amount' => '',
			'date_modified'    => new \WC_DateTime( '@1700000000' ),
		);

		foreach ( array_merge( $defaults, $overrides ) as $key => $value ) {
			$product->seed( $key, $value );
		}

		WC_Test_State::$products[42] = $product;

		return $product;
	}

	/**
	 * Only stock fields are ever written.
	 *
	 * This screen is reachable from a tablet on a shop floor. Nothing about the
	 * product beyond its stock should be changeable from there, whatever a
	 * request happens to carry.
	 */
	public function test_nothing_but_stock_is_written(): void {
		$product = $this->product();

		$this->writer->update(
			$product,
			array(
				'stockQuantity' => '9',
				'name'          => 'Renamed from the shop floor',
				'regularPrice'  => '1.00',
				'status'        => 'draft',
				'sku'           => 'STOLEN',
				'categories'    => array( 11 ),
			),
			''
		);

		$this->assertSame( array( 'stock_quantity' ), array_keys( $product->get_changes() ) );
		$this->assertSame( 'Hand-thrown mug', $product->get( 'name' ) );
		$this->assertSame( '20.00', $product->get( 'regular_price' ) );
		$this->assertSame( 'WS-0042', $product->get( 'sku' ) );
	}

	/**
	 * A save built on a stale copy is refused, whatever it is changing.
	 *
	 * Stricter than the product editor, and deliberately: every field here is a
	 * stock field, and a sale moves stock. A stock take that silently undid
	 * three sales would be worse than one that asks again.
	 */
	public function test_any_disagreement_in_the_token_refuses_the_save(): void {
		$product = $this->product();
		$stale   = ProductPresenter::version_token( $product );

		WC_Test_State::sell( $product, 2 );

		$result = $this->writer->update( $product, array( 'stockQuantity' => '9' ), $stale );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_stock_conflict', $result->get_error_code() );
		$this->assertSame( array(), $product->get_changes() );
		$this->assertSame( 3, $product->get( 'stock_quantity' ) );
	}

	/**
	 * A line drawn before tokens carried their third part still saves when
	 * nothing has moved, and is still refused when something has.
	 */
	public function test_a_two_part_token_from_an_open_screen_behaves_as_before(): void {
		$product = $this->product();

		$this->assertInstanceOf( WC_Product::class, $this->writer->update( $product, array( 'stockQuantity' => '9' ), '1700000000:5' ) );

		WC_Test_State::reset();

		$product = $this->product();

		$this->assertInstanceOf( \WP_Error::class, $this->writer->update( $product, array( 'stockQuantity' => '9' ), '1700000000:4' ) );
	}

	/**
	 * The matching token goes through.
	 */
	public function test_a_current_token_is_accepted(): void {
		$product = $this->product();

		$result = $this->writer->update(
			$product,
			array( 'stockQuantity' => '9' ),
			ProductPresenter::version_token( $product )
		);

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( 9, $product->get( 'stock_quantity' ) );
	}

	/**
	 * Two stock saves in a row, each on the version the last one answered
	 * with, both go through: the answer carries what was stored, not the
	 * object as it was before WooCommerce wrote the new modified time.
	 */
	public function test_a_second_save_on_the_answered_version_goes_through(): void {
		$product = $this->product();

		$first = $this->writer->update( $product, array( 'stockQuantity' => '9' ), ProductPresenter::version_token( $product ) );

		$this->assertInstanceOf( WC_Product::class, $first );

		// The screen holds the version from the answer; the next request loads
		// the product afresh, as the controller does.
		$answered = ProductPresenter::version_token( $first );
		$second   = $this->writer->update( wc_get_product( 42 ), array( 'stockQuantity' => '10' ), $answered );

		$this->assertInstanceOf( WC_Product::class, $second, 'The second save is not refused as somebody else\'s change.' );
		$this->assertSame( 10, WC_Test_State::$products[42]->get( 'stock_quantity' ) );
	}

	/**
	 * A product whose type's plugin is switched off loads as a simple one.
	 * Saving its stock would store it as simple for good, so it is refused.
	 */
	public function test_a_product_whose_type_is_unavailable_is_not_saved(): void {
		$product = $this->product();

		WC_Test_State::$type_terms[42] = 'subscription';

		$result = $this->writer->update( $product, array( 'stockQuantity' => '9' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_type_unavailable', $result->get_error_code() );
		$this->assertSame( 0, $product->save_count );
	}

	/**
	 * Negative stock is allowed, because WooCommerce allows it.
	 *
	 * With backorders on, stock goes below zero, and a stock take that could
	 * not record an oversell would be a stock take that lies.
	 */
	public function test_negative_stock_is_allowed(): void {
		$product = $this->product( array( 'backorders' => 'yes' ) );

		$result = $this->writer->update( $product, array( 'stockQuantity' => '-2' ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( -2, $product->get( 'stock_quantity' ) );
	}

	/**
	 * A quantity that is not a whole number is refused against that field.
	 */
	public function test_a_non_numeric_quantity_is_refused(): void {
		$product = $this->product();

		$result = $this->writer->update( $product, array( 'stockQuantity' => 'lots' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'stockQuantity', $result->get_error_data()['fields'] ?? array() );
		$this->assertSame( array(), $product->get_changes() );
	}

	/**
	 * Availability is only written when nothing is being counted.
	 *
	 * With counting on, WooCommerce works the status out from the quantity
	 * during save, so a value set here would be discarded and the screen would
	 * have shown a control that does nothing.
	 */
	public function test_availability_is_ignored_while_stock_is_counted(): void {
		$counted = $this->product( array( 'manage_stock' => true ) );

		$this->writer->update( $counted, array( 'stockStatus' => 'outofstock' ), '' );

		$this->assertArrayNotHasKey( 'stock_status', $counted->get_changes() );

		WC_Test_State::reset();

		$uncounted = $this->product(
			array(
				'manage_stock'   => false,
				'stock_quantity' => null,
			)
		);

		$this->writer->update( $uncounted, array( 'stockStatus' => 'outofstock' ), '' );

		$this->assertSame( 'outofstock', $uncounted->get( 'stock_status' ) );
	}

	/**
	 * An availability the store does not offer is refused.
	 */
	public function test_an_unknown_availability_is_refused(): void {
		$product = $this->product(
			array(
				'manage_stock'   => false,
				'stock_quantity' => null,
			)
		);

		$result = $this->writer->update( $product, array( 'stockStatus' => 'on-the-van' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'stockStatus', $result->get_error_data()['fields'] ?? array() );
	}

	/**
	 * A kind of product that does not own a stock field is refused on it,
	 * with the reason, and nothing is saved.
	 *
	 * An external product's availability used to reach WooCommerce's setter,
	 * which throws for it, and the person was told something had gone wrong on
	 * the site. A product with variations was given an availability WooCommerce
	 * overwrote on save.
	 *
	 * @dataProvider provide_fields_a_kind_does_not_own
	 *
	 * @param WC_Product           $product Product.
	 * @param array<string, mixed> $body    Submitted body.
	 * @param string               $field   The field refused.
	 * @param string               $reason  Part of the reason given.
	 */
	public function test_a_field_the_kind_of_product_does_not_own_is_refused( WC_Product $product, array $body, string $field, string $reason ): void {
		$product->seed( 'manage_stock', false );
		WC_Test_State::$products[ $product->get_id() ] = $product;

		$result = $this->writer->update( $product, $body, '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 422, $result->get_error_data()['status'] );
		$this->assertStringContainsString( $reason, $result->get_error_data()['fields'][ $field ] ?? '' );
		$this->assertSame( 0, $product->save_count );
	}

	/**
	 * Fields each kind of product does not own.
	 *
	 * @return array<string, array{0: WC_Product, 1: array<string, mixed>, 2: string, 3: string}>
	 */
	public function provide_fields_a_kind_does_not_own(): array {
		return array(
			'availability of a product sold elsewhere' => array( new \WC_Product_External( 42 ), array( 'stockStatus' => 'outofstock' ), 'stockStatus', 'another website' ),
			'quantity of a product sold elsewhere'     => array( new \WC_Product_External( 42 ), array( 'stockQuantity' => '3' ), 'stockQuantity', 'another website' ),
			'availability of a group'                  => array( new \WC_Product_Grouped( 42 ), array( 'stockStatus' => 'outofstock' ), 'stockStatus', 'does not keep stock' ),
			'availability of a product with options'   => array( new \WC_Product_Variable( 42 ), array( 'stockStatus' => 'instock' ), 'stockStatus', 'worked out from its variations' ),
		);
	}

	/**
	 * A product with variations that counts its own stock takes a quantity.
	 */
	public function test_a_product_with_variations_counting_its_own_stock_takes_a_quantity(): void {
		$product = new \WC_Product_Variable( 42 );

		$product->seed( 'manage_stock', true );
		$product->seed( 'stock_quantity', 30 );
		WC_Test_State::$products[42] = $product;

		$result = $this->writer->update( $product, array( 'stockQuantity' => '28' ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( 28, $product->get( 'stock_quantity' ) );
	}

	/**
	 * A quantity for an item that is not counting stock is refused.
	 *
	 * WooCommerce clears it on save, and the line used to be reported as saved.
	 */
	public function test_a_quantity_for_an_item_not_counting_stock_is_refused(): void {
		$product = $this->product(
			array(
				'manage_stock'   => false,
				'stock_quantity' => null,
			)
		);

		$result = $this->writer->update( $product, array( 'stockQuantity' => '12' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'Turn on stock counting for this item first.', $result->get_error_data()['fields']['stockQuantity'] );
		$this->assertSame( 0, $product->save_count );
	}

	/**
	 * Turning counting on in the same request lets the quantity through.
	 */
	public function test_a_quantity_sent_with_counting_switched_on_is_kept(): void {
		$product = $this->product(
			array(
				'manage_stock'   => false,
				'stock_quantity' => null,
			)
		);

		$result = $this->writer->update(
			$product,
			array(
				'manageStock'   => true,
				'stockQuantity' => '12',
			),
			''
		);

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( 12, $product->get( 'stock_quantity' ) );
	}

	/**
	 * A variation drawing on its product's stock takes no quantity or
	 * availability of its own.
	 *
	 * WooCommerce reports its counting as 'parent', which reads as counting, so
	 * the number used to be stored on the variation — where WooCommerce never
	 * reads it — and the line was reported as saved.
	 */
	public function test_a_variation_drawing_on_its_product_takes_no_stock_of_its_own(): void {
		$parent = new \WC_Product_Variable( 42 );

		$parent->seed( 'manage_stock', true );
		$parent->seed( 'stock_quantity', 30 );
		WC_Test_State::$products[42] = $parent;

		$variation = new \WC_Product_Variation( 101 );

		$variation->seed( 'parent_id', 42 );
		$variation->seed( 'manage_stock', false );
		WC_Test_State::$products[101] = $variation;

		foreach ( array(
			'stockQuantity' => '9',
			'stockStatus'   => 'outofstock',
		) as $field => $value ) {
			$result = $this->writer->update( $variation, array( $field => $value ), '' );

			$this->assertInstanceOf( \WP_Error::class, $result, $field );
			$this->assertSame(
				'This item\'s stock is counted on the product. Change it there.',
				$result->get_error_data()['fields'][ $field ] ?? ''
			);
		}

		$this->assertNull( $variation->get( 'stock_quantity' ), 'Nothing hidden was stored on the variation.' );
		$this->assertSame( 0, $variation->save_count );
		$this->assertSame( 30, $parent->get( 'stock_quantity' ) );
	}

	/**
	 * A setter WooCommerce refuses is reported against its field, not as a
	 * failure of the site.
	 *
	 * Another plugin's kind of product can refuse a value WooCommerce's own
	 * types accept; the refusal is an answer about what was sent.
	 */
	public function test_a_value_woocommerce_refuses_is_reported_against_its_field(): void {
		$product = new class( 42 ) extends WC_Product_Simple {
			/**
			 * A type registered by another plugin.
			 */
			public function get_type(): string {
				return 'booking';
			}

			/**
			 * Refuses any availability, as an external product does.
			 *
			 * @param string $status Status.
			 *
			 * @throws \WC_Data_Exception Always.
			 */
			public function set_stock_status( $status ): void {
				throw new \WC_Data_Exception( 'Bookings cannot be taken out of stock.' );
			}
		};

		$product->seed( 'manage_stock', false );
		WC_Test_State::$products[42] = $product;

		$result = $this->writer->update( $product, array( 'stockStatus' => 'outofstock' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 422, $result->get_error_data()['status'] );
		$this->assertArrayHasKey( 'stockStatus', $result->get_error_data()['fields'] );
		$this->assertSame( 0, $product->save_count );
	}

	/**
	 * A body with nothing this writer manages changes nothing at all.
	 */
	public function test_a_body_with_no_stock_fields_does_nothing(): void {
		$product = $this->product();

		$result = $this->writer->update( $product, array( 'name' => 'Renamed' ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( array(), $product->get_changes() );
	}
}
