<?php

namespace Tests\Support;

use Illuminate\Foundation\Application;
use RuntimeException;

final class LocalDatabase
{
    /** Called before RefreshDatabase, DatabaseMigrations and competing HTTP workers. */
    public static function verify(Application $app): void
    {
        if (! $app->environment('testing') || $app->configurationIsCached() || config('database.default') !== 'pgsql') {
            throw new RuntimeException('Use uncached testing configuration and a disposable local Butik PostgreSQL database.');
        }
        $db = $app['db']->connection();
        $name = $db->getDatabaseName();
        $host = $db->getConfig('host');
        if (! preg_match('/^butik_(?:test(?:_[a-z0-9_]+)?|[a-z0-9]+_work)$/D', $name)
            || ! is_string($host) || (! in_array($host, ['localhost', '127.0.0.1', '::1'], true) && ! str_starts_with($host, '/'))) {
            throw new RuntimeException('Refusing to refresh a non-local or non-test database.');
        }

        $target = $db->selectOne("SELECT current_database() AS name, current_schema AS schema_name,
            current_user AS role, host(inet_server_addr()) AS host, inet_server_port() AS port,
            to_jsonb(ARRAY(SELECT tablename FROM pg_tables WHERE schemaname='public')) AS tables");
        if ($target->name !== $name || $target->schema_name !== 'public' || $target->role !== $db->getConfig('username')
            || ! in_array($target->host, [null, '127.0.0.1', '::1'], true)
            || ($target->port && (int) $target->port !== (int) $db->getConfig('port'))) {
            throw new RuntimeException('The active PostgreSQL connection does not match the local test configuration.');
        }

        $tables = json_decode($target->tables, true, flags: JSON_THROW_ON_ERROR);
        $expected = ['migrations'];
        foreach (glob(database_path('migrations/*_create_*_table.php')) as $path) {
            if (preg_match('/_create_(.+)_table\.php$/D', basename($path), $m)) {
                $expected[] = $m[1];
            }
        }
        if (array_diff($tables, $expected) || ($tables && ! in_array('migrations', $tables, true))) {
            throw new RuntimeException('Unrecognized tables in test database. Provide an empty, dedicated database.');
        }
    }
}
