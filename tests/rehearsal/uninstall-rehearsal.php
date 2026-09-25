<?php
/**
 * Rehearse removing the plugin.
 *
 * WordPress runs `uninstall.php` in a bare process: the plugin's own code is
 * not loaded, and nothing it defines is available. A reference to one of its
 * classes there is a fatal error at the exact moment the site owner is trying
 * to delete it, which leaves the plugin half-removed and undeletable.
 *
 * It must also leave the store alone. Removing a management portal is not
 * consent to remove the products it managed.
 */

declare( strict_types = 1 );

error_reporting( E_ALL );

$GLOBALS['problems'] = 0;
$GLOBALS['options']  = array(
	'kzsm_settings'     => array( 'route_base' => 'manage' ),
	'kzsm_activated_at' => 1758585600,
	'kzsm_fields_not_loaded' => array( 'acf:field_admin_only' ),
	'woocommerce_currency' => 'GBP',
	'_transient_wc_report_sales' => 'cached',
);
$GLOBALS['hooks']    = array();
$GLOBALS['roles']    = array(
	'administrator'      => array( 'name' => 'Administrator', 'capabilities' => array( 'manage_options' => true, 'kzsm_access_manager' => true ) ),
	'shop_manager'       => array( 'name' => 'Shop manager', 'capabilities' => array( 'manage_woocommerce' => true, 'kzsm_access_manager' => true ) ),
	'kzsm_store_manager' => array( 'name' => 'Store Manager', 'capabilities' => array( 'kzsm_access_manager' => true, 'edit_products' => true ) ),
);
$GLOBALS['rewrites'] = array();
$GLOBALS['called']   = array();
$GLOBALS['is_admin']  = true;
$GLOBALS['multisite'] = 'multisite' === ( $argv[1] ?? '' );
$GLOBALS['sites']     = array( 1, 2, 3 );

set_error_handler(
	static function ( int $severity, string $message, string $file, int $line ): bool {
		printf( "  [%d] %s at %s:%d\n", $severity, $message, $file, $line );
		$GLOBALS['problems']++;
		return true;
	}
);

/**
 * Report a check that did not hold.
 *
 * @param bool   $held    Whether the check held.
 * @param string $subject What was being checked.
 */
function kzsm_expect( bool $held, string $subject ): void {
	echo $held ? "   ok: $subject\n" : "   FAILED: $subject\n";

	if ( ! $held ) {
		$GLOBALS['problems']++;
	}
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_UNINSTALL_PLUGIN', 'kanzoo-store-manager/kanzoo-store-manager.php' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'YEAR_IN_SECONDS', 31536000 );

require __DIR__ . '/wp-stubs.php';

/*
 * WP_Role::remove_cap() writes through to the stored roles in WordPress. The
 * stub holds objects, so the write-through is added here rather than left as a
 * difference that would quietly make the checks below pass for the wrong reason.
 */
$GLOBALS['stripped_from_administrator'] = true;
$GLOBALS['stripped_from_shop_manager']  = true;

// Deliberately NOT loading the plugin, WooCommerce, or the autoloader: this is
// the environment WordPress really gives uninstall.php.
printf( "Removing the plugin from a %s install, with none of its own code loaded\n", $GLOBALS['multisite'] ? 'multisite' : 'single-site' );

require dirname( __DIR__, 2 ) . '/uninstall.php';

echo "\nWhat is left behind:\n";

kzsm_expect( ! isset( $GLOBALS['options']['kzsm_settings'] ), "the plugin's own settings are gone" );
kzsm_expect( ! isset( $GLOBALS['options']['kzsm_activated_at'] ), "the plugin's own bookkeeping is gone" );
kzsm_expect( ! isset( $GLOBALS['options']['kzsm_fields_not_loaded'] ), "the portal's note of fields it could not load is gone" );
kzsm_expect( ! isset( $GLOBALS['roles']['kzsm_store_manager'] ), 'the role the plugin created is gone' );

kzsm_expect( isset( $GLOBALS['options']['woocommerce_currency'] ), "WooCommerce's settings are untouched" );
kzsm_expect( isset( $GLOBALS['options']['_transient_wc_report_sales'] ), "WooCommerce's data is untouched" );
kzsm_expect( isset( $GLOBALS['roles']['shop_manager'] ), "WooCommerce's roles are untouched" );
kzsm_expect( isset( $GLOBALS['roles']['administrator'] ), 'the administrator role survives' );
kzsm_expect( ! $GLOBALS['stripped_from_administrator'], 'the administrator keeps no orphaned portal capability' );
kzsm_expect( ! $GLOBALS['stripped_from_shop_manager'], 'nor does the shop manager' );
kzsm_expect(
	! empty( $GLOBALS['roles']['shop_manager']['capabilities']['manage_woocommerce'] ),
	"and the shop manager's own capabilities are left alone"
);

if ( $GLOBALS['multisite'] ) {
	kzsm_expect( 3 === count( array_filter( $GLOBALS['called'], static fn( $c ) => 0 === strpos( (string) $c, 'switch:' ) ) ), 'every site on the network is visited' );
	kzsm_expect( 3 === count( array_keys( $GLOBALS['called'], 'restore', true ) ), 'and each one is left again' );
	kzsm_expect( 1 === ( $GLOBALS['current_blog'] ?? 1 ), 'the process ends back on the site it started from' );
}

echo "\n" . str_repeat( '-', 64 ) . "\n";

if ( 0 === $GLOBALS['problems'] ) {
	echo "Uninstall: clean.\n";
	exit( 0 );
}

printf( "Uninstall: %d problem(s).\n", $GLOBALS['problems'] );
exit( 1 );
