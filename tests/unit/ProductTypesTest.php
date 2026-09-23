<?php
/**
 * What each kind of product owns, and what the writer does with that.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Products\ProductTypes;
use Kanzoo\StoreManager\Modules\Products\ProductWriter;
use PHPUnit\Framework\TestCase;
use WC_Product;
use WC_Test_State;

/**
 * A product's type is chosen once, when it is created, and never changed by an
 * edit. And a product is only ever given the parts its type has: no price on a
 * product whose price lives on its variations, no stock on one sold elsewhere.
 */
final class ProductTypesTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
	}

	/**
	 * A stored product of a given class, as if loaded from the store.
	 *
	 * @param string $double Double class name.
	 * @param string $type  Stored type term.
	 * @param int    $id    Product id.
	 */
	private function stored( string $double, string $type, int $id = 50 ): WC_Product {
		$product = new $double( $id );

		$product->seed( 'name', 'Stored product' );
		$product->seed( 'status', 'publish' );

		WC_Test_State::$products[ $id ]   = $product;
		WC_Test_State::$type_terms[ $id ] = $type;

		return $product;
	}

	/**
	 * What each type owns, in one table.
	 */
	public function test_the_parts_each_type_owns(): void {
		$this->assertSame(
			array(
				'pricing'     => true,
				'inventory'   => true,
				'stock'       => true,
				'stockStatus' => true,
			),
			ProductTypes::supports( 'simple' )
		);

		$this->assertSame(
			array(
				'pricing'     => false,
				'inventory'   => true,
				'stock'       => true,
				'stockStatus' => false,
			),
			ProductTypes::supports( 'variable' ),
			'A product with variations keeps a reference code and may count stock for all of them, but its price and availability come from its variations.'
		);

		$this->assertFalse( ProductTypes::supports( 'external' )['stock'], 'WooCommerce refuses stock settings on an external product.' );
		$this->assertTrue( ProductTypes::supports( 'external' )['pricing'] );
		$this->assertFalse( ProductTypes::supports( 'grouped' )['inventory'] );
	}

	/**
	 * A new product is simple unless another kind is asked for.
	 */
	public function test_a_new_product_is_simple_by_default(): void {
		$product = ( new ProductWriter() )->create( array( 'name' => 'Mug' ) );

		$this->assertInstanceOf( \WC_Product_Simple::class, $product );
	}

	/**
	 * A product with variations is created as one, not converted afterwards.
	 */
	public function test_a_product_with_variations_is_created_as_one(): void {
		$product = ( new ProductWriter() )->create(
			array(
				'name'   => 'Linen shirt',
				'type'   => 'variable',
				'status' => 'draft',
			)
		);

		$this->assertInstanceOf( \WC_Product_Variable::class, $product );
		$this->assertSame( 'variable', $product->get_type() );
		$this->assertSame( 1, $product->save_count, 'Created in one save, with no conversion step after it.' );
	}

	/**
	 * Only the kinds this editor can finish may be created.
	 *
	 * @dataProvider provide_uncreatable_types
	 *
	 * @param mixed $type Requested type.
	 */
	public function test_other_kinds_cannot_be_created( $type ): void {
		$before = WC_Test_State::$next_id;
		$result = ( new ProductWriter() )->create(
			array(
				'name' => 'Something',
				'type' => $type,
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'type', $result->get_error_data()['fields'] );
		$this->assertSame( $before, WC_Test_State::$next_id, 'Nothing was created.' );
	}

	/**
	 * Types the portal does not create.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function provide_uncreatable_types(): array {
		return array(
			'grouped'           => array( 'grouped' ),
			'external'          => array( 'external' ),
			'a plugin\'s type'  => array( 'subscription' ),
			'a variation'       => array( 'variation' ),
			'not even a string' => array( array( 'variable' ) ),
		);
	}

	/**
	 * A new product with variations is not given a price of its own.
	 */
	public function test_a_new_product_with_variations_refuses_a_price(): void {
		$result = ( new ProductWriter() )->create(
			array(
				'name'         => 'Linen shirt',
				'type'         => 'variable',
				'regularPrice' => '40',
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'regularPrice', $result->get_error_data()['fields'] );
	}

	/**
	 * An edit cannot price a product whose price lives on its variations.
	 */
	public function test_an_existing_product_with_variations_refuses_a_price(): void {
		$product = $this->stored( \WC_Product_Variable::class, 'variable' );

		$result = ( new ProductWriter() )->update( $product, array( 'salePrice' => '5' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'salePrice', $result->get_error_data()['fields'] );
		$this->assertSame( 0, $product->save_count );
	}

	/**
	 * A type another plugin builds on products with variations follows their
	 * rules: its price lives on its variations too, so none is stored on it.
	 */
	public function test_a_type_built_on_products_with_variations_follows_their_rules(): void {
		$this->assertSame( 'variable', ProductTypes::base_type( 'variable-subscription' ) );
		$this->assertSame( ProductTypes::supports( 'variable' ), ProductTypes::supports( 'variable-subscription' ) );

		$product = $this->stored( \WC_Product_Variable_Subscription::class, 'variable-subscription' );
		$result  = ( new ProductWriter() )->update( $product, array( 'regularPrice' => '12' ), '' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertArrayHasKey( 'regularPrice', $result->get_error_data()['fields'] );
		$this->assertSame( 0, $product->save_count );
	}

	/**
	 * A type that builds on none of WooCommerce's own is answered for as itself.
	 */
	public function test_a_type_nothing_here_knows_is_answered_for_as_itself(): void {
		$this->assertSame( 'bundle', ProductTypes::base_type( 'bundle' ) );
		$this->assertTrue( ProductTypes::supports( 'bundle' )['pricing'] );
	}

	/**
	 * A product sold elsewhere keeps no stock, but keeps its reference code.
	 */
	public function test_an_external_product_refuses_stock_but_takes_a_sku(): void {
		$product = $this->stored( \WC_Product_External::class, 'external' );
		$writer  = new ProductWriter();

		$refused = $writer->update( $product, array( 'manageStock' => true ), '' );

		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertStringContainsString( 'another website', $refused->get_error_data()['fields']['manageStock'] );

		$accepted = $writer->update( $product, array( 'sku' => 'EXT-1' ), '' );

		$this->assertInstanceOf( WC_Product::class, $accepted );
	}

	/**
	 * An edit never changes what kind of product it is.
	 */
	public function test_an_edit_cannot_change_the_type(): void {
		$product = $this->stored( \WC_Product_Simple::class, 'simple' );

		$result = ( new ProductWriter() )->update(
			$product,
			array(
				'type' => 'variable',
				'name' => 'Renamed',
			),
			''
		);

		$this->assertInstanceOf( \WC_Product_Simple::class, $result );
		$this->assertSame( array( 'name' ), array_keys( $product->get_changes() ) );
	}

	/**
	 * A product with variations is not copied into a simple one.
	 */
	public function test_a_product_with_variations_is_not_copied_as_a_simple_one(): void {
		$product = $this->stored( \WC_Product_Variable::class, 'variable' );
		$before  = WC_Test_State::$next_id;

		$result = ( new ProductWriter() )->duplicate( $product );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'kzsm_product_not_copyable', $result->get_error_code() );
		$this->assertSame( $before, WC_Test_State::$next_id );
	}
}
