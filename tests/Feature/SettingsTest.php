<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CurrencyCutover;
use App\Services\Money;
use App\Services\Sales;
use App\Services\Settings;
use App\Services\SettingsHistory;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): int
    {
        $this->seed(IdentitySeeder::class);
        $this->actingAs(User::where('kind', 'owner')->firstOrFail());

        return DB::table('branches')->min('id');
    }

    private function publish(array $fields, ?int $scope = null): int
    {
        $this->post('/desk/settings', $fields + ['revision' => SettingsHistory::token($scope), 'branch_id' => $scope])
            ->assertSessionHasNoErrors();
        $id = DB::table('brand_versions')->max('id');
        $this->post("/desk/settings/$id/publish", ['revision' => SettingsHistory::token($scope), 'branch_id' => $scope])
            ->assertSessionHasNoErrors();

        return $id;
    }

    public function test_setup_is_private_resumes_and_requires_new_owner_credentials_and_serialized_activation(): void
    {
        config(['identity.demo' => false, 'identity.owner_email' => 'admin@atelier.test', 'identity.owner_password' => 'Synthetic-initial-713']);
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('products', 0);
        $this->get('/')->assertRedirect('/staff/login');
        $this->get('/desk/setup')->assertRedirect('/staff/login');
        $this->post('/register')->assertForbidden();
        $this->post('/desk/setup', ['step' => 9, 'revision' => 1, 'ready' => true])->assertRedirect('/staff/login');
        $this->assertDatabaseHas('installations', ['step' => 1, 'revision' => 1, 'activated_at' => null]);
        $owner = User::firstOrFail();
        $this->actingAs($owner)->get('/desk')->assertRedirect('/desk/setup');
        $this->post('/desk/setup', ['step' => 9, 'revision' => 1])->assertSessionHasErrors('revision');
        $pass = ['current_password' => 'Synthetic-initial-713', 'password' => 'My-new-synthetic-key', 'password_confirmation' => 'My-new-synthetic-key'];
        $this->post('/desk/setup', $pass + ['step' => 1, 'revision' => 1])->assertRedirect('/desk/setup')->assertSessionHasNoErrors();
        $this->assertFalse(Hash::check('Synthetic-initial-713', $owner->fresh()->password));
        $this->post('/desk/setup', $pass + ['step' => 1, 'revision' => 1])->assertSessionHasErrors('revision');
        $this->get('/desk/setup')->assertOk()->assertDontSee($pass['password']);
        $data = [
            2 => ['name' => 'London Studio', 'email' => 'hello@atelier.test', 'phone' => '+447911123456'],
            3 => Settings::PRESETS['GB'],
            4 => ['branch_name' => 'Studio', 'branch_code' => 'W1', 'branch_address' => '18 Sample Street',
                'branch_phone' => '+447911123456', 'opens_at' => '10:30', 'closes_at' => '17:30', 'allow_pickup' => true,
                'allow_delivery' => false, 'closed_days' => [1], 'delivery_fee' => 0],
            5 => ['method' => 'wallet', 'provider' => 'Local example', 'holder' => 'Studio', 'account' => 'SAMPLE', 'tax_bps' => 2000],
            6 => ['deposit_percent' => 30, 'fitting_minutes' => 50],
            7 => ['typography' => 'classic'],
            8 => ['website' => 'https://atelier.test'],
            9 => ['ready' => true],
        ];
        foreach ($data as $i => $fields) {
            $this->post('/desk/setup', $fields + ['step' => $i, 'revision' => $i])->assertSessionHasNoErrors();
            if ($i === 5) {
                $this->assertStringNotContainsString('SAMPLE', DB::table('installations')->value('draft'));
                $this->assertDatabaseCount('payment_accounts', 0);
                $this->seed(DatabaseSeeder::class);
                $this->assertSame(6, $this->get('/desk/setup')->viewData('page')['props']['step']);
                $this->assertNotSame('London Studio', Settings::get()['name']);
            }
        }
        $this->get('/desk/setup')->assertNotFound();
        $this->post('/desk/setup', ['step' => 9, 'revision' => 9, 'ready' => true])->assertNotFound();
        $this->assertTrue(Settings::active());
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('brand_versions', 1);
        $this->assertDatabaseHas('payment_accounts', ['provider' => 'Local example', 'method' => 'wallet', 'account' => 'SAMPLE', 'currency' => 'GBP', 'precision' => 2]);
        $this->assertDatabaseHas('branches', ['code' => 'W1', 'name' => 'Studio']);
        $this->assertSame('GBP', Settings::get()['currency']);
        $this->assertSame(2000, Settings::get()['tax_bps']);
        $this->get('/')->assertOk()->assertSee('London Studio');
    }

    public function test_draft_media_is_private_concurrent_edit_is_rejected_and_history_cannot_restore_access(): void
    {
        $this->owner();
        Storage::fake('public');
        Storage::fake('local');
        $token = SettingsHistory::token(null);
        $this->post('/desk/settings', ['revision' => $token, 'name' => 'Atelier', 'logo_upload' => UploadedFile::fake()->image('logo.png')])->assertSessionHasNoErrors();
        $draft = DB::table('brand_versions')->first();
        $media = json_decode($draft->data)->logo;
        $this->assertStringStartsWith('/desk/settings/media/', $media);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->get('/')->assertDontSee('Atelier');
        $this->post('/desk/settings', ['revision' => $token, 'name' => 'Old tab'])->assertSessionHasErrors('revision');
        $this->post('/desk/settings/'.$draft->id.'/publish', ['revision' => SettingsHistory::token(null)])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('/storage/brand/', Settings::get()['logo']);
        $this->publish(['name' => 'Second', 'require_staff_otp' => true, 'cash_enabled' => false]);
        $this->post('/desk/settings/'.$draft->id.'/publish', ['revision' => SettingsHistory::token(null)])->assertSessionHasNoErrors();
        $this->assertTrue(Settings::get()['require_staff_otp']);
        $this->assertFalse(Settings::get()['cash_enabled']);
        $this->assertSame('Atelier', Settings::get()['name']);
        $this->assertDatabaseCount('brand_versions', 3);
        $this->assertDatabaseHas('audit_entries', ['action' => 'brand.restore']);
        $this->actingAs(User::where('kind', 'customer')->firstOrFail())->get($media)->assertForbidden();
        $this->post('/desk/settings/'.$draft->id.'/publish')->assertForbidden();
    }

    public function test_branch_overrides_inherit_reset_and_reject_wrong_branch_and_central_fields(): void
    {
        $branch = $this->owner();
        $this->withSession(['branch_id' => $branch]);
        $other = DB::table('branches')->max('id');
        $this->post('/desk/settings', ['branch_id' => $other, 'lead_minutes' => 15])->assertForbidden();
        $this->post('/desk/settings', ['branch_id' => $branch, 'currency' => 'JPY'])->assertForbidden();
        $this->publish(['lead_minutes' => 60, 'hold_minutes' => 90]);
        $this->publish(['lead_minutes' => 20], $branch);
        $this->assertSame(20, Settings::get($branch)['lead_minutes']);
        $this->assertSame(90, Settings::get($branch)['hold_minutes']);
        $this->assertSame(60, Settings::get($other)['lead_minutes']);
        $this->publish(['lead_minutes' => 45]);
        $this->assertSame(20, Settings::get($branch)['lead_minutes']);
        $this->publish(['inherit' => ['lead_minutes']], $branch);
        $this->assertSame(45, Settings::get($branch)['lead_minutes']);
    }

    public function test_currency_cutover_requires_replacement_prices_rechecks_stock_and_preserves_old_receipts(): void
    {
        $branch = $this->owner();
        $this->seed(StockSeeder::class);
        $old = Sales::open($branch, null, 'counter', ['name' => 'Test', 'total' => 100, 'status' => 'accepted']);
        $this->post('/desk/settings', ['currency' => 'JPY'])->assertSessionHasErrors('currency');
        DB::table('orders')->where('id', $old->id)->update(['status' => 'completed', 'paid' => 100, 'completed_at' => now()]);
        $this->post('/desk/settings', ['currency' => 'JPY'])->assertSessionHasErrors('currency');
        $plan = CurrencyCutover::preview();
        $request = ['currency' => 'JPY', 'symbol' => '¥', 'fingerprint' => $plan['fingerprint'], 'prices' => array_fill_keys(array_keys($plan['prices']), 2200)];
        $this->post('/desk/settings', $request)->assertSessionHasNoErrors();
        $id = DB::table('brand_versions')->max('id');
        DB::table('variants')->update(['cost' => 30]);
        $this->post("/desk/settings/$id/publish")->assertSessionHasErrors('currency');
        $this->assertSame('ETB', Settings::get()['currency']);
        $request['fingerprint'] = CurrencyCutover::preview()['fingerprint'];
        $this->publish($request);
        $this->assertSame(2200, DB::table('variants')->value('cost'));
        $this->assertSame(2200, DB::table('products')->value('price'));
        $this->assertSame(0, Settings::get()['precision']);
        $this->assertSame('ETB', json_decode(DB::table('orders')->find($old->id)->receipt_header)->currency);
        $this->assertSame('2,200 ¥', Money::format(2200));
    }

    public function test_accessible_colors_protected_values_and_regional_presets(): void
    {
        $branch = $this->owner();
        $this->post('/desk/settings', ['accent' => '#000000'])->assertSessionHasErrors('accent');
        $this->post('/desk/settings', ['website' => 'javascript:bad'])->assertSessionHasErrors('website');
        $this->post('/desk/settings', ['timezone' => 'GMT+77'])->assertSessionHasErrors('timezone');
        $this->post('/desk/settings', ['group' => '.', 'decimal' => '.'])->assertSessionHasErrors('decimal');
        DB::table('branches')->update(['delivery_fee' => 0]);
        foreach (Settings::PRESETS as $country => $values) {
            $this->publish($values);
            $this->assertSame($country, Settings::get($branch)['country']);
            $this->assertSame($values['timezone'], Settings::get($branch)['timezone']);
            $this->assertSame(2, Settings::get()['precision']);
        }
        $this->publish(['currency' => 'KWD', 'symbol' => 'KWD', 'promo_code' => 'PRIVATE', 'promo_bps' => 1000, 'tax_bps' => 500, 'tax_inclusive' => false]);
        $this->assertSame(3, Settings::get()['precision']);
        $this->assertSame('10.001 KWD', Money::format(Money::parse('10.001')));
        $this->assertSame(9450, Sales::totals(10000, DB::table('branches')->find($branch), false, 'PRIVATE')['total']);
        $this->assertArrayNotHasKey('promo_code', Settings::publicData());
        $this->get('/')->assertDontSee('PRIVATE')->assertDontSee('require_staff_otp');
    }

    public function test_outstanding_transfers_and_unreconciled_excess_block_cutover(): void
    {
        $branch = $this->owner();
        $order = Sales::open($branch, null, 'counter', [
            'name' => 'Receipt', 'total' => 10000, 'paid' => 10000, 'status' => 'completed',
            'completed_at' => now(), 'payment_help' => 'Please investigate.',
        ]);
        $payment = DB::table('payments')->insertGetId([
            'branch_id' => $branch, 'order_id' => $order->id, 'submitted_by' => auth()->id(), 'status' => 'verified',
            'provider' => 'Local test bank', 'amount' => 10100, 'verified_amount' => 10000, 'excess' => 100,
            'reference' => 'EXAMPLE', 'paid_on' => today(),
        ]);
        $this->assertCount(2, CurrencyCutover::preview()['blocked']);
        DB::table('orders')->where('id', $order->id)->update(['payment_help' => null]);
        $this->assertCount(1, CurrencyCutover::preview()['blocked']);
        DB::table('payment_reconciliations')->insert([
            'payment_id' => $payment, 'actor_id' => auth()->id(), 'created_at' => now(),
            'reference' => 'OUTBOUND', 'evidence' => 'fixture', 'mime' => 'image/png',
        ]);
        $this->assertSame([], CurrencyCutover::preview()['blocked']);
    }

    public function test_holidays_identify_conflicting_bookings_before_publication(): void
    {
        $branch = $this->owner();
        $day = today(Settings::get()['timezone'])->addDays(5);
        $visit = DB::table('appointments')->insertGetId([
            'branch_id' => $branch, 'name' => 'Synthetic customer', 'phone' => '12345678',
            'starts_at' => $day->copy()->setTime(11, 30)->utc(), 'ends_at' => $day->copy()->setTime(12, 15)->utc(),
        ]);
        $this->post('/desk/settings', ['holidays' => [$day->toDateString()]])->assertSessionHasNoErrors();
        $id = DB::table('brand_versions')->max('id');
        $this->post("/desk/settings/$id/publish")->assertSessionHasErrors('holidays');
        $this->assertStringContainsString('#'.$visit, session('errors')->first('holidays'));
        $this->assertSame([], Settings::get()['holidays']);
        DB::table('appointments')->where('id', $visit)->update(['status' => 'cancelled']);
        $this->post("/desk/settings/$id/publish")->assertSessionHasNoErrors();
        $this->assertSame([$day->toDateString()], Settings::get()['holidays']);
    }

    public function test_a_business_editor_needs_separate_financial_publish_and_restore_grants(): void
    {
        $branch = $this->owner();
        $id = $this->publish(['name' => 'First version']);
        $manager = User::whereEmail('manager@butik.test')->firstOrFail();
        $role = DB::table('branch_user_roles')->where('user_id', $manager->id)->where('branch_id', $branch)->value('role_id');
        $grant = fn ($key) => DB::table('role_permissions')->insertOrIgnore(['role_id' => $role, 'permission' => $key, 'scope' => 'Branch']);
        foreach (['business.view', 'brand.manage', 'business.edit'] as $key) {
            $grant($key);
        }
        $this->actingAs($manager)->withSession(['branch_id' => $branch]);
        $this->post('/desk/settings', ['tax_bps' => 500])->assertForbidden();
        $this->post('/desk/settings', ['name' => 'Second version'])->assertSessionHasNoErrors();
        $draft = DB::table('brand_versions')->max('id');
        $this->post("/desk/settings/$draft/publish")->assertForbidden();
        $grant('business.publish');
        $this->post("/desk/settings/$draft/publish")->assertSessionHasNoErrors();
        $this->post("/desk/settings/$id/publish")->assertForbidden();
        $this->assertSame('Second version', Settings::get()['name']);
    }

    public function test_payment_destinations_require_matching_branch_revision_and_original_currency(): void
    {
        $branch = $this->owner();
        $this->withSession(['branch_id' => $branch]);
        DB::table('branches')->update(['delivery_fee' => 0]);
        $data = ['provider' => 'Sample', 'holder' => 'Example', 'account' => 'SAMPLE'];
        $this->post('/desk/payments', $data)->assertSessionHasNoErrors();
        $id = DB::table('payment_accounts')->sole()->id;
        $retire = ['id' => $id, 'action' => 'retire', 'revision' => 1];
        $this->post('/desk/payments', ['id' => $id])->assertSessionHasErrors(['revision', 'action']);
        $this->withSession(['branch_id' => DB::table('branches')->max('id')])->post('/desk/payments', $retire)->assertNotFound();
        $this->withSession(['branch_id' => $branch])->post('/desk/payments', $retire)->assertSessionHasNoErrors();
        $activate = ['id' => $id, 'action' => 'activate', 'revision' => 2];
        $this->post('/desk/payments', $activate)->assertSessionHasNoErrors();
        $this->post('/desk/payments', $retire)->assertSessionHasErrors('order');
        $this->post('/desk/settings', ['currency' => 'JPY'])->assertSessionHasErrors('currency');
        $this->post('/desk/payments', ['revision' => 3] + $retire)->assertSessionHasNoErrors();
        $this->publish(['currency' => 'JPY', 'symbol' => '¥']);
        $this->post('/desk/payments', ['revision' => 4] + $activate)->assertSessionHasErrors('order');
        $this->assertDatabaseHas('payment_accounts', ['id' => $id, 'currency' => 'ETB', 'active' => false]);
        $this->post('/desk/payments', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payment_accounts', ['currency' => 'JPY', 'precision' => 0, 'active' => true]);
        $this->assertCount(1, json_decode(Sales::accounts($branch)));

        $this->withHeaders(['X-Inertia' => 'true', 'X-Butik-Branch' => $branch, 'X-Butik-Currency' => 'ETB.2'])
            ->post('/desk/shifts', ['action' => 'open', 'amount' => '10'])->assertRedirect('/desk')->assertSessionHas('error');
        $this->assertDatabaseCount('shifts', 0);
    }

    public function test_cash_never_enters_a_shift_in_another_currency(): void
    {
        $branch = $this->owner();
        $this->withSession(['branch_id' => $branch]);
        $order = Sales::open($branch, null, 'counter', ['name' => 'Test', 'total' => 100, 'status' => 'accepted']);
        $id = DB::table('shifts')->insertGetId([
            'branch_id' => $branch, 'user_id' => auth()->id(), 'opening' => 50, 'currency' => 'JPY', 'precision' => 0,
        ]);
        $this->post("/desk/orders/{$order->id}/cash", [
            'amount' => '1', 'verified' => 1, 'token' => (string) Str::uuid(),
        ])->assertSessionHasErrors('order');
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'paid' => 0]);
        $this->post('/desk/shifts', ['action' => 'close', 'id' => $id, 'amount' => '50.25'])->assertSessionHasErrors('amount');
        $this->post('/desk/shifts', ['action' => 'close', 'id' => $id, 'amount' => '50'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('shifts', ['counted' => 50, 'expected' => 50, 'currency' => 'JPY']);
    }
}
