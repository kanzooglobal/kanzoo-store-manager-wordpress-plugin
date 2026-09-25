# Testing

## Automated

```bash
composer run test   # unit tests
composer run lint   # WordPress coding standards + PHP 7.4–8.x compatibility
```

`tests/unit/` covers the logic that has no WordPress behaviour to borrow and
every reason to be wrong: portal path parsing, settings sanitisation, accent
colour derivation and contrast, the custom field schema, the reserved key guard,
what each writer will and will not save, how a named reporting period resolves
in the store's timezone, and whether every string the interface reads is
actually defined on the server.

One of those unit tests checks the documentation rather than the code:
`DocumentedApiTest` reads every route out of the controllers and every route out
of the endpoint table in `docs/DEVELOPER.md`, and fails if either names one the
other does not. Documentation is the one part of a codebase that can be wrong
for years without anything failing, and that table had already gone stale once —
it described products and the account and nothing else, four phases after
inventory, orders and coupons had shipped.

`tests/browser/` drives the real portal in a real browser against a mock server.
It asserts that the interface behaves correctly given a correct server; the
server being correct is asserted by the unit tests and by the checklist below.
See `tests/browser/README.md`.

Two of those suites are sweeps rather than scripts, and both were written after
they found something:

- `run-accessibility.js` runs axe against every screen in both colour schemes,
  then walks four of them with the Tab key checking that every stop announces
  itself and shows where focus is. It found text below the contrast body text
  needs on every screen in the portal, and a reset rule that had been rendering
  every primary button's label at 2.3:1 on its own background.
- `run-failures.js` takes the data away from every screen, then makes the server
  fail three ways, and checks each screen says so and offers a way out that can
  work. It found two screens offering Try again to somebody whose session had
  expired, where pressing it could only fail again.

Four more were written in 1.2, each for something an audit of 1.1.1 turned up:

- `run-variable.js` creates a product with variations from the first screen:
  choosing the kind, the option sets, the variations, and what each step sends.
- `run-save.js` makes saves fail part way — an extra field that cannot be
  stored, a reply the page cannot read, WordPress's own fatal-error answer —
  and checks that nothing is left half made and that the screen says what
  happened.
- `run-security.js` plants descriptions written outside the portal, as wp-admin,
  an importer or the WooCommerce API can, and checks none of them runs when the
  product is opened. It found that one did: an image with an `onerror` handler
  in a description ran as soon as the product was opened, in every version
  since the formatting editor arrived in 1.1.0. It then found a second way in,
  through the step that turns blank lines into paragraphs.
- `run-custom-fields.js` installs its own extra fields through the mock and
  checks every kind a store's fields come in: each variation keeping its own
  fields (in 1.1.1, clicking a label on the second variation changed the
  first), fields shown only when another has a value, choices no longer offered,
  formatted text, times and colours, galleries in order with a missing photo
  kept in place, file fields, and the *Describe this photo* button appearing only
  where the person may use it.

At the unit level, `ProductSavePipelineTest` drives the product controller with
REST request doubles and a field provider that can be told to break, to check
the whole save — checked first, then written all or nothing — rather than each
piece on its own.

Three more unit tests read or run the real thing rather than a description of
it. `RouteAuthorisationTest` reads every controller, as `DocumentedApiTest` does,
and fails when a route with an id in its path authorises without that id, unless
it is one of the two listed exceptions with its reason. `StockQueriesTest` runs the
stock screen's filters, the dashboard's alerts and the product search against
SQLite, over the posts, post meta and product lookup tables laid out as
WordPress and WooCommerce lay them out. `CouponExpiryTest` works out coupon dates
in four timezones and across a change of the clocks.

Every browser suite takes the mock server's port from `KZSM_PORT` (default
8765), so several copies can run side by side.

`tests/rehearsal/` answers the one question the other two cannot: would this
plugin install and activate on a real site without breaking it? Neither the unit
tests nor the browser suites ever run the path WordPress actually runs — loading
the plugin file, calling the activation hook, booting on `plugins_loaded` — and
a mistake there is not a failing test but a white screen on a live store, often
with the plugin half-installed and the admin locked out.

```bash
php tests/rehearsal/rehearse.php without-wc
php tests/rehearsal/rehearse.php with-wc-frontend
php tests/rehearsal/rehearse.php with-wc-admin
php tests/rehearsal/callbacks.php
php tests/rehearsal/translations.php
php tests/rehearsal/uninstall-rehearsal.php
php tests/rehearsal/old-php.php
```

`old-php.php` is the one rehearsal meant for a PHP the plugin does not support.
WordPress will not activate the plugin on PHP older than 7.4. A site that
already has it active can still be moved to one, and the plugin's classes use
PHP 7.4 syntax that an older PHP cannot even parse. The main file therefore
checks the PHP version before it loads any of them. The rehearsal loads the
main file and `uninstall.php` the way WordPress does:

- On PHP 5.6 to 7.3 the plugin must stop with a notice naming both versions,
  and uninstalling must still work.
- On 7.4 and later the plugin must start and show no notice.

CI's *PHP (unsupported)* jobs run it on 5.6, 7.0, 7.1, 7.2 and 7.3. The main
PHP jobs run it on the supported versions. With the check removed, PHP 7.0
stops with a parse error in `includes/Autoloader.php` and PHP 7.3 fails five of
the checks. On a real site PHP 7.3 then stops too, one step later: at
`plugins_loaded` the plugin loads `includes/Requirements.php`, which 7.3 cannot
parse either (41 of the plugin's files use PHP 7.4 syntax).

It found three things before the plugin was ever installed anywhere:

- An `admin_enqueue_scripts` callback that declared `string $hook_suffix`.
  WordPress passes `$GLOBALS['hook_suffix']` there, which is not guaranteed to
  be set, and any plugin firing that action by hand may pass nothing — either of
  which is an uncatchable `TypeError` under `strict_types`, in wp-admin.
- Two filter callbacks that would have turned another plugin's bad return value
  into this plugin's fatal error.
- A translated default setting. `Settings::defaults()` runs before `init` and
  the activation hook writes its result into the database, so that one line both
  produced a "called incorrectly" notice on WordPress 6.7 and newer and froze
  English into the stored settings of every non-English site.

Each scenario runs in its own process and asserts which path it took, because an
earlier version did not: `function_exists( 'WC' )` cannot be undone once
declared, so a single process quietly ran the "WooCommerce missing" path three
times and reported a boot it had never performed as fine.

`bin/build-zip.sh` builds the archive a site owner uploads and refuses to build
one that carries development files, fails to parse, or contains a class its own
autoloader cannot find. The repository is roughly three gigabytes with its
development dependencies; the plugin is under half a megabyte.

These tests stub the handful of WordPress functions the units under test call.
They are not a substitute for running the plugin on a real site, and they do not
pretend to be.

`WithoutMbstringTest` (1.2.1) runs the plugin's text handling in a separate PHP
process with every mbstring and ctype function disabled, because a host can be
built without either and one direct call to `mb_strlen()` is a fatal error in
the middle of a save. It compares the answers with mbstring's, and a token scan
fails on any new direct call outside `Support\Text`. CI also boots and
uninstalls the whole plugin with both extensions disabled.

### On real WordPress, WooCommerce and ACF

`tests/integration/` (1.2.1) is the closest the automated suites come to a real
site: a store built from real WordPress, WooCommerce and ACF on SQLite, with the
plugin installed from its release zip, used over the API, over HTTP and in
Chromium. `tests/integration/README.md` lists what each suite covers; the
administrator guide lists the versions it passed on. It found five things the
other suites could not:

- On phones and tablets the navigation drawer could not be tapped: the dimmed
  page behind it had the higher z-index. The mock browser suite opened and
  closed the drawer but never tapped a link in it.
- A Store Manager opening a wp-admin screen they may not use got WordPress's
  "not allowed" page, because WordPress refuses those before `admin_init`,
  where the redirect ran.
- WooCommerce 10.4+ can import orders into Analytics on a schedule, and the Reports
  screen called the orders waiting for it a backlog an administrator should
  start.
- "1 items" on the orders list.
- A field refused after a save was marked invalid without being described by
  its message.

It runs in CI on WordPress 7.1.2 with WooCommerce 11.1.2 (PHP 8.3, HPOS on and
off, the browser suite on one) and WordPress 6.6.2 with WooCommerce 9.3.3 (PHP
7.4, HPOS on and off).

It is still not a client's site: one theme, no other plugins, a few products,
no payment gateway but cash on delivery, and SQLite rather than MySQL. The
checklist below is for that.

## Manual, on a real site

Automated coverage stops where WordPress and WooCommerce begin. Run this
checklist on a staging site with WooCommerce and some real products and orders.

### Access

| Case | Expected |
| --- | --- |
| Signed-out visitor opens `/manage/` | Redirected to the login form, then back to `/manage/` after signing in |
| Signed-out visitor opens `/manage/account/` | Redirected to login, then lands on `/manage/account/`, not the dashboard |
| Store Manager opens `/manage/` | Dashboard loads |
| Subscriber (no portal access) opens `/manage/` | "You do not have access to this area", HTTP 403, no detail about what is missing |
| Store Manager opens `/wp-admin/` | Redirected to `/manage/` |
| Store Manager opens `/wp-admin/admin-ajax.php` | Works normally, no redirect |
| Administrator opens `/wp-admin/` | Normal WordPress admin, no redirect |
| Administrator opens `/manage/` | Portal loads, account menu offers "WordPress admin" |
| Store Manager on the public site | No WordPress toolbar |
| Administrator on the public site | Toolbar unchanged |
| Portal switched off in settings | `/manage/` returns the theme's 404 page |
| Portal switched off, then sign in as a Store Manager | Lands where WordPress sends them, not on the portal's page-not-found |
| Portal switched off, Store Manager opens `/wp-admin/` | The WordPress admin opens; nothing redirects |
| `define( 'KZSM_DISABLE_ADMIN_BLOCK', true )` set | Store Manager reaches wp-admin again |

### Sign-in screen

WordPress renders this page, not the plugin, so the browser harness cannot
reach it: it stands in for WordPress around the portal's own templates and has
no `wp-login.php`. Two unit tests cover what can be checked without a browser —
that every rule is confined to a screen the plugin has branded, and that every
value it reads is one the portal defines — and the rest is looked at here.

| Case | Expected |
| --- | --- |
| Signed-out visitor opens `/manage/` | The sign-in screen carries the store's logo and colours, and says "Sign in to <portal name>" |
| Store has no logo set | The store's name appears as words, not the WordPress logo |
| Store has a separate dark logo | That one appears when the browser is in dark mode |
| Sign in with the wrong password | WordPress's own error, unchanged in wording, in a red panel |
| A page that needs a sign-in sends you here | WordPress's own message appears and the "Sign in to…" line steps aside |
| Open `/wp-login.php` directly | Same screen; no "Sign in to…" line, because this sign-in is not for the portal |
| Click the logo | Goes to the shop front, not to wordpress.org |
| Sign-in screen setting switched off | WordPress's own screen returns, WordPress logo and all |
| A two-factor or security plugin is active | Its own step appears and works exactly as before |
| Password reset, from the link to the new password | Every screen in the run carries the same branding |
| At 390px wide | The card fits with a gutter, nothing overflows sideways |

### Branding

The accent colour is the one setting that can make the whole portal hard to read
at once, and its worst cases are colours nobody would think to try.

| Case | Expected |
| --- | --- |
| Set the accent to a pale yellow, then open the portal | Buttons and highlights are that yellow; links and the current section are a darker version of it and are readable; the settings screen said this would happen |
| The same, with the browser set to dark mode | Everything still readable, and the colour is lifted rather than left to vanish into the canvas |
| Set the accent to near-black, in dark mode | The primary button is findable against the canvas, not a black rectangle on black |
| Set a colour that is already readable | The settings screen says so, and the portal uses exactly that colour everywhere |
| Check the chart on the dashboard under each of those | Bars can be told apart from the card behind them |
| Set a logo drawn in dark ink, and view in dark mode | Unreadable, until a dark-mode logo is set — then it swaps on its own |
| Set a dark-mode logo, then switch the browser between light and dark | The right one each time, with no reload |
| Remove the dark-mode logo | The main logo is used for both again |
| Set a square browser tab icon | It appears in the tab |
| Remove it, with a site icon set under Settings → General | The site icon appears |
| Remove both | No icon, rather than a squashed logo |
| Set the support link to an email address | The account menu link opens a mail window |
| Set it to a web address with no scheme | Saved as `https://`, and opens in a new tab |
| Set it to `javascript:alert(1)` | Refused; the field saves empty |
| Clear it | The link disappears from the account menu, the error screen and the no-access screen |
| Sign in as somebody with no portal access, with a support link set | The no-access screen offers it, and still says nothing about what is missing |
| Open Access with a role on the list that nobody holds | Says nobody but an administrator can open the portal |
| Add a user to an allowed role | They appear in the list underneath |
| Take the portal capability off that role | They disappear from the list, without the role list changing |

### Routing

| Case | Expected |
| --- | --- |
| `/manage/nonsense/` | Portal shell with the not-found screen, HTTP 404 |
| Refresh on `/manage/account/` | Account screen, not the dashboard |
| Browser back and forward | Correct screens, no full page reloads |
| Portal address changed in settings | Old address 404s, new address works, no manual permalink flush |
| Permalinks set to Plain | Portal reachable at `/?kzsm_route=/`, navigation still works |
| A page exists at the portal slug | Admin notice names the conflict |

### Dashboard

| Case | Expected |
| --- | --- |
| Store with orders | Counts, recent orders and stock alerts match WooCommerce |
| Store with no orders | "No orders yet", not an empty table |
| Nothing low or out of stock | "Everything is well stocked" |
| Variation below its own low-stock threshold | Appears in alerts with the variation attributes in its name |
| Variation of a *draft* product below threshold | Does **not** appear |
| Currency set to a right-positioned symbol | Totals match the storefront |
| Slow connection | Skeleton, then content; never a blank region |
| REST request blocked | Friendly failure with a working "Try again", no stack trace |
| A block checkout left part-filled, so a checkout draft exists | The draft is not among the recent orders; every recent order opens |
| A product with three sizes, each counting its own stock, all sold out | Three out-of-stock alerts, not four |
| A product counting stock itself, sold out, with sizes drawing on it | One alert |
| A variation with no low-stock threshold of its own, whose product has one | Warns at the product's threshold |

### Account

| Case | Expected |
| --- | --- |
| Change first and last name | Saved, toast confirms |
| Clear the display name | Field-level error, nothing saved |
| Change email | Password confirmation appears and is required |
| Change email to one already in use | Field-level error naming the email field |
| Change password with the wrong current password | Field-level error, password unchanged |
| Change password to fewer than 12 characters | Field-level error |
| Mismatched confirmation | Caught in the browser before any request |
| Change password successfully | Toast, and the page keeps working without a reload |
| Six wrong current-password attempts | Locked out for fifteen minutes with a clear message |

### Products list

| Case | Expected |
| --- | --- |
| Store with products | Rows match WooCommerce: name, SKU, type, price, stock, status, last updated |
| Variable product | Price shows a range, and stock reflects the parent, not a variation |
| Product on sale | Sale price shown with the regular price struck through |
| Product with no price | "No price set", not a zero |
| Search by part of a name | Matches |
| Search by part of a SKU | Matches — this is the case `wc_get_products` alone cannot do |
| Search by a variation's code, then export | The product it belongs to is listed, and it is in the file |
| Search matching nothing | "Nothing matches that search", with a working Clear filters that also empties the search box |
| Store with no products at all | "You have not added any products yet" with Add your first product |
| Each filter, alone and combined | Narrows correctly; Low stock agrees with WooCommerce's own low-stock emails |
| Sort by name, price, stock, last updated | Correct order in both directions; price descending orders a variable product by the top of its range |
| Page 2, then a filter that leaves one page | Returns to page 1 with the real total, not an empty table |
| A store with 10,000 products | List responds; check the query count does not scale with the page size |
| Row menu | Edit, Duplicate, View product, Move to trash; keyboard reachable, Escape closes |
| Trash a product | Confirmation names the product; it disappears and is in the WordPress trash |
| Duplicate a product | Copy is a draft, has no SKU, and opens in the editor |
| Tick several products and move them to Draft | All of them change; the confirmation said how many and to what first |
| Tick products including one another person owns | Theirs has no tick box at all |
| Edit one of the ticked products in wp-admin, then apply | That one is refused by name with the reason; the rest go through |
| Tick some, then search or change a filter | The selection clears, because a tick on a row you can no longer see is a change you cannot check |

### Product editor

| Case | Expected |
| --- | --- |
| Open a simple product | Every field matches WooCommerce's own editor |
| Change one field and save | Only that field changes — verify the others in wp-admin, especially the description |
| Save with an empty name | Field-level error, nothing saved |
| Sale price at or above the regular price | Field-level error |
| Sale ending before it starts | Field-level error |
| Schedule a sale, then check wp-admin | Start is 00:00:00 and end is 23:59:59 on the chosen days |
| Duplicate SKU | Field-level error naming the SKU field |
| Turn stock counting on | Quantity, threshold and backorder controls appear; availability disappears |
| Turn stock counting off and save | WooCommerce clears the quantity — confirm this is what the interface led the person to expect |
| Add a tag that does not exist | Created and attached |
| Remove every category and save | The product is filed under the store's default category — WooCommerce substitutes it for an empty list |
| Create a product with no category | Lands in the store's default category — WooCommerce's behaviour, not a portal bug |
| Edit in two tabs, save both | The second save is refused with "Someone else changed this product" |
| Open a product, sell one through the storefront, then save a stock change | Refused rather than overwriting the sale |
| Open a variable product | Explains that options carry their own pricing; name, description, categories and status still save |
| Open a product whose type plugin is deactivated | Save is refused, and the product's type is intact afterwards |
| Create a product with Publish | It is published, not saved as a draft — check the status in wp-admin |
| Create a product as a role with `edit_products` but not `publish_products` | The screen offers Save draft, not Publish, and says so |
| Untick a category, save, then tick it again and save | The second save is refused as "nothing to save" — the set is the same even though the order is not |
| Save as a role that may not create tags, having typed a new tag | The message naming the tag appears against the tag box, not just a toast asking you to check highlighted fields |
| Open the actions menu on the last row of a long list, and on a one-row filtered list | Every action is on screen and clickable in both |
| Change a filter twice in quick succession on a slow connection | The rows match the filter that is showing, never the one you replaced |
| Sort a column, with a screen reader running | The column announces its sort direction |
| Edit, then navigate away | Asked before leaving; Keep editing stays, Leave without saving leaves |
| Type a tag without pressing Enter, leave the screen, then close the tab | No browser warning about unsaved changes — there are none |
| Open a product whose description is plain text | The formatting bar appears and the text reads as words, not tags |
| Bold a few words and save | The stored markup gains a `<strong>` and nothing else changes |
| Open a product whose description was built in Elementor or a builder | The plain box stays, and a note says why |
| Open a product whose description holds a shortcode | Same — the plain box, with the shortcode shown exactly as stored |
| Rename a product and save, without touching its description | The description is not written at all; check it in wp-admin, byte for byte |
| Paste from a word processor into the description | The words arrive; the word processor's markup does not |
| Press "Edit the code" | The stored HTML appears, and edits made there survive switching back |
| Open a description stored as text with blank lines and no `<p>` | It shows as separate paragraphs, not one run-on line |
| Save that one, then view the product | It reads the same on the shop as it did before |
| Add a product and choose Product with variations | The price section disappears; Save goes on to the option sets, and the product is a draft in wp-admin with type "Variable product" |
| Add a product with variations, send a price with the API | Refused with a field error; nothing is created |
| Add a product with a required extra field left empty | Refused together with any other field problem, and nothing is created — check the product list and the trash |
| Add a product and publish it, with an extra field that another plugin refuses to store | "Nothing was saved"; no product, draft or published, exists afterwards, and the form still holds what was typed |
| Edit a product, with an extra field another plugin refuses to store | "Nothing was saved"; the product's name and other fields in wp-admin are unchanged |
| Watch the save bar during a slow save | It reads *Saving…*, then *All changes saved* or *Not saved* |
| Open a product in two tabs, change only an extra field in each, save the first, then the second | The second save is refused as changed elsewhere, and the first tab's value is what is stored |
| Create a product with a new tag and an extra field another plugin refuses to store | "Nothing was saved"; the new tag is gone from Products → Tags in wp-admin, and a tag that already existed is still there |
| Open a trashed product by its address (`/manage/products/{id}/`) | "This product is in the trash"; it cannot be saved from the portal |
| Open a variable subscription (with WooCommerce Subscriptions) | No price section; Manage variations is not offered, and the variations address says they cannot be changed here |
| Deactivate the plugin behind a product's type, then save that product's option sets | Refused; the product's type is intact in wp-admin afterwards |
| Turn on WP_DEBUG_DISPLAY, make a plugin print a notice during a save | The portal says the change may already be saved and to reload, rather than a script error or a second product |
| Open a product, sell one through the storefront, then change only the price and save | Saved, with no conflict — the sale saved the product, but nothing it could overwrite changed |
| The same, but change an extra field as well | Refused as changed elsewhere; after a reload it saves |
| Open a product with 12 in stock, sell one through the storefront, then save a new price | Saved; the stock box now shows 11, and typing a delivery on top of it and saving goes through |
| Change an extra field's text in wp-admin while the product is open in the portal, then save a new price in the portal | Saved; the extra field's box now shows the text from wp-admin, and the bar says everything is saved |
| Make a field plugin fail while reading values back, then save a change to an extra field | The save goes through; a warning says the extra details could not be read back; the bar does not say "Unsaved changes", and the next save of the name sends no extra fields |
| Open a variable product counting stock on itself, sell one variation drawing on it, then save the product's description | Saved, with no conflict |

**After any plugin update, check one screen that changed.** Every module is
served with the plugin version on it, so a browser cannot keep running the
previous portal's screens — but a caching plugin or CDN in front of the site may
still need its own cache cleared once.

### Coupons

The last row is the one that matters: a coupon is only correct if it actually
works at checkout, and nothing in the portal can tell you that.

| Case | Expected |
| --- | --- |
| Create a coupon with the code SUMMER20 | Stored as summer20, and the editor shows it that way |
| Create a second coupon with the code summer20 | Refused, naming the clash — not silently created |
| Create one with the code SUMMER20 while summer20 exists | Refused the same way |
| Set a percentage discount of 150 | Refused |
| Set a fixed discount of 150 | Accepted — a fixed amount has no ceiling |
| Set a largest order smaller than the smallest | Refused |
| Clear the item limit and save, then check `limit_usage_to_x_items` in wp-admin | The value is gone, not zero |
| Add an email restriction with a typo | Refused, naming the address |
| Add `*@example.com` | Accepted — WooCommerce's own wildcard |
| Edit a coupon in wp-admin, then save from an already-open portal screen | Refused with "changed while you were editing it" |
| Use a coupon at checkout, then save from an already-open portal screen | Refused the same way — the usage count is part of the check |
| Set product or category restrictions in wp-admin, then save from the portal | The restrictions are untouched |
| Remove a coupon that has been used | Goes to the trash; the orders that used it are unchanged |
| **Put each coupon through a real checkout** | The discount, the minimum, the expiry and the per-customer limit all behave as the editor said they would |
| Limit a code to two products, save, then buy one of each in the storefront | Only those two are discounted |
| Reopen the coupon | Both products are still listed, by name |
| Delete one of those products, then reopen the coupon | The other is named; the deleted one shows as its number rather than disappearing |
| Exclude a category, save, and check in wp-admin | WooCommerce shows the same exclusion |
| Save a coupon without touching the product lists | The lists are unchanged, byte for byte |
| Set a coupon's last day to today, and use it at checkout before midnight by the store's clock | Accepted |
| Use it again just after midnight | Refused as expired, and the list marks it past its date |
| Make a coupon in wp-admin expiring on the 10th, then open it in the portal | The portal shows the 9th as its last day; checkout refuses it from the start of the 10th |
| A coupon the 1.1 portal saved with the 10th | Shows the 9th after updating. Set the 10th again and it works all through the 10th |
| A store whose clocks change; set the last day to the day they change | The coupon works through the whole of that day |
| A store in Santiago (the clocks go forward at midnight); set the last day to the day they go forward | Checkout refuses the coupon from midnight at the end of that day, not an hour later; the editor still shows that day as the last |
| Make a presenter filter throw after a coupon save (a snippet on `kanzoo_store_manager_coupon_detail`), then save an edit, then create a coupon | The edit says "Coupon saved." and opens the coupon afresh; the create says "Coupon created." and goes to the list; nothing is created twice |
| Change a fixed discount of 150 to a percentage without touching the amount | Refused with the message on the amount; wp-admin shows the coupon unchanged |
| On a store whose prices use a decimal comma, type 50,5 as the amount | Saved as 50.5; checkout takes 50.5 off |
| Set a smallest spend of 50,5 and a largest of 20 | Refused on the largest spend |
| Limit a code to one variation, then buy that variation and another | Only that variation is discounted |
| Delete a category a coupon is limited to, then change another list on the coupon | Saves; the deleted category stays on the coupon |

### Orders

Run this section **twice**: once with High-Performance Order Storage off and
once with it on (WooCommerce → Settings → Advanced → Features). That is the
whole point of the section. A query that reaches past WooCommerce's own surface
works on one engine and returns nothing on the other, and nothing on screen says
which is happening.

| Case | Expected |
| --- | --- |
| Open Orders with HPOS off, then on | The same orders, the same order, the same counts |
| Search an order number | Finds it under both engines |
| Search a customer's surname or email | Finds their orders under both engines |
| Search a word that matches hundreds of orders | Says it is showing the first matches only, and gives the cap |
| Filter by status, then by a date range | Narrows correctly under both engines |
| Open an order | Lines, totals, both addresses and the payment method, matching wp-admin |
| A product renamed since it was sold | The order still shows the name it was sold under |
| Move an order to Completed | Stock comes off the shelves; the customer is emailed; the order's history records it |
| Move an order to Cancelled | Stock goes back on; check a product's quantity before and after |
| Move an order to the status it is already in | Nothing happens, and no email is sent |
| Try to set Refunded or Failed | Not offered in the list, and the endpoint refuses one sent by hand |
| Change an order in wp-admin, then change it from an already-open portal screen | Refused with "changed while you were looking at it" |
| Add a note for the team | Appears in the history; the customer is not emailed |
| Add a note marked for the customer | Appears marked as sent, and the customer receives it |
| Paste markup into a note | Stored and shown as plain text |
| Open a refund's id at `/manage/orders/{refund id}/` | Not found, rather than a half-rendered order |
| Filter to Processing, open the oldest, press Next repeatedly | Works through exactly those orders, in that order, and says "n of N in Processing" |
| Open an order from a bookmark or a link | No Previous or Next, because there is no run it belongs to |
| Change the filter, then open an order | The run is the new filter's, not the old one's |
| Press Print on an order | The navigation, the buttons and the status control are absent from the page; what was bought and both addresses are on it |
| With HPOS on, search a word that matches 25 orders | All 25 are found, not WooCommerce's default ten |
| With HPOS off, search a word that matches more than 500 orders | Says it stopped at the cap, and the orders shown are the newest, not the oldest |
| With HPOS on, search a common word that matches more than 500 orders, then filter to On hold | The on-hold matches are found even when they are older than the newest 500 |
| With HPOS on and a plugin that adds matches to an order search (by tracking number, say) | Its matches appear in the portal's search too |
| Leave a block checkout part-filled, with HPOS off and then on | The checkout draft is not listed, not found by a search, and "Draft" is not a status filter |
| Trash an order in wp-admin, then open its portal address | Not found; the list and a search leave it out |
| Start a new order in wp-admin and leave it unsaved, then open its id at `/manage/orders/{id}/` | Not found; it cannot be given a note or moved on |
| An order in a status a plugin registers (a custom fulfilment status, say) | Listed, opens, and can be moved on |
| Add a plugin or snippet that refuses a status change from a save hook, then change the status in the portal | "Your store did not accept that change, so the order kept its status", with the warning that stock or the customer's email may already have happened; the order's history has WooCommerce's note saying why |
| A store that moves an order straight from processing to completed, then set processing in the portal | Accepted, not reported as refused |
| Make a presenter filter throw after a status change (a snippet on `kanzoo_store_manager_order_detail`), then add a note for the customer | The screen shows the order and says "Note added."; the note box is empty, and the customer received one email |
| Restrict orders one by one with the `kanzoo_store_manager_can` filter | An order it refuses cannot be opened, moved on or given a note; the filter receives that order's id |

### Stock

The stock filters are SQL against `wc_product_meta_lookup` and the posts table.
`StockQueriesTest` runs that SQL against SQLite, and the browser harness mirrors
it rather than running it. Neither is MySQL or MariaDB, and neither is a lookup
table WooCommerce filled in itself, so these cases are the only thing that checks
the real query on the real data, and the variation-aware ones especially.

| Case | Expected |
| --- | --- |
| Open Inventory | Every product is listed; variable products show their variations underneath |
| A variable product's own line, when it does not count stock itself | Says its stock is kept on the variations, and offers no control of its own |
| A variable product counting stock on the product itself | Its line shows the number; each variation that does not count its own says it is counted on the product |
| Change that number and save, then check wp-admin | The product's stock changed, and no variation gained a number of its own |
| A variable product with no variations yet, an external product and a grouped product | Each says why it has nothing to count; none offers a box to type into |
| Type a number for a variation drawing on its product, sent by hand through the API | Refused: "This item's stock is counted on the product" |
| Change a number, then press Save changes | Only that item changes — check the product's other fields in wp-admin |
| Change a dozen lines, then press Save changes once | All of them save; the bar counts them while you work |
| Sell one through the storefront, then save from an already-open screen | That line alone is refused with "changed while this screen was open"; every other line still saves |
| After a partial save | The bar still counts only the refused lines, and what you typed on them is still there |
| Press Discard | The screen reloads and shows what the shop actually holds |
| Set a negative quantity on a product that allows backorders | Accepted — WooCommerce allows it, and an oversell has to be recordable |
| Turn stock counting off on a product, then set its availability here | Accepted, and it is the availability that changes |
| With counting on, try to set availability | The control is absent; WooCommerce derives it from the quantity |
| Filter by Running low | Matches WooCommerce's own low-stock threshold, including per-product overrides |
| Filter by Running low on a variable product | Finds it when any variation is low, even though the product has no number |
| Search a variation's reference code | Finds the product it belongs to |
| Sign in as a role that can edit only its own products | Another author's products are absent, and their variations with them |
| Filter by Not counted | Lists what counts nothing; not a product whose variations are counted, nor a variation drawing on a product that counts |
| A variation with no threshold of its own, whose product has one; filter by Running low | Found at the product's threshold, and its line's badge agrees |
| Type 2,000,000 on this screen, and in the product editor | Both accept it; 100,000,001 is refused on both, and the message states the range |
| Count a line, search for another code and count that, then clear the search | Both counts are still there, still outlined; one press saves both |
| With counts waiting, click another section, then close the tab | Asked before leaving; the browser warns before closing |
| Change a product counting its own stock and one of its variations, then save once | Both save; neither is refused as changed elsewhere |
| Count more than 100 lines, across several searches, then press Save once | Every line saves; the network tab shows requests of at most 100 lines, products before variations |
| Count a line, sell that item through the storefront, search for something else, save, then search for the line again | The message above the bar named the refused line; back in view it says "In the store now:" with the current number, and saving again puts in the typed count |
| Type into a line again while its save is still on its way, then save | It saves; it is not refused as changed elsewhere |
| Count a line, then set the same number in wp-admin, then bring the line back into view | It stops waiting; the bar no longer counts it |
| Trash a product in wp-admin, then save a count for it or one of its variations from a screen opened before | Refused: the item is in the trash; the stock is unchanged |
| `PATCH /inventory/{id}` twice in a row, the second with the version the first answered with | Both save |
| Deactivate the plugin behind a product's type, then change its stock here | Refused; the product's type is intact in wp-admin afterwards |
| Two products with the same name, across a page boundary, sorted by name | Each appears exactly once |

### Spreadsheets

| Case | Expected |
| --- | --- |
| Export with no filters | Every product, one row each, with a heading row |
| Filter to drafts, then export | Only the drafts |
| Open the file in Excel with accented product names | The accents are right, not mojibake |
| A product whose name contains a comma | One cell, not two columns |
| Import a price list with only sku and regularPrice | Prices change; stock, status and everything else are untouched — check one in wp-admin |
| Import a file with a code that matches nothing | That row is named and says nothing was created; the rest still apply |
| Press Cancel on the preview | Nothing was written; check a product that was listed as changing |
| Import a file with no sku column | Refused, saying which column is missing |
| Sign in as a role that can read but not edit products | Export is offered; Import is not |
| Import a file naming a product that person cannot edit | That row is refused, showing its code but not the product's name; the rest apply |
| Preview a file with a stock column, sell one of those products through the storefront, then press Make these changes | That row is left alone and says the stock changed after the preview; the other rows apply, and the result stays on screen until closed |
| Import a row with a quantity and a regular and sale price for a product with variations that does not count stock | The row's note names both the quantity and the price, and the price reason once |
| Import a file holding a variation's code | That row says the code belongs to one option of a product, and where its stock is changed |

### Customers

These figures come from WooCommerce's own analytics tables, which are filled in
the background. A store that has just enabled them has nothing to show yet, and
the screen has to say so rather than reading as "no customers".

| Case | Expected |
| --- | --- |
| Open Customers on a store with orders | People are listed, biggest spenders first |
| A guest checkout | Listed and marked Guest, found by the email they used |
| Open somebody's orders | The same orders the Orders screen shows for them, and the count matches |
| Add the totals of those orders | They come to the figure in the Spent column |
| Compare a customer's total with WooCommerce → Analytics → Customers | The same number |
| Search an email address | Finds that person |
| A store whose analytics tables are not built yet | Says the figures are not ready, not "no customers" |
| Sign in as a role without order access | Customers is absent from the navigation, and its address is not found |
| Place a new order, then reload | The figures catch up once WooCommerce has processed it |
| A customer who left a block checkout part-filled | The checkout draft is not in their list of orders; every order listed opens |

### Option sets and variations

| Case | Expected |
| --- | --- |
| Open a variable product and press Edit option sets | The product's sets are listed, shared ones marked as shared |
| Add a value to a shared set | Only the store's existing values are offered — there is no text box |
| Save, then check the product in wp-admin | The same sets and values, in the same order |
| Remove a set the variations are built from | Refused, naming the set; the variations are untouched |
| Switch that set off for variations instead | Refused the same way |
| Remove a set no variation uses, and save | It goes; your store keeps the shared set for other products |
| Create a set of your own, add values, save | Stored as a custom attribute — check `_product_attributes` in wp-admin |
| Press Create missing variations | One variation per combination, none duplicated |
| Press it again | Nothing is created, and no existing price is reset |
| Mark four sets of five values for variations, then generate | Refused with the number of combinations, and nothing is created |
| Edit one variation's price and save | Only that variation changes — check the others in wp-admin |
| Save a variation's stock, then save it again without reloading | Both save; the second is not refused as changed elsewhere |
| Create a variation, then count its stock without reloading | Saves |
| Change only a variation's extra field in two tabs, saving one after the other | The second is refused as changed elsewhere |
| Edit a variation in two tabs and save both | The second is refused with "changed somewhere else" |
| Sell a variation through the storefront, then save a stock change from an open screen | Refused rather than overwriting the sale |
| Give a variation its own photo | The storefront shows it when that combination is chosen |
| Remove a variation | Gone from the store straight away; the parent's price range updates |
| Turn a variation off | It stays in the list, and customers can no longer buy that combination |
| Set stock counting on the parent, then open a variation | The variation says its stock comes from the product |
| Open a product's option sets in two tabs; add a set in one and save; save the other | The second is refused as changed elsewhere, and the set added in the first is still there |
| With stock counted on the product, open a variation drawing on it, change its price and save | Saved; in wp-admin the variation still has no stock number of its own |
| Through the API, change only one option of a variation (`pa_colour`, say) | The variation keeps its other options; check its size in wp-admin |
| Through the API, create two variations without naming any options | The second is refused as a combination that already exists |
| Send a price to a variation of a variable subscription through the API | HTTP 409: its variations have settings the portal cannot show; the price in wp-admin is unchanged |

### Photographs and extra fields

| Case | Expected |
| --- | --- |
| Set a main photo, save, then check wp-admin | The same image is the product's featured image |
| Reorder the extra photos and save | The product page shows them in the new order |
| Make an extra photo the main one | They swap; the old main photo joins the extras |
| Upload a photo, then check the media library in wp-admin | One new attachment, in the current month's uploads folder |
| Upload a file renamed to .jpg that is not an image | Refused, with a message naming the formats the store accepts |
| Sign in as a role without `upload_files` | The picker and the upload button are absent, and the endpoints refuse |
| Duplicate a product with photos | The copy points at the same images; no new attachments are created |
| Add an extra field in WooCommerce → Store Manager → Extra fields, then open a product | The field appears in the editor with its label and kind |
| Try to add an extra field named `_thumbnail_id` or `total_sales` | The row is refused and not stored |
| Fill in an extra field, save, then check the product's custom fields in wp-admin | The value is stored under the name you gave |
| Clear an extra field and save | The row is removed, not left empty |
| Save a product without touching its extra fields | The stored values are untouched — check them in wp-admin |
| With ACF installed, attach a field group to products | Nothing appears in the portal yet; WooCommerce → Store Manager → Extra fields lists the group's fields as new, and a notice in wp-admin says fields are waiting |
| Tick some of those fields and save the settings | Exactly the ticked fields appear in the editor, grouped under the group's title |
| Set `max_input_vars` low (e.g. 200) on a site with many ACF fields, change the last extra-field row and save | The screen says part of the form did not arrive; every stored row and approval is still there, read-only locks included |
| Make an ACF true/false required, approve it, and save a product with it off | "Please switch this on." next to the switch; nothing saved |
| An ACF field depends on an admin-only switch that defaults to on; add a product | The dependent field is not offered, and the created product does not have it either |
| Give a ticked field another label, section and order, and make it read-only | The editor shows it that way; its storage and type are unchanged in ACF |
| Upgrade a 1.1 site that had ACF fields in the portal | They are hidden until ticked; the settings screen and the notice say why |
| Add an ACF password field to a product group | Listed as not offered, with the reason; never shown in the portal and never in any response — check the network tab |
| Add a group located on one product category only | Its fields are listed for approval; once ticked they appear on products in that category and nowhere else |
| With ACF installed, add a repeater or relationship field to that group | It does **not** appear in the portal — it cannot be edited safely, so it is not offered |
| Edit an ACF field in the portal, then open the product in wp-admin | ACF shows the new value, and its own editor still works |
| Edit, then close the tab | Browser asks before unloading |
| A product on sale whose schedule has passed, on a site with cron disabled | The out-of-date price warning appears; saving clears it |
| Set an extra field's section, "Shown on" and view-only in the table, save, then save the table again | All three are kept; unticking view-only and saving makes it editable again |
| Add a field row through the `kanzoo_store_manager_settings` filter, save any settings tab, then remove the filter | The row is gone; it was never written to the stored settings |
| Add a field by hand named `Total_Sales` or `TOTAL_SALES` | Refused and not stored |
| Add a field by hand under the same name as an ACF field on a product | Not shown on that product; the ACF value is unchanged after a save |
| A field added by hand as short text, whose stored value on a product is a list | Shown view-only on that product |
| As a Store Manager, describe a photo you uploaded yourself | Saved; wp-admin shows the new alternative text |
| As a Store Manager, look at a photo an administrator uploaded | No *Describe this photo* button, and `PATCH /media/{id}` for it answers 403 |
| As a Store Manager, open the photo picker | The administrator's photos are listed too |
| As an administrator, start a draft product and upload photos to it; then, as a Store Manager, add one more photo to its gallery and save | Saved; the administrator's photos are accepted and listed in the picker |
| As a Store Manager, try to use a photo an administrator uploaded to an unpublished blog post | Not listed, and refused if its id is sent by hand |
| Add a "File, such as a PDF" field, upload a PDF, save | The editor shows its name, kind and size with a link; wp-admin holds the attachment's id |
| Set a file field to jpg and png, upload a picture, then open its file picker | The picture is listed there, and choosing it saves |
| Upload a web page renamed to `.pdf` into a file field | Refused as a kind of file the store does not accept; nothing new is in the uploads folder |
| With a plugin that allows SVG uploads, upload an SVG into a file or photo field, as an administrator | Refused all the same |
| Upload a file larger than the server's `upload_max_filesize` | "That file is too large", naming the limit — not "not an image" |
| Upload a file larger than the server's `post_max_size`, with `upload_max_filesize` the same | "That file is too large. The most this store accepts is …", not "No file was received" |
| Behind nginx, upload a file larger than `client_max_body_size`, as a photo and into a file field | "That file is too large for this store to accept", not "Something went wrong"; a file field keeps the file it had |
| An ACF file field set to PDF and 1 MB | The picker offers only PDFs; a 2 MB PDF is refused, naming 1 MB |
| An ACF date: open a product and save something else, then read the stored value | Still `Ymd` (20260923), exactly as before |
| Change an ACF date in the portal, then sort products on it in the theme | Sorted correctly; the stored value is `Ymd` |
| An ACF text area holding a link: correct a typo and save | The link survives |
| Paste 2,500 characters into a short text field | Refused, saying it holds 2,000; nothing saved |
| An ACF time field: type `2pm`, then `14:30` | The first is refused with an example; the second is stored as `14:30:00` |
| An ACF colour field: type `rgba(51, 102, 153, 0.5)` with opacity on, then off | Accepted with opacity on, refused with it off |
| An ACF group holding a seamless clone | The fields the clone brings in are listed as not available, with the reason |
| An ACF field shown only while a switch is on, and required | Appears and disappears as the switch changes, as in ACF; required only while shown; saving with it hidden leaves its stored value alone |
| The same, where the switch is not approved for the portal | Decided from the switch's stored value; the network tab never carries that value |
| An ACF field whose rule uses an operator the portal cannot follow | Listed as always shown, and always shown |
| An ACF radio changed to checkboxes, on a product that already had a value | The value is ticked in the portal, and saving keeps it |
| An ACF gallery with a minimum of 2 and a maximum of 5 | Emptying it to one photo is refused; a sixth is refused |
| Delete from the media library a photo a gallery holds | Shown as missing, in its place; changes to that gallery save only once it is removed |
| Remove the choice a product holds from an ACF select's choices | The product shows it as "(no longer offered)"; choosing another value saves |

### Reports

The first row is the one that matters. The portal's whole claim about reporting
is that it does not have an opinion of its own: it shows WooCommerce's figures.
If these disagree, nothing else in this section is worth checking.

| Case | Expected |
| --- | --- |
| **Compare each figure against WooCommerce → Analytics → Revenue for the same dates** | Sales, orders, items, discounts, refunds, tax and delivery all match exactly |
| Compare the best sellers against Analytics → Products for the same dates | The same products in the same order |
| A store whose timezone is well away from UTC | "Today" covers the shop's day, not UTC's; check just after midnight local time |
| A custom range crossing a daylight saving change | Covers the right number of days, and the first and last bars are the days chosen |
| Refund an order from last month, today | Today's figures fall; last month's are unchanged — this is WooCommerce's own behaviour, and the portal does not correct for it |
| A period that took nothing, followed by one that took something | No percentage is shown; the two amounts are shown instead |
| A store with no orders at all | "Nothing sold in this period", and dashes rather than a page of zeroes where a figure cannot be produced |
| WooCommerce → Analytics → Settings → delete report data, then reload | The screen says the figures are still being prepared, and does not present the partial total as a whole one |
| Trigger a re-import, then reload while it runs | The same notice, naming how many orders are waiting |
| Disable the analytics feature in WooCommerce | "Sales figures are not available" — not zeroes |
| A best seller that has since been deleted | Still listed, under the name it was sold with, and not linked to |
| Sign in as a role without `view_woocommerce_reports` | Reports is absent from navigation, the dashboard sales panel is absent, and `GET /reports` returns 403 |
| Switch the Reports module off in settings | Both the section and the dashboard sales panel disappear; `/manage/reports/` is not found |
| A store with several years of orders, on This year | Loads in a reasonable time and groups by week rather than drawing hundreds of bars |
| Hand a range of ten years to `GET /reports?range=custom&from=…` | Answers, grouped coarsely; it does not try to build a point per day |
| Set Analytics' Date type to placed, then paid, then completed; compare the Orders figure with Analytics each time | They match, and the hint under the figure says "placed", "paid for" or "completed" to match |
| A period with a refunded order | The average order matches Analytics, which averages before refunds |
| WooCommerce 10.2 or newer: fully refund an order that had tax and delivery, then view that period | The breakdown adds up: before discounts, less discounts and refunds, equals sales; plus tax and delivery, equals the total |
| WooCommerce 9.3.3 or newer with `WP_DEBUG_LOG` on: open Reports and the dashboard | No deprecation notices in the log |

### Things that only a real catalogue shows

These are the cases adversarial review turned up. Each one needs a real store
because each depends on WooCommerce behaviour a mock cannot reproduce.

| Case | Expected |
| --- | --- |
| `DELETE /products/{id}` where the id is a **variation**, not a product | HTTP 404, and the variation is still attached to its parent afterwards. A variation is a post whose capabilities map to the product ones, so it passes every check that is not explicitly looking for it |
| `GET` and `PATCH` against a variation id | HTTP 404 |
| Duplicate a product whose sale has already ended | The copy is not on sale. Check the copy's sale dates in wp-admin, not just its price |
| A role with `edit_products` but **without** `assign_product_terms` | Changing categories or tags is refused with a message on the field; everything else still saves |
| A product in more than 100 categories | Saving is refused and says so, rather than saving with the surplus quietly missing |
| A store entering prices **excluding** tax, with a variable product | The list's price range is the same basis as every other row's price. Compare against wp-admin's product list |
| A variable product, stock counting off | No availability control is offered. WooCommerce syncs the parent's status from its variations and would discard anything set here |
| A role **without** `edit_others_products` | The list shows only its own drafts, pending and private products. The shipped Store Manager role holds that capability, so its view must be unchanged |

### Security

| Case | Expected |
| --- | --- |
| `GET /wp-json/kanzoo-store-manager/v1/dashboard` signed out | HTTP 401 |
| Same request as a Subscriber | HTTP 403 |
| Any write without `X-WP-Nonce` | HTTP 403 |
| `POST /profile` with a `role` or `ID` field | Ignored; role and user unchanged |
| `PATCH /products/{id}` as a user without `edit_post` on it | HTTP 403 |
| `PATCH /products/{id}` with `type`, `featured`, `catalogVisibility`, `galleryImageIds`, `menuOrder` or arbitrary meta | All ignored; verify each in wp-admin afterwards |
| `PATCH /products/{id}` with `categories: [1]` where 1 is a term in another taxonomy | Refused |
| `PATCH /products/{id}` with `categories: [true]` | Refused, not treated as term 1 |
| `PATCH /products/{id}` setting `status: publish` as a role without `publish_products` | Field-level refusal |
| A store name or product name containing `</script>` | Rendered as text; view source and confirm the bootstrap block is not closed early |
| Product named `<img src=x onerror=alert(1)>` | Rendered as text everywhere it appears |
| Store name set to a script tag | Rendered as text in the shell |
| Diagnostics tab as a Store Manager | Not reachable |
| A product description saved in wp-admin containing `<img src=x onerror=alert(1)>` | Opening the product in the portal runs nothing; the description stays in the plain box |
| A description holding a link with `href="javascript:…"` | Kept out of the formatting editor, and cannot be added through it |
| A description with a blank line inside a tag's attribute, then `<img … onerror=…>` | Opening it runs nothing |
| `PATCH /products/{id}` with `customFields` naming an ACF field nobody approved | Ignored; the value in ACF is unchanged |
| `PATCH /products/{id}` with `status: publish` on a trashed product | HTTP 404; the product stays in the trash |
| `POST /products` with `type: grouped` or `type: ["variable"]` | Refused with a field error; nothing is created |
| `PATCH /orders/{id}` with `status: processing` on a trashed order, a checkout draft or an `auto-draft` | HTTP 404; the order is unchanged, and no new-order email is sent |
| `PATCH /media/{id}` as a Store Manager, on somebody else's upload | HTTP 403; the description is unchanged |
| `PATCH /media/{id}` with a product's id | HTTP 403; nothing is written |
| `POST /media` with `kind=file` and a `.php` or `.html` file | Refused; nothing new in the uploads folder |
| `POST /media` with `kind=file` and `types=php` | Still refused: `types` can only narrow what is accepted |
| `PATCH /products/{id}` with `customFields` sending an empty value for a field its conditions hide | The stored value is unchanged |
| `PATCH /coupons/{id}` with a page's id in `products` | Refused on that list |

### Responsive

Check 1440, 1280, 1024, 768, 430, 390 and 375 pixels wide.

| Case | Expected |
| --- | --- |
| 1024 and below | Sidebar becomes a drawer, menu button appears |
| Drawer open | Focus moves into it, Escape closes it, background does not scroll |
| Navigating from the drawer | Drawer closes |
| Any width | No horizontal page scroll; wide tables scroll within their own region |

### Accessibility

| Case | Expected |
| --- | --- |
| Tab from the top of the page | "Skip to main content" appears and works |
| Keyboard only | Every control reachable, focus always visible |
| Account menu | Escape closes it and returns focus to its button |
| Navigating between screens | Focus moves to the page region |
| Screen reader | Current navigation item announced as current; toasts announced once |
| Form errors | Announced and linked to their field via `aria-describedby` |
| `prefers-reduced-motion` | No animation |
| Dark mode | Full interface readable |

### Printing

The portal is a screen, but an order goes in a box and a report goes to an
accountant.

| Case | Expected |
| --- | --- |
| Print an order | A packing slip: what was bought, the totals, the notes and both addresses. No navigation, no account menu, no buttons, no empty note box |
| Print a report | The figures and the table behind the chart. No date picker, no navigation |
| Print a products list | The table, whole, rather than cut off where it scrolled on screen |
| Print from dark mode | Black on white, not white on black |

### Browser

Current Chrome, Firefox, Safari and Edge. The console should be clean: no
errors, no failed network requests, no unhandled rejections.
