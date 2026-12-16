<?php

namespace Database\Seeders;

use App\Services\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CommerceSeeder extends Seeder
{
    public function run(): void
    {
        if (! Settings::demo()) {
            return;
        }
        foreach (DB::table('branches')->pluck('id') as $branch) {
            if (DB::table('payment_accounts')->where('branch_id', $branch)->exists()) {
                continue;
            }
            $settings = Settings::get($branch);
            DB::table('payment_accounts')->insertOrIgnore([
                'currency' => $settings['currency'], 'precision' => $settings['precision'],
                'branch_id' => $branch, 'method' => 'wallet', 'provider' => 'Telebirr', 'holder' => 'Butik demo account',
                'account' => 'DEMO-ONLY', 'instructions' => 'Demonstration only. Do not send money. Use a sample image and a unique sample reference.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
