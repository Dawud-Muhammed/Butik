<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Sales;
use App\Services\VisitCalendar;
use Database\Seeders\CommerceSeeder;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\StockSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    // Real commits are required so independent worker connections can observe one another.
    use DatabaseMigrations;

    /** Hold the same lock as the application until every worker is waiting in PostgreSQL. */
    private function compete(array $requests, callable $hold, string $expectedError, bool $advisory = false): void
    {
        $database = DB::connection();
        $env = [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'MAIL_MAILER' => 'array',
            'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'array',
            'DB_URL' => '', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => $database->getDatabaseName(),
            'DB_HOST' => $database->getConfig('host'), 'DB_PORT' => $database->getConfig('port'),
            'DB_USERNAME' => $database->getConfig('username'), 'DB_PASSWORD' => $database->getConfig('password'),
        ];
        $client = 'butik-race-'.Str::uuid();
        $workers = [];
        try {
            DB::transaction(function () use ($requests, $client, $env, $hold, $advisory, &$workers) {
                $hold();
                foreach ($requests as $request) {
                    $worker = new Process([PHP_BINARY, base_path('tests/Support/local-checkout-or-visit.php')], base_path(), $env);
                    $worker->setInput(json_encode([$client, ...$request], JSON_THROW_ON_ERROR));
                    $worker->start();
                    $workers[] = $worker;
                }
                $deadline = microtime(true) + 12;
                do {
                    foreach ($workers as $worker) {
                        if (! $worker->isRunning()) {
                            $this->fail('Early worker exit. '.$worker->getOutput().$worker->getErrorOutput());
                        }
                    }
                    DB::select('SELECT pg_stat_clear_snapshot()');
                    $blocked = DB::table('pg_stat_activity')->where('application_name', $client)
                        ->where('wait_event_type', 'Lock')
                        ->when($advisory, fn ($query) => $query->where('wait_event', 'advisory'))->count();
                    if ($blocked === count($workers)) {
                        return;
                    }
                    usleep(50000);
                } while (microtime(true) < $deadline);
                $this->fail('Workers did not reach the lock together.');
            });

            $outcomes = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                [$status, $errors] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
                if ($status === 422) {
                    $this->assertContains($expectedError, $errors);
                }
                $outcomes[] = $status;
            }
            $this->assertEqualsCanonicalizing([302, ...array_fill(1, count($workers) - 1, 422)], $outcomes);
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }
        }
    }

    public function test_real_requests_compete_for_the_last_unit_and_last_visit(): void
    {
        $this->seed([IdentitySeeder::class, StockSeeder::class, CommerceSeeder::class]);
        $branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $variant = DB::table('variants')->first();
        $customers = [User::where('kind', 'customer')->value('id'), User::factory()->create()->id];
        $owner = User::where('kind', 'owner')->value('id');
        $selection = ['branch_id' => $branch, 'variant_id' => $variant->id];
        $stock = DB::table('inventory')->where($selection);
        $stock->update(['physical' => 1]);
        $contact = ['branch_id' => $branch, 'name' => 'Test buyer', 'phone' => '+251912345678'];
        $cart = fn () => $contact + [
            'token' => (string) Str::uuid(), 'method' => 'pickup', 'items' => $variant->id.':1', 'total' => $variant->price,
        ];
        $this->compete([
            [$customers[0], '/checkout', $cart()],
            [$customers[1], '/checkout', $cart()],
            [$owner, '/desk/counter', $cart() + ['cashNow' => 1, 'releaseNow' => 1]],
        ], fn () => $stock->lockForUpdate()->first(), 'stock');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_lines', 1);
        $this->assertDatabaseCount('sale_requests', 1);
        $this->assertSame(1, DB::table('stock_movements')->where($selection)->where('type', 'reserve')->count());
        $counter = DB::table('orders')->value('kind') === 'counter';
        $this->assertDatabaseHas('inventory', $selection + ['physical' => $counter ? 0 : 1, 'reserved' => $counter ? 0 : 1, 'unavailable' => 0]);
        $this->assertSame((int) $counter, DB::table('stock_movements')->where($selection)->where('type', 'issue')->count());
        $this->assertSame($counter ? $variant->price : 0, (int) DB::table('payments')->sum('verified_amount'));

        $host = User::whereEmail('measurer@butik.test')->value('id');
        foreach (VisitCalendar::team($branch, 'measurement') as $staff) {
            if ($staff['id'] !== $host) {
                DB::table('appointment_blocks')->insert([
                    'branch_id' => $branch, 'staff_id' => $staff['id'], 'reason' => 'Away',
                    'starts_at' => '2027-02-01 05:00:00', 'ends_at' => '2027-02-01 08:00:00', 'created_at' => now(),
                ]);
            }
        }
        $this->compete(array_map(fn ($customer) => [$customer, '/book', $contact + [
            'request_key' => (string) Str::uuid(), 'starts' => '2027-02-01 09:00',
        ]], $customers), VisitCalendar::lock(...), 'visit');

        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('appointment_events', 1);
        $this->assertDatabaseHas('appointments', ['staff_id' => $host, 'starts_at' => '2027-02-01 06:00:00']);
    }

    public function test_waiting_money_writes_reread_published_currency_and_retired_destinations(): void
    {
        $this->seed(IdentitySeeder::class);
        $owner = User::where('kind', 'owner')->firstOrFail();
        $branch = DB::table('branches')->min('id');
        DB::table('branches')->update(['delivery_fee' => 0]);
        $this->actingAs($owner)->withSession(['branch_id' => $branch]);
        $this->post('/desk/settings', ['currency' => 'JPY', 'symbol' => '¥'])->assertSessionHasNoErrors();
        $version = DB::table('brand_versions')->max('id');

        // Both requests start while publication is still invisible to other connections.
        $this->compete([
            [$owner->id, '/desk/shifts', ['action' => 'open', 'amount' => 75], 'ETB.2'],
            [$owner->id, '/desk/shifts', ['action' => 'open', 'amount' => 50], 'JPY.0'],
        ], fn () => $this->post("/desk/settings/$version/publish")->assertSessionHasNoErrors(), 'currency', true);
        $this->assertDatabaseCount('shifts', 1);
        $this->assertDatabaseHas('shifts', ['currency' => 'JPY', 'precision' => 0, 'opening' => 50]);

        $this->post('/desk/payments', [
            'provider' => 'Example', 'account' => 'SAMPLE', 'holder' => 'Demo', 'requires_proof' => false,
        ])->assertSessionHasNoErrors();
        $id = DB::table('payment_accounts')->sole()->id;
        $buyer = User::where('kind', 'customer')->value('id');
        $order = Sales::open($branch, $buyer, 'retail', ['name' => 'Test', 'total' => 100, 'status' => 'accepted']);
        $retire = ['action' => 'retire', 'id' => $id, 'revision' => 1];
        $this->compete([
            [$owner->id, '/desk/payments', $retire, 'JPY.0'],
            [$buyer, "/orders/{$order->id}/proof", [
                'token' => (string) Str::uuid(), 'amount' => 100, 'reference' => 'SAMPLE-ONE',
                'paid_on' => '2027-02-01', 'account_id' => $id,
            ], 'JPY.0'],
        ], fn () => $this->post('/desk/payments', $retire)->assertSessionHasNoErrors(), 'order', true);
        $this->assertDatabaseHas('payment_accounts', ['id' => $id, 'active' => false, 'revision' => 2]);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('order_events', 1);
        $this->assertDatabaseCount('sale_requests', 0);
    }
}
