<?php

namespace Database\Seeders;

use App\Services\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        if (Settings::demo()) {
            foreach ([['BDR', 'Bahir Dar', 'Lake Tana Road, Bahir Dar', 20000, '18:00'], ['ADD', 'Addis Ababa', 'Bole Road, Addis Ababa', 15000, '17:00']] as $ix => [$code,$name,$address,$fee,$until]) {
                DB::table('branches')->insertOrIgnore([
                    'name' => $name, 'code' => $code, 'address' => $address, 'phone' => '+25190000000'.$ix, 'pickup' => true,
                    'delivery' => true, 'delivery_fee' => $fee, 'closes_at' => $until, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        } elseif (! DB::table('branches')->exists()) {
            DB::table('branches')->insert([
                'name' => 'Main branch', 'code' => 'MAIN', 'address' => 'Set address', 'phone' => 'Set phone',
                'pickup' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
