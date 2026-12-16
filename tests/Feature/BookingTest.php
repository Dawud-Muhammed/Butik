<?php

namespace Tests\Feature;

use App\Jobs\SendNotice;
use App\Models\User;
use App\Services\Access;
use App\Services\SettingsHistory;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoVisitSeeder;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-02-01 04:00:00', 'UTC'));
        $this->seed(IdentitySeeder::class);
        $this->branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $this->withSession(['branch_id' => $this->branch]);
    }

    private function user(string $name): User
    {
        return User::whereEmail($name.'@butik.test')->firstOrFail();
    }

    private function form(string $time = '2027-02-01 09:00'): array
    {
        return ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch, 'name' => 'Abel', 'phone' => '0912345678', 'starts' => $time];
    }

    public function test_demo_visit_is_seeded_once_and_appears_only_in_its_branch_follow_up_queue(): void
    {
        $this->seed(DemoVisitSeeder::class);
        $this->seed(DemoVisitSeeder::class);
        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('appointment_events', 2);
        $this->assertDatabaseHas('appointments', ['branch_id' => $this->branch, 'status' => 'no_show', 'follow_up' => null]);
        $url = '/desk/appointments?filter=follow_up&q=daniel';
        $this->actingAs($this->user('manager'))->get($url)->assertOk()->assertSee('Daniel');
        $this->withSession(['branch_id' => DB::table('branches')->where('code', 'ADD')->value('id')]);
        $this->get($url)->assertOk()->assertDontSee('Daniel');
    }

    public function test_requests_are_idempotent_and_staff_check_in_requires_confirmation_and_correct_timing(): void
    {
        $this->get('/book')->assertRedirect('/login');
        $this->actingAs($this->user('customer'))->get('/book')->assertOk();
        $data = $this->form();
        $this->post('/book', $data)->assertSessionHasNoErrors()->assertRedirect('/book');
        $this->post('/book', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('appointments', 1);
        $visit = DB::table('appointments')->first();
        $this->assertSame('2027-02-01 06:00:00', $visit->starts_at);
        $this->assertSame('2027-02-01 06:45:00', $visit->ends_at);
        $this->post('/book', $this->form('2027-02-01 09:30'))->assertSessionHasErrors('visit');
        $url = "/desk/appointments/{$visit->id}/action";
        $this->actingAs($this->user('measurer2'))->post($url, ['action' => 'confirm', 'revision' => 1])->assertForbidden();
        $this->actingAs($this->user('owner'))->get('/desk/appointments')->assertOk();
        $this->post($url, ['action' => 'check_in', 'revision' => 1])->assertSessionHasErrors('visit');
        $this->post($url, ['action' => 'confirm', 'revision' => 1])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'check_in', 'revision' => 2])->assertSessionHasErrors('visit');
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $this->assertSame(1, DB::table('notices')->where('title', 'Upcoming visit')->count());
        $this->travelTo(CarbonImmutable::parse('2027-02-01 05:55:00', 'UTC'));
        $this->post($url, ['action' => 'check_in', 'revision' => 2])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['status' => 'checked_in', 'revision' => 3]);
        $this->assertDatabaseCount('appointment_events', 3);
    }

    public function test_self_service_moves_respect_event_dates_ownership_and_stale_versions(): void
    {
        $customer = $this->user('customer');
        $this->actingAs($customer)->post('/book', $this->form() + ['event_date' => '2027-02-03'])->assertSessionHasNoErrors();
        $id = DB::table('appointments')->value('id');
        $url = "/book/$id/action";
        $data = ['action' => 'reschedule', 'revision' => 1];
        $this->post($url, $data + ['starts' => '2027-02-04 10:00'])->assertSessionHasErrors('visit');
        $this->post($url, $data + ['starts' => '2027-02-02 10:00'])->assertSessionHasNoErrors();
        $this->post($url, $data + ['starts' => '2027-02-02 11:00'])->assertSessionHasErrors('visit');
        $this->assertDatabaseHas('appointments', ['id' => $id, 'starts_at' => '2027-02-02 07:00:00', 'revision' => 2]);
        $cancel = ['action' => 'cancel', 'revision' => 2, 'reason' => 'Change of plans'];
        $other = $customer->replicate(['phone', 'email']);
        $other->email = 'other@butik.test';
        $other->phone = '+251900344583';
        $other->save();
        $this->actingAs($other)->post($url, $cancel)->assertNotFound();
        $this->actingAs($customer)->post($url, $cancel)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['id' => $id, 'status' => 'cancelled']);
    }

    public function test_closures_and_overlapping_bookings_cannot_displace_existing_visits(): void
    {
        $owner = $this->user('owner');
        $block = ['date' => '2027-02-01', 'from' => '09:00', 'until' => '09:50', 'reason' => 'Team training'];
        $this->actingAs($owner)->post('/desk/appointments/block', $block)->assertSessionHasNoErrors();
        $this->actingAs($this->user('customer'));
        foreach (['2027-02-01 09:30', '2027-02-07 10:00', '2027-02-01 14:25', '2027-02-01 17:30', '2028-02-01 10:00'] as $time) {
            $this->post('/book', $this->form($time))->assertSessionHasErrors('visit');
        }
        $this->actingAs($owner);
        $this->post('/desk/appointments/block/'.DB::table('appointment_blocks')->value('id'))->assertSessionHasNoErrors();
        $staff = ['staff_id' => $this->user('measurer')->id];
        $this->post('/desk/appointments', $this->form() + $staff)->assertSessionHasNoErrors();
        $this->post('/desk/appointments', $this->form('2027-02-01 09:30') + $staff)->assertSessionHasErrors('visit');
        $this->post('/desk/appointments/block', $block)->assertSessionHasErrors('visit');
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_no_show_requires_grace_period_and_follow_up_then_a_walk_in_can_use_freed_time(): void
    {
        $staff = ['staff_id' => $this->user('measurer')->id];
        $this->actingAs($this->user('owner'))->post('/desk/appointments', $this->form() + $staff)->assertSessionHasNoErrors();
        $id = DB::table('appointments')->value('id');
        $url = "/desk/appointments/$id/action";
        $miss = ['action' => 'no_show', 'revision' => 1];
        $this->travelTo(CarbonImmutable::parse('2027-02-01 06:12:00', 'UTC'));
        $this->post($url, $miss)->assertSessionHasErrors('visit');
        $this->travelTo(CarbonImmutable::parse('2027-02-01 06:16:00', 'UTC'));
        $this->post($url, $miss)->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'follow_up', 'revision' => 2, 'reason' => 'Called back'])->assertSessionHasNoErrors();
        $walk = $this->form() + $staff + ['walk_in' => 1];
        unset($walk['starts']);
        $this->post('/desk/appointments', $walk)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['status' => 'checked_in', 'starts_at' => '2027-02-01 06:16:00']);
        $arrival = DB::table('appointments')->where('status', 'checked_in')->value('id');
        $this->post("/desk/appointments/$arrival/action", ['action' => 'close', 'reason' => 'Consultation only', 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['id' => $arrival, 'status' => 'completed']);
    }

    public function test_assigned_tailor_can_book_only_their_own_job_and_not_duplicate_or_exceed_the_promise(): void
    {
        $lead = $this->user('tailor');
        $job = DB::table('jobs')->insertGetId([
            'branch_id' => $this->branch, 'number' => 'BTK-100', 'intake_key' => (string) Str::uuid(),
            'staff_id' => $lead->id, 'name' => 'Abel', 'phone' => '0912345678', 'contact' => 'phone', 'wearer' => 'Abel',
            'status' => 'fitting', 'due_date' => '2027-02-03',
        ]);
        $this->actingAs($lead)->get('/desk/appointments')->assertForbidden();
        $this->get('/desk/appointments?job='.$job)->assertOk();
        $data = ['job_id' => $job, 'branch_id' => $this->branch, 'request_key' => (string) Str::uuid()];
        $this->post('/desk/appointments', $data + ['starts' => '2027-02-04 10:00'])->assertSessionHasErrors('visit');
        $this->post('/desk/appointments', $data + ['starts' => '2027-02-02 10:00'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['job_id' => $job, 'kind' => 'fitting', 'ends_at' => '2027-02-02 07:30:00']);
        $data['request_key'] = (string) Str::uuid();
        $this->post('/desk/appointments', $data + ['starts' => '2027-02-02 11:00'])->assertSessionHasErrors('visit');
        DB::table('jobs')->where('id', $job)->update(['staff_id' => null]);
        $this->get('/desk/appointments?job='.$job)->assertForbidden();
    }

    private function confirmed(): int
    {
        $this->actingAs($this->user('customer'))->post('/book', $this->form())->assertSessionHasNoErrors();
        $id = DB::table('appointments')->sole()->id;
        $this->actingAs($this->user('owner'))->post("/desk/appointments/$id/action", [
            'action' => 'confirm', 'revision' => 1,
        ])->assertSessionHasNoErrors();

        return $id;
    }

    public function test_only_current_future_confirmations_can_deliver_queued_reminders(): void
    {
        $id = $this->confirmed();
        $customer = $this->user('customer');
        $url = "/desk/appointments/$id/action";
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $reminders = DB::table('notices')->where('appointment_id', $id);
        $first = (clone $reminders)->sole();
        $this->assertTrue(Access::canDeliverNotice($customer, $first));
        $this->assertSame(2, $first->appointment_revision);
        $this->post($url, ['action' => 'reschedule', 'revision' => 2, 'starts' => '2027-02-02 11:00'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['id' => $id, 'revision' => 3, 'status' => 'confirmed', 'reminded_at' => null]);
        $this->assertFalse(Access::canDeliverNotice($customer, $first));
        (new SendNotice($first->id))->handle();
        $this->assertDatabaseHas('notices', ['id' => $first->id, 'sent_at' => null]);
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $this->assertSame(1, (clone $reminders)->count());
        $this->travelTo(CarbonImmutable::parse('2027-02-01 08:00:00', 'UTC'));
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $this->assertSame(2, (clone $reminders)->count());
        $second = (clone $reminders)->where('appointment_revision', 3)->sole();
        $this->assertTrue(Access::canDeliverNotice($customer, $second));
        $this->assertStringContainsString('11:00', $second->body);
        $this->post($url, ['action' => 'cancel', 'revision' => 3, 'reason' => 'No longer needed'])->assertSessionHasNoErrors();
        $this->assertFalse(Access::canDeliverNotice($customer, $second));
        $this->assertFalse(Access::notices($customer, null)->where('appointment_id', $id)->exists());
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $this->assertSame(2, (clone $reminders)->count());
    }

    public function test_late_arrival_after_the_end_requires_follow_up_or_a_new_visit(): void
    {
        $id = $this->confirmed();
        $url = "/desk/appointments/$id/action";
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $notice = DB::table('notices')->where('appointment_id', $id)->sole();
        $this->travelTo(CarbonImmutable::parse('2027-02-01 06:45:00', 'UTC'));
        $this->assertFalse(Access::canDeliverNotice($this->user('customer'), $notice));
        $this->post($url, ['action' => 'check_in', 'revision' => 2])->assertSessionHasErrors('visit');
        $this->post($url, ['action' => 'no_show', 'revision' => 2])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'no_show', 'revision' => 2])->assertSessionHasErrors('visit');
        $this->post($url, ['action' => 'follow_up', 'revision' => 3])->assertSessionHasErrors('reason');
        $this->post($url, ['action' => 'follow_up', 'revision' => 3, 'reason' => 'Called wearer privately'])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'follow_up', 'revision' => 4, 'reason' => 'Overwrite'])->assertSessionHasErrors('visit');
        $this->get('/desk/appointments?filter=follow_up')->assertOk()->assertDontSee('Called wearer privately');
        $this->actingAs($this->user('customer'))->get('/book')->assertOk()->assertDontSee('Called wearer privately');
        $this->post('/book', $this->form('2027-02-02 09:00'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['id' => $id, 'revision' => 4, 'status' => 'no_show', 'follow_up' => 'Called wearer privately']);
        $this->assertSame(['booked', 'confirm', 'no_show', 'follow_up'], DB::table('appointment_events')
            ->where('appointment_id', $id)->orderBy('id')->pluck('event')->all());
        $this->assertDatabaseCount('appointments', 2);
    }

    public function test_staff_absence_and_suspension_preserve_the_original_until_reassigned(): void
    {
        $id = $this->confirmed();
        $url = "/desk/appointments/$id/action";
        $staff = DB::table('appointments')->find($id)->staff_id;
        $this->post('/desk/appointments/block', [
            'date' => '2027-02-01', 'staff_id' => $staff, 'from' => '10:00', 'until' => '11:00', 'reason' => 'Time off',
        ])->assertSessionHasNoErrors();
        $move = ['action' => 'reschedule', 'revision' => 2, 'starts' => '2027-02-01 10:00'];
        $this->post($url, $move + ['staff_id' => $staff])->assertSessionHasErrors('visit');
        $this->assertDatabaseHas('appointments', ['id' => $id, 'staff_id' => $staff, 'starts_at' => '2027-02-01 06:00:00', 'revision' => 2]);
        $this->assertDatabaseCount('appointment_events', 2);
        DB::table('users')->where('id', $staff)->update(['active' => false]);
        $this->travelTo(CarbonImmutable::parse('2027-02-01 05:55:00', 'UTC'));
        $this->post($url, ['action' => 'check_in', 'revision' => 2])->assertSessionHasErrors('visit');
        $this->post($url, $move)->assertSessionHasNoErrors();
        $this->assertNotSame($staff, DB::table('appointments')->find($id)->staff_id);
        $this->travelTo(CarbonImmutable::parse('2027-02-01 07:18:00', 'UTC'));
        $this->post($url, ['action' => 'check_in', 'revision' => 3])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'no_show', 'revision' => 3])->assertSessionHasErrors('visit');
        $this->assertDatabaseHas('appointments', ['id' => $id, 'revision' => 4, 'status' => 'checked_in']);
    }

    public function test_customer_branch_change_requires_reconfirmation_and_retains_original_context(): void
    {
        $id = $this->confirmed();
        $target = DB::table('branches')->where('code', 'ADD')->value('id');
        $this->actingAs($this->user('customer'))->post("/book/$id/action", [
            'action' => 'reschedule', 'revision' => 2, 'branch_id' => $target, 'starts' => '2027-02-02 10:00',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['id' => $id, 'revision' => 3, 'status' => 'requested', 'branch_id' => $target]);
        $history = DB::table('appointment_events')->where('appointment_id', $id)->orderBy('id')->pluck('context')
            ->map(fn ($context) => json_decode($context, true)['branch_id'])->all();
        $this->assertSame([$this->branch, $this->branch, $target], $history);
        $payload = ['action' => 'confirm', 'revision' => 3];
        $this->actingAs($this->user('owner'))->post("/desk/appointments/$id/action", $payload)->assertNotFound();
        $this->withSession(['branch_id' => $target])->post("/desk/appointments/$id/action", $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['id' => $id, 'revision' => 4, 'status' => 'confirmed', 'branch_id' => $target]);
    }

    public function test_schedule_changes_require_a_new_agreement_and_keep_the_old_history(): void
    {
        $customer = $this->user('customer');
        $this->actingAs($customer)->post('/book', $this->form())->assertSessionHasNoErrors();
        $id = DB::table('appointments')->sole()->id;
        $this->actingAs($this->user('owner'))->post('/desk/settings', [
            'revision' => SettingsHistory::token($this->branch), 'branch_id' => $this->branch,
            'measurement_minutes' => 60, 'change_notice_minutes' => 90, 'reminder_hours' => 1,
            'reminder' => 'Bring your jacket.', 'email_appointments' => false,
        ])->assertSessionHasNoErrors();
        $version = DB::table('brand_versions')->max('id');
        $this->post("/desk/settings/$version/publish", [
            'revision' => SettingsHistory::token($this->branch), 'branch_id' => $this->branch,
        ])->assertSessionHasNoErrors();
        $url = "/desk/appointments/$id/action";
        $this->post($url, ['action' => 'confirm', 'revision' => 1])->assertSessionHasErrors('visit');
        $this->assertDatabaseHas('appointments', ['id' => $id, 'status' => 'requested', 'revision' => 1, 'ends_at' => '2027-02-01 06:45:00']);
        $this->post($url, ['action' => 'reschedule', 'revision' => 1, 'starts' => '2027-02-01 09:00'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appointments', ['id' => $id, 'status' => 'confirmed', 'revision' => 2, 'ends_at' => '2027-02-01 07:00:00']);
        $this->assertDatabaseHas('appointment_events', ['appointment_id' => $id, 'event' => 'booked', 'ends_at' => '2027-02-01 06:45:00']);
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $this->assertDatabaseMissing('notices', ['appointment_id' => $id]);
        $this->travelTo(CarbonImmutable::parse('2027-02-01 05:00:00', 'UTC'));
        $this->actingAs($customer)->post("/book/$id/action", ['action' => 'cancel', 'revision' => 2, 'reason' => 'Change of plan'])->assertSessionHasErrors('visit');
        DB::table('branches')->where('id', $this->branch)->update(['name' => 'Renamed branch']);
        $this->artisan('butik:visit-reminders')->assertSuccessful();
        $notice = DB::table('notices')->where('appointment_id', $id)->sole();
        $this->assertStringContainsString('Bahir Dar', $notice->body);
        $this->assertStringContainsString('Bring your jacket.', $notice->body);
        $this->assertTrue(Access::canDeliverNotice($customer, $notice));
        (new SendNotice($notice->id))->handle();
        $this->assertDatabaseHas('notices', ['id' => $notice->id, 'sent_at' => null]);
    }
}
