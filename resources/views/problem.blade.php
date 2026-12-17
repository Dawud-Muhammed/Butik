<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="{{ $brand ? '/mark.svg' : 'data:,' }}">
    <title>{{ $heading }}</title>
    @include('theme')
    <style @if(Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
        *{box-sizing:border-box}
        body{margin:0;min-height:100svh;display:grid;place-items:center;font:1rem/1.6 system-ui,sans-serif}
        main{width:min(38rem,90vw);padding:clamp(1.75rem,6vw,3.5rem);border:1px solid var(--edge);background:var(--panel);box-shadow:var(--depth);border-radius:1rem;overflow-wrap:anywhere}
        h1{font:500 clamp(2rem,5vw,3.2rem)/1.12 Georgia,serif;margin-block:1.5rem}
        small{color:var(--accent);letter-spacing:.23em;text-transform:uppercase}
        a{display:inline-block;padding:.75rem 1.4rem;border-radius:.5rem;color:var(--on-gold);background:var(--gold);border:1px solid var(--edge);box-shadow:var(--bevel);font-weight:600;text-decoration:none;margin-top:1rem}
        a:focus-visible{outline:var(--focus);outline-offset:4px}
    </style>
</head>
<body>
    <main>
        <small>@if($brand){{ $brand['name'] }} · @endif{{ $status }}</small>
        <h1>{{ $heading }}</h1>
        <p>{{ $message }}</p>
        <a href="{{ $target }}">{{ $label }}</a>
    </main>
</body>
</html>
