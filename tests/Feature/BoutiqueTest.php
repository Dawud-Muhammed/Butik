<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Desk;
use App\Services\Sales;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class BoutiqueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([IdentitySeeder::class, StockSeeder::class]);
        Storage::fake('public');
    }

    public function test_catalogue_availability_is_public_but_costs_and_hidden_items_are_not(): void
    {
        $page = json_decode(json_encode($this->get('/')->assertOk()->viewData('page')['props']), true);
        $this->assertCount(6, $page['products']);
        $this->assertCount(9, $page['looks']);
        $this->assertCount(2, $page['locations']);
        $this->assertFalse(isset($page['products'][0]['variants'][0]['cost']));
        foreach ($page['looks'] as $look) {
            $this->assertFileExists(public_path($look['image']));
        }
        DB::table('products')->where('slug', 'suit-black')->update(['status' => 'archived']);
        $this->get('/piece/suit-black')->assertNotFound();
        $this->assertCount(5, $this->get('/collection')->viewData('page')['props']['products']);
        $this->get('/book')->assertRedirect('/login');
        $this->get('/desk/settings')->assertRedirect('/staff/login');
    }

    public function test_drafts_are_private_restorable_and_receipt_branding_is_frozen(): void
    {
        $owner = User::where('kind', 'owner')->firstOrFail();
        $id = DB::table('branches')->min('id');
        $this->actingAs(User::where('kind', 'customer')->firstOrFail())->get('/desk/settings')->assertForbidden();
        $this->actingAs($owner);
        $draft = array_replace(Desk::brand(), ['name' => 'Habesha Studio', 'logo_upload' => UploadedFile::fake()->image('logo.png', 96, 96), 'hold_minutes' => 90, 'deposit_percent' => 35]);
        $this->post('/desk/settings', $draft)->assertSessionHasNoErrors();
        $version = DB::table('brand_versions')->max('id');
        $this->assertSame('Butik', Desk::brand()['name']);
        $this->post('/desk/settings/'.$version.'/publish')->assertSessionHasNoErrors();
        $live = Desk::brand();
        $this->assertSame('Habesha Studio', $live['name']);
        Storage::disk('public')->assertExists(substr($live['logo'], 9));
        $this->assertSame(90, $live['hold_minutes']);
        $this->assertSame(35, $live['deposit_percent']);
        $sale = Sales::open($id, null, 'counter', ['name' => 'Local buyer', 'phone' => '0911111111', 'method' => 'pickup', 'total' => 300000, 'status' => 'accepted']);
        $this->post('/desk/settings', array_replace($live, ['name' => 'New name', 'remove_logo' => 1]))->assertSessionHasNoErrors();
        $this->post('/desk/settings/'.DB::table('brand_versions')->max('id').'/publish')->assertSessionHasNoErrors();
        $this->assertSame('New name', Desk::brand()['name']);
        $this->assertNull(Desk::brand()['logo']);
        $this->assertSame($live['name'], json_decode(DB::table('orders')->find($sale->id)->receipt_header)->name);
        $this->assertSame($live['logo'], json_decode(DB::table('orders')->find($sale->id)->receipt_header)->logo);
        $this->post('/desk/settings/'.$version.'/publish')->assertSessionHasNoErrors();
        $this->assertSame($live, Desk::brand());
        $this->assertDatabaseCount('brand_versions', 3);
    }

    public function test_switching_branches_in_another_tab_blocks_stale_actions(): void
    {
        $ids = DB::table('branches')->orderBy('id')->pluck('id');
        $this->actingAs(User::where('kind', 'owner')->firstOrFail())->withSession(['branch_id' => $ids[0]]);
        $this->post('/desk/switch', ['branch_id' => $ids[1]])->assertRedirect('/desk')->assertSessionHas('branch_id', $ids[1]);
        $this->withHeader('X-Butik-Branch', (string) $ids[0])->post('/desk/settings', Desk::brand())->assertSessionHas('error');
        $this->assertDatabaseCount('brand_versions', 0);
    }
}
