@php
    $versionFile = public_path('build/showroom.version');
    $media = is_file($versionFile) ? '?v='.trim(file_get_contents($versionFile)) : '';
    $items = match($doc['key']) {
        'suits' => $site->products->where('category', 'suit'),
        'shoes' => $site->products->where('category', 'shoe'),
        default => $doc['product'] ? collect([$doc['product']]) : $site->products,
    };
@endphp
<div class="guide-pieces">
    @foreach($items as $piece)
        <section class="panel stack">
            <a class="linky" href="/piece/{{ $piece->slug }}">
                @if($piece->image)
                    @php
                        $stem = preg_match('~^/showroom/products/[a-z-]+\.png$~D', $piece->image) ? substr($piece->image, 0, -4) : null;
                    @endphp
                    <img src="{{ $piece->image }}" loading="lazy"
                        @if($stem) srcset="{{ $stem }}-sm.webp{{ $media }} 480w, {{ $stem }}.webp{{ $media }} 960w" sizes="240px" @endif
                        alt="{{ $piece->gallery->first()?->alt ?: $piece->name }}"
                         width="240" height="280" style="object-fit:contain">
                @endif
                <h2>{{ $piece->name }}</h2>
            </a>
            <p>{{ implode(' · ', array_filter([$piece->color, $piece->material, $piece->fit, $piece->included])) }}</p>
            @if($doc['product'])
                <p>{{ $piece->care }}</p>
            @endif
            @if($piece->category === 'tailoring')
                <a class="linky" href="/services/measurements">Made to measure</a>
            @else
                @foreach($piece->variants as $v)
                    <p>
                        <b>{{ $piece->size_system }} {{ $v->size }} · {{ App\Services\Money::format($v->price,$site->brand) }}</b>
                        <br><small>{{ $v->sku }} · {{ $site->locations->filter(fn ($b) => ($v->stock[$b->id] ?? 0) > 0)->pluck('name')->join(', ') ?: 'Sold out' }}</small>
                    </p>
                @endforeach
            @endif
        </section>
    @endforeach
</div>
