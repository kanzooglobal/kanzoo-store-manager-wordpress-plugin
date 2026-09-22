<?php
/**
 * Accent colour derivation.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Branding;
use Kanzoo\StoreManager\Settings;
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
	 * Brand colours chosen to break things: the shipped default, two so pale
	 * they vanish on white, two so dark they vanish on the dark canvas, a
	 * saturated mid-tone, and the two extremes.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function brand_colours(): array {
		return array(
			'the default' => array( '#4338ca' ),
			'pale yellow' => array( '#ffd400' ),
			'mint'        => array( '#7ef2c0' ),
			'near black'  => array( '#050608' ),
			'navy'        => array( '#0b1f3a' ),
			'hot pink'    => array( '#ff2d95' ),
			'white'       => array( '#ffffff' ),
			'black'       => array( '#000000' ),
		);
	}

	/**
	 * Whatever colour a shop chooses, its links stay readable.
	 *
	 * This is the promise the accent control makes. Before it was kept, the
	 * plugin's own default measured 2.2:1 against the dark canvas, which is
	 * half of what body text needs, and a pale brand colour measured 1.4:1 in
	 * light mode: links the colour of the page they are on.
	 *
	 * @dataProvider brand_colours
	 *
	 * @param string $accent Brand colour.
	 */
	public function test_link_text_is_readable_whatever_the_brand( string $accent ): void {
		$branding = $this->branding( $accent );

		$light = $this->contrast(
			Branding::hex_to_rgb( $branding->css_variables()['--kzsm-accent-text'] ),
			Branding::hex_to_rgb( '#f1f3f6' )
		);

		$dark = $this->contrast(
			Branding::hex_to_rgb( $branding->dark_css_variables()['--kzsm-accent-text'] ),
			Branding::hex_to_rgb( '#1e242f' )
		);

		$this->assertGreaterThanOrEqual( 4.5, round( $light, 2 ), sprintf( '%s reads at %.2f:1 in light mode.', $accent, $light ) );
		$this->assertGreaterThanOrEqual( 4.5, round( $dark, 2 ), sprintf( '%s reads at %.2f:1 in dark mode.', $accent, $dark ) );
	}

	/**
	 * Whatever colour a shop chooses, its buttons have a findable edge.
	 *
	 * @dataProvider brand_colours
	 *
	 * @param string $accent Brand colour.
	 */
	public function test_a_filled_control_has_a_visible_edge( string $accent ): void {
		$branding = $this->branding( $accent );

		$light = $this->contrast(
			Branding::hex_to_rgb( $branding->css_variables()['--kzsm-accent-edge'] ),
			Branding::hex_to_rgb( '#f1f3f6' )
		);

		$dark = $this->contrast(
			Branding::hex_to_rgb( $branding->dark_css_variables()['--kzsm-accent-edge'] ),
			Branding::hex_to_rgb( '#1e242f' )
		);

		$this->assertGreaterThanOrEqual( 3.0, round( $light, 2 ), sprintf( '%s has a %.2f:1 edge in light mode.', $accent, $light ) );
		$this->assertGreaterThanOrEqual( 3.0, round( $dark, 2 ), sprintf( '%s has a %.2f:1 edge in dark mode.', $accent, $dark ) );
	}

	/**
	 * Text on an accent fill is readable whatever the fill.
	 *
	 * @dataProvider brand_colours
	 *
	 * @param string $accent Brand colour.
	 */
	public function test_text_on_a_filled_control_is_readable( string $accent ): void {
		foreach ( array( 'css_variables', 'dark_css_variables' ) as $mode ) {
			$palette = $this->branding( $accent )->{$mode}();

			$ratio = $this->contrast(
				Branding::hex_to_rgb( $palette['--kzsm-accent-contrast'] ),
				Branding::hex_to_rgb( $palette['--kzsm-accent'] )
			);

			$this->assertGreaterThanOrEqual( 4.5, round( $ratio, 2 ), sprintf( '%s reads at %.2f:1 on its own fill in %s.', $accent, $ratio, $mode ) );
		}
	}

	/**
	 * A colour that is already readable is left exactly as it was.
	 *
	 * A brand colour is somebody's decision. Adjusting one that did not need
	 * adjusting would be answering a question nobody asked.
	 */
	public function test_a_readable_colour_is_not_touched(): void {
		$rgb = Branding::hex_to_rgb( '#4338ca' );

		$this->assertSame(
			$rgb,
			Branding::adjust_for_contrast( $rgb, Branding::hex_to_rgb( '#f1f3f6' ), 4.5 )
		);

		$this->assertSame( '#4338ca', $this->branding( '#4338ca' )->css_variables()['--kzsm-accent'] );
	}

	/**
	 * The adjustment moves lightness and leaves the hue alone.
	 *
	 * A brand colour that has been hue-shifted to pass a contrast check is no
	 * longer the brand colour. A darkened teal is still recognisably teal.
	 */
	public function test_the_adjustment_keeps_the_hue(): void {
		foreach ( array( '#ffd400', '#7ef2c0', '#ff2d95' ) as $accent ) {
			$before = Branding::hex_to_rgb( $accent );
			$after  = Branding::adjust_for_contrast( $before, Branding::hex_to_rgb( '#f1f3f6' ), 4.5 );

			$this->assertEqualsWithDelta(
				Branding::rgb_to_hsl( $before )[0],
				Branding::rgb_to_hsl( $after )[0],
				0.01,
				$accent . ' changed hue while being made readable.'
			);
		}
	}

	/**
	 * Colours survive a trip through HSL and back.
	 *
	 * Black and white are in this list on purpose: PHP's division operator
	 * returns an integer when both operands are integers and the result is
	 * exact, so both arrived in the conversion as integers rather than floats
	 * and took a strict comparison down with them. Both were fatal.
	 */
	public function test_hsl_round_trip(): void {
		$colours = array(
			array( 67, 56, 202 ),
			array( 255, 212, 0 ),
			array( 126, 242, 192 ),
			array( 0, 0, 0 ),
			array( 255, 255, 255 ),
			array( 128, 128, 128 ),
			array( 255, 0, 0 ),
			array( 0, 255, 0 ),
			array( 0, 0, 255 ),
		);

		foreach ( $colours as $rgb ) {
			$this->assertSame(
				$rgb,
				Branding::hsl_to_rgb( Branding::rgb_to_hsl( $rgb ) ),
				'rgb(' . implode( ',', $rgb ) . ') did not survive the round trip.'
			);
		}
	}

	/**
	 * The contrast ratio is symmetrical and bounded, as WCAG defines it.
	 */
	public function test_contrast_ratio(): void {
		$black = array( 0, 0, 0 );
		$white = array( 255, 255, 255 );

		$this->assertEqualsWithDelta( 21.0, Branding::contrast_ratio( $black, $white ), 0.01 );
		$this->assertEqualsWithDelta( 21.0, Branding::contrast_ratio( $white, $black ), 0.01 );
		$this->assertEqualsWithDelta( 1.0, Branding::contrast_ratio( $white, $white ), 0.01 );
	}

	/**
	 * The settings screen can say whether a colour had to be adapted.
	 */
	public function test_an_adapted_colour_is_reported_as_adapted(): void {
		$this->assertFalse( $this->branding( '#4338ca' )->accent_was_adapted_for_text() );
		$this->assertTrue( $this->branding( '#ffd400' )->accent_was_adapted_for_text() );
	}

	/**
	 * A Branding service for a store that chose this colour.
	 *
	 * @param string $accent Brand colour.
	 */
	private function branding( string $accent ): Branding {
		\WC_Test_State::$options['kzsm_settings'] = array( 'accent_color' => $accent );

		Settings::flush();

		return new Branding();
	}

	/**
	 * WCAG relative luminance contrast ratio between two colours.
	 *
	 * Worked out here rather than called from the class under test, so a
	 * mistake in that calculation cannot make these tests agree with it.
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
