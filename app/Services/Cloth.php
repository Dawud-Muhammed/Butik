<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fabric quantities are stored in thousandths of a metre.
 * All mutations are called in a transaction holding the parent job (except intake of shop stock).
 */
final class Cloth
{
    public static function assert(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['workshop' => $message]);
        }
    }

    public static function units($input, string $unit): int
    {
        $qty = (int) round(1000 * (float) $input);
        self::assert($qty >= 0 && $qty <= 100000000 && ($unit === 'm' || $qty % 1000 === 0), 'Use whole numbers for pieces, or up to three decimals for meters.');

        return $qty;
    }

    public static function movement(int $roll, ?int $job, int $q, string $action, ?string $note = null): void
    {
        DB::table('cloth_movements')->insert(['roll_id' => $roll, 'job_id' => $job, 'user_id' => auth()->id(), 'quantity' => $q, 'action' => $action, 'note' => $note, 'created_at' => now()]);
    }

    public static function holds(int $id)
    {
        return DB::table('job_materials')->where('job_id', $id)->where('state', 'reserved');
    }

    public static function reserve(object $job, int $rollId, $quantity): void
    {
        $roll = DB::table('cloth_rolls')->where('branch_id', $job->branch_id)->lockForUpdate()->find($rollId);
        abort_unless($roll && (! $roll->job_id || $roll->job_id === $job->id), 404);
        $qty = self::units($quantity, $roll->unit);
        self::assert($qty > 0 && $qty <= $roll->on_hand - $roll->reserved, 'Insufficient available material. Check the length and roll.');
        self::assert(! self::holds($job->id)->where('roll_id', $rollId)->exists(), 'This roll is already reserved. Release it before changing the quantity.');
        DB::table('cloth_rolls')->where('id', $rollId)->increment('reserved', $qty, ['updated_at' => now()]);
        DB::table('job_materials')->insert(['job_id' => $job->id, 'roll_id' => $rollId, 'quantity' => $qty, 'state' => 'reserved', 'created_at' => now(), 'updated_at' => now()]);
        self::movement($rollId, $job->id, $qty, 'reserved');
    }

    public static function move(int $id, string $action, ?int $line = null): void
    {
        $held = self::holds($id)->when($line, fn ($q) => $q->where('id', $line))->orderBy('roll_id')->get();
        foreach ($held as $row) {
            $fields = ['reserved' => DB::raw('reserved - '.(int) $row->quantity), 'updated_at' => now()];
            if ($action === 'issued') {
                $fields['on_hand'] = DB::raw('on_hand - '.(int) $row->quantity);
            }
            DB::table('cloth_rolls')->where('id', $row->roll_id)->update($fields);
            DB::table('job_materials')->where('id', $row->id)->update(['state' => $action, 'updated_at' => now()]);
            self::movement($row->roll_id, $id, $row->quantity, $action);
        }
    }

    public static function balance(int $id, int $line, array $input): void
    {
        $row = DB::table('job_materials')->where('job_id', $id)->where('state', 'issued')->lockForUpdate()->find($line);
        self::assert((bool) $row, 'This issue has already been reconciled or does not exist.');
        $roll = DB::table('cloth_rolls')->lockForUpdate()->find($row->roll_id);
        $parts = [];
        foreach (['used', 'waste', 'remnant'] as $key) {
            $parts[$key] = self::units($input[$key], $roll->unit);
        }
        self::assert(array_sum($parts) === $row->quantity, 'Used, wasted and returned quantities must add up to the issue.');
        if ($parts['waste']) {
            Desk::check('materials.record_waste');
        }
        if ($roll->job_id) {
            Desk::check('customer_cloth.record_use');
        }
        if ($parts['remnant']) {
            Desk::check('materials.return_remnant');
            DB::table('cloth_rolls')->where('id', $row->roll_id)->increment('on_hand', $parts['remnant'], ['updated_at' => now()]);
        }
        DB::table('job_materials')->where('id', $row->id)->update($parts + ['state' => 'settled', 'updated_at' => now()]);
        foreach ($parts as $key => $qty) {
            if ($qty) {
                self::movement($row->roll_id, $id, $qty, $key, $input['note'] ?? null);
            }
        }
    }

    public static function returnProperty(int $id, int $rollId, string $note): void
    {
        $roll = DB::table('cloth_rolls')->where('job_id', $id)->lockForUpdate()->find($rollId);
        self::assert($roll && $roll->on_hand > 0 && $roll->reserved === 0, 'Release uncut reservations first. There must be cloth left to return.');
        DB::table('cloth_rolls')->where('id', $rollId)->update(['on_hand' => 0, 'updated_at' => now()]);
        self::movement($rollId, $id, $roll->on_hand, 'returned to wearer', $note);
    }

    public static function settled(int $job): void
    {
        self::assert(! DB::table('job_materials')->where('job_id', $job)->where('state', 'issued')->exists(), 'Reconcile every issue before closing work.');
        self::assert(! DB::table('cloth_rolls')->where('job_id', $job)->where('on_hand', '>', 0)->exists(), 'Acknowledge return of remaining customer cloth first.');
    }
}
