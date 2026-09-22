<?php
/**
 * Portal path parsing.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Router;
use PHPUnit\Framework\TestCase;

/**
 * The router turns whatever arrives in the URL into a path the application can
 * trust. Anything it lets through reaches route resolution, so the edge cases
 * matter more than the happy path.
 */
final class RouterPathTest extends TestCase {

	/**
	 * Paths are normalised to a bare, slash-free form.
	 *
	 * @dataProvider provide_paths
	 *
	 * @param string $input    Raw path.
	 * @param string $expected Normalised path.
	 */
	public function test_normalize_path( string $input, string $expected ): void {
		$this->assertSame( $expected, Router::normalize_path( $input ) );
	}

	/**
	 * Path cases.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_paths(): array {
		return array(
			'root'                 => array( '/', '' ),
			'empty'                => array( '', '' ),
			'leading slash'        => array( '/products', 'products' ),
			'trailing slash'       => array( 'products/', 'products' ),
			'both slashes'         => array( '/products/', 'products' ),
			'nested'               => array( '/products/42/edit/', 'products/42/edit' ),
			'query string trimmed' => array( 'products?page=2', 'products' ),
			'slashed input'        => array( '\\/products\\/', 'products' ),
		);
	}

	/**
	 * The first segment decides whether a route is known, so it must be a safe
	 * key and never carry anything from the URL through unchanged.
	 *
	 * @dataProvider provide_segments
	 *
	 * @param string $input    Raw path.
	 * @param string $expected First segment.
	 */
	public function test_first_segment( string $input, string $expected ): void {
		$this->assertSame( $expected, Router::first_segment( $input ) );
	}

	/**
	 * Segment cases.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_segments(): array {
		return array(
			'root'           => array( '/', '' ),
			'single'         => array( '/orders/', 'orders' ),
			'nested'         => array( '/orders/1042', 'orders' ),
			'uppercase'      => array( '/Orders', 'orders' ),
			'script attempt' => array( '/<script>alert(1)</script>', 'scriptalert1' ),
			'traversal'      => array( '/../../wp-config.php', '' ),
		);
	}
}
