<?php

namespace App\Providers;

use App\Storage\DemoDisk;
use App\Storage\PostgresFiles;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;

final class DemoStorageProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! $this->app->environment('demo')) {
            return;
        }

        // Replace both disks before Laravel registers its local file routes.
        foreach (['local', 'public'] as $disk) {
            config(["filesystems.disks.$disk" => ['driver' => 'demo-pg', 'disk' => $disk]]);
        }

        Storage::extend('demo-pg', static function ($app, array $config) {
            $adapter = new PostgresFiles($config['disk']);

            return new DemoDisk(new Filesystem($adapter, ['allow_relative_path_traversal' => false]), $adapter, $config);
        });
    }

    public function boot(): void
    {
        if (! $this->app->environment('demo') || $this->app->routesAreCached()) {
            return;
        }

        // Run due work at most once per minute while visitors are active.
        if (! $this->app->runningInConsole()) {
            $this->app->terminating(static function () {
                if (\Illuminate\Support\Facades\Cache::add('demo-scheduled-'.now()->format('YmdHi'), true, 120)) {
                    \Illuminate\Support\Facades\Artisan::call('schedule:run');
                }
            });
        }

        Route::get('/storage/{path}', static function (string $path) {
            abort_unless(app()->environment('demo'), 404);
            $disk = Storage::disk('public');
            abort_unless($disk->fileExists($path), 404);
            $mime = $disk->mimeType($path);
            abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

            return $disk->response($path, null, [
                'Content-Type' => $mime,
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=300',
            ]);
        })->where('path', '(?:brand|catalog|looks|qr)/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)');
    }
}
