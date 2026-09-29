=== Kanzoo Store Manager ===
Contributors: kanzoo
Tags: woocommerce, dashboard, store management, frontend, ecommerce
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 7.1
WC tested up to: 11.1
Stable tag: 1.3.0-rc.3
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
2. Go to **Plugins → Add New Plugin → Upload Plugin**, select
   `kanzoo-store-manager-x.x.x.zip`, choose **Install Now**, then **Activate**.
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

= 1.3.0-rc.3 =
A release candidate for staging review, not for live stores yet.

Added
* The Extra fields page says where each ACF field group applies, in ACF's
  own words, such as "Post Type is Product and Post Taxonomy is Category
  Clothing", so a field is looked for on the right products.
* When a group can never appear in the portal, whatever the product, the
  page says so and names the rule to change in ACF: for example a group
  limited to the front end, or to a page template, which products do not
  have. The group's fields can still be switched on; the page only warns.
* A field check on the Diagnostics tab. Enter a product or variation number
  to see each ACF field meant for it and, for any the portal does not show,
  the first reason why: its kind, its name, its group's rule, not switched
  on, another field with the same name, or its conditions. It runs the way
  the portal does, outside wp-admin, so no WP-CLI is needed. It is for
  administrators only, says whether a field holds anything but never what,
  and changes nothing.

= 1.3.0-rc.2 =
A release candidate for staging review, not for live stores yet.

Fixed
* An approved custom field could be missing from the product editor while
  WordPress's own product screen showed it. The Extra fields page runs
  inside wp-admin and the portal does not, and four kinds of field were
  offered for approval there and then never reached the portal:
  * A field group limited to the back end with ACF's "Current User is
    Viewing back end" rule. The portal is where the store is run from, so
    it now counts as the back end, and these fields appear.
  * A field group the theme or a plugin registers only inside wp-admin.
    The portal cannot load such a group, so the Extra fields page now says
    so beside each approved field of it, and what the site's developer has
    to change.
  * A field whose name starts with an underscore or is one WordPress keeps
    for itself. The portal leaves such names alone, so the Extra fields page
    no longer offers them for approval and says why.
  * Two approved fields with the same name, of which the portal can only
    show one. The Extra fields page now names the field each one shares its
    name with.
* Nothing about which fields need approval changed: each still has to be
  approved on the Extra fields page first, password fields are still never
  shown, and no stored value is changed by any of this.

Interface
* The 1.3 redesign of every portal screen, as in 1.3.0-rc.1: page headers
  that carry each screen's title, status and buttons; lists that share one
  filter bar and turn into cards on phones; a product's details, option sets
  and variations joined by tabs, with each variation a row that opens to its
  own form; inventory as one list grouped by product; an order laid out as
  items and notes beside status, customer, payment and addresses; coupons
  with a Generate button and their rarer restrictions behind "More
  restrictions"; and a save bar that always says where things stand.

Testing
* The real-store suites now set up ACF groups the ways a live store does:
  limited to the back end or the front end, registered only inside
  wp-admin, with a name the portal refuses and with a name another group
  uses, and check each in the portal, on the Extra fields page and in a
  real browser.

= 1.2.2 =
Compatibility
* WordPress will not activate the plugin on PHP older than 7.4, but a site
  that already has it active can later be moved to an older PHP. There, the
  plugin's own files could not even be read, and loading it stopped with a
  fatal error before its version check could run: the check itself lived in
  one of those files. WordPress then showed its "critical error" page until
  its recovery mode paused the plugin. The main file now checks the PHP
  version before it loads anything else. On an older PHP the plugin shows an
  administrator a notice naming the PHP it needs and the PHP the site has,
  and does nothing else. Checked on PHP 5.6, 7.0, 7.1, 7.2 and 7.3.
* Deleting the plugin on PHP 7.0 or older stopped with a fatal error in its
  uninstall routine. It now runs on any PHP.

Documentation
* The administrator guide and this readme install the plugin from its release
  zip through Plugins, Add New Plugin, Upload Plugin. Building the zip from
  the source is described only in the developer guide.

Testing
* The real-store suites now cover every ACF kind the portal edits, read-only
  and unsupported fields, the whole database record of a product and a
  variation before and after an edit, a product in three sizes, ids of the
  wrong kind sent to every route as a store manager and as an administrator,
  crafted profile and coupon bodies, every storefront page, twelve wp-admin
  screens for an administrator, stored markup opened in the editor, the
  portal on phones, accessibility on a real store, and a shopper checking out
  through the Cart and Checkout blocks with a coupon made in the portal.
* CI runs them on WordPress 7.1.2 with WooCommerce 11.1.2 on PHP 7.4, 8.0,
  8.1, 8.2, 8.3 and 8.4, and on the oldest versions the plugin supports,
  WordPress 6.0.16 with WooCommerce 7.1.1, on PHP 7.4.

= 1.2.1 =
Compatibility
* Tested on real WordPress, WooCommerce and Advanced Custom Fields, with the
  plugin installed from its release zip, on PHP 8.4: WordPress 7.1.2 with
  WooCommerce 11.1.2 and 10.9.4, WordPress 6.6.2 with WooCommerce 9.3.3, and
  WordPress 6.0.16 with WooCommerce 7.1.1, with orders in WooCommerce's own
  tables (HPOS) and in posts. The one exception is WooCommerce 7.1 with HPOS,
  which was still experimental in 7.1 and could not be switched on in the test
  environment, so it was not tested. "Tested up to" is now WordPress 7.1 and
  WooCommerce 11.1 on that basis. See the administrator guide for exactly
  what was and was not tested.
* From WooCommerce 10.4 a store can add new orders to its reports on a
  schedule, and new stores on recent versions do, every twelve hours. The
  Reports screen now says how many orders are not in the figures yet and how
  often WooCommerce adds them, instead of calling it a backlog an
  administrator needs to start. The schedule is read the way each version of
  WooCommerce from 10.4 to 11 records it.
* The plugin no longer needs PHP's ctype extension, which a host can leave out;
  without it every portal page stopped with a fatal error. Nor does it rely on
  WordPress's stand-in for the mbstring extension any more: character counts
  and trims work the same with or without mbstring.

Security
* The installable zip carries only the two guides written for site owners.
  The internal architecture report, roadmap, test plan and developer guide are
  no longer shipped. The build packages only the kinds of file a plugin is
  made of (PHP, scripts, styles, SVG icons, translations and text), and
  refuses dotfiles such as `.env`, developer READMEs and anything shaped like
  a credential.

Fixed
* On phones and tablets the navigation menu opened but could not be tapped:
  the dimmed page sat on top of it.
* A Store Manager opening a wp-admin screen they may not use, such as Settings
  or Plugins, is sent to the portal instead of WordPress's "not allowed" page.
* "1 item", "1 product updated", "1 variation created" and five similar
  messages no longer say "1 items" and so on.
* A screen reader now reads out why a field was refused, not only that it was.

Testing
* New integration suites build a real store on SQLite and use the plugin as a
  store would, over the API, over HTTP and in a browser at seven screen widths;
  they run in CI on four WordPress, WooCommerce and PHP combinations, including
  PHP 7.4.

= 1.2.0 =
Security
* The description editor ran markup stored in a product's description as soon
  as the product was opened. A description written in wp-admin, by an importer
  or through the WooCommerce API could carry an image with an `onerror`
  handler, and it ran in the store manager's browser. This affected 1.1.0 and
  1.1.1. Descriptions are now examined without being loaded into the page, and
  the step that adds paragraphs works on the examined content, never on the
  raw text.
* Advanced Custom Fields are no longer offered automatically. Each field is
  shown in the portal only once an administrator approves it on the Extra
  fields tab, which lists every field that could apply to products with
  whether it can be edited and why not. ACF password fields are never offered,
  and field names beginning with an underscore, which is where WooCommerce
  keeps prices, codes and stock, can never be approved.
* A trashed product can no longer be published straight out of the trash by a
  save. Orders are checked against the order itself, so a filter can restrict
  them one by one, and trashed orders and checkout drafts are not offered.
  Store Managers can describe only photos they may edit.

New
* Products with variations can be created in the portal: choose the kind when
  adding a product, then its option sets, then its variations.
* File fields: upload, replace, remove or choose a document, with the types a
  field allows and its size limit.
* Advanced Custom Fields: conditional logic is followed; wysiwyg fields use the
  formatting editor; galleries can be reordered and honour their minimum and
  maximum; time and colour fields are checked.
* The Extra fields table gains Section, Shown on and Read-only columns, and every
  kind of field.

Saving
* Saves are all or nothing. Everything is checked first, every problem is shown
  at once, and a save that cannot be finished changes nothing. A new product
  being published stays a draft until all of it is saved.
* Screens that are out of date are refused rather than overwriting newer work,
  now including a product's option sets. A sale made while a product was open no
  longer blocks an unrelated edit, but still blocks a stale stock figure.
* Anything typed while a save is running is kept, and a value the store tidies
  (3.50 stored as 3.5) no longer leaves a screen "unsaved".
* A reply the page cannot read, or a failure after a change was already made,
  is reported as such, so nothing is created twice.

Fixed
* ACF dates are stored as ACF stores them; a text area keeps its markup; long
  text is refused rather than cut; removing a photo from a photo field no
  longer blocks the save; a checkbox holding one stored value shows it ticked.
* Each variation's fields are its own: a label on one row no longer changes
  another row's field.
* Stock is shown and changed where WooCommerce keeps it: on the product when the
  product counts it, on each variation otherwise. Changing one of a variation's
  options keeps the others. The Stock screen keeps counts typed before a search.
* A coupon's last working day is what the screen says; WooCommerce ends a coupon
  at the start of its stored date, so the portal now stores the day after.
  Coupons saved by earlier versions show one day earlier than before, which is
  their real last day. Percentage amounts are checked for the kind being saved,
  and an amount written with the store's own decimal separator is accepted.
* Order search with High-Performance Order Storage finds every match, not the
  first ten. A status change WooCommerce refuses is reported, not shown as done.
* Reports: the average order and the sales breakdown match WooCommerce
  Analytics, the date the figures follow is named, and the reports no longer
  fill the PHP error log with deprecation notices on WooCommerce 9.3 and later.
* Coupon restrictions show product names; the variation count stays current;
  the portal no longer redirects anyone into it while it is switched off.
* A variation or a stock line could be saved once and was then refused as
  somebody else's change until the page was reloaded; every save now answers
  with the product as stored.
* Photos someone else uploaded to a product that is not yet published can be
  used from the portal; an upload too large for the server says so; order
  search without High-Performance Order Storage keeps the newest matches.
* A required ACF true/false has to be switched on, as in ACF, and a field that
  depends on a hidden one is decided from its default until it is saved.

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

== Upgrade Notice ==

= 1.3.0-rc.3 =
A release candidate for staging review. The Extra fields page says where
each field group applies, and the Diagnostics tab can check why a field is
or is not on a product. Nothing stored changes.

= 1.3.0-rc.2 =
A release candidate for staging review. Brings back approved custom fields
that were missing from the product editor. Nothing stored changes, so going
back to 1.2.2 loses nothing.

= 1.2.2 =
If the server is ever moved to a PHP older than 7.4, the plugin now stops
with a notice instead of a fatal error. Nothing else changes for a site on a
supported PHP.

= 1.2.1 =
Makes the navigation menu usable on phones and tablets, and explains
WooCommerce's scheduled report updates correctly. Recommended for every
1.2.0 site.

= 1.2.0 =
Fixes a stored cross-site scripting problem in the description editor of 1.1.0
and 1.1.1; update promptly. After updating, Advanced Custom Fields are hidden in
the portal until an administrator approves them under WooCommerce, Store
Manager, Extra fields.
