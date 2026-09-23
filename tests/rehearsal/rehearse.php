<?php
/**
 * An activation rehearsal.
 *
 * Stubs the WordPress surface the plugin touches on the way up, then runs what
 * a real install runs: the activation hook, and boot on `plugins_loaded`.
 * Anything that would be a fatal, a warning or a notice on a real site surfaces
 * here instead of on the site.
 *
 * Run once per scenario, because `function_exists( 'WC' )` cannot be undone
 * inside one process:
 *
 *   php rehearse.php without-wc
 *   php rehearse.php with-wc-frontend
 *   php rehearse.php with-wc-admin
 *
 * Each run states which path it took and fails if it did not take that path.
 * A rehearsal that silently skips the boot it claims to be rehearsing is worse
 * than no rehearsal at all, so the scenario is asserted, not assumed.
 */

declare( strict_types = 1 );

error_reporting( E_ALL );

$scenario = $argv[1] ?? '';

if ( ! in_array( $scenario, array( 'without-wc', 'with-wc-frontend', 'with-wc-admin' ), true ) ) {
	fwrite( STDERR, "Usage: rehearse.php without-wc|with-wc-frontend|with-wc-admin\n" );
	exit( 2 );
}

$GLOBALS['problems'] = 0;
$GLOBALS['options']  = array();
$GLOBALS['hooks']    = array();
$GLOBALS['roles']    = array( 'administrator' => array( 'name' => 'Administrator', 'capabilities' => array( 'manage_options' => true ) ) );
$GLOBALS['rewrites'] = array();
$GLOBALS['called']   = array();
$GLOBALS['is_admin'] = 'with-wc-admin' === $scenario;

set_error_handler(
	static function ( int $severity, string $message, string $file, int $line ): bool {
		$names = array(
			E_WARNING         => 'WARNING',
			E_NOTICE          => 'NOTICE',
			E_DEPRECATED      => 'DEPRECATED',
			E_USER_WARNING    => 'USER WARNING',
			E_USER_NOTICE     => 'USER NOTICE',
			E_USER_DEPRECATED => 'USER DEPRECATED',
		);

		printf(
			"  [%s] %s\n      at %s:%d\n",
			$names[ $severity ] ?? 'ERROR ' . $severity,
			$message,
			str_replace( dirname( __DIR__, 2 ) . '/', '', $file ),
			$line
		);

		$GLOBALS['problems']++;

		return true;
	}
);

/**
 * Report a check that did not hold, without stopping the rest of the rehearsal.
 *
 * @param bool   $held    Whether the check held.
 * @param string $subject What was being checked.
 */
function kzsm_expect( bool $held, string $subject ): void {
	if ( $held ) {
		echo "   ok: $subject\n";
		return;
	}

	echo "   FAILED: $subject\n";
	$GLOBALS['problems']++;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPINC', 'wp-includes' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'YEAR_IN_SECONDS', 31536000 );

require __DIR__ . '/wp-stubs.php';

if ( 'without-wc' !== $scenario ) {
	require __DIR__ . '/wc-stubs.php';
}

echo "Scenario: $scenario\n\n";

// ---- 1. The plugin file itself ---------------------------------------------

echo "1. Loading the plugin file\n";

require dirname( __DIR__, 2 ) . '/kanzoo-store-manager.php';

kzsm_expect( isset( $GLOBALS['activation_hook'] ), 'the activation hook is registered' );
kzsm_expect( ! empty( $GLOBALS['hooks']['plugins_loaded'] ), 'boot is deferred to plugins_loaded' );
kzsm_expect( class_exists( 'Kanzoo\StoreManager\Plugin', false ) === false, 'no class is loaded merely by reading the plugin file' );

// ---- 2. Activation ----------------------------------------------------------

echo "\n2. Running the activation hook\n";

call_user_func( $GLOBALS['activation_hook'] );

kzsm_expect( isset( $GLOBALS['roles']['kzsm_store_manager'] ), 'the store manager role exists' );
kzsm_expect( isset( $GLOBALS['options']['kzsm_settings'] ), 'settings are seeded' );
kzsm_expect( in_array( 'flush_rewrite_rules', $GLOBALS['called'], true ), 'permalinks are refreshed' );
kzsm_expect( ! empty( $GLOBALS['rewrites'] ), 'the portal address is routable' );

if ( 'without-wc' === $scenario ) {
	kzsm_expect(
		false !== get_transient( 'kzsm_activation_without_woocommerce' ),
		'activating without WooCommerce is remembered rather than fatal'
	);
}

echo "\n3. Activating a second time (the site owner deactivates and reactivates)\n";

$GLOBALS['options']['kzsm_settings']['portal_slug'] = 'shop-desk';

call_user_func( $GLOBALS['activation_hook'] );

kzsm_expect(
	'shop-desk' === ( $GLOBALS['options']['kzsm_settings']['portal_slug'] ?? '' ),
	're-activation does not reset the settings the owner chose'
);

// ---- 4. Boot ----------------------------------------------------------------

echo "\n4. plugins_loaded\n";

$before = count( $GLOBALS['hooks'], COUNT_RECURSIVE );

kzsm_fire( 'plugins_loaded' );

$after     = count( $GLOBALS['hooks'], COUNT_RECURSIVE );
$met       = Kanzoo\StoreManager\Requirements::woocommerce_is_active();
$booted    = ! empty( $GLOBALS['hooks']['rest_api_init'] );

if ( 'without-wc' === $scenario ) {
	kzsm_expect( ! $met, 'WooCommerce really is absent in this run' );
	kzsm_expect( ! $booted, 'the plugin does not boot without WooCommerce' );
	kzsm_expect( ! empty( $GLOBALS['hooks']['admin_notices'] ), 'the site owner is told why' );
} else {
	kzsm_expect( $met, 'WooCommerce really is present in this run' );
	kzsm_expect( $booted, 'the plugin booted' );
	kzsm_expect( $after > $before + 10, sprintf( 'boot registered real work (%d hook entries, was %d)', $after, $before ) );
}

// ---- 5. The requests a real site makes --------------------------------------

echo "\n5. Firing the actions a real request fires\n";

foreach ( array( 'init', 'wp_loaded', 'template_redirect', 'rest_api_init', 'admin_menu', 'admin_init' ) as $action ) {
	kzsm_fire( $action );
	echo "   $action fired\n";
}

echo "\n6. admin_enqueue_scripts, including the awkward ways WordPress can fire it\n";

kzsm_fire( 'admin_enqueue_scripts', 'woocommerce_page_kanzoo-store-manager' );
echo "   on the plugin's own screen: survived\n";
kzsm_fire( 'admin_enqueue_scripts', 'index.php' );
echo "   on another screen: survived\n";
kzsm_fire( 'admin_enqueue_scripts', null );
echo "   with null: survived\n";
kzsm_fire( 'admin_enqueue_scripts' );
echo "   with no argument at all: survived\n";

echo "\n7. The notice a site owner actually sees\n";

ob_start();
kzsm_fire( 'admin_notices' );
$notices = (string) ob_get_clean();

if ( 'without-wc' === $scenario ) {
	kzsm_expect( false !== strpos( $notices, 'requires WooCommerce' ), 'the reason is spelled out, not just implied' );
	kzsm_expect( false !== strpos( $notices, 'notice-error' ), 'it is shown as an error the owner can act on' );
} else {
	kzsm_expect( false === strpos( $notices, 'is inactive' ), 'a healthy site is not nagged' );
}

echo "\n8. The filters WordPress passes odd values through\n";

kzsm_expect( is_string( apply_filters( 'login_redirect', 'https://example.test/', '', new WP_Error( 'bad', 'no' ) ) ), 'the login redirect survives a failed login' );
kzsm_expect( is_string( apply_filters( 'login_redirect', 'https://example.test/', '', null ) ), 'the login redirect survives a null user' );

echo "\n" . str_repeat( '-', 64 ) . "\n";

if ( 0 === $GLOBALS['problems'] ) {
	printf( "%s: clean. No errors, warnings, notices or failed checks.\n", $scenario );
	exit( 0 );
}

printf( "%s: %d problem(s) above.\n", $scenario, $GLOBALS['problems'] );
exit( 1 );
