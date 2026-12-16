<?php

namespace Database\Seeders;

use App\Services\Documents;
use App\Services\Measurements;
use App\Services\Money;
use App\Services\Sales;
use App\Services\Settings;
use App\Services\VisitCalendar;
use App\Services\WorkshopPlan;
use Carbon\CarbonImmutable as Date;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Two synthetic local tickets. Insert history directly so seeding never mails customers. */
class DemoJobsSeeder extends Seeder
{
    private const TOTAL = 1800000;

    private const HALF = 900000;

    public function run(): void
    {
        if (! Settings::demo()) {
            return;
        }

        DB::transaction(function () {
            VisitCalendar::lock();
            $branch = DB::table('branches')->where('code', 'BDR')->where('active', true)->first();
            if (! $branch) {
                return;
            }

            $staff = [];
            foreach (['customer', 'manager', 'measurer', 'tailor', 'inspector', 'cashier'] as $role) {
                $staff[$role] = DB::table('users')->where('email', "$role@butik.test")->first();
                if (! $staff[$role]) {
                    return;
                }
            }

            foreach ([true, false] as $completed) {
                $number = $completed ? 'MTM-DEMO-042' : 'MTM-DEMO-043';
                if (DB::table('jobs')->where('number', $number)->exists()) {
                    continue;
                }
                $roll = DB::table('cloth_rolls')->where('branch_id', $branch->id)
                    ->where('code', $completed ? 'NAV-001' : 'BLK-003')->where('lot', 'SAMPLE-01')
                    ->whereNull('job_id')->lockForUpdate()->first();
                if (! $roll || $roll->on_hand - $roll->reserved < 3500) {
                    continue;
                }
                $this->ticket($branch, $staff, $roll, $number, $completed);
            }
        });
    }

    private function ticket(object $branch, array $team, object $roll, string $number, bool $completed): void
    {
        $customer = $team['customer'];
        $measurer = $team['measurer']->id;
        $tailor = $team['tailor']->id;
        $inspector = $team['inspector']->id;
        $cashier = $team['cashier']->id;
        $manager = $team['manager']->id;
        $today = Date::today(VisitCalendar::zone($branch->id));
        $day = function (int $offset) use ($branch, $today): Date {
            $at = $today->addDays($offset);
            for ($i = 0; $i < 7; $i++, $at = $at->addDay()) {
                if ($window = VisitCalendar::hours($branch, $at)) {
                    return $window[0]->utc();
                }
            }

            return $at->startOfWeek()->setTime(9, 0)->utc();
        };
        $opened = $day($completed ? -22 : -3);
        $cut = $day($completed ? -20 : 2);
        $fit = $day($completed ? -13 : 10);
        $ready = $completed ? $day(-8) : null;
        $due = $day($completed ? -6 : 16);
        $deposit = $opened->addHours(2);
        $finished = $completed ? $due->addHour() : $deposit;
        $promised = $due->toDateString();
        $payment = $completed ? self::TOTAL : self::HALF;
        $order = Sales::open($branch->id, $customer->id, 'tailoring', [
            'number' => 'BT-'.substr($number, 4), 'name' => $customer->name, 'phone' => $customer->phone,
            'tailor_ref' => $number, 'total' => self::TOTAL, 'deposit' => self::HALF, 'paid' => $payment,
            'status' => $completed ? 'completed' : 'confirmed', 'ready_at' => $ready,
            'pickup_code' => $completed ? null : Sales::code(), 'completed_at' => $completed ? $finished : null,
            'handover' => $completed ? json_encode(['name' => $customer->name, 'type' => 'customer', 'staff_id' => $cashier,
                'notes' => 'Collection code and recipient checked.', 'packages' => 1]) : null,
            'created_at' => $opened->addHour(), 'updated_at' => $finished,
        ]);
        $job = DB::table('jobs')->insertGetId([
            'context' => json_encode(Sales::snapshot($branch->id)), 'number' => $number, 'intake_key' => $completed ? 'fb883d60-23bf-4d40-8d95-23f3f611d442' : 'fb883d60-23bf-4d40-8d95-23f3f611d443',
            'branch_id' => $branch->id, 'user_id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone,
            'wearer' => $customer->name, 'contact' => 'Phone', 'staff_id' => $tailor, 'measurer_id' => $measurer,
            'inspector_id' => $inspector, 'created_by' => $measurer, 'order_id' => $order->id,
            'event_date' => $due->addDays(5)->toDateString(), 'status' => $completed ? 'completed' : 'quoted',
            'start_date' => $cut->toDateString(), 'hours' => 16, 'due_date' => $promised, 'original_due_date' => $promised,
            'revision' => $completed ? 19 : 5, 'deposit_received_at' => $deposit, 'released_at' => $completed ? $cut : null,
            'reconciled_at' => $completed ? $cut->addDays(2) : null, 'ready_at' => $ready,
            'summary' => $completed ? 'Two-piece navy wedding suit.' : 'Black two-piece suit for graduation.',
            'created_at' => $opened, 'updated_at' => $finished,
        ]);
        foreach (['Jacket', 'Trousers'] as $kind) {
            DB::table('garments')->insert(['job_id' => $job, 'kind' => $kind, 'staff_id' => $tailor,
                'stage' => $completed ? 'passed' : 'planned', 'fittings_approved' => $completed ? 1 : 0, 'due_date' => $promised, 'finished_at' => $ready,
                'created_at' => $opened, 'updated_at' => $ready ?? $opened]);
        }
        if (! $completed) {
            WorkshopPlan::assign(DB::table('jobs')->find($job), $tailor, $cut->toDateString(), $promised, 16);
        }

        $fields = array_intersect_key(Measurements::FIELDS, array_flip(['Jacket', 'Trousers']));
        $values = array_combine(array_merge(...array_values($fields)), [
            40, 47, 102, 92, 104, 45, 75, 42, 49, 35, 18, 63, 63,
            90, 104, 59, 43, 28, 39, 80, 80, 105, 105, 39,
        ]);
        $reading = DB::table('measurement_sets')->insertGetId([
            'job_id' => $job, 'version' => 1, 'user_id' => $measurer, 'verified_by' => $measurer,
            'verified_at' => $opened->addMinutes(30), 'created_at' => $opened->addMinutes(30), 'updated_at' => $opened->addMinutes(30),
            'payload' => Crypt::encryptString(json_encode([
                'unit' => 'cm', 'fields' => $fields, 'values' => $values, 'cm' => $values, 'template' => 1, 'warnings' => [],
                'present' => 1, 'verify' => 1, 'reason' => 'Measured and rechecked in the shop.',
                'ease' => '8 cm at chest', 'finished' => 'Jacket chest 110 cm', 'posture' => 'Natural shoulder line',
            ], JSON_THROW_ON_ERROR)),
        ]);
        $quote = DB::table('tailor_quotes')->insertGetId([
            'job_id' => $job, 'version' => 1, 'measurement_id' => $reading, 'user_id' => $measurer,
            'total' => self::TOTAL, 'deposit' => self::HALF, 'created_at' => $opened->addHour(), 'updated_at' => $opened->addHour(),
            'details' => json_encode([
                'terms_at_issue' => Sales::snapshot($branch->id), 'style' => $completed ? 'Navy two-button wedding suit' : 'Black two-button graduation suit',
                'fit' => 'Single-breasted with straight trousers', 'trim' => 'Light lining and horn buttons',
                'terms' => 'Fit adjustments included. Settle the remaining balance before collection.',
                'fitting' => 'First fitting on '.$fit->toDateString(), 'witness' => $customer->name.' in person',
                'accepted' => 1, 'deposit_pct' => 50, 'labor' => 10500, 'materials' => 7500, 'extras' => 0, 'discount' => 0, 'delivery' => 0,
                'required_m' => 3.5, 'wearer' => $customer->name, 'due_date' => $promised,
                'rolls' => [['code' => $roll->code, 'unit' => 'm', 'description' => $roll->description, 'lot' => $roll->lot, 'owner' => null, 'quantity' => 3500]],
            ], JSON_THROW_ON_ERROR),
        ]);
        DB::table('jobs')->where('id', $job)->update(['measurement_id' => $reading, 'quote_id' => $quote]);

        // The settled ticket uses 3.2 m, wastes 10 cm and returns the 20 cm remnant.
        DB::table('job_materials')->insert([
            'job_id' => $job, 'roll_id' => $roll->id, 'quantity' => 3500, 'state' => $completed ? 'settled' : 'reserved',
            'used' => $completed ? 3200 : null, 'waste' => $completed ? 100 : null, 'remnant' => $completed ? 200 : null,
            'created_at' => $opened->addMinutes(45), 'updated_at' => $completed ? $cut->addDays(2) : $opened->addMinutes(45),
        ]);
        $stock = DB::table('cloth_rolls')->where('id', $roll->id);
        if ($completed) {
            $stock->decrement('on_hand', 3300);
        } else {
            $stock->increment('reserved', 3500);
        }
        $moves = [['reserved', 3500, $opened->addMinutes(45)]];
        if ($completed) {
            $moves[] = ['issued', 3500, $cut];
            foreach (['used' => 3200, 'waste' => 100, 'remnant' => 200] as $what => $amount) {
                $moves[] = [$what, $amount, $cut->addDays(2)];
            }
        }
        foreach ($moves as [$action,$amount,$when]) {
            DB::table('cloth_movements')->insert(['roll_id' => $roll->id, 'job_id' => $job, 'user_id' => $manager, 'action' => $action, 'quantity' => $amount, 'created_at' => $when]);
        }

        $copy = clone $order;
        $copy->paid = 0;
        Documents::order($copy, 'Tailoring quote', null, ['Wearer' => $customer->name, 'Promised date' => $promised,
            'Deposit' => Money::format(self::HALF, Sales::terms($order)), 'Measurement version' => 1], $opened->addHour());
        // Synthetic counter receipts keep demonstrations independent of private uploads.
        foreach ($completed ? [$deposit, $due] : [$deposit] as $index => $at) {
            $copy->paid += self::HALF;
            $numberReceipt = 'RC-'.substr($number, 4).'-'.($index + 1);
            DB::table('payments')->insert([
                'branch_id' => $branch->id, 'order_id' => $order->id, 'submitted_by' => $cashier, 'verified_by' => $cashier,
                'provider' => 'Cash', 'amount' => self::HALF, 'verified_amount' => self::HALF, 'status' => 'verified',
                'paid_on' => $at->toDateString(), 'reference' => $numberReceipt, 'receipt' => $numberReceipt,
                'verified_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ]);
            Documents::order($copy, 'Payment receipt', $numberReceipt, ['Payment' => Money::format(self::HALF, Sales::terms($order)), 'Method' => 'Cash'], $at);
        }
        if ($completed) {
            Documents::order($order, 'Handover record', null, ['Recipient' => $customer->name], $finished);
        }
        $history = [
            [$opened, $measurer, 'Walk-in', 'Wearer present.'],
            [$opened->addMinutes(30), $measurer, 'Measurements verified', 'Version 1'],
            [$opened->addMinutes(40), $manager, 'Schedule agreed', 'Promised by '.$promised],
            [$opened->addMinutes(45), $manager, 'Cloth reserved', '3.50 m · '.$roll->code],
            [$opened->addHour(), $measurer, 'Accepted quote v1', '18,000 ETB'],
        ];
        $sales = [
            [$opened->addHour(), $measurer, 'accepted', 'The two-piece suit quote was accepted.'],
            [$deposit, $cashier, 'confirmed', 'Deposit received. 9,000 ETB remains.'],
        ];
        if ($completed) {
            $history = array_merge($history, [
                [$cut, $manager, 'Cutting released', 'Approved measurements v1'],
                [$cut->addDay(), $tailor, 'Jacket · cutting → sewing', 'Checked the pattern.'],
                [$cut->addDay(), $tailor, 'Trousers · cutting → sewing', 'Checked the pattern.'],
                [$cut->addDays(2), $manager, 'Material reconciled', '20 cm returned to the roll.'],
                [$fit->subDays(2), $tailor, 'Jacket · sewing → fitting', 'Ready to try.'],
                [$fit->subDays(2), $tailor, 'Trousers · sewing → fitting', 'Ready to try.'],
                [$fit, $measurer, 'Trousers · fitting → inspection', 'Accepted in person.'],
                [$fit, $measurer, 'Jacket · fitting → alteration', 'Shorten the finished right sleeve by 1 cm. Included.'],
                [$fit->addDays(2), $tailor, 'Jacket · alteration → fitting', 'Sleeve shortened by 1 cm.'],
                [$fit->addDays(3), $measurer, 'Jacket · fitting → inspection', 'Approved at the second fitting.'],
                [$ready, $inspector, 'Jacket · inspection → passed', 'Fit, seams and lining checked.'],
                [$ready, $inspector, 'Trousers · inspection → passed', 'Fit, seams and hem checked.'],
                [$ready, $inspector, 'Ready for collection', 'Both pieces passed.'],
            ]);
            $sales[] = [$ready, $inspector, 'ready', 'Both pieces are ready for collection.'];
            $sales[] = [$due, $cashier, 'ready', 'Final payment of 9,000 ETB received.'];
            $sales[] = [$finished, $cashier, 'completed', 'Collected by the wearer.'];
        }
        foreach ($history as [$at,$actor,$action,$note]) {
            DB::table('workshop_events')->insert(['job_id' => $job, 'user_id' => $actor, 'action' => $action, 'note' => $note, 'created_at' => $at]);
        }
        foreach ($sales as [$at,$actor,$status,$message]) {
            DB::table('order_events')->insert(['order_id' => $order->id, 'actor_id' => $actor, 'status' => $status, 'message' => $message, 'total' => self::TOTAL, 'created_at' => $at]);
        }
    }
}
