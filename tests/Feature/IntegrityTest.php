<?php

namespace Tests\Feature;

use App\Jobs\SendNotice;
use App\Models\User;
use App\Notifications\AccountMessage;
use App\Services\Access;
use App\Services\Desk;
use App\Services\Sales;
use App\Services\Settings;
use Database\Seeders\AdminGrantSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\IdentitySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class IntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        Notification::fake();
        $this->seed(IdentitySeeder::class);
        $this->actingAs($this->user('owner'))->withSession(['branch_id' => $this->branch()]);
    }

    private function branch(string $code = 'BDR'): int
    {
        return DB::table('branches')->where('code', $code)->value('id');
    }

    private function user(string $alias): User
    {
        return User::whereEmail($alias.'@butik.test')->firstOrFail();
    }

    /** Roll back to a savepoint so the next check runs on the same set of fixtures. */
    private function rejected(callable $mutation, string $sqlstate = '23514'): void
    {
        try {
            DB::transaction($mutation);
            $this->fail('The database allowed a prohibited mutation.');
        } catch (QueryException $e) {
            $this->assertSame($sqlstate, $e->getCode());
        }
    }

    public function test_postgres_enforces_history_balances_ownership_and_last_admin_even_for_direct_writes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = auth()->id();
        $this->rejected(fn () => DB::table('users')->where('id', $owner)->update(['active' => false]));
        $this->rejected(fn () => DB::table('inventory')->update(['reserved' => 5000]));
        $this->rejected(fn () => DB::table('stock_movements')->update(['quantity' => 0]));
        $this->rejected(fn () => DB::table('payments')->where('status', 'verified')->delete());
        $this->rejected(fn () => DB::table('order_events')->update(['message' => 'tampered']));
        $this->rejected(fn () => DB::table('measurement_sets')->update(['payload' => 'tampered']));
        $this->rejected(fn () => DB::table('tailor_quotes')->delete());
        Desk::audit('fixture.saved', 'fixture', 1);
        $this->rejected(fn () => DB::table('audit_entries')->delete());
        $job = DB::table('jobs')->first();
        $other = DB::table('jobs')->where('id', '<>', $job->id)->first();
        $this->rejected(fn () => DB::table('jobs')->where('id', $job->id)->update(['measurement_id' => $other->measurement_id]), '23503');
        $this->rejected(fn () => DB::table('jobs')->where('id', $job->id)->update(['quote_id' => $other->quote_id]), '23503');
        $this->rejected(fn () => DB::table('appointments')->update(['job_id' => 99999999]), '23503');
        $this->assertDatabaseCount('payments', 3);
        $this->assertSame('UTC', DB::selectOne('SHOW TIMEZONE')->TimeZone);
    }

    public function test_admin_grants_include_future_permissions_without_restoring_revoked_custom_grants(): void
    {
        $admin = DB::table('roles')->where('protected', true)->value('id');
        $custom = DB::table('roles')->where('template', 'Sales associate')->value('id');
        DB::table('role_permissions')->where('role_id', $custom)->where('permission', 'branches.view')->delete();
        DB::table('permissions')->insert(['key' => 'future.sample', 'scope' => 'business', 'label' => 'Future']);
        $this->seed([AdminGrantSeeder::class, IdentitySeeder::class]);
        $this->assertDatabaseHas('role_permissions', ['role_id' => $admin, 'permission' => 'future.sample']);
        $this->assertDatabaseMissing('role_permissions', ['role_id' => $custom, 'permission' => 'branches.view']);
        $this->assertSame(DB::table('permissions')->count(), DB::table('role_permissions')->where('role_id', $admin)->count());
        $this->assertFalse(Access::needsOtp($this->user('sales')));
        DB::table('brand_versions')->insert(['user_id' => auth()->id(), 'created_at' => now(), 'published_at' => now(),
            'data' => json_encode(['require_staff_otp' => true])]);
        Settings::forget();
        $this->assertTrue(Access::needsOtp($this->user('sales')));
    }

    public function test_resend_revokes_the_first_token_and_renews_the_24_hour_window_once(): void
    {
        $this->freezeTime();
        $data = [
            'name' => 'New staff', 'phone' => '+251900012345', 'email' => 'new.person@example.test',
            'grants' => [$this->branch() => [DB::table('roles')->where('template', 'Measurer')->value('id')]],
        ];
        $this->post('/desk/team/invite', $data)->assertSessionHasNoErrors();
        $first = DB::table('staff_invitations')->first();
        $this->post('/desk/team/invite', $data)->assertSessionHasErrors('team');
        $this->travel(3)->hours();
        $this->post('/desk/team/invitations/'.$first->id.'/resend')->assertSessionHasNoErrors();
        $replacement = DB::table('staff_invitations')->first();
        $this->assertNotSame($first->digest, $replacement->digest);
        $this->assertSame(now()->addHours(24)->toDateTimeString(), $replacement->expires_at);
        $paths = [];
        Notification::assertSentOnDemand(AccountMessage::class, function ($notification) use (&$paths) {
            $paths[] = parse_url($notification->url, PHP_URL_PATH);

            return true;
        });
        $this->assertCount(2, $paths);
        $this->post('/logout');
        $pass = ['password' => 'Synthetic-Data123', 'password_confirmation' => 'Synthetic-Data123'];
        $this->post($paths[0], $pass)->assertSessionHasErrors('team');
        $this->post($paths[1], $pass)->assertSessionHasNoErrors()->assertRedirect('/staff/login');
        $this->post($paths[1], $pass)->assertSessionHasErrors('team');
    }

    public function test_assignment_notices_are_reauthorized_when_a_job_moves_or_access_is_revoked(): void
    {
        $branch = $this->branch();
        $previous = $this->user('measurer');
        $replacement = $this->user('owner');
        $job = DB::table('jobs')->insertGetId([
            'number' => 'TEST-REASSIGN', 'branch_id' => $branch, 'measurer_id' => $previous->id,
            'intake_key' => Str::uuid(), 'wearer' => 'Test', 'name' => 'Test', 'contact' => 'phone', 'phone' => '000',
        ]);
        Desk::notify($previous->id, 'Assignment', 'Test', '/desk/tailoring/'.$job, $branch, 'measurements.record');
        $notice = DB::table('notices')->latest('id')->first();
        $this->assertTrue(Access::canDeliverNotice($previous, $notice));
        $url = '/desk/team/jobs/'.$job.'/measurer';
        $form = ['measurer_id' => $replacement->id, 'revision' => 1, 'reason' => 'Coverage'];
        $this->withSession(['branch_id' => $this->branch('ADD')])->post($url, $form)->assertNotFound();
        $this->withSession(['branch_id' => $branch])->post($url, $form)->assertSessionHasNoErrors();
        $this->post($url, $form)->assertSessionHasErrors('team');
        $this->assertFalse(Access::canDeliverNotice($previous, $notice));
        (new SendNotice($notice->id))->handle();
        $this->assertDatabaseHas('notices', ['id' => $notice->id, 'sent_at' => null]);
        $this->assertDatabaseHas('jobs', ['id' => $job, 'measurer_id' => $replacement->id, 'revision' => 2]);
        $this->assertDatabaseHas('audit_entries', ['action' => 'staff.reassigned', 'branch_id' => $branch]);
        Desk::notify($previous->id, 'Calendar', 'Test', '/desk/appointments', $branch, 'measurements.record');
        $other = DB::table('notices')->latest('id')->first();
        $this->assertTrue(Access::canDeliverNotice($previous, $other));
        $this->post('/desk/team/'.$previous->id.'/access', ['grants' => []])->assertSessionHasNoErrors();
        (new SendNotice($other->id))->handle();
        $this->assertDatabaseHas('notices', ['id' => $other->id, 'sent_at' => null]);
        Mail::assertNothingSent();
    }

    public function test_role_combinations_never_cross_branches_and_a_stale_inertia_write_is_refused(): void
    {
        $first = $this->branch();
        $second = $this->branch('ADD');
        $staff = $this->user('sales');
        $roles = DB::table('roles')->pluck('id', 'template');
        $this->post('/desk/team/'.$staff->id.'/access', ['grants' => [
            $first => [$roles['Sales associate'], $roles['Payment reviewer']],
            $second => [$roles['Stockkeeper']],
        ]])->assertSessionHasNoErrors();
        $permissions = Access::permissionsByBranch($staff->fresh(), [$first, $second]);
        $this->assertContains('payments.approve', $permissions[$first]);
        $this->assertNotContains('payments.approve', $permissions[$second]);
        $this->assertContains('stock.receive', $permissions[$second]);
        $this->assertNotContains('stock.receive', $permissions[$first]);
        $this->post('/desk/switch', ['branch_id' => $second])->assertSessionHas('branch_id', $second);
        $this->withHeader('X-Inertia', 'true')->post('/desk/switch', ['branch_id' => $first])
            ->assertSessionHas('error')->assertSessionHas('branch_id', $second);
    }

    public function test_branch_hours_surface_affected_visits_then_allow_the_edit_after_rescheduling(): void
    {
        $this->travelTo(now('UTC')->parse('2027-02-01 04:00 UTC'));
        $branch = DB::table('branches')->find($this->branch());
        $this->post('/desk/appointments', [
            'request_key' => Str::uuid()->toString(), 'branch_id' => $branch->id, 'name' => 'Test visitor',
            'phone' => '0912345678', 'starts' => '2027-02-01 09:00',
        ])->assertSessionHasNoErrors();
        $visit = DB::table('appointments')->first();
        $form = [
            'id' => $branch->id, 'active' => true, 'name' => $branch->name, 'code' => $branch->code,
            'address' => $branch->address, 'phone' => $branch->phone, 'closed_days' => [7],
            'opens_at' => '10:00', 'closes_at' => '18:00', 'pickup' => true, 'delivery' => true,
            'manager_id' => $branch->manager_id, 'delivery_fee' => $branch->delivery_fee,
        ];
        $this->from('/desk/branches')->post('/desk/branches', $form)
            ->assertSessionHasErrors('hours')->assertSessionHas('branch.conflicts.0.id', $visit->id);
        $this->assertDatabaseHas('branches', ['id' => $branch->id, 'opens_at' => '09:00']);
        $this->post('/desk/appointments/'.$visit->id.'/action', [
            'action' => 'reschedule', 'revision' => $visit->revision, 'starts' => '2027-02-01 11:00', 'reason' => 'New opening hours',
        ])->assertSessionHasNoErrors();
        $this->post('/desk/branches', $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('branches', ['id' => $branch->id, 'opens_at' => '10:00']);
    }

    public function test_branch_local_report_boundaries_and_historical_currencies_remain_distinct(): void
    {
        $branch = $this->branch();
        DB::table('brand_versions')->insert(['user_id' => auth()->id(), 'branch_id' => $branch,
            'data' => json_encode(['timezone' => 'Europe/London']), 'created_at' => now(), 'published_at' => now()]);
        foreach ([
            ['JOD', 3, '2027-03-28 00:00:00', $branch],
            ['JPY', 0, '2027-03-28 22:59:59', $branch],
            ['GBP', 2, '2027-03-28 23:00:00', $branch],
            ['AED', 2, '2027-03-28 22:00:00', $this->branch('ADD')],
        ] as [$currency, $precision, $instant, $location]) {
            DB::table('orders')->insert([
                'branch_id' => $location, 'number' => $currency, 'kind' => 'counter', 'name' => 'Test',
                'total' => 12345, 'paid' => 12345, 'status' => 'completed', 'completed_at' => $instant,
                'receipt_header' => json_encode(compact('currency', 'precision')),
            ]);
        }
        $filter = '?scope=all&from=2027-03-28&to=2027-03-28&report=';
        foreach (['sales', 'branches'] as $report) {
            $props = $this->get('/desk/reports'.$filter.$report)->assertOk()->viewData('page')['props'];
            $this->assertEqualsCanonicalizing(['JOD', 'JPY'], array_column($props['records'], 'currency'));
            $this->assertSame([12345, 12345], collect($props['metrics'])->where('type', 'money')
                ->filter(fn ($m) => str_starts_with($m['label'], 'Gross sales'))->pluck('value')->map(fn ($v) => (int) $v)->all());
            $csv = $this->get('/desk/reports.csv'.$filter.$report)->assertOk()->streamedContent();
            $this->assertStringContainsString('12.345', $csv);
            $this->assertStringContainsString('12345', $csv);
            $this->assertStringNotContainsString('GBP', $csv);
        }
    }

    public function test_order_alerts_require_access_to_the_order_both_at_dispatch_and_delivery(): void
    {
        $branch = $this->branch();
        $order = Sales::open($branch, null, 'counter', ['name' => 'Test', 'total' => 500, 'status' => 'accepted']);
        $path = '/desk/orders/'.$order->id;
        $measurer = $this->user('measurer');
        $cashier = $this->user('cashier');
        Desk::alert($branch, 'payments.view_balance', $order->number, 'Partial payment', $path);
        $this->assertDatabaseMissing('notices', ['url' => $path, 'user_id' => $measurer->id]);
        $notice = DB::table('notices')->where('url', $path)->where('user_id', $cashier->id)->sole();
        $this->assertTrue(Access::canDeliverNotice($cashier, $notice));
        DB::table('role_permissions')->where('role_id', DB::table('roles')->where('template', 'Cashier')->value('id'))
            ->where('permission', 'orders.view')->delete();
        $this->assertContains('payments.view_balance', Access::permissions($cashier, $branch));
        $this->assertFalse(Access::canDeliverNotice($cashier, $notice));
        $this->assertFalse(Access::notices($cashier, $branch)->where('id', $notice->id)->exists());
        (new SendNotice($notice->id))->handle();
        $this->assertDatabaseHas('notices', ['id' => $notice->id, 'sent_at' => null]);
    }
}
