<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class DiscoveryHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        // Inertia can put account or cart state on otherwise public HTML routes.
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if (! $response->isOk() || ! $request->attributes->get('search.indexable')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return $response;
    }
}
