<?php
/**
 * Client string coverage.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Strings;
use PHPUnit\Framework\TestCase;

/**
 * The portal's text is translated in PHP and handed to the browser as a map.
 * A key the interface reads but PHP never defines renders as `undefined` in
 * front of the client, which is the single easiest way for this architecture to
 * embarrass itself. This test makes that impossible to ship.
 */
final class StringCoverageTest extends TestCase {

	/**
	 * Every string the application reads is defined on the server.
	 */
	public function test_every_string_used_by_the_interface_is_defined(): void {
		$defined = array_keys( Strings::all() );
		$used    = $this->strings_used_in_javascript();

		$this->assertNotEmpty( $used, 'No strings were found in the application source; the scan is broken.' );

		$missing = array_values( array_diff( $used, $defined ) );

		$this->assertSame(
			array(),
			$missing,
			'These strings are read by the interface but not defined in Strings::all(): ' . implode( ', ', $missing )
		);
	}

	/**
	 * Every string the server defines is read by the interface.
	 *
	 * The map is serialised into every portal page load and handed to
	 * translators in the .pot, so a key no screen reads costs bytes on every
	 * request and asks a person to translate text that can never appear. Four
	 * such keys shipped before this test existed.
	 */
	public function test_every_string_defined_is_used_by_the_interface(): void {
		$defined = array_keys( Strings::all() );
		$used    = $this->strings_used_in_javascript();

		$unused = array_values( array_diff( $defined, $used ) );

		$this->assertSame(
			array(),
			$unused,
			'These strings are defined in Strings::all() but no screen reads them: ' . implode( ', ', $unused )
		);
	}

	/**
	 * Every string key is a non-empty translated string.
	 */
	public function test_strings_are_all_non_empty(): void {
		foreach ( Strings::all() as $key => $value ) {
			$this->assertIsString( $value, $key . ' must be a string.' );
			$this->assertNotSame( '', trim( $value ), $key . ' must not be empty.' );
		}
	}

	/**
	 * Scan the application source for the string keys it reads.
	 *
	 * @return array<int, string>
	 */
	private function strings_used_in_javascript(): array {
		$directory = dirname( __DIR__, 2 ) . '/assets/js';
		$iterator  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $directory ) );
		$keys      = array();

		foreach ( $iterator as $file ) {
			if ( ! $file instanceof \SplFileInfo || 'js' !== $file->getExtension() ) {
				continue;
			}

			// The admin screen is a classic script with its own localised map.
			if ( 'admin.js' === $file->getFilename() ) {
				continue;
			}

			$source = (string) file_get_contents( $file->getPathname() );

			if ( preg_match_all( '/(?:this\.)?strings\.([A-Za-z_][A-Za-z0-9_]*)/', $source, $matches ) ) {
				$keys = array_merge( $keys, $matches[1] );
			}

			// A screen may also reach a key it computes, as strings[ 'key' ].
			if ( preg_match_all( '/strings\[\s*.([A-Za-z_][A-Za-z0-9_]*).\s*\]/', $source, $matches ) ) {
				$keys = array_merge( $keys, $matches[1] );
			}
		}

		return array_values( array_unique( $keys ) );
	}
	/**
	 * No string is defined twice.
	 *
	 * PHP keeps the last of two identical array keys and says nothing, so a
	 * second definition silently replaces the first — and the screen that was
	 * relying on the original wording quietly changes. It is invisible in
	 * review, because the two lines are usually hundreds apart and each one
	 * reads perfectly well on its own. Two did exactly this while the customers
	 * screen and the coupon pickers were being added.
	 */
	public function test_no_string_is_defined_twice(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Strings.php' );

		preg_match_all( "/^\s*'([a-zA-Z][a-zA-Z0-9]*)'\s*=>/m", $source, $matches );

		$repeated = array_keys( array_filter( array_count_values( $matches[1] ), static fn ( int $times ): bool => $times > 1 ) );

		$this->assertSame(
			array(),
			$repeated,
			'These strings are defined more than once, and only the last definition is used: ' . implode( ', ', $repeated )
		);
	}
}
