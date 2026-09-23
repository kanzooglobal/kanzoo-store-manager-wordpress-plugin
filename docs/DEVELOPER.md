# Developer guide

## Requirements

| Component | Minimum | Notes |
| --- | --- | --- |
| PHP | 7.4 | No PHP 8-only syntax is used, so the plugin cannot fatally error on an older host. Runs cleanly on 8.0–8.4. |
| WordPress | 6.0 | Rewrite, REST and media APIs used here are stable at 6.0. |
| WooCommerce | 7.1 | First release with a stable HPOS-safe `OrderUtil`. |

All three are checked at load time by `includes/Requirements.php`. An
unsupported environment produces an admin notice, never a fatal error.

## Installation

```bash
git clone https://github.com/kanzooglobal/kanzoo-store-manager.git
# Drop the directory into wp-content/plugins/ and activate it.
```

## Build system

**There is no build step.** The portal is written as plain ES modules and plain
CSS, served exactly as they are on disk.

This was a deliberate choice, not an omission:

- A WordPress agency can open `assets/js/views/dashboard.js`, change a line and
  reload. No `npm install`, no bundler, no lockfile drift.
- The plugin installs from a zip on any host with no build artefacts to keep in
  sync with source.
- The whole client runtime is around 60 KB of readable source, which is smaller
  than React and ReactDOM before a single line of application code.
- What the browser runs is what is in the repository, so a production bug is
  debuggable in the browser's own sources panel.

If a future phase genuinely needs a compile step, `assets/js/` is a normal
module graph and can be bundled without rewriting anything.

## Development commands

```bash
composer install          # dev tooling (PHPUnit, PHPCS, WPCS, PHPCompatibility)
composer run lint         # WordPress coding standards + PHP 7.4 compatibility
composer run lint:fix     # auto-fix what can be auto-fixed
composer run test         # unit tests
php bin/make-pot.php      # regenerate languages/kanzoo-store-manager.pot
```

Browser tests live in `tests/browser/` and drive the real portal in Chromium.
They assert what a person would see, and have caught several defects that
reading the code did not:

```bash
cd tests/browser && npm install && node server.js &
node tests/browser/run-shell.js
node tests/browser/run-products.js
```

See `tests/browser/README.md` for what they do and do not cover.

After `composer install`, register the standards once if PHPCS reports that
`WordPress` does not exist:

```bash
vendor/bin/phpcs --config-set installed_paths \
  vendor/wp-coding-standards/wpcs,vendor/phpcsstandards/phpcsextra,vendor/phpcsstandards/phpcsutils,vendor/phpcompatibility/php-compatibility,vendor/phpcompatibility/phpcompatibility-paragonie,vendor/phpcompatibility/phpcompatibility-wp
```

## Folder structure

```text
kanzoo-store-manager.php   Plugin header, constants, requirements gate, boot
uninstall.php              Conservative uninstall

includes/                  Kanzoo\StoreManager\
  Autoloader.php           PSR-4 style autoloader (no Composer at runtime)
  Plugin.php               Container and boot sequence
  Requirements.php         PHP / WP / WooCommerce version gate
  Activator.php            Role creation, default settings, rewrite rules
  Deactivator.php          Stops the portal, deletes nothing
  Router.php               /manage/ rewrite rules, guards, template takeover
  Assets.php               Asset URLs, versioning, document output
  Permissions.php          Every authorization decision in the plugin
  Capabilities.php         Store Manager role definition
  AdminAccess.php          wp-admin restriction and admin bar
  Branding.php             White-label identity and derived accent colours
  Settings.php             The single plugin option
  Strings.php              Every client-facing string, translated in PHP
  Admin/                   Settings screen and administrator notices
  Diagnostics/             Live site inspection
  Fields/                  Custom field schema, registry, provider contract
  Fields/Providers/        The approved-meta provider
  Media/                   Image library, upload handling, media endpoints
  Rest/                    REST server, controller base, session endpoint
  Support/                 Logging and shared validation

modules/                   Kanzoo\StoreManager\Modules\
  ModuleInterface.php      What a portal section declares
  AbstractModule.php       Defaults
  ModuleRegistry.php       Navigation, routing and availability
  Dashboard/               Dashboard module, service, controller
  Inventory/               Stock module, query, writer, controller
  Coupons/                 Coupons module, query, writer, controller
  Orders/                  Orders module, query, writer, controller
  Products/                Products module, query, writer, presenter, options
  Account/                 Account module, service, controller

templates/                 app.php (shell), denied.php
assets/css/app.css         Design system
assets/js/                 core/, ui/, views/, app.js, admin.js
assets/icons/sprite.svg    Icon set
languages/                 Translation template
tests/                     Unit tests, WordPress stubs, WooCommerce doubles
bin/make-pot.php           Translation template generator
docs/                      This guide and the others
```

## Architecture

### Modules

A portal section is a `ModuleInterface` implementation. It declares an id,
label, icon, the authorization action it needs, a position, its route segments
and its REST controllers. Navigation, routing and the administrator's module
switches are all derived from the registry.

A section that is not implemented is not registered, so it does not appear in
navigation and its address resolves to the portal's not-found state. The plugin
never ships a placeholder screen.

Register your own:

```php
add_action(
	'kanzoo_store_manager_register_modules',
	function ( $registry ) {
		$registry->register( new My_Module() );
	}
);
```

### Routing

`Router` adds two rewrite rules for the configured base (default `manage`) and
takes over on `template_redirect` at priority 0. The portal renders its own
document and never loads a theme template, so it is theme-independent.

Sites on plain permalinks fall back to `?kzsm_route=`, which the client router
understands, so the portal still works before permalinks are configured.

| Address | Screen |
| --- | --- |
| `/manage/` | Dashboard |
| `/manage/products/` | Products list |
| `/manage/products/new/` | Add product |
| `/manage/products/{id}/` | Edit product |
| `/manage/products/{id}/options/` | Option sets |
| `/manage/products/{id}/variations/` | Variations |
| `/manage/inventory/` | Stock |
| `/manage/orders/` | Orders list |
| `/manage/orders/{id}/` | Order |
| `/manage/customers/` | Customers |
| `/manage/coupons/` | Coupons list |
| `/manage/coupons/new/` | Add coupon |
| `/manage/coupons/{id}/` | Edit coupon |
| `/manage/reports/` | Reports |
| `/manage/account/` | Account |
| anything else | Not found (HTTP 404, portal shell) |

A section that is switched off, or that the person may not use, is not
registered, so its address resolves to the not-found screen rather than to an
empty one. That is decided on the server; the client route table is built from
the navigation the server sent.

### REST endpoints

Namespace: `/wp-json/kanzoo-store-manager/v1/`

| Method | Route | Action checked |
| --- | --- | --- |
| `GET` | `/session` | `dashboard.view` |
| `GET` | `/dashboard` | `dashboard.view` |
| `GET` | `/products` | `products.read` |
| `POST` | `/products` | `products.create` |
| `GET` | `/products/options` | `products.read` |
| `GET` | `/products/{id}` | `products.edit` on that product |
| `PATCH`, `PUT`, `POST` | `/products/{id}` | `products.edit` on that product |
| `DELETE` | `/products/{id}` | `products.delete` on that product |
| `POST` | `/products/{id}/duplicate` | `products.edit` on the source, plus `products.create` |
| `POST` | `/products/batch` | `products.edit`, then on each product in turn — `products.delete` when the action is `trash` |
| `GET` | `/products/export` | `products.read` |
| `POST` | `/products/import` | `products.edit`, then on each product a row matches |
| `GET` | `/products/{id}/attributes` | `products.edit` on that product |
| `PATCH`, `PUT`, `POST` | `/products/{id}/attributes` | `products.edit` on that product |
| `GET`, `POST` | `/products/{id}/variations` | `products.edit` on that product |
| `POST` | `/products/{id}/variations/generate` | `products.edit` on that product |
| `PATCH`, `PUT`, `POST`, `DELETE` | `/products/{id}/variations/{variation}` | `products.edit` on that product |
| `GET` | `/inventory`, `/inventory/options` | `inventory.read` |
| `PATCH`, `PUT`, `POST` | `/inventory/{id}` | `inventory.edit`, then on the product or variation |
| `POST` | `/inventory/batch` | `inventory.edit`, then on each product or variation in turn |
| `GET` | `/orders`, `/orders/options`, `/orders/{id}` | `orders.read` |
| `GET` | `/customers`, `/customers/{id}` | `orders.read` — everything shown is already on an order |
| `PATCH`, `PUT`, `POST` | `/orders/{id}` | `orders.edit` |
| `POST` | `/orders/{id}/notes` | `orders.edit` |
| `GET` | `/coupons`, `/coupons/options` | `coupons.read` |
| `POST` | `/coupons` | `coupons.create` |
| `GET` | `/coupons/{id}` | `coupons.edit` on that coupon |
| `PATCH`, `PUT`, `POST` | `/coupons/{id}` | `coupons.edit` on that coupon |
| `DELETE` | `/coupons/{id}` | `coupons.delete` on that coupon |
| `GET` | `/reports`, `/reports/products` | `reports.view` |
| `GET` | `/media` | `media.read` |
| `POST` | `/media` | `media.upload` |
| `PATCH`, `PUT`, `POST` | `/media/{id}` | `media.upload`, then `edit_post` on the attachment |
| `GET` | `/profile` | `account.view` |
| `PATCH`, `PUT`, `POST` | `/profile` | `account.edit` |
| `POST` | `/profile/password` | `account.edit` |

A route carrying an id in its path uses `permission_for_object()`, not
`permission_for()`. The latter cannot see the request, so on an object route it
would silently degrade to a plural capability check and stop defending against a
request for somebody else's product.

Three routes use the plural check at the route and the object check inside the
handler, each for a stated reason: stock, because whether the id names a product
or a variation decides which object to check and that takes a load; orders,
because with HPOS an order is not a post and a singular order capability can map
to `do_not_allow`; and media, because an id has to be confirmed to name an
attachment at all before `edit_post` on it means anything. In all three the
object-level check still happens, inside the handler, before anything is read
or written.

Responses share one envelope:

```json
{ "data": { }, "meta": { } }
```

Errors are standard `WP_Error` responses carrying a machine-readable `code`, a
message written for a person, an HTTP `status` and, for validation failures, a
`fields` map of field key to message.

Authentication is WordPress cookie authentication plus the `X-WP-Nonce` header.
Every list endpoint caps `per_page` at 100 server-side regardless of what the
client asks for.

### Roles and capabilities

| Thing | Value |
| --- | --- |
| Role slug | `kzsm_store_manager` |
| Role label | Store Manager |
| Portal gate capability | `kzsm_access_manager` |

Portal access is gated on the capability, not on a role name, so a site can
grant access to `shop_manager` or a bespoke role without editing plugin code.
The role holds product, product term, order, coupon, `upload_files` and
`view_woocommerce_reports` capabilities. It deliberately does **not** hold
`manage_options`, `manage_woocommerce`, `edit_users`, `promote_users`,
`unfiltered_html`, `install_plugins`, `edit_plugins`, `edit_themes` or
`update_core`.

Every authorization decision routes through `Permissions::can( $action, $id )`.
Object-scoped checks use WordPress meta capabilities (`edit_post`,
`delete_post`) with the object id, which is what defeats insecure direct object
references. Order checks use the plural `edit_shop_orders` capability on
purpose: with HPOS enabled an order is not a row in `wp_posts`, so
`map_meta_cap()` on a singular order capability can resolve to `do_not_allow`.

### Custom field provider system

Four concerns, deliberately separated:

```text
definition   FieldDefinition      normalised schema
rendering    the client           renders from the schema, no per-field code
validation   Validator            driven by the schema
persistence  a provider           owns that field's storage semantics
```

`ProductFieldProviderInterface`:

```php
public function id(): string;
public function is_available(): bool;
public function get_fields( int $object_id = 0, string $scope = 'product' ): array;
public function get_value( int $object_id, FieldDefinition $field );
public function save_value( int $object_id, FieldDefinition $field, $value );
```

Two invariants are enforced and are not negotiable:

1. **Allow-list only.** A field is editable because it was registered or
   approved, never because it exists. `ReservedKeys` additionally refuses every
   key that starts with an underscore — WordPress's own convention for data no
   person should edit, and where WooCommerce keeps `_price`, `_sku`, `_stock`,
   `_stock_status` and the rest of a product's core data — plus a short list of
   public internals such as `total_sales`, even if something tries to register
   them. Writing `_price` with `update_post_meta()` would bypass WooCommerce's
   product object and its lookup tables, so no configuration can reach it.
2. **Partial updates.** A save applies only the keys present in the request.
   Absent keys are never cleared, which is what protects unknown third-party
   metadata.

Register a field:

```php
add_filter(
	'kanzoo_store_manager_product_fields',
	function ( array $fields, int $product_id, string $scope ): array {
		if ( 'product' !== $scope ) {
			return $fields;
		}

		$fields[] = array(
			'key'         => 'artisan_name',
			'label'       => __( 'Artisan name', 'my-theme' ),
			'type'        => 'text',
			'section'     => 'artisan_information',
			'scope'       => 'product',
			'provider'    => 'meta',
			'required'    => false,
			'description' => __( 'Shown on the product page.', 'my-theme' ),
			'order'       => 20,
		);

		return $fields;
	},
	10,
	3
);
```

Supported types today: `text`, `textarea`, `number`, `email`, `url`, `select`,
`multiselect`, `checkbox`, `checkbox_group`, `radio`, `toggle`, `date`,
`datetime`, `image`, `gallery`, `file`, `richtext`. A definition with any other
type is refused rather than rendered approximately, because a half-rendered
field that saves an empty value destroys data.

#### Fields a provider finds for itself need approving

A provider that *discovers* fields — reads them from another plugin's
configuration rather than being told them — implements
`DiscoversFieldsInterface`:

```php
interface DiscoversFieldsInterface extends ProductFieldProviderInterface {
	public function discover(): array; // groups => fields, with support and reasons
}
```

Every field such a provider returns passes through `FieldApprovals` in
`FieldRegistry::definitions()` before anything else sees it. A field is offered
only when an administrator has ticked it on Settings → Extra fields; the
approval is keyed `provider:field_key` (for ACF, the field's `field_…` key,
which survives renaming) and stored in the `field_approvals` setting. An
approval can relabel a field, move it to another section, reorder it and make
it read-only. It cannot widen anything: it cannot make a read-only field
writable, change a field's type or storage, or approve a type the provider
reports as unsupported.

This is the layer that stops a field group added to products next month from
appearing in the portal by itself. A field registered in code through
`kanzoo_store_manager_product_fields` with the `meta` provider does not need
approving: writing the code is the approval. A field that names a provider
which is not loaded is treated as needing approval, so it cannot slip past by
naming a provider that has gone away.

### The approved-meta provider

`Fields/Providers/MetaFieldProvider` serves the fields an administrator added by
hand under Settings → Extra fields. That screen exists because the obvious
alternative cannot be made safe. A product on a real store carries dozens of
meta keys belonging to WooCommerce, the theme, a reviews plugin, an SEO plugin
and whatever else is installed; most are internal, several are structured in
ways a text box cannot represent, and writing a flat value over one of them
destroys whatever owned it. So nothing appears unless somebody named it, gave it
a label and chose a type, and every entry passes `ReservedKeys` on the way in
and again on the way out.

Clearing a field deletes its row rather than storing an empty string, so a
product that never held a value and one whose value was cleared look the same to
everything else on the site.

### ACF integration

`integrations/Acf/AcfFieldProvider` reads and writes through ACF rather than the
meta table. ACF stores a value in one row and a pointer to the field's key in
another, and a value written without its pointer is invisible to ACF afterwards:
`update_field()` keeps the pair consistent and `update_post_meta()` does not. It
therefore writes **by field key**, never by name, and reads each value back after
writing it: `update_field()` returns false both for a failure and for a value
that did not change, so the read-back is the only reliable answer.

**Nothing is offered until it is approved.** The provider implements
`DiscoversFieldsInterface`, so every ACF field goes through the approval layer
above. An existing 1.1 site upgrading to 1.2 therefore stops showing its ACF
fields in the portal until an administrator ticks them; the settings screen and
an admin notice both say so. That is deliberate: 1.1 exposed every supported
field of every group bound to products, including ones added later by other
plugins.

**Discovery** lists every field group that could apply to a product or a
variation: groups located by post type, by product category, tag or attribute,
by a particular product, or by any rule whose parameter starts with `product`
or `woo`. Only the `==` operator counts as targeting; a group shown on
"everything except products" is not a product group. For a given product, the
fields actually offered are still those ACF itself resolves for that product
with `acf_get_field_groups( array( 'post_id' => … ) )`, so an approved field
never appears on a product ACF would not show it on.

**Types.** The list of ACF types offered, and how each is stored, is in the
support matrix in `docs/ACF-SUPPORT.md`. Two rules shape it. A type the portal
cannot hand back exactly as ACF stored it is not offered: a repeater, flexible
content area, relationship, post object, taxonomy field, group or clone holds
structure a flat control cannot represent. And `password` is never offered at
all, whatever its settings: a password field holds a secret, and a store manager
screen is not a place to show or change one. Tabs, messages and accordions are
layout, not values, and are skipped without comment. Everything else that is not
offered is listed on the approval screen with the reason, so an administrator
can see why a field is missing rather than wonder.

`Diagnostics/SiteInspector` reports the ACF groups bound to products and
variations, with each field's key, name, type and whether the editor supports
it.

### How a value gets in and out

`Fields/FieldValues` is the only path. Three rules hold there, and between them
they are what makes the system safe to point at a live store:

- A field is written because an administrator approved it and a provider owns
  it. A key with no approved definition behind it is discarded before anything
  else happens.
- Only fields present in the request are written, tested with
  `array_key_exists()` — the same rule the product's own fields follow.
- A read-only field, or one whose declared capabilities the person does not
  hold, is skipped on write even when the browser sends it.

Validation runs over every submitted field before any of them is stored. A save
that wrote three fields and then failed on the fourth would leave the product in
a state the person never asked for and cannot see from the screen that reported
the error.

Storing is all or nothing as well. `FieldValues::save()` records each field's
current value before writing it, and if a later field fails, or throws, it puts
back every field it had already written and reports the failure. The same undo
list is handed back to the controller, which uses it when the product's own save
fails after the custom fields were stored (see "One save, checked whole" below).

Everything here fails closed. A provider or filter that throws while fields are
being checked refuses the save with a 500 rather than letting it through
unchecked. The technical detail goes to the WooCommerce log, never to the
response.

Reading fields back for a response is the one place that fails open, because by
then the save has happened. `FieldResponse::for_object()` builds the custom-field
part of every product and variation response. If reading throws, it leaves the
fields out and sets `customFieldsUnavailable`, and the editor shows a short
notice. A fatal error at that point would report a save that succeeded as a
failure, and a retried create would make a second product. Leaving the fields
out cannot cause a write: the editor only sends fields it was given.

### Coupons, and the code that is not unique

WooCommerce does not enforce unique coupon codes. Two coupons may share one, and
`WC_Coupon_Data_Store_CPT::get_coupon_id_from_code()` resolves the clash with
`ORDER BY post_date DESC`: the newer coupon silently wins and the older one stops
working, with nothing anywhere to say so. A shopkeeper who makes a second
SUMMER20 has not made a second coupon; they have broken the first.
`CouponWriter` refuses the duplicate and names the problem.

Codes are also lowercased on the way in — core hooks `html_entity_decode`,
`wc_sanitize_coupon_code` and `wc_strtolower` onto the `woocommerce_coupon_code`
filter, and `WC_Coupon::set_code()` runs it. That is not something to work
around: a customer's input passes through the same filter, so the codes still
match. But the editor has to show the code that was stored rather than the one
that was typed, and say why, which it does.

Two smaller cases the setters make easy to get wrong. A percentage above a
hundred is stored happily and then takes the whole order off, so it is refused.
And `limit_usage_to_x_items` distinguishes null from zero — WooCommerce checks
for null to mean "no limit" — so a blank box clears the value rather than
storing a nought that would read as a limit of none.

Object-level capability checks are safe here, unlike orders: a coupon is a post
under both storage engines, and `shop_coupon` is registered with `map_meta_cap`,
so `edit_post` with an id answers the right question.

### Orders, and the two storage engines

This is the phase where WooCommerce's storage genuinely differs. With
High-Performance Order Storage on, an order is a row in its own table and
`wp_posts` holds nothing for it; with it off, an order is a post. Anything that
reaches for `post__in`, `meta_query` or `WP_Query` works perfectly on one engine
and silently returns nothing on the other — the worst possible failure, because
the screen looks fine and the store looks empty.

`OrderQuery` therefore uses two paths and nothing else, both guaranteed on both
engines:

- Without a search, `wc_get_orders( [ 'paginate' => true ] )`. Both data stores
  implement `query()` and return the same `{orders, total}` shape.
- With a search, `search_orders()` on the order data store. It is declared in
  `WC_Order_Data_Store_Interface` and implemented by `OrdersTableDataStore` as
  well as the CPT store. It returns ids and nothing else, so filtering, ordering
  and paging happen in PHP — which is why searching is capped at
  `OrderQuery::MAX_SEARCH_RESULTS` and the response says when it hit the cap
  rather than serving a count that quietly stops there.

`WC_Order_Query` has no `search` argument, the same trap `wc_get_products()`
has. Passing one does nothing and returns everything.

Authorisation uses the plural, non-meta capability on purpose. Under HPOS,
`map_meta_cap()` on `edit_shop_order` with an id can resolve to `do_not_allow`
on some WooCommerce versions, so an object-level check would refuse somebody who
plainly has permission — and only on the engine that is harder to test.
`edit_shop_orders` behaves identically under both. Object validity is enforced
separately: the order must load and be of type `shop_order`, which also stops an
id reaching a refund.

### What the portal will not do to an order

`OrderWriter::STATUSES` offers five of WooCommerce's seven.

`refunded` is withheld because the portal cannot refund money. Setting that
status marks an order refunded without anything being returned, which is a lie
told to whoever reads the order next and, on a store with accounting
integrations, to the books.

`failed` is withheld because it describes a payment gateway's conclusion, not a
person's decision. An order somebody wants to stop is cancelled.

The five that remain all do more than change a label, confirmed from
`wc-stock-functions.php`: `processing`, `on-hold` and `completed` are hooked to
`wc_maybe_reduce_stock_levels`, `cancelled` and `pending` to
`wc_maybe_increase_stock_levels`, and any of them may email the customer. The
screen states each consequence when the status is chosen and repeats it in the
confirmation, rather than letting somebody find out afterwards.

The change goes through `update_status()` rather than `set_status()` plus
`save()`. Only the former fires the transition, and the transition is what moves
the stock, sends the email and writes the order's own history; setting the
property quietly would change the label and nothing else, which looks like it
worked.

### Stock

`modules/Inventory/` pages over **products**, not over products and variations
mixed together, for two reasons. A variation carries its own `post_author` —
WooCommerce sets it to whoever created the variation — so asking WordPress
whether a variation is editable answers a question about the wrong object;
permission on a variation belongs to its parent, and `InventoryController`
resolves it that way. And a page of twenty rows that sometimes means twenty
products and sometimes one product's twenty variations is a page nobody can
reason about.

The stock filter still reaches into the variations, with an `EXISTS` subquery
over the product and its `product_variation` children. A variable product's own
lookup row holds no quantity, so without it "show me what is running low" would
never find the product whose medium is down to two. Variations do appear in
`wc_product_meta_lookup`: the variation data store does not override
`handle_updated_props()`, so it inherits the base one, which writes the lookup
row keyed by the variation's own id.

`InventoryWriter::MANAGED` is four fields long, and that is the point — this
screen is used with a tablet on a shop floor, so nothing else about a product
should be reachable from it.

Its conflict check is stricter than the product editor's: **any** disagreement
in the version token refuses the save, rather than only one that touches stock.
Every field this writer sets is a stock field, and stock moves without touching
`post_modified` because `wc_update_product_stock()` writes the meta directly. A
stock take that silently undoes three sales made while the tablet was open is
worse than one that asks the person to look again.

### Attributes and variations

Three WooCommerce behaviours shape `AttributeWriter` and `VariationWriter`, each
confirmed by reading the source.

`WC_Product_Attribute::get_terms()` and `get_slugs()` — the first of which the
data store calls on every save — **create** a term through `wp_insert_term()`
for any option they cannot match. Passing free text into a global attribute
therefore adds values to a taxonomy the whole catalogue shares, so a typo
becomes a colour every product can be given. Options for a global attribute are
resolved against existing terms and refused if absent, and stored as term ids,
which cannot be re-read as names. The presenter resolves the same way rather
than calling `get_terms()`, because otherwise merely displaying a product would
write to the store.

`WC_Product::set_attributes()` replaces the list wholesale:
`update_attributes()` writes `_product_attributes` from whatever the object
holds, so a partial list deletes what it leaves out. The submitted list is
always the complete list, and the options screen sends every set it is showing.

Removing an attribute the variations are built from leaves those variations
holding values for something that no longer exists — still present, still
counted, and impossible for a customer to select. WooCommerce's own editor
allows it; this one refuses and names the attribute.

Generation is the portal's only bulk create. It is capped at
`VariationWriter::MAX_GENERATED` combinations, only adds combinations that are
missing, and never touches one that exists: pressing the button twice is easy,
and the second press must not reset prices somebody has just typed. Over the cap
it creates nothing rather than as many as it can, which would leave a product
half full with no way to tell which are missing.

Variation routes are nested under the product and authorised against it, with
the variation confirmed to belong to that product separately. A variation's
capabilities map to the product ones, so checking the variation directly answers
a question about the wrong object.

Each variation saves itself from the variations screen, carrying its own version
token. One Save button over twenty variations is a button where a mistake in one
row loses the work in the other nineteen and nothing says which row failed.

### Photographs

`imageId` and `galleryIds` join the product's managed fields and carry ids;
`image` and `gallery` carry the rendered records the editor draws. Keeping the
two apart is what preserves the client's diff — a record it renders is not a
field it writes — and every submitted id is checked to be an image the person can
actually see, because attachment ids are sequential and not secret.

`includes/Media/` holds the library query, the upload handler and the endpoints.
There is no delete endpoint: the library is shared with the rest of the site, so
an image a store manager has finished with may still be the photo on somebody
else's page. Removing a photo from a product is a product edit.

### The stylesheet's one rule about specificity

The element reset is wrapped in `:where()`, so every rule in it carries zero
specificity. This is not tidiness; it is the fix for a defect that shipped
twice.

`.kzsm-body button` is a class plus a type, which out-specifies every
single-class component rule. So `color: inherit` in the reset beat
`.kzsm-button--primary { color: var(--kzsm-accent-contrast) }`, and every
primary `<button>` in the portal rendered near-black text on the accent at
2.3:1 — the Publish button, Save changes, Update status, every primary action in
a modal. The same rule's `font: inherit` beat the component's own `font-size`
and `font-weight`, so every button rendered at weight 400 instead of 550 and
small buttons at 14px instead of 13px. An anchor styled as a button was never
matched by the selector, so the two rendered differently side by side in the
same toolbar.

None of it was visible as a bug. It looked like a design choice.

**A reset a component cannot override is not a reset.** Anything that styles a
bare element belongs in `:where()`. `[hidden]` and `:focus-visible` are the
deliberate exceptions: those are enforcement, not defaults, and they keep their
specificity and their `!important`.

### Every module carries the plugin's version

`app.js` is enqueued with `?ver=`. Nothing it imports was, because every import
in the codebase is a bare relative specifier — `./views/product-editor.js`,
`../core/dom.js` — which the browser resolves to the same URL it had before the
update and serves from whatever it already holds.

On a host with long cache headers, or behind a caching plugin, that produced the
worst shape a caching bug can take: the new PHP ran, so the navigation and the
settings screen changed, while the browser kept running the previous portal's
screens. The plugin looked updated.

`Assets::print_import_map()` maps every shipped module's plain URL to the same
URL with the version on it, so the specifier the code writes and the URL the
browser fetches can differ without touching a single `import` statement or
adding a build step. The map is built by walking `assets/js` rather than from a
list, and cached per plugin version. A browser too old for import maps ignores
it and behaves exactly as before — no worse, and no error.

`run-shell.js` asserts that every module request carries a version, and that the
version served is the one in the plugin header.

### The one rule about hook callbacks

**A callback handed to WordPress must not declare a required scalar parameter
type.** Not `string`, not `int`, not `array`, not `bool`.

The whole codebase is `declare( strict_types = 1 )`, which is the right default
everywhere except at this one boundary. WordPress passes hook arguments loosely
and always has: a filter that normally receives a string can receive `null` or
`false`, an action fired by another plugin may pass nothing at all, and the
value reaching a filter is whatever the previous callback in the chain returned
— including another plugin's mistake. Under `strict_types` any of those is an
uncatchable `TypeError`, which is a white screen, not a warning.

This is not hypothetical. `SettingsPage::enqueue()` declared
`string $hook_suffix`; WordPress passes `$GLOBALS['hook_suffix']` to
`admin_enqueue_scripts`, which is not guaranteed to be set, and any plugin
firing that action by hand passes nothing. That signature was a fatal error in
wp-admin waiting for one of those two things to happen.

So a hook callback takes its arguments untyped, with a default, and converts or
checks them in the body:

```php
public function enqueue( $hook_suffix = '' ): void {
    if ( false === strpos( (string) $hook_suffix, self::SLUG ) ) {
        return;
    }
    ...
```

A filter whose value arrives in the wrong shape hands it back untouched rather
than trying to repair it. The site is already misconfigured; the portal
declining to act is a far better outcome than the portal taking the blame for a
crash.

Return types stay declared — those are this code's own promise, not somebody
else's input. `tests/rehearsal/callbacks.php` boots the plugin and reflects over
every callback actually registered, so this cannot quietly come back.

### The brand colour

An administrator picks one colour. The portal derives everything else from it,
and the derivation has one rule: **branding must not be able to make the portal
unreadable.**

That rule is not free. A colour has two jobs and they need different amounts of
contrast — as a fill it has to be seen, as text it has to be read — so the two
are separate tokens rather than one:

| Token | What it is | Guaranteed against |
| --- | --- | --- |
| `--kzsm-accent` | The colour as chosen, for fills | nothing; it is the answer given |
| `--kzsm-accent-contrast` | Text drawn on that fill | ≥ 4.5:1 on the fill |
| `--kzsm-accent-text` | Links, and the section the person is in | ≥ 4.5:1 on the page and on the tinted pill |
| `--kzsm-accent-edge` | The outline of a filled control, and chart bars | ≥ 3:1 on the page |

`--kzsm-accent-text` and `--kzsm-accent-edge` are found by bisecting lightness
in HSL until the ratio is met. Only lightness moves: hue and saturation are what
make a colour the shop's colour, and a brand colour that has been hue-shifted to
pass a contrast check is no longer the brand colour. A darkened teal is still
recognisably teal. When the chosen colour already clears the threshold — which
most do — the derived token is that colour exactly and nothing changes.

Dark mode gets its own pass, because it is not a filter over the light
interface: a colour that works on white can vanish on near-black. There the
fill is lifted too, so a shop branded near-black still has a findable button,
and hover lightens rather than darkens. In light mode the fill is never
adjusted — the administrator chose it looking at a light screen, and repainting
it there would be answering a question they did not ask. The settings screen
reports the measured ratio and says when text uses a derived colour instead.

Both sets are printed in one `<style id="kzsm-brand">` element, the dark one
inside a media query. That element comes after the stylesheet, so anything it
sets on `:root` wins over a later media query in an earlier sheet; a dark
override written in `app.css` would simply never apply.

What this caught: the plugin's own default measured **2.2:1 against the dark
canvas**, under half of what body text needs, and any pale brand colour measured
about 1.4:1 in light mode — links the colour of the page they were on. Both had
shipped. `tests/unit/BrandingColorTest.php` fixes the guarantee for eight brand
colours including black and white; `tests/browser/run-shell.js` measures the
rendered page under three of them in both schemes, compositing the translucent
layers so a tinted pill cannot flatter itself.

### Reporting

`modules/Reports/` is four small pieces and no arithmetic of its own.

```text
DateRange        a named period, resolved in the store's timezone
ReportsQuery     reads WooCommerce's order statistics
ReportsPresenter shapes the payload, works out the movement
ReportsController two read-only routes
```

**Where the figures come from.** `ReportsQuery` calls
`\Automattic\WooCommerce\Admin\API\Reports\Revenue\Query` and
`\Automattic\WooCommerce\Admin\API\Reports\Products\Query`, which read the
`wc_order_stats` and `wc_order_product_lookup` tables through WooCommerce's own
data stores. That is the same source WooCommerce Analytics reads, which is the
point: the portal must never be a second opinion about revenue. Nothing here
sums order totals itself.

Both classes are guarded with `class_exists()` and every call is wrapped, because
a site can have the analytics feature switched off. When they are missing the
screen says the figures are not available rather than rendering zeroes — "we
sold nothing" and "we cannot tell you" are different sentences, and only one of
them is true.

**Incomplete data is reported, not hidden.** WooCommerce fills those tables in
the background, and until it has finished they describe part of the store's
history. `ReportsQuery::backlog()` asks `ReportsSync` whether an import is
running and how many orders have not been reached, and the screen carries a
notice when either is true. That answer is the one cached thing in the module —
five minutes, because it costs a count across every order and changes over
minutes. The figures themselves are never cached by the portal; WooCommerce's own
data store caches those, and caching them twice would mean two ages of the same
number.

**Dates.** `DateRange` resolves a preset into two instants in the store's own
timezone, because a day belongs to the shopkeeper and not to UTC. It hands
WooCommerce local wall-clock strings, which is what WooCommerce expects, and
hands the browser ISO instants carrying the store's offset. It also derives the
comparison period, which is the same length and ends the second before the
period begins: comparing a 30-day month against a 31-day one reports a fall in
sales that never happened.

The grouping — hour, day, week, month or year — is chosen from the length of the
range so a chart never has more points than a person can read. It is a property
of the range, not a request parameter, so no request can ask the site to build a
ten-thousand-point series.

**Movement.** `ReportsPresenter` works out each percentage. A comparison period
that took nothing has no percentage, so none is sent and the browser shows the
two amounts side by side instead. A figure that could not be produced — the
average order value of a period with no orders — is `null` and renders as a
dash.

**Product performance.** The ranked list is a separate route so changing what it
is ranked by does not rebuild the revenue series that has not changed. Names,
codes and photographs are resolved through the same product objects the rest of
the portal uses, so a product reads identically here and on the products screen.
The one thing only WooCommerce can answer is what a product that has since been
deleted was called; that arrives with its extended information and is the only
part of it read.

### Screens are fetched when they are opened

`app.js` holds a map of screen name to `() => import( './views/….js' )` rather
than importing every view at the top. Importing them all meant every visit
downloaded every screen: opening the dashboard fetched the product editor, the
variations grid and the coupon editor, twenty-six modules and 273 KB to draw one
page — the same twenty-six whichever screen was opened.

| | before | after |
| --- | --- | --- |
| dashboard | 26 modules, 273 KB | 11 modules, 87 KB |
| products | 26 modules, 273 KB | 12 modules, 91 KB |
| product editor | 26 modules, 273 KB | 14 modules, 130 KB |
| reports | 26 modules, 273 KB | 11 modules, 95 KB |

Measured as what the browser has fetched at the moment the screen is on the
table, which is the number that matters and the only one that moved: once the
first screen is drawn the rest are fetched on idle, so the totals at network
idle are the same either way and moving between sections stays instant. A
measurement taken at network idle cannot tell the two apart and reports no
improvement at all.

The browser does the work, so there is still no build step, and it memoises each
module, so a screen is fetched once however often it is opened. The not-found
screen stays a static import: a wrong address should not wait on the network to
say so.

### Charts

`assets/js/ui/chart.js` draws with elements and percentages, not with a charting
library and not with SVG. A bar whose height is a percentage of its container is
responsive at every width without measuring anything, survives zoom, prints, and
costs the client no third-party download on a screen they open every morning.

The bars are decorative and marked `aria-hidden`. The figures they stand for are
listed underneath in a real table, behind a disclosure, which is the version a
screen reader, a keyboard, and anyone who wants the exact number actually uses.

Two details are there because they were got wrong first. The scale is rounded up
to a round figure rather than set to the tallest bar, so the axis reads £1,500
rather than £1,441.12 and the tallest bar has somewhere to be tallest. And the
axis labels are positioned over their bars and pulled inside the chart at both
ends: a label is far wider than the bar it names, `text-align` only moves text
that has room to move, and the word "Sept" under the last bar of a thirty-day
chart was enough to give a phone a horizontal scrollbar.

## The product write contract

The product editor exists to change a few fields without disturbing anything
else on the product. Three properties of WooCommerce make that harder than it
sounds. Each was confirmed by reading WooCommerce's source, and each has a
guard in `modules/Products/ProductWriter.php`.

**1. Post columns are written as one block.** `WC_Product_Data_Store_CPT::update()`
checks whether any post-backed property changed and, if so, writes
`post_content`, `post_excerpt`, `post_title`, `post_status`, `post_name`,
`menu_order`, `post_password` and `comment_status` in a single `wp_update_post()`
call, sourced from the in-memory object. So changing only a product's name still
rewrites its description from whatever was loaded. Guards: the product is loaded
immediately before it is written, and a version token refuses the save if
anything changed in between.

**2. An unknown product type silently becomes `simple`.**
`WC_Product_Factory::get_product_classname()` falls back to `WC_Product_Simple`
when the class for a type does not exist, and
`WC_Product_Data_Store_CPT::update_version_and_type()` writes the type term
whenever the stored slug differs from the loaded object's type. If the plugin
registering a bespoke type is inactive for a minute — mid-update, say — an
innocent save would permanently convert that product and orphan everything the
type owned. Guard: `ProductWriter::assert_type_is_intact()` compares the stored
`product_type` term with the loaded object and refuses the save when they
disagree.

**3. Stock moves without touching the modified time.** WooCommerce reduces stock
when an order is placed, and that write does not bump `post_modified`. A version
token made only of the modified time would not notice, and an absolute quantity
from a form opened ten minutes ago would be written straight over real sales.
Guard: the token is `modifiedTimestamp:stockQuantity`. A change to the stock
half only blocks the save when the request actually touches stock.

### The kind of product

A product's type is chosen once, when it is created, and never again.
`ProductWriter::create()` reads `type` from the request itself — it is not in
`MANAGED`, so no update, duplicate or import can see it — and accepts only
`ProductTypes::CREATABLE`: `simple` and `variable`. Anything else, including a
type that is not a string, is refused with a field error rather than quietly
becoming a simple product. Grouped, external and other plugins' types are not
creatable here, because each has parts of its own (child products, an outbound
link, a schedule) that this editor does not draw, and a product created without
them is one nobody can finish.

`modules/Products/ProductTypes.php` is the one list of what each type owns: the
pricing fields, the stock fields, the availability select and the inventory
fields (SKU, sold individually). The editor reads it, through the `supports`
flags on a product and `typeParts` in the options payload, to decide what to
draw and which fields a new product sends; the writer reads it to refuse any
field the type does not own, with a message saying where that value lives. So a
spreadsheet row cannot put a price on a product with variations any more than
the editor can. A type another plugin builds on one of WooCommerce's — a
variable subscription extends `WC_Product_Variable` — is answered for as the
type it extends (`ProductTypes::base_type()`).

The variation routes serve plain `variable` products only. A type built on them
keeps settings of its own on each variation (a renewal price, a schedule) that
this screen does not know, so its variations are refused with
`kzsm_variations_elsewhere` rather than edited half way. Only simple products
can be duplicated: a copy made here carries what the portal edits, which for a
product with variations would be a shell with none of them.

### One save, checked whole

A create or update is checked in full before anything is written: the product's
own fields (`ProductWriter::check()`) and its custom fields
(`FieldValues::validate()`) together, so the person sees every problem at once.
A refusal is a 422 `kzsm_invalid_product` whose data carries both maps:

```json
{
  "code": "kzsm_invalid_product",
  "message": "Please check the highlighted fields and try again.",
  "data": {
    "status": 422,
    "fields": { "regularPrice": "…" },
    "customFields": { "batch": "…" }
  }
}
```

A stale version is a 409 `kzsm_product_conflict` and is checked before
anything else, including a save that changes only custom fields.

Then, for a **create**: the product is stored — as a draft if it has custom
fields and was asked to be published, so a half-finished product is never on
sale — then its custom fields, all or nothing, then its requested status. If
the custom fields fail, the product created a moment earlier is deleted again
and the answer is 500 `kzsm_product_not_created`, "Nothing was saved". If even
the delete fails, it is kept as a draft and the answer is
`kzsm_product_kept_as_draft` with `productId`, and the editor opens that draft
rather than leaving a form that would create a second one.

For an **update**, the custom fields are written first, because they are the
part that can be undone: a product save fires every plugin's hooks and cannot
be taken back, a field value can. If the product then fails to save, the custom
fields are put back. The answer is either the saved product or an error, and
the error means nothing changed: `kzsm_product_not_saved` for custom fields that
could not be stored. Tags a failed save had created are removed again.
Variations follow the same order, with `kzsm_variation_not_created` and
`kzsm_variation_not_saved`.

An option-set save carries a version too, a fingerprint of the stored option
sets from `AttributePresenter::version()`. The list replaces what is stored, so
a list read before somebody else added a set would delete it; a mismatch is
refused with 409 `kzsm_attributes_conflict`.

Trashed products are not found by any of these routes. WordPress would let a
save publish one straight out of the trash, skipping `wp_untrash_post()`, which
is what restores a product's variations with it.

### Partial updates

`ProductWriter::MANAGED` is the complete list of fields this editor will ever
write. The payload is reduced to that list before anything else happens, which
is what makes a crafted body unable to reach catalog visibility, the featured
flag, the gallery, attributes, downloads, the shipping class, menu order or
arbitrary metadata.

Within that list, only keys actually present in the request are applied, tested
with `array_key_exists()` against the decoded body — never `isset()` or
`empty()`. An empty array is a legitimate instruction to remove every tag, so
treating absent and empty as the same thing is precisely how an editor wipes a
field it never rendered. (Categories are the one managed field where an empty
array does not mean empty — see below.) The REST write routes therefore declare almost no
`args`: declaring a field would make WordPress materialise it with its default
and destroy the distinction.

The client cooperates by diffing against the record it loaded and sending only
what changed, so a save that moved the sale price sends the sale price and
nothing else. Both halves are enforced independently.

### WooCommerce behaviours the editor does not fight

- Switching stock counting off clears the quantity, the backorder setting and
  the low-stock threshold, inside `WC_Product::validate_props()`. With counting
  on, the stock status is derived from the quantity, so the editor hides the
  availability control in that state rather than offering one WooCommerce will
  overwrite.
- A product saved with no categories is filed under the store's default
  category. `WC_Product_Data_Store_CPT::update_terms()` substitutes
  `default_product_cat` for an empty list on *any* save that changes the
  category list, not only on create — the `$force` flag decides whether the
  branch runs at all, not what happens inside it — and `WC_Install::create_terms()`
  sets that option on every store, creating "Uncategorized" if it has to. So
  un-ticking every category and saving files the product under the default
  category rather than clearing it, and the editor reloads with that category
  ticked. Clearing categories outright is not something the portal can offer
  without working around WooCommerce, which it does not do.
- A scheduled sale is started and ended by the daily `woocommerce_scheduled_sales`
  cron event, not by re-evaluating the schedule per request. Where cron does not
  run, the price customers pay can disagree with the schedule. The editor
  detects that and says so rather than hiding it; saving the product
  recalculates the price.
- Sale dates are stored as a full day: the start at `00:00:00` and the end at
  `23:59:59`, matching WooCommerce's own editor. Storing a bare date for the end
  would finish every scheduled sale a day early.

## Extension hooks

### Actions

| Hook | When |
| --- | --- |
| `kanzoo_store_manager_booted` | The plugin finished booting. Register providers here. |
| `kanzoo_store_manager_register_modules` | Add portal sections. |
| `kanzoo_store_manager_register_rest_controllers` | Add REST controllers. |
| `kanzoo_store_manager_head` | Inside the portal document head. |
| `kanzoo_store_manager_footer` | End of the portal document body. |

### Filters

| Hook | Purpose |
| --- | --- |
| `kanzoo_store_manager_settings` | Resolved settings. Use WordPress's own `update_option_kzsm_settings` to react to a save. |
| `kanzoo_store_manager_branding` | Branding handed to the portal. |
| `kanzoo_store_manager_strings` | Client-facing strings. |
| `kanzoo_store_manager_navigation` | Sidebar items. |
| `kanzoo_store_manager_bootstrap` | The bootstrap payload. |
| `kanzoo_store_manager_can_access_portal` | Who may open the portal. |
| `kanzoo_store_manager_can` | The result of any authorization check. |
| `kanzoo_store_manager_role_capabilities` | Store Manager role capabilities. |
| `kanzoo_store_manager_block_admin` | Whether this wp-admin request is redirected. |
| `kanzoo_store_manager_allowed_admin_screens` | Admin entry points portal users keep. |
| `kanzoo_store_manager_product_fields` | Custom field definitions. |
| `kanzoo_store_manager_product_field_sections` | Custom field sections. |
| `kanzoo_store_manager_is_reserved_meta_key` | Protect your own internal metadata. |

## Known limitations

- **Deep pagination is offset-based.** `wc_get_products()` with `paginate`
  compiles to SQL `OFFSET`, so page 400 of a ten-thousand product catalogue is
  materially slower than page 1 even at twenty rows. Acceptable because nobody
  pages that far by hand; if a future screen needs it, keyset pagination on the
  product lookup table is the escape hatch.
- **Sorting by SKU is not offered.** It needs its own lookup-table clause, and
  on WooCommerce 7.1 that column carries no index, so the sort would scan. Stock
  quantity is offered instead, which is indexed.
- **Descriptions format only what they can hand back unchanged.** The editor
  examines the stored markup first. If every element in it is one the formatting
  bar can rebuild — paragraphs, headings, emphasis, lists, links, quotes — the
  visual editor is offered. Anything else, including a shortcode or a page
  builder's markup, keeps the plain box, and the screen says why rather than
  pretending the choice was not made. Either way the field is only sent when it
  has been edited, so opening a product and saving something else cannot rewrite
  its description. Formatting runs through `document.execCommand`, which is
  deprecated and also the only thing every browser implements consistently here;
  the alternative is several hundred lines of Range surgery whose bugs would land
  on exactly the content this is protecting. A `richtext` custom field is still a
  text area whose contents pass through `wp_kses_post()`.

  Content stored without block markup — runs of text separated by blank lines,
  which WordPress turns into paragraphs on the way out — has those paragraphs
  made explicit when the editor opens. HTML collapses newlines to spaces, so
  without it two paragraphs show as one run-on line and saving loses a break the
  customer can currently see. The rule applied is WordPress's own: a blank line
  starts a paragraph, a single newline is a line break. Markup that already says
  where its paragraphs are is untouched, and since the field is only written
  when somebody edits it, a description nobody touches is stored exactly as it
  was.
- **A coupon's product and category restrictions are edited with a picker.**
  Products are searched, because a catalogue is thousands of things; categories
  are offered whole, because a shop has a few dozen. A product that has since
  been deleted still has an id on the coupon and is shown as "Product 123"
  rather than dropped, since dropping it silently would widen the discount. The
  writer has always accepted these four fields and validated them; what was
  missing was any way to see them.
- **Refunds are not offered.** The portal shows an amount already refunded and
  will not create one, because issuing a refund means talking to the payment
  gateway. A refund button that only marked an order would be worse than none.
- **An order's contents cannot be edited.** Lines, prices, addresses and the
  customer are shown and not changed. An order is a record of a transaction that
  already happened. Their sections are not registered, so they are absent from navigation
  rather than present and empty.
- **No bulk edits across variations.** Setting one price on every variation at
  once is not offered. It is the obvious next thing to want and the obvious
  thing to get wrong: the useful version has to say what it will overwrite
  before it does it, and a version that does not is a single press that
  silently flattens work. Each variation is edited and saved on its own until
  that screen exists.
- **A variation's own attributes are set, not chosen from a grid.** Changing
  which combination a variation covers is done on that variation. Re-keying a
  whole product's grid of combinations is a larger operation with its own
  failure modes, and nothing needs it yet.
- **Printing is styled, not built.** A print stylesheet drops the navigation,
  the account menu and every control, so an order prints as a packing slip and a
  report prints as a report. There is no invoice template, no logo on the
  printout and no page numbering: WooCommerce's own invoice plugins do that
  properly, and a half-built one would be worse than a clean page.
- **Branding is four settings and no theming.** A portal name, a store name, up
  to three images and one colour. There is no CSS field, no font control and no
  layout choice, because each is a way for a portal to end up broken in a way
  the plugin cannot see and cannot test. What is offered is what can be
  guaranteed.
- **One support link, not a support system.** An address or an email, shown in
  three places. No ticketing, no in-portal messaging, no knowledge base.
- **Reports read WooCommerce's figures; they never recompute them.** Every
  number comes from the order statistics WooCommerce maintains, through
  `Revenue\Query` and, for product performance, `GenericQuery` with the
  `products` report — the same data store and filters WooCommerce Analytics
  reads. `Products\Query` is used only on WooCommerce before 9.3: from 9.3 it
  is deprecated, and from 9.3.3 every use logs deprecation notices on each
  request whatever `WP_DEBUG` says. A second implementation of "what did we sell" would be a
  second set of answers, and the client would be shown two different totals for
  the same week depending on which screen they opened. It follows that the
  portal is only as complete as those tables: when WooCommerce has not finished
  filling them the screen says so rather than presenting a partial total as a
  whole one.
- **Reporting is read-only and deliberately narrow.** Sales, orders, items,
  average order value, the breakdown behind the sales figure and product
  performance. No customer, coupon, tax, category or download reports, no
  segmenting, no export and no saved views. Each is an addition to
  `modules/Reports/`, not a rewrite of it.
- **Refunds are dated to the refund, not to the sale.** That is WooCommerce's
  own behaviour: a refund issued in October against a September order reduces
  October. The portal does not correct for it, because correcting for it would
  make the portal disagree with WooCommerce.
- **The comparison period is the same length, immediately before.** It is not
  the same period a year earlier. Year-on-year needs its own control and its own
  wording on screen, and nothing has needed it yet.
- **Field types.** Repeater, flexible content, relationship, post object,
  taxonomy selector, colour, clone and group fields are not editable. This is a
  decision rather than a gap: each holds structure a flat control cannot
  represent, and a half-rendered control that saves an empty value destroys what
  was there. A field of an unsupported type is hidden rather than shown
  approximately, and its stored value is never written.
- **Custom field sections.** An administrator-approved field lands in the
  default section; ACF fields are grouped by their field group. Choosing a
  section per field is not offered on the settings screen, because the screen
  stays legible without it and nobody has needed it yet.
- **Images are not edited.** The portal chooses, orders and describes pictures.
  Cropping, rotating and replacing a file are wp-admin's job, and an image
  editor in a frontend portal is a large surface for very little gain.
- **Third-party field systems.** Meta Box, Pods, JetEngine, Toolset, CMB2 and
  Carbon Fields are detected and reported, but no provider exists for them yet.
  Their fields are not editable from the portal and their data is untouched.
- **The portal document does not run `wp_head()` or `wp_footer()`.** That is the
  design. A plugin that expects to inject frontend assets everywhere will not
  run inside the portal; use `kanzoo_store_manager_head` and
  `kanzoo_store_manager_footer`.
