<?php
/**
 * A throwaway WordPress shim used only to render the real portal template
 * outside WordPress, so the shell, CSS and application script can be exercised
 * in a browser. Not part of the plugin.
 */
declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'KZSM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'KZSM_PLUGIN_URL', '/plugin/' );
define( 'KZSM_PLUGIN_BASENAME', 'kanzoo-store-manager/kanzoo-store-manager.php' );
/*
 * Read from the plugin header rather than repeated here. A second copy of the
 * version is a second thing to remember on a release, and the one that gets
 * forgotten — which would make the harness test a cache-busting version that
 * is not the one a site would serve.
 */
define(
	'KZSM_VERSION',
	( static function (): string {
		$header = (string) file_get_contents( dirname( __DIR__, 2 ) . '/kanzoo-store-manager.php' );

		return preg_match( '/^ \* Version:\s+([0-9A-Za-z.-]+)/m', $header, $found ) ? $found[1] : '0';
	} )()
);
define( 'KZSM_PLUGIN_FILE', KZSM_PLUGIN_DIR . 'kanzoo-store-manager.php' );

$GLOBALS['options'] = array(
	'permalink_structure' => '/%postname%/',
	/*
	 * Lets a suite render the portal under a chosen brand colour, so the
	 * promise that branding cannot make the portal unreadable is checked
	 * against the colours most likely to break it rather than only the
	 * default.
	 */
	'kzsm_settings'       => array_filter(
		array(
			'accent_color'  => getenv( 'KZSM_TEST_ACCENT' ) ?: null,
			'support_label' => 'Ask Willow & Stone',
			'support_link'  => 'https://example.test/support',
		)
	),
	'blogname'            => 'Willow & Stone',
	'date_format'         => 'F j, Y',
	'time_format'         => 'g:i a',
	'woocommerce_currency_pos' => 'left',
);

function __( $t, $d = '' ) { return $t; }
function _x( $t, $c, $d = '' ) { return $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $t, $p = array( 'http', 'https' ) ) { $s = strtolower( (string) parse_url( (string) $t, PHP_URL_SCHEME ) ); return in_array( $s, (array) $p, true ) ? $t : ''; }
function esc_textarea( $t ) { return esc_html( $t ); }
function esc_html__( $t, $d = '' ) { return esc_html( $t ); }
function esc_attr__( $t, $d = '' ) { return esc_attr( $t ); }
function esc_html_e( $t, $d = '' ) { echo esc_html( $t ); }
function esc_attr_e( $t, $d = '' ) { echo esc_attr( $t ); }
function apply_filters( $h, $v ) { return $v; }
function do_action( $h, ...$a ) {}
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }

// Transients. The harness is a fresh process per request, so a cache that
// remembers nothing is the honest stand-in: every request rebuilds, which is
// also the state a real site is in immediately after an update.
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $ttl = 0 ) { return true; }
function delete_transient( $k ) { return true; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; return true; }
function get_bloginfo( $k, $f = '' ) { return 'name' === $k ? $GLOBALS['options']['blogname'] : '6.6'; }
function kzsm_shim_base() { return 'http://localhost:' . ( getenv( 'KZSM_PORT' ) ?: '8765' ); }
function home_url( $p = '/' ) { $b = kzsm_shim_base(); return ( '' === $p ) ? $b : $b . '/' . ltrim( (string) $p, '/' ); }
function admin_url( $p = '' ) { return kzsm_shim_base() . '/wp-admin/' . $p; }
function rest_url( $p = '' ) { return kzsm_shim_base() . '/wp-json/' . $p; }
function wp_logout_url( $r = '' ) { return kzsm_shim_base() . '/wp-login.php?action=logout'; }
function wp_create_nonce( $a ) { return 'test-nonce'; }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function language_attributes() { echo 'lang="en-GB"'; }
function bloginfo( $k ) { echo 'charset' === $k ? 'UTF-8' : ''; }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function sanitize_title( $v ) { return trim( preg_replace( '/[^a-z0-9\-]/', '', str_replace( ' ', '-', strtolower( trim( (string) $v ) ) ) ), '-' ); }
function sanitize_hex_color( $v ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $v ) ? $v : null; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function wp_strip_all_tags( $v ) { return strip_tags( (string) $v ); }
function wp_kses( $s, $a ) { return $s; }
function user_trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function add_query_arg( $k, $v, $u = '' ) { return $u . ( strpos( $u, '?' ) === false ? '?' : '&' ) . rawurlencode( $k ) . '=' . rawurlencode( $v ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_user_locale() { return 'en_GB'; }
function wp_timezone_string() { return 'Europe/London'; }
function get_avatar_url( $id, $a = array() ) { return ''; }
class WP_User { public $ID = 0; public $display_name = ''; public $first_name = ''; public $user_email = ''; public $roles = array(); }
function wp_get_current_user() { $u = new WP_User(); $u->ID = 7; $u->display_name = 'Sarah Hale'; $u->first_name = 'Sarah'; $u->user_email = 'sarah@example.com'; $u->roles = array( 'kzsm_store_manager' ); return $u; }
function current_user_can( $c, $o = null ) { return 'manage_options' !== $c; }
function user_can( $u, $c ) { return current_user_can( $c ); }
function is_user_logged_in() { return true; }
function get_userdata( $id ) { return wp_get_current_user(); }
function wp_roles() { $r = new stdClass(); $r->roles = array( 'kzsm_store_manager' => array( 'name' => 'Store Manager' ) ); return $r; }
function get_woocommerce_currency() { return 'GBP'; }
function get_woocommerce_currency_symbol() { return '&pound;'; }
function wc_get_price_decimals() { return 2; }
function wc_get_price_decimal_separator() { return '.'; }
function wc_get_price_thousand_separator() { return ','; }
function wp_get_attachment_image_src( $id, $s ) { return false; }
function wc_get_low_stock_amount() { return 2; }
function size_format( $b ) { return '2 MB'; }
function get_locale() { return 'en_GB'; }
function get_site_icon_url( $s = 512 ) { return ''; }
function is_email( $v ) { return (bool) filter_var( trim( (string) $v ), FILTER_VALIDATE_EMAIL ); }
function sanitize_email( $v ) { return is_email( $v ) ? trim( (string) $v ) : ''; }
function get_users( $a = array() ) { return array(); }

require KZSM_PLUGIN_DIR . 'includes/Autoloader.php';
Kanzoo\StoreManager\Autoloader::register();

class WooCommerce {}
define( 'WC_VERSION', '9.3.0' );
function WC() { return null; }

use Kanzoo\StoreManager\Plugin;

// The plugin's own list, not a copy of it. Maintaining a second list here is
// how the inventory module came to be missing from this harness entirely.
$plugin = Plugin::instance();

foreach ( Plugin::default_modules() as $kzsm_module ) {
	$plugin->modules()->register( $kzsm_module );
}

$path = $argv[1] ?? '/';

Kanzoo\StoreManager\Router::render_template(
	'app.php',
	array(
		'branding'  => $plugin->branding()->to_array(),
		'bootstrap' => $plugin->bootstrap_payload( $path ),
		'path'      => $path,
	)
);
