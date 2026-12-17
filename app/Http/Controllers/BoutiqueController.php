<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalogue;
use App\Services\Sales;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class BoutiqueController extends Controller
{
    public function store(Request $r, ?string $slug = null)
    {
        $catalogue = PublicCatalogue::read();
        if ($slug !== null) {
            abort_unless($catalogue['products']->contains('slug', $slug), 404);
        }
        $view = $slug ? 'piece' : ($r->is('/') ? 'home' : ($r->is('collection/*') ? 'collection' : $r->path()));

        // Keep the complete metadata on the server for structured facts only.
        $catalogue['products'] = $catalogue['products']->map(function ($product) use ($view, $slug) {
            $item = Arr::except((array) $product, ['created_at', 'updated_at', 'display_price', 'status']);
            $item['variants'] = $product->variants->map(fn ($v) => Arr::only((array) $v, ['id', 'sku', 'price', 'stock', 'size']));
            $item['gallery'] = $product->gallery->map(fn ($m) => Arr::only((array) $m, ['url', 'alt']));
            if ($product->slug !== $slug) {
                $item['attributes'] = Arr::only($item['attributes'], ['Default size']);
                unset($item['included'], $item['care']);
                if ($view !== 'collection') {
                    unset($item['description'], $item['brand']);
                }
            }

            return $item;
        });

        return Inertia::render('Store', $catalogue + [
            'looks' => $view === 'home' ? DB::table('showroom_looks')->where('enabled', true)->get(['suit', 'shoe', 'image']) : [],
            'slug' => $slug, 'view' => $view, 'category' => (string) $r->string('category'), 'query' => (string) $r->string('q'),
            'saved' => $r->user() ? DB::table('saved_products')->where('user_id', $r->user()->id)->pluck('product_id') : session('wishlist', []),
        ]);
    }

    public function save(Request $request, int $product)
    {
        $data = $request->validate(['saved' => 'required|boolean']);
        abort_unless(DB::table('products')->where('status', 'published')->where('id', $product)->exists(), 404);
        if ($request->user()) {
            $key = ['user_id' => $request->user()->id, 'product_id' => $product];
            $query = DB::table('saved_products');
            $data['saved'] ? $query->insertOrIgnore($key) : $query->where($key)->delete();
        } else {
            $ids = collect(session('wishlist', []))->reject(fn ($id) => $id === $product);
            if ($data['saved']) {
                $ids->push($product);
            }
            session(['wishlist' => $ids->values()->all()]);
        }

        return response()->json($data);
    }

    public function check(Request $request)
    {
        if ($request->has('items')) {
            $data = $request->validate([
                'branch' => 'required|integer|min:0', 'items' => 'required|array|list|size:2',
                'items.*.id' => 'required|integer|min:1|distinct', 'items.*.price' => 'required|integer|min:1',
                'items.*.qty' => 'required|integer|between:1,99',
            ]);

            // One snapshot for both variants. Never combine positive stock from different branches.
            // This is an availability check only. Actual reservation stays inside checkout.
            $match = DB::table('inventory as i')
                ->join('variants as v', 'v.id', '=', 'i.variant_id')
                ->join('products as p', 'p.id', '=', 'v.product_id')
                ->join('branches as b', 'b.id', '=', 'i.branch_id')
                ->where('p.status', 'published')->whereIn('p.category', ['suit', 'shoe'])
                ->where('v.active', true)->where('i.enabled', true)->where('b.active', true)
                ->whereRaw('(b.pickup OR b.delivery)')
                ->when($data['branch'], fn ($q, $id) => $q->where('b.id', $id))
                ->where(function ($query) use ($data) {
                    foreach ($data['items'] as $item) {
                        $query->orWhere(fn ($q) => $q->where('i.variant_id', $item['id'])->where('v.price', $item['price'])
                            ->whereRaw('i.physical - i.reserved - i.unavailable >= ?', [$item['qty']]));
                    }
                })
                ->groupBy('b.id')->havingRaw('count(distinct p.category) = 2')->select('b.id')->first();
            Sales::ensure((bool) $match, 'Price or availability changed. Refresh or choose sizes available together at one branch.');

            return response()->json(['available' => true]);
        }

        $d = $request->validate(['id' => 'required|integer', 'price' => 'required|integer', 'qty' => 'required|integer|between:1,99', 'branch' => 'required|integer|min:0']);
        $line = Sales::items($d['id'].':'.$d['qty'])->first();
        Sales::ensure((int) $line->price === (int) $d['price'], 'Price changed. Refresh before adding this piece.');
        $available = DB::table('inventory as i')->join('branches as b', 'b.id', '=', 'i.branch_id')
            ->where('i.variant_id', $line->variant_id)->where('i.enabled', true)->where('b.active', true)
            ->when($d['branch'], fn ($q, $id) => $q->where('b.id', $id))
            ->whereRaw('(b.pickup OR b.delivery) AND i.physical - i.reserved - i.unavailable >= ?', [$d['qty']])->exists();
        Sales::ensure($available, 'Not enough available for this bag. Choose another size or branch.');

        return response()->json(['sku' => $line->sku]);
    }
}
