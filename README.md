# Butik

An English-language menswear storefront and tailoring ledger on Laravel, PostgreSQL, React and Inertia. Each shop has its own installation, database, files, key and domain.

## Local demo

Run as a regular Linux user from this folder.

```bash
bash demo.sh
```

Open the [shop](http://127.0.0.1:8001) or [staff desk](http://127.0.0.1:8001/staff/login). Use **customer@butik.test** and **owner@butik.test** in separate browser profiles. Both use **ButikDemo!26**. The sample branches, people and payment accounts are fictional. Use a synthetic image for payment proof. Never send money.

The launcher starts a private PostgreSQL cluster on loopback port 55439, installs missing dependencies, builds the client, and runs the web server, queue worker and scheduler. Stop with Ctrl+C and run the same command to resume. Set `BUTIK_PORT` for another local web port. This baseline uses `butik_studio` and leaves the earlier `butik` database intact. Keep `.env` and `.butik-demo` private.

Use PHP 8.4+ with PDO PostgreSQL, mbstring, OpenSSL, DOM, fileinfo, cURL, GD and pcntl, Composer 2, Node 22.12+ with npm, PostgreSQL server tools and util-linux. Dependency installation can require internet access. The launcher recognizes the local PostgreSQL tools already in `.butik-demo/pgsql/usr/bin`.

## Clean shop

In a separate working copy with private storage and an empty local PostgreSQL database, copy `.env.example` to `.env`. Set the database values, `BUTIK_DEMO=false`, `BUTIK_OWNER_NAME`, `BUTIK_OWNER_EMAIL` and a unique temporary `BUTIK_OWNER_PASSWORD` of 12–72 characters. Run `bash start.sh`. It creates a unique application key and bootstraps the owner once. Remove the bootstrap password after seeding. Sign in through Staff and complete the nine setup steps. Unfinished stores stay private. To change published values later, use **Business settings** and **SEO & discovery**.

The local array mailer keeps the latest message encrypted for ten minutes. Read it once with `php artisan butik:mail owner@example.test` using your actual local test address. Demo sign-in skips staff email codes by default. Run `BUTIK_DEMO_SKIP_OTP=false bash demo.sh` to exercise verification. Both launchers are local only.

Review [discovery and external verification](docs/discovery.md) and [database and recovery](docs/database.md). Back up the database, all media and private files, and the matching encryption key together. The replacement baseline is for a fresh installation. Existing records from the earlier schema need a separate data migration.

## Local checks

With the demo running, use a second terminal. PHPUnit refreshes the dedicated disposable `butik_test` database. The browser checks expect a seeded demo and Chromium. Set `CHROME_BIN` if needed.

```bash
php artisan test
npm run lint
npm run build
npm run smoke
npm run test:card
npm run test:responsive
npm run test:discovery
bash tests/recovery.sh
```

`npm run lint` runs Prettier checks and `npm run check` for TypeScript. Use `npm run format` to apply formatting. Card and responsive checks change the demo wishlist and store screenshots in `storage/app/private/review`. On a disposable demo, `BUTIK_WRITE_DEMO=yes npm run smoke` completes a real local order and consumes sample stock. The same flag with `npm run test:discovery` publishes a local test revision. See [review notes](docs/review/checklist.md).

## Email on Vercel

Set `GOOGLE_MAILER_CLIENT_ID`, `GOOGLE_MAILER_CLIENT_SECRET`, `GOOGLE_MAILER_REFRESH_TOKEN` and `MAIL_FROM_ADDRESS` as sensitive production variables. Use a Gmail account with the Gmail API enabled and a refresh token authorized for `gmail.send`. The sender address must match that account. Keep these credentials out of the repository and client bundle.

The hosted demo uses in-memory mail during setup and Gmail for application requests. Reserved example domains such as `.test` cannot receive messages. Owners can open settings and select **Send test email** to check the configured sender’s inbox. Staff sign in directly at `/staff/login`.
