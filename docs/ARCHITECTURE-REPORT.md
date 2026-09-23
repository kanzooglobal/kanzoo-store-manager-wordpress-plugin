# Kanzoo Store Manager — Architecture Report

**Status:** Pre-implementation report, produced before Phase 1.
**Date:** 2026-09-22
**Author:** Engineering

> **This document is a record of what was decided before the code existed, and
> it has deliberately not been rewritten to match what was built.** Its value is
> as the reasoning at the time; edited into agreement with the finished plugin it
> would only ever confirm itself.
>
> Where it predicted something that turned out differently, the difference is
> recorded in [§23](#23-what-actually-happened) rather than quietly corrected
> above. Read the risk tables in §19–21 as forecasts; read §23 for what the
> forecast got wrong, including what version 1.2 changed. `docs/DEVELOPER.md`
> describes the plugin as it is.

---

## 0. Inspection preamble — what could and could not be inspected

The specification requires inspecting the existing WordPress/WooCommerce project
before writing code. That inspection was performed, and the result is itself the
single most important architectural finding:

**There is no WordPress installation in this repository or in this environment.**

Verified facts:

| Check | Result |
| --- | --- |
| Repository contents | Empty (`.git` only, zero commits, no remote branches) |
| `wp-config.php` / `wp-load.php` anywhere on disk | Not found |
| WP-CLI | Not installed |
| PHP runtime available | 8.4.19 (CLI) |
| Node / npm available | 22.22.2 / 10.9.7 |
| Composer available | Yes |
| `wordpress.org` / `downloads.wordpress.org` reachable | **No** — blocked by egress policy |
| `repo.packagist.org` reachable | Yes |

So this repository is a **standalone plugin repository**, not a site repository.
The target site (its theme, its plugins, its ACF groups, its product meta) is not
present and cannot be downloaded from here.

### Consequence for the design — this is not a blocker, it changes the design

The specification's instructions "do not guess field storage" and "inspect the
code that owns each important custom product field" remain binding. Because the
site cannot be inspected *from here*, the obligation is discharged by moving the
inspection **into the plugin, to run on the live site**:

1. The plugin ships a **Site Inspection / Diagnostics** service
   (`includes/Diagnostics/SiteInspector.php`) that runs inside the real
   WordPress install and reports exactly the inventory the specification asks
   for: WP/WooCommerce/PHP versions, HPOS status, active theme and child theme,
   active plugins, registered product types, product taxonomies, detected
   custom-field frameworks (ACF/ACF Pro, Meta Box, Pods, JetEngine, Toolset,
   CMB2, Carbon Fields), ACF field groups bound to products and variations,
   registered roles and capabilities, and REST namespaces in use.
2. **No product custom field is client-editable until an administrator approves
   it.** Discovery produces *candidates*; an explicit allow-list produces
   *editable fields*. Nothing is ever editable merely because it exists in
   `postmeta`.
3. Every read and write of a custom field goes through a **provider** that owns
   that field's storage semantics. The plugin never writes `update_post_meta()`
   against a field owned by ACF or by a third-party plugin.

This satisfies §3, §17, §21, §22 and §23 without guessing, and it produces real
inspection data on the real site during Phase 3 planning rather than fabricated
assumptions now.

### Compatibility targets chosen in the absence of a known site

Because the runtime environment is unknown, the plugin targets the broad,
currently-supported matrix and **checks at runtime rather than assuming**:

| Component | Minimum | Rationale |
| --- | --- | --- |
| PHP | 7.4 | Lowest version still common on managed WordPress hosting; the plugin avoids PHP 8-only syntax (no `mixed` return types, no enums, no constructor promotion, no `match`) so it cannot fatally error on an older host. Runs cleanly on 8.0–8.4. |
| WordPress | 6.0 | Rewrite/REST/media APIs used here are all stable at 6.0. Avoids relying on `wp_enqueue_script_module` (6.5+). |
| WooCommerce | 7.1 | First release with the HPOS-safe `OrderUtil` helper and stable `wc_get_orders()` behaviour across both storage engines. |

All three are verified at load time by `includes/Requirements.php`; the plugin
self-deactivates its runtime behaviour and shows an admin notice rather than
fatally erroring.

---

## 1. Existing architecture summary

None. Greenfield. There is no theme, child theme, build tool, CSS framework,
JavaScript framework, custom table, custom REST namespace, AJAX handler or
product-save hook in this repository to be compatible with or to avoid breaking.

Everything below is therefore a *recommendation constrained by the unknown*: the
plugin must be defensive, must detect rather than assume, and must never take
ownership of data it did not create.

## 2. WooCommerce version and compatibility considerations

- Declare `WC requires at least: 7.1` and `WC tested up to:` in the plugin
  header so WooCommerce's own compatibility screen reports correctly.
- Declare HPOS compatibility explicitly via
  `FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true )`
  on `before_woocommerce_init`. Without this declaration WooCommerce flags the
  plugin as incompatible and can refuse to enable HPOS on the site.
- Declare Cart/Checkout Blocks compatibility as `true` as well — the plugin
  touches neither cart nor checkout, so it is trivially compatible, and an
  undeclared plugin shows a scary warning to the site owner.
- Use only `wc_get_products()` / `wc_get_orders()` / CRUD objects. Never
  `WP_Query` against `shop_order`, never direct SQL against `wp_postmeta` for
  order data.

## 3. HPOS status

Unknown and irrelevant to correctness **by design**: the plugin must work
identically under both storage engines. The rules adopted:

- Order reads: `wc_get_orders()` and `wc_get_order()` only.
- Order writes: `WC_Order` CRUD (`$order->set_status()`, `$order->save()`).
- Order counts: `wc_get_orders()` with `'return' => 'ids'`, `'limit' => -1`
  only where bounded, otherwise paginated counts via `'paginate' => true`.
- HPOS state is *reported* by the diagnostics screen
  (`OrderUtil::custom_orders_table_usage_is_enabled()`), guarded by
  `class_exists()` so older WooCommerce does not fatal.

## 4. Existing product types

Unknown. The plugin therefore reads the live list from
`wc_get_product_types()` rather than hard-coding `simple|variable|grouped|external`,
so third-party product types (bookings, subscriptions, memberships) appear in the
editor's type list instead of being silently dropped. Types the editor cannot
safely edit are shown read-only rather than converted — converting an unknown
product type to `simple` on save would destroy data.

## 5. Existing custom field systems

Unknown. Detection is performed at runtime for: ACF and ACF Pro (`acf_get_field_groups`),
Meta Box (`rwmb_meta`), Pods, JetEngine, Toolset Types, CMB2 and Carbon Fields.
The provider architecture (§15 below) exists precisely so that the answer can be
"several of them at once".

## 6. Existing product custom fields discovered

None discoverable from here. Discovery runs on the live site via the diagnostics
service and is reported to the administrator as **candidates requiring approval**.

## 7. Existing variation custom fields discovered

Same as §6. Variation-scope fields are tracked as a separate scope
(`scope: 'variation'`) from the outset so that Phase 4 does not need a data
migration.

## 8. Existing custom taxonomies

Unknown. The plugin reads product taxonomies from
`get_object_taxonomies( 'product', 'objects' )` and exposes `product_cat` and
`product_tag` in Phase 2. Other public product taxonomies become available
through the same approval mechanism as custom fields — never automatically.

## 9. Existing role/capability structure

Unknown. The plugin adds, and never modifies existing roles destructively:

- A dedicated role `kzsm_store_manager` ("Store Manager").
- A dedicated gate capability `kzsm_access_manager`, granted to that role and to
  `administrator`. Portal access is gated on this capability, never on a role
  name, so site owners can grant portal access to `shop_manager` or to a custom
  role without editing plugin code.
- Administrators are never modified beyond receiving `kzsm_access_manager`.

Deliberately **not** granted to the Store Manager role: `manage_woocommerce`
(unlocks the entire WooCommerce settings UI), `manage_options`, `edit_users`,
`promote_users`, `install_plugins`, `edit_plugins`, `edit_themes`,
`update_core`, `unfiltered_html`. `view_woocommerce_reports` **is** granted
because the Reports module needs it and it is read-only.

## 10. Existing relevant plugins

Unknown; enumerated at runtime by the diagnostics service, with a curated
"known interactions" list highlighting plugins that own product metadata.

## 11. Existing frontend framework / build stack

None. See §13.

## 12. Recommended plugin architecture

A self-contained, namespaced, modular plugin. No WordPress core, WooCommerce
core or third-party plugin file is ever modified. No theme file is modified; the
portal takes over rendering on its own rewrite route and does not load the theme
template, so it is theme-independent and cannot be broken by a theme update.

- **PSR-4-style autoloader** (`includes/Autoloader.php`) with three prefixes
  mapping `Kanzoo\StoreManager\Modules\` → `modules/`,
  `Kanzoo\StoreManager\Integrations\` → `integrations/`, and
  `Kanzoo\StoreManager\` → `includes/`. No Composer runtime dependency, so the
  plugin installs from a plain zip.
- **Service container** (`includes/Plugin.php`) — a small lazy registry, not a
  DI framework. Premature abstraction is explicitly avoided.
- **Module registry** (`includes/Modules/`) — each functional area is a module
  that declares its id, label, icon, capability, routes and REST controllers.
  Navigation, routing and settings are all derived from the registry, so adding
  Phase 2's Products module is a registration, not an edit to five files.
- **Single responsibility classes.** No god controllers: one REST controller per
  resource, one service per domain concern.

## 13. Recommended frontend architecture

**Vanilla ES modules, no build step.** Justification against the criteria in §69
of the specification:

| Criterion | Assessment |
| --- | --- |
| Existing stack | None to be consistent with. |
| WordPress compatibility | ES modules work on every browser WordPress 6.0 supports; a `type="module"` script tag needs no bundler, no import map and no polyfill. |
| Bundle size | ~60 KB of uncompressed, unminified, readable source across the whole app — smaller than React + ReactDOM before a single line of application code. |
| Maintainability | A WordPress agency can open `assets/js/views/products.js` and edit it. A bundled React app requires npm, a toolchain and a rebuild for a one-line copy change, and ships source the client cannot debug. |
| Developer experience | No `npm install`, no build, no lockfile drift, no supply chain. Edit and reload. |

A deliberately tiny runtime is provided instead of a framework:
`core/store.js` (observable state), `core/dom.js` (element factory + keyed list
reconciliation), `core/router.js` (History API), `core/api.js` (REST client with
nonce handling), and `ui/*` primitives. This is roughly 700 lines and is the
whole "framework".

Rejected: React (bundle size, build step, no existing usage to be consistent
with), a page builder or Elementor dependency (explicitly forbidden), and
restyling wp-admin markup (explicitly forbidden).

## 14. Recommended API strategy

Custom REST endpoints under `kanzoo-store-manager/v1`, not the WooCommerce Store
API and not `wc/v3`.

Rationale: `wc/v3` authenticates with consumer key/secret intended for external
integrations, returns payloads far larger than a table row needs, and has no
concept of "the subset of custom fields an administrator approved". A thin
purpose-built namespace using cookie authentication + `X-WP-Nonce` gives exact
payload control (a product row is ~15 fields, not ~120), exact capability checks
per action, and a stable contract for a future mobile client.

All responses share one envelope shape; all errors are `WP_Error` with an HTTP
status and a machine-readable code, never a raw exception message.

## 15. Custom-field integration strategy

Four layers, deliberately separated (§16 of the specification):

```
definition  → FieldDefinition (normalised schema: key, provider, label, type,
               section, scope, required, default, order, options, validation,
               permissions, readonly, conditional)
rendering   → the frontend renders from the schema; it has no per-field code
validation  → Validator, driven by the schema
persistence → ProductFieldProviderInterface implementation for that field
```

Providers planned: `WooCommerceCoreFieldProvider` (core product properties via
CRUD), `AcfFieldProvider` (`get_field`/`update_field` **by field key**, never by
name, so ACF's own meta/reference pair stays consistent), `NativeMetaFieldProvider`
(explicitly registered plain post meta only), and `VariationFieldProvider`
(variation scope). A `CustomIntegrationFieldProvider` contract is defined for
third-party systems; where a third-party system exposes no safe write API the
field is surfaced **read-only with a documented limitation** rather than written
to.

Two invariants are non-negotiable and are enforced in the persistence layer:

1. **Allow-list only.** `FieldRegistry` resolves the union of
   (a) fields registered in PHP via the `kanzoo_store_manager_product_fields`
   filter and (b) fields an administrator approved in settings. Anything else is
   invisible and unwritable. Internal keys (`_edit_lock`, `_edit_last`,
   `_thumbnail_id`, `_product_version`, `_wp_old_slug`, `_wc_*`, `_wp_*`) are
   additionally denied even if something tries to register them.
2. **Partial-update semantics.** A save applies only the keys present in the
   request payload. Absent keys are never cleared. This is why the product
   endpoints use `PATCH`-style merge semantics on `POST`/`PUT` rather than
   full-document replace, and it is what protects unknown third-party meta.

## 16. Permissions strategy

Server-side, per action, per object. Three concentric checks on every private
endpoint:

1. **Authentication** — a logged-in user (`is_user_logged_in()`), cookie auth
   with a valid `X-WP-Nonce`.
2. **Portal access** — `current_user_can( 'kzsm_access_manager' )` plus the
   user holding at least one role in the administrator-configured allow-list.
3. **Action capability** — the specific WooCommerce capability for the
   operation, resolved through `Permissions::can()`, e.g. `edit_post` against
   *this* product id for an edit, `delete_post` against *this* id for a trash,
   `upload_files` for media, `edit_shop_orders` for order status changes.

Object-level checks use `current_user_can( 'edit_post', $id )` — the meta-cap
form — which is what defeats IDOR; a bare `edit_products` check would let any
store manager edit any object of that type regardless of ownership rules other
plugins impose.

Frontend permission data exists only to hide controls. It is never trusted.

## 17. wp-admin restriction strategy

On `admin_init`, redirect to the portal **only** when all of these hold: the
user can access the portal, the user cannot `manage_options`, the request is not
AJAX (`wp_doing_ajax()`), not REST (`REST_REQUEST`), not cron (`DOING_CRON`),
not WP-CLI, not `admin-post.php`, and the requested screen is not on the
always-allowed list (`admin-ajax.php`, `async-upload.php`, `media-upload.php`,
`admin-post.php`). The feature is administrator-configurable and defaults **on**,
with an explicit documented escape hatch (a constant and a filter) so a site can
never be locked out.

Administrators are never redirected. The admin bar is hidden on the frontend for
portal users who cannot `manage_options`, and never for administrators.

## 18. Media handling strategy

Uploads go through `wp_handle_upload()` + `wp_insert_attachment()` +
`wp_generate_attachment_metadata()` — never `move_uploaded_file()`. Every upload
is gated on `current_user_can( 'upload_files' )`, validated with
`wp_check_filetype_and_ext()` (which inspects real file content, defeating
extension spoofing), and additionally restricted to an image allow-list for
product imagery. `@ini_get('upload_max_filesize')` and WordPress's own
`wp_max_upload_size()` are respected and surfaced in the UI. The WordPress media
modal is **not** used — it would expose the whole library; the portal browses
only attachments the user is allowed to see, paginated.

## 19. Compatibility risks

| Risk | Mitigation |
| --- | --- |
| Permalinks set to "Plain" — no rewrite rules | Detect and fall back to `?kzsm_route=`; warn the administrator. |
| A page or post already occupies the `/manage/` slug | Detect the collision at activation and in diagnostics; the rewrite rule is added with `'top'` priority so the portal wins, and the administrator is told. |
| Another plugin owns a product field we write | Provider architecture + approval allow-list; unknown fields are never written. |
| An unknown product type is edited and coerced to `simple` | Product type is only changed when explicitly submitted; unknown types render read-only. |
| Aggressive full-page caching caching `/manage/` | Send `nocache_headers()` and `Cache-Control: no-store` on portal responses; `DONOTCACHEPAGE` is defined. |
| A security plugin blocks `?kzsm_route=` or REST | Documented in the administrator guide. |
| WooCommerce deactivated while the plugin is active | Requirements gate; portal returns a graceful notice instead of fatal. |

## 20. Security risks

| Risk | Mitigation |
| --- | --- |
| CSRF | REST cookie auth requires `X-WP-Nonce`; the client sends it on every request and refreshes it on 403 `rest_cookie_invalid_nonce`. |
| Stored XSS via custom field values | All output is created with `textContent`/`createElement`, never `innerHTML`, except for rich text which is sanitised server-side with `wp_kses_post()` on save. |
| IDOR | Meta-capability object checks (`edit_post`, `$id`) on every single-object endpoint. |
| Mass assignment | Explicit field allow-lists per endpoint; `register_rest_route` argument schemas with `validate_callback` and `sanitize_callback`; no `$_POST` iteration. |
| Arbitrary meta writes | The denied-key list plus approval allow-list; `NativeMetaFieldProvider` refuses any key starting `_` unless explicitly registered. |
| Privilege escalation | The role never receives `promote_users`, `edit_users`, `manage_options` or `unfiltered_html`; the account endpoint cannot change roles or capabilities. |
| Dangerous uploads / MIME spoofing | `wp_check_filetype_and_ext()` content sniffing + image-only allow-list + `upload_files` capability. |
| Unsafe redirects | `wp_safe_redirect()` everywhere; the login return URL is validated against the portal's own base. |
| Sensitive error leakage | A single error translator maps exceptions to safe client messages; details go to the WooCommerce logger under source `kanzoo-store-manager`. |
| Information disclosure via diagnostics | The diagnostics report requires `manage_options` and is never exposed on the frontend or to store managers. |

## 21. Performance risks

| Risk | Mitigation |
| --- | --- |
| Portal assets loading site-wide | Assets enqueue **only** on the resolved portal route; no `wp_enqueue_scripts` on other pages. |
| N+1 on product/inventory lists | `wc_get_products()` with `'paginate' => true`, bounded `limit`, and a priming pass (`_prime_post_caches`, `update_meta_cache`) before reading rows. |
| Unbounded list responses | Every list endpoint caps `per_page` at 100 server-side regardless of what the client sends. |
| Expensive wildcard SKU search | SKU lookup uses the WooCommerce product data store's indexed lookup where available before falling back to a bounded `LIKE`. |
| Stale inventory from caching | Inventory and stock responses are never cached. Only slow-changing aggregates (dashboard counts) use a short (60s) transient, and stock writes invalidate them. |
| Large JS bundle | No framework, no build; ~60 KB of source, HTTP/2-friendly module graph. |

## 22. Recommended implementation phases

As specified: (1) Foundation, (2) Products foundation, (3) Media + custom fields,
(4) Attributes + variations, (5) Inventory, (6) Orders, (7) Coupons,
(8) Analytics, (9) Branding + settings, (10) Polish.

Deviation from the specification, and why: **module availability is driven by the
registry, not by stub pages.** A module that is not yet implemented is not
registered, so it does not appear in navigation and its route resolves to the
app's "not found" state. The alternative — shipping placeholder screens that say
"coming soon" — would violate the specification's own rule against placeholder
production code and would look broken to a client. Each phase lands as a real,
finished module.

Phase 1 delivers: bootstrap, requirements gate, autoloader, container, module
registry, roles/capabilities, the `/manage/` route, the authentication guard,
wp-admin blocking, the application shell (sidebar, topbar, mobile drawer), the
design system, a **real** dashboard (live WooCommerce counts, recent orders,
inventory alerts, quick actions — no invented metrics), a working Account
module, the REST foundation, the field-provider contracts, the site-inspection
diagnostics screen, and the administrator settings page.

Explicitly **not** in Phase 1, and not stubbed: products, inventory, orders,
coupons and reports screens; sales/revenue metrics and date-range charts
(Phase 8); custom field editing UI (Phase 3).

---

## 23. What actually happened

Written after Phase 10, checked against the code rather than against memory,
and checked again for version 1.2. Most of §19–21 held. The predictions that did
not are here because a reader would otherwise take them as descriptions of the
finished plugin.

### Predictions that held

Rewrite fallback on plain permalinks, slug collision detection,
`DONOTCACHEPAGE` and `Cache-Control: no-store` on portal responses, the
requirements gate, CSRF via `X-WP-Nonce`, explicit field allow-lists, the
reserved-key guard, the role's withheld capabilities, content sniffing of
uploads, `wp_safe_redirect()`, the error translator, administrator-only
diagnostics, portal-only asset loading, cache priming on list reads, the 100-row
server-side page cap, and never caching inventory.

An earlier version of this list also named the provider allow-list, read-only
handling of unknown product types, "no `innerHTML` anywhere", object-level
meta-capability checks and image-only upload sniffing. None of those is true of
1.2 as written; each is explained under "What 1.2 corrected" below.

### Predictions that did not hold

**The client does not refresh the nonce.** §20 says it "refreshes it on 403
`rest_cookie_invalid_nonce`". It does not. It recognises that code as an expired
session and asks the person to sign in again, which is what a rejected nonce
nearly always means; the one place `setNonce()` is called is after a password
change, which rotates the session on purpose. The shipped behaviour is the
better one, but it is not what was predicted.

**There is no 60-second dashboard transient.** §21 says slow-changing aggregates
use one "and stock writes invalidate them". Nothing of the sort was built:
`DashboardService` caches nothing at all, because a stock alert a minute out of
date is a stock alert acted on wrongly, and the invalidation the prediction
relied on is exactly the kind of thing that is wrong in one code path and nobody
notices. The portal's only cache is the five-minute reporting import check,
which costs a count over every order and answers a question that changes over
minutes.

**SKU search is one query, not two.** §21 describes an indexed data-store lookup
"before falling back to a bounded `LIKE`". There is one path: a `LIKE` against
the indexed `sku` column of `wc_product_meta_lookup`, alongside the title. A
leading wildcard cannot use that index, so the risk the row describes is real
and unmitigated. It has not bitten because the search is bounded by the page
size and the lookup table is narrow, and the honest statement is that this is
the first thing to revisit on a very large catalogue.

**The JavaScript was four times the size predicted, and the mitigation was
wrong.** §21 estimated "~60 KB of source" and offered an "HTTP/2-friendly module
graph" as the answer. The source reached 283 KB across 26 modules, and because
every view was imported at the top of `app.js`, all 273 KB of it was fetched to
draw any one screen — the risk this row claimed to have mitigated, in full.
HTTP/2 made it 26 cheap requests instead of 26 expensive ones; it did not make
them unnecessary. What fixed it, in Phase 10, was fetching a screen when it is
opened: 11 modules and 87 KB for the dashboard, with the rest warmed on idle.

Phase 11 took the source from 27 modules to 33, and from 278 KB to 339 KB —
the customers screen, the spreadsheet, the description editor, the picker, the
CSV reader and the order queue. The dashboard still costs 11 modules and 91 KB,
because none of them is on the way to it. That is the point of splitting by
screen rather than by size: the cost of a feature falls on the screen that has
it, and a feature nobody opens costs nothing.

Measuring this needs the idle prefetch held off. On a page this small the
browser goes idle before the first screen has finished drawing, so a naive
measurement catches every prefetched module and reads as though nothing was
split at all.

**`NativeMetaFieldProvider` is called `MetaFieldProvider`.** The class was
renamed during Phase 3 and the report was not. Of the five providers §15 plans,
only two exist: `MetaFieldProvider` and `AcfFieldProvider`. There is no
`WooCommerceCoreFieldProvider`: a product's own properties are written by
`ProductWriter` through WooCommerce's setters, not through the field system.
There is no `VariationFieldProvider`: a variation's fields are the same two
providers asked with `scope: 'variation'`. And there is no
`CustomIntegrationFieldProvider` contract. Meta Box, Pods, JetEngine, Toolset,
CMB2 and Carbon Fields are detected and reported, and a provider for any of them
would implement `ProductFieldProviderInterface`, or `DiscoversFieldsInterface`
if it finds fields for itself.

**Two more names in §12 and §13 do not exist.** The module registry is
`modules/ModuleRegistry.php`, not `includes/Modules/`. And there is no
`core/store.js` and no observable-state module: the client's runtime is
`core/api.js`, `core/dom.js`, `core/router.js`, `core/format.js`,
`core/catalog.js` (reference data fetched once per page load) and a few smaller
modules. With `ui/`, it is about 4,300 lines, not 700.

### A promise that was not kept until now

§19 mitigates "a security plugin blocks `?kzsm_route=` or REST" with
"documented in the administrator guide". It was not, for ten phases. It is now,
under *Restoring access if something goes wrong*.

### What the report did not think of

Three of the defects that cost the most to find were not on any risk list, and
all three were invisible rather than broken:

- **A reset rule out-specifying every component.** `.kzsm-body button` carries a
  class and a type, so it beat every single-class component rule: the label on
  every primary button rendered at 2.3:1 on its own background, and every button
  rendered at the wrong weight. It looked like a design choice.
- **Branding that could make the portal unreadable.** The accent colour was used
  as both a fill and as text, which need different amounts of contrast. The
  shipped default measured 2.2:1 in dark mode.
- **A calendar date read as an instant.** A coupon expiring on the 30th showed
  as the 29th to any store west of UTC.

The pattern is that none of them would ever have produced a bug report. The risk
tables above are all about things that fail loudly. What this build actually
needed, and eventually got, was measurement: contrast ratios read off the
rendered page, module counts read off the network, and dates rendered in three
timezones.

### What 1.2 corrected

Version 1.2 came out of an audit of 1.1.1. Several statements above, and three in
this section's first version, turned out to be untrue of the code.

**There is no editor type list (§4).** Nothing in the portal lists product types
to choose from once a product exists. A product's type is chosen once, when it is
created, from two: `simple` and `variable` (`ProductTypes::CREATABLE`). Types
from other plugins are not read-only either, as this section first claimed. The
editor edits the parts every product has, `ProductTypes` says which parts each
type owns, and a type built on one of WooCommerce's, such as a variable
subscription, is answered for as the type it extends. Only the variation routes
refuse such a type, because its variations carry settings the portal does not
show.

**The type is never submitted (§19).** The mitigation "product type is only
changed when explicitly submitted" describes nothing that exists. `type` is not a
managed field, so no update, import or duplicate can send it, and it is read only
when a product is created. The real guard against WooCommerce saving an unknown
type as `simple` is `ProductWriter::assert_type_is_intact()`. It compares the
stored `product_type` term with the loaded object before a product is saved and
refuses the save when they disagree: in the product editor, and from 1.2 in the
option-set and stock saves too.

**Orders are not checked with a meta capability (§16, §20).** §20's "meta-capability
object checks on every single-object endpoint" was never true of orders. They
are authorised with the plural `edit_shop_orders` on purpose: under HPOS an order
is not a post, and `map_meta_cap()` on a singular order capability can resolve to
`do_not_allow`. Until 1.2 the order routes did not even pass the order's id on, so
a site restricting orders through the `kanzoo_store_manager_can` filter was never
asked about a particular order. They now use `permission_for_object()`. The check
on the order itself is that it loads, is a `shop_order`, and is neither trashed nor
a checkout draft; anything else is answered as not found. Two routes still
authorise without their id, each for a stated reason, and `RouteAuthorisationTest`
fails if any other route does: stock, which checks the product in its handler
because a variation's permission belongs to its parent, and a customer, which is
not a WordPress object at all.

**Order reads and writes (§3).** A status change goes through `update_status()`,
not `set_status()` and `save()`: only `update_status()` fires the transition that
moves stock, emails the customer and writes the order's history. And a search does
not go through `wc_get_orders()` alone. On the posts engine it uses the order data
store's `search_orders()`. On HPOS that method stops at WooCommerce's default page
of ten, so the portal makes the query itself with a limit of 501.

**Uploads are not image-only (§18, §20).** Uploads go through
`media_handle_upload()`, which does what §18 lists in three calls. From 1.2 a
custom field can hold any file: `MediaLibrary` accepts the types the site allows,
less anything a browser or a server could run from the shop's address, narrowed
to the field's own list. The type is checked with `wp_check_filetype_and_ext()`
and the size against `wp_max_upload_size()` before WordPress is handed the file,
so the message says which was wrong. Describing a photo is a new action,
`media.edit`, checked against the attachment.

**There is `innerHTML` (§20, and this section).** The description's formatting
editor, added in 1.1.0, writes markup into its editing surface with `innerHTML`,
and 1.2 gives the same editor to formatted custom fields. In 1.1.0 and 1.1.1 it
also decided whether stored markup was safe by giving it to an element in the
live page, where an image's `onerror` ran as soon as the product was opened.
From 1.2 stored markup is parsed with `DOMParser`, whose documents have no
browsing context, and only content made entirely of the elements and attributes
the editor can hold ever reaches the page. Everything else is still built with
`createElement` and `textContent`.

**Approval came late (§0, §15).** "No product custom field is client-editable
until an administrator approves it" was true only of fields added by hand. Up to
1.1, every ACF field the portal could draw was editable the moment it was attached
to products. From 1.2, fields a provider discovers are shown only once an
administrator approves each one, by ACF's own field key.

**ACF's keys were reachable (§0, §15).** "The plugin never writes
`update_post_meta()` against a field owned by ACF" was not guaranteed: a field
added by hand under an ACF field's name took the value over and wrote one string
over it. From 1.2, `MetaFieldProvider` leaves a key ACF keeps on a product to ACF.
The reserved-key guard is also wider than §15's list: every key starting with an
underscore is refused, and the list is compared without regard to case.

**wp-admin redirects (§17).** The redirect also requires the portal to be switched
on. Before 1.2, a Store Manager was sent to a switched-off portal after signing in
and from every wp-admin screen, and was left with no screen that worked.

**A sale saves the product.** The report never mentions version tokens, but the
ones built in Phase 2 rested on a premise nobody checked: that a sale moves stock
without touching the modified time. It does not. `wc_update_product_stock()`
writes the new quantity and then saves the product, and the data store writes
`post_modified` on every save. So any sale made while the editor was open refused
an unrelated price or description edit. From 1.2 a token carries a hash of
everything else the portal edits, so a save that does not write stock goes ahead
through a sale, and one that does is still refused.
