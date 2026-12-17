<?php

namespace Tests\Unit;

use App\Models\User;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_appearance_namespace_is_opaque_and_private_to_the_authentication_journey(): void
    {
        $this->seed(IdentitySeeder::class);
        $scope = fn () => $this->get('/login')->assertOk()->viewData('page')['props']['appearance'];
        $initial = $scope();
        $this->assertSame('black', $initial['start']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $initial['viewer']);
        $this->assertSame($initial['viewer'], $scope()['viewer']);
        $customer = User::where('kind', 'customer')->firstOrFail();
        $this->withSession(['appearance.transfer' => true])->actingAs($customer);
        $account = $this->get('/account')->assertOk()->viewData('page');
        $this->assertTrue($account['encryptHistory']);
        $signed = $account['props']['appearance'];
        $this->assertSame($initial['viewer'], $signed['guest']);
        $this->assertNotSame($initial['viewer'], $signed['viewer']);
        $this->assertNull($this->get('/profile')->viewData('page')['props']['appearance']['guest']);
        $this->assertStringNotContainsString($customer->email, json_encode($signed));
        $this->post('/logout')->assertRedirect('/');
        $guest = $scope();
        $this->assertSame($initial['shop'], $guest['shop']);
        $this->assertNotSame($initial['viewer'], $guest['viewer']);
        $this->actingAs(User::where('kind', 'owner')->firstOrFail());
        $staff = $this->get('/profile')->viewData('page')['props']['appearance'];
        $this->assertNotSame($staff['viewer'], $signed['viewer']);
        $this->assertNull($staff['guest']);
    }
}
