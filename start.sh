#!/usr/bin/env bash
# Butik local preview. Supply DB_* on first run or edit .env afterwards.
set -Eeuo pipefail
cd -- "$(dirname -- "$0")"
die() { printf 'Butik — %s\n' "$*" >&2; exit 1; }
for binary in php composer node npm setsid; do
    command -v "$binary" >/dev/null || die "Install $binary and try again."
done
php -r '
if (PHP_VERSION_ID < 80400) { fwrite(STDERR,"PHP 8.4 or newer is required.\n"); exit(1); }
foreach (["pdo_pgsql","mbstring","openssl","dom","fileinfo","curl","gd","pcntl"] as $ext)
    if (!extension_loaded($ext)) { fwrite(STDERR, "Enable the PHP $ext extension.\n"); exit(1); }
'
node -e 'const [a,b]=process.versions.node.split(".").map(Number);if(!((a===20&&b>=19)||(a===22&&b>=12)||a>22))process.exit(1)' || die 'Use Node 20.19+ or 22.12+.'
port=$(printf '%s' "${BUTIK_PORT:-8001}")
[[ "$port" =~ ^[1-9][0-9]{0,4}$ ]] && ((port<=65535)) || die 'Use a port from 1 to 65535.'
export APP_URL="http://127.0.0.1:$port"
[[ ! -e public/hot ]] || die 'Stop the Vite dev server and clear its stale public/hot file first.'
[[ ! -e bootstrap/cache/config.php ]] || die 'This launcher uses uncached local configuration. Clear your configuration cache first.'
[[ "${APP_ENV:-local}" == local ]] || die 'Only APP_ENV=local is supported.'
mkdir -p bootstrap/cache storage/{app/{public,private},logs,framework/{cache/data,sessions,views}}

export PHP_INI_SCAN_DIR="${PHP_INI_SCAN_DIR:-}:$PWD/local-php"
if [[ ! -e .env ]]; then
    (
        umask 077
        php <<'PHP'
<?php
$text = file_get_contents('.env.example');
foreach (['DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD','MAIL_MAILER','BUTIK_DEMO','BUTIK_DEMO_SKIP_OTP'] as $key) {
    $value = getenv($key);
    if ($value === false) {
        if ($key !== 'MAIL_MAILER') continue;
        $value = 'array';
    }
    if (strpbrk($value,"\r\n")!==false) throw new RuntimeException("Invalid $key");
    $value = str_replace(['\\','"', '$'], ['\\\\','\\"','\\$'], $value);
    $text = preg_replace_callback("/^$key=.*$/m",fn()=>$key.'="'.$value.'"',$text);
}
$text = preg_replace('/^APP_URL=.*$/m','APP_URL=http://127.0.0.1:'.(getenv('BUTIK_PORT') ?: '8001'),$text);
if (getenv('BUTIK_ISOLATED_DEMO')==='1') $text.=PHP_EOL.'BUTIK_ISOLATED_DEMO=1'.PHP_EOL;
$fp = fopen('.env','xb');
if (!$fp || fwrite($fp,$text)!==strlen($text)) throw new RuntimeException('Cannot create .env.');
PHP
    )
    echo 'Created .env for local development. Edit it to change your database or mail settings.'
fi
if [[ ! -f vendor/autoload.php || composer.lock -nt vendor/autoload.php || composer.json -nt vendor/autoload.php ]]; then
    composer install --no-interaction --prefer-dist --no-progress
fi
if [[ ! -x node_modules/.bin/vite || package-lock.json -nt node_modules/.package-lock.json || package.json -nt node_modules/.package-lock.json ]]; then
    npm ci --prefer-offline --no-audit --no-fund
fi

# Check configuration and database identity before running any migration.
state=$(php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function stopPreview($message){fwrite(fopen('php://stderr','w'),$message.PHP_EOL);exit(1);}
if (!$app->environment('local')) stopPreview('This launcher is for local development only.');
if (config('database.default')!=='pgsql') stopPreview('Use a PostgreSQL database for this preview.');
$conn = Illuminate\Support\Facades\DB::connection();
$host = $conn->getConfig('host');
if (!is_string($host) || (!in_array($host,['localhost','127.0.0.1','::1']) && !str_starts_with($host,'/'))) {
    stopPreview('Use a dedicated local PostgreSQL database for demo data.');
}
try {
    $schema = $conn->getSchemaBuilder();
    $tables = $schema->getTableListing('public',false);
    $empty = empty($tables);
    if (!$empty && (!in_array('migrations',$tables) || !$conn->table('migrations')->where('migration','2026_01_01_000009_create_branches_table')->exists())) {
        stopPreview('This database already contains other tables. Use an empty database or the new Butik baseline. Earlier schemas are preserved separately.');
    }
    $seed = $empty || !$conn->table('users')->exists();
    echo (config('app.key')?'key':'new').($seed?' seed':'');
} catch (Throwable $e) {
    stopPreview('Check the local PostgreSQL service, database and DB_* values in .env. The database must exist and the user must be able to create tables.');
}
PHP
)
if [[ "$state" == new* ]]; then php artisan key:generate --no-interaction; fi
php artisan migrate --no-interaction
if [[ "$state" == *seed ]]; then php artisan db:seed --no-interaction; fi
if [[ ! -e public/storage && ! -L public/storage ]]; then php artisan storage:link; fi
npm run build

children=()
stop_processes() {
    trap - EXIT INT TERM HUP
    for pid in "${children[@]}"; do kill -TERM -- "-$pid" 2>/dev/null || true; done
    wait || true
}
trap stop_processes EXIT
trap 'exit 130' INT
trap 'exit 143' TERM HUP
setsid php artisan queue:work --sleep=1 --tries=3 --timeout=60 &
children+=("$!")
setsid php artisan schedule:work &
children+=("$!")
setsid php artisan serve --host=127.0.0.1 --port="$port" --tries=1 --no-reload &
children+=("$!")
printf '\nButik · http://127.0.0.1:%s · Press Ctrl+C to stop.\n\n' "$port"
wait -n
die 'A service stopped. Check the messages above.'
