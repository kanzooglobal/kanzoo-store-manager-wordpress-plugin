<?php
/**
 * One set of stock rules for every screen.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Inventory\InventoryWriter;
use Kanzoo\StoreManager\Modules\Products\ProductWriter;
use Kanzoo\StoreManager\Modules\Products\VariationWriter;
use Kanzoo\StoreManager\Support\Validator;
use PHPUnit\Framework\TestCase;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Test_State;

/**
 * The product editor, the variations screen and the stock screen each check
 * the stock they are sent. They used to check it differently: the editor took
 * quantities up to a hundred million and the other two refused anything past a
 * million, so a number the editor had saved could not be saved again from the
 * stock screen, and the reason given was only "Please enter a whole number."
 * The variations screen did not check a backorder setting or an availability
 * against WooCommerce's lists at all.
 */
final class StockBoundsTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
	}

	/**
	 * A quantity each screen accepts, and one each refuses with the same words.
	 *
	 * @dataProvider provide_writers
	 *
	 * @param string $screen Which writer to use.
	 */
	public function test_every_screen_takes_the_same_quantities( string $screen ): void {
		$this->assertTrue( $this->save( $screen, '2000000' ), 'Two million fits the shared range.' );
		$this->assertTrue( $this->save( $screen, (string) Validator::STOCK_MIN ), 'The lowest quantity is accepted.' );
		$this->assertTrue( $this->save( $screen, (string) Validator::STOCK_MAX ), 'The highest quantity is accepted.' );

		foreach ( array( (string) ( Validator::STOCK_MIN - 1 ), (string) ( Validator::STOCK_MAX + 1 ), 'lots' ) as $refused ) {
			$this->assertSame(
				'Please enter a whole number from -1,000,000 to 100,000,000.',
				$this->save( $screen, $refused ),
				$refused . ' is refused, and the reason names the range.'
			);
		}
	}

	/**
	 * The three writers.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_writers(): array {
		return array(
			'product editor'    => array( 'product' ),
			'variations screen' => array( 'variation' ),
			'stock screen'      => array( 'stock' ),
		);
	}

	/**
	 * A backorder setting outside WooCommerce's list is refused on a variation.
	 */
	public function test_a_variation_refuses_a_backorder_setting_woocommerce_does_not_offer(): void {
		list( $product, $variation ) = $this->variation( true );

		$result = ( new VariationWriter() )->update( $product, $variation, array( 'backorders' => 'sometimes' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'backorders', $result->get_error_data()['fields'] );
		$this->assertSame( 'no', $variation->get( 'backorders' ) );
	}

	/**
	 * An availability outside WooCommerce's list is refused on a variation.
	 */
	public function test_a_variation_refuses_an_availability_woocommerce_does_not_offer(): void {
		list( $product, $variation ) = $this->variation( false );

		$result = ( new VariationWriter() )->update( $product, $variation, array( 'stockStatus' => 'on-the-van' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'stockStatus', $result->get_error_data()['fields'] );
		$this->assertSame( 'instock', $variation->get( 'stock_status' ) );
	}

	/**
	 * Save a quantity through one writer.
	 *
	 * @param string $screen   Which writer.
	 * @param string $quantity Quantity to save.
	 *
	 * @return true|string True when saved, otherwise the reason given.
	 */
	private function save( string $screen, string $quantity ) {
		WC_Test_State::reset();

		if ( 'variation' === $screen ) {
			list( $product, $variation ) = $this->variation( true );

			$result = ( new VariationWriter() )->update( $product, $variation, array( 'stockQuantity' => $quantity ), '' );
		} else {
			$product = new WC_Product_Simple( 42 );

			$product->seed( 'name', 'Hand-thrown mug' );
			$product->seed( 'manage_stock', true );
			$product->seed( 'stock_quantity', 5 );

			WC_Test_State::$products[42]   = $product;
			WC_Test_State::$type_terms[42] = 'simple';

			$result = 'stock' === $screen
				? ( new InventoryWriter() )->update( $product, array( 'stockQuantity' => $quantity ), '' )
				: ( new ProductWriter() )->update( $product, array( 'stockQuantity' => $quantity ), '' );
		}

		if ( ! is_wp_error( $result ) ) {
			return true;
		}

		return (string) ( $result->get_error_data()['fields']['stockQuantity'] ?? $result->get_error_message() );
	}

	/**
	 * A variation of a product that counts nothing itself.
	 *
	 * @param bool $counts Whether the variation counts its own stock.
	 *
	 * @return array{0: WC_Product_Variable, 1: WC_Product_Variation}
	 */
	private function variation( bool $counts ): array {
		$product   = new WC_Product_Variable( 42 );
		$variation = new WC_Product_Variation( 101 );

		$variation->seed( 'parent_id', 42 );
		$variation->seed( 'manage_stock', $counts );
		$variation->seed( 'stock_quantity', $counts ? 5 : null );

		WC_Test_State::$products[42]  = $product;
		WC_Test_State::$products[101] = $variation;

		return array( $product, $variation );
	}
}
