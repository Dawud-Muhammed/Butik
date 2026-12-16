<?php

namespace App\Http\Controllers;

use App\Services\PublicCatalogue;
use App\Services\Sales;
use Illuminate\Http\Request;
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

        return Inertia::render('Store', $catalogue + [
            'looks' => DB::table('showroom_looks')->where('enabled', true)->get(['suit', 'shoe', 'image']),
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
