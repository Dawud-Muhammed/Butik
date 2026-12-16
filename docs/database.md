# PostgreSQL and recovery

## Baseline

This is a replacement baseline for new installations and disposable Butik databases. Preserve pre-refactor databases with their matching code, files and key. The new baseline does not migrate a live legacy installation in place.

Each ordinary application or framework table has a timestamped migration. Laravel manages its own migration ledger. Three focused migrations link cyclic job references, protect history, and retain an active owner. Their reverse operations remove constraints and triggers before their dependencies. A rollback drops table data. Backups are the recovery mechanism for deleted data.

Primary keys use PostgreSQL’s stable `<table>_pkey` names. Foreign keys restrict removal of referenced records. The composite keys on orders and workshop versions let PostgreSQL reject a payment from the wrong branch or a quote or measurement from another wearer’s job. The unique lower-case email index enforces identity independent of case. The ordinary email key supports exact sign-in and account lookups. Partial indexes cover open shifts, pending transfers, active invitations, active fitting slots and expiry sweeps. SQL timestamps represent UTC instants. Promises and events use calendar dates.

## Local verification

Only run tests with a disposable local PostgreSQL test database. The default PHPUnit target is `butik_test`. Before refreshing, the suite checks uncached testing configuration, local host, database, role, schema, port and known table names. Keep the development database separate. The concurrency test creates independent PHP processes with local HTTP kernels. It waits for every connection to block on the same PostgreSQL lock before releasing it. The test verifies a single reservation or counter handover for the last unit, and a single appointment when just one qualified employee is available.

The [query plans](review/postgres-plans.txt) were collected on PostgreSQL 18.7 after adding 10,000 synthetic rows each to orders, payments, visits and audit entries inside a transaction. After `ANALYZE`, branch and date filters used the indexes for completed sales, verified payments, appointments and audit chronology. The expiry and scheduling probes used the partial indexes for accepted unpaid orders and active staff slots. The transaction was rolled back. These measurements verify index selection on the fixture and do not predict production latency.

## Back up and restore as a set

1. Stop writes, queue processing and scheduling for the snapshot. Check the effective host, port, database, user and schema first. With PostgreSQL client variables set to that installation, use `pg_dump --format=custom --no-owner --no-acl --file=database.dump`. Preserve the matching source release, locked dependencies, all of `storage/app` including private proofs, drafts and public media, and the original `APP_KEY` and any previous encryption keys. Retain deployment configuration in protected secret storage. Keep the dump and files encrypted, restrict access, and record checksums and snapshot time. Never commit a backup or a key.
2. Restore to an isolated, empty local database with a separate storage directory. Block outbound traffic and leave workers, schedulers and external services stopped. Configure `MAIL_MAILER=array`, a local cache and an isolated queue before booting. Check for cached configuration, `DB_URL` and shell overrides. Verify the effective connection again. Use `pg_restore --single-transaction --exit-on-error --no-owner --no-acl --dbname="$PGDATABASE" database.dump`. Restore the files and matching key material, check file permissions and recreate the public media link. Never link private files.
3. Verify migration history, foreign keys, triggers, inventory holds, order and payment sums. Decrypt representative measurements and payment proofs through authorized local code without printing their contents. Compare file checksums. Review pending notices and jobs, sessions and credentials before allowing any service to run. Keep recovery tests offline and dispose of temporary secrets, copies and fixtures afterward.

## Run the synthetic recovery drill

Run `bash tests/recovery.sh` from the project root as a regular user with Composer development dependencies installed. The script needs PHP with PDO PostgreSQL, PostgreSQL server and client tools of compatible versions, and a writable `/tmp`. It also recognizes the local launcher's PostgreSQL binaries. It creates its own temporary cluster with a private Unix socket and no TCP listener. It ignores the application environment file and uses a throwaway key, temporary storage, in-memory mail and a database queue with no workers. It stops this cluster and removes its temporary files on exit.

The drill runs all migrations, seeds the demo twice and records a synthetic overpayment and return through the settlement service. It backs up the database, files and key, rolls back the source migrations and restores to a second empty database. It compares every public table's contents and the stored files, decrypts measurements and payment evidence, and checks that issued documents and reconciliation history reject edits.

On PostgreSQL 18.7 the restored database retained 60 public tables including the migration ledger, 123 validated foreign keys and 15 enabled application triggers. The fixture contained nine looks, two orders, four payments including the synthetic transfer and two private proof files.
