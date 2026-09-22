# Testing

## Automated

```bash
composer run test   # unit tests
composer run lint   # WordPress coding standards + PHP 7.4–8.x compatibility
```

`tests/` covers the logic that has no WordPress behaviour to borrow and every
reason to be wrong: portal path parsing, settings sanitisation, accent colour
derivation and contrast, the custom field schema, the reserved key guard, and
whether every string the interface reads is actually defined on the server.

These tests stub the handful of WordPress functions the units under test call.
They are not a substitute for running the plugin on a real site, and they do not
pretend to be.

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
| `define( 'KZSM_DISABLE_ADMIN_BLOCK', true )` set | Store Manager reaches wp-admin again |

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

### Security

| Case | Expected |
| --- | --- |
| `GET /wp-json/kanzoo-store-manager/v1/dashboard` signed out | HTTP 401 |
| Same request as a Subscriber | HTTP 403 |
| Any write without `X-WP-Nonce` | HTTP 403 |
| `POST /profile` with a `role` or `ID` field | Ignored; role and user unchanged |
| Product named `<img src=x onerror=alert(1)>` | Rendered as text everywhere it appears |
| Store name set to a script tag | Rendered as text in the shell |
| Diagnostics tab as a Store Manager | Not reachable |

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

### Browser

Current Chrome, Firefox, Safari and Edge. The console should be clean: no
errors, no failed network requests, no unhandled rejections.
