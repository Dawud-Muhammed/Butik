<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Measurements;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_jobs_are_idempotent_and_financially_balanced(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);
        $branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $customer = DB::table('users')->where('email', 'customer@butik.test')->value('id');
        $this->assertDatabaseCount('jobs', 2);
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('payments', 3);
        $this->assertDatabaseHas('cloth_rolls', ['branch_id' => $branch, 'code' => 'NAV-001', 'on_hand' => 8700, 'reserved' => 0]);
        $this->assertDatabaseHas('cloth_rolls', ['branch_id' => $branch, 'code' => 'BLK-003', 'on_hand' => 12000, 'reserved' => 3500]);
        $this->assertDatabaseHas('orders', ['user_id' => $customer, 'status' => 'completed', 'paid' => 1800000, 'pickup_code' => null]);
        $this->assertDatabaseHas('orders', ['user_id' => $customer, 'status' => 'confirmed', 'paid' => 900000]);
        $this->assertDatabaseHas('workshop_events', ['action' => 'Jacket · fitting → alteration']);
        $this->assertSame(16, DB::table('work_allocations')->sum('hours'));
        $measurement = DB::table('measurement_sets')->first();
        $this->assertStringNotContainsString('Right sleeve', $measurement->payload);
        $this->assertSame(63, Measurements::read($measurement)['cm']['Right sleeve']);
        $this->actingAs(User::findOrFail($customer))->get('/tailoring')->assertOk()->assertSee('MTM-DEMO-042')->assertSee('MTM-DEMO-043');
        $open = DB::table('jobs')->where('status', 'quoted')->first();
        $this->actingAs(User::where('kind', 'owner')->firstOrFail())->withSession(['branch_id' => $branch])
            ->post('/desk/tailoring/'.$open->id.'/release', ['revision' => $open->revision])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('jobs', ['id' => $open->id, 'status' => 'cutting']);
    }
}
