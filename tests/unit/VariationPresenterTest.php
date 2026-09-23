<?php
/**
 * How a variation's stock is presented.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Products\VariationPresenter;
use PHPUnit\Framework\TestCase;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Test_State;

/**
 * A product with variations can count stock itself, and then every variation
 * that does not count its own draws on the product's number. WooCommerce
 * reports such a variation's counting as 'parent' and answers its quantity and
 * backorder setting with the product's, in view context. The editor used to
 * present those answers as the variation's own: "count stock" switched on and
 * the product's number in the box, which a save then wrote onto the variation
 * where WooCommerce never reads it.
 */
final class VariationPresenterTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
	}

	/**
	 * A variation drawing on its product shows its own settings, not the product's.
	 */
	public function test_a_variation_drawing_on_its_product_presents_its_own_stock(): void {
		$this->product( true );

		// Left over from an earlier save: WooCommerce keeps it and ignores it.
		$variation = $this->variation(
			array(
				'manage_stock'   => false,
				'stock_quantity' => 7,
				'backorders'     => 'no',
			)
		);

		$this->assertSame( 'parent', $variation->get_manage_stock(), 'The double must answer as WooCommerce does.' );

		$detail = ( new VariationPresenter() )->detail( $variation );

		$this->assertFalse( $detail['manageStock'], 'It counts nothing of its own, so the switch is off.' );
		$this->assertSame( '7', $detail['stockQuantity'], 'Its own value, not the product\'s 30.' );
		$this->assertSame( 'no', $detail['backorders'], 'Its own setting, not the product\'s.' );
		$this->assertSame( '', $detail['lowStockAmount'], 'Its own threshold, blank, rather than the product\'s.' );
		$this->assertTrue( $detail['stockFromParent'] );
	}

	/**
	 * A variation counting its own stock under a product that counts too.
	 *
	 * It shows its own number, and still says the product counts stock: turning
	 * its own counting off would make it draw on the product's.
	 */
	public function test_a_variation_counting_its_own_under_a_counting_product(): void {
		$this->product( true );

		$detail = ( new VariationPresenter() )->detail(
			$this->variation(
				array(
					'manage_stock'   => true,
					'stock_quantity' => 4,
				)
			)
		);

		$this->assertTrue( $detail['manageStock'] );
		$this->assertSame( '4', $detail['stockQuantity'] );
		$this->assertTrue( $detail['stockFromParent'] );
	}

	/**
	 * Under a product that counts nothing, a variation stands on its own.
	 */
	public function test_a_variation_of_a_product_that_counts_nothing(): void {
		$this->product( false );

		$detail = ( new VariationPresenter() )->detail( $this->variation( array( 'manage_stock' => false ) ) );

		$this->assertFalse( $detail['manageStock'] );
		$this->assertFalse( $detail['stockFromParent'] );
	}

	/**
	 * A new variation of a counting product starts out drawing on it.
	 */
	public function test_a_new_variation_knows_its_product_counts_stock(): void {
		$this->product( true );

		$this->assertTrue( ( new VariationPresenter() )->blank( 42 )['stockFromParent'] );
	}

	/**
	 * A variable product, counting stock itself or not.
	 *
	 * @param bool $counts Whether the product counts stock.
	 */
	private function product( bool $counts ): WC_Product_Variable {
		$product = new WC_Product_Variable( 42 );

		$product->seed( 'manage_stock', $counts );
		$product->seed( 'stock_quantity', $counts ? 30 : null );
		$product->seed( 'backorders', 'yes' );
		$product->seed( 'low_stock_amount', 5 );

		WC_Test_State::$products[42] = $product;

		return $product;
	}

	/**
	 * A stored variation of product 42.
	 *
	 * @param array<string, mixed> $props Stored properties.
	 */
	private function variation( array $props ): WC_Product_Variation {
		$variation = new WC_Product_Variation( 101 );

		$variation->seed( 'parent_id', 42 );
		$variation->seed( 'status', 'publish' );

		foreach ( $props as $key => $value ) {
			$variation->seed( $key, $value );
		}

		WC_Test_State::$products[101] = $variation;

		return $variation;
	}
}
