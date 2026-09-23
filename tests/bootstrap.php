<?php
/**
 * Test bootstrap.
 *
 * There is no WordPress installation available to these tests, so the small
 * number of WordPress functions the units under test call are stubbed here with
 * faithful behaviour. The tests therefore cover the plugin's own logic —
 * sanitisation, colour maths, route parsing, the field schema and the reserved
 * key guard — which is precisely the logic that has no WordPress behaviour to
 * borrow and every reason to be wrong.
 *
 * Integration behaviour against real WordPress and WooCommerce is verified on a
 * site, and the checklist for that lives in docs/TESTING.md.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'KZSM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'KZSM_PLUGIN_URL', 'https://example.test/wp-content/plugins/kanzoo-store-manager/' );
define( 'KZSM_PLUGIN_BASENAME', 'kanzoo-store-manager/kanzoo-store-manager.php' );
define( 'KZSM_VERSION', '1.0.0' );

if ( ! function_exists( '__' ) ) {
	/**
	 * Stub translation.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 */
	function __( string $text, string $domain = 'default' ): string { // phpcs:ignore
		return $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	/**
	 * Stub plural translation: English's one-or-many rule.
	 *
	 * @param string $single Singular.
	 * @param string $plural Plural.
	 * @param int    $number Count.
	 * @param string $domain Text domain.
	 */
	function _n( string $single, string $plural, int $number, string $domain = 'default' ): string { // phpcs:ignore
		return 1 === $number ? $single : $plural;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Stub filter application.
	 *
	 * Returns the value unchanged unless a test hooked something on through
	 * `$GLOBALS['kzsm_test_filters'][ $hook ]`, in which case each callback
	 * runs in turn with the extra arguments, as WordPress passes them.
	 *
	 * @param string $hook    Hook name.
	 * @param mixed  $value   Value.
	 * @param mixed  ...$args Extra arguments.
	 *
	 * @return mixed
	 */
	function apply_filters( string $hook, $value, ...$args ) { // phpcs:ignore
		foreach ( $GLOBALS['kzsm_test_filters'][ $hook ] ?? array() as $callback ) {
			$value = $callback( $value, ...$args );
		}

		return $value;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Stub text sanitisation, mirroring the parts WordPress guarantees.
	 *
	 * @param string $value Raw value.
	 */
	function sanitize_text_field( string $value ): string {
		$value = strip_tags( $value );
		$value = preg_replace( '/[\r\n\t ]+/', ' ', $value );

		return trim( (string) $value );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Stub key sanitisation.
	 *
	 * @param string $value Raw value.
	 */
	function sanitize_key( string $value ): string {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ) ?? '';
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	/**
	 * Stub slug sanitisation.
	 *
	 * @param string $value Raw value.
	 */
	function sanitize_title( string $value ): string {
		/*
		 * Mirrors sanitize_title_with_dashes: lowercase, drop anything outside
		 * [a-z0-9 _-], turn runs of whitespace into a dash, collapse dashes.
		 * Underscores survive, which matters more than it looks: WooCommerce
		 * keys a variation's attributes by sanitize_title() of the attribute
		 * name, so `pa_colour` folding to `pa-colour` would make every lookup
		 * against a stored variation miss.
		 */
		$value = strtolower( trim( $value ) );
		$value = str_replace( '.', '-', $value );
		$value = preg_replace( '/[^a-z0-9 _-]/', '', $value ) ?? '';
		$value = preg_replace( '/\s+/', '-', $value ) ?? '';

		return trim( preg_replace( '/-+/', '-', $value ) ?? '', '-' );
	}
}

if ( ! function_exists( 'sanitize_hex_color' ) ) {
	/**
	 * Stub hex colour validation.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string|null
	 */
	function sanitize_hex_color( string $value ): ?string {
		return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $value ) ? $value : null;
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * Stub slash removal.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * Stub JSON encoding, matching WordPress's signature.
	 *
	 * @param mixed $data    Value to encode.
	 * @param int   $options Encoding options.
	 * @param int   $depth   Maximum depth.
	 *
	 * @return string|false
	 */
	function wp_json_encode( $data, int $options = 0, int $depth = 512 ) {
		return json_encode( $data, $options, $depth ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Stub capability check. Tests set the allow-list explicitly.
	 *
	 * A meta capability asked about one object — `edit_post` on an
	 * attachment — follows the allow-list unless a test has decided that
	 * object, as `$GLOBALS['kzsm_test_object_caps'][ $capability ][ $id ]`.
	 * That is how a private upload of somebody else's, or a photo only its
	 * owner may edit, is modelled.
	 *
	 * Reading an attachment follows WordPress where it asks for more than
	 * the allow-list's `read_post`: a file uploaded to a post that is not
	 * public is as private as that post (see wp_test_read_post_needs()).
	 *
	 * @param string $capability Capability.
	 * @param mixed  ...$args    Object id, for a meta capability.
	 */
	function current_user_can( string $capability, ...$args ): bool {
		$object = isset( $args[0] ) ? (int) $args[0] : 0;

		if ( $object > 0 && isset( $GLOBALS['kzsm_test_object_caps'][ $capability ][ $object ] ) ) {
			return (bool) $GLOBALS['kzsm_test_object_caps'][ $capability ][ $object ];
		}

		$needs = 'read_post' === $capability && $object > 0 && function_exists( 'wp_test_read_post_needs' )
			? wp_test_read_post_needs( $object )
			: null;

		if ( null !== $needs ) {
			return in_array( $needs, $GLOBALS['kzsm_test_caps'] ?? array(), true );
		}

		return in_array( $capability, $GLOBALS['kzsm_test_caps'] ?? array(), true );
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	/**
	 * Stub sign-in state. Signed in unless a test says otherwise.
	 */
	function is_user_logged_in(): bool {
		return (bool) ( $GLOBALS['kzsm_test_logged_in'] ?? true );
	}
}

if ( ! function_exists( 'home_url' ) ) {
	/**
	 * Stub site address.
	 *
	 * @param string $path Path on the site.
	 */
	function home_url( string $path = '' ): string {
		return 'https://shop.test/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	/**
	 * Exactly one trailing slash.
	 *
	 * @param string $value Value.
	 */
	function trailingslashit( string $value ): string {
		return rtrim( $value, '/\\' ) . '/';
	}
}

if ( ! function_exists( 'user_trailingslashit' ) ) {
	/**
	 * A trailing slash, as a permalink structure ending in one gives.
	 *
	 * @param string $value Value.
	 */
	function user_trailingslashit( string $value ): string {
		return trailingslashit( $value );
	}
}

if ( ! function_exists( 'wp_doing_ajax' ) ) {
	/**
	 * Stub AJAX state. Tests set it through the global below.
	 */
	function wp_doing_ajax(): bool {
		return (bool) ( $GLOBALS['kzsm_test_doing_ajax'] ?? false );
	}
}

if ( ! function_exists( 'wp_doing_cron' ) ) {
	/**
	 * Stub cron state.
	 */
	function wp_doing_cron(): bool {
		return false;
	}
}

if ( ! function_exists( 'nocache_headers' ) ) {
	/**
	 * Stub cache headers. Nothing to send outside a request.
	 */
	function nocache_headers(): void {}
}

if ( ! class_exists( 'KZSM_Test_Redirect' ) ) {
	/**
	 * Thrown by the redirect stub, so a test sees where a redirect went and
	 * the `exit` after it is never reached.
	 */
	final class KZSM_Test_Redirect extends RuntimeException {} // phpcs:ignore
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	/**
	 * Stub redirect: stops the code under test and reports the address.
	 *
	 * @param string $location Address.
	 *
	 * @throws KZSM_Test_Redirect Always.
	 */
	function wp_safe_redirect( string $location ): void {
		throw new KZSM_Test_Redirect( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	/**
	 * Strip tags and control characters, keeping line breaks.
	 *
	 * @param string $value Raw value.
	 */
	function sanitize_textarea_field( string $value ): string {
		return trim( wp_strip_all_tags( $value ) );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * Remove markup.
	 *
	 * @param string $value Raw value.
	 */
	function wp_strip_all_tags( string $value ): string {
		return strip_tags( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	/**
	 * Keep only what looks like an email address.
	 *
	 * @param string $value Raw value.
	 */
	function sanitize_email( string $value ): string {
		$value = trim( $value );

		return is_email( $value ) ? $value : '';
	}
}

if ( ! function_exists( 'is_email' ) ) {
	/**
	 * Whether a string is an email address.
	 *
	 * @param string $value Raw value.
	 */
	function is_email( string $value ): bool {
		return (bool) filter_var( trim( $value ), FILTER_VALIDATE_EMAIL );
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Stub URL parsing.
	 *
	 * @param string $url       URL.
	 * @param int    $component Component to return.
	 *
	 * @return mixed
	 */
	function wp_parse_url( string $url, int $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * Keep only an address using one of the allowed schemes.
	 *
	 * @param string             $value     Raw value.
	 * @param array<int, string> $protocols Allowed schemes.
	 */
	function esc_url_raw( string $value, array $protocols = array( 'http', 'https' ) ): string {
		$value  = trim( $value );
		$scheme = strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) );

		if ( '' === $scheme || ! in_array( $scheme, $protocols, true ) ) {
			return '';
		}

		return filter_var( $value, FILTER_VALIDATE_URL ) ? $value : '';
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * A non-negative whole number, as WordPress makes one.
	 *
	 * @param mixed $value Raw value.
	 */
	function absint( $value ): int {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'number_format_i18n' ) ) {
	/**
	 * Format a number for display.
	 *
	 * @param float $number   Number.
	 * @param int   $decimals Decimal places.
	 */
	function number_format_i18n( float $number, int $decimals = 0 ): string {
		return number_format( $number, $decimals );
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal stand-in for WordPress's error object.
	 */
	class WP_Error { // phpcs:ignore

		/**
		 * Error code.
		 *
		 * @var string
		 */
		public string $code;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		public string $message;

		/**
		 * Error data.
		 *
		 * @var array<string, mixed>
		 */
		public array $error_data;

		/**
		 * Constructor.
		 *
		 * @param string               $code    Error code.
		 * @param string               $message Error message.
		 * @param array<string, mixed> $data    Error data.
		 */
		public function __construct( string $code = '', string $message = '', array $data = array() ) {
			$this->code       = $code;
			$this->message    = $message;
			$this->error_data = $data;
		}

		/**
		 * The error code.
		 */
		public function get_error_code(): string {
			return $this->code;
		}

		/**
		 * The error message.
		 */
		public function get_error_message(): string {
			return $this->message;
		}

		/**
		 * The error data.
		 *
		 * @return array<string, mixed>
		 */
		public function get_error_data() {
			return $this->error_data;
		}
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * Escape for an HTML attribute.
	 *
	 * @param mixed $text Text.
	 */
	function esc_attr( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * Escape for HTML text.
	 *
	 * @param mixed $text Text.
	 */
	function esc_html( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_textarea' ) ) {
	/**
	 * Escape for the inside of a textarea.
	 *
	 * @param mixed $text Text.
	 */
	function esc_textarea( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	/**
	 * Translate and escape for an attribute.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 */
	function esc_attr__( string $text, string $domain = 'default' ): string {
		return esc_attr( __( $text, $domain ) ); // phpcs:ignore WordPress.WP.I18n
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * Translate and escape for HTML text.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 */
	function esc_html__( string $text, string $domain = 'default' ): string {
		return esc_html( __( $text, $domain ) ); // phpcs:ignore WordPress.WP.I18n
	}
}

if ( ! function_exists( 'selected' ) ) {
	/**
	 * The selected attribute when two values match, as WordPress compares them.
	 *
	 * @param mixed $selected One value.
	 * @param mixed $current  The other.
	 * @param bool  $display  Whether to print it.
	 */
	function selected( $selected, $current = true, bool $display = true ): string {
		$result = (string) $selected === (string) $current ? " selected='selected'" : '';

		if ( $display ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return $result;
	}
}

if ( ! function_exists( 'checked' ) ) {
	/**
	 * The checked attribute when two values match, as WordPress compares them.
	 *
	 * @param mixed $checked One value.
	 * @param mixed $current The other.
	 * @param bool  $display Whether to print it.
	 */
	function checked( $checked, $current = true, bool $display = true ): string {
		$result = (string) $checked === (string) $current ? " checked='checked'" : '';

		if ( $display ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return $result;
	}
}

if ( ! function_exists( 'wp_timezone' ) ) {
	/**
	 * Stub for the store's timezone.
	 *
	 * The reporting code asks WordPress what a day means to this shop, and a
	 * shop east or west of UTC is exactly where that code is most likely to be
	 * wrong. The tests move the store around by setting the global below.
	 */
	function wp_timezone(): \DateTimeZone {
		return new \DateTimeZone( $GLOBALS['kzsm_test_timezone'] ?? 'UTC' );
	}
}

$kzsm_composer = dirname( __DIR__ ) . '/vendor/autoload.php';

if ( is_readable( $kzsm_composer ) ) {
	require_once $kzsm_composer;
}

require_once __DIR__ . '/doubles/woocommerce.php';
require_once __DIR__ . '/doubles/database.php';
require_once __DIR__ . '/doubles/woocommerce-utilities.php';
require_once __DIR__ . '/doubles/acf.php';
require_once __DIR__ . '/doubles/rest.php';
require_once __DIR__ . '/doubles/wc-reports.php';
require_once __DIR__ . '/doubles/wc-import.php';
require_once __DIR__ . '/doubles/media.php';

require_once dirname( __DIR__ ) . '/includes/Autoloader.php';

\Kanzoo\StoreManager\Autoloader::register();
