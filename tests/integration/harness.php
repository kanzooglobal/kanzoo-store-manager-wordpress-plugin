<?php
/**
 * Shared checks for the integration suites.
 *
 * Every suite runs inside a real WordPress through `wp eval-file`, with
 * WooCommerce and ACF loaded and the plugin installed from its release zip.
 * Nothing here is stubbed. That is the point of these suites and also their
 * limit: they are slower than the unit tests, need a site built by
 * `install.sh`, and run on whatever PHP runs WP-CLI.
 *
 * A suite prints one line per failed check and a summary line, and exits
 * non-zero when anything failed, including any PHP notice, warning or
 * deprecation, or any WordPress "called incorrectly" or deprecation notice,
 * raised from the plugin's own files while it ran.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Integration;

/**
 * Counts checks and speaks to the REST API as a given person.
 */
final class Harness {

	/**
	 * Suite name.
	 *
	 * @var string
	 */
	private static string $suite = '';

	/**
	 * Checks that passed.
	 *
	 * @var int
	 */
	private static int $passed = 0;

	/**
	 * Checks that failed, as messages.
	 *
	 * @var array<int, string>
	 */
	private static array $failures = array();

	/**
	 * Checks that could not be run here, with the reason.
	 *
	 * @var array<int, string>
	 */
	private static array $skipped = array();

	/**
	 * Start a suite.
	 *
	 * @param string $suite Name.
	 */
	public static function begin( string $suite ): void {
		self::$suite = $suite;

		// Anything the plugin itself raises is a failure, whatever the check.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( int $level, string $message, string $file = '', int $line = 0 ): bool {
				if ( self::is_plugin_file( $file ) ) {
					self::$failures[] = sprintf( 'PHP error %d from the plugin: %s at %s:%d', $level, $message, $file, $line );
				}

				return false;
			}
		);

		foreach ( array( 'doing_it_wrong_run', 'deprecated_function_run', 'deprecated_argument_run', 'deprecated_hook_run', 'deprecated_file_included' ) as $hook ) {
			add_action(
				$hook,
				static function ( ...$args ) use ( $hook ): void {
					foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
						if ( self::is_plugin_file( (string) ( $frame['file'] ?? '' ) ) ) {
							self::$failures[] = sprintf( '%s raised from the plugin: %s', $hook, (string) ( $args[0] ?? '' ) );
							return;
						}
					}
				},
				10,
				3
			);
		}
	}

	/**
	 * Whether a file belongs to the plugin under test.
	 *
	 * @param string $file Path.
	 */
	private static function is_plugin_file( string $file ): bool {
		return false !== strpos( $file, '/wp-content/plugins/kanzoo-store-manager/' );
	}

	/**
	 * Record a check.
	 *
	 * @param bool   $ok     Whether it held.
	 * @param string $label  What was checked.
	 * @param mixed  $detail What was seen, printed when it did not hold.
	 */
	public static function check( bool $ok, string $label, $detail = null ): bool {
		if ( $ok ) {
			++self::$passed;
			return true;
		}

		self::$failures[] = $label . ( null === $detail ? '' : ' — saw: ' . self::show( $detail ) );

		return false;
	}

	/**
	 * Record a check that could not be run in this environment, and why.
	 *
	 * Only for something outside the plugin that the test site cannot do,
	 * never for a check that ran and failed. The reason is printed with it.
	 *
	 * @param string $label  What would have been checked.
	 * @param string $reason Why it could not be.
	 */
	public static function skip( string $label, string $reason ): void {
		self::$skipped[] = $label . ' — ' . $reason;
	}

	/**
	 * Record a check that two values are identical.
	 *
	 * @param mixed  $expected Expected.
	 * @param mixed  $actual   Actual.
	 * @param string $label    What was checked.
	 */
	public static function same( $expected, $actual, string $label ): bool {
		return self::check( $expected === $actual, $label . ' (expected ' . self::show( $expected ) . ')', $actual );
	}

	/**
	 * A value, short enough to read in a failure line.
	 *
	 * @param mixed $value Value.
	 */
	private static function show( $value ): string {
		$text = is_string( $value ) ? $value : (string) wp_json_encode( $value );

		return strlen( $text ) > 600 ? substr( $text, 0, 600 ) . '…' : $text;
	}

	/**
	 * Call the plugin's REST API as somebody.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route under the plugin's namespace, or a full route starting `/wc/` or `/wp/`.
	 * @param int                  $user   User id, 0 for a visitor.
	 * @param array<string, mixed> $body   JSON body.
	 * @param array<string, mixed> $query  Query parameters.
	 *
	 * @return array{status: int, data: mixed, body: mixed}
	 */
	public static function rest( string $method, string $route, int $user, array $body = array(), array $query = array() ): array {
		wp_set_current_user( $user );

		$path    = 0 === strpos( $route, '/wc/' ) || 0 === strpos( $route, '/wp/' ) ? $route : '/kanzoo-store-manager/v1' . $route;
		$request = new \WP_REST_Request( $method, $path );

		if ( array() !== $query ) {
			$request->set_query_params( $query );
		}

		if ( 'GET' !== $method && array() !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}

		$response = rest_do_request( $request );
		$data     = rest_get_server()->response_to_data( $response, false );

		return array(
			'status' => $response->get_status(),
			'data'   => is_array( $data ) && array_key_exists( 'data', $data ) ? $data['data'] : $data,
			'body'   => $data,
		);
	}

	/**
	 * A user with a role, made once per site.
	 *
	 * @param string $role  Role.
	 * @param string $login Login.
	 */
	public static function user( string $role, string $login ): int {
		$existing = get_user_by( 'login', $login );

		if ( $existing ) {
			return (int) $existing->ID;
		}

		$id = wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => $login . '-password',
				'user_email' => $login . '@example.test',
				'role'       => $role,
			)
		);

		if ( is_wp_error( $id ) ) {
			self::$failures[] = 'Could not create ' . $login . ': ' . $id->get_error_message();
			return 0;
		}

		return (int) $id;
	}

	/**
	 * The store manager every suite acts as.
	 */
	public static function manager(): int {
		return self::user( 'kzsm_store_manager', 'manager' );
	}

	/**
	 * A product read fresh from the database, not from any object cache.
	 *
	 * @param int $id Product id.
	 */
	public static function fresh_product( int $id ): ?\WC_Product {
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		wc_delete_product_transients( $id );

		$product = wc_get_product( $id );

		return $product instanceof \WC_Product ? $product : null;
	}

	/**
	 * Print the result and end the process.
	 */
	public static function finish(): void {
		restore_error_handler();

		$total = self::$passed + count( self::$failures );

		foreach ( self::$failures as $failure ) {
			fwrite( STDOUT, '  FAIL ' . $failure . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}

		foreach ( self::$skipped as $skipped ) {
			fwrite( STDOUT, '  SKIP ' . $skipped . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}

		$note = array() === self::$skipped ? '' : sprintf( ', %d skipped', count( self::$skipped ) );

		fwrite( STDOUT, sprintf( "%s: %d/%d checks passed%s\n", self::$suite, self::$passed, $total, $note ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		exit( array() === self::$failures ? 0 : 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
