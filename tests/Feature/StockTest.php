<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Stock;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class StockTest extends TestCase
{
    use RefreshDatabase;

    private int $from;

    private int $to;

    private int $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed([IdentitySeeder::class, StockSeeder::class]);
        [$this->from,$this->to] = DB::table('branches')->orderBy('id')->pluck('id')->all();
        $this->variant = DB::table('variants')->where('sku', 'SUIT-BLACK-48')->value('id');
        $this->actingAs(User::where('kind', 'owner')->firstOrFail())->withSession(['branch_id' => $this->from]);
    }

    private function act(string $action, array $fields = [], ?int $branch = null)
    {
        $b = $branch ?? $this->from;

        return $this->withSession(['branch_id' => $b])->from('/desk/stock')->post('/desk/stock', $fields + [
            'action' => $action, 'branch' => $b, 'variant' => $this->variant, 'token' => (string) Str::uuid(), 'reason' => 'Counted on arrival',
        ]);
    }

    private function balance(int $branch, int $physical, int $reserved = 0, int $unavailable = 0): void
    {
        $this->assertDatabaseHas('inventory', ['branch_id' => $branch, 'variant_id' => $this->variant] + compact('physical', 'reserved', 'unavailable'));
    }

    public function test_last_unit_goes_to_one_order_and_handoff_is_idempotent(): void
    {
        Stock::reserve($this->from, $this->variant, 8, 'A');
        Stock::reserve($this->from, $this->variant, 8, 'A');
        $this->balance($this->from, 8, 8);
        try {
            Stock::reserve($this->from, $this->variant, 1, 'B');
            $this->fail('Oversold');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('stock', $e->errors());
        }
        Stock::issue($this->from, $this->variant, 8, 'A');
        Stock::issue($this->from, $this->variant, 8, 'A');
        $this->balance($this->from, 0);
        $this->balance($this->to, 8);
        $this->expectException(ValidationException::class);
        Stock::release($this->from, $this->variant, 8, 'A');
    }

    public function test_partial_branch_transfer_moves_only_accepted_stock_and_tracks_recovery(): void
    {
        $this->get('/desk/stock')->assertOk();
        $this->act('request', ['quantity' => 3, 'destination' => $this->to])->assertSessionHasNoErrors();
        $data = ['id' => DB::table('stock_transfers')->value('id')];
        $this->act('authorize', $data)->assertSessionHasNoErrors();
        $this->balance($this->from, 8, 3);
        $this->act('dispatch', $data)->assertSessionHasNoErrors();
        $this->balance($this->from, 5);
        $this->act('receive_transfer', $data + ['quantity' => 3])->assertNotFound();
        $this->act('receive_transfer', $data + ['quantity' => 2], $this->to)->assertSessionHasNoErrors();
        $this->balance($this->to, 10);
        $this->act('receive_transfer', $data + ['quantity' => 2], $this->to)->assertSessionHasErrors('stock');
        $this->act('resolve', $data + ['resolution' => 'recovered'])->assertSessionHasNoErrors();
        $this->balance($this->from, 6);
        $this->assertDatabaseHas('stock_transfers', $data + ['status' => 'resolved']);
    }

    public function test_duplicate_receipt_and_stale_count_do_not_adjust_stock(): void
    {
        $this->act('count', ['quantity' => 7])->assertSessionHasNoErrors();
        $id = DB::table('stock_adjustments')->value('id');
        $receipt = ['quantity' => 2, 'reference' => 'Invoice 201'];
        $this->act('receive', $receipt)->assertSessionHasNoErrors();
        $this->act('receive', $receipt)->assertSessionHasErrors('stock');
        $this->act('approve', compact('id'))->assertSessionHasErrors('stock');
        $this->act('decline', compact('id'))->assertSessionHasNoErrors();
        $this->balance($this->from, 10);
        $this->act('damage', ['quantity' => 4])->assertSessionHasNoErrors();
        $this->balance($this->from, 10, 0, 4);
        $this->act('restore', ['quantity' => 5])->assertSessionHasErrors('stock');
        $this->act('restore', ['quantity' => 1])->assertSessionHasNoErrors();
        $this->balance($this->from, 10, 0, 3);
    }

    public function test_stockkeeper_cannot_approve_or_publish_and_customers_cannot_read_ledger(): void
    {
        $this->actingAs(User::where('email', 'stock@butik.test')->firstOrFail());
        $this->act('count', ['quantity' => 7])->assertSessionHasNoErrors();
        $id = DB::table('stock_adjustments')->value('id');
        $this->act('approve', compact('id'))->assertForbidden();
        $this->post('/desk/products/1/state', ['status' => 'published'])->assertForbidden();
        $this->actingAs(User::where('kind', 'customer')->firstOrFail())->get('/desk/stock')->assertForbidden();
    }

    public function test_draft_needs_photograph_to_publish_and_archiving_preserves_sizes(): void
    {
        $this->get('/desk/products')->assertOk();
        $this->post('/desk/products/save', [
            'name' => 'Brogue', 'slug' => 'brogue', 'description' => 'Polished black leather', 'category' => 'shoe', 'price' => 450000,
            'size_system' => 'EU', 'variants' => [['sku' => 'BRO-41', 'size' => '41', 'active' => true, 'price' => 450000]],
        ])->assertSessionHasNoErrors();
        $id = DB::table('products')->where('slug', 'brogue')->value('id');
        $path = '/desk/products/'.$id.'/state';
        $this->post($path, ['status' => 'published'])->assertSessionHasErrors('stock');
        Storage::fake('public');
        Storage::fake('local');
        $this->post('/desk/products/'.$id.'/media', ['gallery' => [
            ['alt' => 'Brogue', 'photo' => UploadedFile::fake()->image('new.png', 275, 420)],
        ]])->assertSessionHasNoErrors();
        $added = DB::table('product_media')->where('product_id', $id)->first();
        Storage::disk('local')->assertExists('pending-catalog/'.basename($added->url));
        Storage::disk('public')->assertMissing('catalog/'.basename($added->url));
        $this->get($added->url)->assertOk()->assertHeader('X-Robots-Tag');
        $this->get('/piece/brogue')->assertNotFound();
        $this->post('/desk/products/'.$id.'/media', ['gallery' => [
            ['alt' => 'Polished brogue', 'id' => $added->id],
        ]])->assertSessionHasNoErrors();
        $this->post($path, ['status' => 'published'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $id, 'status' => 'published']);
        $photo = DB::table('product_media')->where('product_id', $id)->first();
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $photo->url));
        $this->get('/piece/brogue')->assertOk()->assertSee('Polished brogue');
        $this->post($path, ['status' => 'archived'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('variants', ['product_id' => $id, 'sku' => 'BRO-41']);
    }

    public function test_receiving_damaged_stock_never_makes_it_sellable(): void
    {
        $receipt = ['quantity' => 9, 'reference' => 'Invoice 991', 'unit_cost' => 390000, 'damaged' => 3, 'token' => (string) Str::uuid()];
        $this->act('receive', $receipt)->assertSessionHasNoErrors();
        $this->act('receive', $receipt)->assertSessionHasNoErrors();
        $this->balance($this->from, 17, 0, 3);
        $this->assertDatabaseHas('stock_movements', ['type' => 'receive', 'unit_cost' => 390000, 'reference' => 'Invoice 991']);
        $this->expectException(ValidationException::class);
        Stock::reserve($this->from, $this->variant, 15, 'C');
    }

    public function test_showroom_cannot_link_wrong_categories_and_can_disable_a_pair(): void
    {
        $this->assertDatabaseCount('products', 6);
        $this->assertDatabaseCount('variants', 18);
        $this->assertDatabaseCount('showroom_looks', 9);
        $form = ['suit' => 'blue', 'shoe' => 'gold', 'enabled' => false,
            'suit_id' => DB::table('products')->where('slug', 'suit-blue')->value('id'),
            'shoe_id' => DB::table('products')->where('slug', 'shoe-gold')->value('id')];
        $this->post('/desk/products/look', $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('showroom_looks', ['suit' => 'blue', 'shoe' => 'gold', 'enabled' => false]);
        $form['suit_id'] = $form['shoe_id'];
        $this->post('/desk/products/look', $form)->assertSessionHasErrors('stock');
    }
}
