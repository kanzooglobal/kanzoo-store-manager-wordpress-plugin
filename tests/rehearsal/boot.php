<?php
/**
 * Bring the plugin up under the stub WordPress, as far as a real request would.
 *
 * Shared by the audits that need a booted plugin to look at rather than a file
 * to read. Set `$GLOBALS['skip_wc']` before requiring this to rehearse a site
 * that has no WooCommerce; set `$GLOBALS['is_admin']` to choose whether this is
 * a wp-admin request or a frontend one.
 */

declare( strict_types = 1 );

$GLOBALS['problems'] = 0;
$GLOBALS['options']  = array();
$GLOBALS['hooks']    = array();
$GLOBALS['roles']    = array( 'administrator' => array( 'name' => 'Administrator', 'capabilities' => array( 'manage_options' => true ) ) );
$GLOBALS['rewrites'] = array();
$GLOBALS['called']   = array();
$GLOBALS['is_admin'] = $GLOBALS['is_admin'] ?? true;

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPINC', 'wp-includes' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'YEAR_IN_SECONDS', 31536000 );

require __DIR__ . '/wp-stubs.php';

/*
 * WooCommerce is loaded from its own file so that leaving it out really does
 * leave it out. `function_exists( 'WC' )` cannot be undone once declared, so a
 * flag would not be honest: the requirements gate would see WooCommerce whether
 * or not the scenario wanted it there.
 */
if ( empty( $GLOBALS['skip_wc'] ) ) {
	require __DIR__ . '/wc-stubs.php';
}

require dirname( __DIR__, 2 ) . '/kanzoo-store-manager.php';

kzsm_fire( 'plugins_loaded' );

/*
 * Modules register their own callbacks as the request unfolds rather than at
 * boot, so an audit that looked only at `plugins_loaded` would see a fraction
 * of what a real request registers. `init_fired` marks the point after which
 * WordPress is willing to supply translations.
 */
$GLOBALS['init_fired'] = false;

foreach ( array( 'init', 'wp_loaded', 'admin_menu', 'admin_init', 'rest_api_init' ) as $kzsm_action ) {
	kzsm_fire( $kzsm_action );

	$GLOBALS['init_fired'] = true;
}

// Assert the scenario actually happened. An audit of a plugin that never booted
// would report no problems and mean nothing by it.
$kzsm_booted = ! empty( $GLOBALS['hooks']['rest_api_init'] );

if ( empty( $GLOBALS['skip_wc'] ) && ! $kzsm_booted ) {
	fwrite( STDERR, "The plugin did not boot, so the audit below would be meaningless.\n" );
	exit( 2 );
}

if ( ! empty( $GLOBALS['skip_wc'] ) && $kzsm_booted ) {
	fwrite( STDERR, "The plugin booted without WooCommerce, which it must not; the scenario is broken.\n" );
	exit( 2 );
}
