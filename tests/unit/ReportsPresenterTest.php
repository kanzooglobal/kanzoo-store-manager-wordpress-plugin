<?php
/**
 * Reporting payloads.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Reports\DateRange;
use Kanzoo\StoreManager\Modules\Reports\ReportsPresenter;
use PHPUnit\Framework\TestCase;

/**
 * The reports screen shows a figure and, under it, how that figure has moved.
 * A percentage that is wrong, or that is invented out of a period that took
 * nothing, is worse than no percentage at all: the client will act on it.
 */
final class ReportsPresenterTest extends TestCase {

	/**
	 * Build a payload for a period with the given totals.
	 *
	 * @param array<string, float|int|null> $totals   This period.
	 * @param array<string, float|int|null> $previous The period before.
	 *
	 * @return array<string, mixed>
	 */
	private function summary( array $totals, array $previous ): array {
		$range = DateRange::resolve( 'custom', '2026-09-01', '2026-09-30' );

		return ( new ReportsPresenter() )->summary(
			$range,
			$range->previous(),
			array(
				'totals' => $totals,
				'points' => array(),
			),
			$previous,
			null,
			'net_revenue',
			array(
				'ready'     => true,
				'importing' => false,
				'pending'   => 0,
			)
		);
	}

	/**
	 * A rise is reported as a positive percentage.
	 */
	public function test_a_rise_is_a_positive_percentage(): void {
		$payload = $this->summary(
			array(
				'netRevenue'   => 150.0,
				'orders'       => 12,
				'itemsSold'    => 30,
				'averageOrder' => 12.5,
			),
			array(
				'netRevenue'   => 100.0,
				'orders'       => 10,
				'itemsSold'    => 30,
				'averageOrder' => 10.0,
			)
		);

		$this->assertSame( 50.0, $payload['change']['netRevenue'] );
		$this->assertSame( 20.0, $payload['change']['orders'] );
		$this->assertSame( 25.0, $payload['change']['averageOrder'] );
	}

	/**
	 * A fall is reported as a negative percentage.
	 */
	public function test_a_fall_is_a_negative_percentage(): void {
		$payload = $this->summary(
			array(
				'netRevenue' => 40.0,
				'orders'     => 0,
			),
			array(
				'netRevenue' => 100.0,
				'orders'     => 8,
			)
		);

		$this->assertSame( -60.0, $payload['change']['netRevenue'] );
		$this->assertSame( -100.0, $payload['change']['orders'] );
	}

	/**
	 * A period that is unchanged reports no movement, not a missing comparison.
	 */
	public function test_no_movement_reports_zero(): void {
		$payload = $this->summary( array( 'netRevenue' => 100.0 ), array( 'netRevenue' => 100.0 ) );

		$this->assertSame( 0.0, $payload['change']['netRevenue'] );
	}

	/**
	 * Growth from nothing has no percentage, so none is sent.
	 */
	public function test_growth_from_nothing_has_no_percentage(): void {
		$payload = $this->summary( array( 'netRevenue' => 500.0 ), array( 'netRevenue' => 0.0 ) );

		$this->assertNull( $payload['change']['netRevenue'] );
	}

	/**
	 * Neither does growth from a period so small it rounds to nothing.
	 */
	public function test_growth_from_a_rounding_error_has_no_percentage(): void {
		$payload = $this->summary( array( 'netRevenue' => 500.0 ), array( 'netRevenue' => 0.001 ) );

		$this->assertNull( $payload['change']['netRevenue'] );
	}

	/**
	 * A figure that could not be produced is not compared.
	 */
	public function test_a_missing_figure_is_not_compared(): void {
		$payload = $this->summary(
			array(
				'netRevenue'   => 0.0,
				'orders'       => 0,
				'averageOrder' => null,
			),
			array(
				'netRevenue'   => 0.0,
				'orders'       => 0,
				'averageOrder' => null,
			)
		);

		$this->assertNull( $payload['change']['averageOrder'] );
	}

	/**
	 * A comparison period that was in the red still compares in the right
	 * direction: less bad is a rise.
	 */
	public function test_a_negative_comparison_still_points_the_right_way(): void {
		$payload = $this->summary( array( 'netRevenue' => -50.0 ), array( 'netRevenue' => -100.0 ) );

		$this->assertSame( 50.0, $payload['change']['netRevenue'] );
	}

	/**
	 * Percentages are rounded to one decimal place, not handed over raw.
	 */
	public function test_percentages_are_rounded(): void {
		$payload = $this->summary( array( 'netRevenue' => 100.0 ), array( 'netRevenue' => 73.0 ) );

		$this->assertSame( 37.0, $payload['change']['netRevenue'] );
	}

	/**
	 * The breakdown lists the figures in the order they combine, with the sign
	 * that says whether each one is taken off or added on.
	 *
	 * A discount rendered as an addition would present a sale as larger than it
	 * was, which is the single most damaging thing this screen could do.
	 */
	public function test_the_breakdown_is_signed_and_in_order(): void {
		$payload = $this->summary(
			array(
				'grossSales' => 1000.0,
				'coupons'    => 100.0,
				'refunds'    => 50.0,
				'netRevenue' => 850.0,
				'taxes'      => 170.0,
				'shipping'   => 30.0,
				'totalSales' => 1050.0,
			),
			array()
		);

		$this->assertSame(
			array(
				array( 'grossSales', '' ),
				array( 'coupons', '-' ),
				array( 'refunds', '-' ),
				array( 'netRevenue', '=' ),
				array( 'taxes', '+' ),
				array( 'shipping', '+' ),
				array( 'totalSales', '=' ),
			),
			array_map(
				static function ( array $line ): array {
					return array( $line['key'], $line['sign'] );
				},
				$payload['breakdown']
			)
		);
	}

	/**
	 * The breakdown adds up on WooCommerce 10.2's refund records too, whose
	 * refunds figure includes refunded tax and delivery. A fully refunded
	 * order of 100 plus 20 tax: WooCommerce reports refunds of 120, and the
	 * tax line is already net of the 20.
	 */
	public function test_the_breakdown_adds_up_when_refunds_include_tax(): void {
		$payload = $this->summary(
			array(
				'grossSales' => 100.0,
				'coupons'    => 0.0,
				'refunds'    => 120.0,
				'netRevenue' => 0.0,
				'taxes'      => 0.0,
				'shipping'   => 0.0,
				'totalSales' => 0.0,
			),
			array()
		);

		$lines = array();

		foreach ( $payload['breakdown'] as $line ) {
			$lines[ $line['key'] ] = $line['value'];
		}

		$this->assertSame( 100.0, $lines['refunds'] );
		$this->assertEqualsWithDelta( $lines['netRevenue'], $lines['grossSales'] - $lines['coupons'] - $lines['refunds'], 0.001 );
		$this->assertEqualsWithDelta( $lines['totalSales'], $lines['netRevenue'] + $lines['taxes'] + $lines['shipping'], 0.001 );
	}

	/**
	 * A store with no reporting data gets nulls, not a page of zeroes.
	 */
	public function test_no_data_is_reported_as_nothing_rather_than_zero(): void {
		$range = DateRange::resolve( 'last_30_days' );

		$payload = ( new ReportsPresenter() )->summary(
			$range,
			$range->previous(),
			null,
			null,
			null,
			'net_revenue',
			array(
				'ready'     => false,
				'importing' => false,
				'pending'   => 0,
			)
		);

		$this->assertNull( $payload['totals'] );
		$this->assertNull( $payload['previous'] );
		$this->assertNull( $payload['breakdown'] );
		$this->assertNull( $payload['topProducts'] );
		$this->assertSame( array(), $payload['points'] );
		$this->assertFalse( $payload['availability']['ready'] );

		foreach ( $payload['change'] as $key => $value ) {
			$this->assertNull( $value, $key . ' should not be compared when there is nothing to compare.' );
		}
	}

	/**
	 * The comparison period travels with the figures, so the screen can say
	 * what it is comparing against instead of asking the client to assume.
	 */
	public function test_the_payload_names_the_period_it_compares_against(): void {
		$payload = $this->summary( array( 'netRevenue' => 1.0 ), array( 'netRevenue' => 1.0 ) );

		$this->assertSame( '2026-09-01', $payload['range']['from'] );
		$this->assertSame( '2026-09-30', $payload['range']['to'] );
		$this->assertSame( '2026-08-02', $payload['comparison']['from'] );
		$this->assertSame( '2026-08-31', $payload['comparison']['to'] );
	}

	/**
	 * The payload says which of an order's dates puts it in a period, as
	 * WooCommerce Analytics is set up, so the screen does not call every order
	 * "placed" on a store that counts them when they are paid for.
	 *
	 * @dataProvider provide_date_types
	 *
	 * @param string|null $setting  WooCommerce's "Date type" setting, or null
	 *                              when it was never saved.
	 * @param string      $expected What the payload should say.
	 */
	public function test_the_payload_says_which_date_counts_an_order( ?string $setting, string $expected ): void {
		\WC_Test_State::reset();

		if ( null !== $setting ) {
			\WC_Test_State::$options['woocommerce_date_type'] = $setting;
		}

		try {
			$this->assertSame( $expected, $this->summary( array( 'orders' => 3 ), array( 'orders' => 2 ) )['dateBasis'] );
		} finally {
			\WC_Test_State::reset();
		}
	}

	/**
	 * WooCommerce's settings and what each means on screen.
	 *
	 * @return array<string, array{0: string|null, 1: string}>
	 */
	public function provide_date_types(): array {
		return array(
			'never saved: WooCommerce uses paid' => array( null, 'paid' ),
			'placed'                             => array( 'date_created', 'placed' ),
			'paid'                               => array( 'date_paid', 'paid' ),
			'completed'                          => array( 'date_completed', 'completed' ),
			'unrecognised: as WooCommerce'       => array( 'date_shipped', 'paid' ),
		);
	}
}
