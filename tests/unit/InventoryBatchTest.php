<?php
/**
 * Saving a stock take in one request.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Inventory\InventoryController;
use Kanzoo\StoreManager\Modules\Inventory\InventoryPresenter;
use Kanzoo\StoreManager\Modules\Inventory\InventoryQuery;
use Kanzoo\StoreManager\Modules\Inventory\InventoryWriter;
use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Modules\Products\VariationPresenter;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Test_State;

/**
 * The batch endpoint, driven the way WordPress drives it, against the
 * WooCommerce doubles. Each line is still checked on its own; these tests hold
 * what the batch adds on top: the order lines are saved in, and what a line
 * that was not saved is told.
 */
final class InventoryBatchTest extends TestCase {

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
	 * A product counting its own stock and one of its variations, saved together.
	 *
	 * Saving the variation re-syncs the product, which saves it and moves its
	 * version on. Taken in the order sent — variation first — the product's
	 * line was then refused as changed by somebody else, when the change was
	 * the batch's own.
	 */
	public function test_a_product_and_its_variation_save_together_whatever_order_they_are_sent_in(): void {
		$product = new WC_Product_Variable( 42 );

		$product->seed( 'manage_stock', true );
		$product->seed( 'stock_quantity', 30 );
		$product->seed( 'date_modified', new \WC_DateTime( '@1700000000' ) );
		WC_Test_State::$products[42] = $product;

		$variation = new WC_Product_Variation( 101 );

		$variation->seed( 'parent_id', 42 );
		$variation->seed( 'manage_stock', true );
		$variation->seed( 'stock_quantity', 4 );
		$variation->seed( 'date_modified', new \WC_DateTime( '@1700000000' ) );
		WC_Test_State::$products[101] = $variation;

		$data = $this->batch(
			array(
				array(
					'id'            => 101,
					'version'       => VariationPresenter::version_token( $variation ),
					'stockQuantity' => '6',
				),
				array(
					'id'            => 42,
					'version'       => ProductPresenter::version_token( $product ),
					'stockQuantity' => '25',
				),
			)
		);

		$this->assertSame( array(), $data['failed'] );
		$this->assertEqualsCanonicalizing( array( 42, 101 ), $data['saved'] );
		$this->assertSame( 25, $product->get( 'stock_quantity' ) );
		$this->assertSame( 6, $variation->get( 'stock_quantity' ) );
	}

	/**
	 * A line refused for what was sent is told the reason, not asked to check
	 * fields a stock line does not have.
	 */
	public function test_a_refused_line_is_told_the_reason(): void {
		$product = new \WC_Product_Simple( 42 );

		$product->seed( 'manage_stock', false );
		WC_Test_State::$products[42] = $product;

		$data = $this->batch(
			array(
				array(
					'id'            => 42,
					'stockQuantity' => '3',
				),
			)
		);

		$this->assertSame( 'Turn on stock counting for this item first.', $data['failed'][0]['message'] ?? '' );
	}

	/**
	 * A trashed product, and a variation of one, are not changed from the
	 * Inventory screen, as they are not from the product editor.
	 */
	public function test_trashed_items_are_not_changed(): void {
		$product = new WC_Product_Variable( 42 );

		$product->seed( 'status', 'trash' );
		$product->seed( 'manage_stock', true );
		$product->seed( 'stock_quantity', 30 );
		WC_Test_State::$products[42] = $product;

		$variation = new WC_Product_Variation( 101 );

		$variation->seed( 'parent_id', 42 );
		$variation->seed( 'manage_stock', true );
		$variation->seed( 'stock_quantity', 4 );
		WC_Test_State::$products[101] = $variation;

		$data = $this->batch(
			array(
				array(
					'id'            => 42,
					'stockQuantity' => '25',
				),
				array(
					'id'            => 101,
					'stockQuantity' => '6',
				),
			)
		);

		$this->assertSame( array(), $data['saved'] );
		$this->assertCount( 2, $data['failed'] );
		$this->assertSame( 30, $product->get( 'stock_quantity' ) );
		$this->assertSame( 4, $variation->get( 'stock_quantity' ) );
	}

	/**
	 * Somebody who may not change a product is told that, not that it is in
	 * the trash: what is in the trash is not theirs to learn.
	 */
	public function test_permission_is_asked_before_the_trash_is_mentioned(): void {
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products' );

		$product = new \WC_Product_Simple( 42 );

		$product->seed( 'status', 'trash' );
		$product->seed( 'manage_stock', true );
		WC_Test_State::$products[42] = $product;

		$data = $this->batch(
			array(
				array(
					'id'            => 42,
					'stockQuantity' => '3',
				),
			)
		);

		$this->assertSame( 'kzsm_cannot_edit', $data['failed'][0]['code'] ?? '' );
	}

	/**
	 * Send a batch and return the response's data.
	 *
	 * @param array<int, array<string, mixed>> $items Lines.
	 *
	 * @return array<string, mixed>
	 */
	private function batch( array $items ): array {
		$presenter  = new InventoryPresenter();
		$controller = new InventoryController( new InventoryQuery( $presenter ), new InventoryWriter(), $presenter );
		$request    = new \WP_REST_Request( 'POST', '/kanzoo-store-manager/v1/inventory/batch' );

		$request->set_body( (string) wp_json_encode( array( 'items' => $items ) ) );

		$response = $controller->update_many( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $response );

		return $response->get_data()['data'];
	}
}
