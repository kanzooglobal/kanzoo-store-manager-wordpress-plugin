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
	 * stock field, and stock moves without touching the modified date because
	 * WooCommerce reduces it by writing the meta directly. A stock take that
	 * silently undid three sales would be worse than one that asks again.
	 */
	public function test_any_disagreement_in_the_token_refuses_the_save(): void {
		$product = $this->product();
		$stale   = ProductPresenter::version_token( $product );

		// A sale moves the quantity and leaves the modified date alone.
		$product->seed( 'stock_quantity', 3 );

		$result = $this->writer->update( $product, array( 'stockQuantity' => '9' ), $stale );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_stock_conflict', $result->get_error_code() );
		$this->assertSame( array(), $product->get_changes() );
		$this->assertSame( 3, $product->get( 'stock_quantity' ) );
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
	 * A body with nothing this writer manages changes nothing at all.
	 */
	public function test_a_body_with_no_stock_fields_does_nothing(): void {
		$product = $this->product();

		$result = $this->writer->update( $product, array( 'name' => 'Renamed' ), '' );

		$this->assertInstanceOf( WC_Product::class, $result );
		$this->assertSame( array(), $product->get_changes() );
	}
}
