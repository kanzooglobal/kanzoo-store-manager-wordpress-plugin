# Kanzoo Store Manager: interface standard (1.3)

This standard is binding. Every screen in the `/manage/` portal is built to it, and a change that departs from it either updates this document in the same commit or is not made. It was written from `docs/UI-AUDIT-1.3.md`.

The product should feel calm, precise, useful, premium, efficient, friendly and confident. Premium comes from spacing, type, alignment, hierarchy and good states. It does not come from decoration. When in doubt, remove.

This file is kept in the repository only.

---

## 1. Principles

1. **Every screen answers three questions in three seconds.** Where am I? (The page title, and the breadcrumb in the top bar.) What can I do here? (The header's actions.) What needs my attention? (Status and alerts, ahead of everything else on the page.)
2. **Three layers, three weights.**
   - **Chrome** (sidebar, top bar, account menu) is quiet: canvas-coloured, no shadows, muted text.
   - **The working surface** (cards, tables, forms) is where attention sits: white, bordered, readable.
   - **Status and actions** (the primary button, status badges, errors) carry the only strong colour.
3. **Colour means something.** The accent marks what can be acted on or what is selected. Green, amber, red and blue mean success, warning, danger and information. None of these is decoration.
4. **One primary action per context.** A page header has at most one primary button. A dialog has one. A card has none unless it is its own form.
5. **Real or absent.** No control is shown that does nothing. No figure is shown that the server did not provide. No comparison is implied without its data.
6. **Merchant language.** Never REST, meta, post type, taxonomy, nonce, AJAX, PHP or database. See section 12.

---

## 2. Tokens

All values live in the tokens layer at the top of `assets/css/app.css`. Components use tokens and never literal values. The only exceptions are the few places CSS cannot read a variable (an SVG data URI), which are commented.

The accent is written by the server from the store's chosen colour. The stylesheet's accent values are fallbacks, and so is every derived value: hover, active, text, edge and ring.

### Colour

| Role | Token | Light | Dark |
| --- | --- | --- | --- |
| App background | `--kzsm-canvas` | `#f6f7f9` | `#0d1017` |
| Sidebar | `--kzsm-sidebar` | canvas | canvas |
| Surface (cards, tables) | `--kzsm-surface` | `#ffffff` | `#151a23` |
| Elevated surface (menus, dialogs) | `--kzsm-surface-raised` | `#ffffff` | `#1a202b` |
| Sunken (wells, disabled, code) | `--kzsm-surface-sunken` | `#f1f3f6` | `#11151d` |
| Hover | `--kzsm-surface-hover` | `#f4f5f8` | `#1e242f` |
| Selected | `--kzsm-surface-selected` | accent at 6% | accent at 12% |
| Border | `--kzsm-border` | `#e2e5ea` | `#262d3a` |
| Border, subtle (dividers inside a surface) | `--kzsm-border-subtle` | `#eceef2` | `#1f2531` |
| Border, strong (form controls) | `--kzsm-border-strong` | `#cbd1da` | `#39424f` |
| Text, primary | `--kzsm-text` | `#12161f` | `#eef1f6` |
| Text, secondary | `--kzsm-text-muted` | `#5c6575` | `#a3adbd` |
| Text, muted (meta, hints, headers) | `--kzsm-text-subtle` | `#667080` | `#808b9c` |
| Primary action | `--kzsm-accent` | from the brand | from the brand |
| Primary hover | `--kzsm-accent-hover` | from the brand | from the brand |
| Accent as text | `--kzsm-accent-text` | from the brand | from the brand |
| Success | `--kzsm-success`, `--kzsm-success-bg` | `#18794e` on `#e6f6ee` | `#63d29b` on `#10291e` |
| Warning | `--kzsm-warning`, `--kzsm-warning-bg` | `#9a5b00` on `#fdf1e0` | `#f0b45e` on `#2c1f0c` |
| Danger | `--kzsm-danger`, `--kzsm-danger-bg` | `#b3251e` on `#fdeceb` | `#f6837c` on `#2d1414` |
| Information | `--kzsm-info`, `--kzsm-info-bg` | `#1a5fb4` on `#e8f0fb` | `#7eb0f0` on `#12203a` |
| Focus | `--kzsm-focus` | accent | accent |

Every text colour was measured against the surface it sits on. Primary, secondary and muted text all reach 4.5:1 on the surface, the canvas and the sunken surface, in both schemes. A new colour pairing is measured before it is used.

### Spacing

The scale is 4, 8, 12, 16, 20, 24, 32, 40, 48 and 64px (`--kzsm-space-1` to `--kzsm-space-16`). Nothing else is used. The only exceptions are hairlines (1px and 2px borders) and the 2px focus offset.

| Use | Value |
| --- | --- |
| Label to control; help text under a control | 8 / 4 |
| Between fields in a form | 16 |
| Card padding | 20 (16 on phones) |
| Between cards in a column | 16 |
| Between page sections | 32 |
| Page padding | 32 × 24 on desktop, 24 × 16 on tablets, 20 × 16 on phones |
| Table cell | 12 × 16 |

### Radius

| Element | Token | Value |
| --- | --- | --- |
| Badge, thumbnail, small tools | `--kzsm-radius-sm` | 6px |
| Input, button, menu item | `--kzsm-radius` | 8px |
| Card, table surface, menu | `--kzsm-radius-lg` | 12px |
| Dialog, drawer edge | `--kzsm-radius-xl` | 16px |
| Avatar, switch, dot | `--kzsm-radius-pill` | round |

### Elevation

Surfaces are separated by a border and a change of surface first. A shadow is added only to things that float.

| Level | Token | Used by |
| --- | --- | --- |
| 0 | none | the chrome, sections inside a card |
| 1 | `--kzsm-shadow-xs` | cards and table surfaces (barely visible; it only softens the border) |
| 2 | `--kzsm-shadow-md` | menus, the floating save bar, the chart readout |
| 3 | `--kzsm-shadow-lg` | dialogs, the mobile navigation drawer, toasts |

### Motion

| Token | Value | Used by |
| --- | --- | --- |
| `--kzsm-duration-fast` | 120ms | hover, press, menu open |
| `--kzsm-duration` | 160ms | toggles, disclosure, toasts |
| `--kzsm-duration-slow` | 220ms | the drawer, the dialog |
| `--kzsm-ease` | `cubic-bezier(0.2, 0, 0, 1)` | everything |

Motion explains where something came from:

- A menu grows from its trigger.
- A dialog settles in place.
- The drawer slides from its edge.
- A disclosure opens downward.

Nothing floats, bounces, pulses on its own or moves in the background. The one exception is the saving dot, which is reduced-motion aware. Under `prefers-reduced-motion` every duration becomes instant.

---

## 3. Typography

The system UI font stack, with no web font downloaded. Numbers in tables, totals and statistics use `font-variant-numeric: tabular-nums`.

| Role | Token | Size / line | Weight | Colour | Notes |
| --- | --- | --- | --- | --- | --- |
| Page title | `--kzsm-type-page-title` | 22/28 (20/26 on phones) | 600 | primary | `h1`, one per page, in the page header. Letter-spacing −0.015em. |
| Section title | `--kzsm-type-section-title` | 16/22 | 600 | primary | `h2`. Above a group of cards, or at the top of a card. |
| Card title | `--kzsm-type-card-title` | 14/20 | 600 | primary | `h2` or `h3` inside a card header. |
| Body | `--kzsm-type-body` | 14/21 | 400 | primary | Default text, table cells, inputs. |
| Body small | `--kzsm-type-body-sm` | 13/19 | 400 | secondary | Help text, supporting lines. |
| Label | `--kzsm-type-label` | 13/18 | 500 | primary | Form labels, filter labels, statistic labels. |
| Caption | `--kzsm-type-caption` | 12/16 | 400–500 | muted | Meta lines, timestamps, table headers, badges. |
| Statistic | `--kzsm-type-stat` | 26/30 | 600 | primary | Headline figures. Letter-spacing −0.02em. Tabular. |

Table headers are sentence case at the caption size, never uppercase. There are no other sizes. Marketing-scale type (30px and above) is not used inside the application.

---

## 4. Layout

| Part | Rule |
| --- | --- |
| Sidebar | 240px, canvas-coloured, with a subtle right border. At 1024px and below it becomes a drawer over a scrim. The drawer's layering (sidebar above the scrim, dialogs above both) is fixed and must not regress. |
| Top bar | 56px, canvas-coloured and sticky. It holds the mobile menu button, the breadcrumb (section, then the current record) and the account menu. It holds no page actions. On a section's own page at 1025px and wider the breadcrumb would only repeat the `h1`, so it stays out of sight; below that, where the sidebar is folded away, it keeps the page's name in view. |
| Page | Max width 1200px, aligned to the left edge of the content area, never centred alone. A form page limits its form to 760px but keeps the same left edge. |
| Page header | See section 5. |
| Editor | Main column plus a 320px side column from 1100px up. Below that, one column, main first. A record's status is in its page header, so stacking main first never pushes it below the form. |
| Save bar | Sticky to the bottom of the content area, spanning the content width, raised with `--kzsm-shadow-md`. |

**Breakpoints:**

| Width | Change |
| --- | --- |
| 1280 | wide |
| 1100 | the editor becomes one column |
| 1024 | the navigation becomes a drawer |
| 768 | tables become cards |
| 640 | phone spacing and type |

Every screen is reviewed at 1440, 1280, 1024, 768, 430, 390 and 375px. No screen may scroll sideways as a page. A table may scroll inside its own surface only when every column is essential, and none currently is.

---

## 5. Page header

Every screen starts with the same block, drawn by `pageHeader()`:

```
‹ Products                                            (back link, detail screens only)
Classic Linen Shirt   [Published]        [View in store]  [Save changes]
Last updated 12 minutes ago · Simple product
```

- **Title**: the page `h1`. It names the record on detail screens and the section on lists.
- **Status**: at most one badge, beside the title.
- **Subtitle or meta**: one line of secondary text. On lists it says what the screen is for. On records it gives facts: dates, type, counts.
- **Actions**: right-aligned, primary last. They wrap under the title on phones.
- **Back link**: the parent list, on detail screens. The top bar's breadcrumb carries the same trail.

---

## 6. Components

All components live in `assets/js/ui/`. Screens compose them and do not restyle them. A component a second screen needs is made shared, not copied.

### Buttons

| Variant | Use | Look |
| --- | --- | --- |
| Primary | The one main action | Accent fill, contrast text |
| Secondary | Other actions | Surface, strong border |
| Quiet (ghost) | Low-emphasis actions, toolbars, "Cancel" beside a primary action in a bar | No fill until hovered |
| Danger | Confirming something destructive, in a dialog | Danger fill |
| Danger quiet | Starting something destructive (Move to trash, Remove) | Quiet, danger text |
| Icon-only | Dense rows, the kebab menu, close | 36px square, always with an `aria-label` |

- **Heights:** 36px by default, 32px small, 40px large. Controls reach at least 40px on touch pointers.
- **Busy:** a spinner in place of the label, with width kept.
- **Disabled:** 50% opacity, no hover.

### Forms

- The label sits above its control.
- **Label:** 13px, weight 500.
- **Optional fields:** "(optional)" in muted text. Required fields are not starred, because a field is required unless it says otherwise.
- **Help:** 13px secondary, under the control.
- **Error:** 13px danger with an icon, under the control, linked by `aria-describedby`.
- **Controls:** 36px tall (40px on touch), strong border, 8px radius.
- **Hover:** the border darkens.
- **Focus:** accent border plus a 3px accent ring.
- **Invalid:** danger border, and a danger ring on focus.
- **Disabled:** sunken fill, muted text.
- **Read-only:** sunken fill, primary text. It keeps its focus ring: a read-only box can still be focused, read aloud and copied from, and a keyboard user has to see where they are.
- **Dependent controls:** when a controlling switch is off (Count stock), its dependent controls are hidden, not shown disabled.
- **Several failed fields:** a summary alert above the form names each one, and each field shows its own error.

### Tables

One table component (`table()`) and one look:

- **Surface:** a card with a 12px radius. The header row sits on the surface with a subtle bottom border.
- **Header cells:** caption style, sentence case. Numeric headers align right with their values.
- **Rows:** 56px tall, with subtle dividers. A short column of figures read as a sum (how a total is worked out) uses the compact rows, 44px, with its subtotal and total rows set apart by weight and a stronger divider.
- **Hover:** hover surface.
- **Selected:** selected surface.
- **The identity cell** (thumbnail, name, one line of meta) comes first. The name is primary text at weight 500. Links in rows are not accent-coloured: the row itself shows it opens.
- **Numbers:** right-aligned, tabular.
- **Dates:** secondary text.
- **Actions:** a kebab menu in the last column.
- **Loading:** skeleton rows in the table's own shape.
- **Empty:** an empty state inside the surface.
- **Pagination:** below the surface, with the status on the left and the controls on the right.
- **At 768px and below:** a table marked `cards` becomes a list of cards. Each shows the identity cell, then the remaining cells as label and value, with the columns the screen marks as essential kept on the first line.

### Badges

- **Size:** 22px tall, 6px radius, caption size, weight 500.
- **Tones:** neutral, success, warning, danger and info.
- **Dot:** an optional leading dot marks a state (stock, order status).
- **Quiet:** tones the dot only and leaves the label neutral. It is used where one state is the norm on almost every row (Published, In stock), so a column of normal rows is not a column of colour.

### Cards

- Surface, border, `--kzsm-shadow-xs`, 12px radius.
- **Header:** card title plus optional actions, with a subtle divider only when the body is a table or list.
- **Body padding:** 20px.
- Use a card to group what saves or reads together. Do not wrap every few fields in a card: inside a card, subsections are separated by a heading and space, not by more cards.

### Menus

- Raised surface, 12px radius, `--kzsm-shadow-md`, 4px inner padding.
- **Items:** 36px, 8px radius, optional 16px icon.
- **Destructive items:** last, after a separator, in danger text.
- **Keyboard:** arrow keys, Home and End, Escape, and focus returned to the trigger.
- **Placement:** placed against the trigger in the viewport, never clipped by a scrolling parent.

### Dialogs

- Only for focused tasks: confirmations, short choices, the media picker.
- Never a product form.
- Width 440px (confirmation) or 920px (picker).
- Title, text, then actions right-aligned with the primary last.
- **Destructive confirmation:** the confirm button is Danger and names the action ("Move to trash", not "OK").
- **Focus:** trapped inside, and restored on close.
- **Closing:** Escape and a click outside mean cancel.

### Drawers

The mobile navigation only. A drawer slides from its edge over a scrim, traps nothing it does not own, and closes on Escape, on the scrim and on navigation.

Filters on phones are not a drawer. At 640px and below they fold under the search behind a "Filters" button that shows how many are in use, and open in place, so the list they change stays in view.

### Toasts

- Bottom right, 360px wide on desktop. Full width at the bottom on phones.
- At most three at a time: the oldest leaves first.
- **Durations:** success 4s, information 5s, errors 8s, and any toast stays while hovered or focused.
- **Wording:** short, past tense and specific, such as "Product saved", "Stock updated", "Coupon created" or "Order marked Completed".
- Errors are never only a toast when a field is at fault: the field shows it.

### Empty, loading and error states

- **Empty:** icon, one-line title, one sentence of what to do, and the action that does it.
  - "No products yet". "Add your first product to start building your catalogue." [Add product]
  - Filtered to nothing: "No orders match these filters" [Clear filters]
- **Loading:** skeletons shaped like the page they stand in for: header, filter bar and table rows for a list; header and two columns for an editor. No page-centred spinner.
- **Error:** the shared failure card. "We couldn't load your products." "Check your connection and try again." [Try again]. A request refused because the session expired offers "Sign in again" instead.

### Save state

An editor always shows one of four states beside its Save button:

| State | Dot | Text |
| --- | --- | --- |
| New | grey | "Not saved yet" (a record that does not exist yet and has not been touched) |
| Saved | green | "All changes saved" |
| Unsaved | amber | "Unsaved changes" |
| Saving | accent, pulsing | "Saving…" |
| Could not save | red | "Could not save" |

Leaving with unsaved changes asks first. Leaving with nothing changed does not.

---

## 7. Status language

One word per state, everywhere: lists, detail screens, filters, the dashboard, toasts.

| Concept | Words used |
| --- | --- |
| Product visibility | WordPress's own names (Published, Draft, Pending, Private, Scheduled) |
| Product availability | In stock, Low stock, Out of stock, On backorder |
| Variation | Available, Unavailable |
| Order | WooCommerce's own status names (Pending payment, Processing, On hold, Completed, Cancelled, Refunded, Failed) |
| Coupon | Still running, Past its date, Used up |
| Saving | Not saved yet, All changes saved, Unsaved changes, Saving…, Could not save |

Tones:

| Tone | States |
| --- | --- |
| Success | Completed, Still running, Available |
| Warning | Low stock, On backorder, Pending, On hold, Pending payment |
| Danger | Out of stock, Failed, Could not save |
| Info | Processing, Scheduled |
| Neutral | Draft, Private, Cancelled, Refunded, Past its date, Used up, Unavailable |

Published, In stock, a coupon that is still running and an available variation use the quiet green variant, because they are the normal state. The words for product and order states come from WordPress and WooCommerce, translated by them, so the portal says what the rest of the store says.

## 8. Icons

- One set: the inline sprite `assets/icons/sprite.svg`, on a 24px grid, 1.7px stroke, round caps and joins.
- **Sizes:** 16px in controls, menus and badges; 20px in the navigation; 24px in empty states.
- An icon is added to the sprite in the same style, never taken from elsewhere. No emoji.
- An icon beside a label is decoration (`aria-hidden`). An icon alone carries an `aria-label` on its button.

## 9. Tooltips

Tooltips are used only to name an icon-only control or to add one short explanation. They are never the only place essential information lives, and they appear on focus as well as hover.

## 10. Accessibility

- WCAG 2.1 AA, with axe clean in both colour schemes on every screen. The browser suites enforce this.
- Every interactive element is reachable and operable by keyboard, with a visible focus ring (2px accent, 2px offset). Focus is never removed without being replaced.
- Focus moves to the page on navigation, into a dialog on open and back on close.
- Status that changes without a page load (saving, filtering counts, toasts) is announced through a live region.
- Colour is never the only signal: a state has a word, and a selection has a tick or a shape.
- Hidden-on-phone content is still reachable (in a menu, a drawer or the record).

## 11. Performance

- **No new dependencies.** No framework, component kit, CSS framework, chart library or animation library.
- **CSS budget:** the portal stylesheet stays under 110KB raw and 22KB gzipped. (The first draft of this standard set 100KB and 20KB; 1.3 came in at about 105KB and 21KB. About a fifth of the raw size is the comments that say why a rule exists, which the house style keeps. 1.2.2 was 73KB and 15KB.)
- **JavaScript:** screens stay lazy-loaded; a change to a shared module is weighed against every screen.
- **Requests:** no request per keystroke. Search is debounced at 300ms, and Enter searches at once. A screen fetches its list once per filter change.

## 12. Copy

- Short, human and specific.
  - "Product saved", not "Product successfully updated."
  - "No orders match these filters", not "No data found."
- Sentence case everywhere, headings and buttons included.
- A button names its action: Save changes, Add product, Move to trash.
- Numbers and dates come from the store's settings (`core/format.js`). No currency symbol or date format is hard-coded.
