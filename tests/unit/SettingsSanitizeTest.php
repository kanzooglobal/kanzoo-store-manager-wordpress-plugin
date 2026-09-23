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
	 * Clearing the portal name stores nothing, rather than a frozen English name.
	 *
	 * The name the client sees is resolved when the portal is drawn, so an empty
	 * setting means "use the default", in the reader's own language. Writing the
	 * translated default into the database instead would pin the portal to
	 * whichever language it happened to be saved in. BrandingNameTest covers the
	 * other half: that an empty setting never leaves the chrome blank.
	 */
	public function test_clearing_the_portal_title_stores_nothing(): void {
		$this->assertSame( '', Settings::sanitize( array( 'portal_title' => '   ' ) )['portal_title'] );
	}

	/**
	 * No default may be translated.
	 *
	 * `Settings::defaults()` runs before `init`, and the activation hook writes
	 * its result into the database. A translated value there produces a
	 * "called incorrectly" notice on WordPress 6.7 and newer, and freezes one
	 * language into the site's stored settings. This is asserted rather than
	 * left to review because the tempting place to put a default name is
	 * exactly the place it must not go.
	 */
	public function test_no_default_is_translated(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Settings.php' );
		$start  = strpos( $source, 'public static function defaults(): array {' );

		$this->assertNotFalse( $start, 'Settings::defaults() has moved; this check needs updating.' );

		$body = substr( $source, (int) $start, (int) strpos( $source, "\n\t}", (int) $start ) - (int) $start );

		$this->assertSame(
			0,
			preg_match( '/\b(__|_x|_n|esc_html__|esc_attr__)\s*\(/', $body ),
			'A default setting is translated. Resolve it at display time instead.'
		);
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
	 * Every image id is a non-negative integer.
	 *
	 * @dataProvider provide_image_keys
	 *
	 * @param string $key Setting key.
	 */
	public function test_image_ids_are_positive_integers( string $key ): void {
		$this->assertSame( 42, Settings::sanitize( array( $key => '42' ) )[ $key ] );
		$this->assertSame( 0, Settings::sanitize( array( $key => '-7' ) )[ $key ] );
		$this->assertSame( 0, Settings::sanitize( array( $key => 'abc' ) )[ $key ] );
	}

	/**
	 * The settings that hold an attachment id.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_image_keys(): array {
		return array(
			'logo'      => array( 'logo_id' ),
			'dark logo' => array( 'logo_dark_id' ),
			'icon'      => array( 'icon_id' ),
		);
	}

	/**
	 * The support link becomes something a link can safely carry, or nothing.
	 *
	 * This value ends up as the href of a link in the client's browser, so the
	 * schemes that can run code have to be gone before it is stored. An
	 * administrator typing either a web address or an email address is
	 * expected: both are reasonable answers to "where do they get help".
	 *
	 * @dataProvider provide_support_links
	 *
	 * @param string $input    Raw value.
	 * @param string $expected Sanitised value.
	 */
	public function test_sanitize_support_link( string $input, string $expected ): void {
		$this->assertSame( $expected, Settings::sanitize_support_link( $input ) );
	}

	/**
	 * Support link cases.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function provide_support_links(): array {
		return array(
			'an email address'         => array( 'help@agency.test', 'mailto:help@agency.test' ),
			'an explicit mailto'       => array( 'mailto:help@agency.test', 'mailto:help@agency.test' ),
			'a full address'           => array( 'https://agency.test/support', 'https://agency.test/support' ),
			'a bare domain'            => array( 'agency.test/support', 'https://agency.test/support' ),
			'surrounding space'        => array( '  https://agency.test/support  ', 'https://agency.test/support' ),
			'script'                   => array( 'javascript:alert(1)', '' ),
			'data'                     => array( 'data:text/html,<script>alert(1)</script>', '' ),
			'a protocol-relative'      => array( '//evil.test', '' ),
			'a mailto with no address' => array( 'mailto:not-an-address', '' ),
			'prose'                    => array( 'ring us on 0800 123', '' ),
			'nothing'                  => array( '', '' ),
		);
	}

	/**
	 * The link text is plain text.
	 */
	public function test_support_label_is_plain_text(): void {
		$this->assertSame(
			'Ask us',
			Settings::sanitize( array( 'support_label' => '<b>Ask us</b>' ) )['support_label']
		);
	}
}
