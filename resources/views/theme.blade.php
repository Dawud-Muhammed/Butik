@php
    $appearance = $props['appearance'] ?? null;
    if (!$appearance && request()->hasSession()) {
        try {
            $appearance = App\Services\Appearance::context(request());
        } catch (Throwable) {
            // A standalone error document must render even during an outage.
        }
    }
    $versionFile = public_path('build/showroom.version');
    $version = is_file($versionFile) ? trim(file_get_contents($versionFile)) : '';
    $preloads = [];
    if (($props['view'] ?? '') === 'home' && $appearance) {
        $pieces = collect($props['products']);
        $appearance['published'] = $pieces->where('category', 'suit')->pluck('showroom')->filter()->values();
        $shoes = $pieces->where('category', 'shoe')->pluck('showroom');
        $shoe = collect(['gold', 'black', 'white'])->first(fn ($key) => $shoes->containsStrict($key));
        if ($shoe) {
            $preloads = collect($props['looks'])->where('shoe', $shoe)->pluck('image', 'suit');
        }
    }
@endphp
<meta name="theme-color" content="#070707">
<script data-media="{{ $version }}" @if(Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif
    data-appearance="{{ json_encode($appearance, JSON_THROW_ON_ERROR) }}"
    data-looks="{{ json_encode($preloads, JSON_THROW_ON_ERROR) }}">{!! file_get_contents(resource_path('js/appearance.js')) !!}</script>
@if(!isset($props))
    <style @if(Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>{!! file_get_contents(resource_path('css/theme.css')) !!}</style>
@endif
