<!DOCTYPE html>
<html lang="en"><body>
<div style="font:16px/1.65 Arial,sans-serif;background:{{ $brand['paper'] }};color:{{ $brand['ink'] }};border-top:3px solid {{ $brand['accent'] }};overflow-wrap:anywhere;max-width:540px;margin:auto;padding:25px">
 @if($brand['logo'])<img src="{{ url($brand['logo']) }}" width="60" alt=""/>@endif
 <h1 style="font:30px Georgia;letter-spacing:4px">{{ $shop }}</h1>
 @if($brand['email_intro'])<p>{{ $brand['email_intro'] }}</p>@endif
 <h2>{{ $n->title }}</h2>
 <p>{{ $customer ? $n->body : 'There is an update for your team. Sign in to your branch workspace to review it.' }}</p>
 <a style="display:inline-block;text-decoration:none;padding:12px 22px;background:{{ $brand['ink'] }};color:{{ $brand['paper'] }};border-radius:8px" href="{{ url($n->url) }}">View update →</a>
 <p>{{ $brand['email_footer'] ?: $brand['footer'] }}</p>
</div>

</body></html>
