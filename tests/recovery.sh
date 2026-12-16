#!/usr/bin/env bash
# A disposable, socket-only cluster. Never connect to an existing application database.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
if ! command -v initdb >/dev/null; then
    export PATH="$PWD/.butik-demo/pgsql/usr/bin:$PATH"
fi
for tool in initdb pg_ctl pg_dump pg_restore createdb php; do
    command -v "$tool" >/dev/null || { echo "Missing $tool" >&2; exit 1; }
done
scratch=$(mktemp -d /tmp/butik-restore.XXXXXXXX)
cleanup() {
    if [[ -f "$scratch/data/postmaster.pid" ]]; then
        pg_ctl -D "$scratch/data" -m fast -w stop >/dev/null || return 1
    fi
    rm -rf -- "$scratch"
}
trap cleanup EXIT
trap 'exit 1' INT TERM

# Leave the local .env, cached settings, libpq service definitions and shell overrides behind.
isolated() {
    env -i PATH="$PATH" PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:$PWD/local-php" HOME="$scratch" TMPDIR="$scratch" LC_ALL=C \
        PGHOST="$scratch" PGPORT=55442 PGUSER=butik \
        APP_CONFIG_CACHE="$scratch/config.php" APP_ENV=testing BUTIK_DEMO=true \
        DB_HOST="$scratch" DB_PORT=55442 DB_USERNAME=butik DB_CONNECTION=pgsql \
        FILESYSTEM_DISK=local SESSION_DRIVER=array CACHE_STORE=array MAIL_MAILER=array \
        QUEUE_CONNECTION=database LOG_CHANNEL=stderr "$@"
}
isolated initdb -D "$scratch/data" -U butik --encoding=UTF8 --locale=C \
    --auth-local=trust --auth-host=reject --no-instructions >/dev/null
cat >> "$scratch/data/postgresql.conf" <<EOF
listen_addresses = ''
unix_socket_directories = '$scratch'
port = 55442
jit = off
EOF
isolated pg_ctl -D "$scratch/data" -l "$scratch/server.log" -w start >/dev/null
source_db=butik_test_restore_source
target_db=butik_test_restore_target
isolated createdb "$source_db"
isolated createdb "$target_db"
mkdir "$scratch"/{source,backup,target}
isolated php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$scratch/source/key"
fixture() {
    isolated DB_DATABASE="butik_test_restore_$1" php tests/Support/recovery.php "$1" "$2"
}
fixture source seed
isolated pg_dump --format=custom --no-owner --no-acl --file="$scratch/backup/db.dump" "$source_db"
cp -R "$scratch/source/"{key,app} "$scratch/backup/"
fixture source reset
fixture target empty
isolated pg_restore --exit-on-error --single-transaction --no-owner --no-acl \
    --dbname="$target_db" "$scratch/backup/db.dump"
cp -R "$scratch/backup/"{key,app} "$scratch/target/"
fixture target verify
cmp "$scratch/source/manifest" "$scratch/target/manifest"
diff -qr "$scratch/source/app" "$scratch/target/app"
echo "Recovery passed. All public table contents and stored files match."
