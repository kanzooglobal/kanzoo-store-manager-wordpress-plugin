<?php
/**
 * Activation routine.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Prepares the site the first time the plugin is switched on.
 *
 * Activation is additive only. It creates a role, seeds default settings and
 * rebuilds permalinks. It does not create pages, does not modify existing
 * content and does not touch any WooCommerce data.
 */
final class Activator {

	/**
	 * Run on activation.
	 */
	public static function activate(): void {
		if ( ! Requirements::woocommerce_is_active() ) {
			/*
			 * WooCommerce may simply not have loaded yet during activation, so
			 * this is not treated as fatal. The requirements gate shows an
			 * admin notice on the next request, and everything below is safe to
			 * do without WooCommerce present.
			 */
			set_transient( 'kzsm_activation_without_woocommerce', 1, HOUR_IN_SECONDS );
		}

		Capabilities::install();

		self::seed_settings();

		// Register the rules before flushing, or the flush writes an empty set.
		Plugin::instance()->router()->add_rewrite_rules();
		flush_rewrite_rules( false );

		update_option( 'kzsm_activated_at', time(), false );
	}

	/**
	 * Write the default settings without overwriting an existing configuration.
	 *
	 * Re-activating a plugin must never reset a site's settings.
	 */
	private static function seed_settings(): void {
		$stored = get_option( Settings::OPTION, null );

		if ( is_array( $stored ) ) {
			return;
		}

		add_option( Settings::OPTION, Settings::defaults() );
	}
}
