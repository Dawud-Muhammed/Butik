<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** One request-local view of published products for React and the crawlable document. */
final class PublicCatalogue
{
    public static function read(): array
    {
        $request = request();
        $attributes = $request->attributes;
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

        $published = DB::table('products')->where('status', 'published');
        $extra = [];
        if ($request->is('collection', 'collection/*')) {
            [$products, $extra['pagination']] = CollectionPage::read($request, $published);
        } else {
            if ($request->is('bag')) {
                // The browser owns the lines. Never derive a bag from a catalogue page or trust
                // supplied IDs for pricing, eligibility or authorization.
                $manifest = $request->header('X-Butik-Bag', '');
                $ids = preg_match('/^\d{1,16}(,\d{1,16}){0,199}$/D', $manifest) ? array_map('intval', explode(',', $manifest)) : [];
                $extra['bagIds'] = $ids;
                $published->where('category', '!=', 'tailoring')->whereIn('id',
                    DB::table('variants')->whereIn('id', $ids)->where('active', true)->select('product_id'));
            } elseif ($request->is('wishlist')) {
                $published->whereIn('id', $request->user()
                    ? DB::table('saved_products')->where('user_id', $request->user()->id)->select('product_id')
                    : session('wishlist', []));
            } elseif ($request->is('/')) {
                $shop = Settings::get();
                $featured = (clone $published)->where('category', '!=', 'tailoring')
                    ->when($shop['featured_collection'], fn ($q, $name) => $q->where('collection', $name))
                    ->orderBy('id')->limit(6)->select('id');
                $published->where(fn ($q) => $q->whereNotNull('showroom')->orWhereIn('id', $featured));
            } elseif ($request->is('visit')) {
                $published->where('category', 'tailoring')->limit(6);
            } elseif ($request->is('piece/*')) {
                $slug = $request->route('slug');
                $item = (clone $published)->where('slug', $slug)->first(['category', 'id']);
                if ($item) {
                    $colors = (clone $published)->where('category', $item->category)->where('id', '!=', $item->id)
                        ->orderByRaw('showroom IS NULL')->orderBy('id')->limit(6)->select('id');
                    $related = (clone $published)->whereNotIn('category', [$item->category, 'tailoring'])->orderBy('id')->limit(3)->select('id');
                    $published->where(fn ($q) => $q->where('id', $item->id)->orWhereIn('id', $colors)->orWhereIn('id', $related));
                } else {
                    // Unknown or retired links may redirect to any other published piece.
                    $published->select('id', 'name', 'slug', 'category', 'image', 'description', 'updated_at');
                }
            } elseif ($request->is('guides', 'guides/*', 'services/*', 'branches/*', 'policies/*') && ! $request->is('guides/compare')) {
                $published->limit(0);
            }
            $products = $published->orderBy('id')->get();
        }
        $ids = $products->pluck('id');
        $details = $ids->isNotEmpty() && ! ($request->is('piece/*') && empty($item));
        $variants = $details ? DB::table('variants')->whereIn('product_id', $ids)->where('active', true)->orderBy('id')
            ->get(['id', 'product_id', 'sku', 'size', 'price', 'updated_at']) : collect();
        $stock = $variants->isEmpty() ? collect() : DB::table('inventory')->whereIn('branch_id', $locations->filter(fn ($b) => $b->pickup || $b->delivery)->pluck('id'))->where('enabled', true)
            ->whereIn('variant_id', $variants->pluck('id'))->selectRaw('variant_id, branch_id, physical - reserved - unavailable AS qty')
            ->get()->groupBy('variant_id');
        foreach ($variants as $v) {
            $v->stock = $stock->get($v->id, collect())->pluck('qty', 'branch_id');
        }
        $variants = $variants->groupBy('product_id');
        $gallery = ! $details || $request->is('bag') ? collect()
            : DB::table('product_media')->whereIn('product_id', $ids)->orderBy('position')->get(['product_id', 'url', 'alt'])->groupBy('product_id');
        foreach ($products as $p) {
            $p->variants = $variants->get($p->id, collect())->values();
            $p->gallery = $gallery->get($p->id, collect())->values();
            $p->attributes = json_decode($p->attributes ?? '{}', true);
        }
        $data = compact('locations', 'products') + $extra;
        $attributes->set(self::class, $data);

        return $data;
    }
}
