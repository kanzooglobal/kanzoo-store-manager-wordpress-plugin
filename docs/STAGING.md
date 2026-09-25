# Trying Kanzoo Store Manager on a client's store

For the developer or agency putting the plugin on a real store. Everything
here happens on a **staging copy** of the client's site, never on the live
store. The automated suites (see `docs/TESTING.md`) prove the plugin against
WordPress, WooCommerce and ACF. They cannot prove it against one client's
theme, plugins, field groups and catalogue. This document covers that part.

It is kept in the source repository only. The release zip carries the
administrator guide and the ACF support matrix, not this.

## 1. Before installing: preparing the staging site

- [ ] The staging site is a copy of the live site's files **and** database,
      made from a recent backup, on its own address.
- [ ] Search engines are discouraged on it (**Settings → Reading**).
- [ ] Outgoing email is stopped or caught, so no customer is emailed about a
      test order. A mail-catching plugin or the host's staging setting both
      work.
- [ ] Every payment gateway is in test (sandbox) mode, or its live keys are
      removed from the copy. See section 8.
- [ ] Anything that talks to another system on a schedule is paused or
      pointed at a test account: stock or ERP sync, marketplace feeds, email
      marketing, accounting, shipping labels.
- [ ] The environment is recorded in the conflict report (section 4):
      WordPress, WooCommerce, ACF (free or Pro), PHP, the database engine and
      its version, the theme and every active plugin with its version.
- [ ] The order storage is recorded: **WooCommerce → Settings → Advanced →
      Features → Order data storage** (WooCommerce's own tables, called HPOS,
      or posts), and whether compatibility mode is on.
- [ ] PHP's JIT is recorded: `opcache.jit` under **Tools → Site Health →
      Info → Server**, or from the host. PHP 8.4 ships with it off
      (`disable`). If it is on, see the note below.
- [ ] The database is exported, so the store can be put back exactly as it
      was.

### If the store's PHP has OPcache's JIT switched on

In CI, one build of PHP 8.4.26 (the one GitHub's runners install), with the
JIT switched on, crashed within its first few requests, usually but not
always, and in the samples taken only with this plugin active. The crash is
inside PHP itself, and the same PHP with the JIT off passes every test. The
details are in `docs/QA-1.2.2.md`, section 4.

If `opcache.jit` is anything but `disable` or `off` on the client's server:

- [ ] Prefer switching it off (`opcache.jit=disable`). It is PHP 8.4's own
      default, and WordPress sites rarely gain anything from it.
- [ ] If it has to stay on, leave staging running with the plugin active
      for a day, and browse the shop, the cart and the checkout after each
      PHP restart. Then look in the web server's and PHP-FPM's error logs
      for "Segmentation fault" or "exited on signal 11". Any such line means
      the JIT has to be switched off before going live.

## 2. Installing

- [ ] Download `kanzoo-store-manager-x.x.x.zip` from the GitHub release and
      check its SHA-256 against the one in the release notes
      (`sha256sum kanzoo-store-manager-x.x.x.zip`).
- [ ] **Plugins → Add New Plugin → Upload Plugin**, choose the zip,
      **Install Now**, **Activate**.
- [ ] No error or warning on the Plugins screen. **WooCommerce → Store
      Manager → Diagnostics** shows everything as working.
- [ ] Export the database again. This is the baseline for the comparison in
      section 10.
- [ ] Create a test account with the **Store Manager** role only, not an
      administrator. Every portal test below is done as that account.

## 3. The client's own test plan

Fill in the last column on the staging site. "As expected" is only written
after the step has been done, not because it is expected to work.

| # | Area | Do this, as the Store Manager | What should happen | Result |
| --- | --- | --- | --- | --- |
| 1 | Signing in | Sign in at the site's normal sign-in page | The portal opens at `/manage/` (or the address set in the settings) with the store's branding | |
| 2 | wp-admin | Open `/wp-admin/`, then **Plugins** and **Settings** by their addresses | Each is sent back to the portal; no WordPress admin screen appears | |
| 3 | Dashboard | Read today's figures | They match WooCommerce's own figures for the same day | |
| 4 | An existing product | Open a real product from the catalogue, change only its price, save, reload | Only the price changed. Photos, description, categories, tags, shipping, tax and every extra field are as before (section 10 checks this in the database) | |
| 5 | A new simple product | Create one with a price, stock and a photo, publish it | It is on the shop at that price and can be added to the cart | |
| 6 | A product with variations | Create one with three sizes, give each its own code, price and stock, switch one size off | The shop offers the two sizes that are on, at their prices | |
| 7 | Extra fields | As an administrator, approve the fields listed in section 5; then, as the Store Manager, edit each one on a product and save | Each value is shown on the product page as the theme shows it; fields not approved are not in the portal | |
| 8 | Photos and files | Add photos to a product and its gallery; choose a file for a file field | They appear on the shop's product page; a web page, script or SVG is refused | |
| 9 | Stock | Change stock for several products at once | The shop shows the new stock; a product that sold meanwhile is refused and says so | |
| 10 | Orders | Open a recent order, add a note, change its status | The note and status are in wp-admin's order screen too; the customer emails behave as they do from wp-admin (caught, on staging) | |
| 11 | Coupons | Create a coupon for one product; use it at the shop's checkout | See section 7 | |
| 12 | Customers | Open a customer who has ordered | Their orders and totals are listed; no account details beyond those | |
| 13 | Reports | Compare a month's figures with WooCommerce Analytics for the same month and date setting | See section 6 | |
| 14 | A phone | Repeat 4, 5 and 10 on a phone | The menu opens and closes; every screen fits the width; saving works | |
| 15 | The shop | Browse the home page, shop, a product, the cart, the checkout and the account page, as a customer and as the Store Manager | Nothing looks or behaves differently from before the plugin was installed | |
| 16 | Administrators | As an administrator, use wp-admin as usual | Nothing is different; the plugin adds only **WooCommerce → Store Manager** | |
| 17 | Deactivating | Deactivate the plugin, then activate it again | The store works throughout; settings and approved fields are kept | |

## 4. Plugin conflict report

One per staging site. Copy it into the ticket or document the client
reviews.

### Environment

| Item | Version or setting |
| --- | --- |
| WordPress | |
| WooCommerce | |
| Advanced Custom Fields (free or Pro) | |
| PHP | |
| Database engine and version (MySQL or MariaDB) | |
| Order storage (HPOS or posts; compatibility mode on or off) | |
| Theme (and parent theme) | |
| Object cache (Redis, Memcached, none) | |
| Page cache or CDN | |
| Kanzoo Store Manager (version and zip SHA-256) | |

### Active plugins

| Plugin | Version | What it touches (products, orders, checkout, admin, sign-in, REST API) | Checked with the portal | Finding |
| --- | --- | --- | --- | --- |
| | | | | |

### Kinds of plugin to look at first

- **Sign-in and security plugins.** The portal needs the site's sign-in page
  and the WordPress REST API. A plugin that renames `wp-login.php`, limits the
  REST API to administrators, or adds a second sign-in step has to allow the
  Store Manager through. Check step 1 of the test plan with it active.
- **Page caches and CDNs.** The portal sends "do not cache" headers and marks
  its page as uncacheable (`DONOTCACHEPAGE`). A cache that ignores them must
  have the portal's address, and `/wp-json/`, excluded. After updating the
  plugin, clear the cache once.
- **Plugins that add product types or product data.** Subscriptions, bundles,
  composites, add-ons, B2B or role-based prices, multi-currency. The portal
  creates only simple products and products with variations, edits the
  common fields of others, and never writes metadata it does not manage. So
  what these plugins store is kept. Check step 4 on a product of each such
  type, with the database comparison in section 10.
- **Stock synchronisation.** When another system changes stock while a Store
  Manager has a product open, the portal refuses the out-of-date save and
  says so, rather than writing over it. Check step 9 while the sync runs.
- **Plugins that restrict wp-admin.** The portal already sends Store Managers
  away from wp-admin. A second plugin doing the same can loop. Check step 2.
- **Multilingual plugins.** A product translated into several languages is
  several products. The portal edits the one it is given. Agree with the
  client which language the Store Manager edits.

## 5. Extra fields inventory

Filled in from **WooCommerce → Store Manager → Extra fields**, which lists
every ACF field that could apply to a product or variation and says whether
the portal can edit it. The client decides the "Approve" and "Read-only"
columns. Nothing is shown in the portal until it is approved.

| Field group | Label | Field name | ACF type | Where it applies (location rule) | Required | Shown only when (condition) | Portal can edit it? | Approve? | Read-only? | Where the theme shows it | Notes |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| | | | | | | | | | | | |

- Password fields are never offered, even when approved.
- Repeater, flexible content, group, clone, link, map and relationship
  fields are listed as not editable. Their values are left as they are and
  stay editable in wp-admin.
- `docs/ACF-SUPPORT.md` has the full list of kinds and how each is stored.

## 6. The database engine, and what Reports shows

The automated suites run on SQLite, through WordPress's own SQLite
integration. A client's store runs on MySQL or MariaDB. The portal's own
queries use WordPress and WooCommerce's APIs. The reports read WooCommerce
Analytics' tables through WooCommerce's own query classes. Neither has been
run on the client's engine until it runs on staging.

- [ ] Record the engine and its exact version (**Tools → Site Health → Info →
      Database**).
- [ ] Open Reports for a month with orders, and WooCommerce → Analytics →
      Overview for the same month, with the same *Date type* (**WooCommerce
      → Analytics → Settings**). Net sales, orders and discounts agree.
- [ ] Look at the PHP error log after going through every portal screen.
      Nothing in it names `kanzoo-store-manager`.

### Analytics import states

WooCommerce adds orders to its Analytics tables in the background, either
straight away or on a schedule (every twelve hours on new stores with
WooCommerce 10.4 or later). The portal's Reports screen reads those tables,
so it can only count orders that have been imported. Check which state the
store is in and that the portal says so:

| State | How to recognise it | What Reports should say |
| --- | --- | --- |
| Up to date | Orders are imported as they are placed, and none are waiting | The figures, with no notice |
| Imported on a schedule, some orders waiting | Scheduled import is on, and orders were placed since the last run | How many orders are not in the figures yet, and how often WooCommerce adds them |
| Being built | Analytics has just been installed, or an administrator started an import | "Your figures are still being prepared" |
| Older orders never imported (a store upgraded from an old WooCommerce) | The number of waiting orders does not go down after a scheduled run | The waiting count stays; an administrator imports the older orders under **WooCommerce → Analytics → Settings** |
| Analytics switched off | Analytics is off under **WooCommerce → Settings → Advanced → Features** | "Sales figures are not available", and that an administrator can switch them back on |

## 7. A coupon made in the portal, at the real checkout

- [ ] As the Store Manager, create a coupon: percentage off, limited to one
      product, a usage limit, and an expiry date.
- [ ] As a customer (a private window), add that product and one other to
      the cart. Apply the code. The discount applies to that product only.
- [ ] Complete the checkout with the gateway's test mode (section 8). The
      order total is right, including tax and shipping as the store works
      them out.
- [ ] In the portal, the order shows the discount, and the coupon's usage
      has gone up by one.
- [ ] Try the code again with the same email address if the coupon allows
      one use per customer: it is refused.
- [ ] Do this with the store's own checkout: the Checkout block or the
      classic checkout, whichever the live site uses.

## 8. Payments on staging

The portal does not take payments and has no payment code. It changes an
order's status, which can trigger what a gateway plugin does on that change.

- [ ] Every gateway is in test mode, or its live keys are removed, before
      any test order.
- [ ] No test uses a real card.
- [ ] The portal offers *Pending payment*, *Processing*, *On hold*,
      *Completed* and *Cancelled*. It never offers *Refunded*, because it
      cannot return money, and marking an order refunded without a refund
      would be wrong. Refunds stay in wp-admin.
- [ ] Before changing an order to *Cancelled* or *Completed* in the portal,
      find out what the store's gateway and fulfilment plugins do when an
      order changes to that status in wp-admin. The portal changes status
      the way wp-admin does (`WC_Order::update_status()`), so they react the
      same way. Cancelling puts the stock back, as it does in wp-admin.
- [ ] Webhooks from the gateway (payment confirmed, disputes) point at the
      live site, not staging, or are switched off on staging.

## 9. Shipping on staging

The portal does not edit shipping classes, weights, dimensions, shipping
zones or methods. It keeps them exactly as they are when a product is
edited. The automated suites check this row by row on a test product.

- [ ] On three real products that have a shipping class, a weight and
      dimensions, edit the price and the stock in the portal. Check in
      wp-admin that the shipping class, weight and dimensions are unchanged.
- [ ] Place a test order for one of them. Shipping is charged as before.
- [ ] Label printing or shipping-rate plugins: pause label creation on
      staging, or point it at a test account.

## 10. Comparing a product's data before and after a portal edit

The strongest check that the portal writes only what it should. Do it on at
least one product of every type the store sells, and on products that other
plugins store data on.

1. Note the product's id (the number in its wp-admin address).
2. Save everything stored for it:

   ```bash
   wp db query "SELECT meta_key, meta_value FROM wp_postmeta WHERE post_id = 123 ORDER BY meta_key, meta_id" > before.tsv
   wp post get 123 --format=json > before-post.json
   wp post term list 123 product_cat product_tag product_shipping_class --format=csv > before-terms.csv
   ```

   Use the site's own table prefix if it is not `wp_`. For a product with
   variations, do the same for each variation id.

3. In the portal, change one thing, for example the price, and save.
4. Save everything again as `after.*`, and compare:

   ```bash
   diff before.tsv after.tsv; diff before-post.json after-post.json; diff before-terms.csv after-terms.csv
   ```

5. The only differences are the field that was changed, WooCommerce's own
   price index (`_price`), and the modified date. Anything else is a
   finding: note the key, its value before and after, and which plugin
   owns it.

The first time WooCommerce itself saves a product or variation, it can add
rows the product was created without, such as `_thumbnail_id` with the
value `0`. A save in wp-admin does the same. To tell that apart from the
portal, save the product once in wp-admin without changes before step 2.

## 11. Before going live

- [ ] Every row of the test plan has a result.
- [ ] The conflict report has a finding, or "none", for every active plugin.
- [ ] The client has approved the extra fields list.
- [ ] Nothing in the PHP error log names `kanzoo-store-manager`, and
      nothing in the server's logs reports a PHP crash (section 1).
- [ ] The live site is backed up before the plugin is installed there, from
      the same zip, with the same SHA-256.
