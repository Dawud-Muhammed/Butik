<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use App\Services\Money;
use App\Services\Sales;
use App\Services\Settings;
use App\Services\Settlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PaymentDeskController extends Controller
{
    public function accounts()
    {
        Desk::check('payment_accounts.manage');

        return Inertia::render('PaymentDesk', ['accounts' => DB::table('payment_accounts')->where('branch_id', Desk::branch())->orderBy('id')->get()]);
    }

    public function save(Request $r)
    {
        Desk::check('payment_accounts.manage');
        $branch = Desk::branch();
        DB::transaction(function () use ($r, $branch) {
            $settings = Settings::get($branch);
            $terms = ['currency' => $settings['currency'], 'precision' => $settings['precision']];
            if ($r->filled('id')) {
                $r->validate([
                    'id' => 'required|integer', 'action' => 'required|in:retire,activate',
                    'revision' => 'required|integer|min:1',
                ]);
                $account = DB::table('payment_accounts')->where('branch_id', $branch)->lockForUpdate()->find($r->id);
                abort_unless($account, 404);
                $active = $r->action === 'activate';
                Sales::ensure(! $active || ($account->currency === $terms['currency'] && $account->precision === $terms['precision']),
                    'This destination used a different currency. Add a verified destination for the current currency.');
                if ($account->active === $active) {
                    return;
                }
                Sales::ensure($account->revision === $r->integer('revision'), 'This destination changed. Reload before updating it.');
                $id = $account->id;
                DB::table('payment_accounts')->where('id', $id)->update([
                    'active' => $active, 'revision' => $account->revision + 1, 'updated_at' => now(),
                ]);
                if (! $active) {
                    $this->notifyRetirement($branch, $id);
                }
                $change = $r->action;
            } else {
                $data = $r->validate([
                    'action' => 'nullable|in:create', 'provider' => 'required|string|max:80|not_regex:/^cash$/i',
                    'method' => 'sometimes|in:bank,wallet', 'requires_proof' => 'sometimes|boolean',
                    'account' => 'required|string|max:90', 'holder' => 'required|string|max:100',
                    'instructions' => 'nullable|string|max:700', 'qr' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024',
                ]);
                unset($data['action']);
                $data['account'] = strtoupper(preg_replace('/\s+/', '', $data['account']));
                $duplicate = DB::table('payment_accounts')->where($terms)->where('branch_id', $branch)
                    ->whereRaw('LOWER(provider) = LOWER(?)', [$data['provider']])->where('account', $data['account'])->exists();
                Sales::ensure(! $duplicate, 'This account already exists. Reactivate the original instead.');
                if ($r->hasFile('qr')) {
                    $data['qr'] = '/storage/'.$r->file('qr')->store('qr', 'public');
                }
                $id = DB::table('payment_accounts')->insertGetId($data + $terms + [
                    'branch_id' => $branch, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $change = 'create';
            }
            Desk::audit('payment_accounts.manage', 'payment_account', $id, ['change' => $change] + $terms, $branch);
        });

        return back()->with('success', 'Payment destination saved.');
    }

    private function notifyRetirement(int $branch, int $id): void
    {
        DB::table('orders')->where('branch_id', $branch)->whereIn('status', Sales::WAITING)
            ->whereColumn('paid', '<', 'total')->whereJsonContains('accounts', [['id' => $id]])
            ->lockForUpdate()->chunkById(40, function ($orders) {
                foreach ($orders as $order) {
                    Sales::record($order, 'A payment destination has been retired. Contact the branch if you already sent a transfer.', [], 'payments.reconcile');
                }
            });
    }

    public function shifts()
    {
        Desk::check('shifts.open');
        $b = Desk::branch();
        $permitted = Desk::can('shifts.approve_difference');
        $rows = DB::table('shifts as s')->join('users as u', 'u.id', '=', 's.user_id')->where('s.branch_id', $b)
            ->when(! $permitted, fn ($q) => $q->where('s.user_id', auth()->id()))->select('s.*', 'u.name')->selectRaw('(select coalesce(sum(verified_amount),0) from payments where shift_id=s.id) as collected')
            ->orderByRaw('s.closed_at desc nulls first')->limit(80)->get();

        return Inertia::render('PaymentDesk', ['shifts' => $rows]);
    }

    public function shift(Request $r)
    {
        $r->validate(['action' => 'required|in:open,close,approve', 'note' => 'nullable|string|max:600', 'id' => 'nullable|integer']);
        $b = Desk::branch();
        DB::transaction(function () use ($r, $b) {
            $filters = ['branch_id' => $b, 'user_id' => auth()->id()];
            DB::table('users')->where('id', auth()->id())->lockForUpdate()->first();
            $open = DB::table('shifts')->where($filters)->whereNull('closed_at')->lockForUpdate()->first();
            switch ($r->action) {
                case 'open':
                    Desk::check('shifts.open');
                    Sales::ensure(! $open, 'Your shift is already open.');
                    $settings = Settings::get($b);
                    $id = DB::table('shifts')->insertGetId($filters + [
                        'currency' => $settings['currency'], 'precision' => $settings['precision'],
                        'opening' => Settlement::amount($r, 'amount', true), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    break;
                case 'close':
                    Desk::check('shifts.close');
                    Sales::ensure($open && $open->id === $r->integer('id'));
                    $id = $open->id;
                    $expected = $open->opening + DB::table('payments')->where('shift_id', $id)->sum('verified_amount');
                    $r->validate(['amount' => 'required|regex:/^\d{1,10}(\.\d{1,3})?$/D']);
                    $counted = Money::parse($r->input('amount'), (array) $open);
                    if ($counted !== $expected) {
                        $r->validate(['note' => 'required|string|max:600']);
                    }
                    DB::table('shifts')->where('id', $id)->update(compact('expected', 'counted') + ['closed_at' => now(), 'note' => $r->note, 'updated_at' => now()]);
                    break;
                case 'approve':
                    Desk::check('shifts.approve_difference');
                    $id = $r->integer('id');
                    Sales::ensure(DB::table('shifts')->where(['branch_id' => $b, 'id' => $id])->whereNull('reviewer_id')->whereNotNull('closed_at')->where('user_id', '!=', auth()->id())->update(['reviewer_id' => auth()->id(), 'updated_at' => now()]) === 1, 'A different manager must check this shift.');
            }
            Desk::audit('shifts.'.$r->action, 'shift', $id, [], $b);
        });

        return back()->with('success', 'Cash register updated.');
    }
}
