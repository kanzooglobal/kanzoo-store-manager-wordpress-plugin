<?php
/**
 * The action map.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager\Tests\Unit;

use Kanzoo\StoreManager\Permissions;
use Kanzoo\StoreManager\Settings;
use PHPUnit\Framework\TestCase;
use WC_Test_State;

/**
 * Every endpoint's permission is one line in one map, which is what makes the
 * portal's authorisation reviewable: a change to that map changes what
 * somebody may do everywhere at once. These tests pin each action to the
 * capability WordPress or WooCommerce already uses for it, so that change is
 * never made by accident.
 */
final class PermissionsTest extends TestCase {

	/**
	 * Reset the fixtures.
	 */
	protected function setUp(): void {
		parent::setUp();

		WC_Test_State::reset();
		Settings::flush();

		$GLOBALS['kzsm_test_filters'] = array();
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['kzsm_test_caps'], $GLOBALS['kzsm_test_filters'] );
		Settings::flush();

		parent::tearDown();
	}

	/**
	 * Each action is granted by its capability, and refused without it.
	 *
	 * @dataProvider provide_actions
	 *
	 * @param string   $action     Action.
	 * @param int|null $object_id  Object, or null for the action in general.
	 * @param string   $capability The capability that grants it.
	 */
	public function test_each_action_asks_for_its_capability( string $action, ?int $object_id, string $capability ): void {
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', $capability );

		$this->assertTrue( Permissions::can( $action, $object_id ), "{$action} should be allowed with {$capability}." );

		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager' );

		$this->assertFalse( Permissions::can( $action, $object_id ), "{$action} should be refused without {$capability}." );
	}

	/**
	 * The action map, as `[action, object, capability]`.
	 *
	 * @return array<string, array{0: string, 1: int|null, 2: string}>
	 */
	public function provide_actions(): array {
		return array(
			'products.read'        => array( 'products.read', null, 'edit_products' ),
			'products.create'      => array( 'products.create', null, 'publish_products' ),
			'products.edit'        => array( 'products.edit', null, 'edit_products' ),
			'products.edit, one'   => array( 'products.edit', 42, 'edit_post' ),
			'products.delete'      => array( 'products.delete', null, 'delete_products' ),
			'products.delete, one' => array( 'products.delete', 42, 'delete_post' ),
			'inventory.read'       => array( 'inventory.read', null, 'edit_products' ),
			'inventory.edit'       => array( 'inventory.edit', null, 'edit_products' ),
			'inventory.edit, one'  => array( 'inventory.edit', 42, 'edit_post' ),
			'coupons.read'         => array( 'coupons.read', null, 'edit_shop_coupons' ),
			'coupons.read, one'    => array( 'coupons.read', 42, 'edit_post' ),
			'coupons.create'       => array( 'coupons.create', null, 'publish_shop_coupons' ),
			'coupons.edit'         => array( 'coupons.edit', null, 'edit_shop_coupons' ),
			'coupons.edit, one'    => array( 'coupons.edit', 42, 'edit_post' ),
			'coupons.delete'       => array( 'coupons.delete', null, 'delete_shop_coupons' ),
			'coupons.delete, one'  => array( 'coupons.delete', 42, 'delete_post' ),

			/*
			 * Orders use the plural capability even for one order, because a
			 * meta capability on an order id is unreliable on the order tables.
			 * The id still reaches the filter; see the test below.
			 */
			'orders.read'          => array( 'orders.read', null, 'edit_shop_orders' ),
			'orders.read, one'     => array( 'orders.read', 42, 'edit_shop_orders' ),
			'orders.edit'          => array( 'orders.edit', null, 'edit_shop_orders' ),
			'orders.edit, one'     => array( 'orders.edit', 42, 'edit_shop_orders' ),
			'reports.view'         => array( 'reports.view', null, 'view_woocommerce_reports' ),
			'media.read'           => array( 'media.read', null, 'upload_files' ),
			'media.upload'         => array( 'media.upload', null, 'upload_files' ),
			'media.edit'           => array( 'media.edit', null, 'upload_files' ),
			'settings.manage'      => array( 'settings.manage', null, 'manage_options' ),
		);
	}

	/**
	 * For one object, the object is checked, not the capability in general.
	 *
	 * Somebody who may edit products in general but not this one — because
	 * another plugin restricts it — is refused.
	 *
	 * @dataProvider provide_object_actions
	 *
	 * @param string $action Action.
	 * @param string $plural The general capability.
	 */
	public function test_one_object_is_not_granted_by_the_general_capability( string $action, string $plural ): void {
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', $plural );

		$this->assertTrue( Permissions::can( $action ) );
		$this->assertFalse( Permissions::can( $action, 42 ) );
	}

	/**
	 * Object-scoped actions and their general capability.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function provide_object_actions(): array {
		return array(
			'products.edit'   => array( 'products.edit', 'edit_products' ),
			'products.delete' => array( 'products.delete', 'delete_products' ),
			'inventory.edit'  => array( 'inventory.edit', 'edit_products' ),
			'coupons.edit'    => array( 'coupons.edit', 'edit_shop_coupons' ),
			'coupons.delete'  => array( 'coupons.delete', 'delete_shop_coupons' ),
		);
	}

	/**
	 * The screens everybody in the portal has need nothing more.
	 */
	public function test_the_dashboard_and_account_need_only_portal_access(): void {
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager' );

		$this->assertTrue( Permissions::can( 'dashboard.view' ) );
		$this->assertTrue( Permissions::can( 'account.view' ) );
		$this->assertTrue( Permissions::can( 'account.edit' ) );
	}

	/**
	 * Without portal access nothing is allowed, whatever else somebody holds.
	 */
	public function test_nothing_is_allowed_without_portal_access(): void {
		$GLOBALS['kzsm_test_caps'] = array( 'edit_products', 'edit_post', 'edit_shop_orders', 'edit_shop_coupons', 'view_woocommerce_reports', 'upload_files' );

		foreach ( array( 'dashboard.view', 'products.read', 'products.edit', 'orders.read', 'coupons.read', 'reports.view', 'media.upload' ) as $action ) {
			$this->assertFalse( Permissions::can( $action ), "{$action} should need portal access." );
		}
	}

	/**
	 * A role the administrator has not allowed into the portal is kept out,
	 * and an administrator never is.
	 */
	public function test_the_role_allow_list_applies_to_everyone_but_administrators(): void {
		WC_Test_State::$options['kzsm_settings'] = array( 'allowed_roles' => array( 'shop_manager' ) );
		Settings::flush();

		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_products' );

		$this->assertFalse( Permissions::can( 'products.read' ) );

		$GLOBALS['kzsm_test_caps'][] = 'manage_options';

		$this->assertTrue( Permissions::can( 'products.read' ) );
	}

	/**
	 * An action the map does not know is refused.
	 */
	public function test_an_unknown_action_is_refused(): void {
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'manage_options', 'edit_products', 'edit_post' );

		$this->assertFalse( Permissions::can( 'products.publish_everything' ) );
		$this->assertFalse( Permissions::can( '' ) );
	}

	/**
	 * The filter is told the action and the object, and has the last word.
	 */
	public function test_the_filter_sees_the_action_and_the_object(): void {
		$GLOBALS['kzsm_test_caps'] = array( 'kzsm_access_manager', 'edit_shop_orders' );

		$seen = array();

		$GLOBALS['kzsm_test_filters']['kanzoo_store_manager_can'][] = static function ( bool $allowed, string $action, ?int $object_id ) use ( &$seen ): bool {
			$seen[] = array( $allowed, $action, $object_id );

			return 7 === $object_id ? false : $allowed;
		};

		$this->assertTrue( Permissions::can( 'orders.edit', 6 ) );
		$this->assertFalse( Permissions::can( 'orders.edit', 7 ) );
		$this->assertSame(
			array(
				array( true, 'orders.edit', 6 ),
				array( true, 'orders.edit', 7 ),
			),
			$seen
		);
	}
}
