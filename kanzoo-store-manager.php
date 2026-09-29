<?php
/**
 * Plugin Name:       Kanzoo Store Manager
 * Plugin URI:        https://github.com/kanzooglobal/kanzoo-store-manager
 * Description:       A premium frontend WooCommerce management portal, so store owners can run day-to-day ecommerce without the WordPress admin.
 * Version:           1.3.0-rc.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Kanzoo
 * Author URI:        https://kanzoo.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kanzoo-store-manager
 * Domain Path:       /languages
 * WC requires at least: 7.1
 * WC tested up to:   11.1
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

if ( defined( 'KZSM_VERSION' ) ) {
	return;
}

define( 'KZSM_VERSION', '1.3.0-rc.3' );
define( 'KZSM_PLUGIN_FILE', __FILE__ );
define( 'KZSM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KZSM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KZSM_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Minimum supported environment.
 *
 * WordPress itself refuses to activate the plugin on a PHP older than the
 * `Requires PHP` header, so an older PHP is only ever met by a site that had
 * the plugin active and then moved to an older PHP. The plugin's own files use
 * PHP 7.4 syntax and would fail to parse there before any check inside them
 * could run, so the PHP version is checked here, in this file, before any of
 * them is loaded. Everything up to the check is written to parse on PHP 5.6,
 * the oldest PHP any supported WordPress runs on.
 *
 * WordPress and WooCommerce versions are checked later, by Requirements, once
 * both have loaded.
 */
define( 'KZSM_MIN_PHP', '7.4' );
define( 'KZSM_MIN_WP', '6.0' );
define( 'KZSM_MIN_WC', '7.1' );

if ( version_compare( PHP_VERSION, KZSM_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
				esc_html__( 'Kanzoo Store Manager is inactive.', 'kanzoo-store-manager' ),
				esc_html(
					sprintf(
						/* translators: 1: required PHP version, 2: current PHP version. */
						__( 'Kanzoo Store Manager requires PHP %1$s or newer. This site is running PHP %2$s.', 'kanzoo-store-manager' ),
						KZSM_MIN_PHP,
						PHP_VERSION
					)
				)
			);
		}
	);

	return;
}

require_once KZSM_PLUGIN_DIR . 'includes/Autoloader.php';

Autoloader::register();

/**
 * Declare compatibility with WooCommerce features.
 *
 * This must run on `before_woocommerce_init`, which fires before the
 * requirements gate can be evaluated, and must therefore be registered
 * unconditionally. WooCommerce treats an undeclared plugin as incompatible and
 * will refuse to let the site enable High-Performance Order Storage.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KZSM_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KZSM_PLUGIN_FILE, true );
	}
);

register_activation_hook( __FILE__, array( Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Deactivator::class, 'deactivate' ) );

/**
 * Boot the plugin once all other plugins have loaded.
 *
 * Priority 20 leaves room for WooCommerce (which boots at the default priority)
 * and for integrations that register custom fields on `plugins_loaded`.
 */
add_action(
	'plugins_loaded',
	static function () {
		$requirements = new Requirements();

		if ( ! $requirements->are_met() ) {
			$requirements->register_notices();

			return;
		}

		Plugin::instance()->boot();
	},
	20
);
