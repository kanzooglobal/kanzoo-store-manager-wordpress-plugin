# Developer guide

## Requirements

| Component | Minimum | Notes |
| --- | --- | --- |
| PHP | 7.4 | No PHP 8-only syntax is used, so the plugin cannot fatally error on an older host. Runs cleanly on 8.0–8.4. |
| WordPress | 6.0 | Rewrite, REST and media APIs used here are stable at 6.0. |
| WooCommerce | 7.1 | First release with a stable HPOS-safe `OrderUtil`. HPOS before 8.2, when it was experimental, has not been tested. |
| PHP extensions | none beyond WordPress's own | mbstring and ctype are optional. Character counts and trims go through `Support\Text`, which uses mbstring when present and reads UTF-8 itself when not; `WithoutMbstringTest` runs the real code with both disabled, and a token scan fails on any direct `mb_*()` or `ctype_*()` call elsewhere. |

What each version has actually been tested with, on real WordPress, WooCommerce
and ACF, is in the administrator guide under "What it has been tested with",
and in `tests/integration/README.md`.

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

Integration suites run the plugin on real WordPress, WooCommerce and ACF (see
`tests/integration/README.md`):

```bash
tests/integration/run.sh                                        # latest: WP 7.1.2, WC 11.1.2, HPOS on
HPOS=off tests/integration/run.sh
WP_VERSION=6.6.2 WC_VERSION=9.3.3 ACF_VERSION=6.3.6 tests/integration/run.sh
KZSM_IT_BROWSER=1 tests/integration/run.sh                      # also the browser suite
```

## Releasing

A release is one commit, one tag, one GitHub release and one zip, and each
names the others.

1. **Version.** Set the same number in the plugin header (`Version:`),
   `KZSM_VERSION`, and `Stable tag:` in `readme.txt`. Add the changelog entry
   under Compatibility, Security, Fixed and Testing, and an upgrade notice.
   Change `Tested up to` or `WC tested up to` only to versions the integration
   suites have passed on, and record them in the administrator guide's table.
   A release candidate carries its suffix in all three places, such as
   `1.3.0-rc.2`, and its zip is named with it, so a candidate is never taken
   for the release it leads to. Its version also counts as older than that
   release, so the release replaces it on a site that tried it.
2. **Translations.** `php bin/make-pot.php` regenerates
   `languages/kanzoo-store-manager.pot` with the new version and every string.
3. **Checks.** `composer run lint`, `composer run test`, the rehearsals, the
   browser suites and the integration suites on each combination in CI. Record
   what ran and how many checks passed; "all tests passed" is not a record.
4. **Build.** `./bin/build-zip.sh` writes `build/kanzoo-store-manager-X.Y.Z.zip`
   from the working tree. It ships only the plugin: the PHP, templates, assets,
   translation template, `readme.txt`, and the administrator guide and ACF
   matrix. Everything else — tests, tooling, `vendor/`, the other docs — stays
   in the repository, and the build refuses to package dotfiles, archives,
   dumps, logs, screenshots, developer READMEs or anything shaped like a
   credential. Anything that is not a PHP, script, style, SVG, translation,
   JSON or text file fails the build. It prints the zip's SHA-256.

   This zip is the only thing a site should ever be given. A zip of the
   repository folder, or GitHub's **Code → Download ZIP**, carries the tests
   and tooling and unpacks under the wrong folder name.

   The build is reproducible: file times are set to the commit's time,
   permissions are fixed and entries sorted, so the same commit gives the same
   zip, byte for byte, on any machine with Info-ZIP 3.0. CI's *Installable
   archive* job prints the same SHA-256 for the commit it builds.
5. **Commit and tag.** Build from a clean working tree at the release commit,
   then tag that commit `vX.Y.Z` and push the tag.
6. **GitHub release.** Create the release from the tag, attach the zip, and put
   its SHA-256 in the notes. Anyone holding a zip can then check it: check out
   the tag, run `./bin/build-zip.sh`, and compare the SHA-256.

The integration suites install the plugin from the zip, not the working tree,
so what they test is what the release ships.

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
  Media/                   Photo and file library, upload handling, media endpoints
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
| `PATCH`, `PUT`, `POST` | `/inventory/{id}` | `inventory.edit`, then `products.edit` on the product, or on a variation's parent, inside the handler |
| `POST` | `/inventory/batch` | `inventory.edit`, then the same check on each item in turn |
| `GET` | `/orders`, `/orders/options` | `orders.read` |
| `GET` | `/orders/{id}` | `orders.read` on that order |
| `GET` | `/customers`, `/customers/{id}` | `orders.read` — everything shown is already on an order |
| `PATCH`, `PUT`, `POST` | `/orders/{id}` | `orders.edit` on that order |
| `POST` | `/orders/{id}/notes` | `orders.edit` on that order |
| `GET` | `/coupons`, `/coupons/options` | `coupons.read` |
| `POST` | `/coupons` | `coupons.create` |
| `GET` | `/coupons/{id}` | `coupons.edit` on that coupon |
| `PATCH`, `PUT`, `POST` | `/coupons/{id}` | `coupons.edit` on that coupon |
| `DELETE` | `/coupons/{id}` | `coupons.delete` on that coupon |
| `GET` | `/reports`, `/reports/products` | `reports.view` |
| `GET` | `/media` | `media.read` |
| `POST` | `/media` | `media.upload` |
| `PATCH`, `PUT`, `POST` | `/media/{id}` | `media.edit` on that attachment |
| `GET` | `/diagnostics/fields/{id}` | `settings.manage` (administrators), for the Diagnostics tab's field check |
| `GET` | `/profile` | `account.view` |
| `PATCH`, `PUT`, `POST` | `/profile` | `account.edit` |
| `POST` | `/profile/password` | `account.edit` |

A route carrying an id in its path uses `permission_for_object()`, not
`permission_for()`. The latter cannot see the request, so it never passes the id
to `Permissions::can()` or to the `kanzoo_store_manager_can` filter. On an object
route it would silently degrade to a plural capability check, and a site that
restricts one product, coupon or order through the filter would never be asked
about it.

Two routes with an id in their path authorise with `permission_for()`, and only
these two. `RouteAuthorisationTest` reads every controller and fails when any
other route with an id in its path does. It also fails when a route on its list
of exceptions no longer needs to be there, so a route that is fixed cannot
quietly regress.

- `/inventory/{id}`: whether the id names a product or a variation decides which
  object to check, because permission on a variation belongs to its parent, and
  that takes a load. The handler loads the item and checks `products.edit` on the
  product before anything is written. `/inventory/batch` carries its ids in the
  body and does the same for each item.
- `/customers/{id}`: the id is a row in WooCommerce's analytics customer table,
  not a WordPress object, so there is no capability to ask about it. Everything
  the route shows is on orders the person may already read.

Orders and media used to be on that list. The order routes now pass the order id
through `permission_for_object()`. `Permissions` still answers with the plural
`edit_shop_orders` (see "Orders, and the two storage engines" for why), but the
filter now sees which order is being asked about. `PATCH /media/{id}` checks
`media.edit` against the attachment in the address, and the uploader checks it
again before it writes.

`GET /media` takes `kind` (`image`, the default, or `file`) and `types`, a
comma-separated list of file extensions. `POST /media` takes the same two and
`maxSize`, the largest file in bytes. `types` and `maxSize` come from the field
the file is for, and they can only narrow what the server accepts; see
"Photographs and files".

Responses share one envelope:

```json
{ "data": { }, "meta": { } }
```

Errors are standard `WP_Error` responses carrying a machine-readable `code`, a
message written for a person, an HTTP `status` and, for validation failures, a
`fields` map of field key to message.

These codes are new in 1.2, beyond the save-pipeline codes listed under "One
save, checked whole":

| Code | Status | When |
| --- | --- | --- |
| `kzsm_saved_not_shown` | 500 | The change was made, but building the answer failed, for example because another plugin's filter threw inside a presenter. The client should treat it as saved and read the object again rather than retry: a repeated order note emails the customer twice. Used after an order status change, an order note, and creating or saving a coupon; the portal's order and coupon screens handle it that way. |
| `kzsm_order_status_refused` | 422 | The order kept its status: WooCommerce or a plugin refused the change. WooCommerce has added a note to the order saying why, and it may already have run the status-change hooks, adjusting stock or emailing the customer. |
| `kzsm_order_not_found` | 404 | Not new, but it now also answers for an order in any status the lists do not show: trashed, a checkout draft, the `auto-draft` wp-admin leaves behind, or a status whose plugin has gone. |
| `kzsm_upload_too_large` | 400 | The upload was larger than the server accepts or the field allows, including a body so large that PHP discarded it before WordPress saw it. The message names the limit. |
| `kzsm_upload_wrong_type` | 400 | The file's name or content is not a type this kind of upload accepts. |
| `kzsm_upload_failed` | 400 | WordPress could not store the file for a reason the person cannot fix, or the upload did not fully arrive. |
| `kzsm_product_not_copyable` | 422 | Only simple products can be duplicated here. |
| `kzsm_attributes_conflict` | 409 | An option-set save came from a screen opened before somebody else changed the sets. |
| `kzsm_variations_elsewhere` | 409 | The product's type is built on a product with variations, such as a variable subscription, and its variations are edited in that plugin's screens. |

Two codes share status 409 but ask for different things. `kzsm_product_conflict`
means somebody else saved the product, and a reload helps.
`kzsm_product_type_unavailable` means the plugin behind the product's type is not
running, and a reload does not help. A client should title a 409 by its code, not
by its status; the portal's own editor does.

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
The order routes still pass the order's id, so the `kanzoo_store_manager_can`
filter can restrict orders one by one.

Every action first requires portal access. After that:

| Action | With no id | With an id |
| --- | --- | --- |
| `dashboard.view`, `account.view`, `account.edit` | allowed | — |
| `products.read` | `edit_products` | — |
| `products.create` | `publish_products` | — |
| `products.edit` | `edit_products` | `edit_post` on the product |
| `products.delete` | `delete_products` | `delete_post` on the product |
| `inventory.read` | `edit_products` | — |
| `inventory.edit` | `edit_products` | `edit_post` on the product |
| `orders.read`, `orders.edit` | `edit_shop_orders` | `edit_shop_orders`; the id reaches the filter |
| `coupons.read`, `coupons.edit` | `edit_shop_coupons` | `edit_post` on the coupon |
| `coupons.create` | `publish_shop_coupons` | — |
| `coupons.delete` | `delete_shop_coupons` | `delete_post` on the coupon |
| `reports.view` | `view_woocommerce_reports` | — |
| `media.read`, `media.upload` | `upload_files` | — |
| `media.edit` | `upload_files` | `edit_post` on the attachment, or `upload_files` when the person uploaded it; refused for anything that is not an attachment |
| `settings.manage` | `manage_options` | — |

An action not on the list is refused. `PermissionsTest` pins every row.

`media.edit` exists because describing a photo needs `edit_post` on the
attachment, and WordPress grants that for your own uploads through
`edit_posts`, which the Store Manager role does not hold. So the role could add a
photo and then never describe it. Adding a file and describing it are one job,
so `upload_files` is enough for the person's own uploads. A photo somebody else
uploaded still needs `edit_post` on it, which leaves an administrator's photo as
it is. Every photo record carries `canEdit`, and the editor offers "Describe
this photo" only when it is true.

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
   product object and its lookup tables, so no configuration can reach it. The
   list and its prefixes are compared without regard to case. WordPress looks a
   key up with `meta_key = %s`, and the usual collation of the meta table ignores
   case, so a field named `Total_Sales` would read and write WooCommerce's own
   sales count.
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

#### Field types

A definition with a type not in this table is refused by
`FieldDefinition::from_array()` rather than rendered approximately, because a
half-rendered field that saves an empty value destroys data.

| Type | Drawn as | Stored as |
| --- | --- | --- |
| `text` | Text box; a time box or a colour chooser when `validation.format` says so | Text, tags removed, at most 2,000 characters |
| `textarea` | Text area | Text, at most 10,000 characters; tags removed, or filtered with `wp_kses_post()` when `validation.html` is set |
| `richtext` | The description's formatting editor, or its plain box for content it cannot hand back unchanged | Markup, through `wp_kses_post()` |
| `number` | Number box | The number in plain form, so 3.50 is stored as 3.5 |
| `email`, `url` | Email or address box | The sanitised address |
| `date` | Date box | `Y-m-d` |
| `datetime` | Date and time box | `Y-m-d H:i:s` |
| `select`, `radio` | Drop-down | One of the field's options, or nothing |
| `multiselect`, `checkbox_group` | Checklist | A list of the field's options, at most 100 |
| `checkbox`, `toggle` | Tick box or switch | 1 or 0 |
| `image` | Photo chooser | An attachment id, or nothing |
| `gallery` | Photo grid with move earlier, move later and remove | A list of attachment ids |
| `file` | File chooser: upload, replace, remove, or choose one already in the library | An attachment id, or nothing |

Text over the limit is refused with "Please keep this to N characters or
fewer." rather than cut short. The trim in `FieldSanitizer::sanitize()` is only a
guard for a caller that skips `validate()`. A value cut without a word is how
the end of somebody's care instructions quietly disappears.

An empty image or file field is `''`, never 0. `FieldSanitizer` reads no id, or
an id of 0 or below, as "no file": fine when the field is optional, "Please fill
this in." when it is required. It stores `''`, so the meta provider deletes the
row and ACF clears the field. `FieldValues` reads an empty field back as `''`
too, so the editor compares like with like. Older screens sent 0 when a photo
was removed; the server still accepts that.

A gallery holds at most its owner's `maxItems`, and never more than 100 when no
limit is set. That is the most any list of ids from a request is read to, and it
is high enough that a gallery built in wp-admin is not made unsaveable the first
time somebody reorders it here.

#### Validation rules

A definition's `validation` array can carry these keys. The ACF provider fills
them from ACF's own settings; a field registered in code can set them directly.

| Key | Applies to | Meaning |
| --- | --- | --- |
| `min`, `max` | `number` | Smallest and largest value. |
| `maxLength` | text types | Most characters, within the type's own limit. |
| `pattern` | text types | A regular expression, without delimiters, that the value must match. The class adds its own delimiters, so a pattern cannot carry modifiers. A pattern that does not compile lets every value through: a mistake in a setting should not make a field unsaveable. |
| `message` | with `pattern` | What to say when the pattern does not match. |
| `html` | `textarea` | Keep the markup a post may hold (`wp_kses_post()`) instead of stripping every tag. Set for ACF text areas, which store markup, and not for an administrator's own "Long text" fields. |
| `format` | `text` | `time` or `color`. Decides how the editor draws the box. A `time` value typed as `H:i` is stored as `H:i:s`, the one form a time picker writes. The format itself is checked through `pattern`. |
| `minItems`, `maxItems` | `gallery` | Fewest and most photos. The minimum is checked even when the gallery is emptied, as ACF checks it. |
| `mustBeOn` | `toggle` | The switch has to be on ("Please switch this on."). Set for a required ACF true/false, which ACF itself refuses when left off; for any other switch, off is an answer. |
| `mimeTypes` | `file` | File extensions the field accepts, such as `['pdf', 'docx']`. It can only narrow the site's own list. |
| `maxSize` | `file` | The largest file in bytes. |

#### Fields shown only when another has a value

A definition can carry `conditional`, in ACF's shape: a list of groups, of which
any one may hold, each a list of rules that must all hold.

```php
'conditional' => array(
	array(
		array( 'field' => 'has_warranty', 'operator' => '==', 'value' => '1' ),
	),
),
```

`field` is the key of another field on the same product, as the editor knows it.
The operators are ACF's: `==`, `!=`, `==empty`, `!=empty`, `==contains`,
`!=contains`, `==pattern`, `<` and `>`, each read the way ACF reads it.
`Fields/FieldConditions` holds that reading. A yes-or-no field compares as `1`
or `0` and counts as empty when off. A list equals a value when it holds it, and
`<` and `>` compare a list by its length. `==pattern` is case-insensitive.

`FieldConditions::normalize()` keeps a set of rules whole or not at all. One rule
it cannot read (an unknown operator, a pattern that does not compile, a value
that is not a scalar, or more than 50 rules in all) drops the whole set, and the
field is always shown. Following only part of a set could hide a field in a case
the missing rule would have shown it. A field shown too often costs a moment's
confusion; a field hidden when it should show can never be filled in.

The same rules run twice. `custom-fields.js` evaluates them on every change,
hides a field that does not hold, and hides a section with it when nothing in it
is left. It does not send a hidden field's value, and a change to a hidden field
does not count as unsaved work. It reads the inputs the server will read: a field
that is itself hidden counts as its stored value, since it will not be sent, and
the rules are worked out again until nothing changes; values are compared
trimmed; patterns match case-blind and Unicode-aware (`iu`), as the server's do.

But the browser is not the authority. `FieldValues` works out again which fields
are hidden, from the values the save would leave behind: what was sent, where it
will be written, and what is stored for everything else. A hidden field is
neither required nor written, so a request
that sends an empty value for one cannot delete what it holds. That mirrors ACF,
which leaves a hidden field's value alone when a post is saved.

#### What the editor is sent

Every product and variation response carries its custom fields under four keys,
built by `FieldResponse::for_object()`:

- `customFields`: the definitions, without their `storage`.
- `customFieldSections`: the sections those fields sit in.
- `customFieldValues`: the values by key. Checkboxes and toggles are booleans,
  lists are lists of strings, a gallery is a list of ids, and an empty image or
  file field is `''`.
- `customFieldMedia`: the records the editor draws, by key. An image field has a
  photo record or `null`. A gallery has a list of photo records, in order. A
  file field has a file record or `null`.

A photo record is `id`, `url`, `preview`, `full`, `alt`, `title`, `filename`,
`mime`, `width`, `height`, `uploaded` and `canEdit`. A file record is `id`,
`title`, `filename`, `mime`, `typeLabel` (such as "PDF file"), `size` in bytes,
`sizeLabel`, `url`, `icon` (from `wp_mime_type_icon()`) and `isImage`.

Every stored id gets an entry, in order. An attachment the library can no
longer show (deleted, or not an image where one is expected) is sent as
`{ "id": 123, "missing": true }` rather than left out. The editor saves a gallery
from its records, so an id left out used to be dropped from the gallery the next
time anybody changed it, without a word. Shown, it keeps its place with "This
photo is no longer in your library. Remove it to save changes here." The server
still refuses to save a gallery or photo field holding it, with the message on
the field, so it is removed on purpose or not at all.

If reading the fields throws, all four are empty and `customFieldsUnavailable`
is set; see "How a value gets in and out".

#### Drawing them in the browser

`buildCustomFields( context, record, onChange, options )` in
`assets/js/views/custom-fields.js` draws the sections from that payload and
returns `{ sections, controls, values, isHidden, show }`; `show( key, value )`
puts a value the store now holds in a field's box after a save (see "How a value
gets in and out"). `options.idPrefix`, default
`kzsm-cf-`, starts the id of every control, label and field it draws. A screen
that shows the same fields more than once has to give each set its own prefix:
the variations screen passes `kzsm-v<id>-cf-`. With one prefix for every
variation, a label pointed at the first control in the page with its id, so
clicking a switch in the second variation changed the first, and the first then
saved a value nobody chose for it. `run-custom-fields.js` checks that no id
repeats.

A choice stored before it was taken off a field's list is shown as an extra
entry, "attic (no longer offered)", in a drop-down or a checklist, so it can be
seen and unticked. The server stays strict and accepts only listed choices. A
type the file cannot draw gets its label and "This can only be changed in the
WordPress admin.", registers no control, and its value is never sent, on a new
product or an existing one. The server never offers such a field; this is the
second lock.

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
only when an administrator has ticked it on WooCommerce → Store Manager → Extra fields; the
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
hand under WooCommerce → Store Manager → Extra fields. That screen exists because the obvious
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

Two stored values are left alone, because a flat control written over them would
destroy them:

- **A name ACF uses on this product.** A field group that applies to the
  product (asked by post id, or by post type for a product being created) has a
  field of that name, or ACF has already saved a value under it: ACF stores a
  pointer beside every value, under the same name with an underscore in front,
  holding the field's `field_` key, and the pointer outlives a group that no
  longer applies. Either way the name is not offered here; the ACF field is,
  once approved. The registry keeps the first definition of a key and this
  provider is asked first, so without this rule a text box added by hand under an
  ACF field's name would take the value over and write one string over a
  checkbox list, a gallery or a repeater's row count, on a product ACF had not
  yet saved as much as on one it had. Only groups that apply are asked: the same
  name on posts or pages does not count.
- **A list stored under a single-value field.** The field is shown read-only.

`save_value()` refuses both with `kzsm_field_kept_elsewhere`, for any caller that
reaches a save without asking for the fields first.

The Extra fields table shows a row's storage name, label, kind, choices, section
(Product Details or Additional Information), where it is shown (products, or each
variation) and whether it is read-only. Saving the table lays each submitted row
over the stored row with the same storage name, so anything else a row holds
(a description, a placeholder, `required`, `validation`, `permissions`, set in
code or by an earlier version) survives. A row left without a name is removed,
and a new row starts from the defaults. A stored setting that a drop-down does not
list is offered as it is rather than replaced by the first entry, which is how a
field of an unlisted kind used to become short text. The Read-only box has a
hidden 0 ahead of it, so unticking it takes effect.

The settings screen saves from `Settings::stored()`, the option merged over the
defaults before any filter. `Settings::all()` is that plus the
`kanzoo_store_manager_settings` filter, and it is what everything at runtime
reads. Saving from `all()` wrote whatever a filter added into the stored option on
the next save of any tab, so a field row added through the filter outlived the
code that added it. Every tab with a form, Modules included, also draws that
form from `stored()`.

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

**Types.** The list of ACF types offered, how each is drawn and how each is
stored is in the support matrix in `docs/ACF-SUPPORT.md`. Two rules shape it. A
type the portal cannot hand back exactly as ACF stored it is not offered: a
repeater, flexible content area, relationship, post object, taxonomy field, group
or clone holds structure a flat control cannot represent. And `password` is never
offered at all, whatever its settings: a password field holds a secret, and a
store manager screen is not a place to show or change one. Tabs, messages and
accordions are layout, not values, and are skipped without comment. Everything
else that is not offered is listed on the approval screen with the reason, so an
administrator can see why a field is missing rather than wonder. A type the
provider does not know at all, such as an icon picker another plugin adds, is
named in its reason.

Fields a seamless clone brings into a group are not offered either, even when
their type is. ACF hands them over as though they belonged to the group, under
composite keys and marked `_clone`, but where their values live depends on the
clone's own settings, which the portal does not model. The approval screen lists
them as not available, with the reason, so they cannot be switched on by mistake.

**Stored the way ACF stores it.** A value opened and saved in the portal without
being changed goes back as it was. What that takes, per type:

- A date picker holds `Ymd` (20240131) whatever its display format, and themes
  sort on that. `from_storage()` and `to_storage()` convert to and from the
  `Y-m-d` the date box speaks, for date pickers only, and the check that tells
  ACF's "nothing changed" from a refused write compares in ACF's form. A value
  that is not `Ymd`, such as a date 1.1 stored as `Y-m-d`, is shown as it is and
  put back into ACF's form on its next save.
- A text area carries `validation.html`, so it keeps the markup a post may hold.
  1.1 stripped every tag, and a link became plain words the first time somebody
  corrected a typo.
- A wysiwyg field is `richtext`, drawn with the description's formatting editor.
- A time picker and a colour picker are `text` with `format` and `pattern`: a
  time as hours and minutes, stored with its seconds; a colour as a hex code, or
  `rgba()` when the picker's `enable_opacity` is on. Each has a message showing
  an example.
- A checkbox, a multiple select or a gallery that finds a single value stored
  under it, as a radio changed to checkboxes in ACF does, reads it as a list of
  one. ACF reads it that way (`acf_get_array()`), so its own editor shows the box
  ticked, and read any other way the next save would write a list without it.
- A file field's `mime_types` becomes `mimeTypes`, and its `max_size` (megabytes,
  or with a unit such as `500 KB`) becomes `maxSize` in bytes. A gallery's `min`
  and `max` become `minItems` and `maxItems`.

**Conditional logic.** The provider reads each field's `conditional_logic` and
hands the registry rules in the shape described under "Fields shown only when
another has a value". ACF names the fields a rule depends on by ACF key, which
never reaches the browser, so each rule is rewritten with the name the editor
knows the field by. That is only possible for a field the editor is showing. A
rule about a field it is not showing (one nobody approved, or a type the portal
cannot edit) is decided on the server, against the value stored on this product,
or the field's default when nothing is stored, as ACF reads it, and only the
outcome is kept. A product being created reads the default too, so its form
offers exactly the fields the created product will have. The value itself never
goes to the browser, and since the portal cannot change it, the outcome holds
while the product is open.
A field whose rules can never hold for this product is not offered at all. Rules
the portal cannot follow leave the field always shown: an operator it does not
know, a pattern that does not compile, or a field this product does not have.

`discover()` reports, per field, `conditional` as `''` (no rules), `followed` or
`always`, and the approval screen says which, so an administrator knows whether
the portal will hide the field as ACF does.

`Diagnostics/SiteInspector` reports the ACF groups bound to products and
variations, with each field's key, name, type and whether the editor supports
it.

`discover()` also gives each group `where`, its location rules in ACF's words
(`Integrations/Acf/AcfLocationText::describe`), and `never`, the rule that
keeps it out of the portal on every product, or `''`. `never` is decided only
for rules that depend on where a product is edited (`current_user`,
`post_template`, `page_template`), by ACF's own `acf_match_location_rule`
against each post type the group targets, with the portal answered as the back
end; a group is out only when every one of its rule sets holds such a rule.

`Diagnostics/FieldCheck` answers "why is this field not on this product?" for
the Diagnostics tab, through `GET /diagnostics/fields/{id}`
(`Diagnostics/FieldCheckController`). It runs as a REST request so that it is
outside wp-admin, as the portal is, and it takes what the portal shows from
`FieldValues::payload()` and the registry, so it cannot disagree with the
portal. For every ACF field in a group that applies, or that targets this
product's scope, it gives the first reason in a fixed order: unsupported kind,
reserved name, group does not apply (with the failing rule), not approved,
switched off, name shown by another field, conditions, anything else. It
returns `stored` as `empty` or `value` and never a value. The route needs
`settings.manage` and `edit_post` on the object.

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
- A field its conditions hide is neither required nor written, even when the
  browser sends it.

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

When that happens in answer to a save, the product editor and the variation rows
keep each custom field at what is known of it: the value this save sent, if it
sent one, and otherwise what it held before. They say the save went through but
the extra details could not be read back and may not show what is stored, and ask
for a reload before they are changed again (`customFieldsNotReadBack`). Taking
the missing values as empty would mark the screen unsaved straight after "Product
saved." and send every filled-in field again with the next save of anything.

After a save that could read them back, the editors adopt what the store kept as
each field's value and call `show( key, value )`, which `buildCustomFields()`
returns, to put it in the box. That happens only where the stored value differs
from what is on screen and nothing was typed in that field during the save. A
value changed in wp-admin, which a price save here does not touch, then shows,
rather than the box still offering the old value for somebody to type over.
`show()` redraws a box that holds one value: a text box, a drop-down, a date, a
switch. Photos, files, lists and formatted text keep what they show; their value
is still adopted.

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

**The percentage ceiling applies to what the coupon ends up with.** The editor
sends only what changed, so switching a coupon worth 150 off to a percentage
sends the kind and not the amount. WooCommerce stores that pair, then refuses the
amount the next time it loads the coupon and uses nought instead: the coupon
becomes 0% off everywhere, checkout included. `CouponWriter` checks the kind and
amount the save would leave, whichever of them was sent, and puts the error on
`amount`, the number that has to change.

**Amounts are read the way prices are.** The amount and the spend limits all go
through `Validator::to_price()`, which uses WooCommerce's own decimal formatter,
so a store that writes prices with a decimal comma can type `50,5`. The spend
limits are compared as numbers after that, so `50,5` against `20` is caught.

**Restriction lists hold what they say.** Each new entry in the product lists must
be a product or a variation, and each new entry in the category lists a product
category, with the error on that list. Without that a crafted request could name
a page, an order or a tag, and the coupon would quietly apply to nothing. Entries
the coupon already holds are left alone, even if what they name has since been
deleted: the editor still shows them, and refusing them would refuse every later
change to the list over something the person did not do. A list holds at most
100 entries.

**Expiry is the last day the coupon works.** WooCommerce stores the moment a
coupon stops, and checkout refuses it once the clock has passed that moment. A
bare date is read as midnight at the start of that day in the store's timezone;
wp-admin says so under its own box ("The coupon will expire at 00:00:00 of this
date"). The editor asks for the last day the coupon works, so `CouponExpiry`
translates at the boundary, in both directions:

- `to_stored()` stores the start of the day after the last day, on the store's
  clock. The following day's date is found on a UTC calendar, which has no clock
  changes, and only its midnight is placed in the store's timezone, so a day the
  clocks change is still a whole day. Where the clocks go forward at midnight,
  as in Chile, Lebanon or Cuba, that midnight does not exist and PHP moves it to
  one o'clock. Placed first and then moved on by a day, it kept the one o'clock:
  the coupon worked an hour into the next day, and the editor showed that day as
  its last.
- `to_last_day()` shows the day on which the stored moment falls, less a second.
  A coupon stopping at midnight shows the day before. A moment part-way through a
  day, which the WooCommerce API can store, shows that day, because the coupon
  still works for part of it.

`expiresOn` in the payload therefore means the last working day, and the list's
column is headed "Last day". Whether a coupon has expired is compared exactly as
checkout compares it: the current time against the stored moment.

A coupon made in wp-admin stops at the start of the date typed there, so the
portal shows the day before, which is its real last day. Coupons saved by the
portal before 1.2 stored the typed date the same way, stopped a day early, and
now show one day earlier than was typed. Nothing is migrated, because they
cannot be told apart from coupons made in wp-admin.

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
- With a search, ids first. On the posts engine that is `search_orders()` on the
  order data store, declared in `WC_Order_Data_Store_Interface`, and the only
  search there that reads an order's details. It has no order of its own and
  returns ids as its queries found them, often oldest first, so the portal sorts
  them highest first before the cap: post ids only grow, so the orders kept are
  the most recent. On the order tables,
  `OrdersTableDataStore::search_orders()` is only `wc_get_orders()` with a search
  term and no limit, so it returns WooCommerce's default page of ten: a search
  that matched twenty-five orders showed ten and did not say it had stopped. There
  the portal makes that query itself, with `'return' => 'ids'`, a limit of
  `OrderQuery::MAX_SEARCH_RESULTS + 1` (501) and newest first, so it can tell a
  complete search from a cut-off one and what falls past the cap is the oldest.
  The query also carries the list's statuses and the date range asked for, so
  the cap counts only orders the list could show: a common word narrowed to "On
  hold" finds the on-hold matches, however many newer orders in other statuses
  match the word. It then runs WooCommerce's own `woocommerce_cot_shop_order_search_results`
  filter over the ids, as `search_orders()` does, so a plugin that adds matches
  to an order search still adds them. Which engine is in use is asked of
  `OrderUtil::custom_orders_table_usage_is_enabled()`, guarded with
  `class_exists()`.

A search returns ids and nothing else, so filtering, ordering and paging happen
in PHP. That is why searching is capped at 500, and `meta.truncated` (with
`meta.searchCap`) says when it hit the cap rather than serving a count that
quietly stops there. The status and date filters are applied in PHP as well, for
the posts engine and for ids a plugin adds through WooCommerce's filter. On the
posts engine they are applied after the cap, so a narrowed search there still
considers only the newest 500 matches for the word.

**Which orders are listed.** `OrderQuery::HIDDEN_STATUSES` is `trash` and
`checkout-draft`. A trashed order is on its way out, and a checkout draft is a
basket the block checkout is still filling in, not an order anybody placed.
`OrderQuery::listed_statuses()` is WooCommerce's `wc_get_order_statuses()` less
those two, and every list passes it to WooCommerce rather than relying on each
engine's default, because the defaults differ: the posts engine's includes
checkout drafts. The Orders screen, its search, the dashboard's recent orders and
a customer's order list all use it, so no row opens to "not found". The status
filter in `/orders/options` does not offer either status.

The same list decides which orders open. An order whose status is not in
`listed_statuses()` answers 404, whether it is trashed, a checkout draft, the
`auto-draft` wp-admin leaves when somebody starts a new order and walks away, or
an order left in a status whose plugin has gone. Without that, a request without
a version token could move an `auto-draft` to processing and fire WooCommerce's
new-order email and stock hooks for an order nobody placed. A status a plugin
registers is in the list, so its orders still open.

`WC_Order_Query` has no `search` argument, the same trap `wc_get_products()`
has. Passing one does nothing and returns everything.

Authorisation uses the plural, non-meta capability on purpose. Under HPOS,
`map_meta_cap()` on `edit_shop_order` with an id can resolve to `do_not_allow`
on some WooCommerce versions, so an object-level check would refuse somebody who
plainly has permission — and only on the engine that is harder to test.
`edit_shop_orders` behaves identically under both. The routes still pass the id
through `permission_for_object()`, so the `kanzoo_store_manager_can` filter sees
which order is being read or changed. Object validity is enforced separately:
the order must load, be of type `shop_order`, which also stops an id reaching a
refund, and be in a status the lists show. Anything else is the same 404
`kzsm_order_not_found` as a missing order, so a crafted request cannot move a
trashed order or a draft to processing.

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

`update_status()`'s answer cannot be trusted to say whether the change was
stored. It answers false only when something throws outside the save, such as a
handler of the manual status-change action. An exception from the save itself,
from a plugin refusing the change in a save hook or from the database, is caught
inside WooCommerce's own `save()`: it adds an "Error saving order" note, fires the
status-change hooks anyway, and `update_status()` answers true, with the copy in
hand carrying the new status although nothing was stored. So `OrderWriter`
records the status before the change and reads the order back afterwards. False,
or a stored status still the same as before, is a 422
`kzsm_order_status_refused`. It compares with the old status, not the one asked
for, because a store that moves an order on from a status hook, processing
straight to completed, did accept the change. The message says the order kept its
status, that its note says why, and that the store may already have adjusted
stock or emailed the customer, since WooCommerce fires those hooks before anyone
can know the save failed. It is not a 409, which the order screen titles as
somebody else's change.

After a status change or a note, the order is read back to answer. If that read
throws, the change has already been made, so the answer is
`kzsm_saved_not_shown`, not an error inviting a retry: trying a customer note
again would email the customer twice. The order screen then reads the order
again itself. If that works it shows the order and says "Order updated." or
"Note added."; if not, the server's message stays on the page as a notice rather
than an error. After a note the box is emptied and "send to customer" unticked
either way, so nothing is left to send twice. The coupon editor treats the same
answer as saved too: it reads an edited coupon afresh, and after a create it goes
to the list, since the answer does not carry the new coupon's id.

### Stock

`modules/Inventory/` pages over **products**, not over products and variations
mixed together, for two reasons. A variation carries its own `post_author` —
WooCommerce sets it to whoever created the variation — so asking WordPress
whether a variation is editable answers a question about the wrong object;
permission on a variation belongs to its parent, and `InventoryController`
resolves it that way. And a page of twenty rows that sometimes means twenty
products and sometimes one product's twenty variations is a page nobody can
reason about.

**Where the number lives.** A product with variations can count stock itself.
Then every variation that does not count its own draws on the product's number,
and WooCommerce reports that variation's `manage_stock` as `'parent'` in view
context. Or the product leaves counting to its variations, and its own
availability is worked out from theirs. Each stock line shows the number where
WooCommerce keeps it, and nowhere else:

- A product line has `holdsStock` when it counts its own stock and its type has
  stock (`ProductTypes::supports()`), or when it does not count and its type lets
  availability be set by hand.
- A variation line has `holdsStock` unless it draws on its product's number.
- A product line without controls carries `stockNote`, so the screen can say
  why: `variations` (stock is on each variation below), `noVariations` (none
  created yet), `external` (sold on another website), `grouped` (kept on each
  product in the group) or `none`.

The variations screen reads a variation's stock fields in edit context, its own
values. In view context WooCommerce answers with the product's quantity and
backorder setting while the variation draws on the product, and reports counting
as `'parent'`, which reads as true. So 1.1 showed the product's number with
"count stock" switched on, and a save wrote it onto the variation, where
WooCommerce never reads it. Now `manageStock` is true only when the variation
counts its own, and `stockFromParent` says the product counts stock. The editor
then shows "Stock is counted on the product", keeps the switch that gives the
variation a count of its own, and never sends a stock field the switch has
hidden.

**What a stock save may write.** The writers refuse, with a reason on the field,
rather than write something WooCommerce would reject, clear or ignore:

- A field the kind of product does not own, with the reason
  `ProductTypes::refusal()` gives. An external product's stock cannot change, a
  grouped product has none, and a product with variations works its availability
  out from them.
- Stock sent to an item that is not counting any: "Turn on stock counting for
  this item first." WooCommerce would clear the quantity, backorder setting and
  threshold on save, and the save would be reported as done.
- A quantity, backorder setting or availability sent to a variation drawing on
  its product: "This item's stock is counted on the product. Change it there."
  The variation's own low-stock threshold stays writable, because WooCommerce
  reads it first even while the variation draws on the product.

`ProductTypes::stock_refusals()` makes the last two checks for both
`InventoryWriter` and `VariationWriter`. It checks the counting state the save
would leave behind, so a request that also switches counting on is accepted. A
`WC_Data_Exception` from a setter becomes a field error, "That cannot be changed
on this item.", never a 500. And a stock save of a product, like any product save,
first checks `ProductWriter::assert_type_is_intact()`, so a product whose type's
plugin is switched off is refused rather than saved as simple.

**One range everywhere.** `Validator::STOCK_MIN` is -1,000,000 and
`Validator::STOCK_MAX` is 100,000,000. The product editor, the variations screen
and the stock screen all check quantities against them with
`Validator::is_stock_quantity()`, and say "Please enter a whole number from
-1,000,000 to 100,000,000." A low-stock threshold runs from 0 to `STOCK_MAX`. They
used to disagree, so a quantity the editor saved could not be saved from the stock
screen. The variations screen also checks a backorder setting and an availability
against `wc_get_product_backorder_options()` and
`wc_get_product_stock_status_options()`, as the product editor does; WooCommerce's
backorder setter takes any string.

**The filters and the dashboard.** The stock filter reaches into the variations,
with an `EXISTS` subquery over the product and its `product_variation` children.
Variations do appear in `wc_product_meta_lookup`: the variation data store does
not override `handle_updated_props()`, so it inherits the base one, which writes
the lookup row keyed by the variation's own id. But WooCommerce writes no quantity
to that table for anything not counting stock of its own, and that covers two
things that are counted: a product with variations that leaves counting to them,
and a variation drawing on its product's number. So:

- "Not counted" lets a product's own row speak for it only when it has no
  variations, and a variation's row only when its product does not count stock
  either.
- "Running low" resolves the threshold as `wc_get_low_stock_amount()` does, and as
  the line's own badge does: the item's, then its product's, then the store's. Its
  floor is the store's "no longer in stock" amount, so the screen agrees with
  WooCommerce's low-stock emails.
- The dashboard counts each alert once, on the row that holds the stock. It
  leaves out a product with variations that is not counting and a variation whose
  product is, so a product with three sold-out sizes is three alerts, not four.
  Its "running low" uses the same threshold chain.
- Both sorts break ties on the id, so two products with the same name cannot
  repeat or go missing across pages.
- `ProductQuery::search_condition()` matches a product's name, its code, or one of
  its variations' codes, and the Products list, its export and the stock screen
  share it, so a code finds the same product on all three.

`StockQueriesTest` runs this SQL against SQLite, over the posts, post meta and
lookup tables laid out as WordPress and WooCommerce lay them out. Every value
still goes through `$wpdb->prepare()`.

**Saving.** `InventoryWriter::MANAGED` is four fields long, and that is the point —
this screen is used with a tablet on a shop floor, so nothing else about a product
should be reachable from it.

Its conflict check is stricter than the product editor's: **any** difference in
the version token refuses the save, rather than only one that touches stock.
Every field this writer sets is a stock field, and a sale moves stock:
`wc_update_product_stock()` writes the new quantity and then saves the product.
A stock take that silently undoes three sales made while the tablet was open is
worse than one that asks the person to look again.

`InventoryWriter::update()` reads the product or variation back after saving it,
as the product editor's writer does. WooCommerce writes the new modified time to
the database, not to the object it saved, so a version taken from that object
would refuse the next save as somebody else's change. `PATCH /inventory/{id}`
answers with that fresh record.

Both stock routes refuse a trashed product, and a variation whose product is in
the trash, with 404 `kzsm_product_not_found`, as the product and variation routes
do. Nothing lists them, and a stock count is no reason to change one.

`POST /inventory/batch` takes at most 100 items and saves products before
variations, each group in the order it was sent. Saving a variation re-syncs, and
so saves, its product, which moves the product's version on; a product counting
its own stock, taken after one of its variations in the same batch, would
otherwise be refused as changed by somebody else. A refused line's `message` is
the reason given against its field, not "check the highlighted fields", which a
stock line has none of. The answer's `rows` are the fresh records of every
product a saved line belongs to. The screen takes those on, for the lines that
saved and the untouched lines beside them, so the next change to one is not
refused as somebody else's.

The screen keeps the lines waiting to be saved across searches, filters, sorts
and pages. A stock take is done by searching for one label code after another,
and each search used to throw away the count typed before it. A line that comes
back into view shows what was typed, still waiting, and keeps the version it was
typed against, so a sale in between still stops the save. The save bar counts
every line waiting, shown or not, and one press saves them all. Only Discard and
a completed save empty the list. Leaving the screen with lines waiting asks
first, and closing the tab brings up the browser's own warning.

Kept that way, a stock take easily passes a hundred lines, so `inventory.js`
sends them in requests of at most 100 (`BATCH_LIMIT`, matching the server's
cap), one after another, and puts the answers together before reporting. Every
product line goes before any variation line across the requests, for the same
reason the server orders them within one; each waiting line records its product
to make that possible. If a later request fails, what the earlier ones saved is
taken off the list and reported, and the rest keep waiting with the reason shown.

A waiting line carries its state with it wherever it is drawn:

- **Refused.** The refusal, code and message, stays with the line and is shown
  whenever it is drawn, and the summary above the save bar names each refused
  line with its reason, a variation with its product. A line refused as
  `kzsm_stock_conflict` that is drawn again from fresh data says "In the store
  now: 9" beside the count that was typed, and its next save is made against that
  fresh version, so the person has seen the current number before saving over
  it. A line on screen when it was refused keeps its old version until it is
  drawn again, so saving it unseen is refused again.
- **Retyped during its own save.** It takes the version that save left, from the
  rows sent back, and is compared with the number the save stored. Otherwise the
  save it was part of moved the version on, and every later save of the line was
  refused as somebody else's.
- **No longer applies.** A line that, drawn again, can no longer be changed from
  here, has switched between counting and not counting, or already matches what
  the store holds, stops waiting rather than being sent and refused, or ignored,
  on every save.

**Importing stock from a spreadsheet.** A quantity in the file is the number to
hold, not a change to it, so a sale made between the preview and "Make these
changes" would be written over. The screen sends each row back with
`previewed.stockQuantity`, the quantity its preview showed as current, and
`ProductExport` leaves a row alone, saying so, when the stock is no longer that
number. That includes a row whose preview showed no stock change, where a sale
since would make one. A row sent without `previewed` is applied as before, as a
save without a version token is elsewhere. A row that loses more than one column,
say a quantity for a product that is not counting stock and a price for one whose
price lives on its variations, gets a note naming every reason, each said once.
When the apply refuses a row the
preview had not, the dialog stays open, with a Close button, so the refusal is
seen. A variation's code is reported as belonging to one option of a product, with
where its stock is changed, rather than as unknown. And the product's name is set
only after the permission check, so a file of guessed codes cannot read out the
names of drafts the person may not change.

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
allows it; this one refuses and names the attribute. The guard applies to any
`WC_Product_Variable`, so a type another plugin builds on one, such as a variable
subscription, keeps the option sets its variations use too.

A variation's own attributes are the opposite case. `set_attributes()` on a
variation replaces the whole set, and the variation data store then deletes every
`attribute_*` value the new set leaves out, which is how WooCommerce spells "any".
So a save of `{ "attributes": { "pa_colour": "saffron" } }` on a small indigo
variation used to make it a saffron variation of any size. `VariationWriter` now
lays the submitted values over the variation's stored ones, keys normalised with
`sanitize_title()` as WooCommerce stores them, both when it checks the
combination and when it writes it. An attribute the request does not name keeps
its value; only an explicit empty value means "any". The portal's own screens
always send the whole set, so this matters to other callers.

The check for a duplicate combination runs on every create. A variation created
without naming its options covers every combination, and the check used to run
only when options were named, so two such requests made two identical variations;
WooCommerce has no uniqueness rule of its own. A new variation's fields now always
carry its combination, empty when none was named, in `create()` and in `check()`.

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
row loses the work in the other nineteen and nothing says which row failed. A 409
on a row is titled "Someone else changed this variation" only for
`kzsm_variation_conflict`; any other refusal, such as a variable subscription's
`kzsm_variations_elsewhere`, is titled "That could not be saved" with the server's
own message.

### Photographs and files

`imageId` and `galleryIds` join the product's managed fields and carry ids;
`image` and `gallery` carry the rendered records the editor draws. Keeping the
two apart is what preserves the client's diff — a record it renders is not a
field it writes — and every submitted id is checked to be an image the person may
use, because attachment ids are sequential and not secret.

`includes/Media/` holds the library query, the upload handler and the endpoints.
There is no delete endpoint: the library is shared with the rest of the site, so
an image a store manager has finished with may still be the photo on somebody
else's page. Removing a photo from a product is a product edit.

**Two kinds.** `MediaLibrary` knows `image` and `file`, and it alone decides what
each accepts, so no request parameter can widen it. The list starts from the
site's own `get_allowed_mime_types()`, so a type the site has switched off stays
off. `image` keeps only `image/` types. Both kinds then lose anything a browser or
a server could run from the shop's address: PHP in every spelling, HTML, SVG,
XML and XSL, JavaScript, VBScript, shell, batch and Windows script files, Windows
executables and installers, Java and Flash, CGI, Perl, Python and Ruby, ASP and JSP, and
`.htaccess`. They are refused by extension and by type, even on a site that lets
administrators upload them in wp-admin, because the portal's users are not
administrators. A file field's own `mimeTypes` narrows the list further, and can
never widen it.

A chosen file is checked in `validate_file_ids()` for being an attachment, being
one the person may use (asked first, so a file somebody may not see is not
described), having an extension and a stored type that are both on the list, and
being no larger than the field's `maxSize`.

**Which files a person may use.** `MediaLibrary::may_use()` answers for the
picker's listing, `validate_ids()` and `validate_file_ids()` alike: `read_post`
on the attachment, or else the attachment was uploaded to a product, or to a
variation of one, that the person may edit (`products.edit` through
`Permissions`, so the `kanzoo_store_manager_can` filter still has its say).
`read_post` alone was not enough. WordPress gives an uploaded file the status of
the post it was uploaded to, so a photo an administrator added to a draft product
is as private as the draft, and reading somebody else's needs `edit_others_posts`
or `read_private_posts`, which the Store Manager role does not have. Such a draft
could be opened but never finished: adding one photo sends the whole gallery,
and the save was refused. A file uploaded to somebody else's unpublished page or
post is still refused.

A file field's picker lists every type the field takes, images included, because
a file field accepts images and has no photo picker to fall back on. A field
whose types the site refuses altogether lists nothing, since an empty type list
would ask the query for everything.

**Uploads.** `MediaUploader::handle()` checks `upload_files`, then reads PHP's own
upload error code, the size against `wp_max_upload_size()` and the field's limit,
and the type with `wp_check_filetype_and_ext()`, before WordPress is handed
anything. So "too large", "not a kind of file this store accepts" and "could not
be saved" are each said only when they are true, and a file that could run never
reaches the uploads directory. The upload itself still goes through
`media_handle_upload()`, with the accepted list as its `mimes`. What WordPress
says afterwards is read for size first and type second, and anything else is the
plain "could not be saved". Every upload failure used to be reported as "not an
image", because WordPress gives them all one error code.

Two failures happen before PHP's upload code is set at all. A request body larger
than `post_max_size` is thrown away by PHP, file and form together, so the
endpoint finds no file. When the length the browser declared for the body is over
that limit, `upload_media()` answers `kzsm_upload_too_large` ("That file is too
large. The most this store accepts is 8 MB.", sized from `wp_max_upload_size()`)
rather than "No file was received". The wording is neutral, because the kind of
upload went with the rest of the form. And a web server in front of PHP, such as
nginx with its `client_max_body_size`, can refuse the upload with a 413 and a page
of its own before PHP runs; `media-picker.js` turns a 413 into "That file is too
large for this store to accept. Please choose a smaller one." for the photo
picker and for file fields alike.

**Who sees and describes what.** The picker lists every photo in the library to
somebody who may edit everybody's products (`edit_others_products` or
`edit_others_posts`), because product photos are usually uploaded by whoever set
the shop up and the save path already accepts any photo the person may see.
Anyone else sees their own uploads. The list is read-only, and it leaves out any
upload `may_use()` refuses, which the query alone does not guarantee. The total
it reports still comes from the query, so it can count somebody else's uploads to
unpublished pages or posts that are not listed; counting those exactly would mean
loading the whole library on every page. Describing a photo is checked photo by
photo, with `media.edit`.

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
`\Automattic\WooCommerce\Admin\API\Reports\Revenue\Query` for the sales figures,
and for product performance
`\Automattic\WooCommerce\Admin\API\Reports\GenericQuery` with the `products`
report. Those read the `wc_order_stats` and `wc_order_product_lookup` tables
through WooCommerce's own data stores and filters. That is the same source
WooCommerce Analytics reads, which is the point: the portal must never be a
second opinion about revenue. Nothing here sums order totals itself. The old
`Products\Query` is used only on a WooCommerce too old to have `GenericQuery`:
WooCommerce 9.3 deprecated it, and from 9.3.3 every use writes deprecation
notices to the error log.

Every class is guarded with `class_exists()` and every call is wrapped, because a
site can have the analytics feature switched off. `is_available()` needs
`Revenue\Query` and either product query. When they are missing the screen says
the figures are not available rather than rendering zeroes — "we sold nothing"
and "we cannot tell you" are different sentences, and only one of them is true.

**Which date counts.** WooCommerce Analytics puts an order in a period by its
"Date type" setting, the `woocommerce_date_type` option: the date the order was
placed, paid for or completed. It starts at paid, so an order waiting on a bank
transfer counts on the day the money arrives. The headline payload, and the
dashboard's copy of it, carries `dateBasis` (`placed`, `paid` or `completed`,
from `ReportsPresenter::date_basis()`, falling back to `paid` as WooCommerce does
for a value it does not know), and the screen says "Orders paid for in this
period", "placed" or "completed" to match. Items sold is net of items refunded in
the period, and the gross figure is before refunds as well as discounts; the
hints say both.

**The average order** is WooCommerce's own `avg_order_value`, which the revenue
query asks for alongside its default fields. It averages each order's net total
before refunds. The portal used to divide net sales, which are after refunds, by
orders, so whenever a refund fell in the period the two disagreed: two orders of
100 with one refunded was 100 in Analytics and 50 in the portal. A period with no
orders has no average (`null`), not zero. If a filter takes the figure out of the
answer, net sales over orders stands in.

**The breakdown** explains the sales figure as a sum: before discounts, less
discounts, less refunds, equals sales; plus tax and delivery, equals the total.
Every line is WooCommerce's figure except refunds, which is worked out from the
others: before discounts, less discounts, less sales. From WooCommerce 10.2,
stores on its newer full-refund records report refunds including the tax and
delivery that were refunded, and those already come off the tax and delivery
lines, so WooCommerce's refunds figure would take them off twice. A fully
refunded order of 100 plus 20 tax showed 100 − 0 − 120 = 0. On the older records
the derived line is exactly WooCommerce's refunds figure.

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
anything it could overwrite changed in between (see 3).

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

**3. A sale saves the product.** `wc_update_product_stock()` writes the new
quantity and then calls `save()`, and the data store writes `post_modified` on
every save, whatever changed. A variation's sale also re-syncs its product, and
so saves that too. A token made of the modified time alone would therefore refuse
a price or description edit whenever somebody bought the product while the editor
was open. And an absolute quantity from a form opened ten minutes ago must never
be written over real sales.

Guard: the token has three parts, built by `VersionToken::build()`:
`modifiedTimestamp:stockQuantity:hash`. The hash is the first twelve characters
of an MD5 of every other value the product writer manages, read in edit context:
everything but the quantity and the availability WooCommerce works out from it.
`ProductPresenter::version_token()` and `VariationPresenter::version_token()` list
what each covers. `VersionToken::permits()` decides:

- A save that writes stock (`manageStock`, `stockQuantity` or `stockStatus`) is
  refused whenever anything has moved. A stale quantity written over sales cannot
  be put right afterwards.
- Any other save goes ahead when the time has moved but the hash has not, which
  is what a sale looks like, or when only the quantity has moved.
- A save that also carries custom fields is held to the time, because the hash
  does not cover them. The products endpoint leaves `customFields` in what it
  hands the writer for exactly this; the writer ignores their values.
- A two-part token, from a screen opened before 1.2, is compared exactly as it
  was: on the time, with the quantity allowed to move under a save that does not
  write stock.

The stock screen stays strict, as every field it writes is a stock field.

Two things keep the token honest after a save. The data store writes the new
modified time to the database but not to the object it saved, so every writer,
products, variations and stock alike, reads the object back before its version
is taken; a version from the saved object still carried the old time, and the
next save on that screen was refused as somebody else's. And a save that carries
custom fields and nothing else still saves the product or variation through
WooCommerce. Custom fields are post meta, which leaves the modified time alone, so
without that save the version did not move, and a second screen holding the same
version wrote its own values over the first without a word. The data store writes
nothing but the modified time for a save with no changes, so no stored value is
rewritten.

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

An undone create takes its tags with it. WordPress takes a deleted product's
tags off it but never deletes a tag, even one nothing uses, so a tag typed for a
product that was never made stayed in the store's suggestions for good.
`ProductWriter` remembers, per product id, the tags each create made, and
`discard_created()` deletes the product and then those tags. A tag that already
existed, or that another create made, is left alone. A product kept as a draft
keeps its tags, since it still uses them; and once the product is gone, a tag
that cannot be removed is logged rather than turning the answer into "kept as a
draft".

For an **update**, the custom fields are written first, because they are the
part that can be undone: a product save fires every plugin's hooks and cannot
be taken back, a field value can. If the product then fails to save, the custom
fields are put back, including on a save of custom fields alone, which saves the
product too (see "A sale saves the product"). The answer is either the saved product or an error, and
the error means nothing changed: `kzsm_product_not_saved` for custom fields that
could not be stored. Tags a failed save had created are removed again.
Variations follow the same order, with `kzsm_variation_not_created` and
`kzsm_variation_not_saved`.

An option-set save carries a version too, a fingerprint of the stored option
sets from `AttributePresenter::version()`. The list replaces what is stored, so
a list read before somebody else added a set would delete it; a mismatch is
refused with 409 `kzsm_attributes_conflict`.

Trashed products are not found by any of these routes, nor by the stock routes.
WordPress would let a save publish one straight out of the trash, skipping
`wp_untrash_post()`, which is what restores a product's variations with it.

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

The fields stay editable while a save runs, so the editor remembers what it
sent. When the answer arrives, a field changed again in the meantime keeps its
new value and still counts as a change; every other field adopts what the store
kept. Where the store kept something other than what was sent, the box shows it:
text boxes and lists take the stored value, the stock-counting and
sold-individually switches are set (with the stock controls shown or hidden to
match), the category boxes are ticked as the product was filed, and the tag chips
are redrawn. Otherwise a sale let through by a price save left the stock box at
12 while the store and the version said 11, and a delivery of five typed as 17
was saved over the sale on a version with no reason to object. A list that does
not offer the stored value is left alone rather than blanked. The descriptions
are not redrawn: their editor keeps a copy of its own, and the store only takes
out markup it will not keep.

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
| `kanzoo_store_manager_settings` | Resolved settings, as `Settings::all()` returns them. The settings screen saves from `Settings::stored()`, so nothing this filter adds is ever written to the option. Use WordPress's own `update_option_kzsm_settings` to react to a save. |
| `kanzoo_store_manager_branding` | Branding handed to the portal. |
| `kanzoo_store_manager_strings` | Client-facing strings. |
| `kanzoo_store_manager_navigation` | Sidebar items. |
| `kanzoo_store_manager_bootstrap` | The bootstrap payload. |
| `kanzoo_store_manager_can_access_portal` | Who may open the portal. |
| `kanzoo_store_manager_can` | The result of any authorization check. Receives the object id on every route that carries one, orders and media included. The stock routes ask about `products.edit` on the product, or a variation's parent, from their handler; a customer is not a WordPress object, so there is no id to pass. See "REST endpoints". |
| `kanzoo_store_manager_role_capabilities` | Store Manager role capabilities. |
| `kanzoo_store_manager_block_admin` | Whether this wp-admin request is redirected. |
| `kanzoo_store_manager_allowed_admin_screens` | Admin entry points portal users keep. |
| `kanzoo_store_manager_product_fields` | Custom field definitions. |
| `kanzoo_store_manager_product_field_sections` | Custom field sections. |
| `kanzoo_store_manager_is_reserved_meta_key` | Protect your own internal metadata. The built-in answer ignores case. |

## Known limitations

- **Reports can trail by up to WooCommerce's import interval.** From 10.4 a
  store can import orders into Analytics in scheduled batches, and new stores on
  recent versions do, every twelve hours by default
  (`woocommerce_analytics_import_interval`). The portal reads the same tables as
  Analytics and says how many orders are waiting and how often WooCommerce
  imports. `Modules\Reports\ImportSchedule` reads the schedule the way each
  version decides it: `OrdersScheduler::is_scheduled_import_enabled()` from
  11.0, where it is public; the `analytics-scheduled-import` feature flag and
  the options named by `SCHEDULED_IMPORT_OPTION` and
  `LEGACY_IMMEDIATE_IMPORT_OPTION` in 10.5 to 10.9, where that method is
  private; and `IMMEDIATE_IMPORT_OPTION` in 10.4. It never calls a private
  method: `method_exists()` is true for one and the call throws.
  `ImportScheduleTest` holds each version's shape. The portal does not import
  orders itself.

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
  on exactly the content this is protecting. A `richtext` custom field, such as
  an ACF wysiwyg field, uses the same editor under the same rules, and the server
  still passes what it saves through `wp_kses_post()`.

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
  writer checks that each new entry is a product or variation, or a product
  category, and leaves the entries a coupon already holds alone; see "Coupons,
  and the code that is not unique".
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
- **Field types.** Repeater, flexible content, group, clone, link, map,
  relationship, post object, page link, taxonomy and user fields are not
  editable, and neither are the fields a seamless clone brings into a group. This
  is a decision rather than a gap: each holds structure a flat control cannot
  represent, or lives where the portal cannot tell, and a half-rendered control
  that saves an empty value destroys what was there. A field of an unsupported
  type is hidden rather than shown approximately, and its stored value is never
  written. `docs/ACF-SUPPORT.md` has the full list for ACF.
- **Conditional logic follows ACF's operators and nothing else.** A rule with an
  operator outside ACF's nine, or one that names a field this product does not
  have, leaves the field always shown rather than guessed at. A rule about a
  field the portal does not show is decided from its stored value, or its
  default when nothing is stored, when the product is opened, and holds until it
  is opened again.
- **Custom field sections come from a short list.** An administrator places each
  field in Product Details or Additional Information, and an ACF field may also
  stay in its own group's section. New sections come from the
  `kanzoo_store_manager_product_field_sections` filter, not from the settings
  screen.
- **Images are not edited.** The portal chooses, orders and describes pictures.
  Cropping, rotating and replacing a file are wp-admin's job, and an image
  editor in a frontend portal is a large surface for very little gain. A Store
  Manager describes the photos they uploaded; a photo somebody else uploaded is
  described in wp-admin, unless the person may edit it there too.
- **Third-party field systems.** Meta Box, Pods, JetEngine, Toolset, CMB2 and
  Carbon Fields are detected and reported, but no provider exists for them yet.
  Their fields are not editable from the portal and their data is untouched.
- **The portal document does not run `wp_head()` or `wp_footer()`.** That is the
  design. A plugin that expects to inject frontend assets everywhere will not
  run inside the portal; use `kanzoo_store_manager_head` and
  `kanzoo_store_manager_footer`.
