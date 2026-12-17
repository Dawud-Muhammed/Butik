<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$console = $app->make(Kernel::class);
$console->bootstrap();

if (! $app->environment('demo') || config('app.debug') || config('mail.default') !== 'array'
    || ! str_ends_with((string) parse_url(getenv('DB_URL'), PHP_URL_HOST), '.neon.tech')) {
    throw new RuntimeException('This initializer requires a dedicated Neon demo.');
}

// A second cold start must not seed users or inventory twice.
DB::transaction(function () use ($console) {
    DB::select('SELECT pg_advisory_xact_lock(378142916)');
    if ($console->call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException('Demo migration failed.');
    }
    DB::statement('CREATE TABLE IF NOT EXISTS demo_install (app text PRIMARY KEY, seeded_at timestamptz NOT NULL DEFAULT now())');
    if (DB::table('demo_install')->where('app', config('app.name'))->exists()) {
        return;
    }
    if (DB::table('users')->exists() || DB::table('demo_install')->exists() || strlen((string) getenv('HOSTED_DEMO_PASSWORD')) < 20) {
        throw new RuntimeException('Demo seeding requires a fresh database and a private password.');
    }
    if ($console->call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]) !== 0) {
        throw new RuntimeException('Demo seeding failed.');
    }
    DB::table('demo_install')->insert(['app' => config('app.name')]);
});
