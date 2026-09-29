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

Install the plugin from its release zip, the same way as any other WordPress
plugin. The zip is named after its version, for example
`kanzoo-store-manager-1.2.2.zip`, and is attached to each release of the
plugin.

1. In WordPress, go to **Plugins → Add New Plugin**.
2. Choose **Upload Plugin**.
3. Select `kanzoo-store-manager-x.x.x.zip`.
4. Choose **Install Now**.
5. Choose **Activate**.

Use the release zip itself. A zip of the source repository, including the one
GitHub offers under **Code → Download ZIP**, is not an installable plugin: it
carries the test suites and development tooling, and installs under the wrong
folder name. Making a release zip from the source is described in
`docs/DEVELOPER.md` in the source repository.

### Before you activate

Nothing here will stop the plugin working, but knowing it first saves guessing
later.

- **PHP 7.4 or newer, WordPress 6.0 or newer, WooCommerce 7.1 or newer.**
  - On an older PHP or WordPress, WordPress itself refuses to activate the
    plugin and says why, with its own message.
  - If a site that already has the plugin active later moves to an older PHP,
    the plugin stops itself before loading any of its code. It shows an admin
    notice naming the PHP it needs and the PHP the site has. Nothing else on
    the site is affected. Moving back to a supported PHP starts it again.
  - If WooCommerce is missing, inactive or older than 7.1, the plugin does not
    start and shows an admin notice naming exactly what is wrong.

  In every case it never deactivates itself and never produces an error page,
  so a site mid-way through a WooCommerce update recovers on its own.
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

### What it has been tested with

Version 1.3.0-rc.3 was tested on real WordPress, WooCommerce and Advanced Custom
Fields, installed from the same zip you upload, by the suites in
`tests/integration` of the plugin's repository. Each run builds a fresh store
and uses the plugin as a store would: products simple and with variations,
every kind of extra field the portal edits, orders, coupons with a customer
checking out, stock, reports, every address the portal answers, signing in,
wp-admin, uploads, and, on the first row, the portal's own screens in a
browser from 1440 pixels wide down to 375 and a customer checking out through
WooCommerce's Cart and Checkout blocks.

| WordPress | WooCommerce | ACF | Orders stored in | PHP | Result |
| --- | --- | --- | --- | --- | --- |
| 7.1.2 | 11.1.2 | 6.8.10 | WooCommerce's tables (HPOS) | 8.4.19 | All 1,265 checks passed, including 311 in the browser |
| 7.1.2 | 11.1.2 | 6.8.10 | WooCommerce's tables (HPOS) | 8.4.26, 8.3.33, 8.2.34, 8.1.34 | All 954 checks passed on each |
| 7.1.2 | 11.1.2 | 6.8.10 | posts | 8.4.19 | All 954 checks passed |
| 7.1.2 | 11.1.2 | 6.8.10 | posts | 8.0.30, 7.4.33 | All passed but five checks of a customer checking out, which failed inside WooCommerce's own coupon query on the older test database these two needed (see below) |
| 7.1.2 | 10.9.4 | 6.8.10 | WooCommerce's tables (HPOS) | 8.4.19 | All passed but two report checks that the test database could not run (see below) |
| 6.6.2 | 9.3.3 | 6.3.6 | posts | 8.4.19 | All 954 checks passed |
| 6.6.2 | 9.3.3 | 6.3.6 | WooCommerce's tables (HPOS) | 8.4.19 | All passed but two report checks that the test database could not run (see below) |
| 6.0.16 | 7.1.1 | 6.1.8 | posts | 8.4.19, 7.4.33 | All passed on each but one check for a WooCommerce feature 7.1 does not have |
| 6.0.16 | 7.1.1 | 6.1.8 | WooCommerce's tables (HPOS) | — | **Not tested.** HPOS was experimental in WooCommerce 7.1, and switching it on in the test store left WooCommerce saving orders as posts and its own payment gateways failing. |

The same suites run on every change in the plugin's CI: WordPress 7.1.2 with
WooCommerce 11.1.2 under PHP 7.4, 8.0, 8.1, 8.2, 8.3 and 8.4, WordPress 6.6.2
with WooCommerce 9.3.3 under PHP 7.4, and WordPress 6.0.16 with WooCommerce
7.1.1 under PHP 7.4, with orders in each kind of storage where the version
supports it. CI's newer test database runs the checkout that the PHP 7.4 and
8.0 rows above could not.

On PHP older than 7.4, which WordPress will not activate the plugin on, the
plugin stops with a notice and deleting it still works. That was checked on
PHP 5.6.40, 7.0.33, 7.1.33, 7.2.34 and 7.3.33.

What this does **not** cover, so you can decide what to check yourself:

- **Your site.** The test store has WordPress's default theme, no other
  plugins and a handful of products. Your theme, your other plugins and your
  own field groups have not been tested with it. Before you hand the portal to
  a client, work through the staging plan (`docs/STAGING.md` in the plugin's
  source repository, not included in the zip) on a staging copy of their
  site.
- **MySQL.** The test stores run on SQLite, through WordPress's own SQLite
  integration, which reads the plugin's MySQL queries as MySQL. With HPOS,
  WooCommerce 9.3 and 10.9 fill their analytics tables with a MySQL-only
  expression SQLite cannot run, so on those two the check that the portal's
  figures equal WooCommerce Analytics' was not made. On WooCommerce 11, and
  with orders in posts, it was, and they are equal.
- **HPOS on WooCommerce before 8.2**, when it was experimental. Orders in
  posts on those versions were tested.
- **Payment gateways, shipping plugins, email delivery, multisite networks and
  multiple currencies.** A customer checking out was tested with cash on
  delivery and free shipping, and no email was actually sent.
- **PHP 7.4 and 8.0 checkouts on the local test database.** The PHP images
  used for those two rows carry an SQLite too old for the current SQLite
  integration, so they ran on its previous version, which cannot read the
  `SELECT … FOR UPDATE` WooCommerce 11 uses to hold a coupon during checkout.
  Everything else passed there, and nothing in the error log came from the
  plugin. CI runs the same PHP versions on a current SQLite.
- **PHP 8.4 with OPcache's JIT switched on.** PHP 8.4 ships with its JIT
  off, and that is how it was tested. With the JIT on, one build of PHP
  8.4.26 crashed in testing within its first few requests, usually but not
  always, and only with the plugin active in the samples taken. The crash
  is inside PHP. If your server's `opcache.jit` setting is anything but
  `disable` or `off`, switch it off, or try the plugin on a staging copy
  first and check the server's logs for PHP crashes.
- **The minimum versions under PHP 8.4.** WordPress 6.0 and WooCommerce 7.1
  predate PHP 8.4. They work, and fill the PHP error log with their own
  deprecation notices, none from this plugin.

### If the PHP on your server lacks mbstring

mbstring is the PHP extension that counts characters in text such as "Crème
brûlée". Most hosts have it; some minimal ones do not. The plugin does not need
it: it counts and trims text the same way with or without it, and is tested
both ways. The same goes for the ctype extension.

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
  returns a normal page-not-found and the portal refuses everything it is asked
  for. Nobody is sent there either: Store Managers who sign in, or open the
  WordPress admin, stay where WordPress puts them, as they would without the
  plugin.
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
  back to the portal, as long as the portal itself is switched on.
  Administrators are never affected.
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
the navigation and makes your site refuse anything that section would ask for.
It never changes or removes store data.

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

**Where a group applies.** Under each group's title the tab says where ACF
shows it, in ACF's own words: "Post Type is Product", or "Post Taxonomy is
Category “Clothing”" for a group limited to one category. Look for its fields
on products that match. If a group can never appear in the portal, whatever
the product, the tab says so in red and names the rule to change in ACF: for
example a group limited to the front end of the site, or to a page template,
which products do not have. You can still switch its fields on, but nobody
will see them until the rule is changed.

**Fields that only show sometimes.** ACF can show a field only when another
field has a certain value: "Warranty years" only while "Has warranty" is on,
say. The table tells you, for each field with rules like that, which of two
things the portal does:

- *Shown only when another field has a certain value, in the portal as in ACF.*
  The field appears and disappears as your team fills in the others, exactly as
  it does in ACF.
- *Has conditions in ACF that the portal cannot follow, so the portal always
  shows it.* The rule uses something the portal does not understand, so it
  shows the field all the time rather than hide one that should be filled in.

A field that is hidden is not required, and saving the product leaves whatever
it holds exactly as it was, as ACF does. When a rule depends on a field you
have not switched on, the portal checks the product's stored value for it, or
the field's default in ACF when nothing is stored yet, and decides then; that
value itself is never shown to your team.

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
- **Fields a clone copies into a group from another one.** Where their values
  are kept depends on the clone's own settings, and a value saved where your
  theme never reads it is worse than one left to the WordPress admin.
- **A kind the portal does not know**, such as one another plugin adds, is
  listed by its name.

Those fields are left exactly as they are and stay editable in the WordPress
admin. `docs/ACF-SUPPORT.md`, which comes with the plugin, lists every kind of
ACF field, what your team sees for it and how it is kept.

**Upgrading from 1.1.** Up to 1.1, every ACF field the portal could show
appeared automatically. From 1.2 nothing does until it is approved, so after
updating, your team will see no ACF fields until you have reviewed this tab.
Most stores can use *Switch on every field in this group* and then untick the
few that are internal.

**A very long list.** A server accepts only so many values in one form, 1,000
unless your host has raised it, and a site with well over a hundred ACF fields
can go past that. The tab warns you when it is close. If part of the form still
does not arrive, the fields it left out are kept exactly as they were, and the
screen says so, rather than being switched off or deleted. Ask your host to
raise `max_input_vars`, or change a few groups at a time.

#### Fields you add by hand

For information stored outside ACF, add a row to the table. That list is the
only other extra information the portal will ever show or save. A product on a
working store carries dozens of hidden values belonging to WooCommerce, your
theme and every plugin you have installed, and offering them all would give your
team an easy way to break the store without meaning to.

Each row has:

- **Storage name** — the name the value is saved under. Leave it blank to remove
  the row.
- **Label shown to your team.**
- **Kind of value** — short text, long text, formatted text, a number, an email
  address, a web address, a date, a date and time, a dropdown, several from a
  list, one of several, any of several, yes or no, a tick box, an image, several
  images, or a file such as a PDF.
- **Choices** — for the kinds that offer a list, one per line.
- **Section** — *Product Details* or *Additional Information*.
- **Shown on** — the product as a whole, or each of its variations.
- **Read-only** — shown to your team but not editable.

Saving the table changes only what it shows. Anything else a field was set up
with, for example by a developer, is kept.

Names that belong to WordPress or WooCommerce are refused, whatever mix of
capital and small letters they are typed in, and so is any name starting with
an underscore: that is where WooCommerce keeps the product itself — its price,
code and stock — and a field written by name would go around WooCommerce and
leave its records describing a product that no longer exists.

Two cases are left alone on purpose:

- **A name ACF uses on a product.** Where an ACF field group that applies to a
  product has a field of that name, the field belongs to ACF, even before
  anything has been saved in it, and your hand-added one is not shown there.
  Switch the ACF field on above instead. Without this, a text box could write
  one line of text over an ACF list or gallery.
- **A name that already holds a list of values**, where your field expects one
  value, is shown to your team as read-only, so a save cannot write one value
  over all of them.

Fields a developer adds in code for your site do not appear in this table and
are never saved into it, so they stop appearing when that code is removed.

#### What your team sees in extra fields

- **Files.** A file field takes a document — a care sheet, a manual, a
  certificate — or a picture, if the field accepts pictures. Your team can
  upload one, replace it, remove it, or choose one already in your library; the
  list to choose from shows every kind of file the field takes, pictures
  included. The product shows the file's name, what kind of file it is and its
  size, with a link to open it.
- **Which files are accepted.** The kinds of file your site already accepts,
  narrowed to the kinds an ACF file field lists, and no larger than its maximum
  size. Some kinds are never accepted, even on a site that lets administrators
  upload them: web pages, scripts, SVG drawings, XML files and programs. A file
  in your uploads folder is opened from your shop's own address, and one of those
  could run there.
- **When an upload is refused**, the message says why: the file is too large
  (and what the limit is), it is not a kind this field takes, or it could not be
  saved. A file too large for your server is called too large even when the
  server throws it away before the store sees it, or when the web server in
  front of your site refuses it; before, both read as "No file was received" or
  "Something went wrong".
- **Galleries** can be put in order with earlier and later buttons. An ACF
  gallery's smallest and largest number of photos apply, the smallest even when
  somebody empties it. In the portal a gallery never holds more than 100 photos.
- **A photo that has gone from your library** stays in its place in the gallery,
  marked "This photo is no longer in your library. Remove it to save changes
  here." A change to that gallery cannot be saved until somebody removes it, so
  the photo is never dropped without anybody noticing. A single photo field can
  simply be emptied.
- **Long text is refused, not cut short.** A short text field holds up to 2,000
  characters and a long one up to 10,000. Anything longer is refused with a
  message saying how much the field holds, and an ACF character limit applies
  too.
- **Times and colours are checked.** An ACF time field takes hours and minutes,
  such as 14:30. An ACF colour field takes a colour code such as #336699, or a
  see-through colour when the field allows it, and has a colour chooser beside
  the box. Something like "2pm" or "dark blue" is refused with an example,
  because your theme cannot read it.
- **ACF dates and text areas are kept the way ACF keeps them**, so a theme that
  sorts products by an ACF date still sorts them correctly, and a link or bold
  word in an ACF text area survives a save. A date the 1.1 portal saved in
  another form is shown correctly, and put right the next time somebody changes
  it. Long text fields you add by hand stay plain text.
- **Formatted text** uses the same formatting bar as the description, with the
  same exception for content it could not hand back unchanged.
- **A choice you have since removed** from a field's list still shows on the
  products that hold it, with "(no longer offered)" after it, so your team can
  see it and change it.

### Diagnostics

A read-only report of what this site actually contains: WordPress, PHP and
WooCommerce versions, whether High-Performance Order Storage is on, the active
theme, active plugins, product types, the ways products are grouped (categories,
tags and any others), which custom field systems are installed, which ACF field
groups are attached to products and variations, the roles on the site and the
names of the extra information stored on products.

Use it before turning the product editor on, to decide which custom fields the
portal should manage. **Nothing listed there is editable in the portal.** A
custom field becomes editable only when it is explicitly approved.

The report is visible only to administrators. Copy it with the button at the
bottom when you need to send it to a developer.

**Check a product's fields.** At the top of the tab, enter a product's number
(or a variation's) and press Check. For each ACF field meant for that product
you see whether it is switched on, whether anything is stored in it, and
whether the portal shows it; for one it does not show, the reason, such as
"Its group does not apply to this product. This rule does not hold: Post
Taxonomy is Category “Clothing”", or "Not switched on on the Extra fields page
yet". Use it when your team says a field is missing. It checks the way the
portal does, never shows what a field holds, and changes nothing. A product's
number is in its address in the portal (`/manage/products/123/`) and beside it
in WooCommerce → Products when you point at it. When a group depends on the
signed-in person's role, the check says so: it answers for you, and your
team may see fewer fields.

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
- **After a save, the form shows what the store kept.** If the store holds
  something other than what was sent, the form shows the store's value: the stock
  after a sale that happened while the product was open, the default category
  when every category was unticked, or a text or choice in an extra detail that
  somebody changed in the WordPress admin meanwhile. Anything typed while the
  save was on its way is kept as typed. So nobody types a new count on top of a
  number the shop no longer holds.
- **If the extra details cannot be read back** after a save, which can happen
  when another plugin fails, the form says the save went through but the extra
  details may not show what is stored, and asks for a reload before they are
  changed again. The next save of anything else leaves them alone.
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
  portal refuses to save the product at all, option sets and stock included,
  rather than risk turning it into an ordinary one.
- **Products in the trash** are not listed and cannot be opened or changed from
  the portal. Restore one in wp-admin; WordPress's own restore also brings a
  product's variations back out of the trash with it.
- **A new product with no category** is filed under your store's default
  category. That is WooCommerce's own behaviour, not the portal's.
- **Turning off "count stock for this product"** clears the stored quantity.
  Again, WooCommerce's behaviour; the portal says so on the screen.
- **If two people edit the same product**, the second one to save is told rather
  than silently overwriting the first, even when both change only extra details.
  The same goes for a product's option sets: a screen opened before somebody else
  added one cannot remove it by saving.
- **A sale while somebody is editing** does not stop them saving a new price or
  description. Two saves are still refused, with a request to reload: a stock
  change made from a screen opened before the sale, because that number would
  undo the sale, and a save that also changes an extra field, because the portal
  cannot check extra fields against the sale.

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

A stock number in the file is the number to hold, not a change to it. So if a
product sells between the preview and Make these changes, its row is left alone
and says why, rather than writing the old count over the sale; the other rows
still apply, and the result stays on screen until your team closes it. Import
the file again to see the current numbers.

A code that belongs to one option of a product — a size or a colour — is
reported as such, with a note that its stock is changed on the Inventory screen
or the product's variations. And a code for a product your team is not allowed
to change says so without showing the product's name.

When part of a row is left out, the row says why, and when several parts are
left out it gives every reason: a stock count for a product that is not counting
stock, say, and a price for one whose prices are set on its variations. A count
left out is never passed over in silence.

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

**The date on a coupon is the last day it works.** The editor asks for the *last
day it works*, and the list's column is headed *Last day*. A coupon set to the
31st works all through the 31st, by your store's clock, and stops at midnight at
the end of it.

WooCommerce's own screen in the WordPress admin asks a different question: the
date the coupon expires, which it stops at the very start of. So a coupon made
there shows in the portal as the day before the date typed there. That is not a
mistake: it is the last day the coupon actually works.

**After updating to 1.2, some coupons show one day earlier.** Earlier versions of
the portal saved the date as WooCommerce's screen does, so those coupons always
stopped at the start of the day typed, a day sooner than intended. The portal
now shows them with the day before, which is their real last working day.
Nothing about them was changed, because they cannot be told apart from coupons
made in the WordPress admin. If one of them should really run through the later
day, open it and set that day again.

A few more checks happen when a coupon is saved:

- **A percentage cannot be more than 100**, including when only the kind of
  discount is changed. Switching a coupon worth 150 off to a percentage is
  refused, with the message on the amount.
- **Amounts can be typed the way your store writes prices**, so a store that
  uses a decimal comma can type 50,5.
- **Product and category restrictions** only take products and product
  categories. A product or category the coupon already names stays on it even
  if it has since been deleted, so the rest of the list can still be changed.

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

Some orders are never listed, searched, offered as a filter or opened: orders in
the trash; checkout drafts, which are baskets your checkout is still filling in
rather than orders anybody placed; an order somebody started in the WordPress
admin and never finished; and an order left in a status that belonged to a plugin
you have since removed. The same goes for the dashboard's recent orders and a
customer's list of orders, so nothing your team is shown opens to "not found".
Restore a trashed order in the WordPress admin. An order in a status another
plugin adds, and that is still running, opens as usual.

A search finds every matching order, up to 500, keeping the newest when there are
more. Past that the screen says it has stopped, and asks for something narrower.
With High-Performance Order Storage on, a search narrowed to a status or to dates
looks only among those orders, so a common word narrowed to *On hold* still finds
the on-hold ones.

Two situations are worth recognising:

- **"Your store did not accept that change, so the order kept its status."**
  Your store, usually another plugin on your site, refused the new status. The
  order's history has a note from WooCommerce saying why. WooCommerce may already
  have adjusted stock or emailed the customer before the refusal, so check the
  order before trying again.
- **A change that was saved but could not be shown.** Occasionally a change
  goes through and only showing it afterwards fails. The order screen then loads
  the order again itself and says *Order updated.* or *Note added.*; a note's box
  is emptied either way, so the same note cannot be sent twice. If even that
  fails, the screen says the change was saved and asks for a reload, rather than
  inviting your team to make it again. The coupon screen does the same: it says
  the coupon was saved and opens it, or for a new coupon goes to the list.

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
comes in several variations shows them underneath.

Each number is shown where WooCommerce counts it, and nowhere else:

- A product with variations usually counts stock on each variation. Its own line
  then says "Stock is kept on each variation below."
- It can instead count stock on the product itself, as one number all its
  variations share. Its line then shows that number, and each variation that
  does not count its own says "Counted on the product, not here." The
  variation's own page says the same, and offers the switch that gives that
  variation a count of its own.
- A product sold on another website, a grouped product, or a product with
  variations that has none yet says so instead of offering a box to type into.

A number typed for something that is not counting stock is refused with "Turn on
stock counting for this item first." Every screen accepts the same whole numbers,
from -1,000,000 to 100,000,000; a negative number records an oversell.

*Running low* uses the item's own low-stock warning level, then its product's,
then your store's, which is what WooCommerce's own low-stock emails use. The
dashboard counts each shortage once, on the line that holds the stock, so a
product with three sold-out sizes is three warnings, not four.

Corrections are saved together, not one at a time. Every line your team edits is
outlined and counted in a bar along the bottom — "12 lines to save" — and one
press saves all of them. A stock take is dozens of corrections, and a screen that
made your team press Save on each one would be asking them to do the same work
twice.

A stock take is usually done by searching for one label code after another, so
the counts typed so far are kept while your team searches, filters or turns the
page. The bar counts every line waiting, whether it is on screen or not, and one
press saves them all, however many there are. Only Discard or a completed save
empties it. Leaving the screen with lines waiting asks first, and closing the
browser tab brings up the browser's own warning. A line whose count the store
already holds, or that can no longer be changed from here, stops waiting on its
own.

Two things it will not do. It reaches nothing but stock — a price or a name
cannot be changed from there, which matters on a screen used one-handed on a
shop floor. And it refuses any line whose item sold while the screen was open,
because a stock take that silently undid three sales would be worse than one
that asks your team to look again. That refusal is per line: the rest of the
shelf still saves, and the refused line keeps what was typed on it and says what
happened. The message above the bar names every refused line and why, including
lines that are off screen. When a refused line is next shown, it also says what
the store holds now — "In the store now: 9" — and saving again puts in the count
that was typed, now that somebody has seen the current number.

Products in the trash, and their variations, cannot have their stock changed
here either.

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

**Photographs.** Your team can set the main photo, add more and reorder them.
They can upload new pictures if their role allows it, which is the same
permission WordPress uses for the media library. They cannot delete anything
from your library: a picture they have finished with on one product may still
be in use elsewhere on your site, so removing it from a product leaves the file
where it is.

The photo picker shows every photo in your library to anybody who may edit
everybody's products, as a Store Manager may, not only the ones they uploaded
themselves: product photos are usually added by whoever set the shop up. That
includes photos uploaded to a product that is not published yet, such as a draft
an administrator started, as long as the person may edit that product, so the
draft can be finished here. A photo uploaded to a page or post somebody else has
not published is left out.

A Store Manager can write the description a screen reader or a search engine
reads for any photo they uploaded themselves. A photo somebody else uploaded,
such as one an administrator added, can still be used on a product, but its
description is changed in the WordPress admin. The *Describe this photo* button
only appears on photos the person may change.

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

A few things are worth knowing:

- **The figures are WooCommerce's, not the portal's.** They come from the same
  sales records WooCommerce's own Analytics screens read, so the two agree. The
  portal never works revenue out for itself.
- **Which day an order counts on is WooCommerce's setting.** WooCommerce's
  Analytics has a *Date type* setting, under **WooCommerce → Analytics →
  Settings**: the date an order was placed, paid for or completed. Unless it has
  been changed, an order counts on the day it is paid for, so an order waiting on
  a bank transfer counts on the day the money arrives. The Orders figure says
  which: "Orders paid for in this period", "placed" or "completed".
- **The average order is WooCommerce's own figure**, worked out before refunds,
  so it matches Analytics. A period with no orders has no average rather than
  nought.
- **Items sold** is the items in those orders, less any refunded in the period.
- **The breakdown adds up.** It reads: before discounts and refunds, less
  discounts, less refunds, equals sales; then tax and delivery on top, equals the
  total taken from customers. From WooCommerce 10.2, stores on its newer refund
  records count a refund's tax and delivery in the refunds figure, but those
  already come off the tax and delivery lines. So the refunds line shows what
  came off sales, and the sum still holds.
- **WooCommerce builds its sales records in the background.** On a store that has
  just installed or re-imported them, the portal says the figures are still
  being prepared rather than showing you a total that is missing half your
  orders.
- **New orders may reach the figures on a schedule.** From WooCommerce 10.4 a
  store can add orders to its sales records in batches rather than as each is
  placed, and stores set up on recent versions do, every twelve hours, so this
  morning's orders may not be in today's figures until the afternoon.
  WooCommerce's own Analytics screens show the same. When that is the case the
  portal says how many orders are not in the figures yet and how often
  WooCommerce adds them. Recent ones arrive without anybody doing anything; if
  the number does not go down after an update, older orders were never
  imported, and an administrator can import them in WooCommerce's Analytics
  settings. The dashboard's sales panel reads the
  same records. Its count of orders waiting to be fulfilled does not, and is
  always current.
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

Manage products and product categories, upload photos and files, describe the
photos they uploaded, view and update orders, manage coupons, and see reports.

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

- **"Disable the REST API" or "REST API for logged-in users only".** That is what
  security plugins call the way the portal talks to your site, at addresses
  starting `/wp-json/kanzoo-store-manager/v1/`. Your store manager is signed in, so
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
the extra information kept by WooCommerce, your theme or any other plugin are
untouched.

Users who had the Store Manager role keep their accounts; they simply no longer
have that role. Reinstalling recreates the role, and you reassign it to them.

## Things worth knowing

- The portal is never cached and never indexed by search engines.
- Background work is unaffected: scheduled tasks, other apps connected to your
  store, uploads, payment gateway callbacks and WooCommerce webhooks all keep
  working normally.
- The portal works with High-Performance Order Storage on or off, and you can
  switch between them without changing anything here.
- The portal ignores your theme entirely, so a theme update can never break it.
