<!DOCTYPE html>
<html lang="en">
<body style="padding:20px;background:{{ $shop['paper'] }};color:{{ $shop['ink'] }};font:16px/1.6 Arial,sans-serif">
<div style="max-width:520px;overflow-wrap:anywhere;margin:auto;padding:28px;border-top:3px solid {{ $shop['accent'] }}">
@if($shop['logo'])<img alt="" src="{{ url($shop['logo']) }}" width="60">@endif
<p style="font:28px Georgia,serif">{{ $shop['name'] }}</p>
<h1 style="font-size:22px">{{ $title }}</h1>
<p>{{ $text }}</p>
@if($link)<p><a style="display:inline-block;border-radius:8px;padding:12px 24px;background:{{ $shop['ink'] }};color:{{ $shop['paper'] }}" href="{{ $link }}">{{ $action }}</a></p>@endif
<p>If you did not expect this message, ignore it. Do not forward this email.</p>
<small>{{ $shop['email_footer'] ?: $shop['footer'] }}</small>
</div>
</body>
</html>
