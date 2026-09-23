<?php
/**
 * Routes for one object authorise against that object.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A route with an id in its path acts on one thing, and its permission check
 * has to be about that thing. `permission_for()` asks only whether somebody
 * may do the action in general and never passes the id on, so a site that
 * restricts one product, coupon or order never gets asked. The rule is written
 * on AbstractController, and four routes had drifted from it before anything
 * checked; this test is the check.
 *
 * It reads the source rather than running it, the same way the endpoint table
 * is checked, so a new controller is covered the moment it is written.
 */
final class RouteAuthorisationTest extends TestCase {

	/**
	 * Routes allowed to authorise with `permission_for()` although they carry
	 * an id, each with the reason. Nothing belongs here unless the object
	 * check is made somewhere else, or there is no object to check.
	 *
	 * @var array<string, string>
	 */
	private const EXCEPTIONS = array(
		// The id is an analytics customer, not a WordPress object, so there is
		// no capability to ask about it; everything the route shows is already
		// visible to anybody who may read orders.
		'/customers/(?P<id>[\d]+)' => 'no WordPress object',

		// The id may be a product or a variation, and which one decides what
		// to check — the variation's parent — so update_stock() loads it and
		// asks Permissions itself.
		'/inventory/(?P<id>[\d]+)' => 'checked in the handler',

		// Changing a photo's description checks edit_post on the attachment
		// inside MediaUploader::set_alt_text(). Remove this line once the
		// route authorises against the attachment itself.
		'/media/(?P<id>[\d]+)'     => 'checked in the handler',
	);

	/**
	 * No route with an id authorises without it, except the listed ones.
	 */
	public function test_routes_with_an_id_authorise_against_that_object(): void {
		$routes = $this->routes();

		$this->assertNotEmpty( $routes, 'No routes were found in the source; the scan is broken.' );

		$offending = array();

		foreach ( $routes as $route => $block ) {
			if ( false === strpos( $route, '(?P<id>' ) || isset( self::EXCEPTIONS[ $route ] ) ) {
				continue;
			}

			if ( preg_match( '/->permission_for\(/', $block ) ) {
				$offending[] = $route;
			}
		}

		$this->assertSame(
			array(),
			$offending,
			'These routes carry an id but authorise with permission_for(), which never sees it. Use permission_for_object(), or add the route to the exceptions with the reason: ' . implode( ', ', $offending )
		);
	}

	/**
	 * Every exception is a route that exists and still needs to be one.
	 *
	 * A stale entry is a hole waiting to be used: a route that is fixed and
	 * then quietly regresses would still pass.
	 */
	public function test_every_exception_is_still_needed(): void {
		$routes = $this->routes();

		foreach ( array_keys( self::EXCEPTIONS ) as $route ) {
			$this->assertArrayHasKey( $route, $routes, "{$route} is listed as an exception but no such route is registered." );
			$this->assertMatchesRegularExpression(
				'/->permission_for\(/',
				$routes[ $route ],
				"{$route} no longer uses permission_for(); take it off the exceptions list."
			);
		}
	}

	/**
	 * The scan itself: an id route that uses permission_for() is found.
	 */
	public function test_the_scan_finds_a_route_that_ignores_its_id(): void {
		$source = <<<'PHP'
		register_rest_route(
			$this->namespace(),
			'/widgets/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_widget' ),
					'permission_callback' => $this->permission_for( 'widgets.read' ),
				),
			)
		);
PHP;

		$routes = $this->routes_in( $source );

		$this->assertArrayHasKey( '/widgets/(?P<id>[\d]+)', $routes );
		$this->assertMatchesRegularExpression( '/->permission_for\(/', $routes['/widgets/(?P<id>[\d]+)'] );
	}

	/**
	 * Every route the plugin registers, with the source of its registration.
	 *
	 * @return array<string, string>
	 */
	private function routes(): array {
		$routes = array();
		$root   = dirname( __DIR__, 2 );

		foreach ( array( 'modules', 'includes', 'integrations' ) as $directory ) {
			if ( ! is_dir( $root . '/' . $directory ) ) {
				continue;
			}

			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $directory ) );

			foreach ( $files as $file ) {
				if ( $file->isDir() || 'php' !== $file->getExtension() ) {
					continue;
				}

				$routes = array_merge( $routes, $this->routes_in( (string) file_get_contents( $file->getPathname() ) ) );
			}
		}

		return $routes;
	}

	/**
	 * The routes one file registers, each with the text of its call.
	 *
	 * The call is read to its closing bracket, stepping over quoted strings
	 * and comments, so a permission callback is only ever credited to its own
	 * route and an apostrophe in a comment cannot throw the count off.
	 *
	 * @param string $source PHP source.
	 *
	 * @return array<string, string>
	 */
	private function routes_in( string $source ): array {
		$routes = array();
		$length = strlen( $source );
		$start  = strpos( $source, 'register_rest_route(' );

		while ( false !== $start ) {
			$open  = $start + strlen( 'register_rest_route' );
			$depth = 0;
			$end   = $length;

			for ( $i = $open; $i < $length; $i++ ) {
				$char = $source[ $i ];
				$pair = substr( $source, $i, 2 );

				if ( '//' === $pair || '#' === $char ) {
					$newline = strpos( $source, "\n", $i );
					$i       = false === $newline ? $length : $newline;

					continue;
				}

				if ( '/*' === $pair ) {
					$closing = strpos( $source, '*/', $i + 2 );
					$i       = false === $closing ? $length : $closing + 1;

					continue;
				}

				if ( "'" === $char || '"' === $char ) {
					$close = $i + 1;

					while ( $close < $length && $source[ $close ] !== $char ) {
						$close += '\\' === $source[ $close ] ? 2 : 1;
					}

					$i = $close;

					continue;
				}

				if ( '(' === $char ) {
					++$depth;
				} elseif ( ')' === $char && 0 === --$depth ) {
					$end = $i;

					break;
				}
			}

			$call  = substr( $source, $open, $end - $open + 1 );
			$start = strpos( $source, 'register_rest_route(', $end + 1 );

			if ( preg_match( '/^\(\s*\$this->namespace\(\),\s*\'([^\']+)\'/', $call, $match ) ) {
				$routes[ $match[1] ] = $call;
			}
		}

		return $routes;
	}
}
