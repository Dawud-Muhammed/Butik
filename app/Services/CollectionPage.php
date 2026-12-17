<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Keep small collections instantaneous. Page larger catalogues before joining media or stock. */
final class CollectionPage
{
    private const LIMIT = 24;

    private static function price(Request $request, string $key): ?int
    {
        if (! $request->filled($key)) {
            return null;
        }
        try {
            return Money::parse((string) $request->string($key));
        } catch (ValidationException) {
            return null;
        }
    }

    public static function read(Request $request, Builder $published): array
    {
        $page = max(1, $request->integer('page'));
        // A bounded first read also supplies the small-shop client-side filter set.
        $first = (clone $published)->orderBy('id')->limit(self::LIMIT + 1)->get();
        if ($first->count() <= self::LIMIT) {
            abort_unless($page === 1, 404);

            return [$first, null];
        }

        $category = match ($request->route('kind')) {
            'suits' => 'suit', 'shoes' => 'shoe', default => (string) $request->string('category'),
        };
        $categories = (clone $published)->distinct()->pluck('category');
        $products = $published->when($category !== '', fn ($q) => $q->where('category', $category));
        $colors = (clone $products)->whereNotNull('color')->where('color', '!=', '')->distinct()->orderBy('color')->pluck('color');
        $sizes = DB::table('variants')->where('active', true)->whereIn('product_id', (clone $products)->select('id'))
            ->distinct()->orderBy('size')->pluck('size');
        $branch = $request->integer('branch');
        $size = (string) $request->string('size');
        $color = (string) $request->string('color');
        $search = trim(mb_substr((string) $request->string('q'), 0, 150));
        $sort = (string) $request->string('sort');
        $min = self::price($request, 'min');
        $max = self::price($request, 'max');
        if ($color !== '') {
            $products->where('color', $color);
        }
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '\\%_').'%';
            $products->where(fn ($q) => $q->whereRaw("concat_ws(' ', name, material, description, color, collection, brand, fit) ILIKE ?", [$pattern])
                ->orWhereIn('id', DB::table('variants')->where('active', true)->where('sku', 'ilike', $pattern)->select('product_id')));
        }
        // Select the displayed variant price, using the same size and branch rules as a product card.
        if ($branch || $size !== '' || $min !== null || $max !== null || in_array($sort, ['asc', 'desc'], true)) {
            $variant = DB::table('variants as v')->whereColumn('v.product_id', 'products.id')->where('v.active', true)
                ->when($size !== '', fn ($q) => $q->where('v.size', $size))
                ->whereExists(fn ($q) => $q->from('inventory as i')->join('branches as b', 'b.id', '=', 'i.branch_id')
                    ->whereColumn('i.variant_id', 'v.id')->where('i.enabled', true)->where('b.active', true)
                    ->whereRaw('(b.pickup OR b.delivery) AND i.physical - i.reserved - i.unavailable > 0')
                    ->when($branch, fn ($q) => $q->where('b.id', $branch)))
                ->orderByRaw("(v.size = products.attributes->>'Default size') DESC NULLS LAST")->orderBy('v.id')
                ->limit(1)->select('v.price');
            $products = DB::query()->fromSub($products->select('products.*')->selectSub($variant, 'display_price'), 'choices');
            if ($branch || $size !== '') {
                $products->whereNotNull('display_price');
            }
            if ($min !== null || $max !== null) {
                $products->where('category', '!=', 'tailoring')->whereRaw('coalesce(display_price, price) between ? and ?', [$min ?? 0, $max ?? PHP_INT_MAX]);
            }
            if (in_array($sort, ['asc', 'desc'], true)) {
                $products->orderBy(DB::raw('coalesce(display_price, price)'), $sort);
            }
        }

        $total = (clone $products)->count();
        $pages = max(1, (int) ceil($total / self::LIMIT));
        abort_if($page > $pages, 404);

        return [$products->orderBy('id')->forPage($page, self::LIMIT)->get(), compact('page', 'total', 'pages', 'sizes', 'colors', 'categories')];
    }
}
