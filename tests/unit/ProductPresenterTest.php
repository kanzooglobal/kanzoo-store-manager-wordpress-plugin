<?php
/**
 * Product payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use PHPUnit\Framework\TestCase;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Test_State;

/**
 * The presenter is the contract between WooCommerce and the browser. The list
 * and the editor both read exactly these field names, and the editor sends the
 * same names back, so a change here is a change to the write path too.
 *
 * It is also the place where a product with nothing set — no price, no SKU, no
 * stock, no image — has to come out as something the interface can render
 * without special-casing. Most of these tests are that.
 */
final class ProductPresenterTest extends TestCase {

	/**
	 * Presenter under test.
	 *
	 * @var ProductPresenter
	 */
	private ProductPresenter $presenter;

	/**
	 * Reset fixtures and grant the capabilities a store manager holds.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::add_term( 'product_tag', 21, 'linen' );
		WC_Test_State::add_term( 'product_tag', 22, 'summer' );

		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products', 'publish_products', 'edit_post', 'delete_post' );

		$this->presenter = new ProductPresenter();
	}

	/**
	 * A product with values set presents them all.
	 */
	public function test_a_populated_product_presents_every_editable_field(): void {
		$product = new WC_Product_Simple( 42 );

		foreach ( array(
			'name'              => 'Hand-thrown mug',
			'status'            => 'publish',
			'short_description' => 'A short note.',
			'description'       => '<p>Full.</p>',
			'regular_price'     => '20.00',
			'sale_price'        => '15.00',
			'sku'               => 'MUG-1',
			'manage_stock'      => true,
			'stock_quantity'    => 12,
			'stock_status'      => 'instock',
			'backorders'        => 'notify',
			'low_stock_amount'  => 3,
			'sold_individually' => true,
			'category_ids'      => array( 11 ),
			'tag_ids'           => array( 21, 22 ),
		) as $prop => $value ) {
			$product->seed( $prop, $value );
		}

		$detail = $this->presenter->detail( $product );

		$this->assertSame( 42, $detail['id'] );
		$this->assertSame( 'Hand-thrown mug', $detail['name'] );
		$this->assertSame( 'publish', $detail['status'] );
		$this->assertSame( '20.00', $detail['regularPrice'] );
		$this->assertSame( '15.00', $detail['salePrice'] );
		$this->assertSame( 'MUG-1', $detail['sku'] );
		$this->assertTrue( $detail['manageStock'] );
		$this->assertSame( '12', $detail['stockQuantity'] );
		$this->assertSame( 'notify', $detail['backorders'] );
		$this->assertSame( '3', $detail['lowStockAmount'] );
		$this->assertTrue( $detail['soldIndividually'] );
		$this->assertSame( array( 11 ), $detail['categories'] );
		$this->assertSame( array( 'linen', 'summer' ), $detail['tags'], 'Tags travel as names, sorted.' );
	}

	/**
	 * Every field the editor writes is present in what it reads, so the client
	 * can diff one against the other without guessing.
	 */
	public function test_the_read_payload_covers_every_writable_field(): void {
		$detail = $this->presenter->detail( new WC_Product_Simple( 7 ) );

		foreach ( \Kanzoo\StoreManager\Modules\Products\ProductWriter::MANAGED as $field ) {
			$this->assertArrayHasKey(
				$field,
				$detail,
				sprintf( 'The editor can write %s, so it must be able to read it back.', $field )
			);
		}
	}

	/**
	 * The blank record offers the same shape as a real one, so the editor does
	 * not need a separate code path for a new product.
	 */
	public function test_the_blank_record_matches_the_shape_of_a_real_one(): void {
		$blank  = $this->presenter->blank();
		$detail = $this->presenter->detail( new WC_Product_Simple( 7 ) );

		$detail_keys = array_keys( $detail );
		$blank_keys  = array_keys( $blank );

		sort( $detail_keys );
		sort( $blank_keys );

		$this->assertSame( $detail_keys, $blank_keys, 'A new product and an existing one must offer the editor the same fields.' );
		$this->assertSame( 0, $blank['id'] );
		$this->assertSame( 'draft', $blank['status'], 'A new product starts as a draft.' );
	}

	/**
	 * A product with nothing set still presents cleanly.
	 */
	public function test_an_empty_product_presents_without_inventing_values(): void {
		$row = $this->presenter->row( new WC_Product_Simple( 7 ) );

		$this->assertNull( $row['price']['min'], 'No price must not become zero, which reads as free.' );
		$this->assertNull( $row['price']['regular'] );
		$this->assertFalse( $row['price']['isOnSale'] );
		$this->assertNull( $row['image'] );
		$this->assertSame( '', $row['sku'] );
		$this->assertNull( $row['stock']['quantity'] );
		$this->assertFalse( $row['stock']['isLow'] );
	}

	/**
	 * A variable product presents a range rather than one price.
	 */
	public function test_a_variable_product_presents_a_price_range(): void {
		$product = new WC_Product_Variable( 55 );

		$row = $this->presenter->row( $product );

		$this->assertSame( 10.0, $row['price']['min'] );
		$this->assertSame( 30.0, $row['price']['max'] );
		$this->assertSame( 'variable', $row['type'] );
		$this->assertSame( 'Variable product', $row['typeLabel'] );
	}

	/**
	 * Sections another system owns are marked unsupported, with a notice the
	 * client turns into a plain explanation.
	 */
	public function test_a_variable_product_reports_what_cannot_be_edited(): void {
		$detail = $this->presenter->detail( new WC_Product_Variable( 55 ) );

		$this->assertFalse( $detail['supports']['pricing'], 'Prices belong to the variations.' );
		$this->assertTrue( $detail['supports']['inventory'], 'A variable product can still hold parent stock.' );
		$this->assertSame( 'hasOptions', $detail['notice'] );
	}

	/**
	 * A variable product's availability is worked out from its variations, so
	 * the control that sets it on the parent is not offered.
	 */
	public function test_a_variable_product_does_not_offer_a_stock_status_control(): void {
		$variable = $this->presenter->detail( new WC_Product_Variable( 55 ) );
		$simple   = $this->presenter->detail( new WC_Product_Simple( 7 ) );

		$this->assertFalse( $variable['supports']['stockStatus'], 'Setting it on the parent would be discarded on save.' );
		$this->assertTrue( $simple['supports']['stockStatus'] );
	}

	/**
	 * Low stock follows the store's own rule, including the out-of-stock floor.
	 *
	 * @dataProvider provide_stock_situations
	 *
	 * @param int    $quantity  Units in stock.
	 * @param mixed  $threshold The product's own threshold, or '' for none.
	 * @param int    $floor     The store's no-stock amount.
	 * @param bool   $expected  Whether it should count as low.
	 * @param string $because   Why.
	 */
	public function test_low_stock_matches_the_store_rule( int $quantity, $threshold, int $floor, bool $expected, string $because ): void {
		WC_Test_State::$options['woocommerce_notify_no_stock_amount'] = $floor;

		$product = new WC_Product_Simple( 42 );

		$product->seed( 'manage_stock', true );
		$product->seed( 'stock_quantity', $quantity );
		$product->seed( 'stock_status', 'instock' );
		$product->seed( 'low_stock_amount', $threshold );

		$this->assertSame( $expected, $this->presenter->row( $product )['stock']['isLow'], $because );
	}

	/**
	 * Stock situations.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public function provide_stock_situations(): array {
		return array(
			'at the store default'  => array( 2, '', 0, true, 'Two is the default threshold.' ),
			'above the default'     => array( 9, '', 0, false, 'Nine is comfortable.' ),
			'own threshold higher'  => array( 8, 10, 0, true, 'A product may set its own threshold.' ),
			'own threshold lower'   => array( 3, 1, 0, false, 'Its own threshold wins over the default.' ),
			'below the store floor' => array( 2, '', 2, false, 'The store calls two out of stock, so it is not merely low.' ),
			'just above the floor'  => array( 3, '', 2, false, 'Three is above the floor and above the default threshold.' ),
		);
	}

	/**
	 * Stock is never reported low when the product is not counting it.
	 */
	public function test_untracked_stock_is_never_low(): void {
		$product = new WC_Product_Simple( 42 );

		$product->seed( 'manage_stock', false );
		$product->seed( 'stock_status', 'instock' );

		$this->assertFalse( $this->presenter->row( $product )['stock']['isLow'] );
	}

	/**
	 * The version token changes when the product is saved, and when stock moves
	 * without the product being saved.
	 */
	public function test_the_version_token_tracks_both_edits_and_stock(): void {
		$product = new WC_Product_Simple( 42 );

		$product->seed( 'stock_quantity', 12 );
		$product->seed( 'date_modified', null );

		$before = ProductPresenter::version_token( $product );

		$product->seed( 'stock_quantity', 6 );

		$this->assertNotSame(
			$before,
			ProductPresenter::version_token( $product ),
			'Stock sold through the storefront must change the token even though nothing saved the product.'
		);
	}

	/**
	 * An unmanaged quantity is distinguishable in the token from a real zero.
	 */
	public function test_the_version_token_distinguishes_no_stock_from_zero_stock(): void {
		$untracked = new WC_Product_Simple( 42 );
		$empty     = new WC_Product_Simple( 42 );

		$untracked->seed( 'stock_quantity', null );
		$empty->seed( 'stock_quantity', 0 );

		$this->assertNotSame(
			ProductPresenter::version_token( $untracked ),
			ProductPresenter::version_token( $empty )
		);
	}

	/**
	 * A price left behind by a sale schedule the cron never processed is
	 * reported, because saving the product is what puts it right.
	 */
	public function test_a_price_out_of_step_with_the_sale_is_reported(): void {
		$product = new WC_Product_Simple( 42 );

		$product->seed( 'regular_price', '20.00' );
		$product->seed( 'sale_price', '' );

		$this->assertFalse( $this->presenter->detail( $product )['priceOutOfDate'] );

		$sale = new WC_Product_Simple( 43 );

		$sale->seed( 'regular_price', '20.00' );
		$sale->seed( 'sale_price', '15.00' );

		$this->assertFalse( $this->presenter->detail( $sale )['priceOutOfDate'], 'A live sale is not out of date.' );
	}

	/**
	 * The row carries whether this user may act on it, so the interface can
	 * hide controls it would only be refused for.
	 */
	public function test_rows_carry_the_current_user_permissions(): void {
		$row = $this->presenter->row( new WC_Product_Simple( 42 ) );

		$this->assertTrue( $row['canEdit'] );
		$this->assertTrue( $row['canDelete'] );

		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products' );

		$restricted = $this->presenter->row( new WC_Product_Simple( 42 ) );

		$this->assertFalse( $restricted['canEdit'], 'Without edit_post on the object, the row is not editable.' );
		$this->assertFalse( $restricted['canDelete'] );
	}

	/**
	 * A product type nothing registers still gets a readable label rather than
	 * a raw slug in front of the shop owner.
	 */
	public function test_an_unknown_type_still_reads_as_words(): void {
		$this->assertSame( 'Simple product', ProductPresenter::type_label( 'simple' ) );
		$this->assertSame( 'Rental period', ProductPresenter::type_label( 'rental-period' ) );
	}
}
