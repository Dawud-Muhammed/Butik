<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class TailorBill
{
    public static function create(int $branchId, ?int $userId, string $name, string $phone, string $jobNumber, int $total, int $deposit): int
    {
        $o = Sales::open($branchId, $userId, 'tailoring', [
            'name' => $name, 'phone' => $phone, 'tailor_ref' => $jobNumber, 'total' => $total, 'deposit' => $deposit, 'status' => $deposit ? 'accepted' : 'confirmed',
        ]);
        Sales::record($o, 'Tailoring quote accepted for '.$jobNumber.'.', [], 'payments.record_cash');

        return $o->id;
    }

    private static function bill(int $id): object
    {
        $o = DB::table('orders')->where('kind', 'tailoring')->where('branch_id', Desk::branch())->lockForUpdate()->find($id);
        Sales::ensure($o && ! in_array($o->status, Sales::TERMINAL, true), 'This tailoring bill is closed.');

        return $o;
    }

    public static function revise(int $orderId, int $total, int $deposit): void
    {
        $o = self::bill($orderId);
        Sales::ensure($total >= $o->paid && ! $o->cancellation && ! Sales::pending($o->id), 'Resolve the outstanding payment, credit or cancellation before repricing.');
        Sales::record($o, 'Revised tailoring quote accepted.', ['total' => $total, 'deposit' => $deposit, 'status' => $o->paid >= $deposit ? 'confirmed' : 'accepted']);
    }

    public static function ready(int $orderId): void
    {
        $o = self::bill($orderId);
        Sales::ensure($o->status === 'confirmed' && ! $o->cancellation, 'This order must be confirmed and free of cancellation requests.');
        Sales::record($o, 'Your handmade order is ready. Settle any remaining balance before collection.', ['status' => 'ready', 'ready_at' => now()], 'orders.handover');
    }

    public static function cancel(int $orderId, ?int $refund = null, string $reason = 'Workshop cancellation'): void
    {
        Sales::close(self::bill($orderId), 'cancelled', $reason, $refund);
    }
}
