# Roadmap

Each phase ships a finished, usable section. A section that is not finished is
not registered, so it is absent from the portal rather than present and empty.

| Phase | Scope | Status |
| --- | --- | --- |
| 1 | Foundation: bootstrap, requirements gate, autoloader, container, module registry, role and capabilities, `/manage/` routing, authentication guard, wp-admin restriction, application shell, design system, live dashboard, account, REST foundation, field provider contracts, site diagnostics, administrator settings | **Complete** |
| 2 | Products: service and API, list with search, filters, sorting and pagination, simple product creation and editing, pricing, inventory basics, categories, tags, status, duplicate and trash | **Complete** |
| 3 | Media and custom fields: featured image, gallery, upload handling, provider implementations (approved meta, ACF), field sections, validation, safe persistence | **Complete** |
| 4 | Attributes and variations: shared and product-owned attributes, variable products, variation generation and editing, variation images, pricing, inventory, variation custom fields | **Complete** |
| 5 | Inventory: dedicated screen, search, filters, inline stock editing, variation stock, low-stock and out-of-stock views | **Complete** |
| 6 | Orders: list, search, filters, order detail, status updates, HPOS verification | **Complete** |
| 7 | Coupons: list, creation, editing, usage restrictions, usage limits, deletion, checkout verification | **Complete** |
| 8 | Analytics: dashboard revenue metrics, reports screen, date ranges, sales over time, product performance | **Complete** |
| 9 | Branding and settings: remaining branding controls, module and access settings refinements | **Complete** |
| 10 | Polish: responsive, accessibility, security, performance, UX, error and empty state review, browser and regression testing | **Complete** |
| 11 | After the first install: the ACF integration tested and corrected, custom field sections resolved per product, stock saved a shelf at a time, products changed in bulk from the list, descriptions written as words rather than as markup, a read-only Customers section, fulfilment worked as a run of orders with a printable slip, a coupon's products and categories made editable, and the catalogue taken out to a spreadsheet and numbers brought back | **Complete** |
| 12 (1.2) | After an audit of 1.1.1: products with variations created from the portal, not only edited there; ACF fields shown only once an administrator approves each one; ACF's conditional logic followed; file fields that take documents; galleries put in order with ACF's limits; every save checked whole and written all or nothing; stored descriptions that can never run in the editor; stock shown and guarded where WooCommerce keeps it; coupons that work through their last day; every matching order found under HPOS, with each order route authorised against its order; and reports that count by Analytics' own date setting and average | **Complete** |

## Deliberately deferred

These are not built, and the architecture does not prevent them:

Refund management, editing customers, reviews, supplier management, purchase
orders, multi-location inventory, granular staff permissions, advanced
analytics, notifications, shipping integrations and labels, custom dashboards,
AI-assisted product writing, a mobile client and multi-store support.

Products can now be exported to a spreadsheet, and four columns of one can be
imported back onto products that already exist. Creating and deleting products
from a file stays with WooCommerce's own importer, in wp-admin, where somebody
who understands those consequences is standing.

Customers are now listed and read; editing one means editing a WordPress user
account, which is administration rather than shopkeeping and stays in wp-admin.

The REST namespace is versioned (`kanzoo-store-manager/v1`) and the module,
field provider and permission layers are all extension points, so each of these
is an addition rather than a rewrite.
