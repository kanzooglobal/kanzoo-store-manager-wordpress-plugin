<?php
/**
 * Settings sanitisation.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;

/**
 * The portal address comes from an administrator-supplied string and is then
 * compiled straight into a rewrite rule, so it must come out of here as a
 * single safe path segment or nothing at all.
 */
final class SettingsSanitizeTest extends TestCase {

	/**
	 * The route base always reduces to one clean segment.
	 *
	 * @dataProvider provide_route_bases
	 *
	 * @param string $input    Raw value.
	 * @param string $expected Sanitised value.
	 */
	public function test_sanitize_route_base( string $input, string $expected ): void {
		$this->assertSame( $expected, Settings::sanitize_route_base( $input ) );
	}

	/**
	 * Route base cases.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_route_bases(): array {
		return array(
			'plain'               => array( 'manage', 'manage' ),
			'slashes stripped'    => array( '/manage/', 'manage' ),
			'spaces to dashes'    => array( 'store manager', 'store-manager' ),
			'uppercase lowered'   => array( 'Manage', 'manage' ),
			'nested collapsed'    => array( 'shop/admin', 'shopadmin' ),
			'empty falls back'    => array( '', 'manage' ),
			'symbols stripped'    => array( '../../etc', 'etc' ),

			/*
			 * WordPress turns a full stop into a dash before stripping the
			 * rest, so the star goes and the stop becomes a separator. What
			 * matters is that nothing with meaning in a rewrite rule survives.
			 */
			'regex chars removed' => array( 'man.*age', 'man-age' ),
		);
	}

	/**
	 * Only keys that were actually submitted come back, so saving one tab of a
	 * settings form never clears the settings on another.
	 */
	public function test_sanitize_returns_only_submitted_keys(): void {
		$clean = Settings::sanitize( array( 'portal_title' => 'Shop Desk' ) );

		$this->assertSame( array( 'portal_title' => 'Shop Desk' ), $clean );
		$this->assertArrayNotHasKey( 'accent_color', $clean );
		$this->assertArrayNotHasKey( 'enabled', $clean );
	}

	/**
	 * Checkbox-style values from an HTML form and boolean values from JSON are
	 * both understood.
	 */
	public function test_boolean_values_are_normalised(): void {
		$this->assertTrue( Settings::sanitize( array( 'enabled' => '1' ) )['enabled'] );
		$this->assertTrue( Settings::sanitize( array( 'enabled' => 'true' ) )['enabled'] );
		$this->assertTrue( Settings::sanitize( array( 'enabled' => true ) )['enabled'] );
		$this->assertFalse( Settings::sanitize( array( 'enabled' => '0' ) )['enabled'] );
		$this->assertFalse( Settings::sanitize( array( 'enabled' => '' ) )['enabled'] );
		$this->assertFalse( Settings::sanitize( array( 'enabled' => false ) )['enabled'] );
	}

	/**
	 * An invalid accent colour falls back instead of writing garbage into the
	 * stylesheet.
	 */
	public function test_accent_colour_falls_back_when_invalid(): void {
		$this->assertSame( '#123abc', Settings::sanitize( array( 'accent_color' => '#123abc' ) )['accent_color'] );
		$this->assertSame( '#4338ca', Settings::sanitize( array( 'accent_color' => 'red; background:url(x)' ) )['accent_color'] );
		$this->assertSame( '#4338ca', Settings::sanitize( array( 'accent_color' => '' ) )['accent_color'] );
	}

	/**
	 * An empty portal title falls back rather than leaving the chrome blank.
	 */
	public function test_portal_title_falls_back_when_empty(): void {
		$this->assertSame( 'Store Manager', Settings::sanitize( array( 'portal_title' => '   ' ) )['portal_title'] );
	}

	/**
	 * Module switches reduce to a safe key and a boolean.
	 */
	public function test_module_switches_are_normalised(): void {
		$clean = Settings::sanitize(
			array(
				'modules' => array(
					'Products'  => '1',
					'in valid!' => '0',
					''          => '1',
				),
			)
		);

		$this->assertSame(
			array(
				'products' => true,
				'invalid'  => false,
			),
			$clean['modules']
		);
	}

	/**
	 * A logo id is always a non-negative integer.
	 */
	public function test_logo_id_is_a_positive_integer(): void {
		$this->assertSame( 42, Settings::sanitize( array( 'logo_id' => '42' ) )['logo_id'] );
		$this->assertSame( 0, Settings::sanitize( array( 'logo_id' => '-7' ) )['logo_id'] );
		$this->assertSame( 0, Settings::sanitize( array( 'logo_id' => 'abc' ) )['logo_id'] );
	}
}
