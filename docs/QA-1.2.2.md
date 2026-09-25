# Kanzoo Store Manager 1.2.2: QA record

What was run for 1.2.2, on what, and with what result. Every number here
comes from a run that actually happened; nothing is carried over from an
earlier version. Kept in the source repository only.

- Plugin code under test: commit `45bbe9c` and later. No file that ships in
  the zip changed after `45bbe9c` except `docs/ADMINISTRATOR.md` and
  `bin/build-zip.sh`'s closing message, which is not shipped.
- Runs made on 2026-09-24 and 2026-09-25.

## 1. What changed in 1.2.2

| Change | Why | Proof |
| --- | --- | --- |
| The main file checks the PHP version before loading anything else | On PHP older than 7.4, reachable only by moving an active site to an older PHP, loading the plugin was a fatal parse error: in the autoloader on PHP 7.0 and older, and on 7.1 to 7.3 in `includes/Requirements.php`, the very file meant to report the problem (41 of the plugin's files use PHP 7.4 syntax) | `tests/rehearsal/old-php.php` on PHP 5.6.40, 7.0.33, 7.1.33, 7.2.34, 7.3.33 (stops with a notice) and 7.4.33 to 8.4.19 (starts). With the check removed: parse error on 7.0, five failed checks on 7.3 |
| `uninstall.php` has no return type | PHP 5.6 and 7.0 could not parse it, so deleting the plugin there was a fatal error | The same rehearsal deletes the plugin on each of those PHPs |
| Install instructions use **Plugins → Add New Plugin → Upload Plugin** | Brief section 5: site owners install the release zip; building belongs in the developer guide | `docs/ADMINISTRATOR.md`, `readme.txt` |

Nothing else in the shipped plugin changed.

## 2. Test inventory

| Suite | Where | Runs in CI job | Size | What it proves |
| --- | --- | --- | --- | --- |
| Unit tests | `tests/unit` (PHPUnit 9.6, WordPress stubbed) | PHP 7.4 … 8.4 | 722 tests, 3,249 assertions | Validation, sanitising, permissions, field registry, text handling with and without mbstring, reports maths, import schedule reading |
| Coding standards | `phpcs.xml.dist` (WordPress, PHPCompatibility for 7.4+) | PHP 7.4 … 8.4 | all PHP files | Style, escaping, prepared SQL, PHP 7.4 compatibility |
| Syntax | `php -l` on 178 PHP files, `node --check` on 33 scripts | PHP 7.4 … 8.4, JavaScript | 211 files | Every file parses |
| Rehearsals | `tests/rehearsal` (stub WordPress, real plugin boot) | PHP 7.4 … 8.4 | 9 scripts | Install, activate, boot with and without WooCommerce, admin and front end, callbacks, translations, uninstall single site and multisite, unsupported PHP |
| No mbstring / ctype | Same rehearsals with both extensions' functions disabled | PHP 7.4 … 8.4 | 4 scripts | The plugin boots and uninstalls without either extension |
| Unsupported PHP | `tests/rehearsal/old-php.php` | PHP 5.6, 7.0, 7.1, 7.2, 7.3 | 1 script | Stops with a notice; uninstall still works |
| Mock browser suites | `tests/browser` (Chromium, mock API) | Browser | 14 suites, 607 checks | Every screen, editors, failures on demand (500, 401, 403, lost connection), conflicts (409), validation (422), stored markup, accessibility with axe in light and dark, keyboard |
| Real-store suites | `tests/integration` (real WordPress, WooCommerce, ACF on SQLite; plugin installed from the zip) | 11 integration jobs | 906 to 908 checks per store; 1,210 with the browser suite | See `tests/integration/README.md` |
| Package | `bin/build-zip.sh` | Installable archive | 1 zip | Only plugin files, all parse, every class loadable, reproducible |

## 3. Results

### Unit, standards, rehearsals

| PHP | Unit tests | Rehearsals (9) | Without mbstring/ctype (4) |
| --- | --- | --- | --- |
| 8.4.19 | 722 passed, 0 failed, 0 skipped (3,249 assertions) | 9 passed | 4 passed |
| 8.3.33 | 722 passed, 0 failed, 0 skipped | 9 passed | — |
| 8.2.34 | 722 passed, 0 failed, 0 skipped | 9 passed | — |
| 8.1.34 | 722 passed, 0 failed, 0 skipped | 9 passed | — |
| 8.0.30 | 722 passed, 0 failed, 0 skipped | 9 passed | — |
| 7.4.33 | 722 passed, 0 failed, 0 skipped | 9 passed | 4 passed |
| 7.3.33, 7.2.34, 7.1.33, 7.0.33, 5.6.40 | not supported | `old-php.php`: stops with a notice, uninstalls | — |

`phpcs`: no errors, no warnings. `php -l` on PHP 7.4: 178 files, 0 failures.
`node --check`: 33 files, 0 failures.

### Mock browser suites (Chromium)

| Suite | Passed | Failed |
| --- | --- | --- |
| run-shell | 63 | 0 |
| run-products | 128 | 0 |
| run-variable | 47 | 0 |
| run-save | 32 | 0 |
| run-security | 8 | 0 |
| run-custom-fields | 54 | 0 |
| run-inventory | 54 | 0 |
| run-orders | 49 | 0 |
| run-coupons | 37 | 0 |
| run-customers | 20 | 0 |
| run-spreadsheet | 25 | 0 |
| run-reports | 55 | 0 |
| run-accessibility | 18 | 0 |
| run-failures | 17 | 0 |
| **Total** | **607** | **0** |

### Real-store suites

Each row is a fresh store built by `tests/integration/run.sh`. "Checks" are
the suites' own checks; "skipped" is a check the environment could not make,
always with its reason printed.

| WordPress | WooCommerce | ACF | Orders in | PHP | Executed | Passed | Failed | Skipped |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.4.19 (with browser) | 1,210 | 1,210 | 0 | 0 |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.4.26 (Docker build) | 908 | 908 | 0 | 0 |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.3.33 | 908 | 908 | 0 | 0 |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.2.34 | 908 | 908 | 0 | 0 |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.1.34 | 908 | 908 | 0 | 0 |
| 7.1.2 | 11.1.2 | 6.8.10 | posts | 8.4.19 | 908 | 908 | 0 | 0 |
| 7.1.2 | 11.1.2 | 6.8.10 | posts | 8.0.30 | 908 | 903 | 5 | 0 |
| 7.1.2 | 11.1.2 | 6.8.10 | posts | 7.4.33 | 908 | 903 | 5 | 0 |
| 7.1.2 | 10.9.4 | 6.8.10 | HPOS | 8.4.19 | 897 | 895 | 0 | 2 |
| 6.6.2 | 9.3.3 | 6.3.6 | HPOS | 8.4.19 | 897 | 895 | 0 | 2 |
| 6.6.2 | 9.3.3 | 6.3.6 | posts | 8.4.19 | 908 | 908 | 0 | 0 |
| 6.0.16 | 7.1.1 | 6.1.8 | posts | 8.4.19 | 907 | 906 | 0 | 1 |
| 6.0.16 | 7.1.1 | 6.1.8 | posts | 7.4.33 | 907 | 906 | 0 | 1 |
| 6.0.16 | 7.1.1 | 6.1.8 | HPOS | — | not run | | | |

- **The 5 failures on PHP 7.4 and 8.0** are all one WooCommerce query. The
  Docker images of PHP 7.4 and 8.0 ship SQLite 3.34, too old for the current
  SQLite integration (v3.0.2 stops with "database tables are unavailable"),
  so these two ran on v2.1.10. That version cannot parse
  `SELECT … FOR UPDATE`, which `WC_Coupon_Data_Store_CPT::get_tentative_usage_count()`
  runs when a customer checks out with a limited coupon. The checkout, and
  the four checks that read the order it would have made, fail with
  `woocommerce_rest_coupon_reserve_failed`. The debug log shows the SQLite
  error from WooCommerce's file; `plugin-log.php` found nothing from the
  plugin. CI runs PHP 7.4 and 8.0 on a current SQLite (see section 4).
- **The 2 skipped on WooCommerce 10.9.4 and 9.3.3 with HPOS**: WooCommerce
  fills its analytics tables there with MySQL's `LIMIT 0, 18446744073709551615`,
  which SQLite rejects, so the comparison of the portal's figures with
  WooCommerce Analytics' could not be made. It is made on WooCommerce 11 and
  on posts.
- **The 1 skipped on WooCommerce 7.1**: it has no Cart and Checkout blocks
  feature to declare compatibility with.
- **WooCommerce 7.1 with HPOS**: experimental in 7.1; switching it on left
  WooCommerce storing orders as posts, so `install.sh` refuses to call that
  an HPOS run.

The browser suite, run three more times on its own against the same store,
passed 302/302 each time.

## 4. CI

CI runs on every push (`.github/workflows/ci.yml`): unit tests, standards,
rehearsals and the no-mbstring rehearsal on PHP 7.4 to 8.4; the unsupported
PHP check on 5.6 to 7.3; JavaScript syntax; the 14 mock browser suites; the
installable archive; and 11 real-store jobs:

| WordPress | WooCommerce | ACF | Orders in | PHP |
| --- | --- | --- | --- | --- |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS (with the browser suite) | 8.3 |
| 7.1.2 | 11.1.2 | 6.8.10 | posts | 8.3 |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.4 (JIT off, see below) |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.2 |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.1 |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 8.0 |
| 7.1.2 | 11.1.2 | 6.8.10 | HPOS | 7.4 |
| 7.1.2 | 11.1.2 | 6.8.10 | posts | 7.4 |
| 6.6.2 | 9.3.3 | 6.3.6 | HPOS | 7.4 |
| 6.6.2 | 9.3.3 | 6.3.6 | posts | 7.4 |
| 6.0.16 | 7.1.1 | 6.1.8 | posts | 7.4 |

The CI run for the release commit is linked from the release notes (section 13).

### What CI found along the way

Three CI failures were investigated to their cause before anything was
changed:

1. **Orders screen with orders stored as posts.** A new check assumed
   `admin.php?page=wc-orders`; that is not the orders screen when orders are
   posts. The check was wrong, not the plugin; fixed in `7b8fa32`.
2. **"An administrator still reaches wp-admin" on PHP 8.2.** WooCommerce sends
   the first administrator into wp-admin within 30 seconds of its activation
   to its setup wizard; a fast runner got there inside the 30 seconds. The
   test store is already set up, so `install.sh` dismisses that one-off
   redirect; fixed in `e8bb028`.
3. **PHP 8.4's web server crashing.** On three runs, PHP 8.4.26 as CI
   installs it (Ondřej Surý's Ubuntu build, through setup-php) segfaulted
   while serving storefront requests, and every later HTTP check failed with
   no answer. Found by running the server under gdb:
   - The crash is inside `opcache.so`, called from JIT-compiled code, while
     serving `GET /wp-json/wc/store/v1/products`, WooCommerce's Store API.
   - setup-php turns the tracing JIT on (`opcache.jit=1235`, 256 MB). PHP 8.4
     itself ships with `opcache.jit=disable`.
   - The same job with only `opcache.jit=disable` passed 908/908.
   - The Docker build of PHP 8.4.26, with the same JIT settings and OPcache
     active in the built-in server, did not crash locally in 70 requests.
   - A one-off CI probe served the same storefront requests (home, shop,
     Store API product list, cart, account, sign-in, Store API cart) with the
     JIT on, from a freshly started server each time:

     | Server | Result |
     | --- | --- |
     | Plugin deactivated, run 1 | Alive after 42 requests |
     | Plugin deactivated, run 2 | Alive after 42 requests |
     | Plugin active | Crashed in the first round of 7 requests |
     | Plugin active, logging the JIT's traces | Crashed on the 3rd request, before any trace had started |
     | Plugin active, under gdb, three runs | Crashed on the 9th, the 9th and the 2nd request |
     | Plugin active, only the 20 extensions WordPress and WooCommerce need | Crashed after 7 requests, then alive after 42 on the next start |
     | Plugin active, all 70 of setup-php's extensions | Crashed after 3 requests in one run, alive after 42 in another |

   - What this establishes: the segfault is in PHP's own OPcache JIT, in this
     build of PHP 8.4.26; it needs the JIT switched on; it does not need any
     unusual extension; it happens early in a fresh process and not every
     time; and in these samples it happened only with the plugin active.
     What it does not establish: which code of the plugin, WordPress or
     WooCommerce the JIT was compiling. Debug symbols for `opcache.so` could
     not be loaded in CI, and with two plugin-off samples the plugin's part
     is likely but not proven. A PHP crash is a defect in PHP whatever code
     reaches it; changing the plugin's code without knowing what the JIT
     trips on would be guesswork, so nothing was changed.

   CI's PHP 8.4 row now runs with PHP's own default, the JIT off, and says so
   in its name. `run.sh` keeps the means to find such a crash again: it
   reports a web server that died during the HTTP suite with the end of its
   log, `router.php` writes each request to that log before WordPress
   handles it, and a CI row with `gdb: '1'` runs the server under gdb.


## 5. Checks added in 1.2.2, and proof they can fail

Every new check was run once against a plugin with the protection it guards
removed, and failed; then against the real plugin, and passed.

| Protection removed (in the installed copy) | Checks that failed |
| --- | --- |
| Read-only fields treated as editable | 4 (`acf.php`: both read-only fields shown editable and overwritten) |
| Any attachment usable by anyone | 7 (`acf.php`: private photo and private file accepted, stored values replaced) |
| The product writer also writes backorders | 1 (`products.php`: the database comparison names `meta:_backorders`) |
| A variation accepted under another product | 4 (`routes.php`: edited and deleted under the wrong product, as store manager and administrator) |
| The portal's lost-connection message | 1 check covering 12 screens (`run-failures.js`) |
| The PHP version check in the main file | parse error on PHP 7.0; 5 failed checks on PHP 7.3 (`old-php.php`) |

Two things a new check first flagged turned out to be WooCommerce, and the
checks were corrected rather than the plugin:

- WooCommerce itself adds `_thumbnail_id = 0` to a variation the first time
  anything saves it (wp-admin included); the variation comparison now lets
  WooCommerce save once first.
- With orders stored as posts, `admin.php?page=wc-orders` is not the orders
  screen (a redirect on WooCommerce 9 to 11, a 403 on 7.1); the
  administrator check opens `edit.php?post_type=shop_order` there.

## 6. REST API permission audit

Generated by `routes.php` from WordPress's own REST server on the PHP 8.4.19
store: every route and method the plugin registers, the permission its
callback checks, whether it is checked against the object in the address,
and what each kind of person was answered with an id that does not exist
(so a store manager's GET is 403 or 404 on routes that check the object).
No route lacks a permission callback, and none is `__return_true`.

| Method | Route | Permission | Checked against | Visitor | Subscriber | Customer | Author | Store manager |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| GET | `/kanzoo-store-manager/v1/session` | `dashboard.view` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/media` | `media.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| POST | `/kanzoo-store-manager/v1/media` | `media.upload` | the person only | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/media/(?P<id>[\d]+)` | `media.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PUT | `/kanzoo-store-manager/v1/media/(?P<id>[\d]+)` | `media.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PATCH | `/kanzoo-store-manager/v1/media/(?P<id>[\d]+)` | `media.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/dashboard` | `dashboard.view` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/products` | `products.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| POST | `/kanzoo-store-manager/v1/products` | `products.create` | the person only | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/products/options` | `products.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/products/export` | `products.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| POST | `/kanzoo-store-manager/v1/products/import` | `products.edit` | the person only | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/products/batch` | `products.edit` | the person only | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | 403 |
| PATCH | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PUT | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| DELETE | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)` | `products.delete` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/duplicate` | `can_duplicate_requested_product()` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/attributes` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | 403 |
| POST | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/attributes` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PUT | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/attributes` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PATCH | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/attributes` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/variations` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | 403 |
| POST | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/variations` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/variations/generate` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/variations/(?P<variation>[\d]+)` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PUT | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/variations/(?P<variation>[\d]+)` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PATCH | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/variations/(?P<variation>[\d]+)` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| DELETE | `/kanzoo-store-manager/v1/products/(?P<id>[\d]+)/variations/(?P<variation>[\d]+)` | `products.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/inventory` | `inventory.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/inventory/options` | `inventory.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| POST | `/kanzoo-store-manager/v1/inventory/batch` | `inventory.edit` | the person only | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/inventory/(?P<id>[\d]+)` | `inventory.edit` | the person only | 401 | 403 | 403 | 403 | — |
| PUT | `/kanzoo-store-manager/v1/inventory/(?P<id>[\d]+)` | `inventory.edit` | the person only | 401 | 403 | 403 | 403 | — |
| PATCH | `/kanzoo-store-manager/v1/inventory/(?P<id>[\d]+)` | `inventory.edit` | the person only | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/orders` | `orders.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/orders/options` | `orders.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/orders/(?P<id>[\d]+)` | `orders.read` | the `id` in the address | 401 | 403 | 403 | 403 | 404 |
| POST | `/kanzoo-store-manager/v1/orders/(?P<id>[\d]+)` | `orders.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PUT | `/kanzoo-store-manager/v1/orders/(?P<id>[\d]+)` | `orders.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PATCH | `/kanzoo-store-manager/v1/orders/(?P<id>[\d]+)` | `orders.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/orders/(?P<id>[\d]+)/notes` | `orders.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/customers` | `orders.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/customers/(?P<id>[\d]+)` | `orders.read` | the person only | 401 | 403 | 403 | 403 | 404 |
| GET | `/kanzoo-store-manager/v1/coupons` | `coupons.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| POST | `/kanzoo-store-manager/v1/coupons` | `coupons.create` | the person only | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/coupons/options` | `coupons.read` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/coupons/(?P<id>[\d]+)` | `coupons.edit` | the `id` in the address | 401 | 403 | 403 | 403 | 403 |
| POST | `/kanzoo-store-manager/v1/coupons/(?P<id>[\d]+)` | `coupons.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PUT | `/kanzoo-store-manager/v1/coupons/(?P<id>[\d]+)` | `coupons.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| PATCH | `/kanzoo-store-manager/v1/coupons/(?P<id>[\d]+)` | `coupons.edit` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| DELETE | `/kanzoo-store-manager/v1/coupons/(?P<id>[\d]+)` | `coupons.delete` | the `id` in the address | 401 | 403 | 403 | 403 | — |
| GET | `/kanzoo-store-manager/v1/reports` | `reports.view` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/reports/products` | `reports.view` | the person only | 401 | 403 | 403 | 403 | 200 |
| GET | `/kanzoo-store-manager/v1/profile` | `account.view` | the person only | 401 | 403 | 403 | 403 | 200 |
| PATCH | `/kanzoo-store-manager/v1/profile` | `account.edit` | the person only | 401 | 403 | 403 | 403 | — |
| PUT | `/kanzoo-store-manager/v1/profile` | `account.edit` | the person only | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/profile` | `account.edit` | the person only | 401 | 403 | 403 | 403 | — |
| POST | `/kanzoo-store-manager/v1/profile/password` | `account.edit` | the person only | 401 | 403 | 403 | 403 | — |

Permissions map to WordPress capabilities in `includes/Permissions.php`,
after `can_access_portal()` (signed in, holds the portal capability, and a
role the settings allow):

| Permission | Capability | With an object |
| --- | --- | --- |
| `dashboard.view`, `account.view`, `account.edit` | none beyond portal access | — |
| `products.read` | `edit_products` | — |
| `products.create` | `publish_products` | — |
| `products.edit` | `edit_products` | `edit_post` on that product |
| `products.delete` | `delete_products` | `delete_post` on that product |
| `coupons.read`, `coupons.edit` | `edit_shop_coupons` | `edit_post` on that coupon |
| `coupons.create` | `publish_shop_coupons` | — |
| `coupons.delete` | `delete_shop_coupons` | `delete_post` on that coupon |
| `orders.read`, `orders.edit` | `edit_shop_orders` | the order must be a `shop_order` (checked in the controller, for both storages) |
| `inventory.read`, `inventory.edit` | `edit_products` | `products.edit` on the product, or the variation's product, item by item in the handler |
| `reports.view` | `view_woocommerce_reports` | — |
| `media.read`, `media.upload` | `upload_files` | — |
| `media.edit` | `upload_files` | must be an attachment, and `edit_post` on it or the person's own upload |
| `settings.manage` | `manage_options` | — |
| `can_duplicate_requested_product()` | `products.edit` on the product, then `products.create` | yes |

Checked on the real store, beyond the table:

- An id of the wrong kind is refused by 23 routes, for a store manager and
  for an administrator, and what it points at is unchanged: pages, coupons,
  orders and variations sent as products; products sent as orders and
  coupons; pages and coupons given stock, singly and in a stock take;
  products and pages given a photo description; another product's
  variation edited and deleted.
- Somebody else's photo cannot be described; one's own can.

## 7. What a request can write (mass assignment)

Every writer copies only listed keys from the request. Anything else in the
body is ignored.

| Writer | Keys it writes |
| --- | --- |
| Products (`ProductWriter::MANAGED`) | name, status, shortDescription, description, regularPrice, salePrice, saleFrom, saleTo, sku, manageStock, stockQuantity, stockStatus, backorders, lowStockAmount, soldIndividually, categories, tags, imageId, galleryIds; `type` on creation only (simple or variable); `customFields` through the field registry |
| Variations (`VariationWriter::MANAGED`) | enabled, sku, regularPrice, salePrice, saleFrom, saleTo, manageStock, stockQuantity, stockStatus, backorders, lowStockAmount, description, imageId, attributes; `customFields` through the registry |
| Stock (`InventoryWriter::MANAGED`) | manageStock, stockQuantity, stockStatus, lowStockAmount |
| Coupons (`CouponWriter::MANAGED`) | code, description, discountType, amount, expiresOn, freeShipping, individualUse, excludeSaleItems, minimumAmount, maximumAmount, usageLimit, usageLimitPerUser, limitUsageToXItems, products, excludedProducts, categories, excludedCategories, emailRestrictions |
| Orders | status (one of pending, processing, on-hold, completed, cancelled; never refunded) and a note |
| Profile | firstName, lastName, displayName, email; the password through its own route |
| Photos | alt text |
| Custom fields | only fields an administrator approved, of a supported kind, not read-only, not hidden by their conditions, never passwords |

Checked on the real store: crafted product bodies (featured, visibility,
metadata, author, menu order, type), crafted profile bodies (role, roles,
capabilities, allcaps, ID, user_login, user_pass, meta) and crafted coupon
bodies (usage count, used by, date created, author, status, metadata)
change nothing outside the list, and every row of a product's and a
variation's database record is compared before and after an edit.

## 8. HPOS and the Cart and Checkout blocks

- The plugin declares compatibility with `custom_order_tables` and
  `cart_checkout_blocks` on `before_woocommerce_init`, once PHP is known to
  be supported. `install.php` checks WooCommerce lists both (the blocks one
  is skipped on 7.1, which has no such feature).
- Orders are only ever read and written through `wc_get_orders()`,
  `wc_get_order()` and `WC_Order`. No plugin query touches `wp_posts` or
  `wp_postmeta` for orders. Direct SQL on those tables is for products,
  variations and coupons (posts in every WooCommerce version), attachments'
  alt text, and one administrator-only diagnostic that counts product meta
  key names.
- `orders.php` runs with orders in HPOS tables and in posts; the orders
  screen's wp-admin link follows the storage.
- A shopper added a product, applied the coupon made in the portal in the
  **Cart block**, and placed the order in the **Checkout block** with cash on
  delivery; the portal showed the order's discounted total (`browser.js`).
  The same checkout through the Store API is in `http.php` on every store.

## 9. The rest of the brief's checks

| Brief | Where it is checked | Result |
| --- | --- | --- |
| Asset scope: home, shop, product, cart, checkout, account | `http.php`, as a visitor and as a store manager | No portal file, bootstrap or `kzsm-` class on any |
| CSS isolation | `http.php` | The portal page loads no theme file, no block or global styles, no WooCommerce storefront file |
| Globals on `window` | `browser.js` | The portal adds none (it is ES modules with a JSON bootstrap) |
| UI errors: 400, 403, 409, 422, 500, network | `run-failures.js` (500, 401, 403, lost connection on 12 screens), `run-save.js` and `run-products.js` (409, 422), `run-inventory.js` (a stock take cut off part way) | All pass |
| Concurrency | `products.php` (stale version refused; a sale does not block a price edit but blocks a stock count), `inventory.php` (a line sold meanwhile refused, the rest saved), `orders.php` (stale status) | All pass |
| wp-admin redirects | `http.php`: 11 addresses including `themes.php`, `upload.php`, `plugins.php`, `options-general.php`, `users.php`; `admin-ajax.php` not redirected | All pass |
| Administrator regression | `http.php`: Plugins, Themes, Settings, Permalinks, WooCommerce, Orders, Products, New product, Coupons, Users, Media, Profile | Each opens, no error, no portal script |
| Phones at 430, 390, 375 | `browser.js`: links tappable, a tap beside the menu and Escape close it, choosing a screen closes it, dialogs above the menu with tappable buttons, the product form | All pass |
| Accessibility | `browser.js`: axe (WCAG 2.1 A, AA, best practice) on 11 screens of the real store; `run-accessibility.js` on the mock in both colour schemes plus the keyboard | No violations |
| Stored XSS in the editor | `browser.js` on the real store: script, `onerror`, `javascript:` link, SVG `onload`, `<iframe srcdoc>` | Nothing runs; shown as plain text |
| Formatting round trip | `acf.php` (wysiwyg field) and `browser.js` (product description edited in the editor) | Kept exactly |

## 10. Package

| | |
| --- | --- |
| File | `kanzoo-store-manager-1.2.2.zip` |
| Build | `./bin/build-zip.sh` from a clean checkout of the release commit |
| Contents | 163 entries under `kanzoo-store-manager/`: 93 PHP, 33 JS, 2 CSS, 1 SVG, 1 POT, `readme.txt`, `docs/ADMINISTRATOR.md`, `docs/ACF-SUPPORT.md` |
| Not in it | tests, `vendor`, `node_modules`, `bin`, CI files, dotfiles, developer docs, this record |
| Reproducible | Two builds of the same commit are byte-identical |
| SHA-256 | recorded in section 12 |

## 11. Secrets

- Git history (all commits, all branches): no file with a credential's name
  was ever committed (`.env`, keys, certificates, `wp-config.php`, database
  dumps, `auth.json`, `.npmrc`), and no string shaped like an AWS, GitHub,
  Slack, Stripe, Google, SendGrid, GitLab, Anthropic or OpenAI key, or a
  private key block, appears in any commit.
- The only hits for `password`/`token`-style assignments are test fixtures:
  `sk_live_do_not_show` in `tests/unit/FieldApprovalsTest.php`, a made-up
  value the test uses to prove such a field is never sent to the browser,
  and the throwaway passwords of the disposable test stores
  (`admin-password`, `manager-password`, `shopper-password`).
- The zip: no secret-shaped string (the two matches for `password-` are a CSS
  class and an element id).
- No credential has been committed, so none needs rotating.

## 12. Remaining limitations

- **No client site yet.** Theme, other plugins, real field groups, real
  catalogue: `docs/STAGING.md` is the plan for that.
- **MySQL and MariaDB** have not run the plugin; every store here is SQLite.
- **Payment gateways other than cash on delivery, shipping plugins, email
  delivery, multisite, multiple currencies**: not tested.
- **WooCommerce 7.1 with HPOS**: not tested (experimental in 7.1).
- **PHP 7.4 and 8.0 checkouts** were not proven locally (section 3); CI
  proves them.
- **PHP 8.4 with OPcache's JIT switched on.** On the PHP 8.4.26 build CI
  installs, with the JIT on, PHP itself crashed within a fresh process's
  first few requests, usually but not always, and only with the plugin
  active in the samples taken (section 4). PHP 8.4 ships with the JIT off,
  and CI now runs PHP 8.4 that way; with it off, every check passes. A store
  whose PHP has `opcache.jit` set to anything but `disable` or `off` should
  switch it off, or test the storefront on staging for a while first
  (`docs/STAGING.md`, section 1).

## 13. Traceability

A file cannot record the commit it is part of, nor the checksum of a zip
built from that commit, so those are recorded where they can be:

| Item | Where |
| --- | --- |
| Version | `1.2.2`: plugin header, `KZSM_VERSION`, `readme.txt` stable tag, translation template |
| Release commit | The commit tagged `v1.2.2`, which is also the tip of `main` when released |
| Build command | `./bin/build-zip.sh` from a clean checkout of that commit |
| Zip | `build/kanzoo-store-manager-1.2.2.zip`; its SHA-256 is in the GitHub release notes, and rebuilding the tag gives the same bytes |
| CI | The run for the release commit, linked from the release notes; every job must be green |
| Tested plugin code | Every file that ships in the zip except `readme.txt` and `docs/ADMINISTRATOR.md` is byte-identical to commit `45bbe9c`, where the local runs in section 3 were made |
