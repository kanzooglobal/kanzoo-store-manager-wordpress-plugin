# Portal interface audit, before 1.3.0

This report describes the `/manage/` portal as it stood at 1.2.2 (`4d0fce7`). It was written before any 1.3 change. Screenshots of every screen were taken at 1440, 1024 and 390 pixels against the browser harness (`tests/browser`, mock data). They are kept with the QA artifacts, not in the repository. `docs/UI-STANDARD-1.3.md` is the standard written from this audit.

This file is kept in the repository only.

## 1. Architecture

| Area | How it is built |
| --- | --- |
| Runtime | Plain ES modules and no build step. `assets/js/app.js` routes, and screens load on demand from `assets/js/views/`. |
| DOM | Every node is built by `el()` in `core/dom.js`, with `textContent` only. The only markup path is the sanitising rich-text editor. |
| Components | `ui/components.js`: button, iconButton, card, stat, statChange, badge, table, thumbnail, emptyState, alert, failureCard, field, input, select, textarea, checkbox, toggle, searchInput, inputGroup, sortButton, menuButton, pagination, chip, segmented, pageHeader, section, skeleton. Separate modules: `modal.js` (dialog and confirmDialog), `toast.js`, `picker.js`, `media-picker.js`, `richtext.js`, `chart.js`. |
| Shell | Rendered by the server (`templates/app.php`); `ui/shell.js` adds the behaviour. The navigation comes from `ModuleRegistry::navigation()`. |
| Styles | One stylesheet, `assets/css/app.css` (73,237 bytes; 15,230 gzipped), in 14 numbered sections. |
| Brand colour | The server writes the accent tokens inline (`Assets::brand_css`), including derived hover, text and edge values, for light and dark separately. |
| Dark mode | Present, through `prefers-color-scheme`, with its own neutral and status tokens. |
| Icons | One inline SVG sprite of 44 stroke icons on a 24px grid (`assets/icons/sprite.svg`). |

## 2. Design tokens found

| Kind | Tokens | Assessment |
| --- | --- | --- |
| Colour | accent (7 derived values), canvas, surface, raised, sunken, hover, border, border-strong, text, muted, subtle, inverse; success, warning, danger and info, each with a background | Sound. Contrast was measured, not guessed. Missing: a subtle border for dividers inside a card, a selected state, a focus token, and a sidebar token. |
| Spacing | 4 to 64 on a 4px base | Sound, and used almost everywhere. |
| Radius | 6, 10, 14, 20, pill | Too many steps, used loosely. Cards use 14px, dialogs 20px and badges a pill, which reads soft and "bubbly" next to 10px controls. |
| Shadow | sm, default, md, lg | Cards carry a shadow as well as a border. That doubles the edge. |
| Type | 12, 13, 14, 15, 17, 20, 24 and 30px | There are no roles, only sizes. Sizes are picked per component, so a card title (15px) and a section title (17px) are not related to each other. |
| Control height | 38, 32 and 44px | Fine, but touch pointers get the same 38px. |

About 18 hard-coded colour values remain outside the token block: the modal scrim, the photo-grid overlay, the invalid-focus ring, the danger button's text, and the select chevron (which cannot read a variable).

## 3. Layout primitives

| Primitive | State |
| --- | --- |
| App grid | A 248px sidebar and a fluid shell. The sidebar is `position: sticky; height: 100vh`, so its white surface ends at the viewport on long pages. |
| Top bar | 60px, blurred canvas. It carries the page's `h1` and the contextual primary action. The page body repeats a title only on the dashboard. |
| Page | 1240px max, and 780px for "narrow" pages. Narrow pages are centred, so the account page does not line up with every other screen. |
| Editor | Main column plus a 340px sticky side column, stacking below 1100px. |
| Save bar | Sticky to the bottom, full bleed, with its state on the left. It is used by the product, coupon and stock screens, and inline on each variation. |

## 4. Findings by screen

| Screen | What works | What weakens it |
| --- | --- | --- |
| Shell | Real links, keyboard support, the mobile drawer's layering fixes, skip link, focus moved on navigation | No page header pattern: the title sits in the top bar, far from the content it names. The active item is an accent-tinted pill, the loudest thing in the chrome. There is no grouping. Customers and Account share one icon. |
| Dashboard | Real data, and comparisons that are only shown when the server provides them | A solid-accent 30-bar chart dominates the page. The four stat cards touch the sales panel (no gap between the two blocks). Low stock and out of stock colour their whole number. Two titles show ("Dashboard" in the top bar, "Welcome back" in the page). |
| Products | Filters, sorting, bulk selection, row click opening the product, column priority | Every product name is in link colour, so a column of indigo. The image sits in its own column, which squeezes the name until it wraps. Headers are left-aligned over right-aligned prices. "Showing 1 to 20 of 25" appears twice. Nearly every row carries a green "Published" pill. At 390px the price column is clipped at the table edge. |
| Product editor | Complete, validated, custom fields in context, dirty-state guard | Five heavy cards, each with its title outside the card. Photos are squeezed into the 340px side column. No page header: status, last updated and View product sit in a side card. Save exists only in the bottom bar. |
| Variations | Each variation saves on its own and is protected against conflicts | Every variation is a fully expanded form. An empty photo frame is a square the full width of the card (about 1,100px tall at 1440px). "Sale ends" wraps alone onto a new row. Twenty variations make a page more than 20,000px long. |
| Inventory | Fast inline editing, stale-edit protection, variation grouping | Every product is its own card with a 16px gap. That spends most of the screen on chrome, and the list reads as a stack of unrelated boxes rather than one list. |
| Orders | Search, status and date filters, keyboard-openable rows | At 390px the status column is gone: the one thing a fulfilment list is for. The two date inputs wrap onto a third line. |
| Order detail | Guided status change with an explanation of its effect | No header summarising the order (number, status, date, total). Print uses the copy icon. The Paid badge stretches the full card width. Date, payment, addresses and contact are mixed in one card titled "Customer". |
| Coupons | Human wording, pickers for products and categories | The editor is one long form holding every restriction. The save bar's buttons sit beside the state instead of at the end of the bar. |
| Reports | Accurate comparisons, "How this is worked out", best sellers | The same heavy chart. "Amount" is left-aligned over right-aligned figures. |
| Account | Clear, short | Centred narrow column, out of line with every other screen. |
| Settings | Administrator-only, in wp-admin, already split into tabs | Deliberately native to wp-admin, where administrators work. Out of scope for the portal's visual language. |

## 5. Cross-cutting issues

1. **Hierarchy.** Titles, links and badges are all weighted alike. Accent colour marks links, active navigation, chart bars, primary buttons and selected states at once, so it no longer means "act here".
2. **Consistency.**
   - Section titles sit outside cards on editors and inside on lists.
   - Table headers are uppercase and letter-spaced, while the rest of the interface is sentence case.
   - Numeric headers are not aligned with their values.
3. **Density.** Cards use 20px padding plus a 14px radius plus a shadow, and list rows are 64px or more. Those are marketing-page proportions on an operational screen.
4. **Responsive.**
   - Tables rely on column hiding. The products and orders tables lose price and status on a phone rather than changing shape.
   - Filters wrap into ragged rows.
5. **States.** Empty, error and loading states exist and share components. The skeleton is generic: four cards and a block on every screen, so it does not resemble the page it stands in for.
6. **Icons.** Coherent set. Print uses the copy icon, and customers and account share the person icon. There are no icons for print, customers, calendar, grip or sliders.
7. **Motion.** Restrained and reduced-motion aware. Page content fades in, and nothing else animates spatially: menus, dialogs and the drawer appear without origin.
8. **Accessibility.** This is strong and must be kept:
   - measured contrast
   - axe clean in both schemes
   - focus rings
   - `aria-sort` on headers
   - labelled icon buttons
   - live regions for status and toasts
   - a focus trap in dialogs

   Risks for the redesign: anything that moves focus, hides content responsively, or adds disclosure widgets.

## 6. What 1.3 keeps

- The no-build ES module architecture.
- `el()` as the only way nodes are made.
- The components as the only way screens draw primitives.
- The contrast measurements.
- The brand-colour derivation.
- Dark mode.
- Every fix documented in `app.css` comments: the zero-specificity reset, enforced `[hidden]`, the table wrapper's containing block, the scrim below the sidebar, the chart axis overflow, and the menu moved to the body so it is not clipped.
