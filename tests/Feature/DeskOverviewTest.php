<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeskOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    private function overview(User $user): array
    {
        $page = $this->actingAs($user)->get('/desk')->assertOk()->viewData('page');
        $this->assertSame('Overview', $page['component']);

        return $page['props']['cards'];
    }

    public function test_demo_staff_only_get_links_their_role_can_follow(): void
    {
        $this->actingAs(User::where('kind', 'customer')->firstOrFail())->get('/desk')->assertForbidden();
        foreach (User::whereIn('kind', ['owner', 'staff'])->get() as $user) {
            $cards = $this->overview($user);
            $this->assertNotEmpty($cards, $user->email);
            foreach ($cards as $card) {
                $this->get($card['href'])->assertOk();
            }
        }
    }

    public function test_measurer_and_tailor_cards_only_count_jobs_assigned_to_them_in_the_active_branch(): void
    {
        $measurer = User::whereEmail('measurer@butik.test')->firstOrFail();
        $tailor = User::whereEmail('tailor@butik.test')->firstOrFail();
        $branch = DB::table('branches')->where('code', 'BDR')->value('id');
        $other = DB::table('branches')->where('code', 'ADD')->value('id');
        foreach ([$branch, $branch, $other] as $i => $location) {
            DB::table('jobs')->insert([
                'branch_id' => $location, 'number' => 'JOB-'.$i, 'name' => 'Example', 'phone' => '000', 'contact' => 'phone', 'wearer' => 'Test',
                'intake_key' => (string) Str::uuid(), 'measurer_id' => $i === 1 ? null : $measurer->id,
                'staff_id' => $i === 0 ? null : $tailor->id, 'blocker' => $i === 1 ? 'Need material' : null,
            ]);
        }
        $measure = collect($this->overview($measurer))->pluck('value', 'name');
        $this->assertSame(1, $measure['My open jobs']);
        $this->assertSame(0, $measure['Blocked jobs']);
        $work = collect($this->overview($tailor))->pluck('value', 'name');
        $this->assertSame(1, $work['My open jobs']);
        $this->assertSame(1, $work['Blocked jobs']);
    }

    public function test_customer_directory_contact_is_limited_to_linked_accounts_at_the_branch(): void
    {
        $customer = User::whereEmail('customer@butik.test')->firstOrFail();
        $sales = User::whereEmail('sales@butik.test')->firstOrFail();
        $url = '/desk/customers/'.$customer->id.'/contact';
        $this->actingAs($sales)->post($url, ['message' => 'Update'])->assertNotFound();
        $this->assertSame(0, $this->get('/desk/customers')->assertOk()->viewData('page')['props']['items']['total']);
        DB::table('orders')->insert([
            'branch_id' => DB::table('branches')->where('code', 'BDR')->value('id'),
            'number' => 'TEST', 'kind' => 'retail', 'name' => 'Example', 'user_id' => $customer->id,
            'total' => 200, 'receipt_header' => '{}', 'created_at' => now(),
        ]);
        $items = $this->get('/desk/customers?q=Abel')->assertOk()->viewData('page')['props']['items'];
        $this->assertSame('TEST', data_get($items, 'data.0.orders.0.number'));
        $this->post($url, ['message' => 'Update'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notices', ['user_id' => $customer->id, 'body' => 'Update']);
        $this->assertDatabaseHas('audit_entries', ['action' => 'customer.contact', 'user_id' => $sales->id]);
    }
}
