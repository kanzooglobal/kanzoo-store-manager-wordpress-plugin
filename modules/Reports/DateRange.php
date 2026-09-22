<?php
/**
 * A reporting date range.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Turns "last 30 days" into two instants in the store's own timezone.
 *
 * Every reporting figure in the portal is bounded by one of these. Two things
 * matter enough to have their own class:
 *
 * 1. A day belongs to the shopkeeper, not to UTC. A store in Auckland closing
 *    its Tuesday is eleven hours ahead of UTC's, and a report that silently
 *    used UTC would move a whole evening's takings into the wrong day.
 * 2. The comparison period has to be derived from the range, not guessed
 *    separately, or "up 12%" is measured against a period of a different
 *    length and means nothing.
 */
final class DateRange {

	/**
	 * The ranges the portal offers, in the order they are presented.
	 */
	public const PRESETS = array(
		'today',
		'yesterday',
		'last_7_days',
		'last_30_days',
		'this_month',
		'last_month',
		'this_year',
		'custom',
	);

	/**
	 * Seconds in a day, used for sizing the range rather than for arithmetic
	 * on dates. Day arithmetic goes through DateTimeImmutable so daylight
	 * saving is handled by the timezone database rather than by a constant.
	 */
	private const DAY = 86400;

	/**
	 * Which preset produced this range.
	 *
	 * @var string
	 */
	private string $id;

	/**
	 * First instant included.
	 *
	 * @var \DateTimeImmutable
	 */
	private \DateTimeImmutable $start;

	/**
	 * Last instant included.
	 *
	 * @var \DateTimeImmutable
	 */
	private \DateTimeImmutable $end;

	/**
	 * Constructor.
	 *
	 * @param string             $id    Preset id.
	 * @param \DateTimeImmutable $start First instant included.
	 * @param \DateTimeImmutable $end   Last instant included.
	 */
	public function __construct( string $id, \DateTimeImmutable $start, \DateTimeImmutable $end ) {
		$this->id    = $id;
		$this->start = $start;
		$this->end   = $end;
	}

	/**
	 * The store's timezone, falling back to UTC outside WordPress.
	 */
	public static function timezone(): \DateTimeZone {
		return function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
	}

	/**
	 * Build a range from a preset, or from two dates for `custom`.
	 *
	 * An unrecognised preset falls back to the last 30 days rather than
	 * failing: a bad bookmark should show the default report, not an error.
	 *
	 * @param string                  $id   Preset id.
	 * @param string                  $from Start date, `YYYY-MM-DD`, for `custom`.
	 * @param string                  $to   End date, `YYYY-MM-DD`, for `custom`.
	 * @param \DateTimeImmutable|null $now  The current instant, for testing.
	 *
	 * @throws \InvalidArgumentException When a custom range is not usable.
	 */
	public static function resolve( string $id, string $from = '', string $to = '', ?\DateTimeImmutable $now = null ): self {
		$timezone = self::timezone();
		$now      = $now instanceof \DateTimeImmutable ? $now->setTimezone( $timezone ) : new \DateTimeImmutable( 'now', $timezone );

		if ( 'custom' === $id ) {
			return self::custom( $from, $to, $timezone );
		}

		$midnight = $now->setTime( 0, 0, 0 );

		switch ( $id ) {
			case 'today':
				return new self( 'today', $midnight, $now );

			case 'yesterday':
				$start = $midnight->modify( '-1 day' );

				return new self( 'yesterday', $start, $start->setTime( 23, 59, 59 ) );

			case 'last_7_days':
				return new self( 'last_7_days', $midnight->modify( '-6 days' ), $now );

			case 'this_month':
				return new self( 'this_month', $midnight->modify( 'first day of this month' ), $now );

			case 'last_month':
				$start = $midnight->modify( 'first day of last month' );

				return new self( 'last_month', $start, $start->modify( 'last day of this month' )->setTime( 23, 59, 59 ) );

			case 'this_year':
				return new self( 'this_year', $midnight->setDate( (int) $midnight->format( 'Y' ), 1, 1 ), $now );
		}

		return new self( 'last_30_days', $midnight->modify( '-29 days' ), $now );
	}

	/**
	 * Build a range from two dates the person chose.
	 *
	 * @param string        $from     Start date, `YYYY-MM-DD`.
	 * @param string        $to       End date, `YYYY-MM-DD`.
	 * @param \DateTimeZone $timezone Store timezone.
	 *
	 * @throws \InvalidArgumentException When either date is missing, unreadable or out of order.
	 */
	private static function custom( string $from, string $to, \DateTimeZone $timezone ): self {
		$start = self::parse_day( $from, '00:00:00', $timezone );
		$end   = self::parse_day( $to, '23:59:59', $timezone );

		if ( null === $start || null === $end ) {
			throw new \InvalidArgumentException( 'A custom range needs a start date and an end date.' );
		}

		if ( $end < $start ) {
			throw new \InvalidArgumentException( 'The end date falls before the start date.' );
		}

		return new self( 'custom', $start, $end );
	}

	/**
	 * Parse a calendar day into an instant in the store's timezone.
	 *
	 * @param string        $value    Date in `YYYY-MM-DD` form.
	 * @param string        $time     Time of day to apply.
	 * @param \DateTimeZone $timezone Store timezone.
	 */
	private static function parse_day( string $value, string $time, \DateTimeZone $timezone ): ?\DateTimeImmutable {
		$value = trim( $value );

		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}

		$parsed = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $value . ' ' . $time, $timezone );

		if ( false === $parsed ) {
			return null;
		}

		/*
		 * createFromFormat accepts impossible dates by rolling them over, so
		 * 2026-02-31 becomes the 3rd of March. Comparing the formatted result
		 * back against what was asked for is what rejects them.
		 */
		return $parsed->format( 'Y-m-d' ) === $value ? $parsed : null;
	}

	/**
	 * Which preset produced this range.
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * First instant included.
	 */
	public function start(): \DateTimeImmutable {
		return $this->start;
	}

	/**
	 * Last instant included.
	 */
	public function end(): \DateTimeImmutable {
		return $this->end;
	}

	/**
	 * How long the range is, in whole seconds.
	 */
	public function seconds(): int {
		return max( 0, $this->end->getTimestamp() - $this->start->getTimestamp() );
	}

	/**
	 * How many days the range covers, rounded up, never less than one.
	 */
	public function days(): int {
		return max( 1, (int) ceil( ( $this->seconds() + 1 ) / self::DAY ) );
	}

	/**
	 * The equally long period immediately before this one.
	 *
	 * Equal length is the whole point: comparing a 30-day month against a
	 * 31-day one would report a fall in sales that never happened.
	 */
	public function previous(): self {
		$end   = $this->start->modify( '-1 second' );
		$start = $end->modify( '-' . $this->seconds() . ' seconds' );

		return new self( 'previous', $start, $end );
	}

	/**
	 * The grouping WooCommerce should total the range by.
	 *
	 * Chosen so a chart never has to draw more points than a person can read,
	 * and never fewer than tells them anything. The boundaries are deliberately
	 * generous: ninety-five days stays daily so a quarter is still readable day
	 * by day.
	 */
	public function interval(): string {
		$days = $this->days();

		if ( $days <= 2 ) {
			return 'hour';
		}

		if ( $days <= 95 ) {
			return 'day';
		}

		if ( $days <= 800 ) {
			return 'week';
		}

		if ( $days <= 3700 ) {
			return 'month';
		}

		return 'year';
	}

	/**
	 * The range as WooCommerce's reporting queries expect it.
	 *
	 * WooCommerce reads `before` and `after` as local times, so they are
	 * formatted without an offset on purpose.
	 *
	 * @return array{after: string, before: string}
	 */
	public function to_query_args(): array {
		return array(
			'after'  => $this->start->format( 'Y-m-d H:i:s' ),
			'before' => $this->end->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * The range as the browser receives it.
	 *
	 * @return array<string, string>
	 */
	public function to_array(): array {
		return array(
			'id'    => $this->id,
			'from'  => $this->start->format( 'Y-m-d' ),
			'to'    => $this->end->format( 'Y-m-d' ),
			'start' => $this->start->format( 'c' ),
			'end'   => $this->end->format( 'c' ),
		);
	}
}
