# Administrator guide

This guide is for the person who sets the Store Manager up: a site owner,
developer or agency. The people who use the portal day to day do not need it.

## What the Store Manager is

A private management portal at an address such as `https://yourstore.com/manage/`.
Whoever runs the shop signs in with their normal WordPress account and works
there instead of in the WordPress admin.

WooCommerce keeps doing all the actual work. The portal creates no separate
store database and changes nothing about how the shop functions.

## Installing it

Upload the plugin as a zip, the same way as any other WordPress plugin.

1. Build the archive with `./bin/build-zip.sh`. It writes
   `build/kanzoo-store-manager-1.0.0.zip` and checks it before it hands it over.
   **Do not zip the repository folder itself** — that carries the test suite and
   several gigabytes of development dependencies, none of which belong on a live
   site.
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip and
   install it.
3. Activate it.

### Before you activate

Nothing here will stop the plugin working, but knowing it first saves guessing
later.

- **PHP 7.4 or newer, WordPress 6.0 or newer, WooCommerce 7.1 or newer.** If any
  of these is too old, or WooCommerce is missing, the plugin does not start and
  says so in an admin notice naming exactly what is wrong. It never deactivates
  itself and never produces an error page, so a site mid-way through a
  WooCommerce update recovers on its own.
- **Activating without WooCommerce is safe.** You can install this first and
  WooCommerce second.
- **Activation changes very little.** It creates the Store Manager role, writes
  the default settings if none exist, and refreshes the site permalinks. It
  creates no pages, no database tables and no content, and touches nothing that
  belongs to WooCommerce.
- **Re-activating never resets your settings.** Deactivating and activating
  again leaves everything you configured exactly as it was.
- **Plain permalinks work, but give an ugly address.** If **Settings →
  Permalinks** is set to *Plain*, the portal runs from a query-string address
  instead of `/manage/`. Any other permalink setting gives it a proper one. The
  Diagnostics tab says which you have.

### Updating it later

Upload the new zip the same way and let WordPress replace the old copy. Your
settings, the Store Manager role and all your data are kept.

Every file the portal loads carries the plugin's version, so a browser cannot
keep running the previous version's screens. If your site sits behind a caching
plugin or a CDN, clear that cache once after an update — it caches files by
address, and it is the one layer the plugin cannot reach.

## Turning it on

1. **Check WooCommerce is active.** The plugin needs WooCommerce 7.1 or newer.
   If it is missing, the plugin shows a notice and does nothing else.
2. **Activate Kanzoo Store Manager.** Activation creates the Store Manager role,
   writes default settings and refreshes the site permalinks. It does not create
   any page and does not change existing content.
3. **Open WooCommerce → Store Manager.**

### General

- **Enable the Store Manager portal.** When this is off, the portal address
  returns a normal page-not-found and every portal endpoint refuses access.
- **Portal address.** One word, letters and dashes, default `manage`. Changing
  it rebuilds the site permalinks automatically.

If a page or post already uses the same address, the portal wins and that page
becomes unreachable. The plugin detects this and warns you on the dashboard,
the plugins screen and its own settings screen. Change one of the two.

If the site is set to **plain permalinks**, the portal falls back to a
query-string address and still works, but choosing any other permalink setting
under **Settings → Permalinks** gives it a proper address.

### Branding

The portal is white-label. "Kanzoo" never appears in it.

- **Portal name** — shown in the browser tab and above the navigation. Default
  "Store Manager".
- **Store name** — leave empty to use the site title.
- **Logo** — a wide image around 240 × 56 pixels works best. With no logo the
  portal shows the store's initials.
- **Logo for dark mode** — optional. The portal follows each person's light or
  dark setting, and a logo drawn in dark ink disappears on a dark background.
  Leave this empty if your logo reads on both.
- **Browser tab icon** — optional, and square. A wide logo shrunk into a browser
  tab is a smudge, so the portal asks for a square image and otherwise uses the
  site icon from **Settings → General** rather than making one.
- **Accent colour** — used for buttons, links and highlights.

The accent colour is the one setting that can quietly make the whole portal hard
to read, so the screen measures it and tells you what it found. Your colour is
always used exactly as chosen for buttons and highlights. If it is too pale or
too dark to read *as text*, links and the current section are drawn in the same
colour darkened or lightened until they can be read, and the screen says so.
Dark mode gets its own version of the colour, for the same reason.

### Where your client goes for help

A portal you built for somebody else needs somewhere for them to go when
something is wrong, and it is not the plugin author. Give it a name and either a
web address or an email address, and a link appears in three places: their
account menu, the page they see if something fails to load, and the screen
somebody sees if they are signed in without access. Leave it empty and none of
those appear.

### Access

- **Roles with portal access.** A user needs *both* a role on this list *and*
  the portal access capability, which the Store Manager role has by default.
  Administrators can always open the portal, whatever this list says, so
  misconfiguring it cannot lock you out. Underneath the list, the screen names
  the people who can actually open the portal right now: two conditions that
  have to hold together is not the same as knowing who that adds up to.
  Administrators are left out, because listing them would bury the answer.
- **WordPress admin.** When on, a portal user who opens `/wp-admin/` is sent
  back to the portal. Administrators are never affected.
- **Sign-in screen.** When on, the WordPress sign-in screen carries the store's
  logo, colours and name instead of the WordPress logo, and says where signing
  in leads when it leads to the portal. WordPress still does the signing in, so
  two-factor plugins, single sign-on, brute-force limits, password policies and
  reset links all behave exactly as they did; only the appearance changes. It
  applies to everyone who signs in to the site, administrators included, because
  a bookmarked address or a password reset link has to arrive at the same screen
  as the portal does. Switch it off and WordPress's own screen returns untouched.
- **Toolbar.** Hides the WordPress toolbar for portal users on the public site.
  Administrators keep theirs.

### Modules

Switch portal sections on or off. Each is listed with the address it lives at,
so you can see what switching it off takes away. Switching one off hides it from
the navigation and makes its endpoints refuse access. It never changes or
removes store data.

### Extra fields

Your team can edit the standard WooCommerce fields on a product without any
setup. Anything beyond those — a material, a batch number, a maker's name —
comes from one of two places, and either way nothing reaches your team until
you have said it should.

#### Fields from Advanced Custom Fields

If you use **Advanced Custom Fields**, this tab lists every field group attached
to products or variations, with every field in it. **None of them is shown in
Store Manager until you switch it on here.**

That is deliberate. A field being attached to products only says that somebody
wanted it stored on a product. It does not say your shop floor should edit it: a
wholesale cost, a supplier's reference, a code a feed plugin keeps in sync and
an internal note all live on products too. Only you can tell those apart from a
care instruction or a country of origin, so the portal asks.

For each field you can choose:

- **Show** — whether your team sees and edits it at all.
- **Label your team sees** — leave it empty to use the label from ACF.
- **Section** — its own ACF group (the default), or the portal's *Product
  Details* or *Additional Information* section.
- **Order** — leave it empty to keep ACF's order.
- **Read-only** — shown, but not editable. A field ACF itself makes read-only
  stays read-only whatever you choose here.

*Switch on every field in this group* and *Switch them all off* change the
boxes in one group at once; nothing is saved until you press Save Changes.

A field nobody has reviewed yet is marked **New**, and the dashboard, the
Plugins screen and this settings page say how many are waiting. That is how a
field a developer adds next month gets noticed, instead of either appearing in
front of your team unannounced or silently never appearing.

Your choices are stored against each field's ACF key, not its name or label, so
renaming a field in ACF keeps your choice. A new field that takes over an old
field's name does not inherit it.

Some kinds of ACF field are never offered, and the table says why next to each:

- **Password** fields are never shown to anybody in the portal.
- **Repeater, flexible content, group, clone, link and map** fields hold several
  values arranged together, which a form cannot show without risking what is
  stored.
- **Relationship, post object, page link, taxonomy and user** fields point at
  other content on your site.

Those fields are left exactly as they are and stay editable in the WordPress
admin.

**Upgrading from 1.1.** Up to 1.1, every ACF field the portal could show
appeared automatically. From 1.2 nothing does until it is approved, so after
updating, your team will see no ACF fields until you have reviewed this tab.
Most stores can use *Switch on every field in this group* and then untick the
few that are internal.

#### Fields you add by hand

For information stored outside ACF, add a row with a storage name, the label
your team will see and the kind of value it holds. That list is the only other
extra information the portal will ever show or save. A product on a working
store carries dozens of hidden values belonging to WooCommerce, your theme and
every plugin you have installed, and offering them all would give your team an
easy way to break the store without meaning to.

Names that belong to WordPress or WooCommerce are refused, and so is any name
starting with an underscore: that is where WooCommerce keeps the product itself
— its price, code and stock — and a field written by name would go around
WooCommerce and leave its records describing a product that no longer exists.

### Diagnostics

A read-only report of what this site actually contains: WordPress, PHP and
WooCommerce versions, whether High-Performance Order Storage is on, the active
theme, active plugins, product types, product taxonomies, which custom field
systems are installed, which ACF field groups are attached to products and
variations, the roles on the site and the product meta keys in use.

Use it before turning the product editor on, to decide which custom fields the
portal should manage. **Nothing listed there is editable in the portal.** A
custom field becomes editable only when it is explicitly approved.

The report is visible only to administrators. Copy it with the button at the
bottom when you need to send it to a developer.

## What your store manager can do there

**Products.** See the whole catalogue with search, filters and sorting; add a
product; edit one; duplicate one; move one to the trash.

A new product is one of two kinds, chosen when it is added: a **simple
product**, with one price and one stock level, or a **product with variations**,
which comes in options such as size or colour, each with its own price, stock
and code. The kind is fixed once the product exists; editing a product never
changes what kind it is, and neither does anything else in the portal.

A product with variations is set up in three short steps, and the portal walks
through them in order. Saving the basics stores it as a draft and goes straight
to its **option sets** — Size: Small, Medium, Large, say. Those are then used
to **create the variations**, one for each combination, and each variation is
given its price and stock. The product stays a draft throughout and is
published from its own page once it is ready; until it has at least one
variation it says plainly that customers cannot buy it yet.

Only simple products can be duplicated here. A copy made by the portal carries
what the portal edits, which for a simple product is the product, but for one
with variations would be a shell with none of them. Other kinds of product are
copied in wp-admin.

Several at once, too. Ticking products on the list brings up a bar that can move
all of them to Published, Draft or Pending review, or move them to the trash.
Before anything happens it says in words how many products it is about to change
and what to, because one press that reaches twenty products is exactly the press
that must not surprise anybody. Products your team is not allowed to change
cannot be ticked at all, and if one is refused — because somebody else edited it
while the list was open — it is named with the reason and the others still go
through.

The product editor is deliberately narrower than WooCommerce's own. It edits the
name, the two descriptions, pricing including a scheduled sale, the SKU, stock,
categories and tags, the publishing status, the product's photographs, and any
extra fields you have set up.

Descriptions have a formatting bar — bold, italic, headings, lists, links — and
read as words rather than as code. There is one exception, and it is deliberate:
if a description was built with a page builder, or holds a shortcode, or any
markup the formatting buttons could not rebuild exactly, the plain box stays and
the screen says so. Pointing a formatting editor at a page builder's work is how
that work gets flattened by one keystroke. Either way, a description is only
written when somebody actually edits it: renaming a product leaves its
description untouched, byte for byte. It does not touch anything else on the product,
and it is built so that it cannot: a save writes the fields that were edited and
leaves everything else exactly as it was, including data other plugins keep on
your products.

Some things follow from that and are worth knowing before you see them:

- **Saving is all or nothing.** Everything on the form is checked before
  anything is stored, and every problem is shown at once, next to the field it
  belongs to. If any part of a save cannot be completed — an extra field that
  another plugin refuses to store, say — none of it is kept: an edit leaves the
  product exactly as it was, and a new product is not left half made. A new
  product that is being published is held as a draft until every part of it has
  been saved, so it is never on sale unfinished. The bar at the foot of the
  editor says *Saving…* while it works and *Not saved* if it could not, and what
  was typed stays on the form to try again.
- **A product with variations** has no price of its own; its price and its
  availability come from its variations, so the product page does not offer
  them, and nothing else in the portal will store one on it either.
- **Products another plugin looks after** — subscriptions, bookings, bundles
  and so on — keep the parts that plugin owns untouched. The portal edits what
  every product has (name, descriptions, categories, tags, photos, status) and
  leaves the rest alone. A subscription with variations follows the rules of a
  product with variations, but its variations are changed in the subscription
  plugin's own screens: each carries a renewal price and schedule this portal
  does not show, and a price changed here without them would leave the two
  disagreeing. If the plugin behind a product happens to be switched off, the
  portal refuses to save the product at all, option sets included, rather than
  risk turning it into an ordinary one.
- **Products in the trash** are not listed and cannot be opened or changed from
  the portal. Restore one in wp-admin; WordPress's own restore also brings a
  product's variations back out of the trash with it.
- **A new product with no category** is filed under your store's default
  category. That is WooCommerce's own behaviour, not the portal's.
- **Turning off "count stock for this product"** clears the stored quantity.
  Again, WooCommerce's behaviour; the portal says so on the screen.
- **If two people edit the same product**, the second one to save is told rather
  than silently overwriting the first. The same goes for a product's option
  sets: a screen opened before somebody else added one cannot remove it by
  saving.

**Spreadsheets.** Export and Import sit with the filters on the products list.
Export writes a CSV of whatever the list is currently showing — filter to drafts
and you get the drafts, not the catalogue. Import reads a CSV back, matches each
row to a product by its code, and can change four things: the regular price, the
sale price, the stock quantity and the status.

Three rules make it safe to hand to somebody. It never creates or deletes a
product — a code matching nothing is reported, not added. A column missing from
the file changes nothing, so a supplier's price list with no stock column cannot
empty your stock. And nothing at all is written until your team has been shown,
row by row, the old value and the new one, and pressed Make these changes.

WooCommerce's own importer in wp-admin still does the rest — creating products,
deleting them, rewriting descriptions, moving images — and that is on purpose.

**Customers.** Who has bought, how often, how much they have spent, and what
they ordered. Searching an email address is how your team looks somebody up when
they write in.

It is a read-only screen, deliberately. There is nothing here to edit, and
nothing about a person's account — no roles, no passwords, no marketing consent,
no notes. Everything shown is already on an order your team can open; the figures
come from the ones WooCommerce keeps, which is why they agree with the Reports
screen. Editing a customer means editing a WordPress user account, which is
administration rather than shopkeeping and stays in the WordPress admin.

**Coupons.** Your team can create discount codes, edit them, and take them out
of use, including which products or categories a code applies to — products are
searched for by name or code, categories are chosen from a list. The list says at a glance whether each code still works, and
distinguishes the two reasons one stops: past its date, or used as many times as
it is allowed.

Two things about codes are worth knowing. WooCommerce stores every code in lower
case, so SUMMER20 becomes summer20 — customers can still type it either way, and
the editor shows what was actually stored. And two coupons cannot share a code:
WooCommerce would keep only the newer one working and say nothing, so the portal
refuses the duplicate instead.

**Orders.** The list shows who ordered, when, how much and where it has got to,
with search and filters by status and date. Opening one shows what was bought,
both addresses, the payment method and the order's history, and lets your team
move it along or write a note on it.

Fulfilment works as a run rather than a list. Opening an order from the list
gives it Previous and Next, and says where it sits — "3 of 14 in Processing". The
run is whatever the list was showing, so filtering to Processing and opening the
oldest one lets your team work through the morning's packing without going back
to the list between each. An order opened from a link rather than from the list
has no run and is offered no arrows, because there is nothing to be in the middle
of.

There is a Print button. The printed page drops the navigation, the buttons and
the screen's own chrome, so an order prints as a packing slip.

Your team cannot change what was bought or what it cost. An order is a record of
something that already happened, and the portal treats it that way.

Two statuses are deliberately missing. **Refunded** is not offered because the
portal cannot actually refund money — marking an order refunded without paying
anyone back would mislead whoever reads it next, and your accounts. **Failed**
is not offered because it describes what a payment gateway concluded, not a
decision somebody makes. Both are still done in wp-admin, where the payment
gateway is.

The five statuses that are offered all do more than change a label: three of
them take stock off your shelves, two put it back, and any of them may email the
customer. The portal says which, both when your team picks a status and again
when it asks them to confirm.

This screen works the same whether or not you have switched on WooCommerce's
High-Performance Order Storage.

**Inventory.** A screen built for counting rather than browsing: search, filter
by what is running low or sold out, and correct numbers in place. A product that
comes in several variations shows them underneath, because that is where its
stock actually lives.

Corrections are saved together, not one at a time. Every line your team edits is
outlined and counted in a bar along the bottom — "12 lines to save" — and one
press saves all of them. A stock take is dozens of corrections, and a screen that
made your team press Save on each one would be asking them to do the same work
twice.

Two things it will not do. It reaches nothing but stock — a price or a name
cannot be changed from there, which matters on a screen used one-handed on a
shop floor. And it refuses any line whose item sold while the screen was open,
because a stock take that silently undid three sales would be worse than one
that asks your team to look again. That refusal is per line: the rest of the
shelf still saves, the refused line keeps what was typed on it, and it says what
happened right there.

**Options and variations.** For a product that comes in several versions, your
team can edit the option sets it offers — size, colour, finish — and then the
variations built from them, each with its own price, stock, photo and note.

Two safeguards are worth knowing about. Option sets shared across your
catalogue can only be given values your store already has: typing a new one
would add it to every product's list, so the portal offers a dropdown rather
than a text box. And an option set your variations are built from cannot be
removed while they exist, because those variations would stay in your store
counted and unbuyable. The portal says which set is in the way.

Creating variations fills in the combinations that are missing and never
touches one that already exists, so pressing the button twice is safe. It is
capped, so a product with a large number of possible combinations has to be
built up rather than generated in one press.

**Photographs.** Your team can set the main photo, add more, reorder them, and
write the description a screen reader or a search engine reads. They can upload
new pictures if their role allows it, which is the same permission WordPress
uses for the media library. They cannot delete anything from your library: a
picture they have finished with on one product may still be in use elsewhere on
your site, so removing it from a product leaves the file where it is.

**Reports.** How the store is trading: sales, orders, average order value and
items sold, over today, yesterday, the last week or month, this month, last
month, this year, or any two dates your team chooses. Each figure is shown
beside the same figure for the period immediately before, so "up 12%" is against
a period of the same length rather than against whatever came before it.

Under the headline figures is a chart of sales over the period and, under that,
how the sales figure is arrived at: what was taken before discounts, what the
discounts and refunds came to, and what the tax and delivery added on top. The
numbers behind the chart are available as a table for anyone who wants the exact
figure for a particular day. Last is which products sold best, by money taken or
by items sold.

Three things are worth knowing:

- **The figures are WooCommerce's, not the portal's.** They come from the same
  sales records WooCommerce's own Analytics screens read, so the two agree. The
  portal never works revenue out for itself.
- **WooCommerce builds those records in the background.** On a store that has
  just installed or re-imported them, the portal says the figures are still
  being prepared rather than showing you a total that is missing half your
  orders.
- **A refund counts on the day it was issued**, not on the day of the sale it
  refunds. That is WooCommerce's own behaviour, and the portal does not quietly
  differ from it.

Seeing any of this needs the WooCommerce reports permission, which the Store
Manager role has. Take it away, or switch the Reports section off, and both this
screen and the sales panel on the dashboard disappear together.

**Help.** If you have filled in the support link, it appears in their account
menu, on the page they see if something fails to load, and on the screen
somebody sees if they are signed in without access.

**Account.** Their own name, email address and password.

Everything else in the portal arrives in later phases.

## Giving someone access

**Users → Add New**, or edit an existing user, and set their role to **Store
Manager**. Then send them `https://yourstore.com/manage/`.

They sign in with their normal WordPress username and password. There is no
second account and no second password.

### What the Store Manager role can do

Manage products and product categories, upload images, view and update orders,
manage coupons, and see reports.

### What it deliberately cannot do

Install or edit plugins, edit themes, update WordPress, manage users, change
their own or anyone else's role, change site or WooCommerce settings, or edit
raw HTML.

That is the point: the person running the shop should not be able to break the
site while running the shop. Do not give them an administrator account.

## Restoring access if something goes wrong

**If you cannot get into the WordPress admin**, add this to `wp-config.php`:

```php
define( 'KZSM_DISABLE_ADMIN_BLOCK', true );
```

That restores admin access for everyone immediately, whatever is saved in the
settings. Remove it once you have fixed the configuration.

Administrators are never redirected in the first place, so this is only ever
needed if an administrator account has somehow lost `manage_options`.

**If the portal address returns a 404**, re-save **Settings → Permalinks**.

**If the portal will not load at all**, deactivate the plugin. Deactivation
stops the portal and changes nothing else. Your shop keeps working exactly as
before.

### If a security plugin is in the way

The portal loads a page, then talks to your own site to fetch and save
everything. Security and firewall plugins sometimes block that second part, and
the symptom is distinctive: **the portal opens, the navigation is there, and
every screen says it could not load.** Nothing is broken; a request is being
refused before it reaches WooCommerce.

Three settings cause it. All three live in the security plugin, not here:

- **"Disable the REST API" or "REST API for logged-in users only".** The portal
  is built on WordPress's own REST API under
  `/wp-json/kanzoo-store-manager/v1/`. Your store manager is signed in, so
  logged-in-only settings are fine, but a blanket block is not. Allow that
  address.
- **"Restrict the REST API to administrators."** Your store manager is
  deliberately not an administrator, so this locks them out of their own
  portal. Allow the address above for their role.
- **Query-string filtering.** Only on sites using **plain permalinks**, where
  the portal runs from `?kzsm_route=`. Some firewalls treat an unfamiliar query
  parameter as an attack. Choosing any other permalink setting under
  **Settings → Permalinks** removes the query string and the problem with it,
  and is worth doing anyway.

To tell a security plugin apart from a genuine fault, sign in as an
administrator and open the portal. If it works for you and not for your store
manager, it is a permission or a role rule, and one of the three above.

## What the plugin does to your data

**On activation** it creates the Store Manager role, writes its own settings and
refreshes permalinks.

**On deactivation** it stops the portal. Nothing is deleted. Settings, the role
and every piece of WooCommerce data stay exactly as they were, so switching it
back on restores the portal with its configuration intact.

**On uninstall** it removes its own settings and the Store Manager role, and
nothing else. Products, variations, orders, customers, coupons, images and all
metadata owned by WooCommerce, your theme or any other plugin are untouched.

Users who had the Store Manager role keep their accounts; they simply no longer
have that role. Reinstalling recreates the role, and you reassign it to them.

## Things worth knowing

- The portal is never cached and never indexed by search engines.
- Background work is unaffected: scheduled tasks, the REST API, uploads,
  payment gateway callbacks and WooCommerce webhooks all keep working normally.
- The portal works with High-Performance Order Storage on or off, and you can
  switch between them without changing anything here.
- The portal ignores your theme entirely, so a theme update can never break it.
