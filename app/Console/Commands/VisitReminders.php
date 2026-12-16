<?php

namespace App\Console\Commands;

use App\Services\Desk;
use App\Services\Settings;
use App\Services\VisitCalendar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class VisitReminders extends Command
{
    protected $signature = 'butik:visit-reminders';

    protected $description = 'Send a single reminder before each confirmed visit';

    public function handle(): int
    {
        $visits = DB::table('appointments')->where('status', 'confirmed')->whereNull('reminded_at')
            ->where('starts_at', '>', now())->where('starts_at', '<=', now()->addWeek());
        foreach ((clone $visits)->pluck('id') as $id) {
            DB::transaction(function () use ($id, $visits) {
                $visit = (clone $visits)->where('id', $id)->lockForUpdate()->first();
                if (! $visit) {
                    return;
                }
                if (now()->addHours(Settings::get($visit->branch_id)['reminder_hours'])->lt($visit->starts_at)) {
                    return;
                }
                $time = VisitCalendar::label($visit);
                $location = json_decode($visit->context, true)['branch_name'] ?? DB::table('branches')->where('id', $visit->branch_id)->value('name');
                if ($visit->user_id) {
                    Desk::notify($visit->user_id, 'Upcoming visit', "Your {$visit->kind} at $location is on $time. ".Settings::get($visit->branch_id)['reminder'], '/book', appointment: $visit);
                } else {
                    Desk::alert($visit->branch_id, 'appointments.view', 'Call to confirm', "Visit #$id at $time has no linked customer account.", '/desk/appointments', $visit);
                }
                DB::table('appointments')->where('id', $id)->update(['reminded_at' => now()]);
            });
        }

        return self::SUCCESS;
    }
}
