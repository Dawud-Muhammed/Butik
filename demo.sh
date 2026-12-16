#!/usr/bin/env bash
# First-run Linux demo. Uses a private, loopback-only PostgreSQL cluster.
set -Eeuo pipefail
cd -- "$(dirname -- "$0")"
die(){ printf '%s\n' "$*" >&2; exit 1; }
if [[ "$EUID" == 0 ]]; then die 'Run as your normal Linux user. PostgreSQL will not start under root.'; fi
for binary in php composer node npm setsid; do command -v "$binary" >/dev/null || die "Install $binary first."; done
if [[ -x .butik-demo/pgsql/usr/bin/pg_ctl ]]; then
    export PATH="$PWD/.butik-demo/pgsql/usr/bin:$PATH"
fi
if ! command -v initdb >/dev/null; then
    if command -v pg_config >/dev/null; then export PATH="$(pg_config --bindir):$PATH"; fi
fi
for binary in initdb pg_ctl createdb psql; do
    command -v "$binary" >/dev/null || die 'Install PostgreSQL server tools first. On Omarchy, install the postgresql package.'
done
state="$PWD/.butik-demo"
data="$state/data"
if [[ -e .env ]] && ! grep -qx 'BUTIK_ISOLATED_DEMO=1' .env; then
    die 'An existing configuration was found. Use bash start.sh for that database, or unzip a fresh copy for this isolated demo.'
fi
mkdir -p "$state"
chmod 700 "$state"
if [[ ! -s "$state/password" ]]; then
    [[ ! -e "$data/PG_VERSION" ]] || die 'Database password file missing. Restore it from your local backup.'
    (umask 077; php -r 'echo bin2hex(random_bytes(24)),PHP_EOL;' > "$state/password")
fi
if [[ ! -s "$data/PG_VERSION" ]]; then
    initdb -D "$data" -U butik --pwfile="$state/password" --auth-host=scram-sha-256 --auth-local=scram-sha-256 --encoding=UTF8 --locale=C --no-instructions
    cat >> "$data/postgresql.conf" <<'CONF'
listen_addresses = '127.0.0.1'
port = 55439
unix_socket_directories = ''
jit = off
CONF
fi
export DB_HOST=127.0.0.1 DB_PORT=55439 DB_USERNAME=butik DB_DATABASE=butik_studio DB_PASSWORD="$(cat "$state/password")"
export PGHOST=$DB_HOST PGPORT=$DB_PORT PGUSER=$DB_USERNAME PGPASSWORD=$DB_PASSWORD
unset DB_URL PGSERVICE
pg_ctl -D "$data" -l "$state/postgresql.log" -w start || die 'The local demo database could not start. Check .butik-demo/postgresql.log and port 55439.'
child=''
cleanup(){
    trap - EXIT INT TERM HUP
    if [[ -n "$child" ]]; then kill -TERM "$child" 2>/dev/null || true; wait "$child" || true; fi
    pg_ctl -D "$data" -m fast -w stop
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM HUP
for database in "$DB_DATABASE" butik_test; do
    if ! psql -X -d postgres -Atc "select 1 from pg_database where datname='$database'" | grep -qx 1; then createdb "$database"; fi
done
export BUTIK_ISOLATED_DEMO=1 BUTIK_DEMO=true BUTIK_DEMO_SKIP_OTP="${BUTIK_DEMO_SKIP_OTP:-true}"
export APP_DEBUG=false MAIL_MAILER=array BUTIK_PORT="${BUTIK_PORT:-8001}"
export APP_URL="http://127.0.0.1:$BUTIK_PORT"
bash start.sh &
child=$!
wait "$child"
