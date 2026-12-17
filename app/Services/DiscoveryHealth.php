<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class DiscoveryHealth
{
    private static function available(string $url): bool
    {
        if (app()->environment('demo') && str_starts_with($url, '/storage/')) {
            return \Illuminate\Support\Facades\Storage::disk('public')->fileExists(substr($url, 9));
        }

        return is_file(public_path($url));
    }

    public static function issues(Discovery $site): array
    {
        $issues = $seen = [];
        $report = function (string $key, string $issue, ?string $fix = null) use (&$issues, $site) {
            $path = $site->pages[$key]['path'] ?? '/';
            $issues[] = compact('key', 'path', 'issue', 'fix');
        };
        if (! $site->verified) {
            $report('global', 'Confirm domain ownership, DNS and HTTPS before enabling public indexing.', '/desk/settings');
        }
        foreach ($site->pages as $key => $page) {
            $seo = $site->metadata($page, true);
            foreach (['title' => $seo['title'], 'description' => $seo['meta']['description']] as $field => $value) {
                $text = mb_strtolower(trim($value));
                if (! $text) {
                    $report($key, "Add a $field.");
                } elseif (isset($seen[$field][$text])) {
                    $report($key, "The $field matches ".$seen[$field][$text].'. Give each page a distinct one.');
                }
                $seen[$field][$text] = $page['path'];
            }
            if (! filter_var($seo['url'], FILTER_VALIDATE_URL) || parse_url($seo['url'], PHP_URL_PATH) !== $page['path']) {
                $report($key, 'Correct the canonical domain.', '/desk/settings');
            }
            $photo = $page['edit']['image'] ?: $page['generated']['image'];
            if (! $photo || ! isset($site->images[$photo]) || ! self::available($photo)) {
                $report($key, 'Select an available social image.');
            }
            $facts = collect($seo['json']['@graph']);
            if ($branch = $page['branch']) {
                $structured = $facts->firstWhere('@type', 'ClothingStore');
                if (! $branch->phone || ! $branch->address || ! $branch->updated_at || $branch->updated_at < now()->subYear()->toDateTimeString()) {
                    $report($key, 'Review contact details and hours. Details are incomplete or over a year old.', '/desk/branches');
                }
                if (($structured['address']['streetAddress'] ?? null) !== $branch->address || ! StructuredFacts::days($branch)) {
                    $report($key, 'Check the structured address and opening hours.', '/desk/branches');
                }
            }
            if ($product = $page['product']) {
                $fix = '/desk/products?item='.$product->id;
                if ($product->gallery->isEmpty() || $product->gallery->contains(fn ($m) => blank($m->alt))) {
                    $report($key, 'Write alternative text for each photograph.', $fix);
                }
                if ($product->gallery->contains(fn ($m) => ! self::available($m->url))) {
                    $report($key, 'Replace the missing gallery file.', $fix);
                }
                if ($product->category === 'tailoring') {
                    continue;
                }
                if (! $product->material || ! $product->fit || ! $product->included || ! $product->size_system || $product->variants->isEmpty()) {
                    $report($key, 'Complete material, fit, included pieces and sizing.', $fix);
                }
                $group = $facts->firstWhere('@type', 'ProductGroup');
                $offers = collect($group['hasVariant'] ?? [])->keyBy('sku');
                foreach ($product->variants as $variant) {
                    $offer = $offers->get($variant->sku)['offers'] ?? [];
                    if (($offer['priceCurrency'] ?? '') !== $site->brand['currency']
                        || $offer['price'] !== Money::major($variant->price, $site->brand)
                        || str_ends_with($offer['availability'], '/InStock') !== ($variant->stock->max() > 0)) {
                        $report($key, 'Public offer disagrees with the current SKU price or availability.', $fix);
                    }
                }
            }
        }
        foreach ($site->options['replacements'] as $from => $to) {
            if (! isset($site->pages[$to]) || isset($site->options['replacements'][$to]) || $to === $from || isset($site->pages[$from])) {
                $report('global', "Remove an obsolete, chained or circular redirect for $from.");
            }
        }
        foreach (DB::table('product_aliases')->get() as $alias) {
            $path = '/piece/'.$alias->slug;
            $key = 'piece-'.$alias->product_id;
            if ($site->find($path) || (! isset($site->pages[$key]) && ! isset($site->options['replacements'][$key]))) {
                $report('global', "Review the unavailable link at $path. Choose a replacement only if it fits.");
            }
        }

        return $issues;
    }
}
