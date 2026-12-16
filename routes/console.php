<?php

use App\Services\Sales;
use App\Services\WorkshopPlan;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Console\Output\OutputInterface;

Schedule::call(fn () => Sales::expire())->name('order-expiry')->everyMinute()->withoutOverlapping(5);
Schedule::command('butik:visit-reminders')->hourly()->withoutOverlapping(15);
Schedule::call(fn () => WorkshopPlan::sweep())->name('workshop-daily-and-holds')->everyFifteenMinutes()->withoutOverlapping(10);

if (app()->environment('local')) {
    Artisan::command('butik:mail {address}', function () {
        $key = 'preview.'.hash('sha256', strtolower(trim($this->argument('address'))));
        $mail = Cache::pull($key);
        if (! $mail) {
            $this->info('No recent local message for this address.');

            return;
        }
        $html = Crypt::decryptString($mail);
        $text = preg_replace('/<a [^>]*href="([^"]+)"[^>]*>([^<]*)<\/a>/', '$2 $1', $html);
        $this->output->writeln(html_entity_decode(strip_tags($text)), OutputInterface::OUTPUT_RAW);
    })->purpose('Read and remove the latest encrypted local mail preview (10-minute expiry)');
}
