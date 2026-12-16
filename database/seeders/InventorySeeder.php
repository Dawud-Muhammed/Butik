<?php

namespace Database\Seeders;

use App\Services\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        if (! Settings::demo()) {
            return;
        }
        DB::transaction(function () {
            $branches = DB::table('branches')->whereIn('code', ['BDR', 'ADD'])->pluck('id');
            $variants = DB::table('variants')->whereRaw("sku ~ '^(SUIT-(BLACK|WHITE|BLUE)-(48|50|52)|SHOE-(BLACK|WHITE|GOLD)-(41|42|43))$'")->get();
            foreach ($variants as $variant) {
                foreach ($branches as $branch) {
                    $qty = $variant->size === '43' ? 2 : 8;
                    $row = ['branch_id' => $branch, 'variant_id' => $variant->id, 'physical' => $qty];
                    if (DB::table('inventory')->insertOrIgnore($row)) {
                        DB::table('stock_movements')->insert($row + ['quantity' => $qty, 'reserved' => 0, 'unavailable' => 0,
                            'type' => 'opening', 'reason' => 'Demo opening balance', 'reference' => 'Demo']);
                    }
                }
            }
        });
    }
}
