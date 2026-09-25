# Portal design review, 1.3

This is the screen-by-screen record of the 1.3 redesign of the `/manage/` portal, written for the founder's visual review. It sits beside `docs/UI-AUDIT-1.3.md` (the portal as it stood at 1.2.2) and `docs/UI-STANDARD-1.3.md` (the binding standard the redesign follows).

Screenshots of every screen, before and after, at 1440, 1024 and 390 pixels and in both colour schemes, were taken against the browser harness (`tests/browser`, mock data). They are kept with the QA artifacts, not in the repository.

The redesign is presentation only. No REST route, payload, capability check, validation rule or stored value changed. The one behaviour a person can see changing is how a usage limit of zero is shown on a coupon (empty with "No limit" in place of "0"); what is saved is the same.

## How it was checked

- **Every screen at 1440, 1280, 1024, 768, 430, 390 and 375px, in light and dark:** no screen scrolls sideways, nothing sits past the right edge outside a box that scrolls, each screen has exactly one `h1`, and no console errors appear. That makes 252 screen loads, including the not-found and missing-product screens.
- **Accessibility:** axe runs on every screen in both colour schemes, and a keyboard walk checks that every stop has a name and a visible ring (`run-accessibility.js`).
- **Behaviour:** the 14 mock browser suites were brought up to the new interface without removing a check. Where a check's subject was removed by design, it was replaced with the equivalent check on the new design.
- **Real WordPress:** the integration suites ran on 11 configurations: WordPress 6.0.16 to 7.1.2, WooCommerce 7.1.1 to 11.1.2, and PHP 7.4 to 8.4.
  - The run that drives the portal in a real browser against WooCommerce and ACF passed 1,210 of 1,210 checks, including screens at 430, 390 and 375px.
  - The two PHP 7.4 and 8.0 runs on the older SQLite driver fail the same 5 checkout checks that 1.2.2 failed there, for the reason recorded in `docs/QA-1.2.2.md`: the old SQLite cannot run one WooCommerce coupon query. CI runs those PHP versions on a current SQLite.

---

## App shell

**What changed**

- A 240px sidebar in the canvas colour, with the sections in groups: overview; catalogue; sales; insights.
- The active item sits on a raised surface. It was an accent-tinted pill.
- Account and "View store" sit at the sidebar's foot. Sign out, which used to be there as well as in the account menu, is now only in the account menu, at the top right of every screen, phones included.
- The top bar is 56px. It holds a breadcrumb (section, then record) and the account menu, which shows the person's initials when there is no photo.
- The page's title and actions moved out of the top bar into a page header at the top of each screen.
- Customers has its own icon (people). It used to share Account's.

**Why**

- The title sat in the top bar, far from the content it named, and actions were split between the bar and the page.
- The accent-coloured active item was the loudest thing in the chrome.
- The ungrouped list gave no sense of the store's shape.

**Desktop**

- The sidebar and the top bar recede.
- The page's own header carries the title, status and actions.
- On a section's own page the breadcrumb is hidden, because it would repeat the heading. On a record it reads "Coupons / SUMMER20" and links back.

**Mobile**

- At 1024px and below the sidebar becomes a drawer over a scrim.
- The top bar keeps the page's name next to the menu button, so it stays in view once the heading has scrolled away.

**Accessibility**

- The skip link, focus moved to the page on navigation, and `aria-current` on the active section are unchanged.
- The breadcrumb is a labelled `nav`. Its current item is plain text, so the current page is announced once, not twice.
- The drawer's layering and its Escape, scrim and navigation closing are unchanged, and the real-site suite checks them at 430, 390 and 375px.

**Limitations**

- Nav groups are separated by space, not labelled. Four short groups did not need headings.

## Dashboard

**What changed**

- A greeting heading ("Good morning, Sarah") with one line under it.
- Refresh, Create coupon and Add product sit in the header. They replace the "Quick actions" panel.
- One sales card holds the three headline figures and a compact chart. The chart has slimmer bars and a softer colour.
- Four tiles follow: orders to fulfil, low stock, out of stock, products. The ones that need attention come first, and each opens its section.
- Recent orders and inventory alerts sit side by side below.

**Why**

- The solid 30-bar chart dominated the page.
- The stat cards touched the sales panel.
- Two titles showed.
- The quick actions repeated the navigation.

**Desktop**

The page reads in order of attention:

- the sales trend;
- what needs doing;
- the latest detail.

**Mobile**

- Tiles go to two across, then one.
- Recent orders turns into a card list.
- The header actions wrap under the greeting.

**Accessibility**

- Tiles are links with their figure and label in the link text.
- The chart keeps its "Show the numbers" table.

**Limitations**

- The greeting uses the browser's clock, not the store's time zone.

## Products

**What changed**

- A page header holds Add product.
- One shared filter bar holds search and four filters, with Export and Import at its end.
- The image column was folded into the name cell (thumbnail, name, SKU).
- Price is right-aligned under a right-aligned header.
- Published and In stock use the quiet badge: a green dot and a neutral label.
- The selection bar's Move to trash is a quiet danger button.
- "Showing 1 to 20 of 25" appears once.

**Why**

- Every name was in link colour, and the image column squeezed names until they wrapped.
- A green pill on nearly every row trained people to stop reading the column.
- At 390px the price was clipped.

**Desktop**

- A calm table: the name leads in weight, not colour, and only exceptions are coloured.
- Clicking a row opens the product.

**Mobile**

- At 768px and below each row becomes a card: thumbnail and name first, price at the end of the first line, and stock and status as a second line.
- At 640px and below the filters fold behind a "Filters" button that shows how many are in use.

**Accessibility**

- The table keeps explicit table roles, so it is still announced as a table when drawn as cards.
- The row's link stays the keyboard and screen-reader target.

**Limitations**

None known.

## Product editor

**What changed**

- A page header with a back link, the product's name, its status badge, a line of facts (type · last updated) and View product.
- Tabs join the product's screens: Details, Options and Variations with a count. They replace the "Edit option sets" and "Manage variations" buttons.
- Titled cards: Product information, Photos (now in the main column), Pricing, Inventory and the store's own field groups. The side column holds Status and Organization.
- The floating save bar shows one of five states:
  - Not saved yet
  - All changes saved
  - Unsaved changes
  - Saving…
  - Could not save

**Why**

- Card titles sat outside their cards.
- Photos were squeezed into the side column.
- Status, the last update and View product were buried in a side card.
- Links to the product's other screens were scattered.

**Desktop**

- Main column plus a 320px side column.
- Save is always in reach at the foot of the screen.

**Mobile**

- One column, main first. The status is in the header, so nothing that needs attention is pushed below the form.
- The save bar spans the screen at its foot, and its buttons stay clear of anything drawn over them (checked on a real site at 390px).

**Accessibility**

- The tabs are links in a labelled `nav`, with `aria-current="page"` on the current one.
- The rich-text editor draws its focus ring on the part that has focus.
- A missing product shows its message as the page's `h1`.

**Limitations**

- A new product says "Not saved yet" until something is typed. This is new wording, not a new state.

## Variations and options

**What changed**

- Each variation is a row: thumbnail, name and SKU, price, stock, Available or Unavailable, and a chevron.
- A row opens to its form and its own Save. Opening one closes the others unless they hold unsaved work.
- A lone variation opens by itself.
- Leaving with unsaved changes asks first, on both screens.
- The options screen gained the same header, tabs and save state.
- On the options screen, "Next: create variations" sits in the header.

**Why**

- Every variation was a fully open form, and an empty photo frame took about 1,100px.
- Twenty variations made a page more than 20,000px long.

**Desktop**

- Twenty variations fit on one screen as a list.
- The one being edited opens in place.

**Mobile**

- Rows keep name, price and stock readable.
- The open form stacks to one column.

**Accessibility**

- Each row's summary is a button with `aria-expanded` and `aria-controls`.
- An unsaved row says so in words, not only with colour.

**Limitations**

- There are no bulk actions across variations (for example setting one price on all of them). They need a batch endpoint, which would be a new feature, so they are out of scope for 1.3.

## Inventory

**What changed**

- One card holds every stock line, grouped by product. It was a card per product.
- A badge appears only where a line needs attention (out of stock, on backorder, low).
- After a save, the saved lines show "Saved" with a tick for three seconds.
- Discard is a quiet button.

**Why**

A stack of separate cards spent most of the screen on chrome and did not read as one list.

**Desktop**

A dense, scannable list with the save bar at its foot.

**Mobile**

Each line keeps its name, figure and field on one row where they fit, and wraps cleanly where they do not.

**Accessibility**

The "Saved" note sits in a live region. A refused line says why on that line.

**Limitations**

None known.

## Orders and order detail

**What changed**

- **Orders:**
  - A page header and the shared filter bar (status, from, to).
  - A card table with order number and date first, then customer, status and total.
  - Status colours come from one place, so an order state has one colour everywhere.
- **Order detail:**
  - A header with the order number, its status, when it was placed and how it was paid, the position in the queue, and Print (now with a printer icon).
  - Items and notes on the left.
  - Status, customer, payment and addresses as separate cards on the right.

**Why**

- At 390px the status column disappeared, and status is what a fulfilment list is for.
- The order screen had no summary.
- Contact, payment and addresses were mixed in one card.
- Print used the copy icon.

**Desktop**

The order reads as a record: what was bought beside who, how and where.

**Mobile**

- Every order card shows its status.
- The detail stacks to one column.

**Accessibility**

- The order number is weighted and underlines when its row is hovered.
- The printed page drops the back link, the queue and the header actions, and keeps the heading.

**Limitations**

None known.

## Customers

**What changed**

- A page header, and the shared filter bar with the sort at its end.
- A card table.
- A customer's orders open under their name through an "Order history" toggle that lines up with the name.

**Why**

This brings the screen in line with the other lists. "Orders" as the toggle's name repeated the column beside it.

**Desktop**

A plain table with the figures right-aligned.

**Mobile**

- The sort spans its own line under the search.
- Each customer is a card with spend at the end.

**Accessibility**

The toggle is a button with `aria-expanded`.

**Limitations**

- The screen is read-only by design, as it was in 1.2.2.

## Coupons and the coupon editor

**What changed**

- **Coupons list:**
  - A header with Add coupon, and a filter bar with filter and sort.
  - A card table.
  - Status reads Still running (quiet green), Past its date or Used up (neutral).
- **Coupon editor:**
  - A header with the code, its state, and a line of facts (kind · times used).
  - A Generate button for new codes: eight characters, with none that can be misread.
  - Titled cards: Coupon details, Restrictions and Usage limits.
  - The rarer restrictions (products, categories, customers, other offers) sit behind "More restrictions". It shows how many are in use, and it opens by itself when a restriction is in use or has an error.
  - A usage limit of zero shows as empty, with "No limit" in its place.

**Why**

- The editor was one long form holding every restriction.
- "0" beside "Times it can be used in total" read as "cannot be used".

**Desktop**

- Details and restrictions sit in the main column, and limits in the side column.
- The save bar shows its state.

**Mobile**

- One column.
- The Generate button stays beside the code box.

**Accessibility**

- The disclosure is a button with `aria-expanded`.
- An error inside it opens it and focuses the field.

**Limitations**

None known.

## Reports

**What changed**

- A page header with Refresh.
- The chart, "How this is worked out" and Best sellers are titled cards.
- The breakdown is a compact sum: its subtotal (Sales) and total are weighted and ruled off.
- Best sellers is a card table, with its ranking control in the card's header.

**Why**

- The same heavy chart as the dashboard.
- Loose sections.
- A breakdown with full-height rows spread the sum apart.

**Desktop**

It reads top to bottom:

- the headline figures;
- the trend;
- how the headline is made up;
- what sold.

**Mobile**

- Figures go two across, then one.
- The chart keeps its labels.
- Best sellers turns into cards.

**Accessibility**

The chart keeps its data table. The ranking is a labelled group of buttons.

**Limitations**

None known.

## Account and settings

**What changed**

- The account screen is left-aligned with every other screen, which fixes the centred column.
- It has a page header and two titled cards (Your details, Password).
- The not-found screen keeps an `h1`.

**Why**

The centred narrow column did not line up with any other screen.

**Desktop and mobile**

A single column of cards with the same left edge as every other page.

**Accessibility**

Unchanged behaviour: changing the email asks for the current password, and a new password's rules are stated before typing.

**Limitations**

- The administrator's settings page lives in wp-admin, where administrators work, and was left in wp-admin's own look on purpose (see the audit).

## Loading, empty and error states

- **Loading:** skeletons are shaped like the page on its way: a list, an editor, a record, a form or the dashboard. There is no page-centred spinner.
- **Empty:** says what to do next and offers the action that does it.
- **Error:** the shared failure card. A request refused because the session expired offers "Sign in again", not "Try again".
- **Checks:** `run-failures.js` takes the data away from every screen, then makes the server fail three ways, and checks each case.

## Deliberate deviations from the first draft of the standard

These were recorded in `docs/UI-STANDARD-1.3.md` when they were made:

- A read-only field keeps its focus ring.
- Product states use WordPress's own words ("Pending", not "Pending review").
- Filters on phones fold under the search rather than opening a drawer.
- The editor stacks main-first.
- The coupon words are Still running, Past its date and Used up.
- A new record says "Not saved yet".
- The stylesheet budget was raised from 100KB to 110KB raw and from 20KB to 22KB gzipped.
