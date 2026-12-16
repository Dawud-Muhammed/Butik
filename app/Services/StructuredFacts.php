<?php

namespace App\Services;

final class StructuredFacts
{
    public const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public static function days(object $branch): array
    {
        return array_values(array_diff_key(self::DAYS, array_flip(json_decode($branch->closed_days, true))));
    }

    public static function graph(Discovery $site, array $page): array
    {
        $origin = $site->origin;
        $url = $origin.$page['path'];
        $brand = $site->brand;
        $organization = ['@id' => $origin.'/#shop'];
        $graph = [$organization + array_filter([
            '@type' => 'Organization', 'name' => $brand['name'], 'url' => $origin.'/',
            'email' => $brand['email'], 'telephone' => $brand['phone'],
            'logo' => $brand['logo'] ? $origin.$brand['logo'] : null,
            'sameAs' => array_values(array_filter([$brand['social'], $site->options['profile']])),
        ])];
        if ($page['path'] !== '/') {
            $trail = [];
            foreach ($site->breadcrumbs($page) as $path => $label) {
                $trail[] = ['@type' => 'ListItem', 'position' => count($trail) + 1, 'item' => $origin.$path, 'name' => $label];
            }
            $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $trail];
        }
        if ($b = $page['branch']) {
            $store = [
                '@type' => 'ClothingStore', 'parentOrganization' => $organization, 'name' => $b->name, 'url' => $url,
                'address' => ['@type' => 'PostalAddress', 'streetAddress' => $b->address, 'addressCountry' => $brand['country']],
                'telephone' => $b->phone,
                'openingHoursSpecification' => [[
                    '@type' => 'OpeningHoursSpecification', 'opens' => $b->opens_at, 'closes' => $b->closes_at,
                    'dayOfWeek' => array_map(fn ($day) => "https://schema.org/$day", self::days($b)),
                ]],
            ];
            foreach ($b->holidays as $holiday) {
                $store['specialOpeningHoursSpecification'][] = ['@type' => 'OpeningHoursSpecification',
                    'opens' => '00:00', 'closes' => '00:00', 'validFrom' => $holiday, 'validThrough' => $holiday];
            }
            $graph[] = $store;
        }
        $product = $page['product'];
        if (str_starts_with($page['path'], '/services/') || $product?->category === 'tailoring') {
            $graph[] = ['@type' => 'Service', 'name' => $page['name'], 'url' => $url, 'provider' => $organization,
                'description' => $page['paragraphs'][0]];
        } elseif ($product) {
            $facts = array_filter([
                'url' => $url, 'name' => $product->name, 'description' => $product->description,
                'material' => $product->material, 'color' => $product->color,
                'image' => $product->gallery->map(fn ($photo) => $origin.$photo->url)->all(),
            ]);
            $variants = [];
            foreach ($product->variants as $variant) {
                $available = $variant->stock->max() > 0;
                $variants[] = $facts + [
                    '@type' => 'Product', '@id' => $url.'#variant-'.$variant->id, 'sku' => $variant->sku,
                    'size' => trim($product->size_system.' '.$variant->size),
                    'offers' => [
                        '@type' => 'Offer', 'seller' => $organization, 'url' => $url,
                        'price' => Money::major($variant->price, $brand), 'priceCurrency' => $brand['currency'],
                        'availability' => 'https://schema.org/'.($available ? 'InStock' : 'OutOfStock'),
                    ],
                ];
            }
            $graph[] = $facts + ['@type' => 'ProductGroup', 'productGroupID' => (string) $product->id,
                'variesBy' => ['https://schema.org/size'], 'hasVariant' => $variants];
        } elseif (! $page['branch']) {
            $graph[] = array_filter([
                '@type' => str_starts_with($page['path'], '/collection') ? 'CollectionPage' : 'WebPage',
                'publisher' => $organization, 'name' => $page['name'], 'url' => $url,
                'description' => $page['paragraphs'][0], 'dateModified' => $page['date'],
            ]);
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }
}
