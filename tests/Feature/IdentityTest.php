<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountMessage;
use App\Services\Access;
use Database\Seeders\IdentitySeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class IdentityTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $name): User
    {
        return User::where('email', $name.'@butik.test')->firstOrFail();
    }

    private function pass(): array
    {
        return ['password' => 'Valid-password43', 'password_confirmation' => 'Valid-password43'];
    }

    private function role(string $template): int
    {
        return DB::table('roles')->where('template', $template)->value('id');
    }

    private function mainBranch(): int
    {
        return DB::table('branches')->where('code', 'BDR')->value('id');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
        Notification::fake();
    }

    public function test_hosted_demo_skips_email_codes_only_for_fictional_inboxes(): void
    {
        config(['identity.demo_skip_otp' => true]);
        $this->app->instance('env', 'demo');
        $owner = $this->person('owner');
        $owner->email_otp = true;
        $this->assertFalse(Access::canUseEmailOtp($owner));
        $this->assertFalse(Access::needsOtp($owner));

        $approver = $this->person('reviewer');
        $this->assertFalse(Access::needsOtp($approver));
        $approver->email = 'approver@example.org';
        $this->assertTrue(Access::canUseEmailOtp($approver));
        $this->assertTrue(Access::needsOtp($approver));

        $customer = $this->person('customer');
        $customer->email = 'sample@example.com';
        $customer->email_otp = true;
        $this->assertFalse(Access::canUseEmailOtp($customer));
        $this->assertFalse(Access::needsOtp($customer));
        $customer->email = 'customer@shop.com';
        $this->assertTrue(Access::needsOtp($customer));

        $this->app->instance('env', 'production');
        $this->assertTrue(Access::needsOtp($owner));
    }

    public function test_hosted_demo_rejects_invitations_to_fictional_inboxes(): void
    {
        $this->app->instance('env', 'demo');
        $this->actingAs($this->person('owner'))->withSession(['_token' => 'csrf'])->post('/desk/team/invite', [
            '_token' => 'csrf', 'name' => 'New hire', 'email' => 'new@example.com', 'phone' => '+251900012345',
            'grants' => [$this->mainBranch() => [$this->role('Measurer')]],
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('staff_invitations', ['email' => 'new@example.com']);
        Notification::assertNothingSent();
    }

    public function test_seeding_respects_changed_grants_and_keeps_owner_access(): void
    {
        $owner = $this->person('owner');
        $sales = $this->person('sales');
        $manager = $this->person('manager');
        $main = $this->mainBranch();
        DB::table('role_permissions')->where('role_id', $this->role('Sales associate'))->where('permission', 'branches.view')->delete();
        $this->seed(IdentitySeeder::class);
        $this->assertCount(DB::table('permissions')->count(), Access::permissions($owner, $main));
        $this->assertCount(2, Access::branches($manager));
        $this->assertCount(1, Access::branches($sales));
        $this->assertNotContains('branches.view', Access::permissions($sales, $main));
        $this->assertContains($this->person('measurer')->id, Access::staffIds($main, 'measurements.record'));
        $this->actingAs($owner)->get('/desk/roles')->assertOk();
        $this->get('/desk/team')->assertOk();
        $this->get('/desk/branches')->assertOk();
    }

    public function test_customer_registration_never_grants_staff_access(): void
    {
        $data = ['name' => 'Customer', 'email' => 'Example@butik.test', 'phone' => '+251900012345'] + $this->pass();
        $this->post('/register', $data + ['kind' => 'owner'])->assertSessionHasErrors('kind');
        $this->assertGuest();
        $this->post('/register', $data)->assertRedirect('/account');
        $this->assertAuthenticatedAs($this->person('example'));
        $this->assertSame('customer', $this->person('example')->kind);
        $this->get('/desk/team')->assertForbidden();
    }

    public function test_staff_otp_and_password_reset_are_single_use(): void
    {
        config(['identity.demo_skip_otp' => false]);
        $owner = $this->person('owner');
        $login = ['email' => $owner->email, 'password' => config('identity.demo_password')];
        $this->post('/login', $login)->assertSessionHasErrors('email');
        $this->post('/staff/login', $login)->assertRedirect('/two-factor');
        $this->assertGuest();
        $notice = Notification::sent($owner, AccountMessage::class)->first();
        preg_match('/\b\d{6}\b/', $notice->message, $match);
        $this->post('/two-factor', ['code' => $match[0]])->assertRedirect('/desk');
        $this->assertAuthenticatedAs($owner);
        $this->post('/logout')->assertRedirect('/staff/login');
        $this->post('/two-factor', ['code' => $match[0]])->assertSessionHasErrors('email');
        $this->post('/forgot-password', ['email' => $owner->email])->assertSessionHasNoErrors();
        $token = Notification::sent($owner, ResetPassword::class)->first()->token;
        $new = ['email' => $owner->email, 'token' => $token] + $this->pass();
        $this->post('/reset-password', $new)->assertRedirect('/staff/login');
        $this->assertTrue(Hash::check($new['password'], $owner->fresh()->password));
        $this->post('/reset-password', $new)->assertSessionHasErrors('email');
    }

    private function invite(): string
    {
        $record = ['name' => 'New hire', 'email' => 'new@butik.test', 'phone' => '+251900012345',
            'grants' => [$this->mainBranch() => [$this->role('Measurer')]]];
        $this->actingAs($this->person('owner'))->post('/desk/team/invite', $record)->assertSessionHasNoErrors();
        $path = null;
        Notification::assertSentOnDemand(AccountMessage::class, function ($notice) use (&$path) {
            $path = parse_url($notice->url, PHP_URL_PATH);

            return true;
        });
        $this->post('/logout');

        return $path;
    }

    public function test_invitation_single_use_branch_access_and_suspension(): void
    {
        $path = $this->invite();
        $this->post($path, $this->pass())->assertRedirect('/staff/login');
        $employee = $this->person('new');
        $this->assertSame('staff', $employee->kind);
        $this->assertContains('measurements.record', Access::permissions($employee, $this->mainBranch()));
        $this->post($path, $this->pass())->assertSessionHasErrors('team');
        $this->actingAs($this->person('owner'))->post('/desk/team/'.$employee->id.'/suspend')->assertSessionHasNoErrors();
        $this->assertSame([], Access::branches($employee->fresh()));
    }

    public function test_expired_invitation_does_not_create_staff_account(): void
    {
        $path = $this->invite();
        $this->travel(24)->hours();
        $this->post($path, $this->pass())->assertSessionHasErrors('team');
        $this->assertDatabaseMissing('users', ['email' => 'new@butik.test']);
    }

    public function test_manager_cannot_assign_self_or_grant_unheld_rights(): void
    {
        $manager = $this->person('manager');
        $sensitive = DB::table('roles')->insertGetId(['name' => 'Finance controller']);
        DB::table('role_permissions')->insert(['role_id' => $sensitive, 'permission' => 'payment_accounts.manage', 'scope' => 'Branch']);
        $grants = ['grants' => [$this->mainBranch() => [$sensitive]]];
        $this->actingAs($manager)->post('/desk/team/'.$manager->id.'/access', $grants)->assertForbidden();
        $this->post('/desk/team/'.$this->person('sales')->id.'/access', $grants)->assertForbidden();
        $this->post('/desk/roles', ['name' => 'New role', 'keys' => ['roles.create']])->assertForbidden();
    }

    public function test_protected_role_cannot_be_rewritten_and_custom_roles_are_editable(): void
    {
        $form = ['name' => 'Stock inspector', 'keys' => ['branches.view']];
        $this->actingAs($this->person('owner'))->post('/desk/roles', $form + ['id' => $this->role('Administrator')])->assertForbidden();
        $this->post('/desk/roles', $form)->assertSessionHasNoErrors();
        $id = DB::table('roles')->where('name', $form['name'])->value('id');
        $this->post('/desk/roles/'.$id.'/archive')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('roles', ['id' => $id, 'archived' => true]);
    }

    public function test_branch_creation_and_safe_closure(): void
    {
        $form = ['name' => 'Workshop', 'code' => 'WKS', 'phone' => '12345678', 'address' => 'Kebele 4', 'active' => true,
            'pickup' => true, 'delivery' => false, 'delivery_fee' => 0, 'opens_at' => '09:00', 'closes_at' => '18:00', 'closed_days' => []];
        $this->actingAs($this->person('owner'))->post('/desk/branches', $form)->assertSessionHasNoErrors();
        $id = DB::table('branches')->where('code', 'WKS')->value('id');
        $this->post('/desk/branches', ['active' => false, 'id' => $id] + $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('branches', ['id' => $id, 'active' => false]);
    }

    public function test_customer_inbox_cannot_view_or_mark_other_accounts_notices(): void
    {
        $customer = $this->person('customer');
        $other = $this->person('owner');
        foreach ([$customer, $other] as $user) {
            DB::table('notices')->insert(['title' => 'Visit', 'body' => 'Update for '.$user->name,
                'url' => '/book', 'created_at' => now(), 'user_id' => $user->id]);
        }
        $this->actingAs($customer)->get('/account')->assertOk();
        $this->get('/inbox')->assertOk()->assertSee($customer->name)->assertDontSee($other->name);
        $this->post('/inbox/read')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notices', ['user_id' => $other->id, 'read_at' => null]);
        $this->assertDatabaseMissing('notices', ['user_id' => $customer->id, 'read_at' => null]);
    }

    public function test_invited_email_is_reserved_until_cancelled_or_expired(): void
    {
        $path = $this->invite();
        $record = ['name' => 'Customer', 'email' => 'new@butik.test', 'phone' => '+251900012345'] + $this->pass();
        $this->post('/register', $record)->assertSessionHasErrors('email');
        $id = DB::table('staff_invitations')->where('email', 'new@butik.test')->value('id');
        $this->actingAs($this->person('owner'))->post('/desk/team/invitations/'.$id.'/cancel')->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post($path, $this->pass())->assertSessionHasErrors('team');
        $this->post('/register', $record)->assertRedirect('/account');
    }

    public function test_otp_expires_after_five_minutes(): void
    {
        config(['identity.demo_skip_otp' => false]);
        $owner = $this->person('owner');
        $this->post('/staff/login', ['email' => $owner->email, 'password' => config('identity.demo_password')])->assertRedirect('/two-factor');
        $notice = Notification::sent($owner, AccountMessage::class)->first();
        preg_match('/\b\d{6}\b/', $notice->message, $match);
        $this->travel(5)->minutes();
        $this->post('/two-factor', ['code' => $match[0]])->assertRedirect('/staff/login');
        $this->assertGuest();
    }

    public function test_reactivation_does_not_revive_a_suspended_managers_reset_or_invitation_links(): void
    {
        $manager = $this->person('manager');
        $this->post('/forgot-password', ['email' => $manager->email])->assertSessionHasNoErrors();
        $reset = Notification::sent($manager, ResetPassword::class)->first()->token;
        $this->actingAs($manager)->post('/desk/team/invite', [
            'name' => 'Sample hire', 'email' => 'invited@butik.test', 'phone' => '+251900012345',
            'grants' => [$this->mainBranch() => [$this->role('Measurer')]],
        ])->assertSessionHasNoErrors();
        $path = null;
        Notification::assertSentOnDemand(AccountMessage::class, function ($notice) use (&$path) {
            $path = parse_url($notice->url, PHP_URL_PATH);

            return true;
        });
        $url = '/desk/team/'.$manager->id;
        $this->actingAs($this->person('owner'))->post($url.'/suspend')->assertSessionHasNoErrors();
        $this->post($url.'/reactivate')->assertSessionHasNoErrors();
        $this->assertTrue($manager->fresh()->active);
        $this->post('/logout');
        $this->post($path, $this->pass())->assertSessionHasErrors('team');
        $this->post('/reset-password', ['email' => $manager->email, 'token' => $reset] + $this->pass())
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'invited@butik.test']);
        $this->assertFalse(Hash::check($this->pass()['password'], $manager->fresh()->password));
    }
}
