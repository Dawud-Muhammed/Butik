<div class="document">
    <header class="shop-nav document-nav">
        <a class="wordmark" href="/">
            @if($site->brand['logo'])<img src="{{ $site->brand['logo'] }}" alt="">@else<b>{{ $site->brand['monogram'] }}</b>@endif
            <span>{{ $site->brand['name'] }}</span></a>
        <div class="row">
            <a href="/collection">Collection</a>
            <a href="/collection/suits">Suits</a>
            <a href="/collection/shoes">Shoes</a>
            <a href="/services/tailoring">Tailoring</a>
            <a href="/guides">Guides</a>
        </div>
    </header>
    <main>
        @if(isset($props['article']))
            {!! $props['article'] !!}
        @else
            @include('discovery.article')
        @endif
    </main>
</div>
