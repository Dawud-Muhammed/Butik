<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $heading }}</title>
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100svh;background:#100f0e;color:#fff9ee;display:grid;place-items:center;font:1rem/1.6 system-ui,sans-serif}
        main{width:min(38rem,90vw);padding:clamp(1.75rem,6vw,3.5rem);border:1px solid #806c4f;border-radius:1rem;overflow-wrap:anywhere}
        h1{font:500 clamp(2rem,5vw,3.2rem)/1.12 Georgia,serif;margin-block:1.5rem}
        small{color:#e4ba77;letter-spacing:.23em;text-transform:uppercase}
        a{display:inline-block;padding:.75rem 1.4rem;border-radius:.5rem;color:#100f0e;background:#e4ba77;font-weight:600;text-decoration:none;margin-top:1rem}
        a:focus-visible{outline:3px solid white;outline-offset:4px}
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
