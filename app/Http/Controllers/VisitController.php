<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Documents;
use App\Services\Phone;
use App\Services\Settings;
use App\Services\VisitCalendar as Calendar;
use Carbon\CarbonImmutable as Date;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

final class VisitController extends Controller
{
    private function desk(Request $request, bool $fittingOnly = false): bool
    {
        if ($request->is('desk/*')) {
            Desk::check($fittingOnly ? 'fittings.schedule' : 'appointments.view');

            return true;
        }
        abort_unless($request->user()->kind === 'customer' && $request->user()->active, 403);

        return false;
    }

    private function fitting(int $id, bool $lock = false): object
    {
        Desk::check('fittings.schedule');
        $job = DB::table('jobs')->where('branch_id', Desk::branch())->where('id', $id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($job, 404);
        abort_unless(Desk::can('jobs.schedule') || in_array(auth()->id(), [$job->staff_id, $job->measurer_id], true), 403);
        if (in_array($job->status, ['cancelled', 'ready', 'completed'])) {
            if (request()->isMethodSafe()) {
                abort(409, 'This job is already closed for fittings.');
            }
            Calendar::fail('This job is already closed for fittings.');
        }

        return $job;
    }

    private function visits(bool $desk)
    {
        return DB::table('appointments')->where($desk ? 'branch_id' : 'user_id', $desk ? Desk::branch() : auth()->id());
    }

    public function index(Request $request)
    {
        $desk = $this->desk($request, $request->integer('job') > 0 && ! $request->integer('move'));
        $scoped = $desk && ! Desk::can('appointments.view');
        $edit = $request->integer('move');
        $moving = $edit ? $this->visits($desk)->where('id', $edit)->whereIn('status', ['requested', 'confirmed'])->first() : null;
        if ($moving && $desk) {
            Desk::check('appointments.reschedule');
        }
        $jobArg = $moving?->job_id ?: $request->integer('job');
        $job = $desk && $jobArg ? $this->fitting($jobArg) : null;
        $kind = $moving?->kind ?: ($job ? 'fitting' : 'measurement');
        $branches = DB::table('branches')->where('active', true)->when($desk, fn ($q) => $q->where('id', Desk::branch()))
            ->orderBy('id')->get(['id', 'name', 'address', 'phone', 'opens_at', 'closes_at', 'active', 'closed_days']);
        $branch = $moving && ($desk || $moving->job_id || ! $request->filled('branch')) ? $branches->firstWhere('id', $moving->branch_id)
            : ($branches->firstWhere('id', $request->integer('branch')) ?: $branches->first());
        $rules = Settings::get($branch?->id);
        $now = Date::now($rules['timezone']);
        $requiredStaff = $branch ? Calendar::team($branch->id, $kind) : [];
        $firstDay = $now->startOfWeek($rules['week_start'] % 7);
        $maxWeek = intdiv((int) $firstDay->diffInDays($now->startOfDay()) + $rules['horizon_days'], 7);
        $offset = min($maxWeek, max(0, $request->integer('week')));
        $week = $branch ? Calendar::week($branch, $firstDay->addWeeks($offset), $requiredStaff, $kind,
            $desk ? ($job?->user_id ?? $moving?->user_id) : auth()->id(), $moving?->id, $desk) : [];
        $search = $desk && ! $scoped ? trim(mb_substr((string) $request->string('q'), 0, 100)) : '';
        $visits = $this->visits($desk)
            ->when($scoped, fn ($q) => $q->where('job_id', $job->id)->where('kind', 'fitting'))
            ->when($search !== '', function ($q) use ($search, $rules) {
                $match = '%'.addcslashes($search, '\\%_').'%';
                $q->where(function ($q) use ($match, $search, $rules) {
                    $q->where('name', 'ilike', $match)->orWhere('phone', 'ilike', $match)
                        ->orWhereIn('job_id', DB::table('jobs')->where('branch_id', Desk::branch())->where('number', 'ilike', $match)->select('id'));
                    Phone::orWhereMatches($q, $search, $rules);
                });
            })
            ->when($request->filled('on'), function ($q) use ($request, $rules) {
                $data = $request->validate(['on' => ['date_format:Y-m-d']]);
                $date = Date::parse($data['on'], $rules['timezone']);
                $q->where('starts_at', '>=', $date->utc())->where('starts_at', '<', $date->addDay()->utc());
            })
            ->when($request->filled('filter'), function ($q) use ($request) {
                if ($request->input('filter') === 'follow_up') {
                    $q->where('status', 'no_show')->whereNull('follow_up');
                } else {
                    $q->where('status', (string) $request->string('filter'));
                }
            })
            ->orderByRaw("CASE WHEN status='checked_in' THEN 0 WHEN status IN ('confirmed','requested') THEN 1 WHEN status='no_show' AND follow_up IS NULL THEN 2 ELSE 3 END")
            ->orderByRaw("CASE WHEN status IN ('confirmed','requested','checked_in') THEN starts_at END")
            ->orderByDesc('starts_at')->paginate(20)->withQueryString();
        $events = DB::table('appointment_events')->whereIn('appointment_id', $visits->pluck('id'))
            ->orderBy('id')->get(['appointment_id', 'event', 'starts_at', 'created_at', 'reason', 'context'])->groupBy('appointment_id');
        $branchNames = DB::table('branches')->whereIn('id', $visits->pluck('branch_id'))->pluck('name', 'id');
        $names = $desk ? DB::table('users')->whereIn('id', $visits->pluck('staff_id'))->pluck('name', 'id') : [];
        $documents = Documents::summaries('appointment_id', $visits->pluck('id'));
        $visits->through(function ($v) use ($documents, $branchNames, $names, $events, $desk) {
            $view = collect($v)->only(['id', 'name', 'kind', 'event_date', 'status', 'starts_at', 'ends_at', 'revision', 'branch_id'])->all();
            if ($desk) {
                $view += ['phone' => $v->phone, 'staff' => $names[$v->staff_id] ?? null, 'follow_up' => $v->follow_up, 'job_id' => $v->job_id];
            }
            $view['slips'] = $documents[$v->id] ?? [];
            $view['context'] = json_decode($v->context, true) + array_intersect_key(Settings::get($v->branch_id), array_flip(['timezone', 'date_order', 'clock', 'early_minutes', 'grace_minutes']));
            $view['branch_name'] = $view['context']['branch_name'] ?? $branchNames[$v->branch_id] ?? '';
            $view['history'] = collect($events[$v->id] ?? [])->map(function ($event) use ($desk) {
                if (! $desk) {
                    unset($event->reason);
                }

                $event->context = json_decode($event->context, true);

                return $event;
            })->all();

            return $view;
        });
        $calendar = $desk && Desk::can('calendar.manage');
        $blocks = $calendar ? DB::table('appointment_blocks as b')->leftJoin('users as s', 's.id', '=', 'b.staff_id')
            ->where('branch_id', Desk::branch())->where('ends_at', '>', $now->utc())->orderBy('starts_at')
            ->get(['b.id', 'starts_at', 'ends_at', 'reason', 's.name as person']) : [];

        return Inertia::render('Visits', [
            'rules' => ['max_week' => $maxWeek] + array_intersect_key($rules, array_flip(['timezone', 'clock', 'date_order', 'measurement_minutes', 'fitting_minutes', 'lead_minutes', 'horizon_days', 'max_requests', 'phone_code', 'change_notice_minutes'])),
            'desk' => $desk, 'places' => $branches, 'place' => $branch, 'week' => $week, 'offset' => $offset, 'today' => $now->toDateString(),
            'team' => $desk ? $requiredStaff : [], 'blocks' => $blocks, 'visits' => $visits, 'requestKey' => (string) Str::uuid(),
            'roster' => $calendar ? collect($requiredStaff)->merge(Calendar::team(Desk::branch(), $kind === 'fitting' ? 'measurement' : 'fitting'))->unique('id')->values() : [],
            'moving' => $moving ? collect($moving)->only(['id', 'revision', 'name', 'phone', 'event_date', 'starts_at'])->all()
                + ['context' => json_decode($moving->context, true) + array_intersect_key(Settings::get($moving->branch_id), array_flip(['timezone', 'clock', 'date_order']))] : null,
            'job' => $job ? collect($job)->only(['id', 'name', 'phone', 'number', 'wearer', 'due_date'])->all() : null,
            'kind' => $kind, 'filter' => (string) $request->string('filter'), 'on' => (string) $request->string('on'),
            'openPlanner' => $desk && $request->boolean('new'), 'search' => $search, 'serverTime' => $now->getTimestampMs(),
        ]);
    }

    public function create(Request $request)
    {
        $fitting = $request->integer('job_id') > 0;
        $desk = $this->desk($request, $fitting);
        if ($desk && ! $fitting) {
            Desk::check('appointments.create');
        }
        $request->validate([
            'request_key' => ['required', 'uuid'], 'branch_id' => ['required', 'integer'],
            'job_id' => [$desk ? 'nullable' : 'prohibited', 'integer', 'min:1'], 'walk_in' => [$desk ? 'nullable' : 'prohibited', 'boolean'],
            'event_date' => ['nullable', 'date_format:Y-m-d'], 'staff_id' => [$desk ? 'nullable' : 'prohibited', 'integer', 'min:1'],
            'starts' => ['required_unless:walk_in,1', 'nullable', 'date_format:Y-m-d H:i'],
            'name' => ['required_without:job_id', 'nullable', 'string', 'max:120'],
            'phone' => ['required_without:job_id', 'nullable', 'string', 'max:32', 'regex:/^\+?[0-9][0-9 ()-]{6,29}[0-9]$/'],
        ]);
        Phone::check($request->phone);
        $walk = $desk && $request->boolean('walk_in');
        if ($walk) {
            Desk::check('appointments.check_in');
        }
        $branchId = $request->integer('branch_id');
        if ($desk) {
            abort_unless($branchId === Desk::branch(), 403);
        }
        DB::transaction(function () use ($request, $desk, $walk, $branchId) {
            Calendar::lock();
            $existing = DB::table('appointments')->where('request_key', $request->request_key)->first();
            if ($existing) {
                abort_unless($existing->created_by == auth()->id(), 409);

                return;
            }
            $branch = DB::table('branches')->where('active', true)->where('id', $branchId)->firstOrFail();
            $job = $desk && $request->integer('job_id') ? $this->fitting($request->integer('job_id'), true) : null;
            if ($job && DB::table('appointments')->where('job_id', $job->id)->where('kind', 'fitting')->whereIn('status', Calendar::BUSY)->exists()) {
                Calendar::fail('This suit already has a fitting. Reschedule the existing fitting first.');
            }
            $kind = $job ? 'fitting' : 'measurement';
            $customer = $desk ? $job?->user_id : auth()->id();
            if (! $desk && $this->visits(false)->where('kind', 'measurement')->whereIn('status', ['requested', 'confirmed'])
                ->where('ends_at', '>', now())->count() >= Settings::get($branchId)['max_requests']) {
                Calendar::fail('You reached the limit for upcoming measurements. Please manage your existing visits or contact the branch.');
            }
            $zone = Calendar::zone($branchId);
            $start = $walk ? Date::now($zone)->startOfMinute() : Calendar::wall($request->starts, $zone);
            if ($request->event_date && $request->event_date < $start->toDateString()) {
                Calendar::fail('Your event is before this visit. Choose an earlier visit.', 'event_date');
            }
            if ($job && $job->due_date && $start->toDateString() > $job->due_date) {
                Calendar::fail('The fitting falls after the promised date. Review the deadline with the customer first.');
            }
            [$staff,$end] = Calendar::allocate($branch, $kind, $customer, $start, $request->integer('staff_id') ?: null, $desk, null, $walk);
            $id = DB::table('appointments')->insertGetId([
                'context' => Calendar::context($branch), 'branch_id' => $branchId, 'user_id' => $customer, 'created_by' => auth()->id(), 'staff_id' => $staff,
                'name' => $job?->wearer ?: ($job?->name ?: $request->name), 'phone' => $job?->phone ?: $request->phone,
                'kind' => $kind, 'job_id' => $job?->id, 'starts_at' => $start->utc(), 'ends_at' => $end->utc(),
                'status' => $walk ? 'checked_in' : ($desk && Desk::can('appointments.confirm') ? 'confirmed' : 'requested'),
                'event_date' => $job ? null : $request->event_date, 'request_key' => $request->request_key, 'checked_in_at' => $walk ? now() : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->record($id, $walk ? 'walk_in' : 'booked', null, $desk);
        }, 3);
        $target = $desk ? '/desk/appointments' : '/book';
        if ($desk && ! Desk::can('appointments.view')) {
            $target = '/desk/tailoring/'.$request->integer('job_id');
        }

        return redirect($target)->with('success', $walk ? 'Visit checked in.' : ($desk ? 'Visit saved.' : 'Visit requested. Watch for confirmation from the branch.'));
    }

    public function change(Request $request, int $id)
    {
        $desk = $this->desk($request);
        $request->validate(['action' => [$desk ? 'in:confirm,check_in,cancel,no_show,reschedule,follow_up,close' : 'in:cancel,reschedule', 'required'],
            'revision' => 'required|integer', 'reason' => 'required_if:action,cancel,follow_up,close|nullable|string|max:280',
            'starts' => 'required_if:action,reschedule|nullable|date_format:Y-m-d H:i',
            'staff_id' => [$desk ? 'nullable' : 'prohibited', 'integer', 'min:1']]);
        $action = $request->action;
        if ($desk) {
            Desk::check('appointments.'.(['follow_up' => 'no_show', 'close' => 'check_in'][$action] ?? $action));
        }
        DB::transaction(function () use ($id, $desk, $action, $request) {
            Calendar::lock();
            $visit = $this->visits($desk)->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($request->integer('revision') != $visit->revision) {
                Calendar::fail('This visit changed. Refresh before continuing.');
            }
            $original = json_decode($visit->context, true) + Settings::get($visit->branch_id);
            $now = Date::now($original['timezone']);
            $start = Date::parse($visit->starts_at, 'UTC')->setTimezone($original['timezone']);
            $end = Date::parse($visit->ends_at, 'UTC')->setTimezone($original['timezone']);
            $state = $visit->status;
            $rules = ['confirm' => ['requested'], 'cancel' => ['requested', 'confirmed'], 'check_in' => ['confirmed'], 'no_show' => ['confirmed'], 'reschedule' => ['requested', 'confirmed'], 'follow_up' => ['no_show'], 'close' => ['checked_in']];
            if (! in_array($state, $rules[$action])) {
                Calendar::fail('This action is no longer available.');
            }
            if (! $desk && $now->addMinutes($original['change_notice_minutes'])->gte($start)) {
                Calendar::fail('The online change window has closed. Contact the branch to make changes.');
            }
            $changes = ['updated_at' => now(), 'revision' => $visit->revision + 1];
            if ($action === 'reschedule' || $action === 'confirm') {
                $target = ! $desk && ! $visit->job_id && $action === 'reschedule' ? ($request->integer('branch_id') ?: $visit->branch_id) : $visit->branch_id;
                $branch = DB::table('branches')->where('active', true)->where('id', $target)->firstOrFail();
                $zone = Calendar::zone($target);
                $at = $action === 'confirm' ? $start->setTimezone($zone) : Calendar::wall($request->starts, $zone);
                if ($action === 'reschedule') {
                    $changes += ['context' => Calendar::context($branch), 'branch_id' => $target];
                } elseif ($original['timezone'] !== $zone || $original[$visit->kind.'_minutes'] !== Settings::get($target)[$visit->kind.'_minutes']) {
                    Calendar::fail('The branch schedule changed. Reschedule this visit with the customer.');
                }
                if ($visit->event_date && $at->toDateString() > $visit->event_date) {
                    Calendar::fail('Please select a time before the event.');
                }
                if ($visit->job_id) {
                    $job = DB::table('jobs')->where('id', $visit->job_id)->where('branch_id', $visit->branch_id)->firstOrFail();
                    if (in_array($job->status, ['ready', 'completed', 'cancelled']) || ($job->due_date && $at->toDateString() > $job->due_date)) {
                        Calendar::fail('Review the job and its deadline with the branch before moving this fitting.');
                    }
                }
                [$staff,$to] = Calendar::allocate($branch, $visit->kind, $visit->user_id, $at,
                    $action === 'confirm' ? $visit->staff_id : ($request->integer('staff_id') ?: null), $desk, $id);
                $changes += ['starts_at' => $at->utc(), 'ends_at' => $to->utc(), 'staff_id' => $staff, 'reminded_at' => null,
                    'status' => $desk && Desk::can('appointments.confirm') ? 'confirmed' : 'requested'];
            } elseif ($action === 'cancel') {
                $changes['status'] = 'cancelled';
            } elseif ($action === 'close') {
                if ($visit->kind !== 'measurement' || $visit->job_id) {
                    Calendar::fail('Record the outcome in the tailoring job instead.');
                }
                $changes += ['status' => 'completed', 'completed_at' => now()];
            } elseif ($action === 'check_in') {
                if (! $now->isSameDay($start) || $now->lt($start->subMinutes($original['early_minutes'])) || $now->gte($end)) {
                    Calendar::fail('Check in during the allowed window before the visit ends.');
                }
                if (! in_array($visit->staff_id, array_column(Calendar::team($visit->branch_id, $visit->kind), 'id'))) {
                    Calendar::fail('The assigned staff member is unavailable. Reassign this visit first.');
                }
                $changes += ['status' => 'checked_in', 'checked_in_at' => now()];
            } elseif ($action === 'no_show') {
                if ($now->lt($start->addMinutes($original['grace_minutes']))) {
                    Calendar::fail('Wait until the grace period ends before marking a missed visit.');
                }
                $changes['status'] = 'no_show';
            } else {
                if ($visit->follow_up) {
                    Calendar::fail('Follow-up already recorded.');
                }
                $changes['follow_up'] = $request->reason;
            }
            DB::table('appointments')->where('id', $id)->update($changes);
            $this->record($id, $action, $request->reason, $desk);
        }, 3);

        return ($action === 'reschedule' ? redirect($desk ? '/desk/appointments' : '/book') : back())->with('success', 'Appointment updated.');
    }

    private function record(int $id, string $event, ?string $reason, bool $desk): void
    {
        $v = DB::table('appointments')->find($id);
        DB::table('appointment_events')->insert([
            'context' => $v->context, 'actor_id' => auth()->id(), 'appointment_id' => $id, 'event' => $event, 'status' => $v->status, 'staff_id' => $v->staff_id,
            'starts_at' => $v->starts_at, 'ends_at' => $v->ends_at, 'reason' => $reason, 'created_at' => now(),
        ]);
        Desk::audit('appointments.'.$event, 'appointment', $id, ['status' => $v->status, 'staff_id' => $v->staff_id, 'starts_at' => $v->starts_at], $v->branch_id);
        $place = json_decode($v->context, true)['branch_name'] ?? DB::table('branches')->where('id', $v->branch_id)->value('name');
        $when = Calendar::label($v);
        if ($v->status === 'confirmed' || $event === 'reschedule') {
            Documents::issue(ucfirst($v->kind).' slip', 'appointment_id', $v, ['Visit' => '#'.$v->id, 'Status at issue' => $v->status, 'Name' => $v->name, 'Time' => $when, 'Revision' => $v->revision]);
        }
        $message = ucfirst($v->kind)." at $place, $when. ".str_replace('_', ' ', ucfirst($v->status)).'.';
        if ($v->user_id && $event !== 'follow_up') {
            Desk::notify($v->user_id, 'Appointment update', $message, '/book');
        }
        if (! $desk || $event === 'no_show') {
            Desk::alert($v->branch_id, 'appointments.view', 'Visit '.$id, $message.($event === 'no_show' ? ' Call the customer and review the deadline.' : ''), '/desk/appointments');
        }
    }

    public function block(Request $request)
    {
        Desk::check('calendar.manage');
        $branch = Desk::branch();
        $request->validate(['date' => 'required|date_format:Y-m-d', 'from' => 'required|date_format:H:i',
            'until' => 'required|date_format:H:i', 'staff_id' => 'nullable|integer|min:1', 'reason' => 'required|string|max:180']);
        $a = Calendar::wall($request->date.' '.$request->from, Calendar::zone($branch));
        $b = Calendar::wall($request->date.' '.$request->until, Calendar::zone($branch));
        if ($a->gte($b) || $b->isPast()) {
            Calendar::fail('Choose a valid time range that ends in the future.');
        }
        $staff = $request->integer('staff_id') ?: null;
        if ($staff && ! in_array($staff, array_column(array_merge(Calendar::team($branch, 'measurement'), Calendar::team($branch, 'fitting')), 'id'), true)) {
            abort(403);
        }
        DB::transaction(function () use ($branch, $a, $b, $staff, $request) {
            Calendar::lock();
            $bookings = DB::table('appointments')->whereIn('status', Calendar::BUSY)->where('starts_at', '<', $b->utc())->where('ends_at', '>', $a->utc());
            if (($staff ? $bookings->where('staff_id', $staff) : $bookings->where('branch_id', $branch))->exists()) {
                Calendar::fail('Reschedule affected appointments before blocking this time.');
            }
            $row = ['branch_id' => $branch, 'staff_id' => $staff, 'starts_at' => $a->utc(), 'ends_at' => $b->utc()];
            if (DB::table('appointment_blocks')->where($row)->exists()) {
                Calendar::fail('Time already blocked.');
            }
            $id = DB::table('appointment_blocks')->insertGetId($row + ['reason' => $request->reason, 'created_at' => now()]);
            Desk::audit('calendar.block', 'appointment_block', $id, [], $branch);
        });

        return back()->with('success', 'Availability updated.');
    }

    public function unblock(int $id)
    {
        Desk::check('calendar.manage');
        DB::transaction(function () use ($id) {
            Calendar::lock();
            $n = DB::table('appointment_blocks')->where('branch_id', Desk::branch())->where('id', $id)->delete();
            abort_unless($n, 404);
            Desk::audit('calendar.unblock', 'appointment_block', $id, [], Desk::branch());
        });

        return back()->with('success', 'Time released.');
    }
}
