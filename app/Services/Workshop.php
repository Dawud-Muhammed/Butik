<?php

namespace App\Services;

use Carbon\CarbonImmutable as Day;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Workshop
{
    public static function event(object $job, string $action, ?string $note = null): void
    {
        DB::table('workshop_events')->insert(['job_id' => $job->id, 'user_id' => auth()->id(), 'created_at' => now(), 'action' => $action, 'note' => $note]);
        Desk::audit('workshop.'.$action, 'job', $job->id, ['revision' => $job->revision], $job->branch_id);
    }

    public static function visit(object $appointment, int $jobId): void
    {
        Cloth::assert($appointment->status === 'checked_in', 'Check the wearer in before recording the visit.');
        DB::table('appointments')->where('id', $appointment->id)->update(['status' => 'completed', 'completed_at' => now(), 'job_id' => $jobId, 'updated_at' => now(), 'revision' => DB::raw('revision+1')]);
        DB::table('appointment_events')->insert(['context' => $appointment->context, 'actor_id' => auth()->id(), 'appointment_id' => $appointment->id, 'event' => 'completed', 'status' => 'completed', 'starts_at' => $appointment->starts_at,
            'ends_at' => $appointment->ends_at, 'staff_id' => $appointment->staff_id, 'created_at' => now()]);
    }

    public static function activeStaff(int $branch, int $id, string $permission): void
    {
        Cloth::assert(in_array($id, Access::staffIds($branch, $permission), true), 'Select an active employee with the right permission at this branch.');
    }

    public static function plan(Request $r, object $job): array
    {
        Desk::check('jobs.schedule');
        Desk::check('jobs.assign');
        $a = $r->validate(['staff_id' => 'required|integer', 'inspector_id' => 'required|integer', 'start_date' => 'required|date_format:Y-m-d',
            'due_date' => 'required|date_format:Y-m-d', 'hours' => 'required|integer|min:1|max:600', 'note' => 'required|string|max:700']);
        self::activeStaff($job->branch_id, $a['staff_id'], 'tasks.start');
        self::activeStaff($job->branch_id, $a['inspector_id'], 'inspections.pass');
        if ($job->original_due_date && $job->due_date !== $a['due_date']) {
            Desk::check('jobs.revise_promise');
            $r->validate(['consent' => 'accepted']);
        }
        if ($job->event_date && Day::parse($a['due_date'])->diffInWeekdays(Day::parse($job->event_date)) < Settings::get($job->branch_id)['event_buffer_days']) {
            Desk::check('capacity.approve_rush');
            $r->validate(['rush' => 'accepted']);
        }
        WorkshopPlan::assign($job, $a['staff_id'], $a['start_date'], $a['due_date'], $a['hours']);
        DB::table('garments')->where('job_id', $job->id)->where('stage', '!=', 'passed')->update(['staff_id' => $a['staff_id'], 'due_date' => $a['due_date'], 'updated_at' => now()]);
        $note = "{$a['start_date']} to {$a['due_date']}. ".$a['note'];
        unset($a['note']);
        self::event($job, 'Schedule agreed', $note);
        if ($job->user_id && $job->original_due_date) {
            Desk::notify($job->user_id, $job->number, 'Workshop schedule updated. Please review your new dates.', '/tailoring');
        }
        Desk::notify((int) $a['staff_id'], $job->number, 'A tailoring job is assigned to you.', '/desk/tailoring/'.$job->id, $job->branch_id, 'tasks.start');

        return $a + ['hold_until' => $job->released_at ? null : now()->addDay()];
    }

    public static function quote(Request $r, object $job): array
    {
        Desk::check('quotes.record_acceptance');
        Desk::check($job->quote_id ? 'quotes.edit' : 'quotes.draft');
        Desk::check($job->quote_id ? 'designs.edit' : 'designs.create');
        if ($job->quote_id) {
            Desk::check('quotes.approve_change');
        }
        $a = $r->validate([
            'style' => 'required|string|max:1400', 'trim' => 'required|string|max:600', 'fit' => 'required|string|max:300', 'terms' => 'required|string|max:1000',
            'fitting' => 'required|string|max:350', 'witness' => 'required|string|max:300', 'accepted' => 'accepted', 'required_m' => 'required|decimal:0,3|between:0.001,9999',
            'labor' => 'required|decimal:0,3|between:0,10000000', 'materials' => 'required|decimal:0,3|between:0,10000000',
            'extras' => 'required|decimal:0,3|between:0,10000000', 'discount' => 'required|decimal:0,3|between:0,10000000',
            'delivery' => 'required|decimal:0,3|between:0,10000000', 'deposit_pct' => 'required|integer|between:1,100',
        ]);
        if ($a['discount'] > 0) {
            Desk::check('quotes.set_discount');
        }
        if ($a['deposit_pct'] != Measurements::settings($job->branch_id)['deposit']) {
            Desk::check('quotes.approve_change');
        }
        Cloth::assert($job->staff_id && $job->due_date >= WorkshopPlan::today($job->branch_id) && DB::table('work_allocations')->where('job_id', $job->id)->exists(), 'Schedule a lead tailor and reserve capacity first.');
        $measure = DB::table('measurement_sets')->find($job->measurement_id);
        Cloth::assert($measure && (bool) $measure->verified_at, 'Verify the current measurements before accepting this quote.');
        $rows = DB::table('job_materials as jm')->join('cloth_rolls as r', 'r.id', '=', 'jm.roll_id')->where('jm.job_id', $job->id)
            ->whereIn('jm.state', ['reserved', 'issued', 'settled'])->get(['r.code', 'r.unit', 'r.description', 'r.lot', 'r.job_id as owner', 'jm.quantity']);
        Cloth::assert($rows->where('unit', 'm')->sum('quantity') >= Cloth::units($a['required_m'], 'm'), 'Reserve enough cloth for this quote first.');
        Cloth::assert(! $rows->every(fn ($x) => $x->owner !== null) || Money::parse($a['materials']) === 0, 'Do not charge for customer-supplied cloth. Itemize purchased extras separately.');
        $a += ['rolls' => $rows, 'due_date' => $job->due_date, 'wearer' => $job->wearer];
        $terms = Sales::snapshot($job->branch_id);
        $rules = Measurements::settings($job->branch_id);
        $a['fitting_count'] = $rules['fitting_count'];
        $a['terms_at_issue'] = $terms;
        $a['event_date'] = $job->event_date;
        $a['measurement_version'] = $measure->version;
        $total = 0;
        foreach (['labor', 'materials', 'extras', 'delivery', 'discount'] as $field) {
            $total += Money::parse((string) $a[$field], $terms, $field) * ($field === 'discount' ? -1 : 1);
        }
        Cloth::assert($total > 0, 'The quotation must have a positive total.');
        $discount = Money::parse($a['discount'], $terms);
        if ($discount > Money::portion($total + $discount, $rules['quote_discount_limit'], 100)) {
            Desk::check('quotes.approve_change');
        }
        $a['tax'] = Money::portion($total, $terms['tax_bps'], $terms['tax_inclusive'] ? 10000 + $terms['tax_bps'] : 10000);
        $total += $terms['tax_inclusive'] ? 0 : $a['tax'];
        $deposit = max(1, Money::portion($total, $a['deposit_pct'], 100));
        $orderId = $job->order_id;
        if (! $orderId) {
            $orderId = TailorBill::create($job->branch_id, $job->user_id, $job->payer ?: $job->name, $job->phone, $job->number, $total, $deposit);
        } else {
            TailorBill::revise($orderId, $total, $deposit);
        }
        DB::table('orders')->where('id', $orderId)->update(['tax' => $a['tax'], 'delivery_fee' => Money::parse($a['delivery'], $terms), 'discount' => Money::parse($a['discount'], $terms)]);
        $version = 1 + DB::table('tailor_quotes')->where('job_id', $job->id)->count();
        $quoteId = DB::table('tailor_quotes')->insertGetId(['job_id' => $job->id, 'version' => $version, 'measurement_id' => $job->measurement_id,
            'user_id' => auth()->id(), 'details' => json_encode($a, JSON_THROW_ON_ERROR), 'total' => $total, 'deposit' => $deposit, 'created_at' => now(), 'updated_at' => now()]);
        Documents::order(DB::table('orders')->find($orderId), 'Tailoring quote', null, [
            'Revision' => $version, 'Wearer' => $job->wearer, 'Design' => $a['style'], 'Accessories' => $a['trim'],
            'Fit' => $a['fit'], 'Fittings' => $a['fitting'], 'Fittings per garment' => $a['fitting_count'], 'Terms' => $a['terms'], 'Measurement version' => $measure->version,
            'Deposit' => Money::format($deposit, $terms), 'Promised date' => $job->due_date, 'Event date' => $job->event_date,
        ]);
        self::event($job, 'Accepted quote v'.$version, 'Recorded customer acceptance.');

        return ['status' => $job->released_at ? $job->status : 'quoted', 'order_id' => $orderId, 'quote_id' => $quoteId, 'original_due_date' => $job->original_due_date ?: $job->due_date,
            'hold_until' => $job->released_at ? null : now()->addDay()];
    }

    public static function release(object $job, ?object $order): array
    {
        Desk::check('jobs.release_cutting');
        Desk::check('materials.issue');
        Cloth::assert($job->status === 'quoted' && ! $job->released_at && $job->quote_id && $order, 'Approve the design and price first.');
        $quote = DB::table('tailor_quotes')->find($job->quote_id);
        $measure = DB::table('measurement_sets')->find($job->measurement_id);
        $errors = [];
        if (! $measure?->verified_at || $quote->measurement_id !== $job->measurement_id) {
            $errors[] = 'verified measurements and a matching approved quote';
        }
        if ($order->paid < $quote->deposit || $order->status !== 'confirmed') {
            $errors[] = 'verified deposit';
        }
        if (! $job->staff_id || ! $job->due_date || $job->due_date < WorkshopPlan::today($job->branch_id) || ! DB::table('work_allocations')->where('job_id', $job->id)->exists()) {
            $errors[] = 'valid capacity and deadline';
        }
        if (! Cloth::holds($job->id)->exists()) {
            $errors[] = 'reserved fabric';
        }
        Cloth::assert(! $errors, 'Before cutting, confirm '.implode(', ', $errors).'.');
        self::activeStaff($job->branch_id, $job->staff_id, 'tasks.start');
        self::activeStaff($job->branch_id, $job->inspector_id, 'inspections.pass');
        // Absences or bookings added after the quotation may have consumed the planned hours.
        WorkshopPlan::assign($job, $job->staff_id, max(WorkshopPlan::today($job->branch_id), $job->start_date), $job->due_date, $job->hours);
        Cloth::move($job->id, 'issued');
        DB::table('garments')->where('job_id', $job->id)->update(['stage' => 'cutting', 'updated_at' => now()]);
        self::event($job, 'Cutting released', 'Approved measurements v'.$measure->version);

        return ['status' => 'cutting', 'released_at' => now(), 'hold_until' => null, 'deposit_received_at' => now()];
    }

    public static function step(Request $r, object $job, object $order): array
    {
        Cloth::assert($job->released_at && $order->paid >= $order->deposit, 'Confirm release and deposit first.');
        $d = $r->validate(['piece' => 'required|integer', 'outcome' => 'required|in:advance,correct', 'note' => 'required|string|max:900', 'due_date' => 'nullable|date_format:Y-m-d']);
        $piece = DB::table('garments')->where('job_id', $job->id)->find($d['piece']);
        abort_unless($piece, 404);
        $correction = $d['outcome'] === 'correct';
        if ($correction) {
            Cloth::assert(in_array($piece->stage, ['fitting', 'inspection']), 'Only a fitting or inspection can request a correction.');
        }
        [$permission,$next] = match ($piece->stage) {
            'cutting' => ['tasks.complete', 'sewing'],
            'sewing' => ['tasks.complete', 'fitting'],
            'fitting' => ['fittings.record_outcome', $correction ? 'alteration' : 'inspection'],
            'alteration' => ['alterations.complete', 'fitting'],
            'inspection' => [$correction ? 'inspections.fail' : 'inspections.pass', $correction ? 'alteration' : 'passed'],
            default => abort(422, 'Invalid piece state.'),
        };
        Desk::check($permission);
        if (! Desk::can('jobs.assign')) {
            $responsible = match ($piece->stage) {
                'inspection' => [$job->inspector_id],
                'fitting' => [$job->staff_id, $job->measurer_id],
                default => [$job->staff_id],
            };
            abort_unless(in_array(auth()->id(), $responsible, true), 403);
        }
        $approved = $piece->fittings_approved;
        if ($piece->stage === 'fitting') {
            $r->validate(['attended' => 'accepted']);
            $appointment = DB::table('appointments')->where('job_id', $job->id)->where('kind', 'fitting')->whereIn('status', VisitCalendar::BUSY)->lockForUpdate()->first();
            if ($appointment) {
                self::visit($appointment, $job->id);
            } elseif (DB::table('appointments')->where('job_id', $job->id)->where('kind', 'fitting')->latest('id')->value('status') === 'no_show') {
                $r->validate(['walk_in' => 'accepted']);
            }
            if ($correction) {
                Desk::check('fittings.add_adjustment');
            } else {
                $quote = DB::table('tailor_quotes')->where('id', $job->quote_id)->value('details');
                $required = (int) (json_decode($quote, true)['fitting_count'] ?? 1);
                $approved = min($required, $approved + 1);
                if ($approved < $required) {
                    $next = 'fitting';
                }
                $d['note'] = "Fitting {$approved} of {$required}. ".$d['note'];
            }
        }
        if ($piece->stage === 'inspection' && ! $correction) {
            $r->validate(['inspected' => 'accepted']);
        }
        if ($correction) {
            if ($piece->stage === 'fitting') {
                Desk::check('alterations.open');
            }
            Cloth::assert(! empty($d['due_date']) && $d['due_date'] >= WorkshopPlan::today($job->branch_id) && $d['due_date'] <= $job->due_date, 'Give the alteration a follow-up date within the current promise. Reschedule first if needed.');
        }
        DB::table('garments')->where('id', $piece->id)->update(['stage' => $next, 'fittings_approved' => $approved, 'due_date' => $d['due_date'] ?? $job->due_date,
            'finished_at' => $next === 'passed' ? now() : null, 'updated_at' => now()]);
        self::event($job, $piece->kind.' · '.$piece->stage.' → '.$next, $d['note'].(! empty($d['due_date']) ? ' Due '.$d['due_date'] : ''));
        $stages = DB::table('garments')->where('job_id', $job->id)->pluck('stage')->all();
        foreach (['cutting', 'sewing', 'alteration', 'fitting', 'inspection'] as $candidate) {
            if (in_array($candidate, $stages, true)) {
                if ($candidate === 'inspection' && $job->status !== 'inspection') {
                    Desk::notify($job->inspector_id, $job->number, 'The garments are ready for inspection.', '/desk/tailoring/'.$job->id, $job->branch_id, 'inspections.pass');
                }
                if ($candidate === 'fitting' && $job->status !== 'fitting' && $job->user_id) {
                    Desk::notify($job->user_id, $job->number, 'Your garments are ready for a fitting. Please contact the branch.', '/tailoring');
                }

                return ['status' => $candidate];
            }
        }

        return ['status' => 'inspection'];
    }
}
