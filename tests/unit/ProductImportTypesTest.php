<?php
/**
 * A spreadsheet cannot give a product a part its kind does not have.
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
use WC_Test_State;

/**
 * An exported price list carries a price column for every product, including
 * the ones whose price lives on their variations. Importing it back used to
 * preview a change there and then fail on "Apply" with a message about fields
 * to check, on a screen that has no fields. The preview now says what will be
 * left out, and why, before anything is applied.
 */
final class ProductImportTypesTest extends TestCase {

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
	 * The importer, wired as the plugin wires it.
	 */
	private function importer(): ProductExport {
		$presenter = new ProductPresenter();

		return new ProductExport( new ProductQuery( $presenter ), new ProductWriter(), $presenter );
	}

	/**
	 * A price for a product with variations is left out, with the reason.
	 */
	public function test_a_price_for_a_product_with_variations_is_left_out_with_a_reason(): void {
		$product = new \WC_Product_Variable( 60 );

		$product->seed( 'name', 'Linen shirt' );
		$product->seed( 'status', 'publish' );

		WC_Test_State::$products[60]    = $product;
		WC_Test_State::$type_terms[60]  = 'variable';
		WC_Test_State::$skus['SHIRT-1'] = 60;

		$result = $this->importer()->apply(
			array(
				array(
					'sku'          => 'SHIRT-1',
					'regularPrice' => '40.00',
					'status'       => 'draft',
				),
			)
		);

		$row = $result['rows'][0];

		$this->assertStringContainsString( 'set on each of its variations', (string) $row['note'] );
		$this->assertArrayNotHasKey( 'regularPrice', $row['changes'], 'The price is not reported as a change.' );
		$this->assertArrayHasKey( 'status', $row['changes'], 'The rest of the row still applies.' );
		$this->assertSame( 'draft', $product->get_status() );
		$this->assertSame( '', (string) $product->get_regular_price(), 'No price was written onto the parent.' );
	}

	/**
	 * A row that loses its quantity and its price says both were left out.
	 *
	 * The price's reason used to replace the quantity's, so a stock-take
	 * count dropped from the row went unmentioned and read as recorded.
	 */
	public function test_a_row_losing_its_quantity_and_its_price_mentions_both(): void {
		$product = new \WC_Product_Variable( 60 );

		$product->seed( 'name', 'Linen shirt' );
		$product->seed( 'status', 'publish' );

		WC_Test_State::$products[60]    = $product;
		WC_Test_State::$type_terms[60]  = 'variable';
		WC_Test_State::$skus['SHIRT-1'] = 60;

		$row = $this->importer()->preview(
			array(
				array(
					'sku'           => 'SHIRT-1',
					'regularPrice'  => '40.00',
					'salePrice'     => '35.00',
					'stockQuantity' => '12',
				),
			)
		)['rows'][0];

		$note = (string) $row['note'];

		$this->assertSame( array(), $row['changes'] );
		$this->assertStringContainsString( 'not counting stock, so the quantity in the file was left out', $note, 'The dropped quantity is still mentioned.' );
		$this->assertStringContainsString( 'set on each of its variations', $note, 'The dropped price is mentioned too.' );
		$this->assertSame( 1, substr_count( $note, 'set on each of its variations' ), 'A reason shared by both prices is said once.' );
	}
}
