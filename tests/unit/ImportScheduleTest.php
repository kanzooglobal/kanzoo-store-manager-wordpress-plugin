<?php
/**
 * Reading WooCommerce's analytics import schedule, version by version.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Automattic\WooCommerce\Internal\Admin\Schedulers\OrdersScheduler;
use KZSM_Test\WooCommerce_10_4\OrdersScheduler as Scheduler_10_4;
use KZSM_Test\WooCommerce_10_5\OrdersScheduler as Scheduler_10_5;
use KZSM_Test\WooCommerce_10_9\Features as Features_10_9;
use KZSM_Test\WooCommerce_10_9\OrdersScheduler as Scheduler_10_9;
use Kanzoo\StoreManager\Modules\Reports\ImportSchedule;
use PHPUnit\Framework\TestCase;
use WC_Test_State;

/**
 * WooCommerce has answered "does this store import orders on a schedule?"
 * three ways since 10.4, and in 10.5 to 10.9 the method that answers it is
 * private. `method_exists()` is true for a private method and calling it
 * throws, which is how the first version of this check lost the reports
 * screen's notices on those versions. Each era's double here keeps its
 * deciding method private and throws if it is reached.
 */
final class ImportScheduleTest extends TestCase {

	/**
	 * No options, the feature on, the default interval.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		Features_10_9::$scheduled_import = true;
		OrdersScheduler::$scheduled      = false;
		OrdersScheduler::$interval       = 12 * HOUR_IN_SECONDS;
		unset( $GLOBALS['kzsm_test_filters'] );
	}

	/**
	 * Forget hooked filters.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_filters'] );

		parent::tearDown();
	}

	/**
	 * A schedule read from WooCommerce 10.9's shape.
	 *
	 * @param string $scheduler Importer class.
	 */
	private function minutes( string $scheduler ): int {
		return ( new ImportSchedule( '\\' . $scheduler, '\\' . Features_10_9::class ) )->minutes();
	}

	/**
	 * WooCommerce 11 answers itself.
	 */
	public function test_woocommerce_11_is_asked(): void {
		$this->assertSame( 0, $this->minutes( OrdersScheduler::class ) );

		OrdersScheduler::$scheduled = true;
		$this->assertSame( 720, $this->minutes( OrdersScheduler::class ) );
	}

	/**
	 * WooCommerce 10.5 to 10.9 are read from their options, never their private method.
	 */
	public function test_woocommerce_10_9_is_read_from_its_options(): void {
		$this->assertSame( 0, $this->minutes( Scheduler_10_9::class ), 'Neither option: imported as placed.' );

		WC_Test_State::$options['woocommerce_analytics_scheduled_import'] = 'yes';
		$this->assertSame( 720, $this->minutes( Scheduler_10_9::class ) );

		WC_Test_State::$options['woocommerce_analytics_scheduled_import'] = 'no';
		$this->assertSame( 0, $this->minutes( Scheduler_10_9::class ) );

		unset( WC_Test_State::$options['woocommerce_analytics_scheduled_import'] );
		WC_Test_State::$options['woocommerce_analytics_immediate_import'] = 'no';
		$this->assertSame( 720, $this->minutes( Scheduler_10_9::class ), 'The legacy option, inverted.' );

		WC_Test_State::$options['woocommerce_analytics_scheduled_import'] = 'yes';
		Features_10_9::$scheduled_import                                  = false;
		$this->assertSame( 0, $this->minutes( Scheduler_10_9::class ), 'The feature switched off wins.' );
	}

	/**
	 * WooCommerce 10.5 has no legacy option to fall back to.
	 */
	public function test_woocommerce_10_5_ignores_the_legacy_option(): void {
		WC_Test_State::$options['woocommerce_analytics_immediate_import'] = 'no';
		$this->assertSame( 0, $this->minutes( Scheduler_10_5::class ) );

		WC_Test_State::$options['woocommerce_analytics_scheduled_import'] = 'yes';
		$this->assertSame( 720, $this->minutes( Scheduler_10_5::class ) );
	}

	/**
	 * WooCommerce 10.4 imports immediately unless switched off, and filters its interval inline.
	 */
	public function test_woocommerce_10_4_is_read_from_its_immediate_option(): void {
		$this->assertSame( 0, $this->minutes( Scheduler_10_4::class ) );

		WC_Test_State::$options['woocommerce_analytics_immediate_import'] = false;
		$this->assertSame( 720, $this->minutes( Scheduler_10_4::class ) );

		$GLOBALS['kzsm_test_filters']['woocommerce_analytics_import_interval'][] = static function () {
			return 15 * MINUTE_IN_SECONDS;
		};
		$this->assertSame( 15, $this->minutes( Scheduler_10_4::class ) );
	}

	/**
	 * A WooCommerce with no importer, or before 10.4, has no schedule.
	 */
	public function test_older_woocommerce_has_no_schedule(): void {
		$this->assertSame( 0, $this->minutes( 'KZSM_Test\\NoSuchScheduler' ) );
	}
}
