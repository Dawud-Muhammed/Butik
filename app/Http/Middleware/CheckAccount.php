<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class CheckAccount
{
    public function handle(Request $request, Closure $next)
    {
        if (($user = $request->user()) && (! $user->active || (int) $request->session()->get('epoch', $user->session_epoch) !== (int) $user->session_epoch)) {
            Auth::logout();
            $request->session()->invalidate();
            Inertia::clearHistory();
            $request->session()->regenerateToken();

            return redirect($user->kind === 'customer' ? '/login' : '/staff/login')->withErrors(['email' => 'This session has ended. Please sign in again.']);
        }

        return $next($request);
    }
}
