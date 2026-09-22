# Integrations

`Kanzoo\StoreManager\Integrations\` maps to this directory.

This is where an adapter for a specific third-party system lives: a custom field
framework, a product add-on, a shipping provider. Each one implements a contract
from `includes/` and is registered on `kanzoo_store_manager_booted`, so the core
of the plugin never needs to know that the third-party system exists.

An integration is written under two rules, and they are not negotiable:

1. **Use the other system's own API.** An ACF field is read and written through
   ACF by field key, not through `update_post_meta()`. A field whose owner
   exposes no safe write API is surfaced read-only, and its stored value is
   never touched.
2. **Never write what was not submitted.** An integration only ever persists the
   keys present in the request, so data it does not manage survives every save.

The first integrations, planned for Phase 3, are the WooCommerce core product
properties, plain registered post meta, and ACF. See `docs/DEVELOPER.md` for the
provider contract and `docs/ROADMAP.md` for what lands when.
