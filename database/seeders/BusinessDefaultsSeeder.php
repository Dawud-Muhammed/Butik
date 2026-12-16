<?php

namespace Database\Seeders;

use App\Services\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BusinessDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('installations')->exists()) {
            return;
        }

        DB::table('installations')->insert([
            'id' => 1, 'installation_id' => Str::uuid(), 'demo' => Settings::demo(),
            'owner_id' => DB::table('users')->where('kind', 'owner')->orderBy('id')->value('id'),
            'first_branch_id' => DB::table('branches')->orderBy('id')->value('id'),
            'step' => Settings::demo() ? 9 : 1,
            'activated_at' => Settings::demo() ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
