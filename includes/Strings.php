<?php
/**
 * Client-facing strings.
 *
 * @package Kanzoo\StoreManager
 */

declare( strict_types = 1 );

namespace Kanzoo\StoreManager;

defined( 'ABSPATH' ) || exit;

/**
 * Every string the browser renders, translated on the server.
 *
 * Keeping translation in PHP means the portal needs no JavaScript translation
 * runtime, no generated JSON language files and no build step, and it means the
 * text ships through the same `.pot` workflow as the rest of the plugin.
 *
 * The wording here is the product. It is written for a shop owner, not a
 * developer: no post types, no taxonomies, no meta, no endpoints.
 */
final class Strings {

	/**
	 * The translated string map handed to the application.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$strings = array(

			// Generic feedback.
			'genericError'                => __( 'Something went wrong. Please try again.', 'kanzoo-store-manager' ),
			'networkError'                => __( 'We could not reach your store. Please check your connection and try again.', 'kanzoo-store-manager' ),
			'somethingWentWrong'          => __( 'Something went wrong', 'kanzoo-store-manager' ),
			'couldNotLoad'                => __( 'We could not load this page', 'kanzoo-store-manager' ),
			'tryAgain'                    => __( 'Try again', 'kanzoo-store-manager' ),
			'sessionExpired'              => __( 'You have been signed out. Sign in again to carry on where you left off.', 'kanzoo-store-manager' ),
			'signInAgain'                 => __( 'Sign in again', 'kanzoo-store-manager' ),
			'loading'                     => __( 'Loading…', 'kanzoo-store-manager' ),
			'refresh'                     => __( 'Refresh', 'kanzoo-store-manager' ),
			'dismiss'                     => __( 'Dismiss', 'kanzoo-store-manager' ),
			'viewAll'                     => __( 'View all', 'kanzoo-store-manager' ),
			'saveChanges'                 => __( 'Save changes', 'kanzoo-store-manager' ),
			'cancel'                      => __( 'Cancel', 'kanzoo-store-manager' ),

			// Dashboard.
			'dashboardTitle'              => __( 'Dashboard', 'kanzoo-store-manager' ),
			'dashboardSubtitle'           => __( 'A live look at your store right now.', 'kanzoo-store-manager' ),
			/* translators: %s: the person's first name. */
			'welcomeBack'                 => __( 'Welcome back, %s', 'kanzoo-store-manager' ),
			'statProducts'                => __( 'Products', 'kanzoo-store-manager' ),
			'statProductsHint'            => __( 'Live on your store', 'kanzoo-store-manager' ),
			'statOrdersToFulfil'          => __( 'Orders to fulfil', 'kanzoo-store-manager' ),
			'statOrdersToFulfilHint'      => __( 'Processing or on hold', 'kanzoo-store-manager' ),
			'statLowStock'                => __( 'Low stock', 'kanzoo-store-manager' ),
			'statLowStockHint'            => __( 'Running down, worth reordering', 'kanzoo-store-manager' ),
			'statOutOfStock'              => __( 'Out of stock', 'kanzoo-store-manager' ),
			'statOutOfStockHint'          => __( 'Customers cannot buy these', 'kanzoo-store-manager' ),
			'quickActions'                => __( 'Quick actions', 'kanzoo-store-manager' ),
			'addProduct'                  => __( 'Add product', 'kanzoo-store-manager' ),
			'manageInventory'             => __( 'Manage inventory', 'kanzoo-store-manager' ),
			'createCoupon'                => __( 'Create coupon', 'kanzoo-store-manager' ),
			'viewOrders'                  => __( 'View orders', 'kanzoo-store-manager' ),

			// Orders on the dashboard.
			'recentOrders'                => __( 'Recent orders', 'kanzoo-store-manager' ),
			'noOrdersTitle'               => __( 'No orders yet', 'kanzoo-store-manager' ),
			'noOrdersText'                => __( 'When a customer places an order it will appear here.', 'kanzoo-store-manager' ),
			'columnOrder'                 => __( 'Order', 'kanzoo-store-manager' ),
			'columnCustomer'              => __( 'Customer', 'kanzoo-store-manager' ),
			'columnDate'                  => __( 'Date', 'kanzoo-store-manager' ),
			'columnTotal'                 => __( 'Total', 'kanzoo-store-manager' ),
			'columnStatus'                => __( 'Status', 'kanzoo-store-manager' ),

			// Inventory on the dashboard.
			'inventoryAlerts'             => __( 'Inventory alerts', 'kanzoo-store-manager' ),
			'stockHealthyTitle'           => __( 'Everything is well stocked', 'kanzoo-store-manager' ),
			'stockHealthyText'            => __( 'Nothing is running low or sold out at the moment.', 'kanzoo-store-manager' ),
			'columnProduct'               => __( 'Product', 'kanzoo-store-manager' ),
			'columnStock'                 => __( 'Stock', 'kanzoo-store-manager' ),
			'sku'                         => __( 'SKU', 'kanzoo-store-manager' ),
			'outOfStock'                  => __( 'Out of stock', 'kanzoo-store-manager' ),
			/* translators: %s: number of items remaining. */
			'unitsLeft'                   => __( '%s left', 'kanzoo-store-manager' ),

			// Account.
			'accountTitle'                => __( 'Your account', 'kanzoo-store-manager' ),
			'accountSubtitle'             => __( 'Update your name, your email address and your password.', 'kanzoo-store-manager' ),
			'yourDetails'                 => __( 'Your details', 'kanzoo-store-manager' ),
			'firstName'                   => __( 'First name', 'kanzoo-store-manager' ),
			'lastName'                    => __( 'Last name', 'kanzoo-store-manager' ),
			'displayName'                 => __( 'Display name', 'kanzoo-store-manager' ),
			'displayNameHelp'             => __( 'This is the name shown to you inside the Store Manager.', 'kanzoo-store-manager' ),
			'emailAddress'                => __( 'Email address', 'kanzoo-store-manager' ),
			'detailsSaved'                => __( 'Your details have been saved.', 'kanzoo-store-manager' ),
			'password'                    => __( 'Password', 'kanzoo-store-manager' ),
			'currentPassword'             => __( 'Current password', 'kanzoo-store-manager' ),
			'currentPasswordForEmailHelp' => __( 'For your security, confirm your password before changing your email address.', 'kanzoo-store-manager' ),
			'newPassword'                 => __( 'New password', 'kanzoo-store-manager' ),
			'newPasswordHelp'             => __( 'Use at least 12 characters. A few unrelated words makes a strong, memorable password.', 'kanzoo-store-manager' ),
			'confirmPassword'             => __( 'Confirm new password', 'kanzoo-store-manager' ),
			'changePassword'              => __( 'Change password', 'kanzoo-store-manager' ),
			'passwordsDoNotMatch'         => __( 'These two passwords do not match.', 'kanzoo-store-manager' ),
			'passwordChanged'             => __( 'Your password has been changed.', 'kanzoo-store-manager' ),

			// Not found.
			'notFoundTitle'               => __( 'Page not found', 'kanzoo-store-manager' ),
			'notFoundHeading'             => __( 'We could not find that page', 'kanzoo-store-manager' ),
			'notFoundText'                => __( 'The link may be out of date, or this section may not be switched on for your store.', 'kanzoo-store-manager' ),
			'backToDashboard'             => __( 'Back to the dashboard', 'kanzoo-store-manager' ),
		);

		/**
		 * Filters the strings handed to the portal application.
		 *
		 * @param array<string, string> $strings Translated strings, keyed by id.
		 */
		return (array) apply_filters( 'kanzoo_store_manager_strings', $strings );
	}
}
