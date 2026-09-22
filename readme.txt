=== Kanzoo Store Manager ===
Contributors: kanzoo
Tags: woocommerce, dashboard, store management, frontend, ecommerce
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
WC requires at least: 7.1
WC tested up to: 9.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A premium frontend WooCommerce management portal, so a store owner can run the shop without the WordPress admin.

== Description ==

Kanzoo Store Manager adds a private, branded management portal at an address
such as `/manage/`. A store owner signs in with their normal WordPress account
and runs the day-to-day shop there: no WordPress admin, no WooCommerce settings
screens, no technical vocabulary.

WooCommerce remains the ecommerce engine and the only source of truth. The
portal creates no product, order, inventory or coupon tables of its own, and
reads and writes everything through WooCommerce's own APIs.

Administrators keep full, unchanged access to the WordPress admin.

= Built for real sites =

* **Nothing is assumed about your product data.** The plugin inspects the live
  site and reports what it finds: custom field frameworks, field groups bound to
  products and variations, product types, taxonomies and roles.
* **Nothing becomes editable by accident.** Custom fields are shown only when an
  administrator approves them. WordPress and WooCommerce internal metadata can
  never be approved at all.
* **Nothing unmanaged is overwritten.** Saving from the portal updates only the
  values that were actually submitted, so third-party metadata is left alone.
* **High-Performance Order Storage is supported.** Orders are read and written
  through WooCommerce CRUD, so the portal behaves identically with HPOS on or
  off.

= Security =

Every endpoint authenticates the request, verifies the capability for that
specific action against that specific object, validates and sanitises its
parameters, and returns an error written for a person rather than a stack trace.
Interface permissions exist only to hide controls; they are never trusted.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin to `/wp-content/plugins/kanzoo-store-manager/` and activate
   it.
3. Go to **WooCommerce → Store Manager** to set the portal address, branding and
   who may use it.
4. Give the person who runs the shop the **Store Manager** role.
5. Send them to `/manage/`.

== Frequently Asked Questions ==

= Does the client need an administrator account? =

No, and they should not have one. The Store Manager role grants only what is
needed to run the shop: products, categories, media, orders, coupons and
read-only reports. It cannot install plugins, edit themes, manage users or
change site settings.

= What happens if I lock myself out of the WordPress admin? =

Add `define( 'KZSM_DISABLE_ADMIN_BLOCK', true );` to `wp-config.php`. That
restores admin access for everyone regardless of the saved settings.
Administrators are never redirected in the first place.

= Does this break my REST API, cron, uploads or webhooks? =

No. Only interactive admin page requests are redirected. AJAX, the REST API,
cron, WP-CLI, `admin-post.php`, media uploads and WooCommerce's own background
requests are all left alone.

= Will deactivating or deleting the plugin affect my shop? =

No. Deactivation only stops the portal. Uninstalling removes the plugin's own
settings and its role, and never touches a product, variation, order, customer,
coupon, image or any metadata owned by WooCommerce or another plugin.

== Changelog ==

= 1.0.0 =
* Products: catalogue list with search by name or SKU, filters by status, type,
  category and stock, sortable columns, pagination, and row actions to edit,
  duplicate, view or trash.
* Product editor: basic information, pricing with a scheduled sale, inventory,
  categories and tags, and publishing. Saves only the fields that were edited,
  so data the editor does not manage is never disturbed.
* Protection against the ways a product save can destroy data: a product whose
  type plugin is inactive is refused rather than converted, a product changed
  elsewhere is refused rather than overwritten, and stock sold through the
  storefront cannot be overwritten by a stale figure.
* Foundation release: portal routing, authentication guard, WordPress admin
  restriction, Store Manager role, application shell and design system, live
  store dashboard, account management, REST foundation, custom field provider
  architecture, site inspection diagnostics and administrator settings.
