<?php

namespace Database\Seeders;

use App\Services\Settings;
use App\Services\VisitCalendar;
use Carbon\CarbonImmutable as Date;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoVisitSeeder extends Seeder
{
    public function run(): void
    {
        if (! Settings::demo()) {
            return;
        }
        DB::transaction(function () {
            $key = '3c984595-de77-469c-af94-0b050b5e1087';
            VisitCalendar::lock();
            if (DB::table('appointments')->where('request_key', $key)->exists()) {
                return;
            }
            $branch = DB::table('branches')->where('code', 'BDR')->where('active', true)->first();
            if (! $branch) {
                return;
            }
            $staff = VisitCalendar::team($branch->id, 'measurement')[0]['id'] ?? null;
            if (! $staff) {
                return;
            }
            $today = Date::today(VisitCalendar::zone($branch->id));
            for ($i = 1; $i <= 7; $i++) {
                $hours = VisitCalendar::hours($branch, $today->subDays($i));
                if ($hours && $hours[0]->addMinutes(45)->lte($hours[1])) {
                    break;
                }
            }
            if ($i > 7) {
                return;
            }
            $start = $hours[0]->utc();
            $base = ['staff_id' => $staff, 'starts_at' => $start, 'ends_at' => $start->addMinutes(45)];
            $id = DB::table('appointments')->insertGetId($base + [
                'branch_id' => $branch->id, 'created_by' => $staff, 'status' => 'no_show', 'request_key' => $key,
                'name' => 'Demo visit · Daniel', 'phone' => '+251900000998', 'revision' => 2,
                'created_at' => $start->subDay(), 'updated_at' => $start->addMinutes(15),
            ]);
            $event = $base + ['appointment_id' => $id, 'actor_id' => $staff];
            DB::table('appointment_events')->insert([
                $event + ['event' => 'booked', 'status' => 'confirmed', 'created_at' => $start->subDay()],
                $event + ['event' => 'no_show', 'status' => 'no_show', 'created_at' => $start->addMinutes(15)],
            ]);
        });
    }
}
