<?php
/**
 * Coupon expiry dates.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Modules\Coupons\CouponPresenter;
use Kanzoo\StoreManager\Modules\Coupons\CouponWriter;
use PHPUnit\Framework\TestCase;
use WC_Coupon;
use WC_Test_State;

/**
 * The editor asks for the last day a coupon works; WooCommerce stores the
 * moment it stops, and reads a bare date as midnight at the start of that day.
 * Saved as typed, every coupon stopped a day early. These tests hold the
 * translation in both directions, in stores east and west of UTC and across
 * a change of the clocks, and against a coupon made in wp-admin.
 */
final class CouponExpiryTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();

		$GLOBALS['kzsm_test_caps'][] = 'edit_shop_coupons';
	}

	/**
	 * Put the store back in UTC.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_timezone'] );

		parent::tearDown();
	}

	/**
	 * A timestamp for a time on the store's clock.
	 *
	 * @param string $local    `Y-m-d H:i:s`.
	 * @param string $timezone Store timezone.
	 */
	private function local_time( string $local, string $timezone ): int {
		return ( new \DateTimeImmutable( $local, new \DateTimeZone( $timezone ) ) )->getTimestamp();
	}

	/**
	 * A coupon as WooCommerce would load it, stopping at the given moment.
	 *
	 * @param int $timestamp The stored expiry.
	 */
	private function coupon_expiring_at( int $timestamp ): WC_Coupon {
		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'autumn' );
		$coupon->seed( 'date_expires', wc_test_date_prop( $timestamp ) );

		return $coupon;
	}

	/**
	 * The last day is stored as the start of the next day, on the store's
	 * clock rather than UTC's.
	 *
	 * @dataProvider provide_timezones
	 *
	 * @param string $timezone Store timezone.
	 */
	public function test_the_last_day_is_stored_as_the_start_of_the_next( string $timezone ): void {
		$GLOBALS['kzsm_test_timezone'] = $timezone;

		$coupon = ( new CouponWriter() )->create(
			array(
				'code'      => 'autumn',
				'amount'    => '10',
				'expiresOn' => '2026-10-31',
			)
		);

		$this->assertInstanceOf( WC_Coupon::class, $coupon );
		$this->assertSame(
			$this->local_time( '2026-11-01 00:00:00', $timezone ),
			$coupon->get( 'date_expires' )->getTimestamp()
		);
	}

	/**
	 * Store timezones either side of UTC, one with a half-hour offset.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_timezones(): array {
		return array(
			'UTC'          => array( 'UTC' ),
			'ahead of UTC' => array( 'Pacific/Auckland' ),
			'behind UTC'   => array( 'America/Los_Angeles' ),
			'half an hour' => array( 'Asia/Kolkata' ),
		);
	}

	/**
	 * A day on which the clocks change is still a whole day.
	 *
	 * Adding a day's worth of seconds to the start of 25 October in London,
	 * when the clocks go back, lands at 23:00 that evening: the coupon would
	 * stop an hour before its last day was over.
	 */
	public function test_a_day_the_clocks_change_is_still_a_whole_day(): void {
		$GLOBALS['kzsm_test_timezone'] = 'Europe/London';

		$coupon = ( new CouponWriter() )->create(
			array(
				'code'      => 'clocks',
				'amount'    => '10',
				'expiresOn' => '2026-10-25',
			)
		);

		$this->assertSame(
			$this->local_time( '2026-10-26 00:00:00', 'Europe/London' ),
			$coupon->get( 'date_expires' )->getTimestamp()
		);
	}

	/**
	 * Where the clocks go forward at midnight, the last day still reads back
	 * as typed, and the coupon stops as the next day begins.
	 *
	 * That midnight does not exist, and PHP moves it to one o'clock. Adding a
	 * day to it kept the one o'clock: the coupon worked an hour into the next
	 * day, and the editor showed that day as its last.
	 *
	 * @dataProvider provide_midnight_clock_changes
	 *
	 * @param string $timezone Store timezone.
	 * @param string $day      The last day typed.
	 * @param string $stops    When the coupon should stop, on the store's clock.
	 */
	public function test_a_clock_change_at_midnight_keeps_the_last_day( string $timezone, string $day, string $stops ): void {
		$GLOBALS['kzsm_test_timezone'] = $timezone;

		$coupon = ( new CouponWriter() )->create(
			array(
				'code'      => 'midnight',
				'amount'    => '10',
				'expiresOn' => $day,
			)
		);

		$this->assertSame( $this->local_time( $stops, $timezone ), $coupon->get( 'date_expires' )->getTimestamp() );
		$this->assertSame( $day, ( new CouponPresenter() )->detail( $coupon )['expiresOn'] );
	}

	/**
	 * Days on and around a change of the clocks at midnight.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public function provide_midnight_clock_changes(): array {
		return array(
			'Santiago, the day the clocks go forward' => array( 'America/Santiago', '2026-09-06', '2026-09-07 00:00:00' ),
			'Santiago, the day before'                => array( 'America/Santiago', '2026-09-05', '2026-09-06 01:00:00' ),
			'Santiago, the day the clocks go back'    => array( 'America/Santiago', '2026-04-04', '2026-04-05 00:00:00' ),
			'Beirut, the day the clocks go forward'   => array( 'Asia/Beirut', '2026-03-29', '2026-03-30 00:00:00' ),
			'Havana, the day the clocks go forward'   => array( 'America/Havana', '2026-03-08', '2026-03-09 00:00:00' ),
		);
	}

	/**
	 * What is saved is what the editor shows again, wherever the store is.
	 *
	 * @dataProvider provide_timezones
	 *
	 * @param string $timezone Store timezone.
	 */
	public function test_the_date_reads_back_as_it_was_typed( string $timezone ): void {
		$GLOBALS['kzsm_test_timezone'] = $timezone;

		foreach ( array( '2026-03-29', '2026-10-25', '2026-12-31', '2028-02-29' ) as $day ) {
			$coupon = ( new CouponWriter() )->create(
				array(
					'code'      => 'roundtrip' . str_replace( '-', '', $day ),
					'amount'    => '10',
					'expiresOn' => $day,
				)
			);

			$this->assertSame( $day, ( new CouponPresenter() )->detail( $coupon )['expiresOn'], "{$day} in {$timezone}" );
		}
	}

	/**
	 * A coupon made in wp-admin shows the day before the date typed there.
	 *
	 * The coupon screen in wp-admin stores its date as midnight at the start
	 * of that day — "The coupon will expire at 00:00:00 of this date" — so
	 * the last day the coupon works is the one before.
	 */
	public function test_a_coupon_made_in_wp_admin_shows_its_real_last_day(): void {
		$GLOBALS['kzsm_test_timezone'] = 'America/New_York';

		$coupon = new WC_Coupon( 900 );

		$coupon->seed( 'code', 'fromadmin' );

		// What wp-admin's save does with the date box: a bare Y-m-d string.
		$coupon->set_date_expires( '2026-10-01' );

		$this->assertSame( $this->local_time( '2026-10-01 00:00:00', 'America/New_York' ), $coupon->get( 'date_expires' )->getTimestamp() );

		$presenter = new CouponPresenter();

		$this->assertSame( '2026-09-30', $presenter->detail( $coupon )['expiresOn'] );
		$this->assertSame( '2026-09-30', $presenter->row( $coupon )['expiresOn'] );
	}

	/**
	 * A stored time later in a day is on the coupon's last day: it still
	 * works for part of it.
	 */
	public function test_a_time_later_in_the_day_is_its_own_last_day(): void {
		$GLOBALS['kzsm_test_timezone'] = 'Asia/Kolkata';

		$coupon = $this->coupon_expiring_at( $this->local_time( '2026-10-01 15:30:00', 'Asia/Kolkata' ) );

		$this->assertSame( '2026-10-01', ( new CouponPresenter() )->row( $coupon )['expiresOn'] );
	}

	/**
	 * A coupon is past its date exactly when checkout would refuse it.
	 */
	public function test_expired_means_what_checkout_means(): void {
		$presenter = new CouponPresenter();

		$this->assertTrue( $presenter->row( $this->coupon_expiring_at( time() - 60 ) )['isExpired'] );
		$this->assertFalse( $presenter->row( $this->coupon_expiring_at( time() + 3600 ) )['isExpired'] );
	}

	/**
	 * Clearing the date stores no date, and shows none.
	 */
	public function test_clearing_the_date_removes_it(): void {
		$coupon = $this->coupon_expiring_at( time() + 86400 );

		( new CouponWriter() )->update( $coupon, array( 'expiresOn' => '' ), '' );

		$this->assertNull( $coupon->get( 'date_expires' ) );
		$this->assertSame( '', ( new CouponPresenter() )->detail( $coupon )['expiresOn'] );
		$this->assertFalse( ( new CouponPresenter() )->detail( $coupon )['isExpired'] );
	}
}
