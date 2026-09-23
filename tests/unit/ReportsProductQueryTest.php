<?php
/**
 * Which WooCommerce query the product report uses.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Automattic\WooCommerce\Admin\API\Reports\Test_Queries;
use Kanzoo\StoreManager\Modules\Reports\DateRange;
use Kanzoo\StoreManager\Modules\Reports\ReportsQuery;
use PHPUnit\Framework\TestCase;

/**
 * WooCommerce 9.3 deprecated the per-report query classes, and from 9.3.3 each
 * use of the old products class logs deprecation lines on every request. The
 * report uses the generic query where WooCommerce has it, and the old class
 * only where it does not.
 */
final class ReportsProductQueryTest extends TestCase {

	/**
	 * Forget earlier queries.
	 */
	protected function setUp(): void {
		parent::setUp();

		Test_Queries::$built = array();
	}

	/**
	 * A fixed range.
	 */
	private function range(): DateRange {
		return DateRange::resolve( 'today', '', '', new \DateTimeImmutable( '2026-09-15 14:30:00', new \DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * With the generic query available, the deprecated class is never built.
	 */
	public function test_the_generic_query_is_used_where_woocommerce_has_it(): void {
		$rows = ( new ReportsQuery() )->top_products( $this->range(), 'items_sold', 5 );

		$this->assertCount( 1, Test_Queries::$built );
		$this->assertSame( 'Automattic\\WooCommerce\\Admin\\API\\Reports\\GenericQuery', Test_Queries::$built[0]['class'] );
		$this->assertSame( 'products', Test_Queries::$built[0]['name'], 'The name picks the report-products data store and its filters.' );
		$this->assertSame( 'items_sold', Test_Queries::$built[0]['args']['orderby'] );
		$this->assertSame( 7, $rows[0]['productId'] );
	}

	/**
	 * On a WooCommerce before 9.3 the old class is still used.
	 */
	public function test_an_older_woocommerce_still_gets_its_report(): void {
		$query = new ReportsQuery( array( 'Automattic\\WooCommerce\\Admin\\API\\Reports\\NotInThisVersion', '\\Automattic\\WooCommerce\\Admin\\API\\Reports\\Products\\Query' ) );
		$rows  = $query->top_products( $this->range(), 'net_revenue', 5 );

		$this->assertCount( 1, Test_Queries::$built );
		$this->assertSame( 'Automattic\\WooCommerce\\Admin\\API\\Reports\\Products\\Query', Test_Queries::$built[0]['class'] );
		$this->assertSame( 9, $rows[0]['productId'] );
	}

	/**
	 * Without either, there is no report rather than an error.
	 */
	public function test_no_query_means_no_report(): void {
		$query = new ReportsQuery( array( 'Missing\\One', 'Missing\\Two' ) );

		$this->assertNull( $query->top_products( $this->range(), 'net_revenue', 5 ) );
	}
}
