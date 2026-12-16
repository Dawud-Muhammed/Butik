<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class StockController extends Controller
{
    private const RULES = [
        'opening' => 'stock.receive', 'receive' => 'stock.receive', 'damage' => 'stock.request_adjustment',
        'restore' => 'stock.release_quarantine', 'discard' => 'stock.approve_adjustment', 'count' => 'stock.count',
        'adjust' => 'stock.request_adjustment', 'approve' => 'stock.approve_adjustment', 'decline' => 'stock.approve_adjustment',
        'configure' => 'catalog.availability', 'supplier' => 'suppliers.create', 'supplier_edit' => 'suppliers.edit',
        'request' => 'transfers.request', 'authorize' => 'transfers.approve', 'reject' => 'transfers.approve',
        'dispatch' => 'transfers.dispatch', 'cancel' => 'transfers.request', 'receive_transfer' => 'transfers.receive', 'resolve' => 'transfers.resolve_shortage',
    ];

    public function index()
    {
        Desk::check('stock.view');
        $b = Desk::branch();
        $q = DB::table('variants as v')->join('products as p', 'v.product_id', '=', 'p.id')
            ->leftJoin('inventory as i', fn ($j) => $j->on('v.id', '=', 'i.variant_id')->where('i.branch_id', $b))
            ->select('v.id', 'v.sku', 'v.size', 'v.barcode', 'v.active', 'p.image', 'p.name', 'p.status', 'i.id as stock_id')
            ->selectRaw('coalesce(i.physical,0) physical, coalesce(i.reserved,0) reserved, coalesce(i.unavailable,0) unavailable, coalesce(i.threshold,2) threshold, coalesce(i.enabled,true) enabled')
            ->orderBy('p.name')->orderBy('v.size');
        // Committed units are part of reserved until handover. Compute their share
        // from fully paid, open orders so captures and reversals are reflected once.
        $committed = DB::table('order_lines as l')->join('orders as o', 'l.order_id', '=', 'o.id')
            ->where('o.branch_id', $b)->whereColumn('o.paid', 'o.total')
            ->whereNotIn('o.status', ['completed', 'expired', 'cancelled', 'rejected'])
            ->groupBy('l.variant_id')->selectRaw('l.variant_id, sum(l.quantity) committed');
        $q->leftJoinSub($committed, 'c', 'c.variant_id', '=', 'v.id')->selectRaw('coalesce(c.committed,0) committed');
        $history = DB::table('stock_movements as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.branch_id', $b)->orderByDesc('m.id')
            ->select('m.id', 'm.created_at', 'm.quantity', 'm.reference', 'm.type', 'm.variant_id', 'm.physical', 'm.reserved', 'm.unavailable', 'm.reason', 'u.name as actor');
        if (Desk::can('suppliers.view')) {
            $history->addSelect('m.supplier_id');
        }
        if (Desk::can('stock.see_cost')) {
            $q->addSelect('v.cost');
            $history->addSelect('m.unit_cost', 'm.currency', 'm.precision');
        }

        return Inertia::render('Stock', [
            'rows' => $q->get(),
            'suppliers' => Desk::can('suppliers.view') ? DB::table('suppliers')->where('branch_id', $b)->orderBy('name')->get() : [],
            'destinations' => DB::table('branches')->orderBy('name')->get(['id', 'name', 'active']),
            'movements' => $history->paginate(50),
            'counts' => DB::table('stock_adjustments')->where('branch_id', $b)->orderByRaw("(status='pending') desc,id desc")->limit(300)->get(),
            'transfers' => DB::table('stock_transfers')->where(fn ($q) => $q->where('from_branch_id', $b)->orWhere('to_branch_id', $b))->orderByRaw("(status in ('requested','authorized','dispatched','shortage')) desc,id desc")->limit(300)->get(),
            'grants' => self::RULES,
        ]);
    }

    public function mutate(Request $r)
    {
        $b = Desk::branch();
        $v = $r->validate(['action' => ['required', Rule::in(array_keys(self::RULES))], 'token' => 'required|uuid', 'branch' => 'required|integer']);
        abort_unless($b === (int) $v['branch'], 409, 'The active branch changed. Refresh before continuing.');
        $a = $v['action'];
        Desk::check('stock.view');
        Desk::check(self::RULES[$a]);
        DB::transaction(function () use ($r, $a, $b, $v) {
            $request = ['token' => $v['token'], 'actor' => auth()->id(), 'action' => $a, 'branch_id' => $b];
            if (! DB::table('stock_actions')->insertOrIgnore($request)) {
                Stock::ensure(DB::table('stock_actions')->where($request)->exists(), 'This request belongs to another action. Refresh and try again.');

                return;
            }
            $why = $r->validate(['reason' => 'required|string|max:400'])['reason'];
            if (in_array($a, ['supplier', 'supplier_edit'])) {
                $id = $a === 'supplier_edit' ? $r->integer('id') : null;
                $d = $r->validate(['name' => ['required', 'string', 'max:120', Rule::unique('suppliers')->where('branch_id', $b)->ignore($id)], 'contact' => 'nullable|string|max:120', 'active' => 'required|boolean']);
                if ($id !== null) {
                    abort_unless(DB::table('suppliers')->where('branch_id', $b)->where('id', $id)->update($d), 404);
                } else {
                    $id = DB::table('suppliers')->insertGetId($d + ['branch_id' => $b]);
                }
                Desk::audit($a, 'supplier', $id, ['reason' => $why], $b);

                return;
            }
            if (in_array($a, ['approve', 'decline'])) {
                $c = DB::table('stock_adjustments')->where('branch_id', $b)->lockForUpdate()->find($r->integer('id'));
                abort_unless($c, 404);
                Stock::ensure($c->status === 'pending', 'This count has been reviewed.');
                if ($a === 'approve') {
                    Stock::ensure(Stock::locked($b, $c->variant_id)->physical === $c->expected, 'Stock changed. Reject this proposal and recount.');
                    Stock::move($b, $c->variant_id, 'count', $c->counted - $c->expected, "COUNT-$c->id", $why);
                }
                DB::table('stock_adjustments')->where('id', $c->id)->update(['status' => $a === 'approve' ? 'approved' : 'declined', 'reviewer_id' => auth()->id(), 'reviewed_at' => now()]);
                Desk::audit($a, 'stock_adjustment', $c->id, ['reason' => $why], $b);

                return;
            }
            if (in_array($a, ['authorize', 'reject', 'cancel', 'dispatch', 'receive_transfer', 'resolve'])) {
                $this->transfer($r, $a, $b, $why);

                return;
            }
            $r->validate(['variant' => 'required|integer|exists:variants,id']);
            $vid = $r->integer('variant');
            $row = Stock::locked($b, $vid);
            if ($a === 'configure') {
                $d = $r->validate(['threshold' => 'required|integer|min:0|max:1000000', 'enabled' => 'required|boolean']);
                DB::table('inventory')->where('id', $row->id)->update($d);
                Desk::audit('stock.configure', 'inventory', $row->id, $d + ['reason' => $why], $b);

                return;
            }
            $r->validate(['quantity' => 'required|integer|max:1000000|min:'.(in_array($a, ['count', 'adjust']) ? '0' : '1')]);
            $n = $r->integer('quantity');
            if ($a === 'request') {
                $dest = $r->integer('destination');
                Stock::ensure($dest !== $b && DB::table('branches')->where('active', true)->where('id', $dest)->exists(), 'Select another active branch.');
                Stock::ensure($row->physical - $row->reserved - $row->unavailable >= $n, 'Not enough units available.');
                $id = DB::table('stock_transfers')->insertGetId(['from_branch_id' => $b, 'to_branch_id' => $dest, 'variant_id' => $vid, 'requested_by' => auth()->id(), 'quantity' => $n, 'reason' => $why]);
                Desk::audit('transfers.request', 'stock_transfer', $id, [], $b);
                Desk::alert($b, 'transfers.approve', 'Stock transfer requested', "Check transfer #$id.", '/desk/stock');

                return;
            }
            if (in_array($a, ['count', 'adjust'])) {
                Stock::ensure($n >= $row->reserved + $row->unavailable, 'Resolve reservations or quarantine before reducing the physical count.');
                Stock::ensure(! DB::table('stock_adjustments')->where(['branch_id' => $b, 'variant_id' => $vid, 'status' => 'pending'])->exists(), 'There is already a pending count for this size.');
                $id = DB::table('stock_adjustments')->insertGetId(['branch_id' => $b, 'variant_id' => $vid, 'expected' => $row->physical, 'counted' => $n, 'reason' => $why, 'user_id' => auth()->id()]);
                Desk::audit('stock.count', 'stock_adjustment', $id, [], $b);
                Desk::alert($b, 'stock.approve_adjustment', 'Count to review', "Check count #$id.", '/desk/stock');

                return;
            }
            $ref = $v['token'];
            $supplier = null;
            $cost = null;
            $damage = 0;
            if ($a === 'opening') {
                Stock::ensure(! DB::table('stock_movements')->where(['branch_id' => $b, 'variant_id' => $vid])->exists(), 'Opening stock was already established. Choose Receive instead.');
            }
            if ($a === 'receive') {
                $ref = $r->validate(['reference' => 'required|string|max:80', 'damaged' => 'nullable|integer|min:0|max:'.$n,
                    'unit_cost' => 'nullable|integer|min:0|max:10000000000'])['reference'];
                $damage = $r->integer('damaged');
                if ($r->filled('unit_cost')) {
                    Desk::check('stock.see_cost');
                }
                $cost = $r->filled('unit_cost') ? $r->integer('unit_cost') : DB::table('variants')->where('id', $vid)->value('cost');
                if ($r->filled('supplier')) {
                    Desk::check('suppliers.view');
                    $supplier = $r->integer('supplier');
                    abort_unless(DB::table('suppliers')->where(['id' => $supplier, 'active' => true, 'branch_id' => $b])->exists(), 403);
                }
                Stock::ensure(! DB::table('stock_movements')->where(['branch_id' => $b, 'variant_id' => $vid, 'type' => 'receive', 'reference' => $ref])->exists(), 'This purchase reference was already received for this size.');
            }
            Stock::move($b, $vid, $a, $n, $ref, $why, $supplier, $cost);
            if ($damage) {
                Stock::move($b, $vid, 'quarantine', $damage, 'RECEIPT-'.$v['token'], 'Damaged on receipt · '.$ref, $supplier);
            }
        }, 3);

        return back()->with('success', 'Inventory updated.');
    }

    private function transfer(Request $r, string $a, int $b, string $reason): void
    {
        $t = DB::table('stock_transfers')->lockForUpdate()->find($r->integer('id'));
        abort_unless($t && ($a === 'receive_transfer' ? $t->to_branch_id : $t->from_branch_id) === $b, 404);
        $allowed = match ($a) {
            'authorize','reject' => ['requested'],'dispatch' => ['authorized'],'cancel' => ['requested', 'authorized'],
            'receive_transfer' => ['dispatched'],'resolve' => ['shortage']
        };
        Stock::ensure(in_array($t->status, $allowed), 'This transfer has already changed. Refresh the page.');
        $ref = "TR-$t->id";
        $data = ['updated_at' => now()];
        $move = fn ($type, $n) => Stock::move($b, $t->variant_id, $type, $n, $ref, $reason);
        switch ($a) {
            case 'authorize': $move('allocate', $t->quantity);
                $state = 'authorized';
                break;
            case 'reject':$state = 'rejected';
                break;
            case 'cancel':
                if ($t->status === 'authorized') {
                    Desk::check('transfers.approve');
                    $move('cancel_transfer', $t->quantity);
                }
                $state = 'cancelled';
                break;
            case 'dispatch':
                Stock::ensure(DB::table('branches')->where('id', $t->to_branch_id)->where('active', true)->sharedLock()->exists(), 'Destination is closed. Cancel the transfer.');
                $move('dispatch', $t->quantity);
                $state = 'dispatched';
                break;
            case 'receive_transfer':
                $r->validate(['quantity' => 'required|integer|min:0|max:'.$t->quantity]);
                $n = $r->integer('quantity');
                if ($n) {
                    $move('receive_transfer', $n);
                }
                $data['received'] = $n;
                $state = $n === $t->quantity ? 'received' : 'shortage';
                break;
            case 'resolve':
                $r->validate(['resolution' => 'required|in:lost,recovered']);
                $data['resolution'] = $r->resolution.' — '.$reason;
                if ($r->resolution === 'recovered') {
                    $move('recover_transfer', $t->quantity - $t->received);
                }
                $state = 'resolved';
                break;
        }
        DB::table('stock_transfers')->where('id', $t->id)->update(['status' => $state] + $data);
        Desk::audit("transfers.$state", 'stock_transfer', $t->id, ['reason' => $reason] + $data, $b);
        Desk::alert($b === $t->to_branch_id ? $t->from_branch_id : $t->to_branch_id, 'stock.view', 'Transfer update', "$ref is $state.", '/desk/stock');
    }
}
