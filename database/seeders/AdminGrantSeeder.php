<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AdminGrantSeeder extends Seeder
{
    public function run(): void
    {
        $id = DB::table('roles')->where('protected', true)->where('template', 'Administrator')->value('id');
        DB::table('role_permissions')->insertOrIgnore(DB::table('permissions')->pluck('key')
            ->map(fn ($key) => ['role_id' => $id, 'permission' => $key, 'scope' => 'All branches'])->all());
    }
}
