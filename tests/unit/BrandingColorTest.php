<?php
/**
 * Accent colour derivation.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Branding;
use PHPUnit\Framework\TestCase;

/**
 * A site owner picks one accent colour and the interface derives the rest.
 * If that derivation is wrong the portal ships unreadable text on a branded
 * button, which is the kind of defect nobody reports and everybody notices.
 */
final class BrandingColorTest extends TestCase {

	/**
	 * Six-digit, three-digit and malformed hex values all resolve.
	 */
	public function test_hex_to_rgb(): void {
		$this->assertSame( array( 67, 56, 202 ), Branding::hex_to_rgb( '#4338ca' ) );
		$this->assertSame( array( 255, 255, 255 ), Branding::hex_to_rgb( '#fff' ) );
		$this->assertSame( array( 0, 0, 0 ), Branding::hex_to_rgb( '000000' ) );
	}

	/**
	 * An unparseable colour falls back rather than producing black or a crash.
	 */
	public function test_hex_to_rgb_falls_back_on_garbage(): void {
		$this->assertSame( array( 67, 56, 202 ), Branding::hex_to_rgb( 'not-a-colour' ) );
		$this->assertSame( array( 67, 56, 202 ), Branding::hex_to_rgb( '#12345' ) );
	}

	/**
	 * Shading moves towards black or white and stays in range.
	 */
	public function test_shade(): void {
		$this->assertSame( '#000000', Branding::shade( array( 0, 0, 0 ), -0.5 ) );
		$this->assertSame( '#ffffff', Branding::shade( array( 255, 255, 255 ), 0.5 ) );
		$this->assertSame( '#808080', Branding::shade( array( 255, 255, 255 ), -0.5 ) );
	}

	/**
	 * Text on the accent colour is chosen for contrast, not by guesswork.
	 */
	public function test_readable_text_color(): void {
		$this->assertSame( '#ffffff', Branding::readable_text_color( array( 67, 56, 202 ) ), 'Dark indigo needs light text.' );
		$this->assertSame( '#0b0d12', Branding::readable_text_color( array( 255, 236, 61 ) ), 'Bright yellow needs dark text.' );
		$this->assertSame( '#ffffff', Branding::readable_text_color( array( 0, 0, 0 ) ) );
		$this->assertSame( '#0b0d12', Branding::readable_text_color( array( 255, 255, 255 ) ) );
	}

	/**
	 * Whatever the accent, the chosen text colour clears the WCAG AA threshold
	 * for large text against it.
	 */
	public function test_derived_text_always_has_usable_contrast(): void {
		$samples = array(
			array( 67, 56, 202 ),
			array( 16, 185, 129 ),
			array( 250, 204, 21 ),
			array( 239, 68, 68 ),
			array( 148, 163, 184 ),
			array( 30, 41, 59 ),
		);

		foreach ( $samples as $rgb ) {
			$text  = Branding::readable_text_color( $rgb );
			$ratio = $this->contrast( $rgb, Branding::hex_to_rgb( $text ) );

			$this->assertGreaterThanOrEqual(
				3.0,
				$ratio,
				sprintf( 'Contrast for rgb(%s) was only %.2f:1', implode( ',', $rgb ), $ratio )
			);
		}
	}

	/**
	 * WCAG relative luminance contrast ratio between two colours.
	 *
	 * @param array<int, int> $a First colour.
	 * @param array<int, int> $b Second colour.
	 */
	private function contrast( array $a, array $b ): float {
		$luminance = static function ( array $rgb ): float {
			$channels = array();

			foreach ( $rgb as $channel ) {
				$value      = $channel / 255;
				$channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
			}

			return ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
		};

		$first  = $luminance( $a );
		$second = $luminance( $b );
		$light  = max( $first, $second );
		$dark   = min( $first, $second );

		return ( $light + 0.05 ) / ( $dark + 0.05 );
	}
}
