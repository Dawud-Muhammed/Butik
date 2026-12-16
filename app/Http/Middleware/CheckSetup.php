<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;

class CheckSetup
{
    public function handle(Request $request, Closure $next)
    {
        if (Settings::active()) {
            return $next($request);
        }

        $allowed = $request->is('staff/login', 'two-factor', 'forgot-password', 'reset-password', 'reset-password/*', 'logout', 'robots.txt', 'sitemap.xml', 'mark.svg');
        if ($request->user()?->kind === 'owner') {
            $allowed = $allowed || $request->is('desk/setup', 'desk/settings/media/*');
        }
        if (! $allowed) {
            if (! $request->isMethodSafe()) {
                abort(403, 'Owner setup is incomplete.');
            }

            if ($request->user()?->kind === 'owner') {
                return redirect('/desk/setup');
            }

            return redirect('/staff/login')->with('success', 'The shop is private until setup is complete.');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
