<?php
/**
 * The documented API is the actual API.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A developer integrating with this plugin reads the endpoint table in
 * `docs/DEVELOPER.md` and believes it. Documentation is the one part of a
 * codebase that can be wrong for years without anything failing, and an
 * endpoint table is the part of it most likely to be: routes are added in a
 * controller and the table is somewhere else entirely.
 *
 * So the table is checked against the source on every run. It went stale once
 * already — it described products and the account and nothing else, four phases
 * after inventory, orders and coupons had shipped.
 */
final class DocumentedApiTest extends TestCase {

	/**
	 * Every route the plugin registers appears in the endpoint table.
	 */
	public function test_every_route_is_documented(): void {
		$routes = $this->registered_routes();

		$this->assertNotEmpty( $routes, 'No routes were found in the source; the scan is broken.' );

		$documented = $this->documented_routes();
		$missing    = array_values( array_diff( $routes, $documented ) );

		$this->assertSame(
			array(),
			$missing,
			'These routes exist but the endpoint table does not mention them: ' . implode( ', ', $missing )
		);
	}

	/**
	 * The endpoint table names no route the plugin does not register.
	 *
	 * A documented endpoint that does not exist is worse than an undocumented
	 * one: it sends somebody to write code against nothing.
	 */
	public function test_no_route_is_documented_that_does_not_exist(): void {
		$invented = array_values( array_diff( $this->documented_routes(), $this->registered_routes() ) );

		$this->assertSame(
			array(),
			$invented,
			'The endpoint table names these routes, which do not exist: ' . implode( ', ', $invented )
		);
	}

	/**
	 * Every route the plugin registers, with its parameters normalised.
	 *
	 * @return array<int, string>
	 */
	private function registered_routes(): array {
		$routes = array();
		$root   = dirname( __DIR__, 2 );

		foreach ( array( 'modules', 'includes' ) as $directory ) {
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $directory ) );

			foreach ( $files as $file ) {
				if ( $file->isDir() || 'php' !== $file->getExtension() ) {
					continue;
				}

				$source = (string) file_get_contents( $file->getPathname() );

				if ( preg_match_all( '/register_rest_route\(\s*\$this->namespace\(\),\s*\n\s*\'([^\']+)\'/m', $source, $matches ) ) {
					foreach ( $matches[1] as $route ) {
						$routes[] = $this->normalise( $route );
					}
				}
			}
		}

		$routes = array_values( array_unique( $routes ) );
		sort( $routes );

		return $routes;
	}

	/**
	 * Every route named in the developer guide's endpoint table.
	 *
	 * @return array<int, string>
	 */
	private function documented_routes(): array {
		$guide = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/DEVELOPER.md' );
		$start = strpos( $guide, '### REST endpoints' );

		$this->assertNotFalse( $start, 'The developer guide has no REST endpoints section.' );

		$end   = strpos( $guide, "\n### ", (int) $start + 1 );
		$table = substr( $guide, (int) $start, false === $end ? null : $end - (int) $start );

		preg_match_all( '/`(\/[a-z0-9{}\/_-]*)`/i', $table, $matches );

		$routes = array();

		foreach ( $matches[1] as $route ) {
			/*
			 * The section also states the namespace every route hangs off, and
			 * the portal's own addresses appear near it. Neither is a route.
			 */
			if ( 0 === strpos( $route, '/manage' ) || 0 === strpos( $route, '/wp-json' ) || '/' === $route ) {
				continue;
			}

			// One cell can name two routes that share a permission.
			$routes[] = $this->normalise( $route );
		}

		$routes = array_values( array_unique( $routes ) );
		sort( $routes );

		return $routes;
	}

	/**
	 * Reduce a route to the shape both sides can be compared in.
	 *
	 * @param string $route Raw route.
	 */
	private function normalise( string $route ): string {
		return (string) preg_replace( '/\(\?P<(\w+)>[^)]*\)/', '{$1}', trim( $route ) );
	}
}
