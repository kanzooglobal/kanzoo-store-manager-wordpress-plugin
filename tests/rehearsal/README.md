# Activation rehearsal

These scripts answer one question: **if this plugin were installed on a real
WordPress site right now, would anything break?**

The unit tests check behaviour and the browser suites check the portal, but
neither runs the code path that matters most on day one — WordPress loading the
plugin file, calling the activation hook, and booting on `plugins_loaded`. A
mistake there is not a failing test; it is a white screen on the client's site,
often with the plugin half-installed and the admin locked out.

So this stubs the WordPress surface the plugin touches on the way up and runs
that path for real, converting every notice, warning and deprecation into a
counted failure.

## Running it

```
php tests/rehearsal/rehearse.php without-wc
php tests/rehearsal/rehearse.php with-wc-frontend
php tests/rehearsal/rehearse.php with-wc-admin
php tests/rehearsal/callbacks.php
php tests/rehearsal/translations.php
php tests/rehearsal/translations.php without-wc
php tests/rehearsal/uninstall-rehearsal.php
php tests/rehearsal/uninstall-rehearsal.php multisite
```

Each exits non-zero on the first problem, and CI runs all of them.

## Why three separate processes

`function_exists( 'WC' )` cannot be undone once WooCommerce is declared, so a
single process cannot honestly rehearse both a site that has WooCommerce and a
site that does not. Each scenario therefore gets its own process, and each run
**asserts which path it took**. An earlier version of this did not, quietly
tested the "WooCommerce missing" path three times, and reported everything as
fine — including a boot it had never run.

## What each script covers

| Script | Question |
| --- | --- |
| `rehearse.php` | Does activation and boot survive, and does a site without WooCommerce degrade to a notice instead of a fatal? |
| `callbacks.php` | Could any callback handed to WordPress fatal on the type of an argument WordPress passes? |
| `translations.php` | Does anything ask for a translation before `init`, which WordPress 6.7 reports as a mistake? |
| `uninstall-rehearsal.php` | Does removing the plugin work with none of its code loaded, and does it leave the store's data alone? |

## The stubs are not a WordPress emulator

They do the least that lets the plugin proceed. Where a stub differs from
WordPress in a way that would matter, the difference is closed deliberately —
`WP_Role::remove_cap()` writes through to the stored roles here, for instance,
because otherwise the uninstall checks would pass for the wrong reason.

Anything these scripts cannot reach — database queries, real WooCommerce CRUD,
rendering — belongs in the unit tests or the browser suites instead.
