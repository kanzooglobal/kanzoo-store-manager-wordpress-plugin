<?php
/**
 * WooCommerce's namespaced utilities.
 *
 * Kept apart from the other doubles because PHP will not mix namespaced and
 * global code in one file.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Automattic\WooCommerce\Utilities;

if ( ! class_exists( OrderUtil::class ) ) {
	/**
	 * Which engine is storing orders.
	 */
	final class OrderUtil { // phpcs:ignore

		/**
		 * Whether the order tables, rather than posts, are authoritative.
		 */
		public static function custom_orders_table_usage_is_enabled(): bool {
			return \WC_Test_State::$hpos;
		}
	}
}
