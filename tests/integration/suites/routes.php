<?php
/**
 * Every route the plugin registers, asked by everybody who should be refused.
 *
 * The list comes from WordPress's own REST server, not from a copy kept here,
 * so a route added later is covered without anyone remembering to add it.
 * Writes a table of what each route answered to wp-content/route-audit.md.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Kanzoo\StoreManager\Tests\Integration\Harness as H;

H::begin( 'routes' );

$people  = array(
	'visitor'    => 0,
	'subscriber' => H::user( 'subscriber', 'route-subscriber' ),
	'customer'   => H::user( 'customer', 'route-customer' ),
	'author'     => H::user( 'author', 'route-author' ),
);
$manager = H::manager();

$routes            = array();
$handlers_by_route = array();

foreach ( rest_get_server()->get_routes( 'kanzoo-store-manager/v1' ) as $pattern => $handlers ) {
	if ( '/kanzoo-store-manager/v1' === $pattern ) {
		continue;
	}

	foreach ( $handlers as $handler ) {
		foreach ( array_keys( (array) $handler['methods'] ) as $method ) {
			$routes[]                                 = array( $pattern, $method );
			$handlers_by_route[ $pattern ][ $method ] = (array) ( $handler['args'] ?? array() );
		}
	}
}

H::check( count( $routes ) >= 40, 'Every route is found', count( $routes ) );

$table = array( '| Method | Route | Visitor | Subscriber | Customer | Author | Store manager |', '| --- | --- | --- | --- | --- | --- | --- |' );

foreach ( $routes as list( $pattern, $method ) ) {
	$route_path = preg_replace( '/\(\?P<[a-z_]+>[^)]+\)/', '999999', $pattern );
	$route_path = substr( (string) $route_path, strlen( '/kanzoo-store-manager/v1' ) );
	$row        = array( $method, '`' . $pattern . '`' );

	// WordPress checks a route's declared arguments before its permission
	// callback, so a body missing a required one is answered 400 by WordPress
	// without reaching the plugin. Send every required argument, so the
	// answer is the permission check's.
	$body = array( 'name' => 'x' );

	foreach ( $handlers_by_route[ $pattern ][ $method ] ?? array() as $arg => $spec ) {
		if ( ! empty( $spec['required'] ) && 'id' !== $arg && 'variation' !== $arg ) {
			$body[ $arg ] = 'integer' === ( $spec['type'] ?? '' ) ? 1 : 'Probe-Value-123!';
		}
	}

	foreach ( $people as $who => $person ) {
		$answer = H::rest( $method, $route_path, $person, $body )['status'];
		$row[]  = (string) $answer;

		H::check( in_array( $answer, array( 401, 403 ), true ), "{$method} {$pattern} refuses a {$who}", $answer );
	}

	// The store manager may or may not be allowed a given call on a record that
	// does not exist, but must never be answered with a server error.
	$answer = 'GET' === $method ? H::rest( $method, $route_path, $manager )['status'] : 0;
	$row[]  = 0 === $answer ? '—' : (string) $answer;

	if ( 'GET' === $method ) {
		H::check( $answer < 500, "GET {$pattern} does not fail for a store manager", $answer );
	}

	$table[] = '| ' . implode( ' | ', $row ) . ' |';
}

file_put_contents( WP_CONTENT_DIR . '/route-audit.md', implode( "\n", $table ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

H::finish();
