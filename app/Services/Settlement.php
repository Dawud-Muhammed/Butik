<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class Settlement
{
    public static function amount(Request $r, string $field = 'amount', bool $zero = false, ?object $order = null): int
    {
        $r->validate([$field => ['required', 'regex:/^\d{1,10}(\.\d{1,3})?$/D']]);
        $n = Money::parse((string) $r->input($field), $order ? Sales::terms($order) : null, $field);
        Sales::ensure($zero || $n > 0, 'Enter a positive amount.');

        return $n;
    }

    private static function upload(Request $r): array
    {
        $r->validate(['proof' => 'required|image|file|mimes:png,jpg,jpeg,webp|max:5120']);
        $file = $r->file('proof');
        $path = 'transfers/'.Str::uuid();
        $bytes = $file->get();
        Sales::ensure(Storage::disk('local')->put($path, Crypt::encryptString($bytes)), 'Upload failed. Try again.');

        return ['evidence' => $path, 'mime' => $file->getMimeType(), 'fingerprint' => hash('sha256', $bytes)];
    }

    public static function accountRows(object $o)
    {
        $accounts = collect(json_decode($o->accounts));
        $terms = Sales::terms($o);
        $active = DB::table('payment_accounts')->where('active', true)->where('branch_id', $o->branch_id)
            ->where('currency', $terms['currency'])->where('precision', $terms['precision'])->pluck('id');

        return $accounts->filter(fn ($a) => ($a->method ?? 'bank') !== 'cash' && $active->contains($a->id))->values();
    }

    public static function submit(Request $r, object $o): void
    {
        Sales::ensure(Sales::accountOpen($o) && ! Sales::pending($o->id), 'The payment window is closed or a transfer already needs review.');
        $fields = $r->validate(['account_id' => 'required|integer', 'reference' => 'required|string|max:120', 'paid_on' => 'required|date_format:Y-m-d|before_or_equal:'.now(Sales::terms($o)['timezone'])->toDateString(), 'note' => 'nullable|string|max:500']);
        $account = self::accountRows($o)->firstWhere('id', $fields['account_id']);
        Sales::ensure((bool) $account, 'Choose an active payment destination.');
        $amount = self::amount($r, order: $o);
        self::validKey($account->provider, $account->account, $r->reference);
        $upload = $account->requires_proof || $r->hasFile('proof') ? self::upload($r) : [];
        DB::table('payments')->insert($upload + [
            'order_id' => $o->id, 'branch_id' => $o->branch_id, 'submitted_by' => auth()->id(),
            'amount' => $amount, 'reference' => $r->reference, 'account' => $account->account, 'provider' => $account->provider,
            'note' => $r->note, 'paid_on' => $r->paid_on, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sales::record($o, 'Payment evidence submitted. Please wait for verification before paying again.', ['expires_at' => null], 'payments.approve');
    }

    private static function validKey(string $provider, string $account, string $reference): string
    {
        $normalize = fn ($v) => strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $v));
        Sales::ensure(strlen($normalize($reference)) >= 3, 'Use the full transaction reference.');
        $key = hash('sha256', implode('/', array_map($normalize, [$provider, $account, $reference])));
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$key]);
        Sales::ensure(! DB::table('payments')->where('verified_key', $key)->exists(), 'This transfer was already verified. Contact the branch for reconciliation.');

        return $key;
    }

    public static function review(Request $r, object $o, string $action): void
    {
        Desk::check('proofs.view');
        $r->validate(['payment_id' => 'required|integer', 'review' => 'nullable|string|max:500']);
        $p = DB::table('payments')->where('order_id', $o->id)->whereIn('status', ['submitted', 'review'])->lockForUpdate()->find($r->payment_id);
        Sales::ensure((bool) $p && in_array($o->status, Sales::WAITING, true));
        Sales::ensure($p->submitted_by !== auth()->id(), 'Another reviewer must check your submission.');
        $changes = ['review' => $r->review, 'verified_by' => auth()->id(), 'updated_at' => now()];
        if ($action === 'review') {
            Sales::ensure($p->status === 'submitted');
            DB::table('payments')->where('id', $p->id)->update($changes + ['status' => 'review']);
            Sales::record($o, 'A reviewer is checking this transfer.');
        } elseif (in_array($action, ['rejectProof', 'correctProof'], true)) {
            $r->validate(['review' => 'required|string|max:500']);
            DB::table('payments')->where('id', $p->id)->update($changes + ['status' => $action === 'correctProof' ? 'correction' : 'rejected']);
            Sales::record($o, ($action === 'correctProof' ? 'Please upload corrected evidence. Do not pay again. ' : 'Transfer could not be confirmed. ').$r->review, ['expires_at' => self::deadline($o)]);
        } else {
            $r->validate(['verified' => 'accepted']);
            $amount = self::amount($r, order: $o);
            $key = self::validKey($p->provider, $p->account, $p->reference);
            $remaining = $o->total - $o->paid;
            if ($amount !== $p->amount || $amount > $remaining) {
                Desk::check('payments.reconcile');
                $r->validate(['review' => 'required|string|max:500']);
            }
            $credit = min($amount, $remaining);
            Sales::ensure($credit > 0);
            $receipt = self::receipt($o);
            DB::table('payments')->where('id', $p->id)->update($changes + ['status' => 'verified', 'verified_amount' => $credit, 'excess' => $amount - $credit, 'receipt' => $receipt, 'verified_key' => $key, 'verified_at' => now()]);
            self::credit($o, $credit);
            Documents::order($o, 'Payment receipt', $receipt, ['Payment' => Money::format($credit, Sales::terms($o)), 'Method' => $p->provider, 'Excess' => Money::format($amount - $credit, Sales::terms($o))]);
            if ($amount > $remaining) {
                Desk::alert($o->branch_id, 'payments.reconcile', $o->number, 'An excess transfer needs reconciliation.', '/desk/orders/'.$o->id);
            }
        }
        Desk::audit('payment.'.$action, 'payment', $p->id, [], $o->branch_id);
    }

    public static function deadline(object $o)
    {
        return in_array($o->kind, ['retail', 'counter'], true) && ! $o->paid && ! $o->cancellation ? now()->addMinutes(max(1, (int) (Sales::terms($o)['hold_minutes'] ?? 60))) : null;
    }

    private static function receipt(object $o): string
    {
        return Sales::terms($o)['invoice_prefix'].'-R-'.strtoupper(Str::random(12));
    }

    public static function cash(object $o, int $amount): void
    {
        Sales::ensure(Sales::accountOpen($o) && ! Sales::pending($o->id) && $amount > 0 && $amount <= $o->total - $o->paid, 'Check the amount, order and any transfers awaiting review.');
        $settings = Settings::get($o->branch_id);
        $terms = Sales::terms($o);
        Sales::ensure($settings['cash_enabled'], 'Cash payments are disabled at this branch.');
        Sales::ensure($settings['currency'] === $terms['currency'] && $settings['precision'] === $terms['precision'], 'The order uses a different currency. Contact a manager.');
        $shift = DB::table('shifts')->where('user_id', auth()->id())->where('branch_id', $o->branch_id)->whereNull('closed_at')->lockForUpdate()->first();
        Sales::ensure(! $shift || ($shift->currency === $terms['currency'] && $shift->precision === $terms['precision']), 'Close the shift in its original currency before taking this payment.');
        $receipt = self::receipt($o);
        DB::table('payments')->insert([
            'branch_id' => $o->branch_id, 'order_id' => $o->id, 'submitted_by' => auth()->id(), 'verified_by' => auth()->id(), 'shift_id' => $shift?->id,
            'status' => 'verified', 'amount' => $amount, 'verified_amount' => $amount, 'reference' => $receipt, 'receipt' => $receipt,
            'provider' => 'Cash', 'paid_on' => now(Sales::terms($o)['timezone'])->toDateString(), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::credit($o, $amount);
        Documents::order($o, 'Payment receipt', $receipt, ['Payment' => Money::format($amount, Sales::terms($o)), 'Method' => 'Cash']);
    }

    private static function credit(object $o, int $amount): void
    {
        $paid = $o->paid + $amount;
        $status = $o->status;
        if ($o->status === 'accepted' && $paid >= ($o->kind === 'tailoring' ? $o->deposit : $o->total)) {
            $status = 'confirmed';
        }
        $message = 'Payment verified. '.Money::format($amount, Sales::terms($o)).' received.';
        if ($paid < $o->total) {
            $message .= ' Remaining balance '.Money::format($o->total - $paid, Sales::terms($o)).'.';
        }
        Sales::record($o, $message, ['paid' => $paid, 'status' => $status, 'expires_at' => null], $status === 'confirmed' ? 'orders.prepare' : 'payments.view_balance');
    }

    /** A returned overpayment never changes the credit applied to the order. */
    public static function reconcile(Request $r, object $o): void
    {
        Desk::check('refunds.record_payout');
        $r->validate(['payment_id' => 'required|integer', 'reference' => 'required|string|max:120', 'verified' => 'accepted']);
        $p = DB::table('payments')->where('order_id', $o->id)->where('status', 'verified')->where('excess', '>', 0)->find($r->payment_id);
        Sales::ensure($p && ! DB::table('payment_reconciliations')->where('payment_id', $p->id)->exists(), 'No outstanding overpayment.');
        $ref = self::payoutReference($r);
        $proof = self::upload($r);
        unset($proof['fingerprint']);
        $id = DB::table('payment_reconciliations')->insertGetId($proof + ['payment_id' => $p->id, 'actor_id' => auth()->id(), 'reference' => $ref, 'created_at' => now()]);
        Desk::audit('payment.excess_returned', 'payment_reconciliation', $id, ['payment_id' => $p->id], $o->branch_id);
        Sales::record($o, 'Excess returned to the payer. '.Money::format($p->excess, Sales::terms($o)).'.');
        Documents::order($o, 'Overpayment return', null, ['Excess returned' => Money::format($p->excess, Sales::terms($o))]);
    }

    private static function payoutReference(Request $r): string
    {
        $ref = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $r->reference));
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$ref]);
        Sales::ensure(strlen($ref) >= 3 && ! DB::table('refunds')->where('reference', $ref)->exists()
            && ! DB::table('payment_reconciliations')->where('reference', $ref)->exists(), 'Enter a unique payout reference.');

        return $ref;
    }

    public static function refund(Request $r, object $o, string $action): void
    {
        Sales::ensure(in_array($o->status, ['completed', 'cancelled'], true), 'Request cancellation before a refund on an open order.');
        if ($action === 'requestRefund') {
            $r->validate(['reason' => 'required|string|max:500']);
            Sales::refund($o, self::amount($r, order: $o), $r->reason);
            Sales::record($o, 'Refund requested.');

            return;
        }
        $r->validate(['refund_id' => 'required|integer']);
        $refund = DB::table('refunds')->where('order_id', $o->id)->lockForUpdate()->find($r->refund_id);
        Sales::ensure($refund && $refund->status === ($action === 'payRefund' ? 'approved' : 'requested'));
        $changes = [];
        if ($action === 'payRefund') {
            $r->validate(['reference' => 'required|string|max:120', 'verified' => 'accepted']);
            Sales::ensure($refund->amount <= $o->paid - $o->refunded);
            $ref = self::payoutReference($r);
            $data = self::upload($r);
            unset($data['fingerprint']);
            $data += ['status' => 'refunded', 'reference' => $ref, 'refunded_at' => now(), 'paid_by' => auth()->id()];
            $changes = ['refunded' => $o->refunded + $refund->amount];
            $message = 'Refund verified. '.Money::format($refund->amount, Sales::terms($o)).' returned.';
        } else {
            $r->validate(['reason' => 'required|string|max:500']);
            $data = ['status' => $action === 'approveRefund' ? 'approved' : 'declined', 'decision' => $r->reason, 'approved_by' => auth()->id()];
            $message = 'Refund '.$data['status'].'. '.$r->reason;
        }
        DB::table('refunds')->where('id', $refund->id)->update($data + ['updated_at' => now()]);
        Desk::audit('refund.'.$data['status'], 'refund', $refund->id, ['amount' => $refund->amount, 'currency' => Sales::terms($o)['currency'], 'precision' => Sales::terms($o)['precision']], $o->branch_id);
        Sales::record($o, $message, $changes, $action === 'approveRefund' ? 'refunds.record_payout' : null);
        if ($action === 'payRefund') {
            Documents::order($o, 'Refund receipt', null, ['Payout' => Money::format($refund->amount, Sales::terms($o))]);
        }
    }
}
