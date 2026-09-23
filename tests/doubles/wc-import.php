<?php
/**
 * WooCommerce's reporting import: whether it is catching up, how many orders
 * are waiting, and whether it runs on a schedule.
 *
 * @package Kanzoo\StoreManager
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Namespaces.DisallowCurlyBraceSyntax.Forbidden, Universal.Namespaces.OneDeclarationPerFile.MultipleFound

namespace Automattic\WooCommerce\Admin {

	if ( ! class_exists( ReportsSync::class ) ) {
		/**
		 * WooCommerce's import coordinator.
		 */
		class ReportsSync { // phpcs:ignore

			/**
			 * Whether a history import is running.
			 *
			 * @var bool
			 */
			public static bool $importing = false;

			/**
			 * Records not yet imported.
			 *
			 * @var array<string, int>
			 */
			public static array $waiting = array( 'orders' => 0 );

			/**
			 * Whether a history import is running.
			 */
			public static function is_importing(): bool {
				return self::$importing;
			}

			/**
			 * Records to import.
			 *
			 * @param int|bool $days          Days back, or false for all.
			 * @param bool     $skip_existing Whether to count only those not imported yet.
			 *
			 * @return array<string, int>
			 */
			public static function get_import_totals( $days = false, $skip_existing = false ): array {
				return self::$waiting;
			}
		}
	}
}

namespace Automattic\WooCommerce\Internal\Admin\Schedulers {

	if ( ! class_exists( OrdersScheduler::class ) ) {
		/**
		 * WooCommerce's order importer, as WooCommerce 10 and later have it.
		 */
		class OrdersScheduler { // phpcs:ignore

			/**
			 * Whether orders are imported on a schedule rather than as placed.
			 *
			 * @var bool
			 */
			public static bool $scheduled = false;

			/**
			 * Seconds between scheduled imports.
			 *
			 * @var int
			 */
			public static int $interval = 43200;

			/**
			 * Whether orders are imported on a schedule.
			 */
			public static function is_scheduled_import_enabled(): bool {
				return self::$scheduled;
			}

			/**
			 * Seconds between scheduled imports.
			 */
			public static function get_import_interval(): int {
				return self::$interval;
			}
		}
	}
}

/*
 * The importer as three earlier WooCommerce versions shaped it, for
 * ImportScheduleTest. Each deciding method that WooCommerce kept private is
 * private here too, and throws if it is ever reached.
 */
namespace KZSM_Test\WooCommerce_10_9 {

	/**
	 * WooCommerce 10.9: private decision, public option names, legacy option.
	 */
	class OrdersScheduler { // phpcs:ignore
		const SCHEDULED_IMPORT_OPTION               = 'woocommerce_analytics_scheduled_import';
		const LEGACY_IMMEDIATE_IMPORT_OPTION        = 'woocommerce_analytics_immediate_import';
		const SCHEDULED_IMPORT_OPTION_DEFAULT_VALUE = 'no';

		/**
		 * Private in WooCommerce 10.5 to 10.9.
		 *
		 * @throws \LogicException Always: nothing may call it.
		 */
		private static function is_scheduled_import_enabled(): bool { // phpcs:ignore
			throw new \LogicException( 'A private WooCommerce method was called.' );
		}

		/**
		 * Seconds between scheduled imports.
		 */
		public static function get_import_interval(): int {
			return (int) apply_filters( 'woocommerce_analytics_import_interval', 12 * HOUR_IN_SECONDS ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}
	}

	/**
	 * WooCommerce's feature flags.
	 */
	class Features { // phpcs:ignore

		/**
		 * Whether scheduled import is a feature this store has.
		 *
		 * @var bool
		 */
		public static bool $scheduled_import = true;

		/**
		 * Whether a feature is on.
		 *
		 * @param string $feature Feature.
		 */
		public static function is_enabled( string $feature ): bool {
			return 'analytics-scheduled-import' === $feature && self::$scheduled_import;
		}
	}
}

namespace KZSM_Test\WooCommerce_10_5 {

	/**
	 * WooCommerce 10.5: private decision, no legacy option.
	 */
	class OrdersScheduler { // phpcs:ignore
		const SCHEDULED_IMPORT_OPTION               = 'woocommerce_analytics_scheduled_import';
		const SCHEDULED_IMPORT_OPTION_DEFAULT_VALUE = 'no';

		/**
		 * Private in WooCommerce 10.5 to 10.9.
		 *
		 * @throws \LogicException Always: nothing may call it.
		 */
		private static function is_scheduled_import_enabled(): bool { // phpcs:ignore
			throw new \LogicException( 'A private WooCommerce method was called.' );
		}

		/**
		 * Seconds between scheduled imports.
		 */
		public static function get_import_interval(): int {
			return 12 * HOUR_IN_SECONDS;
		}
	}
}

namespace KZSM_Test\WooCommerce_10_4 {

	/**
	 * WooCommerce 10.4: an "immediate import" option, no public interval.
	 */
	class OrdersScheduler { // phpcs:ignore
		const IMMEDIATE_IMPORT_OPTION = 'woocommerce_analytics_immediate_import';

		/**
		 * Private in WooCommerce 10.4.
		 *
		 * @throws \LogicException Always: nothing may call it.
		 */
		private static function is_immediate_import_enabled(): bool { // phpcs:ignore
			throw new \LogicException( 'A private WooCommerce method was called.' );
		}
	}
}

namespace KZSM_Test\WooCommerce_Broken {

	/**
	 * An importer that fails when asked, as another plugin's filter might make it.
	 */
	class OrdersScheduler { // phpcs:ignore

		/**
		 * Fails.
		 *
		 * @throws \RuntimeException Always.
		 */
		public static function is_scheduled_import_enabled(): bool {
			throw new \RuntimeException( 'The schedule could not be read.' );
		}
	}
}

namespace {

	if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
		define( 'HOUR_IN_SECONDS', 3600 );
	}

	if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
		define( 'MINUTE_IN_SECONDS', 60 );
	}

	if ( ! function_exists( 'get_transient' ) ) {
		/**
		 * A stored transient, or false.
		 *
		 * @param string $key Key.
		 *
		 * @return mixed
		 */
		function get_transient( $key ) {
			return $GLOBALS['kzsm_test_transients'][ $key ] ?? false;
		}
	}

	if ( ! function_exists( 'set_transient' ) ) {
		/**
		 * Store a transient. Expiry is not modelled.
		 *
		 * @param string $key        Key.
		 * @param mixed  $value      Value.
		 * @param int    $expiration Seconds.
		 */
		function set_transient( $key, $value, $expiration = 0 ): bool {
			$GLOBALS['kzsm_test_transients'][ $key ] = $value;

			return true;
		}
	}

	if ( ! function_exists( 'delete_transient' ) ) {
		/**
		 * Forget a transient.
		 *
		 * @param string $key Key.
		 */
		function delete_transient( $key ): bool {
			unset( $GLOBALS['kzsm_test_transients'][ $key ] );

			return true;
		}
	}
}
