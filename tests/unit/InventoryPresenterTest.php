<?php
/**
 * Which lines on the stock screen hold a number.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Inventory\InventoryPresenter;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Test_State;

/**
 * Where a product's stock lives is WooCommerce's decision, and each line on
 * the stock screen offers a control exactly where it does: a quantity when
 * the item counts its own stock, an availability when it is set by hand, and
 * otherwise a reason. The screen used to decide from nothing but whether a
 * product had variations, which hid the number of a product counting its own
 * stock and offered controls WooCommerce refuses or overwrites.
 */
final class InventoryPresenterTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::$options['kzsm_settings'] = array();
		Settings::flush();
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products', 'edit_post' );
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_caps'] );

		parent::tearDown();
	}

	/**
	 * A product with variations that counts its own stock shows its number,
	 * and its variations drawing on that number show none.
	 */
	public function test_a_product_counting_its_own_stock_holds_it_on_its_own_line(): void {
		$product = $this->stored( new WC_Product_Variable( 42 ), true );

		$this->variation( 101, false );
		$this->variation( 102, true );

		$row = ( new InventoryPresenter() )->row( $product );

		$this->assertTrue( $row['holdsStock'], 'The product\'s own number is the one customers buy from.' );
		$this->assertSame( '', $row['stockNote'] );
		$this->assertSame( '30', $row['stock']['quantity'] );

		$lines = array_column( $row['variations'], 'holdsStock', 'id' );

		$this->assertFalse( $lines[101], 'Drawing on the product, it has no number of its own.' );
		$this->assertTrue( $lines[102], 'Counting its own, it keeps its own number.' );
	}

	/**
	 * A product with variations that counts nothing itself holds no stock.
	 */
	public function test_a_product_whose_stock_is_on_its_variations_says_so(): void {
		$product = $this->stored( new WC_Product_Variable( 42 ), false );

		$this->variation( 101, true );

		$row = ( new InventoryPresenter() )->row( $product );

		$this->assertFalse( $row['holdsStock'] );
		$this->assertSame( 'variations', $row['stockNote'] );
		$this->assertTrue( $row['variations'][0]['holdsStock'] );
	}

	/**
	 * A type another plugin builds on products with variations, such as a
	 * variable subscription, has its variations' stock shown like any other.
	 */
	public function test_a_variable_subscription_shows_its_variations_stock(): void {
		$product = $this->stored( new \WC_Product_Variable_Subscription( 42 ), false );

		$this->variation( 101, true );

		$row = ( new InventoryPresenter() )->row( $product );

		$this->assertFalse( $row['holdsStock'] );
		$this->assertSame( 'variations', $row['stockNote'] );
		$this->assertCount( 1, $row['variations'] );
		$this->assertTrue( $row['variations'][0]['holdsStock'] );
	}

	/**
	 * A product with no variations yet is not offered an availability,
	 * because WooCommerce marks it out of stock on every save.
	 */
	public function test_a_product_with_no_variations_yet_is_offered_nothing(): void {
		$row = ( new InventoryPresenter() )->row( $this->stored( new WC_Product_Variable( 42 ), false ) );

		$this->assertFalse( $row['holdsStock'] );
		$this->assertSame( 'noVariations', $row['stockNote'] );
	}

	/**
	 * Kinds of product that keep no stock of their own are offered nothing.
	 *
	 * @dataProvider provide_kinds_without_stock
	 *
	 * @param WC_Product $product Product.
	 * @param string     $note    The reason expected.
	 */
	public function test_kinds_without_stock_of_their_own_are_offered_nothing( WC_Product $product, string $note ): void {
		$row = ( new InventoryPresenter() )->row( $this->stored( $product, false ) );

		$this->assertFalse( $row['holdsStock'] );
		$this->assertSame( $note, $row['stockNote'] );
	}

	/**
	 * External and grouped products.
	 *
	 * @return array<string, array{0: WC_Product, 1: string}>
	 */
	public function provide_kinds_without_stock(): array {
		return array(
			'sold on another website' => array( new \WC_Product_External( 42 ), 'external' ),
			'a group of products'     => array( new \WC_Product_Grouped( 42 ), 'grouped' ),
		);
	}

	/**
	 * A simple product holds its stock either way: a number when counted, an
	 * availability when not.
	 */
	public function test_a_simple_product_always_holds_its_stock(): void {
		$counted   = ( new InventoryPresenter() )->row( $this->stored( new \WC_Product_Simple( 42 ), true ) );
		$uncounted = ( new InventoryPresenter() )->row( $this->stored( new \WC_Product_Simple( 43 ), false ) );

		$this->assertTrue( $counted['holdsStock'] );
		$this->assertTrue( $counted['stock']['managed'] );
		$this->assertTrue( $uncounted['holdsStock'] );
		$this->assertFalse( $uncounted['stock']['managed'] );
	}

	/**
	 * Store a product.
	 *
	 * @param WC_Product $product Product.
	 * @param bool       $counts  Whether it counts stock.
	 */
	private function stored( WC_Product $product, bool $counts ): WC_Product {
		$product->seed( 'name', 'Oak salad servers' );
		$product->seed( 'status', 'publish' );
		$product->seed( 'manage_stock', $counts );
		$product->seed( 'stock_quantity', $counts ? 30 : null );

		WC_Test_State::$products[ $product->get_id() ] = $product;

		return $product;
	}

	/**
	 * Store a variation of product 42.
	 *
	 * @param int  $id     Variation id.
	 * @param bool $counts Whether it counts its own stock.
	 */
	private function variation( int $id, bool $counts ): WC_Product_Variation {
		$variation = new WC_Product_Variation( $id );

		$variation->seed( 'parent_id', 42 );
		$variation->seed( 'status', 'publish' );
		$variation->seed( 'manage_stock', $counts );
		$variation->seed( 'stock_quantity', $counts ? 4 : null );

		WC_Test_State::$products[ $id ] = $variation;

		return $variation;
	}
}
