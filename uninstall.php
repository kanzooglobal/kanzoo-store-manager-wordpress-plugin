<?php
/**
 * Uninstall routine.
 *
 * Removes only what this plugin created. Every piece of ecommerce data stays:
 * products, variations, orders, customers, coupons, product images, and all
 * metadata owned by WooCommerce, by a theme or by any other plugin.
 *
 * What this file removes:
 *
 * - the plugin's own settings option,
 * - the plugin's internal bookkeeping options,
 * - the Store Manager role and the portal access capability.
 *
 * Removing the role is a deliberate choice: leaving an orphaned role behind
 * after the plugin is gone is confusing, and removing it cannot lose data,
 * because WordPress keeps every user account regardless of role. Users who had
 * only that role keep their account and lose only the portal capabilities the
 * plugin itself granted. Reinstalling recreates the role; reassigning users to
 * it is a manual step, which is documented in the administrator guide.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove plugin data for the current site.
 *
 * No return type: this file has to parse on any PHP WordPress might run it
 * under, including one older than the plugin supports, or deleting the plugin
 * there would stop with a fatal error.
 */
function kzsm_uninstall_site() {
	delete_option( 'kzsm_settings' );
	delete_option( 'kzsm_rewrite_version' );
	delete_option( 'kzsm_activated_at' );
	delete_option( 'kzsm_fields_not_loaded' );
	delete_transient( 'kzsm_activation_without_woocommerce' );
	delete_transient( 'kzsm_reports_backlog' );

	if ( ! function_exists( 'wp_roles' ) ) {
		return;
	}

	$roles = wp_roles();

	foreach ( $roles->role_objects as $role ) {
		if ( $role instanceof WP_Role && $role->has_cap( 'kzsm_access_manager' ) ) {
			$role->remove_cap( 'kzsm_access_manager' );
		}
	}

	remove_role( 'kzsm_store_manager' );
}

if ( is_multisite() ) {
	$kzsm_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( (array) $kzsm_sites as $kzsm_site_id ) {
		switch_to_blog( (int) $kzsm_site_id );
		kzsm_uninstall_site();
		restore_current_blog();
	}

	unset( $kzsm_sites, $kzsm_site_id );
} else {
	kzsm_uninstall_site();
}

// Per-user password attempt transients are short-lived and expire on their own.
