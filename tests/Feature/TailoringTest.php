<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Measurements;
use App\Services\Settings;
use App\Services\Settlement;
use App\Services\WorkshopPlan;
use Carbon\CarbonImmutable;
use Database\Seeders\IdentitySeeder;
use Database\Seeders\TailoringSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class TailoringTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $job;

    private function user(string $name): User
    {
        return User::whereEmail($name.'@butik.test')->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-02-01 04:00:00', 'UTC'));
        $this->seed([IdentitySeeder::class, TailoringSeeder::class]);
        $this->branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $this->withSession(['branch_id' => $this->branch])->actingAs($this->user('owner'));
    }

    private function open(array $extra = []): void
    {
        $customer = $this->user('customer');
        $form = $extra + ['name' => $customer->name, 'phone' => $customer->phone, 'email' => $customer->email, 'link' => 1, 'contact' => 'Phone', 'wearer' => 'Abel',
            'pieces' => ['Jacket'], 'measurer_id' => $this->user('measurer')->id, 'intake_key' => (string) Str::uuid(), 'present' => 1];
        $this->post('/desk/tailoring', $form)->assertSessionHasNoErrors();
        $this->post('/desk/tailoring', $form)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('jobs', 1);
        $this->job = DB::table('jobs')->value('id');
    }

    private function act(string $action, array $body = [])
    {
        return $this->post('/desk/tailoring/'.$this->job.'/'.$action, $body + ['revision' => DB::table('jobs')->find($this->job)->revision]);
    }

    private function measure(): array
    {
        return ['unit' => 'cm', 'values' => array_fill_keys(Measurements::FIELDS['Jacket'], 60), 'present' => '1', 'verify' => '1', 'reason' => 'Initial reading', 'posture' => 'Left shoulder slope'];
    }

    private function plan(): array
    {
        return ['staff_id' => $this->user('tailor')->id, 'inspector_id' => $this->user('inspector')->id, 'start_date' => '2027-02-02',
            'due_date' => '2027-02-03', 'hours' => '12', 'note' => 'Agreed in store'];
    }

    private function mainRoll(): int
    {
        return DB::table('cloth_rolls')->where('branch_id', $this->branch)->where('code', 'NAV-001')->value('id');
    }

    public function test_cutting_requires_a_verified_deposit_and_quality_corrections_return_to_fitting(): void
    {
        $this->get('/desk/tailoring')->assertOk();
        $this->get('/desk/materials')->assertOk();
        $this->open();
        $this->act('measure', $this->measure())->assertSessionHasNoErrors();
        $this->act('plan', $this->plan())->assertSessionHasNoErrors();
        $this->act('reserve', ['roll' => $this->mainRoll(), 'quantity' => '3.5'])->assertSessionHasNoErrors();
        $this->act('quote', ['style' => 'Double breasted', 'trim' => 'Brass buttons', 'fit' => 'Relaxed', 'terms' => 'One refit', 'fitting' => 'Tuesday', 'witness' => 'Abel in store', 'accepted' => 1,
            'required_m' => '3.5', 'labor' => '300', 'materials' => '80', 'extras' => '0', 'delivery' => '0', 'discount' => '0', 'deposit_pct' => '50'])->assertSessionHasNoErrors();
        $this->get('/desk/tailoring/'.$this->job)->assertOk();
        $this->act('release')->assertSessionHasErrors('workshop');
        $bill = DB::table('orders')->first();
        $this->assertSame(19000, $bill->deposit);
        Settlement::cash($bill, 19000);
        $this->act('release')->assertSessionHasNoErrors();
        $this->act('measure', $this->measure())->assertSessionHasErrors('workshop');
        $this->assertDatabaseHas('cloth_rolls', ['id' => $this->mainRoll(), 'reserved' => 0, 'on_hand' => 8500]);
        $this->act('ready')->assertSessionHasErrors('workshop');
        $piece = DB::table('garments')->value('id');
        foreach (['sewing', 'fitting', 'alteration', 'fitting', 'inspection', 'alteration', 'fitting', 'inspection', 'passed'] as $next) {
            $this->act('step', ['piece' => $piece, 'outcome' => $next === 'alteration' ? 'correct' : 'advance', 'note' => 'Check shoulder', 'attended' => 1, 'inspected' => 1, 'due_date' => '2027-02-03'])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('garments', ['id' => $piece, 'stage' => $next]);
        }
        $this->act('ready')->assertSessionHasErrors('workshop');
        $parts = ['line' => DB::table('job_materials')->value('id'), 'used' => '3', 'waste' => '0.2', 'remnant' => '0.3'];
        $this->act('balance', ['remnant' => 1] + $parts)->assertSessionHasErrors('workshop');
        $this->act('balance', $parts)->assertSessionHasNoErrors();
        $this->act('ready')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $bill->id, 'status' => 'ready', 'paid' => 19000]);
        $this->assertDatabaseHas('cloth_rolls', ['id' => $this->mainRoll(), 'on_hand' => 8800]);
        $this->actingAs($this->user('customer'))->get('/tailoring')->assertOk()->assertSee('Double breasted')->assertDontSee('Left shoulder slope');
    }

    public function test_assignment_and_revisions_protect_wearer_data(): void
    {
        $this->open();
        $this->actingAs($this->user('tailor'))->get('/desk/tailoring/'.$this->job)->assertNotFound();
        $this->actingAs($this->user('measurer'));
        $this->act('measure', $this->measure())->assertSessionHasNoErrors();
        $data = $this->measure();
        $data['values']['Right sleeve'] = 62;
        $this->act('measure', $data)->assertSessionHasErrors('workshop');
        $this->act('measure', ['revision' => 1, 'recheck' => 'Repeated'] + $data)->assertSessionHasErrors('workshop');
        $this->act('measure', ['recheck' => 'Repeated'] + $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('measurement_sets', 2);
        $this->assertStringNotContainsString('Left shoulder slope', DB::table('measurement_sets')->value('payload'));
        $this->actingAs($this->user('sales'))->get('/desk/tailoring/'.$this->job)->assertOk()->assertDontSee('Left shoulder slope');
        $this->actingAs($this->user('owner'))->withSession(['branch_id' => DB::table('branches')->where('code', 'ADD')->value('id')])->get('/desk/tailoring/'.$this->job)->assertNotFound();
    }

    public function test_holds_expire_without_consumption_and_capacity_cannot_be_overbooked(): void
    {
        $this->open();
        $this->act('plan', ['hours' => 48] + $this->plan())->assertSessionHasErrors('workshop');
        $this->act('plan', $this->plan())->assertSessionHasNoErrors();
        $this->act('reserve', ['roll' => $this->mainRoll(), 'quantity' => '30'])->assertSessionHasErrors('workshop');
        $this->act('reserve', ['roll' => $this->mainRoll(), 'quantity' => '4'])->assertSessionHasNoErrors();
        $this->travel(25)->hours();
        WorkshopPlan::sweep();
        $this->assertDatabaseHas('cloth_rolls', ['id' => $this->mainRoll(), 'on_hand' => 12000, 'reserved' => 0]);
        $this->assertDatabaseCount('work_allocations', 0);
    }

    public function test_visit_link_and_return_of_entrusted_material_before_cancellation(): void
    {
        $id = DB::table('appointments')->insertGetId(['branch_id' => $this->branch, 'staff_id' => $this->user('measurer')->id, 'user_id' => $this->user('customer')->id, 'status' => 'checked_in', 'name' => 'Abel', 'phone' => '0912345678', 'starts_at' => now(), 'ends_at' => now()->addMinutes(45)]);
        $this->get('/desk/tailoring?appointment='.$id)->assertOk();
        $this->open(['appointment' => $id]);
        $this->assertDatabaseHas('appointments', ['id' => $id, 'job_id' => $this->job, 'status' => 'completed']);
        $this->post('/desk/materials', ['job_id' => $this->job, 'quantity' => '4', 'code' => 'CUST1', 'description' => 'White linen', 'condition' => 'Uncut', 'unit' => 'm', 'location' => 'Bin 1', 'reference' => 'Abel in person'])->assertSessionHasNoErrors();
        $this->act('cancel', ['note' => 'Changed mind'])->assertSessionHasErrors('workshop');
        $this->act('return', ['roll' => DB::table('cloth_rolls')->where('job_id', $this->job)->value('id'), 'note' => 'Abel collected'])->assertSessionHasNoErrors();
        $this->act('cancel', ['note' => 'Changed mind'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('jobs', ['id' => $this->job, 'status' => 'cancelled']);
    }

    public function test_combining_stock_and_measurement_duties_does_not_unlock_other_tickets(): void
    {
        $this->open(['measurer_id' => $this->user('owner')->id]);
        $this->act('measure', $this->measure())->assertSessionHasNoErrors();
        $employee = $this->user('measurer');
        DB::table('branch_user_roles')->insert(['user_id' => $employee->id, 'branch_id' => $this->branch, 'role_id' => DB::table('roles')->where('template', 'Stockkeeper')->value('id')]);
        $this->actingAs($employee)->get('/desk/tailoring/'.$this->job)->assertNotFound();
        $this->act('measure', $this->measure())->assertNotFound();
        $this->assertDatabaseCount('measurement_sets', 1);
    }

    public function test_repeating_a_completed_ticket_requires_each_reading_to_be_rechecked(): void
    {
        $this->open();
        $this->act('measure', $this->measure())->assertSessionHasNoErrors();
        $old = DB::table('jobs')->find($this->job);
        DB::table('jobs')->where('id', $old->id)->update(['status' => 'completed']);
        $copy = (array) $old;
        unset($copy['id']);
        $this->job = DB::table('jobs')->insertGetId(['intake_key' => (string) Str::uuid(), 'number' => 'REPEAT-001', 'measurement_id' => null] + $copy);
        DB::table('garments')->insert(['job_id' => $this->job, 'kind' => 'Jacket', 'created_at' => now(), 'updated_at' => now()]);
        $this->act('prefill', ['prior' => $old->number, 'present' => 1, 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->act('measure', $this->measure())->assertSessionHasErrors('rechecked');
        $this->act('measure', ['rechecked' => ['Neck']] + $this->measure())->assertSessionHasErrors('workshop');
        $this->act('measure', ['rechecked' => Measurements::FIELDS['Jacket']] + $this->measure())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('measurement_sets', 3);
        $this->assertDatabaseHas('measurement_sets', ['job_id' => $this->job, 'version' => 2, 'verified_by' => $this->user('owner')->id]);
    }

    public function test_published_fitting_plan_is_frozen_with_quote_and_enforced_per_piece(): void
    {
        $publish = function (int $count) {
            DB::table('brand_versions')->insert(['user_id' => auth()->id(), 'created_at' => now(), 'published_at' => now(), 'data' => json_encode(['fitting_count' => $count])]);
            Settings::forget();
        };
        $publish(2);
        $this->open();
        $this->act('measure', $this->measure())->assertSessionHasNoErrors();
        $this->act('plan', $this->plan())->assertSessionHasNoErrors();
        $this->act('reserve', ['roll' => $this->mainRoll(), 'quantity' => '3.5'])->assertSessionHasNoErrors();
        $this->act('quote', ['style' => 'Double breasted', 'trim' => 'Brass', 'fit' => 'Relaxed', 'terms' => 'In person', 'fitting' => 'Two visits', 'witness' => 'In shop', 'accepted' => 1,
            'required_m' => '3.5', 'labor' => '300', 'materials' => '80', 'extras' => '0', 'delivery' => '0', 'discount' => '0', 'deposit_pct' => '50'])->assertSessionHasNoErrors();
        $publish(1);
        Settlement::cash(DB::table('orders')->first(), 19000);
        $this->act('release')->assertSessionHasNoErrors();
        $piece = DB::table('garments')->value('id');
        foreach (['sewing', 'fitting', 'fitting', 'inspection'] as $stage) {
            $this->act('step', ['piece' => $piece, 'outcome' => 'advance', 'note' => 'In-person fitting', 'attended' => 1])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('garments', ['id' => $piece, 'stage' => $stage]);
        }
        $this->assertDatabaseHas('garments', ['id' => $piece, 'fittings_approved' => 2]);
    }
}
