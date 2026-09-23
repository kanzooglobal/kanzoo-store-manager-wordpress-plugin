<?php
/**
 * REST request and response doubles.
 *
 * Just enough of WP_REST_Request and WP_REST_Response for a controller to be
 * called the way WordPress calls it, so the order in which a save checks and
 * writes things can be tested end to end against the other doubles.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * A REST request.
	 */
	class WP_REST_Request { // phpcs:ignore

		/**
		 * URL and route parameters.
		 *
		 * @var array<string, mixed>
		 */
		private array $params = array();

		/**
		 * Raw body.
		 *
		 * @var string
		 */
		private string $body = '';

		/**
		 * Headers, by WordPress's canonical name: lower case, underscores.
		 *
		 * @var array<string, string>
		 */
		private array $headers = array();

		/**
		 * Constructor.
		 *
		 * @param string $method HTTP method.
		 * @param string $route  Route.
		 */
		public function __construct( $method = '', $route = '' ) {
			unset( $method, $route );
		}

		/**
		 * Set a parameter.
		 *
		 * @param string $key   Name.
		 * @param mixed  $value Value.
		 */
		public function set_param( $key, $value ): void {
			$this->params[ (string) $key ] = $value;
		}

		/**
		 * Read a parameter.
		 *
		 * @param string $key Name.
		 *
		 * @return mixed
		 */
		public function get_param( $key ) {
			return $this->params[ (string) $key ] ?? null;
		}

		/**
		 * Set a header, as WordPress fills them from the server's variables.
		 *
		 * @param string $key   Header name.
		 * @param string $value Value.
		 */
		public function set_header( $key, $value ): void {
			$this->headers[ str_replace( '-', '_', strtolower( (string) $key ) ) ] = (string) $value;
		}

		/**
		 * Read a header, or null when the request has none.
		 *
		 * @param string $key Header name.
		 *
		 * @return string|null
		 */
		public function get_header( $key ) {
			return $this->headers[ str_replace( '-', '_', strtolower( (string) $key ) ) ] ?? null;
		}

		/**
		 * Set the raw body.
		 *
		 * @param string $body Body.
		 */
		public function set_body( $body ): void {
			$this->body = (string) $body;
		}

		/**
		 * The body decoded as JSON, as WordPress does for a JSON request.
		 *
		 * @return mixed
		 */
		public function get_json_params() {
			$decoded = json_decode( $this->body, true );

			return is_array( $decoded ) ? $decoded : null;
		}

		/**
		 * Form-encoded body parameters. Never used by the JSON requests here.
		 *
		 * @return array<string, mixed>
		 */
		public function get_body_params(): array {
			return array();
		}

		/**
		 * Uploaded files, as WordPress hands $_FILES to a request.
		 *
		 * @var array<string, array<string, mixed>>
		 */
		private array $files = array();

		/**
		 * Set the uploaded files.
		 *
		 * @param array<string, array<string, mixed>> $files Files by field name.
		 */
		public function set_file_params( $files ): void {
			$this->files = (array) $files;
		}

		/**
		 * The uploaded files.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		public function get_file_params(): array {
			return $this->files;
		}
	}
}

if ( ! class_exists( 'WP_REST_Server' ) ) {
	/**
	 * The REST server's method constants.
	 */
	class WP_REST_Server { // phpcs:ignore
		public const READABLE  = 'GET';
		public const CREATABLE = 'POST';
		public const EDITABLE  = 'POST, PUT, PATCH';
		public const DELETABLE = 'DELETE';
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * Record a route, so a test can find its handlers and permission checks.
	 *
	 * @param string               $route_namespace Namespace.
	 * @param string               $route           Route pattern.
	 * @param array<string, mixed> $args            Endpoints and arguments.
	 */
	function register_rest_route( $route_namespace, $route, $args = array() ): bool {
		$GLOBALS['kzsm_test_routes'][ '/' . trim( (string) $route_namespace, '/' ) . $route ] = $args;

		return true;
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	/**
	 * Whether somebody is signed in: yes, unless a test says otherwise.
	 */
	function is_user_logged_in(): bool {
		return empty( $GLOBALS['kzsm_test_logged_out'] );
	}
}

if ( ! class_exists( 'WP_REST_Server' ) ) {
	/**
	 * The method groups routes are registered with.
	 */
	class WP_REST_Server { // phpcs:ignore
		const READABLE  = 'GET';
		const CREATABLE = 'POST';
		const EDITABLE  = 'POST, PUT, PATCH';
		const DELETABLE = 'DELETE';
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * Record a route as WordPress would register it, so a test can reach the
	 * permission callback WordPress would call.
	 *
	 * @param string               $route_namespace Namespace.
	 * @param string               $route           Route pattern.
	 * @param array<string, mixed> $args            Endpoints and shared arguments.
	 */
	function register_rest_route( $route_namespace, $route, $args = array() ): bool {
		$GLOBALS['kzsm_test_routes'][ '/' . trim( (string) $route_namespace, '/' ) . $route ] = $args;

		return true;
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * A REST response.
	 */
	class WP_REST_Response { // phpcs:ignore

		/**
		 * Payload.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * HTTP status.
		 *
		 * @var int
		 */
		private int $status;

		/**
		 * Constructor.
		 *
		 * @param mixed $data   Payload.
		 * @param int   $status HTTP status.
		 */
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = (int) $status;
		}

		/**
		 * Payload.
		 *
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}

		/**
		 * HTTP status.
		 */
		public function get_status(): int {
			return $this->status;
		}
	}
}
