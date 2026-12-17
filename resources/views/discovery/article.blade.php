<article class="page stack reading">
    <nav class="row muted" aria-label="Breadcrumb">
        @foreach($site->breadcrumbs($doc) as $path => $title)
            @unless($loop->first)<span aria-hidden="true">/</span>@endunless
            <a class="linky" href="{{ $path }}" @if($loop->last)aria-current="page"@endif>{{ $title }}</a>
        @endforeach
    </nav>
    <header class="stack">
        <div class="eyebrow">{{ $site->brand['name'] }} @if($doc['date']) · Updated <time datetime="{{ $doc['date'] }}">{{ $doc['date'] }}</time>@endif</div>
        <h1>{{ $doc['name'] }}</h1>
    </header>
    @foreach($doc['paragraphs'] as $paragraph)
        <p style="white-space:pre-line">{{ $paragraph }}</p>
    @endforeach
    @if($doc['edit']['body'])<p style="white-space:pre-line">{{ $doc['edit']['body'] }}</p>@endif
    @if($branch = $doc['branch'])
        @php
            $format = $branch->clock === '12' ? 'g:i a' : 'H:i';
            $opens = Carbon\CarbonImmutable::parse($branch->opens_at)->format($format);
            $closes = Carbon\CarbonImmutable::parse($branch->closes_at)->format($format);
        @endphp
        <section class="panel stack">
            <h2>Opening hours</h2>
            <p>{{ implode(', ', App\Services\StructuredFacts::days($branch)) }}</p>
            <p>{{ $opens }} – {{ $closes }} · {{ $branch->timezone }}</p>
            @if($branch->holidays)<p>Closed on {{ implode(', ', $branch->holidays) }}</p>@endif
            <p>{{ implode(' · ', array_filter([$branch->pickup ? 'Pickup available' : null, $branch->delivery ? 'Delivery available' : null])) }}</p>
            <p>Allow about {{ $branch->measurement_minutes }} minutes for measurements and {{ $branch->fitting_minutes }} minutes for a fitting.</p>
            <p>Standard tailoring deposit at this branch · {{ $branch->deposit_percent }}% of the accepted quote.</p>
            @unless(App\Services\Settings::demo() && in_array($branch->phone, ['+251900000000', '+251900000001'], true))
                <a class="linky" href="tel:{{ $branch->phone }}">Call {{ $branch->name }}</a>
            @endunless
        </section>
    @endif
    @foreach($doc['edit']['faq'] as $entry)
        <details class="panel"><summary>{{ $entry['question'] }}</summary><p>{{ $entry['answer'] }}</p></details>
    @endforeach
    @if($doc['product'] || in_array($doc['key'], ['home', 'suits', 'shoes', 'collection', '/guides/compare']))
        @include('discovery.pieces')
    @endif
    <div class="row">
        <a class="btn" href="/book">Book a measurement</a>
        <a class="btn secondary" href="/collection">Browse the collection</a>
    </div>
    <section class="panel stack">
        <h2>Visit a branch</h2>
        @foreach($site->locations as $location)
            <a class="linky" href="{{ $site->pages['branch-'.$location->id]['path'] }}">{{ $location->name }} · {{ $location->address }}</a>
        @endforeach
        @if($site->brand['email'])<a class="linky" href="mailto:{{ $site->brand['email'] }}">{{ $site->brand['email'] }}</a>@endif
        @if($site->options['profile'])<a class="linky" rel="noopener" href="{{ $site->options['profile'] }}">Business profile</a>@endif
    </section>
    <nav class="stack" aria-label="Shopping guides">
        <h2>Explore our guides</h2>
        <div class="row">
            @foreach($site->pages as $other)
                @if($other['key'] !== $doc['key'] && str_starts_with($other['key'], '/'))
                    <a class="btn secondary sm" href="{{ $other['path'] }}">{{ $other['name'] }}</a>
                @endif
            @endforeach
        </div>
    </nav>
</article>
