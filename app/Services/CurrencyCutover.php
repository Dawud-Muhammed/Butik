<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Every future price needs an explicit replacement. Financial history stays in its original currency. */
final class CurrencyCutover
{
    public static function allowed(): bool
    {
        if (! Desk::can('business.finance') || ! Desk::can('catalog.edit')) {
            return false;
        }
        $branches = DB::table('branches')->pluck('id')->all();
        $permissions = Access::permissionsByBranch(auth()->user(), $branches);
        foreach ($branches as $id) {
            if (! in_array('stock.see_cost', $permissions[$id] ?? [], true)) {
                return false;
            }
        }

        return true;
    }

    public static function preview(): array
    {
        $blocked = [];
        $checks = [
            'Finish or cancel open orders.' => DB::table('orders')->whereNotIn('status', Sales::TERMINAL),
            'Settle outstanding payments.' => DB::table('payments')->whereIn('status', ['submitted', 'review']),
            'Investigate reported transfers.' => DB::table('orders')->whereNotNull('payment_help'),
            'Reconcile excess transfers.' => DB::table('payments')->where('excess', '>', 0)
                ->whereNotIn('id', DB::table('payment_reconciliations')->select('payment_id')),
            'Complete refund decisions and payouts.' => DB::table('refunds')->whereIn('status', ['requested', 'approved']),
            'Close open cash shifts.' => DB::table('shifts')->whereNull('closed_at'),
            'Finish active workshop jobs.' => DB::table('jobs')->whereNotIn('status', ['completed', 'cancelled']),
            'Retire active payment accounts and add the new currency destinations after publishing.' => DB::table('payment_accounts')->where('active', true),
            'Review legacy receipts without an original currency.' => DB::table('orders')->whereNull('receipt_header->currency'),
            'Resolve all material reservations.' => DB::table('cloth_rolls')->where('reserved', '>', 0),
        ];
        foreach ($checks as $reason => $query) {
            if ($count = $query->count()) {
                $blocked[] = $reason.' ('.$count.')';
            }
        }
        foreach (Settings::published() as $id => $version) {
            if (is_int($id) && $id && ! empty($version['values']['free_delivery'])) {
                $blocked[] = 'Reset the free delivery threshold for branch #'.$id.' before changing currency.';
            }
        }

        $prices = [];
        foreach (DB::table('products')->orderBy('id')->get(['id', 'name', 'price']) as $p) {
            $prices['product_'.$p->id] = ['label' => $p->name.' · Base price', 'current' => $p->price];
        }
        foreach (DB::table('variants')->orderBy('id')->get(['id', 'sku', 'price', 'cost']) as $v) {
            $prices['price_'.$v->id] = ['label' => $v->sku.' · Price', 'current' => $v->price];
            $prices['cost_'.$v->id] = ['label' => $v->sku.' · Cost', 'current' => $v->cost];
        }
        foreach (DB::table('branches')->where('delivery_fee', '>', 0)->orderBy('id')->get() as $b) {
            $prices['delivery_'.$b->id] = ['label' => $b->name.' · Delivery', 'current' => $b->delivery_fee];
        }
        foreach (DB::table('cloth_rolls')->where('cost', '>', 0)->orderBy('id')->get() as $roll) {
            $prices['roll_'.$roll->id] = ['label' => $roll->code.' · Material cost', 'current' => $roll->cost];
        }

        return ['blocked' => $blocked, 'prices' => $prices, 'fingerprint' => hash('sha256', json_encode($prices))];
    }

    public static function prepare(array $values, ?string $fingerprint): array
    {
        $plan = self::preview();
        if ($plan['blocked']) {
            SettingFields::fail('currency', implode(' ', $plan['blocked']));
        }
        if ($plan['prices'] && $fingerprint !== $plan['fingerprint']) {
            SettingFields::fail('currency', 'The price list has changed. Reload the preview and check all prices.');
        }
        foreach ($plan['prices'] as $key => $price) {
            $min = str_starts_with($key, 'price_') ? 1 : 0;
            $value = $values[$key] ?? null;
            if (Validator::make(['amount' => $value], ['amount' => 'required|integer|between:'.$min.',100000000000'])->fails()) {
                SettingFields::fail('currency', 'Enter a new amount in minor units for '.$price['label'].'.');
            }
            $plan['prices'][$key]['replacement'] = (int) $value;
        }

        return $plan;
    }

    public static function apply(array $plan): void
    {
        // PostgreSQL prevents a competing checkout, price change or shift opening between the final review and commit.
        DB::statement('LOCK TABLE orders, payments, payment_reconciliations, refunds, shifts, jobs, payment_accounts, products, variants, branches, cloth_rolls IN SHARE ROW EXCLUSIVE MODE');
        $plan = self::prepare(array_map(fn ($price) => $price['replacement'], $plan['prices']), $plan['fingerprint']);
        $mapping = [
            'product' => ['products', 'price'], 'price' => ['variants', 'price'], 'cost' => ['variants', 'cost'],
            'delivery' => ['branches', 'delivery_fee'], 'roll' => ['cloth_rolls', 'cost'],
        ];
        foreach ($plan['prices'] as $key => $entry) {
            [$type, $id] = explode('_', $key);
            [$table, $field] = $mapping[$type];
            DB::table($table)->where('id', $id)->update([$field => $entry['replacement'], 'updated_at' => now()]);
        }
    }
}
