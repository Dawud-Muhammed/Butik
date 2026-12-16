<?php

namespace App\Services;

use Carbon\CarbonImmutable as Day;
use Illuminate\Support\Facades\DB;

/** A dated commitment consumes hours across branches, including planned absences. */
final class WorkshopPlan
{
    public static function today(?int $branchId = null): string
    {
        return Day::today(VisitCalendar::zone($branchId))->toDateString();
    }

    public static function assign(object $job, int $staff, string $from, string $due, int $hours): void
    {
        VisitCalendar::lock();
        DB::table('users')->lockForUpdate()->find($staff);
        $branch = DB::table('branches')->find($job->branch_id);
        $first = Day::parse($from, VisitCalendar::zone($branch->id));
        $last = Day::parse($due, VisitCalendar::zone($branch->id));
        Cloth::assert($first->lte($last) && $first->toDateString() >= self::today($job->branch_id) && $first->diffInDays($last) <= 365, 'Choose a start and a deadline within one year.');
        Cloth::assert((bool) VisitCalendar::hours($branch, $last), 'The promised date is a closed day.');
        Cloth::assert(! $job->event_date || $job->event_date >= $due, 'The deadline must be on or before the event.');
        $busy = VisitCalendar::busy($branch->id, [['id' => $staff]], null, $first, $last->addDay());
        DB::table('work_allocations')->where('job_id', $job->id)->delete();
        $limits = DB::table('tailor_capacity')->where('staff_id', $staff)->whereBetween('day', [$from, $due])->pluck('hours', 'day');
        $booked = DB::table('work_allocations')->where('staff_id', $staff)->whereBetween('day', [$from, $due])->groupBy('day')->selectRaw('day,sum(hours) as used')->pluck('used', 'day');
        $left = $hours;
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            $window = VisitCalendar::hours($branch, $day);
            if (! $window) {
                continue;
            }
            [$open,$close] = $window;
            $slots = 0;
            for ($t = $open; $t->addMinutes(15)->lte($close); $t = $t->addMinutes(15)) {
                if ($t->gte(Day::now(VisitCalendar::zone($branch->id))) && VisitCalendar::free($busy, $staff, $t, $t->addMinutes(15))) {
                    $slots++;
                }
            }
            $key = $day->toDateString();
            $capacity = min(($limits[$key] ?? 8), intdiv($slots, 4));
            $use = min($left, $capacity - (int) ($booked[$key] ?? 0));
            if ($use <= 0) {
                continue;
            }
            DB::table('work_allocations')->insert(['staff_id' => $staff, 'job_id' => $job->id, 'day' => $key, 'hours' => $use]);
            $left -= $use;
            if ($left === 0) {
                break;
            }
        }
        Cloth::assert(! $left, "The tailor needs $left more working hours. Adjust the dates or reassign the job.");
    }

    public static function sweep(): void
    {
        $today = self::today();
        DB::table('jobs')->whereNotIn('status', ['cancelled', 'ready', 'completed'])->where(function ($q) use ($today) {
            $q->where('due_date', '<=', Day::parse($today)->addDays(4)->toDateString())->orWhere('hold_until', '<=', now());
        })->select('id')->chunkById(100, function ($batch) use ($today) {
            foreach ($batch as $row) {
                DB::transaction(function () use ($row, $today) {
                    $job = DB::table('jobs')->lockForUpdate()->find($row->id);
                    $today = self::today($job->branch_id);
                    if (in_array($job->status, ['ready', 'cancelled', 'completed'])) {
                        return;
                    }
                    if ($job->hold_until && $job->hold_until <= now()->toDateTimeString() && ! $job->released_at) {
                        $order = $job->order_id ? DB::table('orders')->lockForUpdate()->find($job->order_id) : null;
                        if ($order && Sales::pending($order->id)) {
                            DB::table('jobs')->where('id', $job->id)->update(['hold_until' => now()->addHour()]);

                            return;
                        }
                        if (! $order || ($order->paid < $order->deposit && ! $order->cancellation)) {
                            Cloth::move($job->id, 'released');
                            DB::table('work_allocations')->where('job_id', $job->id)->delete();
                            DB::table('jobs')->where('id', $job->id)->update(['hold_until' => null, 'status' => 'draft', 'revision' => DB::raw('revision+1'), 'updated_at' => now()]);
                            DB::table('workshop_events')->insert(['job_id' => $job->id, 'action' => 'Hold expired', 'note' => 'Recheck the schedule, reserve fabric and confirm the quote again. Previous payments remain on account.', 'created_at' => now()]);
                            Desk::alert($job->branch_id, 'jobs.assign', $job->number, 'The hold expired. Reconfirm capacity and materials.', '/desk/tailoring/'.$job->id);
                            if ($job->user_id) {
                                Desk::notify($job->user_id, $job->number, 'The workshop needs to reconfirm the schedule and fabric. Contact the branch before paying.', '/tailoring');
                            }

                            return;
                        }
                        DB::table('jobs')->where('id', $job->id)->update(['hold_until' => null]);
                    }
                    if ($job->due_date && $job->due_date <= Day::parse($today)->addDays(2)->toDateString() && DB::table('workshop_reminders')->insertOrIgnore(['job_id' => $job->id, 'day' => $today])) {
                        $title = $job->number.($job->due_date < $today ? ' overdue' : ' due soon');
                        $link = '/desk/tailoring/'.$job->id;
                        $body = "Workshop due date: {$job->due_date}. Review the outstanding pieces.";
                        Desk::alert($job->branch_id, 'jobs.schedule', $title, $body, $link);
                        if ($job->staff_id && in_array($job->staff_id, Access::staffIds($job->branch_id, 'tasks.start'))) {
                            Desk::notify($job->staff_id, $title, $body, $link, $job->branch_id, 'tasks.start');
                        }
                    }
                });
            }
        });
    }
}
