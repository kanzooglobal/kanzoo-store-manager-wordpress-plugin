<?php
/**
 * Reporting data access.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Reports;

use Kanzoo\StoreManager\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Reads WooCommerce's own reporting tables.
 *
 * Every figure the portal reports comes from here, and here reads exactly what
 * WooCommerce Analytics reads: the order statistics WooCommerce maintains as
 * orders are placed, refunded and cancelled. Nothing in this class recalculates
 * revenue from orders itself, because a second implementation of "what did we
 * sell" is a second set of answers, and the client would then be shown two
 * different numbers for the same week depending on which screen they opened.
 *
 * WooCommerce fills those tables in the background. Until it has finished, they
 * describe only part of the store's history, so this class reports that state
 * too rather than letting an incomplete total pass for a complete one.
 */
final class ReportsQuery {

	/**
	 * The revenue query class WooCommerce exposes for this data.
	 */
	private const REVENUE_QUERY = '\Automattic\WooCommerce\Admin\API\Reports\Revenue\Query';

	/**
	 * The query WooCommerce 9.3 and later offer for any report's data.
	 */
	private const GENERIC_QUERY = '\Automattic\WooCommerce\Admin\API\Reports\GenericQuery';

	/**
	 * The product performance query class of WooCommerce before 9.3.
	 */
	private const PRODUCTS_QUERY = '\Automattic\WooCommerce\Admin\API\Reports\Products\Query';

	/**
	 * The figures read from WooCommerce's revenue statistics.
	 *
	 * WooCommerce's own default list, plus its average order value. That one
	 * is asked for rather than worked out here because WooCommerce averages
	 * over orders before their refunds, and net sales after refunds divided by
	 * the order count gives a different number whenever a refund falls in the
	 * period: two orders of 100, one refunded, is 100 in WooCommerce Analytics
	 * and would be 50 here.
	 *
	 * @var array<int, string>
	 */
	private const REVENUE_FIELDS = array(
		'orders_count',
		'num_items_sold',
		'total_sales',
		'coupons',
		'coupons_count',
		'refunds',
		'taxes',
		'shipping',
		'net_revenue',
		'gross_sales',
		'avg_order_value',
	);

	/**
	 * WooCommerce's background import coordinator.
	 */
	private const REPORTS_SYNC = '\Automattic\WooCommerce\Admin\ReportsSync';

	/**
	 * WooCommerce's order importer for its reports.
	 */
	private const ORDERS_SCHEDULER = '\Automattic\WooCommerce\Internal\Admin\Schedulers\OrdersScheduler';

	/**
	 * Largest number of chart points a single request will build.
	 *
	 * The range's own grouping keeps this well under the limit; the limit is
	 * here so a hand-written request cannot ask the site to assemble a
	 * ten-thousand-point series.
	 */
	private const MAX_POINTS = 200;

	/**
	 * How long the import backlog check is remembered.
	 *
	 * The backlog answers "is WooCommerce still catching up", which changes
	 * over minutes, not seconds, and answering it costs a count across every
	 * order in the store. The reported figures themselves are never cached.
	 */
	private const BACKLOG_TTL = 300;

	/**
	 * Cache key for the import backlog check.
	 */
	private const BACKLOG_KEY = 'kzsm_reports_backlog';

	/**
	 * The product query classes to try, newest first.
	 *
	 * @var array<int, string>
	 */
	private array $product_queries;

	/**
	 * Constructor.
	 *
	 * @param array<int, string>|null $product_queries Product query classes to try, newest first. Only
	 *                                                 tests pass this, to stand in for an older WooCommerce.
	 */
	public function __construct( ?array $product_queries = null ) {
		$this->product_queries = $product_queries ?? array( self::GENERIC_QUERY, self::PRODUCTS_QUERY );
	}

	/**
	 * Whether WooCommerce's reporting data is available at all.
	 *
	 * False on a site where the analytics feature has been switched off or
	 * removed. The portal says so instead of reporting zeroes, because zero
	 * sales and no sales data are very different things to be told.
	 */
	public function is_available(): bool {
		if ( ! class_exists( self::REVENUE_QUERY ) ) {
			return false;
		}

		// Either product query will do; a WooCommerce that has removed the old
		// one still has its reports.
		foreach ( $this->product_queries as $class ) {
			if ( class_exists( $class ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Totals and the series for a range, in one read.
	 *
	 * @param DateRange $range Range to report on.
	 *
	 * @return array{totals: array<string, float|int>, points: array<int, array<string, mixed>>}|null
	 */
	public function revenue( DateRange $range ): ?array {
		$data = $this->run_revenue(
			array_merge(
				$range->to_query_args(),
				array(
					'interval' => $range->interval(),
					'per_page' => self::MAX_POINTS,
					'page'     => 1,
					'orderby'  => 'date',
					'order'    => 'asc',
				)
			)
		);

		if ( null === $data ) {
			return null;
		}

		return array(
			'totals' => $this->totals( $data->totals ?? null ),
			'points' => $this->points( $data->intervals ?? array() ),
		);
	}

	/**
	 * Totals alone, used for the comparison period.
	 *
	 * The grouping is deliberately the coarsest available: the comparison
	 * needs one set of totals, and asking for a hundred intervals to add them
	 * back up again would double the work for nothing.
	 *
	 * @param DateRange $range Range to report on.
	 *
	 * @return array<string, float|int>|null
	 */
	public function totals_only( DateRange $range ): ?array {
		$data = $this->run_revenue(
			array_merge(
				$range->to_query_args(),
				array(
					'interval' => 'year',
					'per_page' => 1,
					'page'     => 1,
				)
			)
		);

		return null === $data ? null : $this->totals( $data->totals ?? null );
	}

	/**
	 * How often WooCommerce adds new orders to its reports, in whole hours,
	 * or 0 when it adds each order as it is placed.
	 *
	 * WooCommerce before 10 has no schedule, and answers 0.
	 */
	private function scheduled_hours(): int {
		$scheduler = self::ORDERS_SCHEDULER;

		if ( ! class_exists( $scheduler ) || ! method_exists( $scheduler, 'is_scheduled_import_enabled' ) || ! $scheduler::is_scheduled_import_enabled() ) {
			return 0;
		}

		$seconds = method_exists( $scheduler, 'get_import_interval' ) ? (int) $scheduler::get_import_interval() : 12 * HOUR_IN_SECONDS;

		return max( 1, (int) round( $seconds / HOUR_IN_SECONDS ) );
	}

	/**
	 * The best selling products over a range.
	 *
	 * @param DateRange $range   Range to report on.
	 * @param string    $orderby Either `net_revenue` or `items_sold`.
	 * @param int       $limit   How many products to return.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	public function top_products( DateRange $range, string $orderby, int $limit ): ?array {
		$args = array_merge(
			$range->to_query_args(),
			array(
				'orderby'       => in_array( $orderby, array( 'net_revenue', 'items_sold' ), true ) ? $orderby : 'net_revenue',
				'order'         => 'desc',
				'per_page'      => max( 1, min( 50, $limit ) ),
				'page'          => 1,

				/*
				 * Names, photographs and codes are resolved by the presenter
				 * through the same product objects the rest of the portal uses,
				 * so a product reads identically here and on the products
				 * screen. The one thing only WooCommerce can answer is what a
				 * product that has since been deleted was called, which it
				 * recovers from the order it was sold on; that answer arrives
				 * with the extended information and is the only part read.
				 */
				'extended_info' => true,
			)
		);

		try {
			$query = $this->product_query( $args );

			if ( null === $query ) {
				return null;
			}

			$data = $query->get_data();
		} catch ( \Throwable $exception ) {
			Logger::error( 'Product performance report failed: ' . $exception->getMessage(), array( 'exception' => get_class( $exception ) ) );

			return null;
		}

		if ( is_wp_error( $data ) || ! is_object( $data ) || ! isset( $data->data ) ) {
			return null;
		}

		$rows = array();

		foreach ( (array) $data->data as $row ) {
			$row = (array) $row;

			$extended = isset( $row['extended_info'] ) ? (array) $row['extended_info'] : array();

			$rows[] = array(
				'productId'    => isset( $row['product_id'] ) ? (int) $row['product_id'] : 0,
				'itemsSold'    => isset( $row['items_sold'] ) ? (int) $row['items_sold'] : 0,
				'netRevenue'   => isset( $row['net_revenue'] ) ? (float) $row['net_revenue'] : 0.0,
				'orders'       => isset( $row['orders_count'] ) ? (int) $row['orders_count'] : 0,
				'recordedName' => isset( $extended['name'] ) ? (string) $extended['name'] : '',
			);
		}

		return $rows;
	}

	/**
	 * Whether WooCommerce is still building its reporting history.
	 *
	 * `scheduledHours` is how often WooCommerce adds new orders to its reports
	 * when it does so on a schedule, and 0 when it adds each order as it is
	 * placed. From WooCommerce 10 a new store updates its reports every twelve
	 * hours by default, so orders from the last few hours are normally not in
	 * them yet. That is not a backlog anybody needs to start or wait out, and
	 * the portal must not say it is.
	 *
	 * @return array{importing: bool, pending: int, known: bool, scheduledHours: int}
	 */
	public function backlog(): array {
		$unknown = array(
			'importing'      => false,
			'pending'        => 0,
			'known'          => false,
			'scheduledHours' => 0,
		);

		if ( ! class_exists( self::REPORTS_SYNC ) ) {
			return $unknown;
		}

		$cached = get_transient( self::BACKLOG_KEY );

		if ( is_array( $cached ) && isset( $cached['known'] ) ) {
			return $cached;
		}

		$sync = self::REPORTS_SYNC;

		try {
			$importing = method_exists( $sync, 'is_importing' ) && (bool) $sync::is_importing();

			/*
			 * Asking for the totals that remain when already-imported records
			 * are skipped is what distinguishes "this store has no orders" from
			 * "this store's orders have not reached the reports yet".
			 */
			$totals  = method_exists( $sync, 'get_import_totals' ) ? (array) $sync::get_import_totals( false, true ) : array();
			$pending = isset( $totals['orders'] ) ? max( 0, (int) $totals['orders'] ) : 0;
			$hours   = $this->scheduled_hours();
		} catch ( \Throwable $exception ) {
			Logger::error( 'Could not check the reporting import state: ' . $exception->getMessage(), array( 'exception' => get_class( $exception ) ) );

			return $unknown;
		}

		$state = array(
			'importing'      => $importing,
			'pending'        => $pending,
			'known'          => true,
			'scheduledHours' => $hours,
		);

		set_transient( self::BACKLOG_KEY, $state, self::BACKLOG_TTL );

		return $state;
	}

	/**
	 * The product performance query this WooCommerce offers.
	 *
	 * WooCommerce 9.3 deprecated its per-report query classes in favour of one
	 * generic query. From 9.3.3, each use of the old products class writes three
	 * deprecation lines to the PHP error log on every REST request, whatever
	 * WP_DEBUG says, so every visit to Reports or the dashboard filled the log.
	 * The generic query reads the same `report-products` data store through the
	 * same two `woocommerce_analytics_products_*` filters, so the figures are
	 * the same ones WooCommerce Analytics shows. The old class is only used on
	 * a WooCommerce too old to have the new one, where it is not deprecated.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 *
	 * @return object|null A query with get_data(), or null when there is none.
	 */
	private function product_query( array $args ): ?object {
		foreach ( $this->product_queries as $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}

			return self::GENERIC_QUERY === $class || is_a( $class, ltrim( self::GENERIC_QUERY, '\\' ), true )
				? new $class( $args, 'products' )
				: new $class( $args );
		}

		return null;
	}

	/**
	 * Run a revenue query, returning null rather than throwing.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 */
	private function run_revenue( array $args ): ?\stdClass {
		if ( ! class_exists( self::REVENUE_QUERY ) ) {
			return null;
		}

		$class = self::REVENUE_QUERY;
		$args += array( 'fields' => self::REVENUE_FIELDS );

		try {
			$query = new $class( $args );
			$data  = $query->get_data();
		} catch ( \Throwable $exception ) {
			Logger::error( 'Revenue report failed: ' . $exception->getMessage(), array( 'exception' => get_class( $exception ) ) );

			return null;
		}

		if ( is_wp_error( $data ) || ! $data instanceof \stdClass ) {
			return null;
		}

		return $data;
	}

	/**
	 * Normalise a totals row.
	 *
	 * The average order value is WooCommerce's own figure (see REVENUE_FIELDS).
	 * A range with no orders reports no average rather than a zero, and if a
	 * filter has taken the figure out of WooCommerce's answer, net sales over
	 * orders stands in for it.
	 *
	 * @param mixed $totals Totals object from WooCommerce.
	 *
	 * @return array<string, float|int|null>
	 */
	private function totals( $totals ): array {
		$row    = (array) $totals;
		$orders = isset( $row['orders_count'] ) ? (int) $row['orders_count'] : 0;
		$net    = isset( $row['net_revenue'] ) ? (float) $row['net_revenue'] : 0.0;

		return array(
			'netRevenue'   => $net,
			'grossSales'   => isset( $row['gross_sales'] ) ? (float) $row['gross_sales'] : 0.0,
			'totalSales'   => isset( $row['total_sales'] ) ? (float) $row['total_sales'] : 0.0,
			'coupons'      => isset( $row['coupons'] ) ? (float) $row['coupons'] : 0.0,
			'refunds'      => isset( $row['refunds'] ) ? (float) $row['refunds'] : 0.0,
			'taxes'        => isset( $row['taxes'] ) ? (float) $row['taxes'] : 0.0,
			'shipping'     => isset( $row['shipping'] ) ? (float) $row['shipping'] : 0.0,
			'orders'       => $orders,
			'itemsSold'    => isset( $row['num_items_sold'] ) ? (int) $row['num_items_sold'] : 0,
			'averageOrder' => $orders > 0 ? ( isset( $row['avg_order_value'] ) ? (float) $row['avg_order_value'] : $net / $orders ) : null,
		);
	}

	/**
	 * Normalise the interval rows into chart points.
	 *
	 * WooCommerce reports each interval's boundaries as local wall-clock time
	 * with no offset. They are stamped with the store's offset here so the
	 * browser renders the shopkeeper's Tuesday rather than its own.
	 *
	 * @param mixed $intervals Intervals from WooCommerce.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function points( $intervals ): array {
		$points   = array();
		$timezone = DateRange::timezone();

		foreach ( (array) $intervals as $interval ) {
			$interval = (array) $interval;
			$subtotal = isset( $interval['subtotals'] ) ? (array) $interval['subtotals'] : array();

			$points[] = array(
				'start'      => $this->stamp( $interval['date_start'] ?? '', $timezone ),
				'end'        => $this->stamp( $interval['date_end'] ?? '', $timezone ),
				'netRevenue' => isset( $subtotal['net_revenue'] ) ? (float) $subtotal['net_revenue'] : 0.0,
				'orders'     => isset( $subtotal['orders_count'] ) ? (int) $subtotal['orders_count'] : 0,
				'itemsSold'  => isset( $subtotal['num_items_sold'] ) ? (int) $subtotal['num_items_sold'] : 0,
			);
		}

		return $points;
	}

	/**
	 * Turn a local WooCommerce datetime into an unambiguous instant.
	 *
	 * @param mixed         $value    Local datetime string.
	 * @param \DateTimeZone $timezone Store timezone.
	 */
	private function stamp( $value, \DateTimeZone $timezone ): string {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		try {
			$parsed = new \DateTimeImmutable( $value, $timezone );
		} catch ( \Exception $exception ) {
			return '';
		}

		return $parsed->format( 'c' );
	}
}
