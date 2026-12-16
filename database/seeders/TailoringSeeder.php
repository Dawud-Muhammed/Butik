<?php

namespace Database\Seeders;

use App\Services\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TailoringSeeder extends Seeder
{
    public function run(): void
    {
        if (! Settings::demo()) {
            return;
        }
        $owner = DB::table('users')->where('kind', 'owner')->value('id');
        if (! $owner) {
            return;
        }
        foreach (DB::table('branches')->get() as $branch) {
            foreach (['NAV-001' => 'Midnight navy wool', 'IVR-002' => 'Ivory tropical wool', 'BLK-003' => 'Black worsted twill', 'BTN-001' => 'Horn buttons'] as $code => $description) {
                if (DB::table('cloth_rolls')->where('branch_id', $branch->id)->where('code', $code)->exists()) {
                    continue;
                }
                $fabric = ! str_starts_with($code, 'BTN');
                $amount = ($fabric ? 12 : 60) * 1000;
                $id = DB::table('cloth_rolls')->insertGetId(['branch_id' => $branch->id, 'code' => $code, 'description' => $description, 'supplier' => 'Demo supplier', 'lot' => 'SAMPLE-01', 'unit' => $fabric ? 'm' : 'pc', 'width' => $fabric ? 150 : null, 'condition' => 'Inspected', 'location' => 'Shelf A', 'on_hand' => $amount, 'received_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('cloth_movements')->insert(['roll_id' => $id, 'user_id' => $owner, 'quantity' => $amount, 'action' => 'received', 'created_at' => now()]);
            }
        }
    }
}
