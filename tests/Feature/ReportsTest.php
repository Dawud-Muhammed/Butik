<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ReportData;
use Carbon\CarbonImmutable;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private int $a;

    private int $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-12 10:00:00', 'UTC'));
        $this->seed(IdentitySeeder::class);
        $this->a = DB::table('branches')->where('code', 'BDR')->value('id');
        $this->b = DB::table('branches')->where('code', 'ADD')->value('id');
        $this->withSession(['branch_id' => $this->a]);
    }

    private function user(string $name): User
    {
        return User::whereEmail($name.'@butik.test')->firstOrFail();
    }

    private function report(string $query, bool $audit = false): array
    {
        $uri = ($audit ? '/desk/audit?' : '/desk/reports?').$query;
        $page = $this->get($uri)->assertOk()->viewData('page');
        $this->assertSame('Reports', $page['component']);

        return $page['props'];
    }

    private function order(string $number, int $branch, array $more = []): int
    {
        return DB::table('orders')->insertGetId($more + [
            'number' => $number, 'branch_id' => $branch, 'status' => 'completed', 'kind' => 'counter',
            'total' => 12345, 'paid' => 12345, 'receipt_header' => '{}', 'name' => 'Test',
            'created_at' => now(), 'completed_at' => now(),
        ]);
    }

    public function test_every_report_and_export_runs_as_owner_with_real_scope_and_date_filters(): void
    {
        $this->actingAs($this->user('owner'));
        foreach (ReportData::CATALOGUE as $key => $definition) {
            $audit = $key === 'audit';
            $query = "report=$key&scope=all&from=2027-01-01&to=2027-12-31&q=test";
            $props = $this->report($query, $audit);
            $this->assertSame($key, $props['name']);
            $this->assertTrue($props['canExport']);
            $this->assertNotEmpty($props['metrics']);
            $csv = $this->get(($audit ? '/desk/audit.csv?' : '/desk/reports.csv?').$query)
                ->assertOk()->assertDownload()->streamedContent();
            $this->assertStringContainsString($props['columns'][0]['label'], $csv);
        }
        $this->assertDatabaseHas('audit_entries', ['action' => 'reports.export', 'reference' => 'sales', 'user_id' => $this->user('owner')->id]);
    }

    public function test_only_authorized_locations_are_available_and_export_grants_stand_alone(): void
    {
        $this->order('LOCAL', $this->a);
        $this->order('OTHER', $this->b);
        $this->get('/desk/reports')->assertRedirect('/staff/login');
        foreach (['customer', 'measurer'] as $account) {
            $this->actingAs($this->user($account))->get('/desk/reports')->assertForbidden();
            $this->get('/desk/audit')->assertForbidden();
            $this->get('/desk/reports.csv?report=sales')->assertForbidden();
        }
        $this->actingAs($this->user('manager'));
        $this->get('/desk/reports?scope=all')->assertForbidden();
        $this->get('/desk/reports?scope='.$this->b)->assertForbidden();
        $this->get('/desk/reports.csv?scope=all')->assertForbidden();
        $this->get('/desk/audit?scope=all')->assertForbidden();
        $this->get('/desk/audit.csv')->assertForbidden();
        $this->get('/desk/reports?report=audit')->assertForbidden();
        $csv = $this->get('/desk/reports.csv?report=sales')->assertOk()->streamedContent();
        $this->assertStringContainsString('LOCAL', $csv);
        $this->assertStringNotContainsString('OTHER', $csv);
        $role = DB::table('roles')->where('template', 'Branch manager')->value('id');
        DB::table('role_permissions')->where('role_id', $role)->whereIn('permission', ['reports.export_branch', 'reports.cash'])->delete();
        $this->assertFalse($this->report('report=sales')['canExport']);
        $this->get('/desk/reports.csv?report=sales')->assertForbidden();
        $this->get('/desk/reports?report=payments')->assertForbidden();
        $this->actingAs($this->user('owner'));
        $this->assertSame(2, $this->report('report=sales&scope=all')['pageInfo']['total']);
    }

    public function test_sales_use_local_completion_and_payments_use_verification_without_double_counting(): void
    {
        $this->actingAs($this->user('owner'));
        $id = $this->order('SOLD', $this->a, ['completed_at' => '2027-03-11 21:00:00', 'refunded' => 100]);
        $this->order('DAY-BEFORE', $this->a, ['completed_at' => '2027-03-11 20:59:59']);
        $this->order('DAY-AFTER', $this->a, ['completed_at' => '2027-03-12 21:00:00']);
        $open = $this->order('DEPOSIT', $this->a, ['kind' => 'tailoring', 'status' => 'confirmed', 'paid' => 2000, 'completed_at' => null]);
        $this->order('AWAITING', $this->a, ['status' => 'requested', 'paid' => 0, 'completed_at' => null]);
        foreach ([['verified', 2000, 100], ['submitted', 500, 0]] as [$status,$credit,$excess]) {
            DB::table('payments')->insert([
                'order_id' => $open, 'branch_id' => $this->a, 'submitted_by' => $this->user('customer')->id, 'status' => $status,
                'provider' => 'Test', 'amount' => $credit + $excess, 'verified_amount' => $status === 'verified' ? $credit : 0,
                'excess' => $excess, 'reference' => 'Ref', 'paid_on' => '2027-03-01',
                'verified_at' => $status === 'verified' ? now() : null,
            ]);
        }
        DB::table('refunds')->insert([
            'order_id' => $id, 'branch_id' => $this->a, 'status' => 'refunded', 'amount' => 100, 'reason' => 'Adjustment',
            'created_at' => '2027-03-11 09:00:00', 'refunded_at' => now(),
        ]);
        $period = '&from=2027-03-12&to=2027-03-12';
        $p = $this->report('report=sales'.$period);
        $this->assertSame(1, $p['pageInfo']['total']);
        $this->assertSame('2027-03-12 00:00:00', $p['records'][0]['completed_at']);
        $this->assertSame(12345, (int) $p['metrics'][0]['value']);
        $this->assertSame(2100, (int) $this->report('report=payments'.$period)['metrics'][0]['value']);
        $this->assertSame(100, (int) $this->report('report=refunds'.$period)['metrics'][0]['value']);
        $this->assertSame(10345, (int) $this->report('report=outstanding')['metrics'][3]['value']);
        $csv = $this->get('/desk/reports.csv?report=sales'.$period)->assertOk()->streamedContent();
        $this->assertStringContainsString('123.45', $csv);
        $this->assertStringNotContainsString('DAY-', $csv);
        $this->get('/desk/reports?from=2027-03-17&to=2027-03-15')->assertSessionHasErrors('to');
    }

    public function test_inventory_uses_actual_size_and_branch_and_never_leaks_restricted_costs(): void
    {
        $p = DB::table('products')->insertGetId(['name' => '=Unsafe', 'slug' => 'suit', 'description' => 'Test', 'price' => 2000, 'category' => 'suit']);
        $v = DB::table('variants')->insertGetId(['product_id' => $p, 'sku' => 'DARK-52', 'size' => '52', 'price' => 2500, 'cost' => 1499]);
        DB::table('inventory')->insert(['variant_id' => $v, 'branch_id' => $this->a, 'physical' => 6, 'reserved' => 3, 'unavailable' => 1, 'threshold' => 2]);
        $this->actingAs($this->user('manager'));
        $this->assertSame(2, $this->report('report=low-stock')['records'][0]['available']);
        $this->assertSame(8994, $this->report('report=inventory')['records'][0]['cost']);
        DB::table('role_permissions')->where('permission', 'stock.see_cost')->delete();
        $p = $this->report('report=inventory');
        $this->assertArrayNotHasKey('cost', $p['records'][0]);
        $this->assertCount(3, $p['metrics']);
        $csv = $this->get('/desk/reports.csv?report=inventory')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('89.94', $csv);
        $this->assertStringContainsString("'=Unsafe", $csv);
    }

    public function test_audit_redacts_private_payloads_in_ui_and_download_and_includes_global_entries_only_for_owner(): void
    {
        foreach ([$this->a, $this->b, null] as $branch) {
            DB::table('audit_entries')->insert([
                'branch_id' => $branch, 'user_id' => $this->user('manager')->id, 'action' => 'staff.edit', 'subject' => 'user',
                'details' => json_encode(['before' => ['status' => 'draft', 'password' => 'SECRET'], 'pickup_code' => 'SECRET', 'evidence' => 'SECRET']),
                'created_at' => now(),
            ]);
        }
        $this->actingAs($this->user('manager'));
        $p = $this->report('', true);
        $this->assertSame(1, $p['pageInfo']['total']);
        $this->assertStringContainsString('draft', $p['records'][0]['details']);
        $this->assertStringNotContainsString('SECRET', $p['records'][0]['details']);
        $this->actingAs($this->user('owner'));
        $this->assertSame(3, $this->report('scope=all', true)['pageInfo']['total']);
        $csv = $this->get('/desk/audit.csv?scope=all')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('SECRET', $csv);
        $this->assertStringNotContainsString('audit.export', $csv);
        $this->assertDatabaseHas('audit_entries', ['action' => 'audit.export', 'user_id' => $this->user('owner')->id]);
    }

    public function test_workshop_revisions_keep_original_promise_and_use_local_ready_day(): void
    {
        foreach (['2027-03-10 20:59:00', '2027-03-10 21:00:00', null] as $i => $ready) {
            $id = DB::table('jobs')->insertGetId([
                'branch_id' => $this->a, 'number' => 'J-'.$i, 'intake_key' => (string) Str::uuid(), 'name' => 'Test', 'phone' => '000',
                'wearer' => 'Test', 'contact' => 'phone', 'status' => $ready ? 'ready' : 'sewing', 'ready_at' => $ready,
                'original_due_date' => '2027-03-10', 'due_date' => '2027-03-20',
            ]);
        }
        DB::table('workshop_events')->insert(['job_id' => $id, 'action' => 'Jacket · fitting → alteration', 'created_at' => now()]);
        $this->actingAs($this->user('manager'));
        $p = $this->report('report=workshop&from=2027-03-10&to=2027-03-10');
        $this->assertSame([3, 50, 1, 1], array_map('intval', array_column($p['metrics'], 'value')));
        $this->assertSame(2, $this->report('report=uncollected')['pageInfo']['total']);
    }

    public function test_pagination_does_not_limit_filtered_totals_or_the_download(): void
    {
        $this->actingAs($this->user('owner'));
        for ($i = 1; $i <= 22; $i++) {
            $this->order('SALE-'.$i, $this->a);
        }
        $this->order('DIFFERENT', $this->a);
        $p = $this->report('report=sales&value=counter&q=SALE-&page=2');
        $this->assertCount(2, $p['records']);
        $this->assertSame(22, $p['metrics'][1]['value']);
        $csv = $this->get('/desk/reports.csv?report=sales&value=counter&q=SALE-&page=2')->assertOk()->streamedContent();
        $this->assertSame(22, substr_count($csv, 'SALE-'));
        $this->assertStringNotContainsString('DIFFERENT', $csv);
    }
}
