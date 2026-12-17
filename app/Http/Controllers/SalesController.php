<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Documents;
use App\Services\Phone;
use App\Services\Sales;
use App\Services\Settings;
use App\Services\Settlement;
use App\Services\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SalesController extends Controller
{
    private function staff(Request $r): bool
    {
        if ($r->is('desk/*')) {
            return true;
        }
        abort_unless($r->user()->kind === 'customer', 403);

        return false;
    }

    private function scope(Request $r)
    {
        if ($this->staff($r)) {
            Desk::check('orders.view');

            return DB::table('orders')->where('branch_id', Desk::branch());
        }

        return DB::table('orders')->where('user_id', $r->user()->id);
    }

    /** The same token from a repeated submit returns the original response. */
    private function once(Request $r, string $action, callable $work): int
    {
        $r->validate(['token' => 'required|uuid']);

        return DB::transaction(function () use ($r, $action, $work) {
            $key = ['actor_id' => auth()->id(), 'token' => $r->token];
            if (! DB::table('sale_requests')->insertOrIgnore($key + ['operation' => $action])) {
                $previous = DB::table('sale_requests')->where($key)->first();
                Sales::ensure($previous && $previous->operation === $action, 'Reload and try again.');

                return (int) $previous->order_id;
            }
            $id = $work();
            DB::table('sale_requests')->where($key)->update(['order_id' => $id]);

            return $id;
        }, 3);
    }

    public function checkout(Request $r)
    {
        $staff = $this->staff($r);
        if ($staff) {
            Desk::check('orders.counter_sale');
        }
        $places = DB::table('branches')->where('active', true)->when($staff, fn ($q) => $q->where('id', Desk::branch()))->get(['id', 'name', 'address', 'pickup', 'delivery', 'delivery_fee', 'phone']);
        if ($staff) {
            $lines = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
                ->where('v.active', true)->where('p.status', 'published')->where('p.category', '!=', 'tailoring')
                ->orderBy('p.name')->orderBy('v.id')->get(['v.id as variant_id', 'v.sku', 'v.barcode', 'v.size', 'v.price', 'p.name', 'p.image']);
        } else {
            $r->validate(['items' => 'required|string|max:1000']);
            $lines = Sales::items($r->items);
        }
        foreach ($places as $place) {
            $s = Settings::get($place->id);
            $place->terms = array_intersect_key($s, array_flip(['tax_bps', 'tax_label', 'tax_inclusive', 'free_delivery', 'pickup', 'delivery', 'cash_enabled', 'exchanges_enabled', 'return_days']));
            $place->areas = Settings::deliveryAreas($s);
            $place->promotion = filled($s['promo_code']) && $s['promo_bps'] > 0;
        }
        $inventory = DB::table('inventory')->where('enabled', true)->whereIn('variant_id', $lines->pluck('variant_id'))->whereIn('branch_id', $places->pluck('id'))->get(['branch_id', 'variant_id', DB::raw('physical - reserved - unavailable as available')]);

        return Inertia::render('Checkout', ['lines' => $lines, 'inventory' => $inventory, 'locations' => $places, 'preferred' => $r->integer('branch'), 'counter' => $staff, 'token' => (string) Str::uuid()]);
    }

    public function calculate(Request $r)
    {
        $r->validate(['items' => 'required|string|max:1000', 'branch_id' => 'required|integer', 'delivery_area' => 'nullable|string|max:100', 'promo' => 'nullable|string|max:80']);
        $branch = DB::table('branches')->where('active', true)->find($r->integer('branch_id'));
        abort_unless($branch, 404);
        Sales::ensure(! $r->boolean('delivery') || $branch->delivery, 'This branch does not offer delivery.');
        $lines = Sales::items($r->items);

        return Sales::totals($lines->sum(fn ($line) => $line->price * $line->quantity), $branch, $r->boolean('delivery'), $r->promo, $r->delivery_area);
    }

    public function create(Request $r)
    {
        $staff = $this->staff($r);
        if ($staff) {
            Desk::check('orders.counter_sale');
        }
        $r->validate([
            'branch_id' => 'required|integer', 'items' => 'required|string|max:1000', 'method' => 'required|in:pickup,delivery',
            'name' => 'required|string|max:120', 'phone' => [$staff && $r->input('method') === 'pickup' && $r->boolean('cashNow') && $r->boolean('releaseNow') ? 'nullable' : 'required', 'string', 'max:30', 'regex:/^[+0-9][0-9 ()-]{6,29}$/D'],
            'delivery_area' => 'nullable|string|max:100', 'promo' => 'nullable|string|max:80', 'postal' => 'nullable|string|max:20', 'address' => 'nullable|required_if:method,delivery|string|max:500', 'total' => 'required|integer|min:1',
        ]);
        Phone::check($r->phone);
        $id = $this->once($r, 'checkout', function () use ($staff, $r) {
            $branch = $r->integer('branch_id');
            if ($staff) {
                abort_unless(Desk::branch() === $branch, 403);
            }
            $b = DB::table('branches')->sharedLock()->find($branch);
            $delivery = $r->input('method') === 'delivery';
            Sales::ensure($b && $b->active && ($delivery ? $b->delivery : ($staff || $b->pickup)), 'This collection option is unavailable at this branch.');
            $lines = Sales::items($r->items);
            $terms = Settings::get($branch);
            if ($delivery && $terms['postal_required']) {
                $r->validate(['postal' => 'required|string|max:20']);
            }
            $totals = Sales::totals($lines->sum(fn ($line) => $line->price * $line->quantity), $b, $delivery, $r->promo, $r->delivery_area);
            $total = $totals['total'];
            Sales::ensure($total === $r->integer('total'), 'Prices have changed. Refresh and check the new total before ordering.');
            $o = Sales::open($branch, $staff ? null : auth()->id(), $staff ? 'counter' : 'retail', [
                'name' => $r->name, 'phone' => $r->phone, 'method' => $r->input('method'), 'address' => $delivery ? trim($r->address.' '.$r->postal) : null,
                'total' => $total, 'delivery_fee' => $totals['fee'], 'tax' => $totals['tax'], 'discount' => $totals['discount'], 'status' => $staff ? 'accepted' : 'requested',
            ], $r->delivery_area);
            foreach ($lines as $line) {
                Stock::reserve($branch, $line->variant_id, $line->quantity, $o->number);
                DB::table('order_lines')->insert((array) $line + ['order_id' => $o->id]);
            }
            Sales::record($o, $staff ? 'Counter sale opened.' : 'Order requested. Please wait for branch acceptance before paying.', $staff ? ['expires_at' => Settlement::deadline($o)] : [], $staff ? null : 'orders.accept');
            if ($staff && $r->boolean('cashNow')) {
                Desk::check('payments.record_cash');
                Settlement::cash($o, $total);
                if (! $delivery && $r->boolean('releaseNow')) {
                    Desk::check('orders.handover');
                    Sales::record($o, 'Prepared at the counter.', ['status' => 'ready']);
                    $this->handover($o, $r->name, 'customer', 'Cash counter handover');
                }
            }

            return $o->id;
        });
        if (! $staff) {
            session()->flash('clearBasket', $id);
        }

        return redirect(($staff ? '/desk' : '').'/orders/'.$id)->with('success', 'Order saved.');
    }

    public function index(Request $r)
    {
        $q = $this->scope($r);
        $staff = $this->staff($r);
        $locations = DB::table('branches')->whereIn('id', (clone $q)->select('branch_id'))->get(['id', 'name']);
        if (! $staff && $r->integer('branch')) {
            $q->where('branch_id', $r->integer('branch'));
        }
        if ($r->filled('status')) {
            $q->where('status', (string) $r->string('status'));
        }
        if ($r->boolean('review')) {
            $q->where(fn ($q) => $q->whereNotNull('payment_help')->orWhereIn('id', DB::table('payments')->select('order_id')->whereIn('status', ['submitted', 'review'])));
        }
        if ($r->boolean('refund')) {
            $q->whereIn('id', DB::table('refunds')->select('order_id')->whereIn('status', ['requested', 'approved']));
        }
        if ($r->boolean('cancel')) {
            $q->whereNotNull('cancellation');
        }
        if ($r->filled('q')) {
            $search = trim(mb_substr((string) $r->string('q'), 0, 120));
            $term = '%'.addcslashes($search, '\\%_').'%';
            $q->where(function ($s) use ($term, $search) {
                $s->where('number', 'ilike', $term)->orWhere('name', 'ilike', $term)->orWhere('phone', 'ilike', $term)->orWhere('tailor_ref', 'ilike', $term);
                Phone::orWhereMatches($s, $search);
            });
        }
        $rows = $q->select('id', 'branch_id', 'number', 'name', 'kind', 'total', 'paid', 'refunded', 'status', 'created_at', 'cancellation', 'tailor_ref', 'receipt_header', 'expires_at')
            ->selectRaw("(payment_help is not null or exists(select 1 from payments where order_id=orders.id and status in ('submitted','review'))) as needs_review")
            ->selectRaw("exists(select 1 from refunds where order_id=orders.id and status in ('requested','approved')) as needs_refund")
            ->orderByDesc('updated_at')->paginate(20)->withQueryString();

        $rows->through(function ($o) {
            $o->receipt_header = array_intersect_key(Sales::terms($o), array_flip([
                'currency', 'precision', 'symbol', 'placement', 'decimal', 'group', 'timezone', 'clock', 'date_order',
            ]));

            return $o;
        });

        return Inertia::render('Orders', ['staff' => $staff, 'locations' => $locations, 'rows' => $rows, 'filters' => $r->only('q', 'status', 'review', 'refund', 'cancel', 'branch')]);
    }

    // This link is for customers without accounts. It never exposes recipients, private files or collection codes.
    public function track(int $order)
    {
        $o = DB::table('orders')->whereNull('user_id')->where('id', $order)->first(['number', 'branch_id', 'total', 'paid', 'refunded', 'status', 'kind', 'method', 'receipt_header']);
        abort_unless($o, 404);
        $o->receipt_header = array_intersect_key(Sales::terms($o), array_flip(['currency', 'precision', 'symbol', 'placement', 'decimal', 'group']));
        $branch = DB::table('branches')->where('id', $o->branch_id)->first(['name', 'phone', 'address']);

        return Inertia::render('TrackOrder', ['order' => $o, 'branch' => $branch]);
    }

    public function show(Request $r, int $order)
    {
        $staff = $this->staff($r);
        $o = $this->scope($r)->find($order);
        abort_unless($o, 404);
        if (! $staff) {
            unset($o->shelf, $o->prepared_by);
        }
        if ($staff && ! $o->user_id) {
            $o->track = URL::temporarySignedRoute('order.track', now()->addDays(90), ['order' => $o->id]);
        }
        $o->receipt_header = json_decode($o->receipt_header);
        $o->handover = json_decode($o->handover);
        if (! $staff && $o->handover) {
            unset($o->handover->notes,$o->handover->staff_id);
        }
        $canPay = Sales::accountOpen($o) && ! Sales::pending($o->id);
        $o->accounts = $canPay && (! $staff || Desk::can('payment_accounts.view')) ? Settlement::accountRows($o) : [];
        $o->pickup_code = ! $staff && ! $o->cancellation && $o->method === 'pickup' && $o->status === 'ready' && $o->paid === $o->total && $o->pickup_code ? decrypt($o->pickup_code) : null;
        $o->job = $o->kind === 'tailoring' && (! $staff || Desk::can('jobs.view')) ? DB::table('jobs')->where('order_id', $o->id)->value('id') : null;
        $where = ['order_id' => $o->id];
        $evidence = ! $staff || Desk::can('proofs.view');
        if (! $evidence && $o->payment_help !== null) {
            $o->payment_help = 'Payment report logged. Contact a payment reviewer.';
        }
        $payments = DB::table('payments')->where($where)->orderByDesc('id')
            ->select('id', 'status', 'amount', 'verified_amount', 'excess', 'provider', 'receipt', 'paid_on', 'created_at', 'verified_at', 'review')
            ->selectRaw('(select id from payment_reconciliations where payment_id=payments.id) as reconciliation')
            ->when($evidence, fn ($q) => $q->selectRaw('evidence is not null as has_proof')->addSelect('reference', 'note', 'account', 'submitted_by'))
            ->when($staff && $evidence, fn ($q) => $q->selectRaw('exists(select 1 from payments other_payment where other_payment.fingerprint=payments.fingerprint and other_payment.id<>payments.id) as duplicate_image'))
            ->get();
        $refunds = DB::table('refunds')->where($where)->orderByDesc('id')->get(['id', 'amount', 'reason', 'status', 'decision', 'refunded_at', 'created_at']);

        return Inertia::render('Sale', [
            'documents' => (! $staff || (Desk::can('receipts.print') && Desk::can('receipts.view')))
                ? DB::table('issued_documents')->where('order_id', $order)->when(! $staff, fn ($q) => $q->where('kind', '!=', 'Packing slip'))->latest('id')->get(['id', 'number', 'kind']) : [],
            'exchanges' => $staff && ($o->receipt_header->exchanges_enabled ?? true) && $o->status === 'completed' && Desk::can('returns.inspect') && Desk::can('orders.counter_sale')
                ? DB::table('variants as v')->join('inventory as i', 'i.variant_id', '=', 'v.id')->join('products as p', 'v.product_id', '=', 'p.id')
                    ->where('i.branch_id', $o->branch_id)->where('i.enabled', true)->where('v.active', true)->where('p.status', 'published')->where('p.category', '!=', 'tailoring')
                    ->whereRaw('i.physical > i.reserved + i.unavailable')->get(['v.id', 'v.price', 'v.sku']) : [],
            'order' => $o, 'staff' => $staff, 'payments' => $payments, 'refunds' => $refunds,
            'lines' => DB::table('order_lines')->where($where)->get(),
            'events' => DB::table('order_events')->where($where)->orderByDesc('id')->get(['message', 'status', 'total', 'created_at']),
            'clearBasket' => session('clearBasket') === $o->id, 'token' => (string) Str::uuid(), 'canPay' => $canPay,
        ]);
    }

    public function evidence(Request $r, int $order, string $kind, int $entry)
    {
        abort_unless($this->scope($r)->where('id', $order)->exists(), 404);
        if ($this->staff($r)) {
            Desk::check('proofs.view');
        }
        if ($kind === 'reconciliation') {
            $record = DB::table('payment_reconciliations as r')->join('payments as p', 'p.id', '=', 'r.payment_id')
                ->where('p.order_id', $order)->where('r.id', $entry)->first(['r.mime', 'r.evidence', 'p.branch_id']);
        } else {
            $record = DB::table($kind === 'refund' ? 'refunds' : 'payments')->where('order_id', $order)->find($entry);
        }
        abort_unless($record && $record->evidence, 404);
        Desk::audit('proofs.view', $kind, $entry, [], $record->branch_id);

        return response(Crypt::decryptString(Storage::disk('local')->get($record->evidence)), 200, [
            'Content-Type' => $record->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline',
        ]);
    }

    private function handover(object $o, string $name, string $type, ?string $notes, ?int $packages = null): void
    {
        Sales::ensure($o->status === 'ready' && ! $o->cancellation && $o->paid === $o->total && ! Sales::pending($o->id), 'Complete preparation and settle the balance before collection.');
        foreach (DB::table('order_lines')->where('order_id', $o->id)->orderBy('variant_id')->get() as $line) {
            Stock::issue($o->branch_id, $line->variant_id, $line->quantity, $o->number);
        }
        if ($o->kind === 'tailoring') {
            $changed = DB::table('jobs')->where('order_id', $o->id)->where('branch_id', $o->branch_id)->where('status', 'ready')->update(['status' => 'completed', 'updated_at' => now()]);
            Sales::ensure($changed > 0, 'The tailoring job is not ready for handover.');
        }
        Sales::record($o, $type === 'runner' ? 'Handed to the delivery representative. Contact the branch about delivery.' : 'Collected at the shop.', [
            'status' => 'completed', 'pickup_code' => null, 'completed_at' => now(), 'handover' => json_encode(['name' => $name, 'type' => $type, 'staff_id' => auth()->id(), 'notes' => $notes, 'packages' => $packages]),
        ]);
        Documents::order($o, 'Handover record', null, ['Recipient' => $name, 'Role' => $type, 'Packages' => $packages]);
    }

    private function inspect(Request $r, object $o): void
    {
        Desk::check('returns.open');
        $r->validate(['line_id' => 'required|integer', 'quantity' => 'required|integer|min:1', 'condition' => 'required|in:resellable,quarantine', 'reason' => 'required|string|max:300', 'received' => 'accepted']);
        $line = DB::table('order_lines')->where('order_id', $o->id)->find($r->line_id);
        $n = $r->integer('quantity');
        Sales::ensure($o->status === 'completed' && $line && $line->returned + $n <= $line->quantity, 'Check the quantity already returned.');
        $terms = Sales::terms($o);
        Sales::checkReturnPeriod($o);
        $exchange = null;
        if ($r->filled('exchange')) {
            Desk::check('orders.counter_sale');
            Sales::ensure($terms['exchanges_enabled'] ?? true, 'This order’s original terms do not allow exchanges.');
            $exchange = Sales::items($r->integer('exchange').':'.$n)->first();
            Sales::ensure($exchange->variant_id !== $line->variant_id && $exchange->price === $line->price && $terms['currency'] === Settings::get()['currency'] && ! $o->refunded && ! DB::table('refunds')->where('order_id', $o->id)->whereIn('status', ['requested', 'approved'])->exists(), 'Exchange for another item of equal value before any refunds.');
        }
        $id = DB::table('order_returns')->insertGetId(['exchange_id' => $exchange?->variant_id, 'order_id' => $o->id, 'line_id' => $line->id, 'quantity' => $n, 'condition' => $r->condition, 'reason' => $r->reason, 'staff_id' => auth()->id(), 'created_at' => now()]);
        DB::table('order_lines')->where('id', $line->id)->increment('returned', $n);
        Stock::restock($o->branch_id, $line->variant_id, $n, 'RETURN-'.$id);
        if ($r->condition === 'quarantine') {
            Stock::move($o->branch_id, $line->variant_id, 'quarantine', $n, 'RETURN-'.$id, $r->reason);
        }
        if ($exchange) {
            Stock::reserve($o->branch_id, $exchange->variant_id, $n, 'EXCHANGE-'.$id);
            Stock::issue($o->branch_id, $exchange->variant_id, $n, 'EXCHANGE-'.$id);
            Sales::record($o, "Exchanged {$n} × {$line->sku} for {$exchange->sku}. No balance due.");

            return;
        }
        Sales::record($o, "Returned {$n} × {$line->sku} after inspection.");
    }

    public function action(Request $r, int $order, string $action)
    {
        $staff = $this->staff($r);
        $permissions = [
            'reconcile' => 'payments.reconcile', 'reportTransfer' => 'proofs.submit_for_customer', 'resolveTransfer' => 'payments.reconcile', 'correctProof' => 'proofs.request_correction',
            'accept' => 'orders.accept', 'quote' => 'orders.revise_quote', 'reject' => 'orders.reject', 'cancel' => 'orders.cancel', 'denyCancel' => 'orders.cancel',
            'prepare' => 'orders.prepare', 'ready' => 'orders.mark_ready', 'handover' => 'orders.handover', 'refreshAccounts' => 'payment_accounts.manage',
            'proof' => 'proofs.submit_for_customer', 'review' => 'payments.match', 'approve' => 'payments.approve', 'rejectProof' => 'proofs.reject',
            'requestCancel' => 'orders.request_cancel', 'cash' => 'payments.record_cash', 'return' => 'returns.inspect',
            'requestRefund' => 'refunds.request', 'approveRefund' => 'refunds.approve', 'declineRefund' => 'refunds.decline', 'payRefund' => 'refunds.record_payout',
        ];
        if ($staff) {
            abort_unless(isset($permissions[$action]), 403);
            Desk::check($permissions[$action]);
        } else {
            abort_unless(in_array($action, ['reportTransfer', 'proof', 'acceptQuote', 'declineQuote', 'requestCancel', 'requestRefund'], true), 403);
        }
        $this->once($r, $action.'/'.$order, function () use ($r, $order, $action, $staff) {
            $o = $this->scope($r)->lockForUpdate()->find($order);
            abort_unless($o, 404);
            if ($o->cancellation) {
                Sales::ensure(in_array($action, ['review', 'approve', 'rejectProof', 'correctProof', 'resolveTransfer', 'cancel', 'denyCancel'], true), 'Resolve the cancellation request first.');
            }
            if (in_array($action, ['requestCancel', 'cancel', 'denyCancel', 'reject', 'declineQuote', 'quote'], true)) {
                $r->validate(['reason' => 'required|string|max:500']);
            }
            switch ($action) {
                case 'reportTransfer':
                    $r->validate(['reason' => 'required|string|max:500']);
                    Sales::ensure((in_array($o->status, Sales::WAITING, true) || $o->status === 'expired') && $o->paid < $o->total && ! Sales::pending($o->id));
                    Sales::record($o, 'A transfer needs investigation. Wait for the branch before sending more money.', [
                        'payment_help' => $r->reason, 'expires_at' => null,
                    ], 'payments.reconcile');
                    break;
                case 'resolveTransfer':
                    $r->validate(['reason' => 'required|string|max:500', 'verified' => 'accepted']);
                    Sales::ensure($o->payment_help !== null);
                    Desk::audit('payment.investigated', 'order', $o->id, ['report' => $o->payment_help], $o->branch_id);
                    Sales::record($o, 'Transfer investigation closed. '.$r->reason, [
                        'payment_help' => null, 'expires_at' => $o->status === 'accepted' ? Settlement::deadline($o) : null,
                    ]);
                    break;
                case 'accept':
                case 'acceptQuote':
                    Sales::ensure($o->status === ($staff ? 'requested' : 'quoted'));
                    if (! $staff) {
                        Sales::ensure($r->integer('total') === $o->total, 'The quote changed. Please refresh.');
                    }
                    Sales::record($o, 'Order accepted. Submit payment before the reservation expires.', [
                        'status' => 'accepted', 'accounts' => Sales::accounts($o->branch_id), 'expires_at' => Settlement::deadline($o),
                    ], 'orders.view');
                    break;
                case 'quote':
                    Sales::ensure($o->status === 'requested');
                    $new = Settlement::amount($r);
                    if ($new < $o->total) {
                        Desk::check('orders.discount');
                    }
                    Sales::record($o, 'Revised quote. '.$r->reason, ['total' => $new, 'adjustment' => $new - $o->total, 'quote_note' => $r->reason, 'status' => 'quoted']);
                    break;
                case 'reject':
                case 'declineQuote':
                    Sales::ensure($o->status === ($staff ? 'requested' : 'quoted'));
                    Sales::close($o, $staff ? 'rejected' : 'cancelled', $r->reason);
                    break;
                case 'requestCancel':
                    Sales::ensure(! in_array($o->status, Sales::TERMINAL, true));
                    Sales::record($o, 'Cancellation requested. '.$r->reason, ['cancellation' => $r->reason, 'expires_at' => null], 'orders.cancel');
                    break;
                case 'cancel':
                    Sales::ensure($o->kind !== 'tailoring', 'Cancel the job from the workshop.');
                    Sales::close($o, 'cancelled', $r->reason);
                    break;
                case 'denyCancel':
                    Sales::ensure((bool) $o->cancellation);
                    $o->cancellation = null;
                    Sales::record($o, 'Cancellation declined. '.$r->reason, ['cancellation' => null, 'expires_at' => $o->status === 'accepted' && ! Sales::pending($o->id) ? Settlement::deadline($o) : null]);
                    break;
                case 'prepare':
                    Sales::ensure($o->kind !== 'tailoring' && $o->status === 'confirmed' && $o->paid === $o->total);
                    Sales::record($o, 'The branch is preparing your order.', ['status' => 'preparing', 'prepared_by' => auth()->id()]);
                    break;
                case 'ready':
                    Sales::ensure($o->kind !== 'tailoring' && $o->status === 'preparing');
                    $r->validate(['shelf' => 'nullable|string|max:100']);
                    Sales::record($o, $o->method === 'delivery' ? 'Ready for the shop’s delivery representative.' : 'Ready for pickup.', ['status' => 'ready', 'ready_at' => now(), 'shelf' => $r->shelf], 'orders.handover');
                    break;
                case 'handover':
                    $r->validate(['collector' => 'required|string|max:120', 'type' => 'required|in:customer,proxy,runner', 'notes' => 'nullable|string|max:500', 'verified' => 'accepted']);
                    Sales::ensure(($o->method === 'delivery') === ($r->type === 'runner'), 'Check the collection method.');
                    if ($r->type === 'runner') {
                        Desk::check('delivery.dispatch');
                        $r->validate(['packages' => 'required|integer|min:1|max:500']);
                    }
                    Sales::ensure($o->status === 'ready' && $o->pickup_code);
                    if ($o->user_id && $r->type !== 'runner') {
                        Sales::ensure(hash_equals(decrypt($o->pickup_code), strtoupper((string) $r->input('code'))), 'Invalid pickup code.');
                    } else {
                        $r->validate(['notes' => 'required|string|max:500']);
                    }
                    $this->handover($o, $r->collector, $r->type, $r->notes, $r->type === 'runner' ? $r->integer('packages') : null);
                    break;
                case 'refreshAccounts':
                    Sales::ensure(in_array($o->status, Sales::WAITING, true) && ! Sales::pending($o->id));
                    Desk::audit('payment_accounts.replace', 'order', $o->id, ['previous_ids' => collect(json_decode($o->accounts))->pluck('id')], $o->branch_id);
                    Sales::record($o, 'Payment instructions updated. Contact the branch if a previous transfer was made.', ['accounts' => Sales::accounts($o->branch_id)]);
                    break;
                case 'reconcile': Settlement::reconcile($r, $o);
                    break;
                case 'proof': Settlement::submit($r, $o);
                    break;
                case 'correctProof': case 'review': case 'approve': case 'rejectProof': Settlement::review($r, $o, $action);
                    break;
                case 'cash': $r->validate(['verified' => 'accepted']);
                    Settlement::cash($o, Settlement::amount($r));
                    break;
                case 'return': $this->inspect($r, $o);
                    break;
                case 'requestRefund': case 'approveRefund': case 'declineRefund': case 'payRefund': Settlement::refund($r, $o, $action);
                    break;
                default: abort(404);
            }

            if ($action === 'ready') {
                Documents::order($o, 'Packing slip');
            }
            if ($action === 'quote' || $action === 'accept' || $action === 'acceptQuote') {
                Documents::order($o, $action === 'quote' ? 'Revised quote' : 'Order confirmation', null, ['Reason' => $o->quote_note, 'Pay by (UTC)' => $o->expires_at ? (string) $o->expires_at : null]);
            }

            return $order;
        });

        return redirect(($staff ? '/desk' : '').'/orders/'.$order)->with('success', 'Order updated.');
    }
}
