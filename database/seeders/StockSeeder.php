<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class StockSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ProductSeeder::class, InventorySeeder::class]);
    }
}
