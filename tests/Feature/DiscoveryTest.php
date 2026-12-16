<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([IdentitySeeder::class, StockSeeder::class]);
        $this->owner = User::where('kind', 'owner')->firstOrFail();
    }

    private function draft(string $scope, array $changes, ?int $base = null): int
    {
        $this->actingAs($this->owner)->from('/desk/discovery')->post('/desk/discovery', [
            'scope' => $scope, 'reason' => 'Local preview', 'base_id' => $base,
        ] + $changes)->assertSessionHasNoErrors();

        return DB::table('discovery_revisions')->max('id');
    }

    private function publish(int $id): void
    {
        $this->post("/desk/discovery/$id/publish")->assertSessionHasNoErrors();
    }

    public function test_product_html_and_structured_offers_follow_the_current_catalogue(): void
    {
        $response = $this->get('/piece/suit-black')->assertOk()
            ->assertSee('<h1>Midnight Suit</h1>', false)
            ->assertSee('Jacket and matching trousers')
            ->assertSee('15,000 ETB')->assertSee('alt="Midnight Suit in Jet black"', false)
            ->assertSee('property="og:image"', false)
            ->assertSee('rel="canonical" href="'.config('app.url').'/piece/suit-black"', false);
        preg_match('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $response->getContent(), $matches);
        $graph = collect(json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['@graph']);
        $this->assertNotNull($graph->firstWhere('@type', 'BreadcrumbList'));
        $variants = $graph->firstWhere('@type', 'ProductGroup')['hasVariant'];
        $this->assertCount(3, $variants);
        $this->assertSame('15000.00', $variants[0]['offers']['price']);
        $this->assertSame('ETB', $variants[0]['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $variants[0]['offers']['availability']);
        $id = DB::table('variants')->where('sku', $variants[0]['sku'])->value('id');
        DB::table('variants')->where('id', $id)->update(['price' => 876512]);
        DB::table('inventory')->where('variant_id', $id)->update(['enabled' => false]);
        $this->get('/piece/suit-black')->assertOk()->assertSee('"price":"8765.12"', false)
            ->assertSee('8,765.12 ETB')->assertSee('https://schema.org/OutOfStock', false);
        $this->get('/collection?category=suit')->assertStatus(301)->assertRedirect('/collection/suits');
        $this->get('/collection/suits')->assertSee('<h1>Suits</h1>', false)
            ->assertSee('href="/piece/suit-black"', false)->assertDontSee('href="/piece/shoe-black"', false);
        $this->get('/collection?page=2')->assertNotFound();
    }

    public function test_private_pages_and_local_installations_are_never_indexed(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee("User-agent: *\nDisallow: /", false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('<loc>', false);
        $this->get('/collection?q=suit&sort=asc')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertSee('rel="canonical" href="'.config('app.url').'/collection"', false);
        $this->get('/bag')->assertHeader('X-Robots-Tag')->assertDontSee('application/ld+json')->assertDontSee('og:image');
        $this->get('/piece/missing')->assertNotFound()->assertHeader('X-Robots-Tag');
        $this->actingAs(User::where('kind', 'customer')->firstOrFail())->get('/desk/discovery')->assertForbidden();
        $this->actingAs($this->owner)->get('/desk/discovery')->assertOk()->assertHeader('X-Robots-Tag')
            ->assertHeader('Cache-Control', 'no-store, private')->assertDontSee('application/ld+json');
    }

    public function test_editorial_drafts_are_separate_safe_and_version_checked(): void
    {
        $id = $this->draft('/guides/sizing', [
            'title' => 'Fitting a jacket', 'body' => 'Check shoulder position.',
            'faq' => [['question' => 'Which size?', 'answer' => '<script>alert(1)</script>']],
        ]);
        $other = $this->draft('/guides/sizing', ['title' => 'Competing edit']);
        $this->get('/guides/sizing')->assertDontSee('Fitting a jacket');
        $this->publish($id);
        $this->get('/guides/sizing')->assertOk()->assertSee('<title inertia>Fitting a jacket</title>', false)
            ->assertSee('Check shoulder position.')->assertSee('Which size?')->assertDontSee('<script>alert(1)</script>', false);
        $this->post("/desk/discovery/$other/publish")->assertSessionHasErrors('scope');
        $this->publish($this->draft('/guides/sizing', ['title' => ''], $id));
        $this->get('/guides/sizing')->assertSee('Finding your size')->assertDontSee('Fitting a jacket');
        $this->post('/desk/discovery', ['scope' => 'global', 'reason' => 'Integration', 'base_id' => null,
            'analytics' => '<script>'])->assertSessionHasErrors('analytics');
        $this->post('/desk/discovery', ['scope' => 'home', 'reason' => 'Image', 'base_id' => null,
            'image' => '/desk/orders/111/proof/5'])->assertSessionHasErrors('image');
        $this->assertDatabaseHas('audit_entries', ['action' => 'seo.publish']);
    }

    public function test_branch_profiles_and_public_guides_share_current_shop_facts(): void
    {
        $this->get('/services/measurements')->assertSee('45 minutes')->assertSee('"@type":"Service"', false);
        $this->get('/policies/deposits')->assertSee('50%')->assertSee('href="/book"', false);
        $this->get('/guides/compare')->assertSee('Wool blend')->assertSee('Leather');
        $id = DB::table('branches')->where('code', 'BDR')->value('id');
        $this->get("/branches/$id-bahir-dar")->assertOk()->assertSee('"@type":"ClothingStore"', false)
            ->assertSee('Lake Tana Road')->assertSee('openingHoursSpecification');
        DB::table('branches')->where('id', $id)->update(['name' => 'North Gate', 'address' => '11 New Street']);
        $this->get("/branches/$id-bahir-dar")->assertStatus(301)->assertRedirect("/branches/$id-north-gate");
        $this->get("/branches/$id-north-gate")->assertOk()->assertSee('11 New Street')->assertDontSee('Lake Tana Road');
        DB::table('branches')->where('id', $id)->update(['active' => false]);
        $this->get("/branches/$id-north-gate")->assertNotFound();
    }

    public function test_slug_aliases_point_directly_to_the_latest_listing_or_explicit_replacement(): void
    {
        $this->actingAs($this->owner);
        $id = DB::table('products')->where('slug', 'suit-black')->value('id');
        foreach (['first-suit', 'final-suit'] as $slug) {
            $product = (array) DB::table('products')->find($id);
            $product['slug'] = $slug;
            $product['attributes'] = json_decode($product['attributes'], true);
            $this->post('/desk/products/save', $product)->assertSessionHasNoErrors();
        }
        $this->get('/piece/suit-black')->assertStatus(301)->assertRedirect('/piece/final-suit');
        $this->get('/piece/first-suit')->assertStatus(301)->assertRedirect('/piece/final-suit');
        $this->post("/desk/products/$id/state", ['status' => 'archived'])->assertSessionHasNoErrors();
        $this->get('/piece/final-suit')->assertNotFound()->assertSee('This piece has been retired')
            ->assertHeader('X-Robots-Tag')->assertDontSee('rel="canonical"', false)
            ->assertDontSee('application/ld+json')->assertDontSee('Midnight Suit');
        $this->get('/piece/suit-black')->assertNotFound();
        $this->post('/desk/discovery', ['scope' => 'global', 'base_id' => null, 'reason' => 'Invalid',
            'replacements' => ["piece-$id" => "piece-$id"]])->assertSessionHasErrors('replacements');
        $this->publish($this->draft('global', ['replacements' => ["piece-$id" => 'suits']]));
        $this->get('/piece/suit-black')->assertStatus(301)->assertRedirect('/collection/suits');
    }

    public function test_search_preferences_are_independent_and_sitemap_excludes_private_pages(): void
    {
        // Isolated, in-memory environment marker only. No network or live domain.
        $this->publish($this->draft('global', ['indexing' => true, 'googlebot' => true, 'searchbot' => true, 'gptbot' => false]));
        $this->publish($this->draft('/guides/compare', ['exclude' => true]));
        DB::table('brand_versions')->insert(['user_id' => $this->owner->id, 'created_at' => now(), 'published_at' => now(),
            'data' => json_encode(['website' => 'https://shop.example'])]);
        config(['discovery.verified_origin' => 'https://shop.example']);
        $this->get('/sitemap.xml')->assertDontSee('<loc>', false);
        $this->app['env'] = 'production';
        try {
            $this->get('/sitemap.xml')->assertDontSee('<loc>', false);
            DB::table('installations')->update(['demo' => false]);
            $map = $this->get('/sitemap.xml')->assertOk()->assertSee('https://shop.example/piece/suit-black', false)
                ->assertDontSee('guides/compare')->assertDontSee('/desk')->assertDontSee('/bag')->assertDontSee('/orders');
            $this->assertNotFalse(simplexml_load_string($map->getContent()));
            $this->get('/robots.txt')->assertSee("OAI-SearchBot\nDisallow: /\nAllow: /$", false)
                ->assertSee("GPTBot\nDisallow: /\n\n", false);
            $this->get('https://shop.example/collection')->assertOk()->assertSee('content="index,follow"', false);
            $this->get('https://shop.example/collection?utm_source=test')->assertSee('content="noindex,nofollow"', false);
            config(['discovery.verified_origin' => null]);
            $this->get('/sitemap.xml')->assertDontSee('<loc>', false);
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_reporting_is_aggregate_only_and_protected_even_for_editors(): void
    {
        $published = $this->draft('global', ['referrals' => true, 'analytics' => 'G-MYSHOP123']);
        $this->publish($published);
        Auth::logout();
        $this->withHeader('Referer', 'https://www.google.com/search?q=private-phrase')
            ->get('/collection')->assertOk()->assertDontSee('G-MYSHOP123')->assertDontSee('private-phrase');
        $this->get('/bag')->assertOk();
        $this->get('/collection?q=private-phrase')->assertOk();
        $this->assertDatabaseCount('search_referrals', 1);
        $this->assertDatabaseHas('search_referrals', ['source' => 'Google', 'visits' => 1]);
        $staff = User::where('email', 'sales@butik.test')->firstOrFail();
        $role = DB::table('branch_user_roles')->where('user_id', $staff->id)->value('role_id');
        DB::table('role_permissions')->insert(['role_id' => $role, 'permission' => 'seo.manage', 'scope' => 'business']);
        $this->actingAs($staff)->get('/desk/discovery')->assertOk()->assertDontSee('G-MYSHOP123');
        $this->post('/desk/discovery', ['scope' => 'global', 'reason' => 'Not authorized', 'base_id' => $published, 'referrals' => false])
            ->assertForbidden();
        $this->post('/desk/discovery', ['scope' => 'home', 'base_id' => null, 'reason' => 'Draft', 'title' => 'Private revision'])
            ->assertSessionHasNoErrors();
        $id = DB::table('discovery_revisions')->max('id');
        $this->post("/desk/discovery/$id/publish")->assertForbidden();
        $this->get('/')->assertDontSee('Private revision');
    }

    public function test_health_review_flags_incomplete_catalogue_and_duplicate_search_text(): void
    {
        $product = DB::table('products')->where('slug', 'suit-black')->first();
        DB::table('product_media')->where('product_id', $product->id)->where('position', 0)->update(['alt' => '', 'url' => '/showroom/missing.png']);
        DB::table('products')->where('id', $product->id)->update(['fit' => null]);
        DB::table('branches')->update(['updated_at' => now()->subYears(2)]);
        foreach (['suits', 'shoes'] as $scope) {
            $this->publish($this->draft($scope, ['title' => 'Collection feature']));
        }
        $response = $this->get('/desk/discovery')->assertOk();
        $response->assertSee('Write alternative text')->assertSee('missing gallery file')->assertSee('Complete material')
            ->assertSee('Review contact details')->assertSee('title matches');
    }

    public function test_safe_error_pages_and_favicon_do_not_depend_on_debug_mode_or_a_fixed_mark(): void
    {
        config(['app.debug' => true]);
        $this->get('/no-public-page')->assertNotFound()->assertSee('Page not found')
            ->assertHeader('X-Robots-Tag')->assertDontSee('stack trace')->assertDontSee('Exception')->assertDontSee(base_path());
        $this->getJson('/no-public-page')->assertNotFound()->assertJsonStructure(['message'])->assertDontSee('trace');
        $this->get('/piece/unlisted')->assertNotFound()->assertSee('Page not found')->assertDontSee('application/ld+json');
        $this->actingAs(User::where('kind', 'customer')->firstOrFail())->get('/desk/discovery')
            ->assertForbidden()->assertSee('Access restricted')->assertDontSee('Exception');
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()])->get('/desk/discovery')->assertForbidden()
            ->assertJsonPath('component', 'Missing')->assertJsonPath('props.status', 403);
        $this->flushHeaders();
        DB::table('brand_versions')->insert(['user_id' => $this->owner->id, 'created_at' => now(), 'published_at' => now(),
            'data' => json_encode(['monogram' => 'NX', 'accent' => '#f3d1b4'])]);
        $this->get('/mark.svg')->assertOk()->assertSee('>NX</text>', false)->assertSee('#f3d1b4')
            ->assertHeader('Content-Type', 'image/svg+xml')->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
