<?php
/**
 * Deactivation routine.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Stops the portal cleanly when the plugin is switched off.
 *
 * Nothing is deleted. Settings, the Store Manager role and every piece of
 * WooCommerce data stay exactly as they were, so switching the plugin back on
 * restores the portal with its configuration intact.
 */
final class Deactivator {

	/**
	 * Run on deactivation.
	 */
	public static function deactivate(): void {
		// Drop the portal rewrite rules so `/manage/` stops resolving.
		flush_rewrite_rules( false );

		delete_option( 'kzsm_rewrite_version' );
		delete_transient( 'kzsm_activation_without_woocommerce' );
	}
}
