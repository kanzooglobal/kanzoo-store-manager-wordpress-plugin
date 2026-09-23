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
}
