<?php
/**
 * Reporting date ranges.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Reports\DateRange;
use PHPUnit\Framework\TestCase;

/**
 * Every reporting figure the portal shows is bounded by one of these, so a
 * range that is off by an hour is a revenue total that is wrong by an evening's
 * takings. These tests pin the two things most likely to be wrong: which
 * instants a named period covers in the shop's own timezone, and whether the
 * comparison period is genuinely the same length.
 */
final class DateRangeTest extends TestCase {

	/**
	 * Put the store back in UTC between tests.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_timezone'] );

		parent::tearDown();
	}

	/**
	 * A moment to reckon from: a Tuesday afternoon in mid-September.
	 *
	 * @param string $timezone Timezone the moment is expressed in.
	 */
	private function now( string $timezone = 'UTC' ): \DateTimeImmutable {
		return new \DateTimeImmutable( '2026-09-15 14:30:00', new \DateTimeZone( $timezone ) );
	}

	/**
	 * Today runs from this morning to this moment.
	 */
	public function test_today_starts_at_midnight_and_ends_now(): void {
		$range = DateRange::resolve( 'today', '', '', $this->now() );

		$this->assertSame( '2026-09-15 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-09-15 14:30:00', $range->end()->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Yesterday is a whole day, not a day up to the current time.
	 */
	public function test_yesterday_is_a_complete_day(): void {
		$range = DateRange::resolve( 'yesterday', '', '', $this->now() );

		$this->assertSame( '2026-09-14 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-09-14 23:59:59', $range->end()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( 1, $range->days() );
	}

	/**
	 * "Last 7 days" includes today, which is what a shopkeeper means by it.
	 */
	public function test_last_seven_days_includes_today(): void {
		$range = DateRange::resolve( 'last_7_days', '', '', $this->now() );

		$this->assertSame( '2026-09-09 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-09-15 14:30:00', $range->end()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( 7, $range->days() );
	}

	/**
	 * Thirty days, counting today as one of them.
	 */
	public function test_last_thirty_days_counts_thirty_days(): void {
		$range = DateRange::resolve( 'last_30_days', '', '', $this->now() );

		$this->assertSame( '2026-08-17 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( 30, $range->days() );
	}

	/**
	 * This month starts on the first, whatever day of the month it is now.
	 */
	public function test_this_month_starts_on_the_first(): void {
		$range = DateRange::resolve( 'this_month', '', '', $this->now() );

		$this->assertSame( '2026-09-01 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-09-15 14:30:00', $range->end()->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Last month is the whole of the previous calendar month.
	 */
	public function test_last_month_is_the_whole_previous_month(): void {
		$range = DateRange::resolve( 'last_month', '', '', $this->now() );

		$this->assertSame( '2026-08-01 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-08-31 23:59:59', $range->end()->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Asking for last month on the 31st does not land in the month before it.
	 *
	 * Adding "minus one month" to the 31st of March gives the 3rd of March,
	 * because February has no 31st. Getting this wrong would report February's
	 * takings as January's.
	 */
	public function test_last_month_from_the_thirty_first_is_the_month_before(): void {
		$now   = new \DateTimeImmutable( '2026-03-31 09:00:00', new \DateTimeZone( 'UTC' ) );
		$range = DateRange::resolve( 'last_month', '', '', $now );

		$this->assertSame( '2026-02-01 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-02-28 23:59:59', $range->end()->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * This year starts on the first of January.
	 */
	public function test_this_year_starts_in_january(): void {
		$range = DateRange::resolve( 'this_year', '', '', $this->now() );

		$this->assertSame( '2026-01-01 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * A range the portal does not offer falls back to the default report.
	 */
	public function test_an_unknown_preset_falls_back_to_the_default(): void {
		$range = DateRange::resolve( 'all_time_ever', '', '', $this->now() );

		$this->assertSame( 'last_30_days', $range->id() );
	}

	/**
	 * A day belongs to the shop, not to UTC.
	 */
	public function test_a_day_is_taken_in_the_stores_own_timezone(): void {
		$GLOBALS['kzsm_test_timezone'] = 'Pacific/Auckland';

		// Ten at night in London on the 15th is already the 16th in Auckland.
		$range = DateRange::resolve( 'today', '', '', new \DateTimeImmutable( '2026-09-15 22:00:00', new \DateTimeZone( 'UTC' ) ) );

		$this->assertSame( '2026-09-16', $range->start()->format( 'Y-m-d' ) );
		$this->assertSame( '00:00:00', $range->start()->format( 'H:i:s' ) );
	}

	/**
	 * A custom range covers both chosen days in full.
	 */
	public function test_a_custom_range_covers_both_days_completely(): void {
		$range = DateRange::resolve( 'custom', '2026-09-01', '2026-09-07' );

		$this->assertSame( 'custom', $range->id() );
		$this->assertSame( '2026-09-01 00:00:00', $range->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-09-07 23:59:59', $range->end()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( 7, $range->days() );
	}

	/**
	 * A single day chosen twice is still a whole day.
	 */
	public function test_a_custom_range_of_one_day_is_valid(): void {
		$range = DateRange::resolve( 'custom', '2026-09-01', '2026-09-01' );

		$this->assertSame( 1, $range->days() );
	}

	/**
	 * Dates the wrong way round are refused rather than silently swapped.
	 *
	 * Swapping them would answer a question the person did not ask.
	 */
	public function test_a_backwards_custom_range_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );

		DateRange::resolve( 'custom', '2026-09-07', '2026-09-01' );
	}

	/**
	 * A missing date is refused.
	 */
	public function test_a_custom_range_needs_both_dates(): void {
		$this->expectException( \InvalidArgumentException::class );

		DateRange::resolve( 'custom', '2026-09-07', '' );
	}

	/**
	 * A date that does not exist is refused, not rolled forward.
	 */
	public function test_an_impossible_date_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );

		DateRange::resolve( 'custom', '2026-02-31', '2026-03-05' );
	}

	/**
	 * Anything that is not a calendar date is refused.
	 */
	public function test_a_malformed_date_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );

		DateRange::resolve( 'custom', 'yesterday', '2026-03-05' );
	}

	/**
	 * The comparison period is exactly as long as the period it compares with.
	 */
	public function test_the_comparison_period_is_the_same_length(): void {
		$range    = DateRange::resolve( 'custom', '2026-09-01', '2026-09-30' );
		$previous = $range->previous();

		$this->assertSame( $range->seconds(), $previous->seconds() );
		$this->assertSame( '2026-08-02 00:00:00', $previous->start()->format( 'Y-m-d H:i:s' ) );
		$this->assertSame( '2026-08-31 23:59:59', $previous->end()->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * The comparison period ends the instant before the period begins.
	 */
	public function test_the_comparison_period_does_not_overlap(): void {
		$range    = DateRange::resolve( 'today', '', '', $this->now() );
		$previous = $range->previous();

		$this->assertLessThan( $range->start()->getTimestamp(), $previous->end()->getTimestamp() );
		$this->assertSame( $range->start()->getTimestamp() - 1, $previous->end()->getTimestamp() );
	}

	/**
	 * A range is grouped so a chart of it stays readable.
	 *
	 * @dataProvider intervals
	 *
	 * @param int    $days     How many days the range covers.
	 * @param string $expected Expected grouping.
	 */
	public function test_a_range_is_grouped_by_its_length( int $days, string $expected ): void {
		$start = new \DateTimeImmutable( '2026-01-01 00:00:00', new \DateTimeZone( 'UTC' ) );
		$range = new DateRange( 'custom', $start, $start->modify( '+' . ( $days - 1 ) . ' days' )->setTime( 23, 59, 59 ) );

		$this->assertSame( $days, $range->days() );
		$this->assertSame( $expected, $range->interval() );
	}

	/**
	 * Range lengths and the grouping each should produce.
	 *
	 * @return array<string, array{0: int, 1: string}>
	 */
	public function intervals(): array {
		return array(
			'one day'       => array( 1, 'hour' ),
			'two days'      => array( 2, 'hour' ),
			'three days'    => array( 3, 'day' ),
			'a quarter'     => array( 95, 'day' ),
			'just over'     => array( 96, 'week' ),
			'two years'     => array( 800, 'week' ),
			'just over two' => array( 801, 'month' ),
			'ten years'     => array( 3700, 'month' ),
			'a lifetime'    => array( 3701, 'year' ),
		);
	}

	/**
	 * WooCommerce is handed local wall-clock times, which is what it expects.
	 */
	public function test_query_arguments_are_local_times_without_an_offset(): void {
		$GLOBALS['kzsm_test_timezone'] = 'America/New_York';

		$range = DateRange::resolve( 'custom', '2026-09-01', '2026-09-07' );
		$args  = $range->to_query_args();

		$this->assertSame( '2026-09-01 00:00:00', $args['after'] );
		$this->assertSame( '2026-09-07 23:59:59', $args['before'] );
	}

	/**
	 * The browser is handed instants it cannot misread.
	 */
	public function test_the_payload_carries_an_unambiguous_instant(): void {
		$GLOBALS['kzsm_test_timezone'] = 'America/New_York';

		$payload = DateRange::resolve( 'custom', '2026-09-01', '2026-09-07' )->to_array();

		$this->assertSame( '2026-09-01', $payload['from'] );
		$this->assertSame( '2026-09-07', $payload['to'] );
		$this->assertSame( '2026-09-01T00:00:00-04:00', $payload['start'] );
	}
}
