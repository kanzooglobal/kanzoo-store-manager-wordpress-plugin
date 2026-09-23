<?php
/**
 * Coupon expiry dates.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Coupons;

defined( 'ABSPATH' ) || exit;

/**
 * Translates between the date the portal shows and the moment WooCommerce
 * stores.
 *
 * The editor asks for the last day a coupon works, which is how a shopkeeper
 * thinks about it. WooCommerce stores something else: the moment the coupon
 * stops. Checkout refuses a coupon once the clock has passed that moment, and
 * a bare date is read as midnight at the start of that day in the store's
 * timezone — wp-admin says so under its own date box, "The coupon will expire
 * at 00:00:00 of this date". Stored as typed, a coupon meant to run through the
 * 31st stopped as the 31st began.
 *
 * So the translation happens here, in both directions, and nowhere else: the
 * writer stores the start of the day after the last day, and the presenter
 * shows the day on which the stored moment falls, less a second. A coupon
 * made in wp-admin, which stops at the start of the date typed there, then
 * shows the day before as its last day, which is the truth.
 */
final class CouponExpiry {

	/**
	 * The moment to store for a coupon's last working day.
	 *
	 * Midnight at the start of the following day in the store's timezone,
	 * worked out as a calendar day rather than by adding a day's seconds, so a
	 * day on which the clocks change is still a whole day.
	 *
	 * The following day's date is found first, on a calendar with no clock
	 * changes, and only then placed in the store's timezone. Where the clocks
	 * go forward at midnight, as in Chile or Lebanon, that midnight does not
	 * exist and PHP moves it to one o'clock. Adding a day to it afterwards
	 * would keep the one o'clock, so the coupon would work an hour into the
	 * day after and the editor would show that day as its last.
	 *
	 * @param string $last_day The last day the coupon works, as `Y-m-d`.
	 *                         Already checked to be a real date.
	 *
	 * @return int UTC timestamp.
	 */
	public static function to_stored( string $last_day ): int {
		$next = ( new \DateTimeImmutable( $last_day, new \DateTimeZone( 'UTC' ) ) )->modify( '+1 day' )->format( 'Y-m-d' );

		return ( new \DateTimeImmutable( $next . ' 00:00:00', self::timezone() ) )->getTimestamp();
	}

	/**
	 * The last day a coupon works, for a stored expiry.
	 *
	 * The coupon works up to the stored moment, so its last day is the one
	 * that moment ends. At midnight that is the day before. A moment later in
	 * a day — the WooCommerce API can store one — falls on its own last day:
	 * the coupon still works for part of it.
	 *
	 * @param \DateTimeInterface|null $stored The stored expiry, or null.
	 *
	 * @return string `Y-m-d`, or an empty string for a coupon that never
	 *                expires.
	 */
	public static function to_last_day( ?\DateTimeInterface $stored ): string {
		if ( null === $stored ) {
			return '';
		}

		$last_moment = new \DateTimeImmutable( '@' . ( $stored->getTimestamp() - 1 ) );

		return $last_moment->setTimezone( self::timezone() )->format( 'Y-m-d' );
	}

	/**
	 * The store's timezone.
	 */
	private static function timezone(): \DateTimeZone {
		return function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
	}
}
