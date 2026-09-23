<?php
/**
 * Which orders the dashboard and a customer's page list.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Customers\CustomerPresenter;
use Kanzoo\StoreManager\Modules\Customers\CustomerQuery;
use Kanzoo\StoreManager\Modules\Dashboard\DashboardService;
use Kanzoo\StoreManager\Modules\Orders\OrderPresenter;
use PHPUnit\Framework\TestCase;
use WC_Test_State;

/**
 * An order in the trash or a checkout draft is not found when opened, so no
 * list offers one. The Orders screen already leaves them out; the dashboard's
 * recent orders and a customer's orders ask for the same statuses.
 */
final class OrderListStatusesTest extends TestCase {

	/**
	 * A store whose statuses include WooCommerce Blocks' checkout draft.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();

		$GLOBALS['kzsm_test_filters']['wc_order_statuses'][] = static function ( array $statuses ): array {
			return $statuses + array( 'wc-checkout-draft' => 'Draft' );
		};
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_filters']['wc_order_statuses'] );

		parent::tearDown();
	}

	/**
	 * The statuses the last order query asked for.
	 *
	 * @return array<int, string>
	 */
	private function asked_for(): array {
		$last = end( WC_Test_State::$order_queries );

		return (array) ( $last['status'] ?? array() );
	}

	/**
	 * The dashboard's recent orders.
	 */
	public function test_the_dashboard_lists_only_orders_that_open(): void {
		( new DashboardService() )->recent_orders();

		$this->assertContains( 'wc-processing', $this->asked_for() );
		$this->assertNotContains( 'wc-checkout-draft', $this->asked_for() );
	}

	/**
	 * A customer's orders.
	 */
	public function test_a_customer_page_lists_only_orders_that_open(): void {
		$query  = new CustomerQuery( new CustomerPresenter( new OrderPresenter() ) );
		$method = new \ReflectionMethod( $query, 'orders_for' );

		$method->setAccessible( true );
		$method->invoke( $query, array( 'user_id' => 7 ) );

		$this->assertContains( 'wc-processing', $this->asked_for() );
		$this->assertNotContains( 'wc-checkout-draft', $this->asked_for() );
	}
}
