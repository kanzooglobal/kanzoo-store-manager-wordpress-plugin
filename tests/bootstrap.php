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

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Stub filter application: returns the value unchanged.
	 *
	 * @param string $hook  Hook name.
	 * @param mixed  $value Value.
	 *
	 * @return mixed
	 */
	function apply_filters( string $hook, $value ) { // phpcs:ignore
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
		$value = strtolower( trim( $value ) );
		$value = preg_replace( '/[^a-z0-9\s\-_]/', '', $value ) ?? '';
		$value = preg_replace( '/[\s_]+/', '-', $value ) ?? '';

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
	 * @param string $capability Capability.
	 */
	function current_user_can( string $capability ): bool {
		return in_array( $capability, $GLOBALS['kzsm_test_caps'] ?? array(), true );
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

$kzsm_composer = dirname( __DIR__ ) . '/vendor/autoload.php';

if ( is_readable( $kzsm_composer ) ) {
	require_once $kzsm_composer;
}

require_once __DIR__ . '/doubles/woocommerce.php';

require_once dirname( __DIR__ ) . '/includes/Autoloader.php';

\Kanzoo\StoreManager\Autoloader::register();
