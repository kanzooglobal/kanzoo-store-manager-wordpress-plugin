# Browser tests

These drive the real portal in a real browser and assert what a person would
see. Between them they have caught defects that neither the unit tests nor a
careful read of the code found: a submit button outside its form so saving did
nothing, a shadowed variable that broke Clear filters, mobile-only chrome
showing at desktop width, a base CSS rule out-specifying every component, the
`hidden` attribute being defeated by a component's `display`, a section that
stayed unhighlighted while you were inside it, and a page title printed twice.

## What this is, and what it is not

**It is** the portal's own templates, stylesheet, icons and JavaScript, served
exactly as the plugin serves them, driven by Playwright.

Two of the suites are sweeps rather than scripts. `run-accessibility.js` runs
axe against every screen in both colour schemes and then walks each one with the
Tab key; `run-failures.js` takes the data away from every screen, and then makes
the server fail three different ways, and checks that each one says so and
offers a way out that can actually work. Both were written after finding
defects: text below the contrast body text needs on every screen in the portal,
and a Try again button on two screens that offered itself to somebody whose
session had expired, where pressing it could only fail.

**It is not** a WordPress test environment. `wp-shim.php` is a throwaway stand-in
for the handful of WordPress functions the portal's templates call, and
`products-mock.js` returns fixed data in the shape the REST endpoints return.
Nothing here exercises WooCommerce, the database, capabilities, rewrite rules or
the REST layer. Those are covered by the unit tests under `tests/unit/` and, for
the parts that only a real site can prove, by the checklist in
`docs/TESTING.md`.

Read it as: *the interface behaves correctly given a correct server*. The
server being correct is asserted elsewhere.

## Running them

```bash
cd tests/browser
npm install
npx playwright install chromium   # skip where a browser is already provided
node server.js &                  # serves the portal on http://localhost:8765
node run-shell.js                 # shell, dashboard, account, accessibility
node run-products.js              # products list and editor
node run-custom-fields.js         # a store's own fields, on products and variations
node run-inventory.js             # stock screen and inline editing
node run-orders.js                # orders list, order, status changes
node run-coupons.js               # coupons list and editor
node run-reports.js               # reports, charts, date ranges
node run-accessibility.js        # WCAG on every screen, then the keyboard
node run-failures.js             # every screen with nothing, and with an error
```

`products-mock.js` is loaded once when the server starts, so a change to the
fixtures needs the server restarting before a suite will see it.

Each suite prints one line per check and exits non-zero if any fails. Set
`KZSM_SHOT_DIR` to collect the screenshots somewhere other than this directory.

Where a browser is already installed — as in a CI image that ships one — point
Playwright at it with `PLAYWRIGHT_BROWSERS_PATH` rather than downloading
another.

## Adding to them

A check earns its place by failing for a real defect. Prefer asserting what
somebody would notice — "the price column is still on screen at 390 pixels",
"leaving with unsaved changes asks first" — over asserting implementation. Half
of the defects above were found by a check written for something else entirely,
which is an argument for breadth.

Keep the mock honest: it should return what the real endpoint returns, including
its awkward cases. `products-mock.js` deliberately includes a product with no
SKU, a variable product, a product whose customer name contains markup, a
product whose price the sale schedule left behind, a version token that
triggers the conflict response, and a best-selling product that has since been
deleted.

The reporting fixtures are a pure function of the date, reckoned from a fixed
"now", so the same range always returns the same numbers and a check can assert
on them. They also reproduce the arithmetic WooCommerce's own figures satisfy —
sales are gross less discounts and refunds, and the total is sales plus tax and
delivery — because a check that the breakdown reconciles is worthless against a
mock whose numbers never did.
