<?php
/**
 * Store Manager role and capabilities.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Defines the least-privilege role the client uses to run the store.
 *
 * The role deliberately excludes `manage_options`, `manage_woocommerce`,
 * `edit_users`, `promote_users`, `unfiltered_html`, `install_plugins`,
 * `edit_plugins`, `edit_themes` and `update_core`. A store manager can run the
 * store; they cannot change the site.
 */
final class Capabilities {

	/**
	 * Role slug created by the plugin.
	 */
	public const ROLE = 'kzsm_store_manager';

	/**
	 * Capability that gates access to the portal itself.
	 *
	 * Access is gated on a capability rather than a role name so a site can
	 * grant portal access to `shop_manager` or to a bespoke role without
	 * touching plugin code.
	 */
	public const ACCESS = 'kzsm_access_manager';

	/**
	 * Capabilities granted to the Store Manager role.
	 *
	 * @return array<string, bool>
	 */
	public static function role_capabilities(): array {
		$caps = array(
			// The bare minimum to be a logged-in user with a profile.
			'read'                          => true,

			// Media, needed for product imagery. Upload only; no unfiltered HTML.
			'upload_files'                  => true,

			// Read-only access to WooCommerce reporting data.
			'view_woocommerce_reports'      => true,

			// Products.
			'edit_products'                 => true,
			'edit_others_products'          => true,
			'edit_private_products'         => true,
			'edit_published_products'       => true,
			'publish_products'              => true,
			'read_private_products'         => true,
			'delete_products'               => true,
			'delete_private_products'       => true,
			'delete_published_products'     => true,
			'delete_others_products'        => true,

			// Product categories, tags and attribute terms.
			'assign_product_terms'          => true,
			'edit_product_terms'            => true,
			'manage_product_terms'          => true,

			// Orders. Intentionally no delete capabilities: financial records are
			// not the client's to destroy from the portal.
			'edit_shop_orders'              => true,
			'edit_others_shop_orders'       => true,
			'edit_private_shop_orders'      => true,
			'edit_published_shop_orders'    => true,
			'read_private_shop_orders'      => true,
			'publish_shop_orders'           => true,

			// Coupons.
			'edit_shop_coupons'             => true,
			'edit_others_shop_coupons'      => true,
			'edit_private_shop_coupons'     => true,
			'edit_published_shop_coupons'   => true,
			'publish_shop_coupons'          => true,
			'read_private_shop_coupons'     => true,
			'delete_shop_coupons'           => true,
			'delete_private_shop_coupons'   => true,
			'delete_published_shop_coupons' => true,
			'delete_others_shop_coupons'    => true,

			// Portal access.
			self::ACCESS                    => true,
		);

		/**
		 * Filters the capabilities granted to the Store Manager role.
		 *
		 * Applied when the role is created or repaired, so changes take effect
		 * on the next plugin activation or on the next `install()` call.
		 *
		 * @param array<string, bool> $caps Capability map.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_role_capabilities', $caps );
	}

	/**
	 * Create or repair the Store Manager role, and grant portal access to admins.
	 *
	 * Safe to call repeatedly. Existing custom capabilities added to the role by
	 * a site owner are preserved: this only ever adds.
	 */
	public static function install(): void {
		$capabilities = self::role_capabilities();
		$role         = get_role( self::ROLE );

		if ( null === $role ) {
			add_role(
				self::ROLE,
				__( 'Store Manager', 'kanzoo-store-manager' ),
				$capabilities
			);

			$role = get_role( self::ROLE );
		}

		if ( null === $role ) {
			return;
		}

		foreach ( $capabilities as $cap => $granted ) {
			if ( $granted && ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}

		self::grant_access_to_administrators();
	}

	/**
	 * Make sure administrators can always reach the portal.
	 */
	public static function grant_access_to_administrators(): void {
		$administrator = get_role( 'administrator' );

		if ( $administrator instanceof \WP_Role && ! $administrator->has_cap( self::ACCESS ) ) {
			$administrator->add_cap( self::ACCESS );
		}
	}

	/**
	 * Remove the role and the access capability.
	 *
	 * Only ever called from uninstall, never from deactivation: removing a role
	 * on deactivation would strip capabilities from real user accounts.
	 */
	public static function remove(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			if ( $role instanceof \WP_Role && $role->has_cap( self::ACCESS ) ) {
				$role->remove_cap( self::ACCESS );
			}
		}

		remove_role( self::ROLE );
	}
}
