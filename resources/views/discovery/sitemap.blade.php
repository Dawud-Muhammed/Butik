{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach($pages as $doc)
    <url>
        <loc>{{ $site->origin.$doc['path'] }}</loc>
        @if($doc['date'])<lastmod>{{ $doc['date'] }}</lastmod>@endif
    </url>
@endforeach
</urlset>
