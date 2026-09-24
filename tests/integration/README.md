# Integration suites: real WordPress, WooCommerce and ACF

The unit tests (`tests/unit`) stub WordPress, and the browser harness
(`tests/browser`) drives the portal against a mock API. Neither can tell you
whether the plugin works on an actual store. These suites can. They build a
disposable site with real WordPress, WooCommerce and Advanced Custom Fields,
install the plugin **from the release zip** `bin/build-zip.sh` makes, and use
it the way a store would.

The site runs on SQLite through the WordPress SQLite integration, so no
database server is needed. Everything is fetched from GitHub, so the suites run
on a laptop, in CI, or on a network that cannot reach wordpress.org.

```bash
tests/integration/run.sh                                   # WordPress 7.1.2, WooCommerce 11.1.2, ACF 6.8.10, HPOS on
HPOS=off tests/integration/run.sh                          # orders in posts instead
WP_VERSION=6.6.2 WC_VERSION=9.3.3 ACF_VERSION=6.3.6 tests/integration/run.sh
KZSM_IT_BROWSER=1 KZSM_IT_SHOTS=/tmp/screens tests/integration/run.sh   # also drive it in Chromium
```

Needs PHP with `sqlite3`, `pdo_sqlite`, `curl` and `gd`, plus `git`, `curl` and
`unzip`. The browser suite also needs `npm install` in `tests/browser`.
Downloads and sites are kept in `tests/integration/.cache/`, which git ignores.

## What each suite covers

| Suite | Runs as | Covers |
| --- | --- | --- |
| `install.php` | WP-CLI | Version header and constant agree; the Store Manager role has what it needs and none of 23 capabilities it must not have; WooCommerce lists the plugin as compatible with HPOS and the block checkout; the portal's rewrite rule; deactivating and activating again |
| `products.php` | WP-CLI | Simple and variable products created through the API and read back from WooCommerce; a rename leaves description, price, stock, tags and unknown metadata alone; a crafted body cannot reach featured, visibility, metadata, author, menu order or type; a refused save writes nothing; a stale version is refused; a sale lets a price edit through but not a stock count; editing a variation made in wp-admin keeps its weight, description and metadata; every row of a product's and a variation's database record compared before and after an edit, so that only the edited values change (shipping class, dimensions, tax, visibility, linked products, a key stored twice and structured metadata all kept); "Classic Shirt" in Small, Medium and Large with their own codes, prices, sale, stock and one size switched off, read back after a reload and as the shop offers it, and a code already in use refused; trash; visitors, customers and subscribers refused; two descriptions written straight into the database for `browser.js` |
| `acf.php` | WP-CLI, three stages | Nothing shown before approval; exactly the approved, supported fields after; a password field never offered or sent even when approved; unapproved and unsupported fields not writable, and their stored values (a link, a relationship) kept when a save names them; fields ACF marks read-only and fields an administrator makes read-only shown but never written; text, text area, number, select, checkbox, true/false, email, url, date, image, gallery and file stored through ACF with its field-key pointer; dates as `Ymd`; formatted text filtered (script, event handler, `javascript:`) and round-tripped exactly; a photo that is not a photo, one from an unpublished page, one that does not exist, a gallery over its limit, a file of the wrong type, one from an unpublished page, a choice not offered and an address that is not one, each refused and named; a field hidden by its condition keeps its value; refusals named all at once; a required field on a new product |
| `orders.php` | WP-CLI | List, filter and email search; trash and checkout drafts neither listed nor opened; the wp-admin link suits the storage in use; status change and a stale one; notes stored as plain text; visitors, the order's own customer and subscribers refused |
| `coupons.php` | WP-CLI | Create, edit, duplicate code, percentage over 100, unknown product; expiry at the end of the chosen day in the store's time; visitors and customers refused |
| `inventory.php` | WP-CLI | A stock take saved together; a line that sold while the screen was open refused while the others save; non-numbers and more than 100 lines refused; trash; visitors and customers refused |
| `reports.php` | WP-CLI | Says how many orders WooCommerce has not counted yet; once counted, net revenue, order count and discounts equal WooCommerce Analytics' own query |
| `routes.php` | WP-CLI | Every route the plugin registers, read from WordPress's REST server: each has a permission callback that names a permission and is not `__return_true`; each is called as a visitor, subscriber, customer and author (all refused) and as a store manager (never a server error). Pages, coupons, orders, variations of another product and products sent to the wrong route are refused for a store manager and for an administrator, and nothing they point at changes. Photos: somebody else's cannot be described, one's own can. A crafted profile body cannot change a role, capabilities, a password or another account; a crafted coupon body cannot change its usage, status or metadata. Writes a table to `wp-content/route-audit.md` |
| `http.php` | PHP over HTTP | Signing in and out; the portal page, its nonce, its versioned script and no toolbar; the portal carrying no theme, block or WooCommerce storefront files; the home page, shop, a product page, the cart, the checkout and the account page carrying nothing of the portal's, for a visitor and for a store manager; eleven wp-admin addresses redirected; `admin-ajax.php` not redirected; twelve wp-admin screens (Plugins, Themes, Settings, Permalinks, WooCommerce, Orders, Products, New product, Coupons, Users, Media, Profile) opening for an administrator without an error or the portal's script; the REST nonce (none, forged, cross-site write); uploads of a photo and a PDF accepted and eleven dangerous files refused; a customer checking out through the Store API with the coupon made in `coupons.php`, and the order and coupon use seen in the portal |
| `browser.js` | Chromium | Signing in through wp-login.php; creating a simple product and a product with variations on the portal's own screens, checked through the Store API; a required ACF field refused and then filled; editing an ACF field; a description holding a script, event handlers, a `javascript:` link, an SVG and an `<iframe srcdoc>` opened without any of it running; a harmless one edited in the formatting editor and saved with its formatting; nothing added to the page's global scope; axe (WCAG 2.1 A and AA, and best practice) on eleven screens; ten screens at 1440, 1280, 1024, 768, 430, 390 and 375px with no sideways scroll; at 430, 390 and 375px the menu's links tappable, closed by a tap beside it, by Escape and by choosing a screen, and a dialog drawn above it with tappable buttons; a product made on a phone; a shopper through the Cart and Checkout blocks with the portal's coupon, and the order in the portal; script errors, server errors and the other sites the portal contacts |

`run.sh` also fails if WordPress's error log gained an entry caused by the
plugin's own code (`plugin-log.php` decides: an error raised in one of its
files, or a database error from a query it made).

## Known limits of this environment

- **SQLite, not MySQL.** With HPOS, WooCommerce 9.3 and 10.9 fill their
  analytics tables with a query ending `LIMIT 0, 18446744073709551615`,
  MySQL's idiom for "no limit", which the SQLite translator rejects. There the
  reports comparison is reported as skipped, with that reason. It runs on
  WooCommerce 11, and with orders in posts.
- **HPOS before WooCommerce 8.2.** It was experimental then, and switching it
  on here leaves WooCommerce 7.1 storing orders as posts. `install.sh` stops
  rather than run an "HPOS" test that is really a posts test.
- **No outgoing mail.** WooCommerce's emails fail to send and say so in the
  order notes. Nothing here depends on them.
- **Not a client's site.** No theme but the default, no other plugins, no real
  catalogue. It proves the plugin against WordPress, WooCommerce and ACF, not
  against a particular store's combination of them.
