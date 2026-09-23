=== Kanzoo Store Manager ===
Contributors: kanzoo
Tags: woocommerce, dashboard, store management, frontend, ecommerce
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 7.4
WC requires at least: 7.1
WC tested up to: 9.3
Stable tag: 1.1.1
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

= 1.1.1 =
* The sign-in screen carries the store's logo, colours and name rather than the
  WordPress logo, and says where signing in leads when it leads to the portal.
  WordPress still does the signing in, so two-factor, single sign-on and
  security plugins are unaffected. It can be switched off in Access.
* An order can be opened by clicking its row, and every row now carries an Open
  button. The order number was already a link, but it was drawn in the colour of
  the text beside it, so nothing on the screen said an order could be opened at
  all. Order numbers and product names are now drawn as links.

= 1.1.0 =
* Descriptions are written as words rather than as markup: a formatting bar for
  bold, italic, headings, lists and links, with the code still reachable. A
  description built by a page builder, or holding a shortcode, keeps the plain
  box and says why, so that nothing rewrites work it cannot rebuild exactly.
* Customers: who has bought, how often, how much they have spent and what they
  ordered, searchable by the address they ordered with. Read-only.
* Orders are worked through as a run: Previous and Next follow whatever the list
  was showing, with a Print button that produces a packing slip.
* Stock is saved a shelf at a time instead of a line at a time.
* Products can be moved to Published, Draft, Pending review or the trash several
  at once from the list, after being told how many and to what.
* A coupon's products and categories can be chosen in the portal.
* The catalogue exports to a spreadsheet, and prices, sale prices, stock and
  status import back onto products that already exist — previewed row by row
  before anything is written, never creating or deleting.
* Advanced Custom Fields: a multi-value select is no longer flattened to a
  single value on save, fields from groups attached by category, product type,
  template or to a single product no longer go missing, and the settings screen
  lists every ACF field with whether it will appear in the portal.
* Every module is now served with the plugin version on it. Before this, only
  the entry point was, so a host with long cache headers could keep serving the
  previous portal after an update.

= 1.0.0 =
* Foundation: portal routing, authentication guard, WordPress admin
  restriction, Store Manager role, application shell and design system, live
  store dashboard, account management, REST foundation, custom field provider
  architecture, site inspection diagnostics and administrator settings.
* Products: catalogue list with search by name or SKU, filters by status, type,
  category and stock, sortable columns, pagination, and row actions to edit,
  duplicate, view or trash.
* Product editor: basic information, pricing with a scheduled sale, inventory,
  categories and tags, and publishing. Saves only the fields that were edited,
  so data the editor does not manage is never disturbed.
* Photographs and custom fields: main photo, gallery, uploads, alternative text,
  and administrator-approved extra fields including an ACF integration.
* Option sets and variations: shared and product-owned attributes, variation
  generation and editing, per-variation price, stock, photo and fields.
* Inventory: a screen built for counting, with low-stock and sold-out views,
  variation stock, and inline editing that refuses a stale figure.
* Orders: list, search and filters, order detail, notes, and the five status
  changes that are safe to make from a portal. Identical with High-Performance
  Order Storage on or off.
* Coupons: list, creation, editing, usage restrictions and limits, and removal,
  with duplicate codes refused rather than silently created.
* Reports: sales, orders, average order value and items sold over a chosen
  period, each compared with the period before, a chart of sales over time, the
  breakdown behind the sales figure, and product performance. Read from
  WooCommerce's own sales records, so the figures agree with WooCommerce's, and
  reported as incomplete while WooCommerce is still building them.
* Branding: portal and store names, a logo and a separate logo for dark mode, a
  browser tab icon, and one accent colour from which the rest is derived. The
  derivation guarantees readable text and findable controls whatever colour is
  chosen, in light mode and dark, and the settings screen reports what it
  measured.
* A support link of your own — a web address or an email — shown to the client
  in their account menu, on a page that failed to load, and on the screen
  somebody sees if they are signed in without access.
* Accessibility: every screen passes an automated WCAG 2.1 AA sweep in both
  light and dark, and is walkable by keyboard with every stop named and its
  focus visible. Both are checked on every build rather than claimed.
* Printing: an order prints as a packing slip and a report as a report, without
  the navigation, the account menu or the controls.
* Protection against the ways a save can destroy data: a product whose type
  plugin is inactive is refused rather than converted, an object changed
  elsewhere is refused rather than overwritten, and stock sold through the
  storefront cannot be overwritten by a stale figure.
