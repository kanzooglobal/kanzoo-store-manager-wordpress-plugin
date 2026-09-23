<?php
/**
 * Updating products from a spreadsheet: what a row may say, and when.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Products\ProductExport;
use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Modules\Products\ProductQuery;
use Kanzoo\StoreManager\Modules\Products\ProductWriter;
use PHPUnit\Framework\TestCase;
use WC_Product;
use WC_Test_State;

/**
 * The importer promises that what the preview showed is what happens. A
 * quantity in the file is the number to hold, not a change to the number on
 * the shelf, so the promise needs the stock to be as the preview found it when
 * the person presses "Make these changes".
 */
final class ProductImportTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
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
	 * A variation's code is recognised as one, not reported as unknown.
	 *
	 * A stock take's codes are often the variations': they are on the labels.
	 */
	public function test_a_variations_code_says_whose_it_is(): void {
		$variation = new \WC_Product_Variation( 101 );

		$variation->seed( 'parent_id', 60 );
		$variation->seed( 'sku', 'SHIRT-1-L' );

		WC_Test_State::$products[101]     = $variation;
		WC_Test_State::$skus['SHIRT-1-L'] = 101;

		$row = $this->importer()->preview(
			array(
				array(
					'sku'           => 'SHIRT-1-L',
					'stockQuantity' => '4',
				),
			)
		)['rows'][0];

		$this->assertSame( 'That code belongs to one option of a product. Change its stock on the Inventory screen or the product\'s variations.', $row['problem'] );
	}

	/**
	 * The name of a product this person may not change is not shown.
	 *
	 * The list keeps other people's drafts and private products from a role
	 * without the right to edit them; a file of guessed codes read their names
	 * out.
	 */
	public function test_the_name_of_a_product_the_person_may_not_change_is_not_shown(): void {
		$this->stored( 10 );
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products' );

		$row = $this->importer()->preview( array( array( 'sku' => 'MUG-1' ) ) )['rows'][0];

		$this->assertSame( 'You do not have permission to change this product.', $row['problem'] );
		$this->assertSame( '', $row['name'] );
	}

	/**
	 * Stock sold between the preview and the apply leaves the row alone.
	 */
	public function test_stock_sold_after_the_preview_leaves_the_row_alone(): void {
		$product = $this->stored( 10 );
		$file    = array(
			array(
				'sku'           => 'MUG-1',
				'stockQuantity' => '8',
				'regularPrice'  => '25.00',
			),
		);

		$shown = $this->importer()->preview( $file )['rows'][0]['changes'];

		$this->assertSame( '10', $shown['stockQuantity']['from'] );

		WC_Test_State::sell( $product, 1 );

		$result = $this->importer()->apply( $this->with_preview( $file, $shown ) );
		$row    = $result['rows'][0];

		$this->assertStringContainsString( 'changed after the preview', $row['problem'] );
		$this->assertSame( array(), $row['changes'] );
		$this->assertSame( 0, $result['willChange'] );
		$this->assertSame( 9, $product->get( 'stock_quantity' ), 'The sale stands.' );
		$this->assertSame( '20.00', $product->get( 'regular_price' ), 'Nothing else in the row was written either.' );
	}

	/**
	 * A stock change the preview never showed is not made.
	 *
	 * The file held the number the shelf held, so the preview showed no change
	 * to it; a sale since then would make the same file lift the stock back.
	 */
	public function test_a_stock_change_the_preview_did_not_show_is_not_made(): void {
		$product = $this->stored( 10 );
		$file    = array(
			array(
				'sku'           => 'MUG-1',
				'stockQuantity' => '10',
				'regularPrice'  => '25.00',
			),
		);

		$shown = $this->importer()->preview( $file )['rows'][0]['changes'];

		$this->assertArrayNotHasKey( 'stockQuantity', $shown );

		WC_Test_State::sell( $product, 1 );

		$row = $this->importer()->apply( $this->with_preview( $file, $shown ) )['rows'][0];

		$this->assertStringContainsString( 'changed after the preview', $row['problem'] );
		$this->assertSame( 9, $product->get( 'stock_quantity' ) );
	}

	/**
	 * With the stock as the preview found it, the row is applied.
	 */
	public function test_the_previewed_change_is_made(): void {
		$product = $this->stored( 10 );
		$file    = array(
			array(
				'sku'           => 'MUG-1',
				'stockQuantity' => '8',
			),
		);

		$shown  = $this->importer()->preview( $file )['rows'][0]['changes'];
		$result = $this->importer()->apply( $this->with_preview( $file, $shown ) );

		$this->assertSame( '', $result['rows'][0]['problem'] );
		$this->assertSame( 1, $result['willChange'] );
		$this->assertSame( 8, $product->get( 'stock_quantity' ) );
	}

	/**
	 * The importer, wired as the plugin wires it.
	 */
	private function importer(): ProductExport {
		$presenter = new ProductPresenter();

		return new ProductExport( new ProductQuery( $presenter ), new ProductWriter(), $presenter );
	}

	/**
	 * A stored simple product counting its stock.
	 *
	 * @param int $quantity Quantity on the shelf.
	 */
	private function stored( int $quantity ): WC_Product {
		$product = new \WC_Product_Simple( 42 );

		$product->seed( 'name', 'Hand-thrown mug' );
		$product->seed( 'status', 'publish' );
		$product->seed( 'sku', 'MUG-1' );
		$product->seed( 'regular_price', '20.00' );
		$product->seed( 'manage_stock', true );
		$product->seed( 'stock_quantity', $quantity );

		WC_Test_State::$products[42]   = $product;
		WC_Test_State::$type_terms[42] = 'simple';
		WC_Test_State::$skus['MUG-1']  = 42;

		return $product;
	}

	/**
	 * The file's rows as the screen sends them to be applied: each carrying
	 * the quantity its preview showed as current.
	 *
	 * @param array<int, array<string, string>>              $file  The file's rows.
	 * @param array<string, array{from: string, to: string}> $shown What the preview showed for the first row.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function with_preview( array $file, array $shown ): array {
		$file[0]['previewed'] = isset( $shown['stockQuantity'] ) ? array( 'stockQuantity' => $shown['stockQuantity']['from'] ) : array();

		return $file;
	}
}
