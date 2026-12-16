<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Sales
{
    public const TERMINAL = ['cancelled', 'rejected', 'expired', 'completed'];

    public const WAITING = ['accepted', 'confirmed', 'ready'];

    public static function terms(object $order): array
    {
        return (array) (is_string($order->receipt_header) ? json_decode($order->receipt_header, true) : $order->receipt_header);
    }

    public static function totals(int $subtotal, object $branch, bool $delivery, ?string $promo, ?string $area = null): array
    {
        $s = Settings::get($branch->id);
        $areas = Settings::deliveryAreas($s);
        if ($delivery && $areas) {
            if (! in_array($area, $areas, true)) {
                throw ValidationException::withMessages(['delivery_area' => 'Choose a delivery area served by this branch.']);
            }
        } elseif ($area !== null) {
            throw ValidationException::withMessages(['delivery_area' => 'Check the branch and collection method, then review the delivery area.']);
        }
        $discount = 0;
        if (filled($promo)) {
            self::ensure(filled($s['promo_code']) && hash_equals(strtoupper($s['promo_code']), strtoupper(trim($promo))), 'This promotion is unavailable.');
            $discount = Money::portion($subtotal, $s['promo_bps']);
        }
        $fee = $delivery && (! $s['free_delivery'] || $subtotal - $discount < $s['free_delivery']) ? $branch->delivery_fee : 0;
        $net = $subtotal - $discount + $fee;
        $tax = Money::portion($net, $s['tax_bps'], $s['tax_inclusive'] ? 10000 + $s['tax_bps'] : 10000);
        $total = $net + ($s['tax_inclusive'] ? 0 : $tax);

        return compact('subtotal', 'discount', 'tax', 'total', 'fee');
    }

    public static function snapshot(int $branch): array
    {
        return array_intersect_key(Settings::get($branch), array_flip([
            'name', 'logo', 'phone', 'legal_name', 'business_id', 'address', 'policies', 'footer', 'currency', 'precision',
            'symbol', 'group', 'decimal', 'placement', 'timezone', 'date_order', 'clock', 'invoice_prefix', 'tax_bps',
            'tax_label', 'tax_inclusive', 'hold_minutes', 'return_days', 'exchanges_enabled', 'receipt_heading', 'deposit_percent', 'pickup', 'delivery', 'units',
        ]));
    }

    public static function ensure(bool $ok, string $message = 'This order has changed. Refresh and check the current status.'): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['order' => $message]);
        }
    }

    public static function code(): string
    {
        return encrypt(strtoupper(Str::random(10)));
    }

    public static function accounts(int $branch): string
    {
        $terms = Settings::get($branch);

        return DB::table('payment_accounts')->where('branch_id', $branch)->where('active', true)
            ->where('currency', $terms['currency'])->where('precision', $terms['precision'])
            ->orderBy('id')->get()->toJson();
    }

    public static function open(int $branch, ?int $customer, string $kind, array $info, ?string $deliveryArea = null): object
    {
        $shop = self::snapshot($branch);
        if ($deliveryArea !== null) {
            $shop['delivery_area'] = $deliveryArea;
        }
        $place = DB::table('branches')->where('id', $branch)->first();
        self::ensure($place && $place->active, 'This branch is closed.');
        $id = DB::table('orders')->insertGetId($info + [
            'branch_id' => $branch, 'kind' => $kind, 'user_id' => $customer, 'number' => $shop['invoice_prefix'].'-'.strtoupper(Str::random(10)),
            'pickup_code' => self::code(), 'accounts' => self::accounts($branch),
            'receipt_header' => json_encode(['branch' => $place->name, 'branch_address' => $place->address, 'branch_phone' => $place->phone, 'address' => $place->address, 'phone' => $place->phone] + $shop, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('orders')->find($id);
    }

    public static function pending(int $order): bool
    {
        return DB::table('orders')->where('id', $order)->whereNotNull('payment_help')->exists() || DB::table('payments')->where('order_id', $order)->whereIn('status', ['submitted', 'review'])->exists();
    }

    // Mutations take an order row lock first. Customer-facing status history is distinct from the private audit log.
    public static function record(object $o, string $message, array $changes = [], ?string $alert = null): void
    {
        $changes['updated_at'] = now();
        DB::table('orders')->where('id', $o->id)->update($changes);
        foreach ($changes as $k => $v) {
            $o->$k = $v;
        }
        DB::table('order_events')->insert(['snapshot' => json_encode(['terms' => self::terms($o), 'accounts' => json_decode($o->accounts), 'paid' => $o->paid, 'refunded' => $o->refunded, 'deposit' => $o->deposit, 'tax' => $o->tax, 'discount' => $o->discount, 'delivery_fee' => $o->delivery_fee, 'expires_at' => $o->expires_at], JSON_THROW_ON_ERROR), 'order_id' => $o->id, 'actor_id' => auth()->id(), 'status' => $o->status, 'total' => $o->total, 'message' => $message, 'created_at' => now()]);
        Desk::audit('order.'.$o->status, 'order', $o->id, ['currency' => self::terms($o)['currency'], 'precision' => self::terms($o)['precision'], 'total' => $o->total, 'paid' => $o->paid, 'status' => $o->status], $o->branch_id);
        if ($o->user_id && $o->user_id !== auth()->id()) {
            Desk::notify($o->user_id, $o->number, $message, '/orders/'.$o->id);
        }
        if ($alert) {
            Desk::alert($o->branch_id, $alert, $o->number, $message, '/desk/orders/'.$o->id);
        }
    }

    public static function items(string $items)
    {
        self::ensure((bool) preg_match('/^\d{1,15}:\d{1,2}(,\d{1,15}:\d{1,2}){0,39}$/D', $items), 'Choose items and quantities first.');
        $qty = [];
        foreach (explode(',', $items) as $line) {
            [$id,$n] = array_map('intval', explode(':', $line));
            self::ensure(! isset($qty[$id]) && $n > 0, 'Choose positive quantities and one row per size.');
            $qty[$id] = $n;
        }
        $q = DB::table('variants as v')->join('products as p', 'v.product_id', '=', 'p.id')->whereIn('v.id', array_keys($qty))
            ->where('p.status', 'published')->where('p.category', '!=', 'tailoring')->where('v.active', true)->orderBy('v.id');
        if (DB::transactionLevel()) {
            $q->lock('for share of v, p');
        }
        $lines = $q->get(['v.id as variant_id', 'v.sku', 'v.size', 'v.price', 'p.name', 'p.image']);
        self::ensure(count($qty) === $lines->count(), 'An item is no longer for sale. Update your bag before checkout.');

        return $lines->each(function ($item) use ($qty) {
            $item->quantity = $qty[$item->variant_id];
        });
    }

    public static function accountOpen(object $order): bool
    {
        if ($order->kind === 'tailoring' && DB::table('jobs')->where('order_id', $order->id)->where('status', 'draft')->exists()) {
            return false;
        }

        return in_array($order->status, self::WAITING, true) && ! $order->cancellation && $order->paid < $order->total && (! $order->expires_at || now()->lt($order->expires_at));
    }

    public static function checkReturnPeriod(object $o): void
    {
        $terms = self::terms($o);
        $until = now()->parse($o->completed_at, 'UTC')->timezone($terms['timezone'])->addDays($terms['return_days'])->toDateString();
        self::ensure(now($terms['timezone'])->toDateString() <= $until, 'The return period on this receipt has ended.');
    }

    public static function refund(object $o, int $amount, string $reason): void
    {
        if ($o->status === 'completed') {
            self::checkReturnPeriod($o);
        }
        self::ensure(! DB::table('order_returns')->where('order_id', $o->id)->whereNotNull('exchange_id')->exists(), 'Reconcile the exchange with a manager before refunding this order.');
        $pending = DB::table('refunds')->where('order_id', $o->id)->whereIn('status', ['requested', 'approved'])->sum('amount');
        self::ensure($amount > 0 && $amount + $pending <= $o->paid - $o->refunded, 'Check the amount remaining after earlier refund requests.');
        DB::table('refunds')->insert(['order_id' => $o->id, 'branch_id' => $o->branch_id, 'requested_by' => auth()->id(), 'amount' => $amount, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
        Desk::alert($o->branch_id, 'refunds.approve', $o->number, 'A refund requires review.', '/desk/orders/'.$o->id);
    }

    public static function close(object $o, string $state, string $message, ?int $refund = null): void
    {
        self::ensure(! in_array($o->status, self::TERMINAL, true) && ! self::pending($o->id), 'Resolve any outstanding transfer before closing an open order.');
        foreach (DB::table('order_lines')->where('order_id', $o->id)->orderBy('variant_id')->get() as $line) {
            Stock::release($o->branch_id, $line->variant_id, $line->quantity, $o->number);
        }
        $refund ??= $o->paid - $o->refunded;
        if ($refund > 0) {
            self::refund($o, $refund, $message);
        }
        self::record($o, $message, ['status' => $state, 'expires_at' => null, 'pickup_code' => null, 'cancellation' => null]);
    }

    public static function expire(): void
    {
        // Keep paid goods reserved. Escalate at the end of three open weekdays.
        DB::table('orders')->where('status', 'ready')->whereNotNull('ready_at')->where('ready_at', '<=', now()->subDays(3))->whereNull('reminded_at')->chunkById(50, function ($orders) {
            foreach ($orders as $o) {
                $closed = json_decode(DB::table('branches')->where('id', $o->branch_id)->value('closed_days') ?? '[]', true);
                $rules = Settings::get($o->branch_id);
                $start = now()->parse($o->ready_at)->timezone($rules['timezone']);
                $end = now($rules['timezone']);
                $days = 0;
                for ($day = $start->copy()->addDay(); $day->lte($end) && $days < 3; $day->addDay()) {
                    if (! in_array($day->dayOfWeekIso, $closed) && ! in_array($day->toDateString(), $rules['holidays'])) {
                        $days++;
                    }
                }
                if ($days < 3) {
                    continue;
                }
                DB::transaction(function () use ($o) {
                    if (DB::table('orders')->where('id', $o->id)->where('status', 'ready')->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                        Desk::alert($o->branch_id, 'orders.handover', $o->number, 'Follow up with the customer. This order has been ready for three working days.', '/desk/orders/'.$o->id);
                    }
                });
            }
        });
        DB::table('orders')->where('expires_at', '<=', now())->where('status', 'accepted')->where('paid', 0)->select('id')->chunkById(100, function ($batch) {
            foreach ($batch as $item) {
                DB::transaction(function () use ($item) {
                    $o = DB::table('orders')->lockForUpdate()->find($item->id);
                    if ($o->status === 'accepted' && ! $o->paid && ! $o->cancellation && $o->expires_at && now()->gte($o->expires_at) && ! self::pending($o->id)) {
                        self::close($o, 'expired', 'The payment window closed. Stock was released. Contact the branch if you already transferred money.');
                    }
                });
            }
        });
    }
}
