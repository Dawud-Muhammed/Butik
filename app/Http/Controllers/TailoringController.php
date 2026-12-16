<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Cloth;
use App\Services\Desk;
use App\Services\Measurements;
use App\Services\Money;
use App\Services\Phone;
use App\Services\Sales;
use App\Services\TailorBill;
use App\Services\VisitCalendar;
use App\Services\Workshop;
use App\Services\WorkshopPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class TailoringController extends Controller
{
    private function team(string $permission)
    {
        return DB::table('users')->whereIn('id', Access::staffIds(Desk::branch(), $permission))->orderBy('name')->get(['id', 'name']);
    }

    private function jobs()
    {
        $q = DB::table('jobs')->where('branch_id', Desk::branch());
        if (Desk::can('jobs.assign') || (! Desk::can('jobs.view_assigned') && (Desk::can('jobs.view') || Desk::can('materials.reserve')))) {
            return $q;
        }
        Desk::check('jobs.view_assigned');
        $id = auth()->id();

        return $q->where(fn ($q) => $q->where('measurer_id', $id)->orWhere('staff_id', $id)->orWhere('inspector_id', $id));
    }

    private function visit(int $id, bool $lock = false)
    {
        $q = DB::table('appointments')->where('branch_id', Desk::branch())->where('kind', 'measurement');
        if ($lock) {
            $q->lockForUpdate();
        }
        $visit = $q->find($id);
        abort_unless($visit, 404);
        Cloth::assert($visit->status === 'checked_in' && ! $visit->job_id, 'This measurement visit needs to be checked in and unused.');
        if (Desk::can('jobs.view_assigned') && ! Desk::can('jobs.assign')) {
            abort_unless(! $visit->staff_id || $visit->staff_id === auth()->id(), 403);
        }

        return $visit;
    }

    public function customer()
    {
        $rows = DB::table('jobs as j')->join('branches as b', 'b.id', '=', 'j.branch_id')
            ->leftJoin('tailor_quotes as q', 'j.quote_id', '=', 'q.id')->where('j.user_id', auth()->id())
            ->orderByDesc('j.id')->get(['j.number', 'j.status', 'j.wearer', 'j.event_date', 'j.order_id', 'j.due_date', 'j.original_due_date', 'b.name as branch', 'b.phone', 'q.total', 'q.deposit', 'q.details']);
        foreach ($rows as $row) {
            $row->details = array_intersect_key(json_decode($row->details ?? '{}', true), array_flip(['style', 'trim', 'terms', 'fit', 'fitting', 'fitting_count', 'labor', 'materials', 'extras', 'discount', 'delivery', 'terms_at_issue', 'tax']));
            if ($row->status === 'draft') {
                $row->due_date = null;
            }
        }

        return Inertia::render('Tailoring', ['personal' => true, 'jobs' => $rows]);
    }

    public function index(Request $r)
    {
        if ($r->integer('job')) {
            return redirect('/desk/tailoring/'.$r->integer('job'));
        }
        $branch = Desk::branch();
        $fields = ['id', 'number', 'status', 'due_date', 'staff_id', 'party', 'event_date', 'original_due_date', 'measurement_id', 'quote_id'];
        if (Desk::can('wearers.view') || Desk::can('jobs.view_assigned')) {
            $fields[] = 'wearer';
        }
        if (Desk::can('jobs.view')) {
            array_push($fields, 'name', 'phone');
        }
        $jobs = $this->jobs()->select($fields)->selectRaw('blocker IS NOT NULL as blocked')->orderByRaw('due_date asc nulls last, id desc')->get();
        $props = ['jobs' => $jobs, 'today' => WorkshopPlan::today(Desk::branch())];
        if (Desk::can('jobs.create')) {
            $props['intakeKey'] = Str::uuid()->toString();
            $props['measurers'] = $this->team('measurements.record');
            if ($r->integer('appointment')) {
                $visit = $this->visit($r->integer('appointment'));
                $props['visit'] = collect($visit)->only('id', 'staff_id', 'name', 'phone', 'event_date')->all();
            }
        }
        if (Desk::can('capacity.view')) {
            $props['tailors'] = $this->team('tasks.start');
            $props['booked'] = DB::table('work_allocations as a')->join('jobs as j', 'a.job_id', '=', 'j.id')->where('j.branch_id', $branch)
                ->where('day', '>=', $props['today'])->orderBy('day')->get(['a.day', 'a.staff_id', 'a.hours', 'j.number']);
            $props['limits'] = DB::table('tailor_capacity')->where('branch_id', $branch)->where('day', '>=', $props['today'])->orderBy('day')->get();
        }
        if (Desk::can('measure_forms.manage')) {
            $props['settings'] = Measurements::settings($branch);
        }

        return Inertia::render('Tailoring', $props);
    }

    public function capacity(Request $r)
    {
        Desk::check('capacity.manage');
        $d = $r->validate(['staff_id' => 'required|integer', 'day' => 'required|date_format:Y-m-d|after_or_equal:'.WorkshopPlan::today(Desk::branch()), 'hours' => 'required|integer|between:0,16']);
        DB::transaction(function () use ($d) {
            VisitCalendar::lock();
            Workshop::activeStaff(Desk::branch(), $d['staff_id'], 'tasks.start');
            $key = ['staff_id' => $d['staff_id'], 'day' => $d['day']];
            Cloth::assert(DB::table('work_allocations')->where($key)->sum('hours') <= $d['hours'], 'Reschedule existing jobs before reducing capacity.');
            DB::table('tailor_capacity')->updateOrInsert($key, ['hours' => $d['hours'], 'branch_id' => Desk::branch()]);
            Desk::audit('capacity.changed', 'user', $d['staff_id'], $d);
        });

        return back()->with('success', 'Daily hours updated.');
    }

    public function settings(Request $r)
    {
        Desk::check('measure_forms.manage');
        Desk::check('measure_forms.publish');
        $d = $r->validate(['deposit' => 'required|integer|between:1,100', 'extra' => 'nullable|string|max:500', 'version' => 'required|integer']);
        $extra = array_values(array_filter(array_map('trim', explode("\n", $d['extra'] ?? ''))));
        foreach ($extra as $field) {
            Cloth::assert((bool) preg_match('/^[\pL][\pL\pM\pN -]{0,44}$/u', $field), 'Use short measurement names with letters, numbers or hyphens.');
        }
        $all = array_merge($extra, ...array_values(Measurements::FIELDS));
        Cloth::assert(count($all) === count(array_unique($all)) && count($extra) <= 15, 'Use at most 15 unique new fields.');
        DB::transaction(function () use ($d, $extra) {
            $branch = Desk::branch();
            DB::table('branches')->lockForUpdate()->find($branch);
            $s = Measurements::settings($branch);
            Cloth::assert($s['version'] == $d['version'], 'The template changed. Reload first.');
            DB::table('workshop_settings')->updateOrInsert(['branch_id' => $branch], ['extra_fields' => json_encode($extra), 'deposit' => $d['deposit'], 'version' => $s['version'] + 1]);
            Desk::audit('measurement_template.published', 'branch', $branch, ['version' => $s['version'] + 1]);
        });

        return back()->with('success', 'New template published. Existing entries keep their original fields.');
    }

    public function store(Request $r)
    {
        Desk::check('jobs.create');
        Desk::check('wearers.create');
        $d = $r->validate(['name' => 'required|string|max:130', 'phone' => 'required|string|max:30|regex:/^\+?[\d ()-]{7,30}$/',
            'payer' => 'nullable|string|max:130', 'wearer' => 'required|string|max:130', 'party' => 'nullable|string|max:80', 'event_date' => 'nullable|date_format:Y-m-d|after_or_equal:'.WorkshopPlan::today(Desk::branch()),
            'contact' => 'required|string|max:180', 'summary' => 'nullable|string|max:800', 'measurer_id' => 'required|integer', 'intake_key' => 'required|uuid']);
        $r->validate(['present' => 'accepted', 'pieces' => 'required|array|min:1|max:3', 'pieces.*' => 'distinct|in:Jacket,Trousers,Waistcoat', 'stock_order' => 'nullable|string|max:100', 'appointment' => 'nullable|integer', 'email' => 'nullable|email|max:200']);
        Phone::check($r->phone);
        $id = DB::transaction(function () use ($r, $d) {
            $branch = Desk::branch();
            VisitCalendar::lock();
            $exists = DB::table('jobs')->where('intake_key', $d['intake_key'])->first();
            if ($exists) {
                abort_unless($branch === $exists->branch_id && $exists->created_by === auth()->id(), 403);

                return $exists->id;
            }
            $visit = $r->integer('appointment') ? $this->visit($r->integer('appointment'), true) : null;
            if (Desk::can('jobs.view_assigned') && ! Desk::can('jobs.assign')) {
                abort_unless((int) $d['measurer_id'] === auth()->id(), 403);
            }
            Workshop::activeStaff($branch, $d['measurer_id'], 'measurements.record');
            $user = $visit?->user_id;
            if (! $user && $r->filled('email')) {
                $r->validate(['link' => 'accepted']);
                $user = DB::table('users')->where('kind', 'customer')->where('active', true)->where('email', strtolower($r->email))->first(['id', 'phone']);
                $user = $user && $user->phone && Phone::key($d['phone']) === Phone::key($user->phone) ? $user->id : null;
                Cloth::assert((bool) $user, 'The email and phone must both match an active customer account. Leave email empty for an unlinked walk-in.');
            }
            if ($r->filled('stock_order')) {
                Desk::check('orders.view');
                $r->validate(['stock_consent' => 'accepted']);
                $order = DB::table('orders')->where('branch_id', $branch)->where('number', strtoupper($r->stock_order))
                    ->where('user_id', $user)->where('kind', '!=', 'tailoring')->whereColumn('paid', 'total')
                    ->whereIn('status', ['confirmed', 'preparing', 'ready', 'completed'])->where('refunded', 0)
                    ->lockForUpdate()->first();
                Cloth::assert($order && ($user || ($order->phone && Phone::key($order->phone) === Phone::key($d['phone']))),
                    'Check the customer, branch and paid order number. This purchase must belong to this customer.');
                $d['stock_order_id'] = $order->id;
            }
            $number = 'MTM-'.strtoupper(Str::random(10));
            $id = DB::table('jobs')->insertGetId($d + ['context' => json_encode(Sales::snapshot($branch)), 'branch_id' => $branch, 'created_by' => auth()->id(), 'user_id' => $user, 'number' => $number, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($r->pieces as $kind) {
                DB::table('garments')->insert(['job_id' => $id, 'kind' => $kind, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($visit) {
                Workshop::visit($visit, $id);
            }
            Workshop::event(DB::table('jobs')->find($id), $visit ? 'Checked in · visit #'.$visit->id : 'Walk-in');
            Desk::notify($d['measurer_id'], $number, 'A wearer is ready to be measured.', '/desk/tailoring/'.$id, $branch, 'measurements.record');
            if ($user) {
                Desk::notify($user, $number, 'We opened your tailoring record. You can follow progress here.', '/tailoring');
            }

            return $id;
        });

        return redirect('/desk/tailoring/'.$id)->with('success', 'Workshop ticket opened.');
    }

    public function show(int $id)
    {
        $job = $this->jobs()->find($id);
        abort_unless($job, 404);
        $internal = Desk::can('jobs.assign') || Desk::can('jobs.view_assigned');
        if (! $internal) {
            unset($job->summary,$job->blocker);
        }
        if (! Desk::can('jobs.view')) {
            unset($job->payer,$job->name,$job->phone,$job->contact,$job->party,$job->user_id);
        }
        if (! Desk::can('orders.view') || ! Desk::can('jobs.view')) {
            unset($job->stock_order_id);
        }
        if (! Desk::can('wearers.view') && ! $internal) {
            unset($job->wearer);
        }
        $props = ['job' => $job, 'today' => WorkshopPlan::today(Desk::branch()), 'pieces' => DB::table('garments')->where('job_id', $id)->orderBy('id')->get(),
            'settings' => Measurements::settings($job->branch_id), 'team' => DB::table('users')->whereIn('id', array_filter([$job->staff_id, $job->inspector_id, $job->measurer_id]))->pluck('name', 'id')];
        if (Desk::can('jobs.assign')) {
            $props['tailors'] = $this->team('tasks.start');
            $props['inspectors'] = $this->team('inspections.pass');
        }
        if ($internal) {
            $props['events'] = DB::table('workshop_events as e')->leftJoin('users as u', 'e.user_id', '=', 'u.id')->where('job_id', $id)->latest('e.id')->get(['e.*', 'u.name']);
            $props['allocations'] = DB::table('work_allocations')->where('job_id', $id)->orderBy('day')->get();
        }
        $assigned = Desk::can('jobs.assign') || in_array(auth()->id(), [$job->staff_id, $job->measurer_id, $job->inspector_id], true);
        if ($assigned && Desk::can('measurements.view_job_version')) {
            $props['fields'] = Measurements::fields($job);
            $props['versions'] = DB::table('measurement_sets as m')->join('users as u', 'm.user_id', '=', 'u.id')->where('job_id', $id)
                ->when(! Desk::can('measurements.history'), fn ($q) => $q->where('m.id', $job->measurement_id)->whereNotNull('verified_at'))
                ->latest('version')->get(['m.*', 'u.name'])->map(function ($m) {
                    $m->data = Measurements::read($m);
                    unset($m->payload);

                    return $m;
                });
        }
        if ($assigned && Desk::can('designs.view_job_version')) {
            $pricing = Desk::can('quotes.print') || Desk::can('quotes.draft');
            $props['quotes'] = DB::table('tailor_quotes')->where('job_id', $id)->when(! $pricing, fn ($q) => $q->where('id', $job->quote_id))->latest('version')->get()->map(function ($q) use ($pricing) {
                $q->details = json_decode($q->details, true);
                if (! $pricing) {
                    unset($q->deposit,$q->total);
                    $q->details = array_intersect_key($q->details, array_flip(['style', 'trim', 'fit', 'fitting', 'fitting_count', 'rolls']));
                }

                return $q;
            });
        }
        if (Desk::can('materials.view_available') || Desk::can('materials.record_usage') || Desk::can('customer_cloth.return')) {
            $props['materials'] = DB::table('job_materials as a')->join('cloth_rolls as r', 'a.roll_id', '=', 'r.id')->where('a.job_id', $id)->orderByDesc('a.id')
                ->get(['a.*', 'r.code', 'r.description', 'r.unit', 'r.job_id as entrusted']);
            $props['rolls'] = DB::table('cloth_rolls')->where('branch_id', $job->branch_id)->where(fn ($q) => $q->where('job_id', $id)
                ->when(Desk::can('materials.reserve'), fn ($q) => $q->orWhereNull('job_id')))
                ->orderBy('code')->get(['id', 'code', 'unit', 'on_hand', 'reserved', 'description', 'job_id', 'location', 'condition']);
        }
        if ($job->order_id && (Desk::can('orders.view') || Desk::can('jobs.release_cutting'))) {
            $props['bill'] = DB::table('orders')->select('id', 'number', 'total', 'deposit', 'paid', 'status', 'cancellation', 'receipt_header')->find($job->order_id);
            $props['bill']->receipt_header = json_decode($props['bill']->receipt_header, true);
        }

        return Inertia::render('Job', $props);
    }

    public function modify(Request $r, int $id, string $action)
    {
        DB::transaction(function () use ($r, $id, $action) {
            $job = $this->jobs()->lockForUpdate()->find($id);
            abort_unless($job, 404);
            if (in_array($action, ['measure', 'prefill', 'quote'], true) && ! Desk::can('jobs.assign')) {
                abort_unless($job->measurer_id === auth()->id(), 403);
            }
            Cloth::assert($job->revision === $r->integer('revision'), 'Someone updated this job. Refresh and review the changes first.');
            Cloth::assert(! in_array($job->status, ['completed', 'cancelled']) && ($job->status !== 'ready' || $action === 'cancel'), 'This ticket is closed.');
            $order = $job->order_id ? DB::table('orders')->lockForUpdate()->find($job->order_id) : null;
            if (! in_array($action, ['cancel', 'balance', 'return', 'remove', 'block', 'unblock', 'plan'])) {
                Cloth::assert(! $job->blocker && ! $order?->cancellation, 'Resolve the blocker or cancellation first.');
            }
            if (in_array($action, ['measure', 'prefill', 'reserve', 'remove', 'release'])) {
                Cloth::assert(! $job->released_at, 'The cutting ticket is frozen. Use the fitting and alteration record.');
            }
            $changes = [];
            $note = fn () => $r->validate(['note' => 'required|string|max:600'])['note'];
            switch ($action) {
                case 'prefill':
                    Desk::check('measurements.history');
                    Desk::check('measurements.record');
                    $r->validate(['prior' => 'required|string|max:80', 'present' => 'accepted', 'confirmed' => 'accepted']);
                    Cloth::assert(! $job->released_at && ! $job->measurement_id && (bool) $job->user_id, 'Start with an empty record linked to a customer.');
                    $old = $this->jobs()->where('number', strtoupper($r->prior))->where('user_id', $job->user_id)->where('wearer', $job->wearer)->where('status', 'completed')->first();
                    $source = $old ? DB::table('measurement_sets')->whereNotNull('verified_at')->where('job_id', $old->id)->find($old->measurement_id) : null;
                    Cloth::assert((bool) $source, 'Use a completed ticket for this account and wearer at this branch that you can access.');
                    $previous = Measurements::read($source);
                    $r->replace(['unit' => $previous['unit'], 'values' => $previous['values'], 'reason' => 'Recheck from '.$old->number.' v'.$source->version, 'present' => 1]);
                    $changes = ['measurement_id' => Measurements::write($job, $r, $source->id), 'status' => 'draft'];
                    Workshop::event($job, 'Recheck in person', $r->reason);
                    break;
                case 'measure':
                    Desk::check('measurements.record');
                    $changes = ['measurement_id' => Measurements::write($job, $r), 'status' => 'draft'];
                    Workshop::event($job, $r->boolean('verify') ? 'Measurements verified' : 'Measurement draft saved');
                    break;
                case 'plan':
                    $changes = Workshop::plan($r, $job);
                    break;
                case 'reserve':
                    Desk::check('materials.reserve');
                    $a = $r->validate(['roll' => 'required|integer', 'quantity' => 'required|decimal:0,3|between:0.001,100000']);
                    Cloth::reserve($job, $a['roll'], $a['quantity']);
                    $changes = ['status' => 'draft', 'hold_until' => now()->addDay()];
                    Workshop::event($job, 'Cloth reserved');
                    break;
                case 'remove':
                    Desk::check('materials.reserve');
                    $r->validate(['line' => 'required|integer|min:1']);
                    Cloth::assert(Cloth::holds($id)->where('id', $r->integer('line'))->exists(), 'This reservation is unavailable.');
                    Cloth::move($id, 'released', $r->integer('line'));
                    $changes = ['status' => 'draft'];
                    Workshop::event($job, 'Reservation released');
                    break;
                case 'balance':
                    Desk::check('materials.record_usage');
                    $qty = 'required|decimal:0,3|between:0,100000';
                    $a = $r->validate(['line' => 'required|integer', 'used' => $qty, 'waste' => $qty, 'remnant' => $qty, 'note' => 'nullable|string|max:500']);
                    Cloth::balance($id, $a['line'], $a);
                    Workshop::event($job, 'Material reconciled', $a['note'] ?? null);
                    break;
                case 'return':
                    Desk::check('customer_cloth.return');
                    Cloth::returnProperty($id, $r->integer('roll'), $note());
                    Workshop::event($job, 'Returned customer cloth', $r->note);
                    break;
                case 'quote':
                    $changes = Workshop::quote($r, $job);
                    break;
                case 'release':
                    $changes = Workshop::release($job, $order);
                    break;
                case 'step':
                    Cloth::assert((bool) $order, 'No accepted quote.');
                    $changes = Workshop::step($r, $job, $order);
                    break;
                case 'block':
                    abort_unless(Desk::can('jobs.block') || Desk::can('tasks.report_blocker'), 403);
                    $changes = ['blocker' => $note()];
                    Workshop::event($job, 'Work blocked', $r->note);
                    Desk::alert($job->branch_id, 'jobs.unblock', $job->number, 'A workshop blocker needs attention.', '/desk/tailoring/'.$id);
                    break;
                case 'unblock':
                    Desk::check('jobs.unblock');
                    $changes = ['blocker' => null];
                    Workshop::event($job, 'Resolved blocker', $note());
                    break;
                case 'ready':
                    Desk::check('jobs.mark_ready');
                    abort_unless(Desk::can('jobs.assign') || $job->inspector_id === auth()->id(), 403);
                    Cloth::assert($job->released_at && ! DB::table('garments')->where('job_id', $id)->where('stage', '!=', 'passed')->exists(), 'Every piece must pass inspection first.');
                    Cloth::settled($id);
                    Cloth::assert(! DB::table('appointments')->where('job_id', $id)->whereIn('status', VisitCalendar::BUSY)->exists(), 'Resolve the open fitting first.');
                    TailorBill::ready($job->order_id);
                    $changes = ['status' => 'ready', 'ready_at' => now(), 'reconciled_at' => now()];
                    DB::table('work_allocations')->where('job_id', $id)->delete();
                    Workshop::event($job, 'Ready for collection');
                    break;
                case 'cancel':
                    Desk::check('jobs.cancel');
                    $r->validate(['refund' => 'nullable|decimal:0,3|between:0,100000000']);
                    $reason = $note();
                    $refund = $r->filled('refund') ? Money::parse((string) $r->refund, null, 'refund') : null;
                    if ($refund !== null && $order && $refund !== $order->paid) {
                        Desk::check('refunds.approve');
                    }
                    Cloth::move($id, 'released');
                    Cloth::settled($id);
                    Cloth::assert(! DB::table('appointments')->where('job_id', $id)->whereIn('status', VisitCalendar::BUSY)->exists(), 'Resolve outstanding fitting appointments first.');
                    if ($order) {
                        TailorBill::cancel($order->id, $refund, $reason);
                    }
                    $changes = ['status' => 'cancelled', 'hold_until' => null];
                    DB::table('work_allocations')->where('job_id', $id)->delete();
                    Workshop::event($job, 'Cancelled', $reason);
                    break;
                default:abort(404);
            }
            DB::table('jobs')->where('id', $id)->update($changes + ['revision' => $job->revision + 1, 'updated_at' => now()]);
        }, 3);

        return back()->with('success', 'Ticket updated.');
    }
}
