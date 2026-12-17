<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $props = $page['props'];
        $brand = $props['brand'];
        $seo = $props['seo'] ?? null;
    @endphp
    @include('theme')
    <link rel="icon" href="{{ $brand['icon'] ?: '/mark.svg' }}">
    <title inertia>{{ $seo['title'] ?? $props['heading'] ?? $brand['name'] }}</title>
    @if($seo)
        <link rel="canonical" href="{{ $seo['url'] }}" inertia="canonical">
        @foreach($seo['meta'] as $name => $value)
            <meta {{ str_starts_with($name, 'og:') ? 'property' : 'name' }}="{{ $name }}" content="{{ $value }}" inertia="{{ $name }}">
        @endforeach
        <script type="application/ld+json" inertia="facts">{!! json_encode($seo['json'], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>

    @else
        <meta name="robots" content="noindex,nofollow" inertia="robots">
    @endif
    @viteReactRefresh
    @vite('resources/js/app.tsx')
</head>
<body @if(App\Services\Settings::demo()) data-demo @endif>
@if($seo)
    {{-- The initial, crawlable document uses the same published facts as React. Inertia
         replaces this content when mounted. It stays readable if the bundle fails. --}}
    <div id="app" data-page="{{ json_encode($page, JSON_THROW_ON_ERROR) }}">
        @include('discovery.document', ['site' => App\Services\Discovery::current(), 'doc' => request()->attributes->get('search.page')])
    </div>
@elseif($page['component'] === 'Missing')
    <div id="app" data-page="{{ json_encode($page, JSON_THROW_ON_ERROR) }}">
        <main class="page stack reading">
            <span class="eyebrow">404</span>
            <h1>{{ $props['heading'] }}</h1>
            <p>{{ $props['message'] }}</p>
            <a class="btn" href="/collection">Browse the collection</a>
        </main>
    </div>
@else
    @inertia
@endif
</body>
</html>
