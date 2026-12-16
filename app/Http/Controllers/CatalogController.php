<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Settings;
use App\Services\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class CatalogController extends Controller
{
    private const PHOTO = 'image|mimes:jpg,jpeg,png,webp|max:8192|dimensions:min_width=180,min_height=180,max_width=6000,max_height=6000';

    public function index()
    {
        Desk::check('catalog.view');
        $branch = Desk::branch();
        $list = DB::table('products')->orderByDesc('id')->get();
        $fields = ['id', 'sku', 'size', 'barcode', 'active', 'price', 'product_id'];
        if (Desk::can('stock.see_cost')) {
            $fields[] = 'cost';
        }
        $variants = DB::table('variants')->orderBy('size')->get($fields)->groupBy('product_id');
        $availability = DB::table('inventory')->where('branch_id', $branch)->where('enabled', true)
            ->whereRaw('physical > reserved + unavailable')->pluck('variant_id')->flip();
        $media = DB::table('product_media')->orderBy('position')->get()->groupBy('product_id');
        foreach ($list as $p) {
            $p->variants = $variants[$p->id] ?? [];
            foreach ($p->variants as $v) {
                $v->available = $availability->has($v->id);
            }
            $p->media = $media[$p->id] ?? [];
            $p->attributes = json_decode($p->attributes);
        }

        return Inertia::render('Products', ['products' => $list, 'terms' => DB::table('product_terms')->orderBy('kind')->orderBy('name')->get(), 'skuPrefix' => Settings::get()['sku_prefix'], 'looks' => DB::table('showroom_looks')->orderBy('id')->get()]);
    }

    public function save(Request $r)
    {
        $id = $r->integer('id') ?: null;
        Desk::check($id ? 'catalog.edit' : 'catalog.create');
        $data = $r->validate([
            'name' => 'required|string|max:150', 'slug' => ['required', 'alpha_dash:ascii', 'max:150', Rule::unique('products')->ignore($id)],
            'category' => 'required|in:suit,shoe,tailoring', 'description' => 'required|string|max:4000',
            'material' => 'nullable|string|max:100', 'fit' => 'nullable|string|max:80', 'color' => 'nullable|string|max:80',
            'brand' => 'nullable|string|max:120', 'collection' => 'nullable|string|max:120', 'included' => 'nullable|string|max:400',
            'care' => 'nullable|string|max:600', 'size_system' => 'nullable|string|max:40', 'price' => 'required|integer|min:0|max:10000000000',
        ]);
        $r->validate(['attributes' => 'nullable|array|max:30', 'attributes.*' => 'required|string|max:120',
            'variants' => 'nullable|array|max:100', 'variants.*.id' => 'nullable|integer', 'variants.*.sku' => 'required|string|max:80|distinct:ignore_case',
            'variants.*.barcode' => 'nullable|string|max:80', 'variants.*.size' => 'required|string|max:40|distinct:ignore_case',
            'variants.*.price' => 'required|integer|min:1|max:10000000000', 'variants.*.active' => 'required|boolean',
            'variants.*.cost' => 'sometimes|integer|min:0|max:10000000000',
        ]);
        $settings = Settings::get();
        if (! $id && $data['category'] !== 'tailoring') {
            $data['size_system'] ??= $settings[$data['category'].'_system'];
        }
        $data['attributes'] = json_encode((object) ($r->input('attributes') ?? []), JSON_THROW_ON_ERROR);
        $new = DB::transaction(function () use ($id, $data, $r, $settings) {
            // Serialise slug allocation across current listings and permanent aliases.
            DB::select('SELECT pg_advisory_xact_lock(52730461)');
            $alias = DB::table('product_aliases')->where('slug', $data['slug'])->first();
            Stock::ensure(! $alias || $alias->product_id === $id, 'This URL belongs to an earlier listing.');
            Stock::ensure(! DB::table('products')->where('slug', $data['slug'])->when($id, fn ($q) => $q->where('id', '<>', $id))->exists(), 'This URL is already in use.');
            $editing = $id !== null;
            $data['updated_at'] = now()->format('Y-m-d H:i:s.u');
            if ($editing) {
                $old = DB::table('products')->lockForUpdate()->find($id);
                abort_unless($old, 404);
                Stock::ensure($old->category === $data['category'], 'Create another listing for a different product type.');
                Stock::ensure($old->updated_at === $r->input('updated_at'), 'This product changed. Reopen it before saving.');
                if ($old->status === 'published') {
                    Desk::check('catalog.publish');
                }
                if ($old->slug !== $data['slug']) {
                    DB::table('product_aliases')->where('slug', $data['slug'])->delete();
                    if ($old->status !== 'draft' || DB::table('audit_entries')->where(['action' => 'catalog.state', 'subject' => 'product', 'reference' => (string) $id])->exists()) {
                        DB::table('product_aliases')->insert(['slug' => $old->slug, 'product_id' => $id]);
                    }
                }
                DB::table('products')->where('id', $id)->update($data);
            } else {
                $id = DB::table('products')->insertGetId($data);
            }
            if ($data['category'] !== 'tailoring') {
                foreach ($r->input('variants') ?? [] as $line) {
                    $vid = ! empty($line['id']) ? (int) $line['id'] : null;
                    $changes = ['product_id' => $id, 'size' => $line['size'], 'sku' => strtoupper($line['sku']), 'active' => $line['active'], 'price' => $line['price'], 'barcode' => $line['barcode'] ?? null, 'updated_at' => now()->format('Y-m-d H:i:s.u')];
                    if (Desk::can('stock.see_cost') && isset($line['cost'])) {
                        $changes['cost'] = $line['cost'];
                    }
                    foreach (['size', 'sku', 'barcode'] as $key) {
                        if (is_null($changes[$key])) {
                            continue;
                        }
                        $dup = DB::table('variants')->where($key, $changes[$key])->when($key === 'size', fn ($q) => $q->where('product_id', $id))->when($vid, fn ($q) => $q->where('id', '<>', $vid))->exists();
                        Stock::ensure(! $dup, "This $key is already in use. Choose a different value.");
                    }
                    if ($vid) {
                        $variant = DB::table('variants')->where('product_id', $id)->lockForUpdate()->find($vid);
                        abort_unless($variant, 404);
                        if ($variant->size !== $changes['size'] || $variant->sku !== $changes['sku']) {
                            Stock::ensure(! DB::table('stock_movements')->where('variant_id', $vid)->exists(), 'A stocked SKU must retain its size and code. Retire that size and create a new one.');
                        }
                        DB::table('variants')->where('id', $vid)->update($changes);
                    } else {
                        $prefix = strtoupper($settings['sku_prefix'] ?? '');
                        Stock::ensure(str_starts_with($changes['sku'], $prefix), "New SKUs must start with $prefix.");
                        $vid = DB::table('variants')->insertGetId($changes);
                        foreach (DB::table('branches')->pluck('id') as $branch) {
                            DB::table('inventory')->insert(['branch_id' => $branch, 'variant_id' => $vid]);
                        }
                    }
                }
                if ($editing && $old->status === 'published') {
                    $this->publishable($id);
                }
            }
            Desk::audit($editing ? 'catalog.edit' : 'catalog.create', 'product', $id, ['name' => $data['name']]);

            return $id;
        });

        return redirect('/desk/products?item='.$new)->with('success', 'Listing saved.');
    }

    private function publishable(int $id): void
    {
        $p = DB::table('products')->find($id);
        Stock::ensure((bool) $p->image, 'Choose a cover photograph before publishing.');
        if ($p->category === 'tailoring') {
            return;
        }
        $valid = DB::table('variants as v')->join('inventory as i', 'v.id', '=', 'i.variant_id')->join('branches as b', 'i.branch_id', '=', 'b.id')
            ->where(['v.product_id' => $id, 'v.active' => true, 'i.enabled' => true, 'b.active' => true])->exists();
        Stock::ensure($valid && $p->size_system && $p->price > 0, 'Add a price, a sizing system and an active size at an open branch before publishing.');
    }

    public function preview(int $product, string $name)
    {
        Desk::check('catalog.view');
        abort_unless(DB::table('product_media')->where('product_id', $product)
            ->where('url', "/desk/products/$product/media/$name")->exists(), 404);

        return Storage::disk('local')->response('pending-catalog/'.$name, headers: [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** No draft file is placed on the web-accessible disk until the listing can go live. */
    private function releaseGallery(int $product): void
    {
        $photos = DB::table('product_media')->where('product_id', $product)->orderBy('position')->lockForUpdate()->get();
        Stock::ensure($photos->isNotEmpty(), 'Choose a cover photograph.');
        foreach ($photos as $photo) {
            if (! str_starts_with($photo->url, "/desk/products/$product/media/")) {
                continue;
            }
            $source = Storage::disk('local')->readStream('pending-catalog/'.basename($photo->url));
            $path = 'catalog/'.basename($photo->url);
            Stock::ensure($source && Storage::disk('public')->put($path, $source), 'Re-upload the missing draft photo.');
            $photo->url = '/storage/'.$path;
            DB::table('product_media')->where('id', $photo->id)->update(['url' => $photo->url]);
        }
        DB::table('products')->where('id', $product)->update(['image' => $photos->first()->url]);
    }

    private function checkVersion(Request $r, object $product): void
    {
        if ($r->has('updated_at') || $r->hasHeader('X-Inertia')) {
            Stock::ensure($product->updated_at === $r->input('updated_at'), 'This product changed. Reopen the listing before saving.');
        }
    }

    public function state(Request $r, int $product)
    {
        $state = $r->validate(['status' => 'required|in:published,archived,draft'])['status'];
        Desk::check($state === 'published' ? 'catalog.publish' : 'catalog.archive');
        DB::transaction(function () use ($r, $product, $state) {
            $p = DB::table('products')->lockForUpdate()->find($product);
            abort_unless($p, 404);
            $this->checkVersion($r, $p);
            if ($state === 'published') {
                $this->publishable($product);
                $this->releaseGallery($product);
            }
            DB::table('products')->where('id', $product)->update(['status' => $state, 'updated_at' => now()->format('Y-m-d H:i:s.u')]);
            Desk::audit('catalog.state', 'product', $product, ['previous' => $p->status, 'status' => $state]);
        });

        return back()->with('success', 'Publication updated.');
    }

    public function media(Request $r, int $product)
    {
        Desk::check('catalog.media');
        $r->validate(['gallery' => 'required|array|min:1|max:12', 'gallery.*.alt' => 'required|string|max:150', 'gallery.*.photo' => 'nullable|'.self::PHOTO, 'gallery.*.id' => 'nullable|integer|distinct']);
        DB::transaction(function () use ($r, $product) {
            $p = DB::table('products')->lockForUpdate()->find($product);
            abort_unless($p, 404);
            if ($p->status === 'published') {
                Desk::check('catalog.publish');
            }
            $this->checkVersion($r, $p);
            $old = DB::table('product_media')->where('product_id', $product)->get()->keyBy('id');
            $fresh = [];
            foreach (array_values($r->input('gallery')) as $i => $entry) {
                $url = $old->get($entry['id'] ?? 0)?->url;
                $photo = $r->file("gallery.$i.photo");
                if ($photo) {
                    $public = $p->status === 'published';
                    $path = $public ? $photo->store('catalog', 'public') : $photo->store('pending-catalog', 'local');
                    Stock::ensure((bool) $path, 'Could not save the file.');
                    $url = $public ? '/storage/'.$path : "/desk/products/$product/media/".basename($path);
                }
                Stock::ensure((bool) $url, 'Select a valid photograph for each gallery entry.');
                $fresh[] = ['alt' => $entry['alt'], 'url' => $url, 'position' => $i, 'product_id' => $product];
            }
            DB::table('product_media')->where('product_id', $product)->delete();
            DB::table('product_media')->insert($fresh);
            DB::table('products')->where('id', $product)->update(['image' => $fresh[0]['url'], 'updated_at' => now()->format('Y-m-d H:i:s.u')]);
            Desk::audit('catalog.media', 'product', $product, ['images' => count($fresh)]);
        });

        return back()->with('success', 'Gallery saved. The first photo is the cover.');
    }

    public function term(Request $r)
    {
        Desk::check('catalog.edit');
        $id = $r->integer('id');
        $d = $r->validate(['kind' => 'required|string|max:45|regex:/^[A-Za-z][A-Za-z0-9 _-]*$/D', 'name' => ['required', 'string', 'max:80', Rule::unique('product_terms')->where('kind', $r->string('kind')->toString())->ignore($id)], 'active' => 'required|boolean']);
        if ($id) {
            abort_unless(DB::table('product_terms')->where('id', $id)->update($d), 404);
        } else {
            $id = DB::table('product_terms')->insertGetId($d);
        }
        Desk::audit('catalog.term', 'product_term', $id, $d);

        return back()->with('success', 'Option saved. Existing product values are preserved.');
    }

    public function look(Request $r)
    {
        Desk::check('showroom.manage_links');
        Desk::check('showroom.publish');
        $r->validate(['suit' => 'required|in:black,white,blue', 'shoe' => 'required|in:black,white,gold', 'enabled' => 'required|boolean', 'photo' => 'nullable|'.self::PHOTO, 'suit_id' => 'required|integer', 'shoe_id' => 'required|integer']);
        DB::transaction(function () use ($r) {
            $pair = $r->only(['suit', 'shoe']);
            $look = DB::table('showroom_looks')->where($pair)->lockForUpdate()->first();
            foreach (['suit', 'shoe'] as $category) {
                $slot = $r->input($category);
                $p = DB::table('products')->where(['category' => $category, 'status' => 'published'])->lockForUpdate()->find($r->integer($category.'_id'));
                Stock::ensure((bool) $p, "Choose a published $category.");
                if ($p->showroom !== $slot) {
                    Stock::ensure($p->showroom === null, "That $category already has a slot. Select an unassigned listing.");
                    DB::table('products')->where(['category' => $category, 'showroom' => $slot])->update(['showroom' => null]);
                    DB::table('products')->where('id', $p->id)->update(['showroom' => $slot]);
                    DB::table('showroom_looks')->where($category, $slot)->update(['enabled' => false, 'image' => null]);
                    $look = null;
                }
            }
            $url = $look?->image;
            if ($r->file('photo')) {
                $path = $r->file('photo')->store('looks', 'public');
                Stock::ensure((bool) $path, 'Image storage failed.');
                $url = '/storage/'.$path;
            }
            Stock::ensure(! $r->boolean('enabled') || $url, 'Supply an accurate model image before enabling this pair.');
            DB::table('showroom_looks')->updateOrInsert($pair, ['enabled' => $r->boolean('enabled'), 'image' => $url]);
            Desk::audit('showroom.publish', 'showroom_look', $look?->id, $pair);
        }, 3);

        return back()->with('success', 'Showroom updated.');
    }
}
