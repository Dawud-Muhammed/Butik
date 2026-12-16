<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Documents
{
    public static function issue(string $kind, string $source, object $record, array $details, ?string $number = null, ?\DateTimeInterface $issuedAt = null): void
    {
        $header = $source === 'order_id' ? Sales::terms($record) : Sales::snapshot($record->branch_id);
        $place = DB::table('branches')->find($record->branch_id);
        $facts = ['shop' => $header + ['branch' => $place->name, 'branch_address' => $place->address, 'branch_phone' => $place->phone], 'details' => $details, 'labels' => array_keys($details)];
        DB::table('issued_documents')->insert([
            'branch_id' => $record->branch_id, 'user_id' => $record->user_id ?? null, $source => $record->id,
            'kind' => $kind, 'number' => $number ?? $header['invoice_prefix'].'-'.strtoupper(Str::random(12)),
            'snapshot' => json_encode($facts, JSON_THROW_ON_ERROR), 'created_at' => $issuedAt ?? now(),
        ]);
    }

    public static function order(object $o, string $kind, ?string $number = null, array $extra = [], ?\DateTimeInterface $issuedAt = null): void
    {
        $terms = Sales::terms($o);
        $rows = DB::table('order_lines')->where('order_id', $o->id)->orderBy('id')->get();
        $lines = $rows->map(fn ($l) => $l->quantity.' × '.$l->name.' · '.$l->sku.($kind === 'Packing slip' ? '' : ' · '.Money::format($l->price, $terms)));
        $facts = ['Order' => $o->number, 'Customer' => $o->name, 'Items' => $lines->implode("\n") ?: $o->tailor_ref, 'Fulfillment' => ucfirst($o->method), 'Destination' => $o->address];
        if ($kind !== 'Packing slip') {
            $facts += ['Discount' => Money::format($o->discount, $terms), 'Delivery' => Money::format($o->delivery_fee, $terms),
                ($terms['tax_label'] === 'Tax' ? 'Tax' : 'Tax · '.$terms['tax_label']).($terms['tax_inclusive'] ? ' (included)' : '') => Money::format($o->tax, $terms),
                'Total' => Money::format($o->total, $terms), 'Paid' => Money::format($o->paid, $terms),
                'Balance' => Money::format($o->total - $o->paid, $terms), 'Refunded' => Money::format($o->refunded, $terms)];
        }
        self::issue($kind, 'order_id', $o, $facts + $extra, $number, $issuedAt);
    }

    public static function summaries(string $column, $ids)
    {
        return DB::table('issued_documents')->whereIn($column, $ids)->orderByDesc('id')
            ->get(['id', 'kind', 'number', $column])->groupBy($column);
    }
}
