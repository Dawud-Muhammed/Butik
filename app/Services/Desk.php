<?php

namespace App\Services;

use App\Jobs\SendNotice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class Desk
{
    public static function branches(): array
    {
        $user = Auth::user();
        if (! $user?->active || $user->kind === 'customer') {
            return [];
        }

        return request()->attributes->get('desk.branches') ?? Access::branches($user);
    }

    public static function branch(): int
    {
        $rows = self::branches();
        $id = (int) session('branch_id');
        if ($id && in_array($id, array_column($rows, 'id'))) {
            return $id;
        }
        abort_unless($rows, 403, 'No active branch assigned.');

        return (int) array_values($rows)[0]->id;
    }

    public static function can(string $permission, ?int $branchId = null): bool
    {
        $user = Auth::user();
        if (! $user?->active || $user->kind === 'customer') {
            return false;
        }
        if ($user->kind === 'owner') {
            return true;
        }
        $id = $branchId ?? self::branch();
        if (! in_array($id, array_column(self::branches(), 'id'))) {
            return false;
        }
        $key = 'desk.perms.'.$user->id.'.'.$id;
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key, Access::permissions($user, $id));
        }

        return in_array($permission, request()->attributes->get($key), true);
    }

    public static function check(string $permission, ?int $branchId = null): void
    {
        abort_unless(self::can($permission, $branchId), 403);
    }

    public static function audit(string $action, string $subject, int|string|null $id = null, array $details = [], ?int $branchId = null): void
    {
        $clean = function ($data) use (&$clean) {
            if (! is_array($data)) {
                return $data;
            }
            foreach ($data as $key => $value) {
                if (preg_match('/password|token|otp|digest|code_secret|pickup_code|body_values|measurements|evidence_path/i', (string) $key)) {
                    unset($data[$key]);
                } else {
                    $data[$key] = $clean($value);
                }
            }

            return $data;
        };
        DB::table('audit_entries')->insert([
            'action' => $action, 'subject' => $subject, 'user_id' => Auth::id(), 'reference' => $id === null ? null : (string) $id,
            'details' => json_encode($clean($details), JSON_THROW_ON_ERROR), 'branch_id' => $branchId ?? request()->attributes->get('desk.active'),
            'ip' => request()->ip(), 'created_at' => now(),
        ]);
    }

    public static function notify(int $userId, string $title, string $body, string $url, ?int $branchId = null, ?string $permission = null, ?object $appointment = null): void
    {
        $id = DB::table('notices')->insertGetId([
            'appointment_id' => $appointment?->id, 'appointment_revision' => $appointment?->revision, 'user_id' => $userId, 'title' => $title, 'body' => $body, 'url' => $url, 'created_at' => now(), 'branch_id' => $branchId, 'permission' => $permission,
        ]);
        SendNotice::dispatch((int) $id)->afterCommit();
    }

    public static function alert(int $branchId, string $permission, string $title, string $body, string $url, ?object $appointment = null): void
    {
        $recipients = Access::staffIds($branchId, $permission);
        if ($permission !== 'orders.view' && str_starts_with($url, '/desk/orders/')) {
            $recipients = array_intersect($recipients, Access::staffIds($branchId, 'orders.view'));
        }
        foreach ($recipients as $userId) {
            self::notify($userId, $title, $body, $url, $branchId, $permission, $appointment);
        }
    }

    public static function notices()
    {
        return Access::notices(Auth::user(), self::branches() ? self::branch() : null);
    }

    public static function brand(?int $branchId = null): array
    {
        return Settings::publicData($branchId);
    }
}
