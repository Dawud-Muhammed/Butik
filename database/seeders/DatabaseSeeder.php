<?php

namespace Database\Seeders;

use App\Services\Settings;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(IdentitySeeder::class);
        if (Settings::demo()) {
            $this->call([StockSeeder::class, CommerceSeeder::class, TailoringSeeder::class, DemoVisitSeeder::class, DemoJobsSeeder::class]);
        }
    }
}
