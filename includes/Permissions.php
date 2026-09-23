<?php
/**
 * Central authorization service.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for "is this user allowed to do this".
 *
 * Every REST endpoint, media operation and destructive action resolves its
 * authorization here. Nothing in this plugin decides permission by inspecting a
 * role name, a menu item, a hidden form field or anything the browser sent.
 */
final class Permissions {

	/**
	 * Whether the current (or given) user may open the portal at all.
	 *
	 * Two independent gates must both pass:
	 *
	 * 1. the portal access capability, and
	 * 2. membership of a role the administrator put on the allow-list.
	 *
	 * Administrators bypass the second gate so a site can never lock its own
	 * owner out by misconfiguring the list.
	 *
	 * @param int|null $user_id User to test, or null for the current user.
	 */
	public static function can_access_portal( ?int $user_id = null ): bool {
		$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();

		if ( ! $user instanceof \WP_User || 0 === $user->ID ) {
			return false;
		}

		$allowed = false;

		if ( user_can( $user, Capabilities::ACCESS ) ) {
			if ( user_can( $user, 'manage_options' ) ) {
				$allowed = true;
			} else {
				$allowed_roles = (array) Settings::get( 'allowed_roles', array() );
				$allowed       = (bool) array_intersect( $allowed_roles, (array) $user->roles );
			}
		}

		/**
		 * Filters whether a user may open the management portal.
		 *
		 * @param bool     $allowed Whether access is granted.
		 * @param \WP_User $user    The user being tested.
		 */
		return (bool) apply_filters( 'kanzoo_store_manager_can_access_portal', $allowed, $user );
	}

	/**
	 * Whether the current user is a full site administrator.
	 */
	public static function is_administrator(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Authorize a named action, optionally against a specific object.
	 *
	 * Object-scoped checks use WordPress meta capabilities (`edit_post`,
	 * `delete_post`) with the object id, which is what makes an insecure direct
	 * object reference fail: a user who can edit products in general is still
	 * refused on an object another plugin has restricted.
	 *
	 * @param string   $action    Action identifier, e.g. `products.edit`.
	 * @param int|null $object_id Object the action targets, when relevant.
	 */
	public static function can( string $action, ?int $object_id = null ): bool {
		$allowed = self::resolve( $action, $object_id );

		/**
		 * Filters the result of an authorization check.
		 *
		 * @param bool     $allowed   Whether the action is permitted.
		 * @param string   $action    Action identifier.
		 * @param int|null $object_id Object the action targets.
		 */
		return (bool) apply_filters( 'kanzoo_store_manager_can', $allowed, $action, $object_id );
	}

	/**
	 * Resolve an action against WordPress and WooCommerce capabilities.
	 *
	 * @param string   $action    Action identifier.
	 * @param int|null $object_id Object the action targets.
	 */
	private static function resolve( string $action, ?int $object_id ): bool {
		if ( ! self::can_access_portal() ) {
			return false;
		}

		switch ( $action ) {
			case 'dashboard.view':
			case 'account.view':
			case 'account.edit':
				return true;

			case 'products.read':
				return current_user_can( 'edit_products' );

			case 'products.create':
				return current_user_can( 'publish_products' );

			case 'products.edit':
				return null === $object_id
					? current_user_can( 'edit_products' )
					: current_user_can( 'edit_post', $object_id );

			case 'products.delete':
				return null === $object_id
					? current_user_can( 'delete_products' )
					: current_user_can( 'delete_post', $object_id );

			case 'coupons.read':
			case 'coupons.edit':
				return null === $object_id
					? current_user_can( 'edit_shop_coupons' )
					: current_user_can( 'edit_post', $object_id );

			case 'coupons.create':
				return current_user_can( 'publish_shop_coupons' );

			case 'coupons.delete':
				return null === $object_id
					? current_user_can( 'delete_shop_coupons' )
					: current_user_can( 'delete_post', $object_id );

			/*
			 * Orders are checked with the plural, non-meta capability on purpose.
			 * With High-Performance Order Storage enabled an order is not a row
			 * in `wp_posts`, so `map_meta_cap()` on `edit_shop_order` with an id
			 * can resolve to `do_not_allow` on some WooCommerce versions. The
			 * plural capability behaves identically under both storage engines.
			 * The order routes still pass the id here, so the
			 * kanzoo_store_manager_can filter can restrict orders one by one,
			 * and the controller refuses an order that does not load, is not a
			 * shop order, or is in a status the lists never show, such as the
			 * trash or a checkout draft.
			 */
			case 'orders.read':
			case 'orders.edit':
				return current_user_can( 'edit_shop_orders' );

			/*
			 * Stock is the product capability. A separate one would let an
			 * administrator grant stock editing without product editing, and
			 * there is no such thing: changing a number on a product is
			 * editing that product.
			 */
			case 'inventory.read':
				return current_user_can( 'edit_products' );

			case 'inventory.edit':
				return null === $object_id
					? current_user_can( 'edit_products' )
					: current_user_can( 'edit_post', $object_id );

			case 'reports.view':
				return current_user_can( 'view_woocommerce_reports' );

			/*
			 * Media is the site's shared library, so the portal defers to the
			 * capability WordPress already uses for it rather than inventing
			 * one. upload_files is what grants the media library in wp-admin;
			 * somebody who does not have it there does not get it here.
			 */
			case 'media.read':
			case 'media.upload':
				return current_user_can( 'upload_files' );

			/*
			 * Changing what the library says about a file, such as a photo's
			 * description, is editing that attachment. WordPress lets whoever
			 * uploaded a file edit it with edit_posts, which the Store Manager
			 * role does not have, so it could add a photo and never describe
			 * it. Adding a file and describing it are one job, so upload_files
			 * is enough for the person's own uploads. Anybody else's still
			 * needs edit_post on it, which leaves a photo an administrator
			 * uploaded as it is.
			 */
			case 'media.edit':
				if ( null === $object_id ) {
					return current_user_can( 'upload_files' );
				}

				if ( 'attachment' !== get_post_type( $object_id ) ) {
					return false;
				}

				return current_user_can( 'edit_post', $object_id )
					|| ( current_user_can( 'upload_files' ) && (int) get_post_field( 'post_author', $object_id ) === get_current_user_id() );

			case 'settings.manage':
				return current_user_can( 'manage_options' );
		}

		return false;
	}

	/**
	 * The capability snapshot handed to the browser.
	 *
	 * This exists only so the interface can hide controls the user cannot use.
	 * It is never treated as authorization: every action re-checks on the
	 * server.
	 *
	 * @return array<string, bool>
	 */
	public static function snapshot(): array {
		$actions = array(
			'products.read',
			'products.create',
			'products.edit',
			'products.delete',
			'inventory.read',
			'inventory.edit',
			'orders.read',
			'orders.edit',
			'coupons.read',
			'coupons.create',
			'coupons.edit',
			'coupons.delete',
			'reports.view',
			'media.upload',
			'settings.manage',
		);

		$snapshot = array();

		foreach ( $actions as $action ) {
			$snapshot[ $action ] = self::can( $action );
		}

		return $snapshot;
	}
}
