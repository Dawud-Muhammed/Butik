<?php

namespace Database\Seeders;

use App\Services\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        if (! Settings::demo()) {
            return;
        }
        DB::transaction(function () {
            $products = [
                ['suit', 'black', 'Midnight Suit', 'Jet black', 'Wool blend', 'Tailored', 'Peak lapels and a crisp, tapered trouser. A clean silhouette for evening occasions.'],
                ['suit', 'white', 'Imperial Suit', 'Ivory', 'Linen blend', 'Regular', 'A luminous ivory two-piece with a softly structured shoulder and horn-style buttons.'],
                ['suit', 'blue', 'Royal Suit', 'Royal blue', 'Wool blend', 'Slim', 'Single-breasted tailoring in rich sapphire blue, with sharply angled lapels.'],
                ['shoe', 'black', 'Classic Oxford', 'Black', 'Leather', 'Regular', 'A polished cap toe and closed lacing, finished with a slim dark sole.'],
                ['shoe', 'white', 'Pearl Oxford', 'Ivory', 'Leather', 'Regular', 'A crisp formal lace-up in ivory with a contrast sole.'],
                ['shoe', 'gold', 'Gold-bit Loafer', 'Black & gold', 'Leather', 'Regular', 'A sleek black slip-on loafer finished with a gold-tone horsebit.'],
            ];
            foreach ($products as [$category,$slot,$name,$color,$material,$fit,$description]) {
                $slug = "$category-$slot";
                $suit = $category === 'suit';
                $price = $suit ? 1500000 : 350000;
                $image = "/showroom/products/$slug.png";
                if (DB::table('products')->where('slug', $slug)->orWhere(fn ($q) => $q->where('category', $category)->where('showroom', $slot))->exists()) {
                    continue;
                }
                $productId = DB::table('products')->insertGetId(compact('slug', 'name', 'category', 'material', 'fit', 'color', 'description', 'image', 'price') + [
                    'brand' => 'Signature', 'collection' => 'Signature Collection', 'showroom' => $slot,
                    'attributes' => json_encode(['Default size' => $suit ? '50' : '42']),
                    'included' => $suit ? 'Jacket and matching trousers' : 'One pair',
                    'care' => $suit ? 'Dry clean only. Store on a broad hanger.' : 'Wipe gently and store away from direct sunlight.',
                    'status' => 'published', 'size_system' => 'EU',
                ]);
                DB::table('product_media')->insert(['product_id' => $productId, 'url' => $image, 'alt' => "$name in $color"]);
                if ($suit) {
                    foreach (['gold', 'black'] as $i => $shoe) {
                        DB::table('product_media')->insert(['product_id' => $productId, 'url' => "/showroom/looks/$slot-$shoe.png",
                            'alt' => "$name on a model with ".($shoe === 'gold' ? 'gold-bit loafers' : 'black Oxfords'), 'position' => $i + 1]);
                    }
                }
                foreach (compact('material', 'fit', 'color') + ['brand' => 'Signature', 'collection' => 'Signature Collection'] as $k => $v) {
                    DB::table('product_terms')->insertOrIgnore(['kind' => $k, 'name' => $v]);
                }
                foreach (($suit ? [48, 50, 52] : [41, 42, 43]) as $size) {
                    DB::table('variants')->insert(['product_id' => $productId, 'sku' => strtoupper("$slug-$size"), 'size' => $size, 'price' => $price, 'cost' => $suit ? 900000 : 210000]);
                }
            }
            foreach (['black', 'white', 'blue'] as $s) {
                foreach (['black', 'white', 'gold'] as $f) {
                    DB::table('showroom_looks')->insertOrIgnore(['suit' => $s, 'shoe' => $f, 'image' => "/showroom/looks/$s-$f.png"]);
                }
            }
        });
    }
}
