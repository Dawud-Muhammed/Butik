<?php

namespace App\Services;

use App\Mail\GmailTransport;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class Access
{
    public static function branches(User $user): array
    {
        if (! $user->active || $user->kind === 'customer') {
            return [];
        }
        $query = DB::table('branches')->where('active', true);
        if ($user->kind !== 'owner') {
            $query->whereIn('id', DB::table('branch_user_roles as a')
                ->join('roles as r', 'a.role_id', '=', 'r.id')
                ->where('a.user_id', $user->id)->where('a.active', true)
                ->where('r.archived', false)->where('r.protected', false)->select('a.branch_id'));
        }

        return $query->orderBy('id')->get()->all();
    }

    private static function grants()
    {
        return DB::table('branch_user_roles as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->join('role_permissions as p', 'p.role_id', '=', 'a.role_id')
            ->join('branches as b', 'b.id', '=', 'a.branch_id')
            ->where('b.active', true)->where('a.active', true)
            ->where('r.archived', false)->where('r.protected', false);
    }

    public static function permissions(User $user, int $branchId): array
    {
        if (! $user->active || $user->kind === 'customer') {
            return [];
        }
        if ($user->kind === 'owner') {
            return DB::table('permissions')->orderBy('key')->pluck('key')->all();
        }

        return self::grants()->where('a.user_id', $user->id)->where('a.branch_id', $branchId)
            ->distinct()->pluck('p.permission')->all();
    }

    /** Check the same user's grants for multiple branches in one query without merging scopes. */
    public static function permissionsByBranch(User $user, array $branchIds): array
    {
        if (! $user->active || $user->kind === 'customer' || ! $branchIds) {
            return [];
        }
        if ($user->kind === 'owner') {
            return array_fill_keys($branchIds, self::permissions($user, $branchIds[0]));
        }

        return self::grants()->where('a.user_id', $user->id)->whereIn('a.branch_id', $branchIds)
            ->distinct()->get(['a.branch_id', 'p.permission'])->groupBy('branch_id')
            ->map(fn ($grants) => $grants->pluck('permission')->all())->all();
    }

    public static function staffIds(int $branchId, string $permission): array
    {
        if (! DB::table('branches')->where('id', $branchId)->where('active', true)->exists()
            || ! DB::table('permissions')->where('key', $permission)->exists()) {
            return [];
        }
        $granted = self::grants()->where('a.branch_id', $branchId)->where('p.permission', $permission)->select('a.user_id');

        return DB::table('users')->where('active', true)->where(fn ($q) => $q->where('kind', 'owner')
            ->orWhere(fn ($q) => $q->where('kind', 'staff')->whereIn('id', $granted)))
            ->orderBy('id')->pluck('id')->all();
    }

    /** The inbox, unread count and queued delivery use the same live authorization query. */
    public static function notices(User $user, ?int $branchId): Builder
    {
        $notices = DB::table('notices')->where('user_id', $user->id);
        if (! $user->active) {
            return $notices->whereRaw('false');
        }

        $notices->where(fn ($q) => $q->whereNull('appointment_id')->orWhereExists(fn ($visit) => $visit
            ->selectRaw('1')->from('appointments')->whereColumn('id', 'notices.appointment_id')
            ->whereColumn('revision', 'notices.appointment_revision')->where('status', 'confirmed')
            ->where('starts_at', '>', now())
            ->when($user->kind === 'customer',
                fn ($a) => $a->where('user_id', $user->id),
                fn ($a) => $a->whereColumn('branch_id', 'notices.branch_id'))));

        // Global notices cover personal account events. Desk records always require branch access.
        $grants = $branchId ? self::permissions($user, $branchId) : [];

        return $notices->where(function (Builder $scope) use ($user, $branchId, $grants) {
            $scope->where(function (Builder $personal) {
                $personal->whereNull('branch_id')->whereNull('permission')->where('url', 'not like', '/desk%');
            });
            if (! $branchId || ! $grants) {
                return;
            }
            $scope->orWhere(function (Builder $branch) use ($user, $branchId, $grants) {
                $branch->where('branch_id', $branchId)->whereIn('permission', $grants)
                    ->whereExists(fn ($b) => $b->selectRaw('1')->from('branches')->where('id', $branchId)->where('active', true));
                // A measurer's assigned balance permission alone never authorizes the sales desk.
                if (! in_array('orders.view', $grants, true)) {
                    $branch->where('url', 'not like', '/desk/orders/%');
                } else {
                    $branch->where(fn ($q) => $q->where('url', 'not like', '/desk/orders/%')
                        ->orWhereExists(fn ($order) => $order->selectRaw('1')->from('orders')
                            ->where('branch_id', $branchId)
                            ->whereRaw("notices.url = '/desk/orders/' || orders.id::text")));
                }
                // A job can change hands between dispatch and delivery without a role change.
                foreach (['tasks.start' => 'staff_id', 'measurements.record' => 'measurer_id', 'inspections.pass' => 'inspector_id'] as $key => $field) {
                    $branch->where(fn ($q) => $q->where('permission', '!=', $key)
                        ->orWhere('url', 'not like', '/desk/tailoring/%')
                        ->orWhereExists(fn ($job) => $job->selectRaw('1')->from('jobs')
                            ->where('branch_id', $branchId)->where($field, $user->id)
                            ->whereRaw("notices.url = '/desk/tailoring/' || jobs.id::text")));
                }
            });
        });
    }

    public static function canDeliverNotice(User $user, object $notice): bool
    {
        return self::notices($user, $notice->branch_id)->where('id', $notice->id)->whereNull('sent_at')->exists();
    }

    public static function canUseEmailOtp(User $user): bool
    {
        if (! app()->environment('demo') || ! Settings::demo() || ! config('identity.demo_skip_otp')) {
            return true;
        }
        if ($user->kind === 'customer') {
            return ! GmailTransport::isReserved($user->email);
        }

        // Only seeded staff and owners can skip a required code.
        return ! str_ends_with(strtolower($user->email), '@butik.test');
    }

    public static function needsOtp(User $user): bool
    {
        if (! self::canUseEmailOtp($user)) {
            return false;
        }
        if ($user->email_otp || ($user->kind === 'staff' && Settings::get()['require_staff_otp'])) {
            return true;
        }
        if (app()->environment('local', 'testing') && Settings::demo() && config('identity.demo_skip_otp')) {
            return false;
        }

        return $user->kind === 'owner' || ($user->kind === 'staff' && self::grants()->where('a.user_id', $user->id)
            ->where('p.permission', 'payments.approve')->exists());
    }

    public static function invalidate(int $id): void
    {
        DB::table('users')->where('id', $id)->increment('session_epoch', 1, ['remember_token' => null]);
        DB::table('sessions')->where('user_id', $id)->delete();
        DB::table(config('auth.passwords.users.table'))
            ->where('email', DB::table('users')->select('email')->where('id', $id))->delete();
    }
}
