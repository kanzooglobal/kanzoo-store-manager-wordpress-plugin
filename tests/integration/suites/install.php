<?php
/**
 * The plugin as installed from its zip: its role, its declarations to
 * WooCommerce, and a deactivate-and-reactivate cycle.
 *
 * @package Kanzoo\StoreManager
 */

// No strict_types: WP-CLI's eval-file runs this through eval().

require dirname( __DIR__ ) . '/harness.php';

use Automattic\WooCommerce\Internal\Features\FeaturesController;
use Kanzoo\StoreManager\Tests\Integration\Harness as H;

H::begin( 'install' );

$basename = 'kanzoo-store-manager/kanzoo-store-manager.php';
$header   = get_plugin_data( WP_PLUGIN_DIR . '/' . $basename, false, false );

H::check( is_plugin_active( $basename ), 'The plugin is active' );
H::same( KZSM_VERSION, $header['Version'], 'The version constant matches the plugin header' );

// ---- The role -----------------------------------------------------------------

$store_role = get_role( 'kzsm_store_manager' );

H::check( null !== $store_role, 'The Store Manager role exists' );

foreach ( array( 'read', 'edit_products', 'publish_products', 'edit_shop_orders', 'edit_shop_coupons', 'upload_files', 'view_woocommerce_reports', 'kzsm_access_manager' ) as $cap ) {
	H::check( $store_role && $store_role->has_cap( $cap ), "The role has {$cap}" );
}

// None of these belongs to somebody running a shop from the portal.
$never = array(
	'manage_options',
	'activate_plugins',
	'install_plugins',
	'edit_plugins',
	'update_plugins',
	'delete_plugins',
	'switch_themes',
	'edit_themes',
	'edit_theme_options',
	'list_users',
	'edit_users',
	'create_users',
	'delete_users',
	'promote_users',
	'unfiltered_html',
	'unfiltered_upload',
	'import',
	'export',
	'manage_woocommerce',
	'delete_shop_orders',
	'delete_others_shop_orders',
	'edit_posts',
	'edit_pages',
);

foreach ( $never as $cap ) {
	H::check( $store_role && ! $store_role->has_cap( $cap ), "The role does not have {$cap}" );
}

$manager = new WP_User( H::manager() );
H::check( ! user_can( $manager, 'manage_options' ), 'A store manager is not an administrator' );
H::check( user_can( get_user_by( 'login', 'admin' ), 'kzsm_access_manager' ), 'An administrator can open the portal too' );

// ---- What it tells WooCommerce ------------------------------------------------

$features = wc_get_container()->get( FeaturesController::class );

foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
	// WooCommerce before 8.3 has no cart_checkout_blocks feature to declare
	// against, and lists every plugin as "uncertain" for a feature it lacks.
	if ( ! array_key_exists( $feature, $features->get_features( true ) ) ) {
		H::skip( "WooCommerce lists the plugin as compatible with {$feature}", 'WooCommerce ' . WC()->version . ' does not have that feature' );
		continue;
	}

	$listed = $features->get_compatible_plugins_for_feature( $feature, true );

	H::check( in_array( $basename, (array) ( $listed['compatible'] ?? array() ), true ), "WooCommerce lists the plugin as compatible with {$feature}", $listed );
	H::check( ! in_array( $basename, (array) ( $listed['incompatible'] ?? array() ), true ), "WooCommerce does not list the plugin as incompatible with {$feature}" );
}

// ---- The portal's address -----------------------------------------------------

$rules = (array) get_option( 'rewrite_rules', array() );
$found = false;

foreach ( array_keys( $rules ) as $pattern ) {
	if ( 0 === strpos( (string) $pattern, 'manage' ) || 0 === strpos( (string) $pattern, '^manage' ) ) {
		$found = true;
	}
}

H::check( $found, 'The portal address is a rewrite rule' );
H::check( is_array( get_option( 'kzsm_settings' ) ), 'Settings are stored on activation' );

// ---- Deactivating and activating again ----------------------------------------

deactivate_plugins( $basename );
H::check( ! is_plugin_active( $basename ), 'The plugin deactivates' );
H::check( null !== get_role( 'kzsm_store_manager' ), 'Deactivating keeps the role, so nobody loses access by an update' );
H::check( get_post( (int) wc_get_page_id( 'shop' ) ) instanceof WP_Post, 'Deactivating leaves the store alone' );

$result = activate_plugin( $basename );
H::check( null === $result, 'The plugin activates again', is_wp_error( $result ) ? $result->get_error_message() : $result );
H::check( is_plugin_active( $basename ), 'It is active again' );

H::finish();
