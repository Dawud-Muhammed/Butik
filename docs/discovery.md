# Storefront search and discovery

## Local review

The shop uses Laravel and Blade to render the first public document. Inertia mounts the interactive storefront in its place. Both use the same request-scoped public catalogue, branch data and published settings. No additional rendering process or search account is required.

- Visit `/guides` to find services, policies and branch pages. `/guides/compare` shows the current catalogue.
- Open **SEO & discovery** at `/desk/discovery`. Select a published page to adjust search and social text. Select a guide or branch for additional copy and questions. Reset metadata to inherit generated values. Save a draft, review its changes and publish. Edit photographs and alternative text in **Catalogue**.
- Use **Health** for local diagnostics. The sitemap tab previews eligible pages. Local, demo, staging and incomplete installations return an empty public sitemap and block crawlers, including when the indexing preference is enabled.
- Change a published listing’s slug in **Catalogue** to create a permanent redirect. Each old URL resolves directly to the current slug. An archived listing returns HTTP 404 until an editor publishes an appropriate replacement in the storewide search settings.

The permissions are `seo.manage` for drafting and history, `seo.publish` for publication and `analytics.manage` for verification, profiles and referral reporting. Referral counting is optional. It stores daily counts by recognized source only. External analytics and merchant IDs are configuration records. They do not load scripts, submit a catalogue or fetch rankings or citations.

## Independent public installations

The preferred HTTPS origin belongs in **Business settings → Discovery**. After ownership, DNS and certificate verification outside the application, an operator can set `BUTIK_VERIFIED_ORIGIN` to that same HTTPS origin. This is an operator attestation. The app does not perform external checks. Public indexing also requires an activated, non-demo production installation and explicit publication of the indexing preference. Googlebot, Bingbot, OAI-SearchBot and GPTBot have separate controls. Serving the site through a web server requires routing `/robots.txt`, `/sitemap.xml` and `/mark.svg` to Laravel.

## Verification

Run `node tests/browser/discovery.mjs` against a running local demo with `BUTIK_PORT` and `CHROME_BIN` set for your machine. Set `BUTIK_SCREENSHOTS` to a private folder for desktop, tablet, phone and JavaScript-disabled captures. Set `BUTIK_WRITE_DEMO=yes` only on an isolated disposable installation to test publication of a sizing guide revision. Browser output includes local layout shift and paint measurements. Field performance, ownership verification and search engine processing require a public installation.
