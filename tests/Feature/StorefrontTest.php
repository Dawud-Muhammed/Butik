<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([IdentitySeeder::class, StockSeeder::class]);
    }

    private function page(string $url, array $headers = []): array
    {
        return json_decode(json_encode($this->get($url, $headers)->assertOk()->viewData('page')['props']), true);
    }

    public function test_bag_loads_only_requested_products_and_never_unpublished_variants(): void
    {
        $line = DB::table('variants')->orderBy('id')->first();
        $headers = ['X-Butik-Bag' => (string) $line->id];
        $this->assertEmpty($this->page('/bag')['products']);
        $this->assertEmpty($this->page('/bag', ['X-Butik-Bag' => '1,not-an-id'])['products']);
        $bag = $this->page('/bag', $headers);
        $this->assertSame([$line->id], $bag['bagIds']);
        $this->assertSame([$line->product_id], array_column($bag['products'], 'id'));
        $this->assertEmpty($bag['looks']);
        $this->assertEmpty($bag['products'][0]['gallery']);
        $this->assertArrayNotHasKey('cost', $bag['products'][0]['variants'][0]);
        DB::table('variants')->where('id', $line->id)->update(['active' => false]);
        $this->assertEmpty($this->page('/bag', $headers)['products']);
        DB::table('variants')->where('id', $line->id)->update(['active' => true]);
        DB::table('products')->where('id', $line->product_id)->update(['status' => 'archived']);
        $this->assertEmpty($this->page('/bag', $headers)['products']);
    }

    public function test_off_page_bag_items_survive_bounded_catalogue_queries_and_filtered_pages(): void
    {
        $first = DB::table('variants')->orderBy('id')->first();
        $branch = DB::table('branches')->where('active', true)->where('pickup', true)->orderBy('id')->value('id');
        $sample = (array) DB::table('products')->where('slug', 'suit-black')->first();
        unset($sample['id'], $sample['showroom']);
        for ($i = 1; $i <= 25; $i++) {
            $product = DB::table('products')->insertGetId(['name' => "Overcoat $i", 'slug' => "coat-$i"] + $sample);
        }
        $last = (array) $first;
        unset($last['id']);
        $variant = DB::table('variants')->insertGetId(['product_id' => $product, 'sku' => 'FINAL-PIECE', 'size' => 'XL', 'price' => 1500000] + $last);
        DB::table('inventory')->insert(['variant_id' => $variant, 'branch_id' => $branch, 'physical' => 2, 'enabled' => true]);
        $this->assertCount(6, $this->page('/')['products']);
        $this->assertEmpty($this->page('/visit')['products']);
        $this->assertEmpty($this->page('/wishlist')['products']);
        $this->assertLessThanOrEqual(10, count($this->page('/piece/coat-25')['products']));
        $this->assertCount(24, $this->page('/collection')['products']);
        $page = $this->page('/collection?page=2');
        $this->assertSame(31, $page['pagination']['total']);
        $this->assertCount(7, $page['products']);
        $this->assertContains($product, array_column($page['products'], 'id'));
        $filtered = $this->page("/collection/suits?branch=$branch&size=XL&q=final-piece&min=1000&max=17000&sort=asc");
        $this->assertSame([$product], array_column($filtered['products'], 'id'));
        $this->assertSame(1, $filtered['pagination']['total']);
        $this->assertEmpty($this->page('/collection?size=XL&max=100')['products']);
        $bag = $this->page('/bag', ['X-Butik-Bag' => "$first->id,$variant"]);
        $this->assertSame([$first->product_id, $product], array_column($bag['products'], 'id'));
        $this->assertSame(2, $bag['products'][1]['variants'][0]['stock'][$branch]);
    }

    public function test_a_pair_requires_both_prices_and_enough_stock_at_one_eligible_branch(): void
    {
        $lines = collect(['suit', 'shoe'])->map(function ($category) {
            $variant = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
                ->where('p.category', $category)->first(['v.id', 'v.price']);

            return ['id' => $variant->id, 'price' => $variant->price, 'qty' => 1];
        })->all();
        $branches = DB::table('branches')->where('active', true)->orderBy('id')->pluck('id');
        $inventory = DB::table('inventory')->whereIn('variant_id', array_column($lines, 'id'));
        $inventory->update(['enabled' => true, 'physical' => 4]);
        $payload = ['branch' => 0, 'items' => $lines];
        $this->postJson('/bag/check', $payload)->assertOk()->assertJson(['available' => true]);
        $stale = $payload;
        $stale['items'][0]['price']++;
        $this->postJson('/bag/check', $stale)->assertUnprocessable();
        $this->postJson('/bag/check', ['items' => [$lines[0], $lines[0]], 'branch' => 0])->assertUnprocessable();
        (clone $inventory)->where('variant_id', $lines[0]['id'])->where('branch_id', $branches[0])->update(['enabled' => false]);
        $this->postJson('/bag/check', ['branch' => $branches[0]] + $payload)->assertUnprocessable();
        (clone $inventory)->where('variant_id', $lines[1]['id'])->where('branch_id', $branches[1])->update(['enabled' => false]);
        $this->postJson('/bag/check', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_safe_error_pages_keep_only_opaque_viewer_scope_when_a_session_exists(): void
    {
        Route::middleware('web')->get('/test-only-error/{status}', static fn (string $status) => abort((int) $status, 'Private diagnostic.'));
        $user = User::where('kind', 'customer')->firstOrFail();
        $this->actingAs($user);
        $scope = $this->page('/account')['appearance'];
        foreach ([403, 409, 419, 429, 500, 503] as $status) {
            $response = $this->get('/test-only-error/'.$status)->assertStatus($status)
                ->assertDontSee('Private diagnostic.')->assertDontSee($user->email)
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
            $this->assertSame(1, preg_match('/data-appearance="([^"]+)"/', $response->getContent(), $match));
            $appearance = json_decode(html_entity_decode($match[1]), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($scope['viewer'], $appearance['viewer']);
            $this->assertSame($scope['shop'], $appearance['shop']);
        }
    }
}
