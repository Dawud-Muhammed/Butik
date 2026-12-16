<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Stock
{
    public static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['stock' => $message]);
        }
    }

    public static function locked(int $branchId, int $variantId): object
    {
        if (! DB::transactionLevel()) {
            throw new \LogicException('Inventory requires an open transaction.');
        }
        $where = ['branch_id' => $branchId, 'variant_id' => $variantId];
        DB::table('inventory')->insertOrIgnore($where);

        return DB::table('inventory')->where($where)->lockForUpdate()->first();
    }

    public static function reserve(int $branchId, int $variantId, int $quantity, string $reference): void
    {
        self::move($branchId, $variantId, 'reserve', $quantity, $reference, 'Hold for checkout');
    }

    public static function release(int $branchId, int $variantId, int $quantity, string $reference): void
    {
        self::move($branchId, $variantId, 'release', $quantity, $reference, 'Release order hold');
    }

    public static function issue(int $branchId, int $variantId, int $quantity, string $reference): void
    {
        self::move($branchId, $variantId, 'issue', $quantity, $reference, 'Handed over');
    }

    public static function restock(int $branchId, int $variantId, int $quantity, string $reference): void
    {
        self::move($branchId, $variantId, 'return', $quantity, $reference, 'Inspected return');
    }

    // Caller holds the order / transfer lock and owns the surrounding transaction.
    public static function move(int $branchId, int $variantId, string $type, int $quantity, string $reference, string $reason, ?int $supplier = null, ?int $unitCost = null): void
    {
        $row = self::locked($branchId, $variantId);
        $where = ['branch_id' => $branchId, 'variant_id' => $variantId, 'reference' => $reference];
        $previous = DB::table('stock_movements')->where($where)->where('type', $type)->first();
        if ($previous) {
            self::ensure($previous->quantity === $quantity, 'This reference has already been used with a different quantity.');

            return;
        }
        self::ensure($quantity > 0 || $type === 'count', 'Choose a positive quantity.');
        if ($type === 'reserve') {
            self::ensure($row->enabled, 'This size is unavailable at this branch.');
        }
        if (in_array($type, ['release', 'issue'])) {
            $held = DB::table('stock_movements')->where($where)->where('type', 'reserve')->value('quantity');
            $spent = DB::table('stock_movements')->where($where)->whereIn('type', ['release', 'issue'])->exists();
            self::ensure(! $spent && $held === $quantity, 'There is no matching open reservation.');
        }
        [$stock,$held,$damaged] = match ($type) {
            'reserve','allocate' => [0, $quantity, 0],
            'cancel_transfer','release' => [0, -$quantity, 0],
            'dispatch','issue' => [-$quantity, -$quantity, 0],
            'damage','quarantine' => [0, 0, $quantity],
            'restore' => [0, 0, -$quantity],
            'discard' => [-$quantity, 0, -$quantity],
            'return','receive','receive_transfer','recover_transfer','opening','count' => [$quantity, 0, 0],
        };
        $physical = $row->physical + $stock;
        $reserved = $row->reserved + $held;
        $unavailable = $row->unavailable + $damaged;
        self::ensure($physical >= $reserved + $unavailable && $unavailable >= 0 && $reserved >= 0, 'Insufficient available units or invalid quarantine quantity. Review holds and try again.');
        $values = compact('physical', 'reserved', 'unavailable');
        DB::table('inventory')->where('id', $row->id)->update($values);
        if ($unitCost !== null) {
            $values += array_intersect_key(Settings::get($branchId), array_flip(['currency', 'precision']));
        }
        $id = DB::table('stock_movements')->insertGetId($values + $where + compact('type', 'quantity', 'reason') + ['user_id' => auth()->id(), 'supplier_id' => $supplier, 'unit_cost' => $unitCost]);
        Desk::audit('stock.'.$type, 'stock_movement', $id, ['variant_id' => $variantId, 'quantity' => $quantity, 'reference' => $reference], $branchId);
        $left = $physical - $reserved - $unavailable;
        if ($left <= $row->threshold && $row->physical - $row->reserved - $row->unavailable > $row->threshold) {
            $sku = DB::table('variants')->where('id', $variantId)->value('sku');
            Desk::alert($branchId, 'stock.view', 'Low stock', "$sku has $left available.", '/desk/stock');
        }
    }
}
