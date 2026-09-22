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
  Rest/                    REST server, controller base, session endpoint
  Support/                 Logging

modules/                   Kanzoo\StoreManager\Modules\
  ModuleInterface.php      What a portal section declares
  AbstractModule.php       Defaults
  ModuleRegistry.php       Navigation, routing and availability
  Dashboard/               Dashboard module, service, controller
  Account/                 Account module, service, controller

templates/                 app.php (shell), denied.php
assets/css/app.css         Design system
assets/js/                 core/, ui/, views/, app.js, admin.js
assets/icons/sprite.svg    Icon set
languages/                 Translation template
tests/                     Unit tests and WordPress stubs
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
| `/manage/account/` | Account |
| anything else | Not found (HTTP 404, portal shell) |

Later phases add `/manage/products/`, `/manage/products/new/`,
`/manage/products/{id}/`, `/manage/inventory/`, `/manage/orders/`,
`/manage/orders/{id}/`, `/manage/coupons/`, `/manage/coupons/new/`,
`/manage/coupons/{id}/` and `/manage/reports/`.

### REST endpoints

Namespace: `/wp-json/kanzoo-store-manager/v1/`

| Method | Route | Action checked |
| --- | --- | --- |
| `GET` | `/session` | `dashboard.view` |
| `GET` | `/dashboard` | `dashboard.view` |
| `GET` | `/profile` | `account.view` |
| `PATCH`, `PUT`, `POST` | `/profile` | `account.edit` |
| `POST` | `/profile/password` | `account.edit` |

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
   approved, never because it exists. `ReservedKeys` additionally refuses
   WordPress and WooCommerce internals (`_edit_lock`, `_edit_last`,
   `_thumbnail_id`, `_product_version`, `_wp_old_slug`, `_wp_attachment*`,
   `_transient_*`, `_product_attributes`, `total_sales` and others) even if
   something tries to register them.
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

### ACF integration

Planned for Phase 3, on the contract above. The rules it will follow:

- Read and write through `get_field()` / `update_field()` **by field key**,
  never by field name. Writing by name loses ACF's field reference meta and
  breaks the site's frontend rendering of that field.
- Discover groups with `acf_get_field_groups()` and fields with
  `acf_get_fields()`, filtered to groups whose location rules target `product`
  or `product_variation`.
- Field types the editor cannot render are surfaced read-only or not at all.
  Their stored values are never written.

`Diagnostics/SiteInspector` already reports the ACF groups bound to products and
variations, with each field's key, name, type and whether the editor supports
it, so this work can be planned against the real site.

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

- **Phase 1 scope.** Products, inventory, orders, coupons and reports are not
  implemented yet. Their sections are not registered, so they are absent from
  navigation rather than present and empty.
- **No revenue metrics yet.** The dashboard shows operational counts only.
  Sales, net sales, average order value and date ranges arrive in Phase 8, built
  on WooCommerce's own reporting data so the figures match what WooCommerce
  reports elsewhere.
- **Field types.** Repeater, flexible content, relationship, post object,
  taxonomy selector, colour and group fields are not editable. The architecture
  accommodates them; they are not implemented, and a field of an unsupported
  type is hidden rather than shown approximately.
- **Third-party field systems.** Meta Box, Pods, JetEngine, Toolset, CMB2 and
  Carbon Fields are detected and reported, but no provider exists for them yet.
  Their fields are not editable from the portal and their data is untouched.
- **The portal document does not run `wp_head()` or `wp_footer()`.** That is the
  design. A plugin that expects to inject frontend assets everywhere will not
  run inside the portal; use `kanzoo_store_manager_head` and
  `kanzoo_store_manager_footer`.
- **Confirmation dialogs.** `assets/js/ui/modal.js` is a design-system primitive
  with no consumer yet; the first destructive action that uses it lands in
  Phase 2.
