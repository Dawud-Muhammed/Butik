<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Measurements;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ThemeContinuityTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_login_discards_the_private_viewer_and_invalidates_history(): void
    {
        $this->seed(IdentitySeeder::class);
        $customer = User::where('kind', 'customer')->firstOrFail();
        $signed = $this->actingAs($customer)->get('/account')->assertOk()->viewData('page');
        $this->withSession(['epoch' => (int) $customer->session_epoch + 1])
            ->get('/profile')->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $fresh = $this->get('/login')->assertOk()->viewData('page');
        $this->assertTrue($fresh['clearHistory']);
        $this->assertNotSame($signed['props']['appearance']['viewer'], $fresh['props']['appearance']['viewer']);
        $this->assertNull($fresh['props']['appearance']['guest']);
    }

    public function test_profile_catalogue_and_workshop_edits_preserve_the_staff_appearance_scope(): void
    {
        $this->seed(IdentitySeeder::class);
        $branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $owner = User::where('kind', 'owner')->firstOrFail();
        $this->withSession(['branch_id' => $branch])->actingAs($owner);
        $context = fn () => $this->get('/profile')->assertOk()->viewData('page')['props']['appearance'];
        $before = $context();
        $this->post('/profile', [
            'name' => 'Owner edit', 'phone' => $owner->phone, 'email_otp' => (bool) $owner->email_otp,
            'current_password' => config('identity.demo_password'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('Owner edit', $owner->fresh()->name);
        $term = ['kind' => 'Material', 'name' => 'Test twill', 'active' => true];
        $this->post('/desk/products/term', $term)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_terms', $term);
        $hours = ['staff_id' => User::whereEmail('tailor@butik.test')->value('id'), 'day' => now()->addWeek()->toDateString(), 'hours' => 6];
        $this->post('/desk/tailoring/capacity', $hours)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tailor_capacity', $hours + ['branch_id' => $branch]);
        $version = Measurements::settings($branch)['version'];
        $form = ['version' => $version, 'deposit' => 40, 'extra' => 'Cuff depth'];
        $this->post('/desk/tailoring/settings', $form)->assertSessionHasNoErrors();
        $this->assertContains('Cuff depth', Measurements::settings($branch)['extra']);
        $this->post('/desk/tailoring/settings', $form)->assertSessionHasErrors();
        $this->assertSame($version + 1, Measurements::settings($branch)['version']);
        $after = $context();
        foreach (['shop', 'viewer', 'guest', 'start'] as $key) {
            $this->assertSame($before[$key], $after[$key]);
        }
    }
}
