<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access;
use App\Services\Desk;
use App\Services\Settings;
use App\Services\VisitCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AdministrationController extends Controller
{
    public function roles(Request $request)
    {
        Desk::check('roles.view');
        $owner = $request->user()->kind === 'owner';
        $keys = DB::table('role_permissions')->get()->groupBy('role_id');
        $people = DB::table('branch_user_roles as a')->join('users as u', 'a.user_id', '=', 'u.id')
            ->where('a.active', true)->when(! $owner, fn ($q) => $q->where('a.branch_id', Desk::branch()))
            ->get(['a.role_id', 'u.name', 'a.user_id'])->groupBy('role_id');
        $permissions = Access::permissions($request->user(), Desk::branch());
        $assigned = DB::table('branch_user_roles')->where('active', true)->distinct()->pluck('role_id');
        $roles = DB::table('roles')->where('archived', false)->orderByDesc('protected')->orderBy('name')
            ->get()->map(function ($role) use ($keys, $people, $permissions, $assigned, $request) {
                $role->keys = collect($keys->get($role->id))->pluck('permission')->sort()->values();
                $role->members = collect($people->get($role->id))->unique('user_id')->pluck('name')->values();
                $role->editable = ! $role->protected && ! $assigned->contains($role->id) && $role->keys->diff($permissions)->isEmpty();
                if ($request->user()->kind === 'owner' && ! $role->protected) {
                    $role->editable = true;
                }

                return $role;
            });
        $catalog = DB::table('permissions')->orderBy('key')->get();

        return Inertia::render('Roles', compact('roles', 'catalog', 'owner'));
    }

    public function saveRole(Request $request)
    {
        Desk::check('roles.grant_permissions');
        Desk::check($request->id ? 'roles.edit' : 'roles.create');
        $data = $request->validate([
            'id' => 'nullable|integer|min:1', 'name' => ['required', 'string', 'max:100', Rule::unique('roles')->ignore($request->integer('id'))],
            'description' => 'nullable|string|max:400', 'keys' => 'required|array|min:1', 'keys.*' => 'string|distinct|exists:permissions,key',
        ]);
        $keys = $data['keys'];
        $owner = $request->user()->kind === 'owner';
        $permitted = Access::permissions($request->user(), Desk::branch());
        abort_if(array_diff($keys, $permitted), 403);
        DB::transaction(function () use ($data, $keys, $owner, $permitted) {
            $updates = ['name' => $data['name'], 'description' => $data['description'] ?? null, 'updated_at' => now()];
            $previous = [];
            if ($id = $data['id'] ?? null) {
                $role = DB::table('roles')->lockForUpdate()->where('protected', false)->where('archived', false)->find($id);
                abort_unless($role, 403);
                $members = DB::table('branch_user_roles')->where('role_id', $id)->where('active', true)->pluck('user_id');
                $previous = DB::table('role_permissions')->where('role_id', $id)->pluck('permission')->all();
                abort_if(! $owner && ($members->isNotEmpty() || array_diff($previous, $permitted)), 403);
                DB::table('roles')->where('id', $id)->update($updates);
                foreach ($members->unique() as $uid) {
                    Access::invalidate($uid);
                    Desk::notify($uid, 'Role updated', 'Your workspace permissions changed. Please sign in again.', '/staff/login');
                }
            } else {
                $id = DB::table('roles')->insertGetId($updates + ['created_at' => now()]);
            }
            DB::table('role_permissions')->where('role_id', $id)->whereNotIn('permission', $keys)->delete();
            DB::table('role_permissions')->insertOrIgnore(array_map(fn ($key) => ['role_id' => $id, 'permission' => $key, 'scope' => 'Branch'], $keys));
            Desk::audit('roles.saved', 'role', $id, ['before' => $previous, 'after' => $keys]);
        });

        return back()->with('success', 'Role saved.');
    }

    public function archive(Request $request, int $id)
    {
        Desk::check('roles.archive');
        DB::transaction(function () use ($id, $request) {
            $role = DB::table('roles')->where('protected', false)->lockForUpdate()->find($id);
            abort_unless($role, 403);
            abort_if(array_diff(DB::table('role_permissions')->where('role_id', $id)->pluck('permission')->all(),
                Access::permissions($request->user(), Desk::branch())), 403);
            if (DB::table('branch_user_roles')->where('role_id', $id)->where('active', true)->exists()) {
                throw ValidationException::withMessages(['role' => 'Remove active assignments before archiving this role.']);
            }
            DB::table('roles')->where('id', $id)->update(['archived' => true, 'updated_at' => now()]);
            Desk::audit('roles.archived', 'role', $id);
        });

        return back()->with('success', 'Role archived.');
    }

    public function branches(Request $request)
    {
        Desk::check('branches.view');
        $owner = $request->user()->kind === 'owner';
        $records = DB::table('branches')->when(! $owner, fn ($q) => $q->where('id', Desk::branch()))
            ->orderBy('id')->get();
        $managers = collect();
        $owners = collect();
        if (Desk::can('branches.edit')) {
            $owners = User::where('active', true)->where('kind', 'owner')->get(['id', 'name']);
            $managers = DB::table('branch_user_roles as a')->join('users as u', 'u.id', '=', 'a.user_id')
                ->join('roles as r', 'r.id', '=', 'a.role_id')->join('role_permissions as p', 'p.role_id', '=', 'r.id')
                ->whereIn('a.branch_id', $records->pluck('id'))->where('a.active', true)
                ->where('u.active', true)->where('u.kind', 'staff')->where('r.archived', false)->where('r.protected', false)
                ->where('p.permission', 'branches.view')->orderBy('u.name')
                ->distinct()->get(['a.branch_id', 'u.id', 'u.name'])->groupBy('branch_id');
        }
        foreach ($records as $row) {
            $row->closed_days = json_decode($row->closed_days);
            $row->opens_at = substr($row->opens_at, 0, 5);
            $row->closes_at = substr($row->closes_at, 0, 5);
            $row->timezone = Settings::get($row->id)['timezone'];
            $row->managers = $owners->toBase()->concat($managers->get($row->id, []))->values();
        }

        return Inertia::render('Branches', compact('records', 'owner') + ['conflicts' => session('branch.conflicts', [])]);
    }

    public function saveBranch(Request $request)
    {
        $id = $request->integer('id') ?: null;
        abort_if($id && $id !== Desk::branch() && $request->user()->kind !== 'owner', 403);
        Desk::check($id ? 'branches.edit' : 'branches.create', $id);
        $request->merge(['code' => strtoupper((string) $request->code)]);
        $data = $request->validate([
            'name' => 'required|string|max:100', 'address' => 'required|string|max:250', 'phone' => 'required|string|max:32',
            'code' => ['required', 'alpha_dash:ascii', 'max:32', Rule::unique('branches')->ignore($id)],
            'opens_at' => 'required|date_format:H:i', 'closes_at' => 'required|date_format:H:i|after:opens_at',
            'closed_days' => 'present|array|max:6', 'closed_days.*' => 'integer|distinct|min:1|max:7',
            'pickup' => 'required|boolean', 'delivery' => 'required|boolean', 'active' => 'required|boolean',
            'delivery_fee' => 'required|integer|min:0|max:1000000000', 'manager_id' => 'nullable|integer|min:1',
        ]);
        $data['closed_days'] = json_encode(array_values(array_map('intval', $data['closed_days'])));
        $data['updated_at'] = now();
        DB::transaction(function () use ($id, $data) {
            VisitCalendar::lock();
            if ($id) {
                $branch = DB::table('branches')->lockForUpdate()->find($id);
                abort_unless($branch, 404);
                if (! $data['active'] && $branch->active) {
                    Desk::check('branches.archive', $id);
                    $this->verifyClosure($id);
                }
                if ($data['delivery_fee'] !== $branch->delivery_fee) {
                    Desk::check('delivery.configure_fees', $id);
                }
                if (! empty($data['manager_id'])) {
                    abort_unless(in_array($data['manager_id'], Access::staffIds($id, 'branches.view')), 422);
                }
                $conflicts = [];
                $zone = Settings::get($id)['timezone'];
                $visits = DB::table('appointments')->where('branch_id', $id)
                    ->whereIn('status', VisitCalendar::BUSY)->where('ends_at', '>', now())
                    ->orderBy('starts_at')->get(['id', 'starts_at', 'ends_at']);
                foreach ($visits as $visit) {
                    $start = CarbonImmutable::parse($visit->starts_at, 'UTC')->setTimezone($zone);
                    $hours = VisitCalendar::hours((object) ($data + ['id' => $id]), $start);
                    if (! $hours || $start->lt($hours[0]) || CarbonImmutable::parse($visit->ends_at, 'UTC')->gt($hours[1])) {
                        $conflicts[] = ['id' => $visit->id, 'day' => $start->toDateString(), 'starts_at' => $visit->starts_at];
                    }
                }
                if ($conflicts) {
                    if (Desk::can('appointments.view', $id)) {
                        session()->flash('branch.conflicts', $conflicts);
                    }
                    throw ValidationException::withMessages(['hours' => 'Reschedule '.count($conflicts).' affected visits before changing these hours.']);
                }
                DB::table('branches')->where('id', $id)->update($data);
                if (! $data['active']) {
                    DB::table('branch_user_roles')->where('branch_id', $id)->update(['active' => false]);
                }
            } else {
                $data['manager_id'] = null;
                if (! empty($data['delivery_fee'])) {
                    Desk::check('delivery.configure_fees');
                }
                $id = DB::table('branches')->insertGetId($data + ['created_at' => now()]);
            }
            $fields = array_flip(['active', 'code', 'name', 'opens_at', 'closes_at', 'closed_days', 'delivery_fee', 'pickup', 'delivery', 'manager_id']);
            Desk::audit('branch.saved', 'branch', $id, [
                'before' => isset($branch) ? array_intersect_key((array) $branch, $fields) : [],
                'after' => array_intersect_key($data, $fields),
            ], $id);
        });

        return redirect('/desk/branches')->with('success', 'Branch saved.');
    }

    private function verifyClosure(int $id): void
    {
        if (! DB::table('branches')->where('active', true)->where('id', '!=', $id)->exists()) {
            throw ValidationException::withMessages(['active' => 'Keep at least one active branch.']);
        }
        if (DB::table('branch_user_roles')->where('branch_id', $id)->where('active', true)->exists()) {
            throw ValidationException::withMessages(['active' => 'Reassign staff to another branch or revoke their access here before closing this branch.']);
        }
        $open = DB::table('appointments')->where('branch_id', $id)->whereIn('status', VisitCalendar::BUSY)->exists()
            || DB::table('orders')->where('branch_id', $id)->whereNotIn('status', ['completed', 'cancelled', 'expired', 'rejected'])->exists()
            || DB::table('jobs')->where('branch_id', $id)->whereNotIn('status', ['completed', 'cancelled'])->exists()
            || DB::table('stock_transfers')->where(fn ($q) => $q->where('from_branch_id', $id)->orWhere('to_branch_id', $id))->whereIn('status', ['requested', 'authorized', 'dispatched', 'shortage'])->exists()
            || DB::table('shifts')->where('branch_id', $id)->whereNull('closed_at')->exists()
            || DB::table('payment_accounts')->where('branch_id', $id)->where('active', true)->exists()
            || DB::table('orders')->where('branch_id', $id)->whereNotNull('payment_help')->exists()
            || DB::table('payments')->where('branch_id', $id)->whereIn('status', ['submitted', 'review'])->exists()
            || DB::table('payments')->where('branch_id', $id)->where('excess', '>', 0)
                ->whereNotIn('id', DB::table('payment_reconciliations')->select('payment_id'))->exists()
            || DB::table('refunds')->where('branch_id', $id)->whereIn('status', ['requested', 'approved'])->exists()
            || DB::table('stock_adjustments')->where('branch_id', $id)->where('status', 'pending')->exists()
            || DB::table('inventory')->where('branch_id', $id)->where('physical', '>', 0)->exists()
            || DB::table('cloth_rolls')->where('branch_id', $id)->where('on_hand', '>', 0)->exists();
        if ($open) {
            throw ValidationException::withMessages(['active' => 'Retire active payment destinations and resolve visits, sales, payments, refunds, cash shifts, tailoring work, counts, transfers and stock balances before closing this branch.']);
        }
    }
}
