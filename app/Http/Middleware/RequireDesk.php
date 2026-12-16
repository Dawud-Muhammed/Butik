<?php

namespace App\Http\Middleware;

use App\Services\Access;
use Closure;
use Illuminate\Http\Request;

class RequireDesk
{
    public function handle(Request $r, Closure $next)
    {
        $u = $r->user();
        abort_unless($u?->active && in_array($u->kind, ['staff', 'owner']), 403);
        $branches = Access::branches($u);
        abort_unless(count($branches) > 0, 403, 'No active branch assigned. Contact the shop owner.');
        $r->attributes->set('desk.branches', $branches);
        $id = (int) $r->session()->get('branch_id', 0);
        if (! in_array($id, array_column($branches, 'id'))) {
            $id = (int) $branches[0]->id;
            if (! $r->isMethodSafe() && $r->session()->has('branch_id')) {
                abort(403, 'Branch no longer available');
            }
            $r->session()->put('branch_id', $id);
        }
        if (! $r->isMethodSafe() && ($r->headers->has('X-Butik-Branch') || $r->headers->has('X-Inertia')) && (int) $r->header('X-Butik-Branch') !== $id) {
            return redirect('/desk')->with('error', 'Your active branch changed. Check the branch before trying again.');
        }
        $r->attributes->set('desk.active', $id);

        return $next($r);
    }
}
