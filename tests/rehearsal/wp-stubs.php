<?php
/**
 * The WordPress surface the plugin touches while starting up.
 *
 * Each stub does the least that lets the plugin proceed and records what it was
 * asked for, so the rehearsal reports the plugin's real behaviour rather than a
 * stub's.
 */

declare( strict_types = 1 );

// ---- Hooks -----------------------------------------------------------------

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $hook ][ $priority ][] = $callback;
	return true;
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_action( $hook, $callback, $priority, $args );
}

function do_action( $hook, ...$args ) {
	kzsm_fire( $hook, ...$args );
}

function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['hooks'][ $hook ] ) ) {
		return $value;
	}

	foreach ( $GLOBALS['hooks'][ $hook ] as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$value = $callback( $value, ...$args );
		}
	}

	return $value;
}

function kzsm_fire( $hook, ...$args ) {
	if ( empty( $GLOBALS['hooks'][ $hook ] ) ) {
		return;
	}

	$byPriority = $GLOBALS['hooks'][ $hook ];
	ksort( $byPriority );

	foreach ( $byPriority as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			$callback( ...$args );
		}
	}
}

function has_action( $hook, $callback = false ) { return ! empty( $GLOBALS['hooks'][ $hook ] ); }
function remove_action( $hook, $callback, $priority = 10 ) { return true; }
function did_action( $hook ) { return 1; }
function doing_action( $hook = null ) { return false; }

function register_activation_hook( $file, $callback ) { $GLOBALS['activation_hook'] = $callback; }
function register_deactivation_hook( $file, $callback ) { $GLOBALS['deactivation_hook'] = $callback; }

// ---- Plugin paths ----------------------------------------------------------

function plugin_dir_path( $file ) { return rtrim( dirname( $file ), '/' ) . '/'; }
function plugin_dir_url( $file ) { return 'https://example.test/wp-content/plugins/' . basename( dirname( $file ) ) . '/'; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }

// ---- Options ---------------------------------------------------------------

function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['options'][ $name ] = $value; return true; }
function add_option( $name, $value, $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $name, $GLOBALS['options'] ) ) { return false; }
	$GLOBALS['options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) { unset( $GLOBALS['options'][ $name ] ); return true; }
function set_transient( $name, $value, $ttl = 0 ) { $GLOBALS['options'][ '_t_' . $name ] = $value; return true; }
function get_transient( $name ) { return $GLOBALS['options'][ '_t_' . $name ] ?? false; }
function delete_transient( $name ) { unset( $GLOBALS['options'][ '_t_' . $name ] ); return true; }

// ---- Roles and capabilities -------------------------------------------------

class WP_Role {
	public $name;
	public $capabilities = array();
	public function __construct( $name, $caps = array() ) { $this->name = $name; $this->capabilities = $caps; }
	public function add_cap( $cap, $grant = true ) { $this->capabilities[ $cap ] = $grant; }
	public function remove_cap( $cap ) {
		unset( $this->capabilities[ $cap ] );
		unset( $GLOBALS['roles'][ $this->name ]['capabilities'][ $cap ] );
		$GLOBALS['stripped_from_' . $this->name ] = false;
	}
	public function has_cap( $cap ) { return ! empty( $this->capabilities[ $cap ] ); }
}

class WP_Roles {
	public $roles = array();
	public $role_objects = array();
	public function __construct() {
		foreach ( $GLOBALS['roles'] as $slug => $role ) {
			$this->roles[ $slug ] = $role;
			$this->role_objects[ $slug ] = new WP_Role( $slug, $role['capabilities'] ?? array() );
		}
	}
	public function get_role( $slug ) { return $this->role_objects[ $slug ] ?? null; }
	public function is_role( $slug ) { return isset( $this->roles[ $slug ] ); }
}

function wp_roles() { return new WP_Roles(); }
function get_role( $slug ) { return wp_roles()->get_role( $slug ); }
function add_role( $slug, $name, $caps = array() ) {
	$GLOBALS['roles'][ $slug ] = array( 'name' => $name, 'capabilities' => $caps );
	return new WP_Role( $slug, $caps );
}
function remove_role( $slug ) { unset( $GLOBALS['roles'][ $slug ] ); }
function current_user_can( $cap, ...$args ) { return true; }
function user_can( $user, $cap, ...$args ) { return true; }
function is_user_logged_in() { return false; }
function translate_user_role( $name ) { return $name; }

// ---- Rewrites and requests --------------------------------------------------

function add_rewrite_rule( $regex, $query, $after = 'bottom' ) { $GLOBALS['rewrites'][] = $regex; }
function add_rewrite_tag( $tag, $regex, $query = '' ) {}
function flush_rewrite_rules( $hard = true ) { $GLOBALS['called'][] = 'flush_rewrite_rules'; }
function is_admin() { return ! empty( $GLOBALS['is_admin'] ); }
function wp_doing_ajax() { return false; }
function wp_doing_cron() { return false; }
function is_user_admin() { return false; }
function wp_is_json_request() { return false; }

// ---- Text, escaping, i18n ---------------------------------------------------

/**
 * Record a translation call made before `init`.
 *
 * Since WordPress 6.7 a text domain loaded on demand before `init` produces a
 * "called incorrectly" notice, which is the single most common thing a plugin
 * gets wrong on its first day on a real site. Recording the caller here makes
 * it a measurement rather than a guess.
 *
 * @param string $text   Translated text.
 * @param string $domain Text domain.
 */
function kzsm_note_translation( $text, $domain ) {
	if ( 'kanzoo-store-manager' !== $domain || ! empty( $GLOBALS['init_fired'] ) ) {
		return;
	}

	$frame = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 3 )[2] ?? array();

	$GLOBALS['early_translations'][] = sprintf(
		'%s (%s:%d)',
		( $frame['class'] ?? '' ) . ( $frame['type'] ?? '' ) . ( $frame['function'] ?? '?' ),
		str_replace( dirname( __DIR__, 2 ) . '/', '', $frame['file'] ?? '?' ),
		$frame['line'] ?? 0
	);
}

function __( $text, $domain = 'default' ) { kzsm_note_translation( $text, $domain ); return $text; }
function _x( $text, $context, $domain = 'default' ) { kzsm_note_translation( $text, $domain ); return $text; }
function _n( $single, $plural, $number, $domain = 'default' ) { kzsm_note_translation( $single, $domain ); return 1 === $number ? $single : $plural; }
function esc_html__( $text, $domain = 'default' ) { kzsm_note_translation( $text, $domain ); return $text; }
function esc_attr__( $text, $domain = 'default' ) { kzsm_note_translation( $text, $domain ); return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return $url; }
function esc_url_raw( $url, $protocols = null ) { return $url; }
function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function load_plugin_textdomain( $domain, $deprecated = false, $path = '' ) { $GLOBALS['called'][] = 'load_plugin_textdomain'; return true; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9\-_]/', '', str_replace( ' ', '-', strtolower( trim( (string) $value ) ) ) ), '-' ); }
function sanitize_hex_color( $value ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $value ) ? $value : null; }
function sanitize_email( $value ) { return is_email( $value ) ? $value : ''; }
function is_email( $value ) { return (bool) filter_var( trim( (string) $value ), FILTER_VALIDATE_EMAIL ); }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function trailingslashit( $value ) { return rtrim( (string) $value, '/' ) . '/'; }
function untrailingslashit( $value ) { return rtrim( (string) $value, '/' ); }
function user_trailingslashit( $value ) { return trailingslashit( $value ); }
function number_format_i18n( $number, $decimals = 0 ) { return number_format( (float) $number, $decimals ); }

// ---- URLs and site info ------------------------------------------------------

function home_url( $path = '/' ) { return 'https://example.test/' . ltrim( (string) $path, '/' ); }
function site_url( $path = '/' ) { return home_url( $path ); }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' ); }
function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' ); }
function wp_login_url( $redirect = '' ) { return 'https://example.test/wp-login.php'; }
function wp_logout_url( $redirect = '' ) { return 'https://example.test/wp-login.php?action=logout'; }
function get_bloginfo( $key, $filter = 'raw' ) { return 'version' === $key ? '6.6' : 'Example Store'; }
function get_site_icon_url( $size = 512 ) { return ''; }
function get_locale() { return 'en_GB'; }
function get_user_locale( $user = null ) { return 'en_GB'; }
function wp_timezone_string() { return 'UTC'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function get_permalink( $id = 0 ) { return home_url( '/product/' ); }

// ---- REST --------------------------------------------------------------------

class WP_REST_Server { const READABLE = 'GET'; const EDITABLE = 'POST, PUT, PATCH'; const CREATABLE = 'POST'; const DELETABLE = 'DELETE'; }
class WP_REST_Request {}
class WP_REST_Response {}
class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '', $data = array() ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function register_rest_route( $namespace, $route, $args = array(), $override = false ) {
	$GLOBALS['called'][] = 'route:' . $namespace . $route;
	return true;
}
function register_setting( $group, $name, $args = array() ) { $GLOBALS['called'][] = 'setting:' . $name; }
function add_submenu_page( ...$args ) { $GLOBALS['called'][] = 'menu:' . ( $args[4] ?? '' ); return 'woocommerce_page_' . ( $args[4] ?? '' ); }
function wp_enqueue_media() {}
function wp_enqueue_script( ...$args ) {}
function wp_localize_script( ...$args ) {}
function wp_create_nonce( $action ) { return 'nonce'; }
function wp_next_scheduled( $hook ) { return false; }
function wp_schedule_event( ...$args ) { return true; }

// ---- Query, request and output ----------------------------------------------

function get_query_var( $name, $fallback = '' ) { return $GLOBALS['query_vars'][ $name ] ?? $fallback; }
function set_query_var( $name, $value ) { $GLOBALS['query_vars'][ $name ] = $value; }
function wp_safe_redirect( $url, $status = 302 ) { $GLOBALS['called'][] = 'redirect:' . $url; }
function wp_redirect( $url, $status = 302 ) { wp_safe_redirect( $url, $status ); }
function status_header( $code ) { $GLOBALS['called'][] = 'status:' . $code; }
function nocache_headers() {}
function wp_get_current_user() { return null; }
function get_current_user_id() { return 0; }
function get_userdata( $id ) { return false; }
function get_users( $args = array() ) { return array(); }
function wp_die( $message = '', $title = '', $args = array() ) { throw new RuntimeException( 'wp_die: ' . ( is_string( $message ) ? $message : '' ) ); }
function current_time( $type = 'timestamp', $gmt = 0 ) { return 'timestamp' === $type ? 1758585600 : '2026-09-23 00:00:00'; }
function wp_date( $format, $timestamp = null, $timezone = null ) { return gmdate( $format, $timestamp ?? 1758585600 ); }
function date_i18n( $format, $timestamp = null ) { return gmdate( $format, $timestamp ?? 1758585600 ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_json_encode( $value, $flags = 0, $depth = 512 ) { return json_encode( $value, $flags, $depth ); }
function wp_rand( $min = 0, $max = 0 ) { return $min; }
function wp_generate_password( $length = 12, $special = true, $extra = false ) { return str_repeat( 'a', $length ); }

// ---- Assets ------------------------------------------------------------------

function wp_enqueue_style( ...$args ) { $GLOBALS['called'][] = 'style:' . ( $args[0] ?? '' ); }
function wp_register_style( ...$args ) { return true; }
function wp_register_script( ...$args ) { return true; }
function wp_add_inline_style( ...$args ) { return true; }
function wp_add_inline_script( ...$args ) { return true; }
function wp_script_add_data( ...$args ) { return true; }
function wp_style_add_data( ...$args ) { return true; }
function wp_dequeue_script( $handle ) {}
function wp_dequeue_style( $handle ) {}
function wp_head() {}
function wp_footer() {}
function wp_print_scripts( $handles = false ) {}
function language_attributes( $doctype = 'html' ) { echo 'lang="en-GB"'; }
function body_class( $class = '' ) {}
function get_body_class( $class = '' ) { return array(); }
function wp_kses_post( $value ) { return $value; }
function wp_kses( $value, $allowed = array(), $protocols = array() ) { return $value; }
function selected( $a, $b = true, $echo = true ) { return $a === $b ? ' selected' : ''; }
function checked( $a, $b = true, $echo = true ) { return $a === $b ? ' checked' : ''; }
function submit_button( ...$args ) {}
function settings_fields( $group ) {}
function do_settings_sections( $page ) {}
function add_settings_section( ...$args ) {}
function add_settings_field( ...$args ) {}
function wp_nonce_field( ...$args ) { return ''; }
function wp_verify_nonce( $nonce, $action = -1 ) { return 1; }
function check_admin_referer( $action = -1, $name = '_wpnonce' ) { return 1; }

// ---- Multisite ---------------------------------------------------------------

function is_multisite() { return ! empty( $GLOBALS['multisite'] ); }
function get_sites( $args = array() ) { return $GLOBALS['sites'] ?? array( 1 ); }
function get_current_blog_id() { return $GLOBALS['current_blog'] ?? 1; }
function switch_to_blog( $id ) { $GLOBALS['current_blog'] = (int) $id; $GLOBALS['called'][] = 'switch:' . $id; return true; }
function restore_current_blog() { $GLOBALS['current_blog'] = 1; $GLOBALS['called'][] = 'restore'; return true; }
function is_main_site( $id = null ) { return 1 === ( $GLOBALS['current_blog'] ?? 1 ); }
