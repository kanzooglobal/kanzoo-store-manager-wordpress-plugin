<?php
/**
 * The plugin loaded by a PHP older than it supports.
 *
 * WordPress refuses to activate the plugin on such a PHP, so this is a site
 * that had it active and then moved to an older PHP. The plugin's own classes
 * use PHP 7.4 syntax and cannot even be parsed there, so the main file has to
 * notice first and stop before loading any of them. This loads the main file
 * and uninstall.php the way WordPress would and checks exactly that.
 *
 * Written, like the two files it loads, to parse on PHP 5.6. CI runs it on
 * 5.6, 7.0, 7.2 and 7.3, where the check must stop the plugin, and on 7.4,
 * where it must not.
 *
 * Usage: php tests/rehearsal/old-php.php
 *
 * @package Kanzoo\StoreManager
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['kzsm_hooks']    = array();
$GLOBALS['kzsm_problems'] = array();

set_error_handler(
	function ( $level, $message, $file, $line ) {
		// PHP 5.6 does not know strict_types, and says so; that is expected.
		if ( false !== strpos( $message, 'strict_types' ) ) {
			return true;
		}

		$GLOBALS['kzsm_problems'][] = "PHP error {$level}: {$message} at {$file}:{$line}";

		return true;
	}
);

function add_action( $hook, $callback ) {
	$GLOBALS['kzsm_hooks'][ $hook ][] = $callback;
}

function add_filter( $hook, $callback ) {
	add_action( $hook, $callback );
}

function register_activation_hook( $file, $callback ) {
	add_action( 'activate', $callback );
}

function register_deactivation_hook( $file, $callback ) {
	add_action( 'deactivate', $callback );
}

function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}

function plugin_dir_url( $file ) {
	return 'https://shop.test/wp-content/plugins/kanzoo-store-manager/';
}

function plugin_basename( $file ) {
	return 'kanzoo-store-manager/kanzoo-store-manager.php';
}

function current_user_can( $capability ) {
	return 'activate_plugins' === $capability;
}

function __( $text ) {
	return $text;
}

function esc_html__( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function delete_option( $name ) {
	$GLOBALS['kzsm_deleted'][] = $name;
}

function delete_transient( $name ) {
	$GLOBALS['kzsm_deleted'][] = $name;
}

function is_multisite() {
	return false;
}

function check( $ok, $label ) {
	if ( ! $ok ) {
		$GLOBALS['kzsm_problems'][] = $label;
	}
}

$old  = version_compare( PHP_VERSION, '7.4', '<' );
$root = dirname( dirname( __DIR__ ) );

require $root . '/kanzoo-store-manager.php';

$autoloader_loaded = class_exists( 'Kanzoo\\StoreManager\\Autoloader', false );
$boots             = isset( $GLOBALS['kzsm_hooks']['plugins_loaded'] );

if ( $old ) {
	check( ! $autoloader_loaded, 'The plugin loaded its classes on a PHP it cannot parse them on' );
	check( ! $boots, 'The plugin would try to start on a PHP it does not support' );
	check( isset( $GLOBALS['kzsm_hooks']['admin_notices'] ), 'No notice tells the administrator why the plugin is not running' );

	ob_start();
	foreach ( isset( $GLOBALS['kzsm_hooks']['admin_notices'] ) ? $GLOBALS['kzsm_hooks']['admin_notices'] : array() as $callback ) {
		call_user_func( $callback );
	}
	$notice = (string) ob_get_clean();

	check( false !== strpos( $notice, 'requires PHP 7.4 or newer' ), 'The notice does not say which PHP is needed' );
	check( false !== strpos( $notice, 'running PHP ' . PHP_VERSION ), 'The notice does not say which PHP is running' );
} else {
	check( $autoloader_loaded, 'The plugin did not load its classes on a supported PHP' );
	check( $boots, 'The plugin would not start on a supported PHP' );
	check( ! isset( $GLOBALS['kzsm_hooks']['admin_notices'] ), 'A supported PHP was told it is too old' );
}

// Deleting the plugin runs uninstall.php, whatever PHP the site is on.
define( 'WP_UNINSTALL_PLUGIN', 'kanzoo-store-manager/kanzoo-store-manager.php' );
$GLOBALS['kzsm_deleted'] = array();

require $root . '/uninstall.php';

check( in_array( 'kzsm_settings', $GLOBALS['kzsm_deleted'], true ), 'Uninstalling did not remove the settings' );

foreach ( $GLOBALS['kzsm_problems'] as $problem ) {
	echo '  FAIL ', $problem, "\n";
}

$outcome = $old ? 'stopped with a notice' : 'started';

if ( array() === $GLOBALS['kzsm_problems'] ) {
	echo 'PHP ', PHP_VERSION, ": the plugin {$outcome}, and uninstalls cleanly.\n";
	exit( 0 );
}

exit( 1 );
