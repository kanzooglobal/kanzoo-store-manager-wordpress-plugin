<?php
/**
 * What the reports screen is told about orders not counted yet.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Automattic\WooCommerce\Admin\ReportsSync;
use Automattic\WooCommerce\Internal\Admin\Schedulers\OrdersScheduler;
use Kanzoo\StoreManager\Modules\Reports\ImportSchedule;
use Kanzoo\StoreManager\Modules\Reports\ReportsQuery;
use PHPUnit\Framework\TestCase;

/**
 * From WooCommerce 10 a new store adds orders to its reports every twelve
 * hours instead of as they are placed. Recent orders are then normally
 * missing from the figures, and nobody needs to do anything about it. The
 * reports screen used to call that a backlog an administrator should start;
 * it now says when the figures will catch up, which needs to know the
 * schedule.
 */
final class ReportsBacklogTest extends TestCase {

	/**
	 * A store that imports orders as they are placed, with nothing waiting.
	 */
	protected function setUp(): void {
		parent::setUp();

		unset( $GLOBALS['kzsm_test_transients'] );
		ReportsSync::$importing     = false;
		ReportsSync::$waiting       = array( 'orders' => 0 );
		OrdersScheduler::$scheduled = false;
		OrdersScheduler::$interval  = 12 * HOUR_IN_SECONDS;
	}

	/**
	 * Forget the remembered answer.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_transients'] );

		parent::tearDown();
	}

	/**
	 * Orders imported as they are placed: waiting orders are a backlog.
	 */
	public function test_a_store_that_imports_as_orders_arrive_has_no_schedule(): void {
		ReportsSync::$waiting = array( 'orders' => 7 );

		$backlog = ( new ReportsQuery() )->backlog();

		$this->assertSame( 7, $backlog['pending'] );
		$this->assertSame( 0, $backlog['scheduledMinutes'] );
		$this->assertTrue( $backlog['known'] );
	}

	/**
	 * Orders imported on WooCommerce's default schedule.
	 */
	public function test_a_scheduled_store_says_how_often_it_updates(): void {
		ReportsSync::$waiting       = array( 'orders' => 3 );
		OrdersScheduler::$scheduled = true;

		$backlog = ( new ReportsQuery() )->backlog();

		$this->assertSame( 3, $backlog['pending'] );
		$this->assertSame( 720, $backlog['scheduledMinutes'] );
	}

	/**
	 * A schedule shortened by a filter is reported as it is, in minutes.
	 */
	public function test_a_short_schedule_is_reported_as_it_is(): void {
		OrdersScheduler::$scheduled = true;
		OrdersScheduler::$interval  = 20 * 60;

		$this->assertSame( 20, ( new ReportsQuery() )->backlog()['scheduledMinutes'] );

		unset( $GLOBALS['kzsm_test_transients'] );
		OrdersScheduler::$interval = 6 * HOUR_IN_SECONDS;

		$this->assertSame( 360, ( new ReportsQuery() )->backlog()['scheduledMinutes'] );
	}

	/**
	 * A schedule that cannot be read costs the schedule, never the backlog.
	 */
	public function test_a_schedule_that_cannot_be_read_still_reports_the_backlog(): void {
		ReportsSync::$waiting = array( 'orders' => 5 );

		$broken  = new ImportSchedule( \KZSM_Test\WooCommerce_Broken\OrdersScheduler::class );
		$backlog = ( new ReportsQuery( null, $broken ) )->backlog();

		$this->assertTrue( $backlog['known'] );
		$this->assertSame( 5, $backlog['pending'] );
		$this->assertSame( 0, $backlog['scheduledMinutes'] );
	}
}
