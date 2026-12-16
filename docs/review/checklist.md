# Local review

The route inventory in routes-before.txt maps to these groups, including their mutations and file downloads. The initial PHP run passed 50 tests with 826 assertions. TypeScript passed. Initial desktop and mobile screenshots cover home, collection, product detail, staff login and dashboard.

| Screens and route families | Work and checks |
| --- | --- |
| /, collection, piece, visit, bag, wishlist | Live card, guide, gallery, branch stock, responsive screenshots, nine looks, guest persistence |
| login, staff/login, register, invite, two-factor, forgot/reset, profile, logout | English, protected identities, intended redirect, expiry |
| account, inbox, track, orders, checkout | Snapshots, fees, privacy, receipts and order lifecycle |
| book, tailoring, desk/appointments, desk/tailoring, desk/materials | Branch clocks, capacity, measurements, quotes, cutting and handover |
| desk, switch, branches, customers, roles, team | Permissions, stale tabs, audit, staff invitations |
| desk/products, desk/stock | Catalogue, historical integrity, stock movements, partial receipts |
| desk/orders, counter, payments, shifts | Proof, verification, refund, reconciliation, walk-ins |
| desk/reports, audit, CSV | Scope, local dates, currencies, sensitive fields |
| desk/setup, desk/settings | First owner, private drafts, inheritance, revision and restore |
| desk/discovery, guides, categories, policies, branches, services, sitemap and robots | No-JS HTML, canonical, social and structured data, redirects, indexing gates |
| language | Remove and verify absent |
| up, storage, infrastructure | Error pages, access, fresh install, rollback, repeat seed, isolated restore, schedules, queue |

## Verification on 16 December 2026

The review used local PostgreSQL 18.7, PHP 8.5.13, Laravel 13.47, Inertia Laravel 2.0.28, Inertia React 2.3.29, React 19.3.1, TypeScript 5.9.3 and Vite 7.3.8. Before and after inventories cover [91 original routes](routes-before.txt) and [109 current routes](routes-after.txt). See the [initial tests](tests-before.txt) and [final suite](tests-after.txt). The final run passed 100 PHP tests with 1,610 assertions.

- Ran `php artisan test`, `composer validate --no-check-publish`, PHP syntax checks, Laravel Pint 1.32.4 from the local Composer cache, `npm run format`, `npm run lint`, `npm run check`, `npm run build` and shell syntax checks. The source, dependencies and production assets passed the English interface scan.
- Ran `bash demo.sh` from a stopped loopback cluster with a new database. The scheduler ran order expiry and the workshop sweep. On the separate disposable review database the worker processed 22 local notices with zero queued or failed jobs left. The local mail preview returned a staff verification message exactly once. No outgoing email transport was used.
- Ran `BUTIK_WRITE_DEMO=yes npm run smoke` on the disposable database, including all nine outfits and a sale through private proof and handover. Ran `npm run test:card` for gallery, wishlist, size guide, loading and selected SKU checks. The long price, sold-out and missing imagery cases used browser fixtures. Stock and publication validation ran against PostgreSQL.
- Ran `npm run test:responsive` at 1440, 768 and 390 pixels. The [180 captures](responsive.json) cover 60 screens, forms and print states with no recorded page exceptions, HTTP errors, horizontal overflow or clipped controls in the measured elements. A separate Firefox check covered six routes at 320, 768 and 1440 pixels using the matching locally cached Playwright 1.65.1 driver.
- Completed the nine-step owner wizard and branch override/reset checks on independent Ethiopian, UK and UAE fixtures. The financial and calendar suites also cover zero- and three-place currencies, daylight-saving gaps and repeated times. Tests use local mail, synthetic contacts and manual payment destinations.
- Ran `npm run test:discovery` across 27 public paths and the desk editor. Inspected the initial server document on four routes with JavaScript disabled and checked the local sitemap and crawler exclusions. [Chromium observations](discovery-browser.txt) include local paint and layout-shift samples. These measurements depend on local machine load.
- Reset only the disposable review database with `php artisan migrate:fresh --seed` and repeated `php artisan db:seed`. The [recovery drill](recovery.txt) exercised full rollback, matching key and file recovery, data comparison and decryption using a separate temporary PostgreSQL cluster. See [database notes](../database.md) for the baseline and [query plans](postgres-plans.txt).

## Visual evidence

See [before](screenshots/before) and [after](screenshots/after) for selected screenshots. The [desktop card](screenshots/after/collection-detail-1440.png) and [phone card](screenshots/after/collection-detail-390.png) use the product cutout and selectable variants. The phone controls retain extra height for touch input. The [tablet review](screenshots/after/tablet.jpg) includes printed originals. The larger browser capture set is stored locally under `storage/app/private/review`, outside the public disk.

The checks cover synthetic scenarios and browser emulation. Physical devices, a complete assistive-technology audit, external email delivery, DNS and certificate ownership, live payments, public analytics, field performance, rankings and external search citations are unverified. See [discovery notes](../discovery.md) for external dependencies.
