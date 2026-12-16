<?php

namespace App\Http\Middleware;

use App\Services\Settings;
use App\Services\SettingsHistory;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GuardCurrency
{
    /** Hold the same lock as publication before reading prices, destinations or order rows. */
    public function handle(Request $request, Closure $next, string $mode = 'shared')
    {
        return DB::transaction(function () use ($request, $next, $mode) {
            SettingsHistory::lockCurrency($mode === 'exclusive');

            // A branch may have closed while the desk request waited for the lock.
            $branch = $request->attributes->get('desk.active');
            if ($branch) {
                abort_unless(DB::table('branches')->where('id', $branch)->where('active', true)->exists(), 403);
            }

            $settings = Settings::get();
            $current = $settings['currency'].'.'.$settings['precision'];
            if (($request->hasHeader('X-Inertia') || $request->hasHeader('X-Butik-Currency'))
                && $request->header('X-Butik-Currency') !== $current) {
                $message = 'The selling currency changed. Review prices and enter the amounts again.';
                if ($request->hasHeader('X-Inertia')) {
                    // Leave the form so Inertia cannot retain values in the previous currency.
                    return redirect($branch ? '/desk' : '/bag')->with('error', $message);
                }
                throw ValidationException::withMessages(['currency' => $message]);
            }

            return $next($request);
        });
    }
}
