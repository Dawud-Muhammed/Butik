<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Opaque browser namespaces only. The actual preference never travels in a request. */
final class Appearance
{
    public static function context(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }
        $session = $request->session();
        // Session regeneration at OTP/login keeps the journey. Invalidation ends it.
        if (! $session->has('appearance.journey')) {
            $session->put('appearance.journey', Str::random(32));
        }
        $shop = Settings::published()['installation_id'];
        $scope = static fn ($value) => substr(hash_hmac('sha256', $shop.':'.$value, config('app.key')), 0, 32);
        $guest = $scope('guest:'.$session->get('appearance.journey'));
        $user = $request->user();

        return [
            'shop' => $scope('installation'),
            'viewer' => $user ? $scope('viewer:'.$user->getAuthIdentifier()) : $guest,
            // Only the first authenticated response can import a guest choice.
            'guest' => $user?->kind === 'customer' && $session->pull('appearance.transfer', false) ? $guest : null,
            'start' => Settings::get()['default_suit'] ?? 'black',
            'issued' => (int) (microtime(true) * 1000000),
        ];
    }
}
