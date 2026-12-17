<?php

namespace App\Providers;

use App\Mail\GmailTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

final class GmailServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Mail::extend('gmail', fn (array $config) => new GmailTransport($config));
    }
}
