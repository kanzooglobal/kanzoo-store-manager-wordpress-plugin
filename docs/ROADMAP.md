# Roadmap

Each phase ships a finished, usable section. A section that is not finished is
not registered, so it is absent from the portal rather than present and empty.

| Phase | Scope | Status |
| --- | --- | --- |
| 1 | Foundation: bootstrap, requirements gate, autoloader, container, module registry, role and capabilities, `/manage/` routing, authentication guard, wp-admin restriction, application shell, design system, live dashboard, account, REST foundation, field provider contracts, site diagnostics, administrator settings | **Complete** |
| 2 | Products: service and API, list with search, filters, sorting and pagination, simple product creation and editing, pricing, inventory basics, categories, tags, status, duplicate and trash | **Complete** |
| 3 | Media and custom fields: featured image, gallery, upload handling, provider implementations (WooCommerce core, native meta, ACF), field sections, validation, safe persistence | Not started |
| 4 | Attributes and variations: global and custom attributes, variable products, variation generation and editing, variation images, pricing, inventory, variation custom fields, safe bulk actions | Not started |
| 5 | Inventory: dedicated screen, search, filters, inline stock editing, variation stock, low-stock and out-of-stock views | Not started |
| 6 | Orders: list, search, filters, order detail, status updates, HPOS verification | Not started |
| 7 | Coupons: list, creation, editing, usage restrictions, usage limits, deletion, checkout verification | Not started |
| 8 | Analytics: dashboard revenue metrics, reports screen, date ranges, sales over time, product performance | Not started |
| 9 | Branding and settings: remaining branding controls, module and access settings refinements | Partly delivered in Phase 1 |
| 10 | Polish: responsive, accessibility, security, performance, UX, error and empty state review, browser and regression testing | Not started |

## Deliberately deferred

These are not built, and the architecture does not prevent them:

Refund management, customer management, reviews, supplier management, purchase
orders, multi-location inventory, granular staff permissions, advanced
analytics, notifications, shipping integrations and labels, custom dashboards,
product import and export, AI-assisted product writing, a mobile client and
multi-store support.

The REST namespace is versioned (`kanzoo-store-manager/v1`) and the module,
field provider and permission layers are all extension points, so each of these
is an addition rather than a rewrite.
