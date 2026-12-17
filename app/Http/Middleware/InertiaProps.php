<?php

namespace App\Http\Middleware;

use App\Services\Access;
use App\Services\Appearance;
use App\Services\Desk;
use App\Services\Settings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class InertiaProps extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $r): array
    {
        $u = $r->user();
        Inertia::encryptHistory($u !== null);
        $rows = Desk::branches();
        $current = $rows ? Desk::branch() : null;
        $grants = $current ? Access::permissions($u, $current) : [];
        $active = collect($rows)->firstWhere('id', $current);

        return array_merge(parent::share($r), [
            'appearance' => fn () => Appearance::context($r),
            'canTestMail' => $u?->kind === 'owner' && config('mail.default') === 'gmail',
            'user' => $u?->only(['id', 'name', 'kind', 'phone', 'email']),
            'branches' => in_array('branches.switch', $grants) ? $rows : ($active ? [$active] : []),
            'branch' => $active, 'permissions' => $grants,
            'brand' => fn () => Settings::publicData($r->is('desk*') ? $current : null),
            'unread' => fn () => $u ? Desk::notices()->whereNull('read_at')->count() : 0,
            'flash' => fn () => ['success' => session('success') ?? session('status'), 'error' => session('error')],
        ]);
    }
}
