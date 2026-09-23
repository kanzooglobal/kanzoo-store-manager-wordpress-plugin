<?php
/**
 * How often WooCommerce adds new orders to its reports.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Modules\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Reads whether WooCommerce imports orders into its analytics tables on a
 * schedule, and how often, the way the installed version of WooCommerce
 * decides it.
 *
 * Until 10.4 WooCommerce imports each order as it is placed. From 10.4 a store
 * can import them in batches instead, and new stores on recent versions do by
 * default, every twelve hours. Orders placed since the last batch are then
 * expected to be missing from every report, and the reports screen has to say
 * so without calling it a problem.
 *
 * WooCommerce has answered the question three ways:
 *
 * - 11.0 and later: `OrdersScheduler::is_scheduled_import_enabled()`, public.
 * - 10.5 to 10.9: the same method, but private, deciding from the
 *   `analytics-scheduled-import` feature flag and an option whose name is a
 *   public constant (and, from 10.9, a legacy option before it).
 * - 10.4: an "immediate import" option, on unless switched off.
 *
 * A private method is never called. `method_exists()` is true for one and the
 * call then throws, which is how an earlier version of this code lost the
 * reports screen's notices on 10.5 to 10.9. Where the method is not public,
 * the same public options and flag WooCommerce reads are read here instead.
 */
final class ImportSchedule {

	/**
	 * WooCommerce's order importer.
	 */
	private const SCHEDULER = '\Automattic\WooCommerce\Internal\Admin\Schedulers\OrdersScheduler';

	/**
	 * WooCommerce's feature flags.
	 */
	private const FEATURES = '\Automattic\WooCommerce\Admin\Features\Features';

	/**
	 * The importer class to read.
	 *
	 * @var string
	 */
	private string $scheduler;

	/**
	 * The feature flag class to read.
	 *
	 * @var string
	 */
	private string $features;

	/**
	 * Constructor.
	 *
	 * @param string|null $scheduler Importer class. Defaults to WooCommerce's.
	 * @param string|null $features  Feature flag class. Defaults to WooCommerce's.
	 */
	public function __construct( ?string $scheduler = null, ?string $features = null ) {
		$this->scheduler = $scheduler ?? self::SCHEDULER;
		$this->features  = $features ?? self::FEATURES;
	}

	/**
	 * Minutes between WooCommerce's scheduled imports, or 0 when it imports
	 * each order as it is placed.
	 */
	public function minutes(): int {
		if ( ! $this->is_scheduled() ) {
			return 0;
		}

		return max( 1, (int) round( $this->interval_seconds() / MINUTE_IN_SECONDS ) );
	}

	/**
	 * Whether this store imports orders on a schedule.
	 */
	private function is_scheduled(): bool {
		$scheduler = $this->scheduler;

		if ( ! class_exists( $scheduler ) ) {
			return false;
		}

		// 11.0 and later say so themselves.
		if ( is_callable( array( $scheduler, 'is_scheduled_import_enabled' ) ) ) {
			return (bool) $scheduler::is_scheduled_import_enabled();
		}

		// 10.5 to 10.9: the feature flag, then the option, then from 10.9 the legacy option.
		if ( defined( $scheduler . '::SCHEDULED_IMPORT_OPTION' ) ) {
			$features = $this->features;

			if ( class_exists( $features ) && is_callable( array( $features, 'is_enabled' ) ) && ! $features::is_enabled( 'analytics-scheduled-import' ) ) {
				return false;
			}

			$value = get_option( (string) constant( $scheduler . '::SCHEDULED_IMPORT_OPTION' ), false );

			if ( false !== $value ) {
				return 'yes' === $value;
			}

			if ( defined( $scheduler . '::LEGACY_IMMEDIATE_IMPORT_OPTION' ) ) {
				$legacy = get_option( (string) constant( $scheduler . '::LEGACY_IMMEDIATE_IMPORT_OPTION' ), false );

				if ( false !== $legacy ) {
					return 'no' === $legacy;
				}
			}

			return false;
		}

		// 10.4: immediate import unless it has been switched off.
		if ( defined( $scheduler . '::IMMEDIATE_IMPORT_OPTION' ) ) {
			return ! filter_var( get_option( (string) constant( $scheduler . '::IMMEDIATE_IMPORT_OPTION' ), true ), FILTER_VALIDATE_BOOLEAN );
		}

		return false;
	}

	/**
	 * Seconds between scheduled imports.
	 */
	private function interval_seconds(): int {
		$scheduler = $this->scheduler;

		if ( is_callable( array( $scheduler, 'get_import_interval' ) ) ) {
			return (int) $scheduler::get_import_interval();
		}

		// 10.4 reads its interval inline, from this filter, with this default.
		return (int) apply_filters( 'woocommerce_analytics_import_interval', 12 * HOUR_IN_SECONDS ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook, read as WooCommerce reads it.
	}
}
