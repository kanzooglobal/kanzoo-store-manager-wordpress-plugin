<?php
/**
 * The portal always has a name.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Branding;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;

/**
 * The stored portal name may be empty, because an empty setting means "use the
 * default" and the default is resolved in the reader's own language rather than
 * written into the database. That only works if the resolution actually happens,
 * so it is checked here: an empty setting must never reach the browser tab.
 */
final class BrandingNameTest extends TestCase {

	/**
	 * Reset the settings cache between tests.
	 */
	protected function setUp(): void {
		parent::setUp();

		\WC_Test_State::$options = array();

		Settings::flush();
	}

	/**
	 * An unset portal name still produces one.
	 */
	public function test_an_empty_setting_still_names_the_portal(): void {
		\WC_Test_State::$options['kzsm_settings'] = array( 'portal_title' => '' );

		Settings::flush();

		$this->assertSame( 'Store Manager', ( new Branding() )->portal_title() );
	}

	/**
	 * A name that is only whitespace is not a name.
	 */
	public function test_whitespace_is_not_a_name(): void {
		\WC_Test_State::$options['kzsm_settings'] = array( 'portal_title' => "  \t " );

		Settings::flush();

		$this->assertSame( 'Store Manager', ( new Branding() )->portal_title() );
	}

	/**
	 * The store's own choice wins.
	 */
	public function test_the_chosen_name_is_used(): void {
		\WC_Test_State::$options['kzsm_settings'] = array( 'portal_title' => 'Shop Desk' );

		Settings::flush();

		$this->assertSame( 'Shop Desk', ( new Branding() )->portal_title() );
	}

	/**
	 * A store that never opened the settings screen still has a named portal.
	 *
	 * This is the state a site is in immediately after activation, which is
	 * exactly when a missing name would be most visible.
	 */
	public function test_a_freshly_activated_site_has_a_named_portal(): void {
		\WC_Test_State::$options['kzsm_settings'] = Settings::defaults();

		Settings::flush();

		$this->assertSame( 'Store Manager', ( new Branding() )->portal_title() );
	}
}
