<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Documents;
use App\Services\Sales;
use App\Services\SettingsHistory;
use App\Services\TailorBill;
use Database\Seeders\CommerceSeeder;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Database\Seeders\TailoringSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $owner;

    private int $branch;

    private int $variant;

    private int $price;

    private array $cart;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->seed([IdentitySeeder::class, StockSeeder::class, CommerceSeeder::class]);
        $this->customer = User::firstWhere('email', 'customer@butik.test');
        $this->owner = User::firstWhere('email', 'owner@butik.test');
        $this->branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $variant = DB::table('variants')->first();
        $this->variant = $variant->id;
        $this->price = $variant->price;
        $this->cart = ['branch_id' => $this->branch, 'items' => $this->variant.':1', 'method' => 'pickup', 'name' => 'Guest buyer', 'phone' => '+251912345678', 'total' => $this->price, 'token' => (string) Str::uuid()];
        $this->withSession(['branch_id' => $this->branch]);
    }

    private function checkout(): object
    {
        $this->actingAs($this->customer)->post('/checkout', $this->cart)->assertSessionHasNoErrors()->assertRedirect();

        return DB::table('orders')->latest('id')->first();
    }

    private function action(int $id, string $action, array $data = [], bool $staff = true)
    {
        return $this->actingAs($staff ? $this->owner : $this->customer)
            ->post(($staff ? '/desk' : '').'/orders/'.$id.'/'.$action, $data + ['token' => (string) Str::uuid()]);
    }

    private function screenshot(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sample.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aNxoAAAAASUVORK5CYII='));
    }

    private function proof(): array
    {
        return [
            'account_id' => DB::table('payment_accounts')->where('branch_id', $this->branch)->value('id'),
            'amount' => $this->price / 100, 'proof' => $this->screenshot(), 'reference' => 'TXN-001', 'paid_on' => now()->toDateString(),
        ];
    }

    public function test_transfer_is_private_reviewed_and_credited_exactly_once_and_pickup_code_is_single_use(): void
    {
        $o = $this->checkout();
        $this->checkout();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'reserved' => 1]);
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasErrors('order');
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasErrors('order');
        $this->assertDatabaseCount('payments', 1);
        $p = DB::table('payments')->first();
        $this->assertNotSame($this->screenshot()->get(), Storage::disk('local')->get($p->evidence));
        $this->get('/orders/'.$o->id.'/payment/'.$p->id)->assertOk()->assertHeader('content-type', 'image/png');
        $this->actingAs(User::factory()->create(['kind' => 'customer', 'active' => true]))->get('/orders/'.$o->id.'/payment/'.$p->id)->assertNotFound();
        $verify = ['payment_id' => $p->id, 'verified' => 1, 'amount' => $this->price / 100];
        $this->action($o->id, 'approve', $verify, false)->assertForbidden();
        $this->action($o->id, 'approve', $verify)->assertSessionHasNoErrors();
        $this->action($o->id, 'approve', $verify)->assertSessionHasErrors('order');
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'paid' => $this->price, 'status' => 'confirmed']);
        $this->action($o->id, 'prepare')->assertSessionHasNoErrors();
        $this->action($o->id, 'ready')->assertSessionHasNoErrors();
        $take = ['collector' => 'Brother', 'type' => 'proxy', 'verified' => '1'];
        $this->action($o->id, 'handover', $take + ['code' => 'wrong'])->assertSessionHasErrors('order');
        $this->action($o->id, 'handover', $take + ['code' => decrypt($o->pickup_code)])->assertSessionHasNoErrors();
        $this->action($o->id, 'handover', $take + ['code' => decrypt($o->pickup_code)])->assertSessionHasErrors('order');
        $this->assertDatabaseHas('orders', ['status' => 'completed', 'pickup_code' => null]);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'physical' => 7, 'reserved' => 0]);
        $this->cart['token'] = (string) Str::uuid();
        $second = $this->checkout();
        $this->action($second->id, 'accept')->assertSessionHasNoErrors();
        $this->action($second->id, 'proof', $this->proof(), false)->assertSessionHasErrors('order');
    }

    public function test_expiry_releases_unpaid_quote_but_preserves_pending_transfer(): void
    {
        $o = $this->checkout();
        $this->action($o->id, 'quote', ['reason' => 'Offer', 'amount' => '10.75'])->assertSessionHasNoErrors();
        $this->action($o->id, 'acceptQuote', ['total' => 1050], false)->assertSessionHasErrors('order');
        $this->action($o->id, 'acceptQuote', ['total' => 1075], false)->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $this->travel(2)->hours();
        Sales::expire();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'accepted']);
        $this->action($o->id, 'rejectProof', ['payment_id' => DB::table('payments')->value('id'), 'review' => 'Unreadable'])->assertSessionHasNoErrors();
        $this->travel(2)->hours();
        Sales::expire();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'expired']);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'reserved' => 0]);
    }

    public function test_counter_cash_and_quarantined_return_then_refund_do_not_duplicate(): void
    {
        $this->actingAs($this->owner)->post('/desk/shifts', ['action' => 'open', 'amount' => 100])->assertSessionHasNoErrors();
        $this->post('/desk/counter', $this->cart + ['cashNow' => 1, 'releaseNow' => 1])->assertSessionHasNoErrors();
        $o = DB::table('orders')->first();
        $this->assertSame('completed', $o->status);
        $this->assertDatabaseHas('payments', ['shift_id' => DB::table('shifts')->value('id'), 'verified_amount' => $this->price]);
        $ret = ['line_id' => DB::table('order_lines')->value('id'), 'reason' => 'Damaged', 'condition' => 'quarantine', 'received' => '1', 'quantity' => 1];
        $this->action($o->id, 'return', $ret)->assertSessionHasNoErrors();
        $this->action($o->id, 'return', $ret)->assertSessionHasErrors('order');
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'physical' => 8, 'unavailable' => 1]);
        $refund = ['reason' => 'Return', 'amount' => $this->price / 100];
        $this->action($o->id, 'requestRefund', $refund)->assertSessionHasNoErrors();
        $this->action($o->id, 'requestRefund', $refund)->assertSessionHasErrors('order');
        $refund['refund_id'] = DB::table('refunds')->value('id');
        $this->action($o->id, 'approveRefund', $refund)->assertSessionHasNoErrors();
        $this->action($o->id, 'payRefund', $refund + ['verified' => 1, 'reference' => 'REFUND1', 'proof' => $this->screenshot()])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'refunded' => $this->price]);
    }

    public function test_workshop_deposit_and_balance_while_ready(): void
    {
        $this->actingAs($this->owner);
        $id = TailorBill::create($this->branch, $this->customer->id, 'Made to order', '0900000000', 'ABC', 5000, 2000);
        $this->action($id, 'cash', ['amount' => 20, 'verified' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'confirmed']);
        $this->action($id, 'ready')->assertSessionHasErrors('order');
        TailorBill::ready($id);
        $this->action($id, 'cash', ['amount' => 31, 'verified' => 1])->assertSessionHasErrors('order');
        $this->action($id, 'cash', ['amount' => 30, 'verified' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $id, 'status' => 'ready', 'paid' => 5000]);
    }

    public function test_interrupted_transfer_pauses_expiry_until_report_is_resolved_and_other_branches_cannot_access(): void
    {
        $o = $this->checkout();
        $this->get('/orders')->assertOk();
        $this->get('/orders/'.$o->id)->assertOk();
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->action($o->id, 'reportTransfer', ['reason' => 'Lost reference'], false)->assertSessionHasNoErrors();
        $this->travel(3)->hours();
        Sales::expire();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'status' => 'accepted', 'expires_at' => null]);
        $this->action($o->id, 'cash', ['amount' => 10, 'verified' => 1])->assertSessionHasErrors('order');
        $this->get('/desk/orders?review=1')->assertOk();
        $this->get('/desk/orders/'.$o->id)->assertOk();
        $this->action($o->id, 'resolveTransfer', ['reason' => 'Reference recovered. Submit proof.', 'verified' => 1])->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $other = DB::table('branches')->where('id', '!=', $this->branch)->value('id');
        $this->actingAs($this->owner)->withSession(['branch_id' => $other])->get('/desk/orders/'.$o->id)->assertNotFound();
    }

    public function test_stale_price_and_insufficient_stock_roll_back_and_walk_in_tracking_is_signed(): void
    {
        $this->actingAs($this->customer)->post('/checkout', ['total' => 1] + $this->cart)->assertSessionHasErrors('order');
        $this->post('/checkout', ['items' => $this->variant.':99', 'total' => 99 * $this->price] + $this->cart)->assertSessionHasErrors('stock');
        $this->assertDatabaseCount('orders', 0);
        $this->actingAs($this->owner)->post('/desk/counter', $this->cart)->assertSessionHasNoErrors();
        $o = DB::table('orders')->first();
        $this->get('/desk/orders/'.$o->id)->assertOk();
        $url = URL::temporarySignedRoute('order.track', now()->addHour(), ['order' => $o->id]);
        $this->get($url)->assertOk()->assertDontSee($o->phone);
        $this->get('/track/'.$o->id)->assertForbidden();
    }

    public function test_checkout_redirects_back_to_original_lines_and_branch_after_sign_in(): void
    {
        $path = '/checkout?items='.$this->variant.':1&branch='.$this->branch;
        $this->get($path)->assertRedirect('/login')->assertSessionHas('url.intended');
        $this->get('/login')->assertOk();
        $response = $this->post('/login', ['email' => $this->customer->email, 'password' => config('identity.demo_password')])->assertSessionHasNoErrors()->assertRedirect();
        $url = $response->headers->get('Location');
        $this->assertSame('/checkout', parse_url($url, PHP_URL_PATH));
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame($this->variant.':1', $query['items']);
        $this->assertSame((string) $this->branch, $query['branch']);
        $this->get($url)->assertOk();
    }

    public function test_published_payment_window_applies_to_acceptance_quote_counter_and_correction(): void
    {
        $this->freezeTime();
        DB::table('brand_versions')->insert(['user_id' => $this->owner->id, 'data' => json_encode(['hold_minutes' => 27]), 'created_at' => now(), 'published_at' => now()]);
        $expected = now()->addMinutes(27)->toDateTimeString();
        $o = $this->checkout();
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'expires_at' => $expected]);
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'expires_at' => null]);
        $this->action($o->id, 'correctProof', ['payment_id' => DB::table('payments')->value('id'), 'review' => 'Unreadable'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'expires_at' => $expected]);
        $this->cart['token'] = (string) Str::uuid();
        $quoted = $this->checkout();
        $this->action($quoted->id, 'quote', ['reason' => 'Offer', 'amount' => '10.75'])->assertSessionHasNoErrors();
        $this->action($quoted->id, 'acceptQuote', ['total' => 1075], false)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $quoted->id, 'expires_at' => $expected]);
        $this->actingAs($this->owner)->post('/desk/counter', $this->cart)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['kind' => 'counter', 'expires_at' => $expected]);
    }

    public function test_wishlist_survives_sign_in_and_is_private_and_removable(): void
    {
        $item = DB::table('variants')->find($this->variant)->product_id;
        $path = '/wishlist/'.$item;
        $this->postJson($path, ['saved' => true])->assertOk();
        $this->postJson($path, ['saved' => true])->assertOk();
        $this->get('/login?next=/wishlist')->assertOk();
        $this->post('/login', ['email' => $this->customer->email, 'password' => config('identity.demo_password')])->assertRedirect('/wishlist');
        $this->assertDatabaseCount('saved_products', 1);
        $this->withSession(['locale' => 'am'])->get('/wishlist')->assertSee('lang="en"', false)
            ->assertInertia(fn ($page) => $page->where('saved', [$item])->missing('locale'));
        $other = User::factory()->create(['name' => 'Zoë Çelik', 'kind' => 'customer', 'active' => true])->refresh();
        $this->actingAs($other)->get('/wishlist')->assertInertia(fn ($page) => $page->where('saved', [])->where('user.name', $other->name));
        $this->postJson($path, ['saved' => false])->assertOk();
        $this->assertDatabaseCount('saved_products', 1);
        $this->actingAs($this->customer)->postJson($path, ['saved' => false])->assertOk();
        $this->assertDatabaseCount('saved_products', 0);
    }

    public function test_bag_rechecks_price_branch_stock_and_publication_before_adding(): void
    {
        $line = ['id' => $this->variant, 'qty' => 1, 'branch' => $this->branch, 'price' => $this->price];
        $this->postJson('/bag/check', $line)->assertOk()->assertJsonStructure(['sku']);
        $this->postJson('/bag/check', ['price' => 1] + $line)->assertUnprocessable();
        $this->postJson('/bag/check', ['qty' => 90] + $line)->assertUnprocessable();
        DB::table('inventory')->where('branch_id', $this->branch)->where('variant_id', $this->variant)->update(['enabled' => false]);
        $this->postJson('/bag/check', $line)->assertUnprocessable();
        DB::table('products')->where('id', DB::table('variants')->find($this->variant)->product_id)->update(['status' => 'archived']);
        $this->postJson('/bag/check', ['branch' => 0] + $line)->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_corrected_partial_payment_excess_reconciliation_and_frozen_private_receipts(): void
    {
        $o = $this->checkout();
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasNoErrors();
        $id = DB::table('payments')->value('id');
        $this->action($o->id, 'correctProof', ['payment_id' => $id, 'review' => 'Please include the full reference.'])->assertSessionHasNoErrors();
        $this->action($o->id, 'proof', ['amount' => '1'] + $this->proof(), false)->assertSessionHasNoErrors();
        $this->action($o->id, 'approve', ['verified' => 1, 'amount' => '1', 'payment_id' => DB::table('payments')->max('id')])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'paid' => 100, 'status' => 'accepted', 'expires_at' => null]);
        $this->action($o->id, 'proof', $this->proof(), false)->assertSessionHasErrors('order');
        $this->action($o->id, 'proof', ['reference' => 'BALANCE-987'] + $this->proof(), false)->assertSessionHasNoErrors();
        $payment = DB::table('payments')->max('id');
        $this->action($o->id, 'approve', ['verified' => 1, 'review' => 'Statement shows an excess', 'amount' => intdiv($this->price, 100), 'payment_id' => $payment])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payments', ['id' => $payment, 'excess' => 100]);
        $this->assertDatabaseHas('payments', ['id' => $id, 'status' => 'correction']);
        $data = ['verified' => 1, 'payment_id' => $payment, 'reference' => 'OUT-001'];
        $this->action($o->id, 'reconcile', $data + ['proof' => $this->screenshot()])->assertSessionHasNoErrors();
        $this->action($o->id, 'reconcile', $data + ['proof' => $this->screenshot()])->assertSessionHasErrors('order');
        $this->assertDatabaseCount('payment_reconciliations', 1);
        $this->assertDatabaseHas('orders', ['id' => $o->id, 'paid' => $this->price, 'refunded' => 0]);
        $receipt = DB::table('issued_documents')->where('kind', 'Payment receipt')->orderBy('id')->first();
        $url = '/documents/'.$receipt->id;
        $this->actingAs($this->customer)->get($url)->assertOk()->assertSee($receipt->number)->assertSee('Payment receipt')->assertSee('ETB')->assertDontSee('BALANCE-987')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->actingAs(User::factory()->create(['kind' => 'customer', 'active' => true]))->get($url)->assertNotFound();
    }

    public function test_equal_price_exchange_reverses_one_unit_and_blocks_double_credit(): void
    {
        $this->actingAs($this->owner)->post('/desk/counter', $this->cart + ['cashNow' => 1, 'releaseNow' => 1])->assertSessionHasNoErrors();
        $o = DB::table('orders')->first();
        $other = DB::table('variants')->where('id', '!=', $this->variant)->where('price', $this->price)->value('id');
        $this->assertNotNull($other);
        $return = ['exchange' => $other, 'line_id' => DB::table('order_lines')->value('id'), 'reason' => 'Size change', 'condition' => 'resellable', 'received' => 1, 'quantity' => 1];
        $this->action($o->id, 'return', $return)->assertSessionHasNoErrors();
        $this->action($o->id, 'return', $return)->assertSessionHasErrors('order');
        $this->action($o->id, 'requestRefund', ['amount' => 1, 'reason' => 'Second claim'])->assertSessionHasErrors('order');
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $this->variant, 'physical' => 8]);
        $this->assertDatabaseHas('inventory', ['branch_id' => $this->branch, 'variant_id' => $other, 'physical' => 7, 'reserved' => 0]);
        $this->assertDatabaseCount('order_returns', 1);
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_ticket_can_reference_a_separate_paid_purchase_without_rebilling(): void
    {
        $this->seed(TailoringSeeder::class);
        $o = $this->checkout();
        $this->action($o->id, 'accept')->assertSessionHasNoErrors();
        $this->action($o->id, 'cash', ['verified' => 1, 'amount' => intdiv($this->price, 100)])->assertSessionHasNoErrors();
        $form = ['name' => $this->customer->name, 'wearer' => 'Alex', 'payer' => 'Parent', 'phone' => $this->customer->phone, 'email' => $this->customer->email,
            'pieces' => ['Jacket'], 'link' => 1, 'contact' => 'Phone', 'present' => 1, 'measurer_id' => $this->owner->id, 'intake_key' => (string) Str::uuid(), 'stock_order' => $o->number];
        $this->post('/desk/tailoring', $form)->assertSessionHasErrors('stock_consent');
        $form['stock_consent'] = 1;
        $this->post('/desk/tailoring', ['email' => null] + $form)->assertSessionHasErrors();
        $this->post('/desk/tailoring', $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('jobs', ['stock_order_id' => $o->id, 'order_id' => null, 'wearer' => 'Alex', 'payer' => 'Parent']);
        $this->assertDatabaseCount('orders', 1);
    }

    private function publishBranchTerms(array $settings): void
    {
        $this->actingAs($this->owner)->post('/desk/settings', $settings + [
            'revision' => SettingsHistory::token($this->branch), 'branch_id' => $this->branch,
        ])->assertSessionHasNoErrors();
        $revision = DB::table('brand_versions')->max('id');
        $this->post("/desk/settings/$revision/publish", [
            'revision' => SettingsHistory::token($this->branch), 'branch_id' => $this->branch,
        ])->assertSessionHasNoErrors();
    }

    public function test_delivery_areas_are_scoped_validated_priced_and_preserved_on_documents(): void
    {
        $this->actingAs($this->owner)->post('/desk/settings', [
            'revision' => SettingsHistory::token($this->branch), 'branch_id' => $this->branch, 'delivery_areas' => "East\neast",
        ])->assertSessionHasErrors('delivery_areas');
        $this->publishBranchTerms([
            'delivery_areas' => "East bank\n  West bank ", 'receipt_heading' => 'Personal collection', 'footer' => 'Original footer',
            'tax_bps' => 1000, 'tax_inclusive' => false, 'free_delivery' => $this->price + 1,
        ]);
        $this->actingAs($this->customer)->get('/checkout?items='.$this->cart['items'])->assertOk()->assertSee('East bank');
        $fee = DB::table('branches')->find($this->branch)->delivery_fee;
        $total = $this->price + $fee;
        $tax = (int) round($total / 10);
        $this->cart = ['method' => 'delivery', 'address' => 'Shop 14', 'total' => $total + $tax] + $this->cart;
        $this->post('/checkout', $this->cart)->assertSessionHasErrors('delivery_area');
        $this->post('/checkout', ['delivery_area' => 'Wrong branch'] + $this->cart)->assertSessionHasErrors('delivery_area');
        $this->postJson('/checkout/total', ['delivery' => true] + $this->cart)->assertJsonValidationErrors('delivery_area');
        $this->cart['delivery_area'] = 'West bank';
        $this->postJson('/checkout/total', ['delivery' => true] + $this->cart)->assertOk()->assertJson([
            'subtotal' => $this->price, 'fee' => $fee, 'tax' => $tax, 'total' => $total + $tax, 'discount' => 0,
        ]);
        $this->post('/checkout', ['total' => $this->price] + $this->cart)->assertSessionHasErrors('order');
        $this->assertDatabaseCount('orders', 0);
        $order = $this->checkout();
        $this->assertSame('West bank', Sales::terms($order)['delivery_area']);
        $this->publishBranchTerms(['delivery_areas' => '', 'receipt_heading' => 'Another heading', 'footer' => 'New footer', 'free_delivery' => $this->price]);
        $this->actingAs($this->customer)->postJson('/checkout/total', [
            'delivery' => true, 'items' => $this->cart['items'], 'branch_id' => $this->branch,
        ])->assertOk()->assertJson(['fee' => 0]);
        Documents::order($order, 'Order summary');
        $doc = DB::table('issued_documents')->where('order_id', $order->id)->latest('id')->first();
        $this->get('/documents/'.$doc->id)->assertOk()->assertSee('West bank')->assertSee('Personal collection')
            ->assertSee('Original footer')->assertDontSee('Another heading')->assertDontSee('New footer');
    }

    public function test_disabled_exchange_policy_is_frozen_but_regular_returns_remain_available(): void
    {
        $this->publishBranchTerms(['exchanges_enabled' => false]);
        $this->post('/desk/counter', $this->cart + ['cashNow' => 1, 'releaseNow' => 1])->assertSessionHasNoErrors();
        $order = DB::table('orders')->sole();
        $this->publishBranchTerms(['exchanges_enabled' => true]);
        $other = DB::table('variants')->where('id', '!=', $this->variant)->where('price', $this->price)->value('id');
        $this->assertNotNull($other);
        $return = ['line_id' => DB::table('order_lines')->value('id'), 'reason' => 'Wrong size', 'condition' => 'resellable', 'received' => 1, 'quantity' => 1];
        $this->get('/desk/orders/'.$order->id)->assertOk()->assertInertia(fn ($page) => $page->where('exchanges', []));
        $this->action($order->id, 'return', ['exchange' => $other] + $return)->assertSessionHasErrors('order');
        $this->assertDatabaseCount('order_returns', 0);
        $this->action($order->id, 'return', $return)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('order_returns', ['order_id' => $order->id, 'exchange_id' => null]);
    }
}
