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
