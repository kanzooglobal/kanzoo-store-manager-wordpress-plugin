<?php
/**
 * The SQL behind the stock filters, the dashboard's alerts and product search.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Dashboard\DashboardService;
use Kanzoo\StoreManager\Modules\Inventory\InventoryPresenter;
use Kanzoo\StoreManager\Modules\Inventory\InventoryQuery;
use Kanzoo\StoreManager\Modules\Products\ProductPresenter;
use Kanzoo\StoreManager\Modules\Products\ProductQuery;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Product;
use WC_Test_State;

/**
 * Each of these questions is answered by SQL the plugin adds to WordPress's
 * query, run here against a real SQL engine over the tables WooCommerce keeps.
 *
 * The catalogue holds the cases WooCommerce's lookup table makes awkward.
 * WooCommerce writes no quantity for anything not counting stock of its own,
 * which covers a product with variations that leaves counting to them and a
 * variation drawing on its product's stock; and it gives both an availability
 * that repeats someone else's. Every question used to count them as if they
 * stood alone.
 */
final class StockQueriesTest extends TestCase {

	/**
	 * Build the catalogue.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::$options['kzsm_settings'] = array();
		Settings::flush();

		$GLOBALS['kzsm_test_caps']    = array( 'kzsm_access_manager', 'edit_products', 'edit_post' );
		$GLOBALS['wpdb']              = new \wpdb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The test's own database, removed in tearDown().
		$GLOBALS['kzsm_test_filters'] = array();

		// Counted, and down to the store's threshold of two.
		$this->item( 10, 'Brass picture hook', 'simple', 0, 2, 'instock', 'WS-10' );

		// Not counted at all.
		$this->item( 11, 'Linen table runner', 'simple', 0, null, 'instock', 'WS-11' );

		// Stock on the variations; the product warns at five, its variations do not say.
		$this->item( 20, 'Indigo cushion cover', 'variable', 0, null, 'instock', 'WS-20', '5' );
		$this->item( 21, 'Indigo cushion cover — Small', 'variation', 20, 10, 'instock', 'WS-21' );
		$this->item( 22, 'Indigo cushion cover — Large', 'variation', 20, 3, 'instock', 'WS-22' );

		// Counted on the product itself, which has sold out; both sizes draw on it.
		$this->item( 30, 'Oak salad servers', 'variable', 0, 0, 'outofstock', 'WS-30' );
		$this->item( 31, 'Oak salad servers — Small', 'variation', 30, null, 'outofstock', 'WS-31' );
		$this->item( 32, 'Oak salad servers — Large', 'variation', 30, null, 'outofstock', 'WS-32' );

		// Stock on the variations, every one of them sold out.
		$this->item( 40, 'Wool throw blanket', 'variable', 0, null, 'outofstock', 'WS-40' );
		$this->item( 41, 'Wool throw blanket — Grey', 'variation', 40, 0, 'outofstock', 'WS-41' );
		$this->item( 42, 'Wool throw blanket — Oat', 'variation', 40, 0, 'outofstock', 'WS-42' );

		// Neither the product nor its one variation counts anything.
		$this->item( 50, 'Rattan tray', 'variable', 0, null, 'instock', 'WS-50' );
		$this->item( 51, 'Rattan tray — Round', 'variation', 50, null, 'instock', 'WS-51' );
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_caps'], $GLOBALS['wpdb'], $GLOBALS['kzsm_test_filters'] );

		parent::tearDown();
	}

	/**
	 * "Not counted" lists what really counts nothing.
	 *
	 * A product with variations used to be listed because its own row had no
	 * quantity, even with every variation counted, and a variation drawing on
	 * its product's count was listed as not counted.
	 */
	public function test_not_counted_lists_only_what_counts_nothing(): void {
		$this->assertSame( array( 11, 50 ), $this->stock_screen( 'untracked' ) );
	}

	/**
	 * "Running low" takes a variation's threshold from its product.
	 *
	 * The large cushion has three left and no threshold of its own; its
	 * product warns at five, and so does WooCommerce, and so does the line's
	 * badge. The filter used to go straight to the store's threshold of two.
	 */
	public function test_running_low_uses_the_products_threshold_for_its_variations(): void {
		$this->assertSame( array( 10, 20 ), $this->stock_screen( 'lowstock' ) );
	}

	/**
	 * Products with the same name come back in a settled order.
	 */
	public function test_products_with_the_same_name_are_ordered_by_id_as_well(): void {
		$this->item( 60, 'Gift card', 'simple', 0, 5, 'instock', 'GIFT-1' );
		$this->item( 61, 'Gift card', 'simple', 0, 5, 'instock', 'GIFT-2' );

		$this->assertSame( array( 60, 61 ), $this->stock_screen( 'all', 'Gift card' ) );

		$ordered = array_values( preg_grep( '/ORDER BY/', $GLOBALS['wpdb']->queries ) );

		$this->assertStringContainsString( 'ORDER BY wp_posts.post_title ASC, wp_posts.ID ASC', (string) end( $ordered ) );
	}

	/**
	 * The dashboard counts each sold-out item once.
	 *
	 * The oak servers count on the product, so the product is the alert and its
	 * sizes repeat it. The blanket's stock is on its colours, so they are the
	 * alerts and the product's own sold-out status repeats them. Six alerts
	 * used to be counted where three things had sold out.
	 */
	public function test_the_dashboard_counts_each_sold_out_item_once(): void {
		$this->assertSame( 3, ( new DashboardService() )->count_out_of_stock() );
	}

	/**
	 * The dashboard's running-low count takes a variation's threshold from its product.
	 */
	public function test_the_dashboard_uses_the_products_threshold_for_its_variations(): void {
		$this->assertSame( 2, ( new DashboardService() )->count_low_stock() );
	}

	/**
	 * The Products list finds a product by one of its variations' codes, as
	 * the stock screen does.
	 */
	public function test_the_products_list_finds_a_product_by_a_variations_code(): void {
		$presenter = new ProductPresenter();
		$result    = ( new ProductQuery( $presenter ) )->search( array( 'search' => 'WS-22' ) );

		$this->assertSame( array( 20 ), array_column( $result['items'], 'id' ) );
	}

	/**
	 * The ids a stock filter lists, in order.
	 *
	 * @param string $filter Filter.
	 * @param string $search Search term.
	 *
	 * @return array<int, int>
	 */
	private function stock_screen( string $filter, string $search = '' ): array {
		$result = ( new InventoryQuery( new InventoryPresenter() ) )->run(
			array(
				'page'     => 1,
				'per_page' => 20,
				'search'   => $search,
				'filter'   => $filter,
				'orderby'  => 'title',
				'order'    => 'asc',
			)
		);

		return array_column( $result['items'], 'id' );
	}

	/**
	 * A product or variation, stored where WooCommerce stores it.
	 *
	 * @param int      $id        Id.
	 * @param string   $title     Name.
	 * @param string   $type      simple, variable or variation.
	 * @param int      $parent_id Product id, for a variation.
	 * @param int|null $quantity  Quantity, or null when not counting its own stock.
	 * @param string   $status    Availability.
	 * @param string   $sku       Reference code.
	 * @param string   $threshold Low-stock threshold, or ''.
	 */
	private function item( int $id, string $title, string $type, int $parent_id, ?int $quantity, string $status, string $sku, string $threshold = '' ): void {
		$database = $GLOBALS['wpdb'];

		$database->insert(
			$database->posts,
			array(
				'ID'          => $id,
				'post_title'  => $title,
				'post_type'   => 'variation' === $type ? 'product_variation' : 'product',
				'post_status' => 'publish',
				'post_parent' => $parent_id,
			)
		);
		$database->insert(
			$database->wc_product_meta_lookup,
			array(
				'product_id'     => $id,
				'sku'            => $sku,
				'stock_quantity' => $quantity,
				'stock_status'   => $status,
			)
		);

		if ( '' !== $threshold ) {
			$database->insert(
				$database->postmeta,
				array(
					'post_id'    => $id,
					'meta_key'   => '_low_stock_amount', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => $threshold, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
		}

		$classes = array(
			'simple'    => \WC_Product_Simple::class,
			'variable'  => \WC_Product_Variable::class,
			'variation' => \WC_Product_Variation::class,
		);

		/**
		 * The object WooCommerce would load for it.
		 *
		 * @var WC_Product $product
		 */
		$product = new $classes[ $type ]( $id );

		$product->seed( 'name', $title );
		$product->seed( 'status', 'publish' );
		$product->seed( 'sku', $sku );
		$product->seed( 'parent_id', $parent_id );
		$product->seed( 'manage_stock', null !== $quantity );
		$product->seed( 'stock_quantity', $quantity );
		$product->seed( 'stock_status', $status );
		$product->seed( 'low_stock_amount', $threshold );

		WC_Test_State::$products[ $id ] = $product;
	}
}
