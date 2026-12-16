<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** A single request snapshot for both the interactive shop and its search documents. */
final class PublicCatalogue
{
    public static function read(): array
    {
        $attributes = request()->attributes;
        if ($attributes->has(self::class)) {
            return $attributes->get(self::class);
        }

        $locations = DB::table('branches')->where('active', true)->orderBy('id')
            ->get(['id', 'name', 'phone', 'address', 'opens_at', 'closes_at', 'closed_days', 'delivery', 'pickup', 'delivery_fee', 'updated_at']);
        foreach ($locations as $branch) {
            $settings = Settings::get($branch->id);
            $branch->timezone = $settings['timezone'];
            $branch->clock = $settings['clock'];
            $branch->deposit_percent = $settings['deposit_percent'];
            $branch->measurement_minutes = $settings['measurement_minutes'];
            $branch->fitting_minutes = $settings['fitting_minutes'];
            $branch->holidays = $settings['holidays'] ?? [];
        }
        $products = DB::table('products')->where('status', 'published')->orderBy('id')->get();
        $ids = $products->pluck('id');
        $variants = DB::table('variants')->whereIn('product_id', $ids)->where('active', true)->orderBy('id')
            ->get(['id', 'product_id', 'sku', 'size', 'price', 'updated_at']);
        $stock = DB::table('inventory')->whereIn('branch_id', $locations->filter(fn ($b) => $b->pickup || $b->delivery)->pluck('id'))->where('enabled', true)
            ->whereIn('variant_id', $variants->pluck('id'))->selectRaw('variant_id, branch_id, physical - reserved - unavailable AS qty')
            ->get()->groupBy('variant_id');
        foreach ($variants as $v) {
            $v->stock = $stock->get($v->id, collect())->pluck('qty', 'branch_id');
        }
        $variants = $variants->groupBy('product_id');
        $gallery = DB::table('product_media')->whereIn('product_id', $ids)->orderBy('position')->get()->groupBy('product_id');
        foreach ($products as $p) {
            $p->variants = $variants->get($p->id, collect())->values();
            $p->gallery = $gallery->get($p->id, collect())->values();
            $p->attributes = json_decode($p->attributes, true);
        }
        $data = compact('locations', 'products');
        $attributes->set(self::class, $data);

        return $data;
    }
}
