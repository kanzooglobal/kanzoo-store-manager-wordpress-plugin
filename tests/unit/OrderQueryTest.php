<?php
/**
 * Finding orders.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Orders\OrderPresenter;
use Kanzoo\StoreManager\Modules\Orders\OrderQuery;
use PHPUnit\Framework\TestCase;
use WC_DateTime;
use WC_Order;
use WC_Test_State;

/**
 * The orders screen has to find the same orders whichever engine stores them.
 *
 * The failure these tests exist for is the quiet one. With the order tables
 * on, WooCommerce's search_orders() is a query with no limit, so it returns
 * WooCommerce's default page of ten: a search that matched twenty-five orders
 * showed ten, said there were ten, and did not say it had stopped.
 */
final class OrderQueryTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		$GLOBALS['kzsm_test_filters'] = array();
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_filters'] );

		parent::tearDown();
	}

	/**
	 * Store an order.
	 *
	 * @param int                  $id    Order id; later ids are newer.
	 * @param array<string, mixed> $props Property overrides.
	 */
	private function order( int $id, array $props = array() ): WC_Order {
		$order = new WC_Order(
			$id,
			array_merge(
				array(
					'billing_first_name' => 'Sam',
					'billing_last_name'  => 'Smith',
					'date_created'       => new WC_DateTime( '@' . ( 1700000000 + $id * 60 ) ),
				),
				$props
			)
		);

		WC_Test_State::$orders[ $id ] = $order;

		return $order;
	}

	/**
	 * Run a query.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, truncated: bool}
	 */
	private function run_query( array $args ): array {
		return ( new OrderQuery( new OrderPresenter() ) )->run( $args );
	}

	/**
	 * The ids of a page of results.
	 *
	 * @param array{items: array<int, array<string, mixed>>} $result Query result.
	 *
	 * @return array<int, int>
	 */
	private function ids( array $result ): array {
		return array_map(
			static function ( array $row ): int {
				return (int) $row['id'];
			},
			$result['items']
		);
	}

	/**
	 * Block checkout adds its drafts to WooCommerce's list of statuses.
	 */
	private function register_checkout_drafts(): void {
		$GLOBALS['kzsm_test_filters']['wc_order_statuses'][] = static function ( array $statuses ): array {
			$statuses['wc-checkout-draft'] = 'Draft';

			return $statuses;
		};
	}

	/**
	 * On the order tables a search finds every match, not the first ten.
	 */
	public function test_an_order_table_search_is_not_cut_short_at_ten(): void {
		WC_Test_State::$hpos = true;

		for ( $id = 1; $id <= 25; $id++ ) {
			$this->order( $id );
		}

		$this->order( 90, array( 'billing_last_name' => 'Jones' ) );

		$result = $this->run_query(
			array(
				'search'   => 'smith',
				'per_page' => 20,
			)
		);

		$this->assertSame( 25, $result['total'] );
		$this->assertCount( 20, $result['items'] );
		$this->assertFalse( $result['truncated'] );
		$this->assertNotContains( 90, $this->ids( $result ) );
	}

	/**
	 * Past the cap the search says so, and what it drops is the oldest.
	 */
	public function test_an_order_table_search_past_the_cap_keeps_the_newest_and_says_so(): void {
		WC_Test_State::$hpos = true;

		for ( $id = 1; $id <= OrderQuery::MAX_SEARCH_RESULTS + 3; $id++ ) {
			$this->order( $id );
		}

		$result = $this->run_query(
			array(
				'search'   => 'smith',
				'per_page' => 1,
				'orderby'  => 'date',
				'order'    => 'ASC',
			)
		);

		$this->assertSame( OrderQuery::MAX_SEARCH_RESULTS, $result['total'] );
		$this->assertTrue( $result['truncated'] );
		$this->assertSame( array( 4 ), $this->ids( $result ), 'The three oldest matches should be the ones left out.' );
	}

	/**
	 * A search of exactly the cap is complete, and says so.
	 */
	public function test_an_order_table_search_of_exactly_the_cap_is_not_truncated(): void {
		WC_Test_State::$hpos = true;

		for ( $id = 1; $id <= OrderQuery::MAX_SEARCH_RESULTS; $id++ ) {
			$this->order( $id );
		}

		$result = $this->run_query( array( 'search' => 'smith' ) );

		$this->assertSame( OrderQuery::MAX_SEARCH_RESULTS, $result['total'] );
		$this->assertFalse( $result['truncated'] );
	}

	/**
	 * On the order tables, the status asked for narrows the search before the
	 * cap, not after it.
	 *
	 * Otherwise the newest matches fill the cap first, and a search for a
	 * common word narrowed to on-hold orders finds none when every on-hold
	 * match is older than the newest five hundred.
	 */
	public function test_an_order_table_search_applies_the_status_before_the_cap(): void {
		WC_Test_State::$hpos = true;

		for ( $id = 1; $id <= 3; $id++ ) {
			$this->order( $id, array( 'status' => 'on-hold' ) );
		}

		for ( $id = 10; $id < 10 + OrderQuery::MAX_SEARCH_RESULTS + 5; $id++ ) {
			$this->order( $id );
		}

		$result = $this->run_query(
			array(
				'search' => 'smith',
				'status' => 'on-hold',
			)
		);

		$this->assertSame( array( 3, 2, 1 ), $this->ids( $result ) );
		$this->assertFalse( $result['truncated'] );
	}

	/**
	 * On the order tables, the dates asked for narrow the search before the
	 * cap too.
	 */
	public function test_an_order_table_search_applies_the_dates_before_the_cap(): void {
		WC_Test_State::$hpos = true;

		$this->order( 1, array( 'date_created' => new WC_DateTime( '@' . strtotime( '2023-01-10 09:00:00 UTC' ) ) ) );
		$this->order( 2, array( 'date_created' => new WC_DateTime( '@' . strtotime( '2023-01-20 09:00:00 UTC' ) ) ) );

		for ( $id = 10; $id < 10 + OrderQuery::MAX_SEARCH_RESULTS + 5; $id++ ) {
			$this->order( $id );
		}

		$result = $this->run_query(
			array(
				'search' => 'smith',
				'from'   => '2023-01-01',
				'to'     => '2023-01-31',
			)
		);

		$this->assertSame( array( 2, 1 ), $this->ids( $result ) );
		$this->assertFalse( $result['truncated'] );
	}

	/**
	 * On posts, past the cap the search keeps the newest orders.
	 *
	 * The posts engine's search returns ids in whatever order its queries
	 * found them, oldest first here as it tends to be on a real database, so
	 * cutting that list at the cap kept the oldest matches and dropped the
	 * most recent ones.
	 */
	public function test_a_posts_search_past_the_cap_keeps_the_newest(): void {
		for ( $id = 1; $id <= OrderQuery::MAX_SEARCH_RESULTS + 3; $id++ ) {
			$this->order( $id );
		}

		$result = $this->run_query(
			array(
				'search'   => 'smith',
				'per_page' => 1,
				'orderby'  => 'date',
				'order'    => 'ASC',
			)
		);

		$this->assertTrue( $result['truncated'] );
		$this->assertSame( array( 4 ), $this->ids( $result ), 'The three oldest matches should be the ones left out.' );

		$newest = $this->run_query(
			array(
				'search'   => 'smith',
				'per_page' => 1,
			)
		);

		$this->assertSame( array( OrderQuery::MAX_SEARCH_RESULTS + 3 ), $this->ids( $newest ) );
	}

	/**
	 * A plugin that adds matches to WooCommerce's order-table search still
	 * adds them here.
	 */
	public function test_an_order_table_search_keeps_woocommerces_search_filter(): void {
		WC_Test_State::$hpos = true;

		$this->order( 1 );
		$this->order( 2, array( 'billing_last_name' => 'Jones' ) );

		$GLOBALS['kzsm_test_filters']['woocommerce_cot_shop_order_search_results'][] = static function ( array $ids, string $term ): array {
			// A tracking-number search, as a shipping plugin would add.
			return 'TRK-2' === $term ? array_merge( $ids, array( 2 ) ) : $ids;
		};

		$result = $this->run_query( array( 'search' => 'TRK-2' ) );

		$this->assertSame( array( 2 ), $this->ids( $result ) );
	}

	/**
	 * On posts a search still goes through the data store, whose search is the
	 * only one that reads an order's details there.
	 */
	public function test_a_posts_search_goes_through_the_data_store(): void {
		for ( $id = 1; $id <= 25; $id++ ) {
			$this->order( $id );
		}

		$result = $this->run_query(
			array(
				'search'   => 'smith',
				'per_page' => 20,
			)
		);

		$this->assertSame( 25, $result['total'] );
		$this->assertCount( 20, $result['items'] );
	}

	/**
	 * The posts engine's search looks at every order, so the trash, checkout
	 * drafts and refunds are left out here.
	 */
	public function test_a_search_leaves_out_what_the_lists_never_show(): void {
		$this->register_checkout_drafts();

		$this->order( 1 );
		$this->order( 2, array( 'status' => 'trash' ) );
		$this->order( 3, array( 'status' => 'checkout-draft' ) );
		$this->order( 4, array( 'type' => 'shop_order_refund' ) );
		$this->order( 5, array( 'status' => 'completed' ) );

		$result = $this->run_query( array( 'search' => 'smith' ) );

		$this->assertSame( array( 5, 1 ), $this->ids( $result ) );
	}

	/**
	 * The list without a search leaves out checkout drafts too, on either
	 * engine, rather than trusting each engine's default.
	 */
	public function test_the_list_leaves_out_checkout_drafts(): void {
		$this->register_checkout_drafts();

		$this->order( 1 );
		$this->order( 2, array( 'status' => 'checkout-draft' ) );
		$this->order( 3, array( 'status' => 'on-hold' ) );

		$this->assertSame( array( 3, 1 ), $this->ids( $this->run_query( array() ) ) );

		// Asking for drafts by name does not bring them back.
		$this->assertSame( array( 3, 1 ), $this->ids( $this->run_query( array( 'status' => 'checkout-draft' ) ) ) );
	}

	/**
	 * Filtering by a status still narrows, with and without a search.
	 */
	public function test_a_status_filter_still_narrows(): void {
		$this->order( 1 );
		$this->order( 2, array( 'status' => 'completed' ) );

		$this->assertSame( array( 2 ), $this->ids( $this->run_query( array( 'status' => 'completed' ) ) ) );
		$this->assertSame(
			array( 2 ),
			$this->ids(
				$this->run_query(
					array(
						'status' => 'completed',
						'search' => 'smith',
					)
				)
			)
		);
	}
}
