<?php
/**
 * Keeping Store Managers out of wp-admin.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\AdminAccess;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Test_State;
use WP_User;

/**
 * A Store Manager who opens wp-admin, or signs in, is sent to the portal. When
 * an administrator switches the portal off, the portal answers every address
 * with "page not found", so sending anybody there leaves them with no screen
 * that works at all. These tests hold both halves.
 */
final class AdminAccessTest extends TestCase {

	/**
	 * Reset the fixtures: a Store Manager, pretty permalinks, the dashboard.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		WC_Test_State::$options['permalink_structure'] = '/%postname%/';
		Settings::flush();

		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products' );
		$GLOBALS['pagenow']        = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_caps'], $GLOBALS['pagenow'] );
		Settings::flush();

		parent::tearDown();
	}

	/**
	 * Switch the portal off, as the settings screen does.
	 */
	private function switch_portal_off(): void {
		WC_Test_State::$options[ Settings::OPTION ] = array( 'enabled' => false );
		Settings::flush();
	}

	/**
	 * Where opening wp-admin sends somebody, or an empty string for nowhere.
	 */
	private function wp_admin_sends_to(): string {
		try {
			( new AdminAccess() )->maybe_redirect();
		} catch ( \KZSM_Test_Redirect $redirect ) {
			return $redirect->getMessage();
		}

		return '';
	}

	/**
	 * A screen the person may not open is redirected too.
	 *
	 * WordPress refuses those in its menu code, before `admin_init` runs, so
	 * the redirect has to listen for the refusal as well.
	 */
	public function test_a_screen_wordpress_would_refuse_is_redirected_too(): void {
		$access = new AdminAccess();
		$access->boot();

		$registered = $GLOBALS['kzsm_test_filters']['admin_page_access_denied'] ?? array();

		unset( $GLOBALS['kzsm_test_filters'] );

		$this->assertContains( array( $access, 'maybe_redirect' ), $registered );
	}

	/**
	 * A Store Manager in wp-admin is sent to the portal.
	 */
	public function test_a_store_manager_in_wp_admin_is_sent_to_the_portal(): void {
		$this->assertSame( 'https://shop.test/manage/', $this->wp_admin_sends_to() );
	}

	/**
	 * With the portal switched off, wp-admin is left alone.
	 */
	public function test_with_the_portal_switched_off_wp_admin_is_left_alone(): void {
		$this->switch_portal_off();

		$this->assertSame( '', $this->wp_admin_sends_to() );
	}

	/**
	 * Signing in lands a Store Manager in the portal.
	 */
	public function test_signing_in_lands_a_store_manager_in_the_portal(): void {
		$this->assertSame(
			'https://shop.test/manage/',
			( new AdminAccess() )->filter_login_redirect( 'https://shop.test/wp-admin/', '', new WP_User() )
		);
	}

	/**
	 * With the portal switched off, signing in goes where WordPress would
	 * have sent them.
	 */
	public function test_with_the_portal_switched_off_signing_in_goes_where_wordpress_says(): void {
		$this->switch_portal_off();

		$this->assertSame(
			'https://shop.test/wp-admin/',
			( new AdminAccess() )->filter_login_redirect( 'https://shop.test/wp-admin/', 'https://shop.test/manage/orders/', new WP_User() )
		);
	}

	/**
	 * An administrator is never redirected, portal on or off.
	 */
	public function test_an_administrator_is_never_redirected(): void {
		$GLOBALS['kzsm_test_caps'][] = 'manage_options';

		$this->assertSame( '', $this->wp_admin_sends_to() );
	}
}
