<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<link rel="icon" href="/mark.svg">
<title>{{ $doc->kind }} · {{ $doc->number }}</title>
@include('theme', ['brand' => $shop])
<style @if(Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
*{box-sizing:border-box}
body{margin:0;font:16px/1.55 system-ui,sans-serif;font-variant-numeric:tabular-nums;padding:clamp(1rem,4vw,4rem)}
main{margin:auto;padding:clamp(1.1rem,5vw,4rem);max-width:46rem;background:var(--panel);border-top:4px solid var(--accent);border-radius:14px;box-shadow:var(--depth);overflow-wrap:anywhere}
h1{font:2rem Georgia,serif;margin-bottom:.35rem}
header{font:1.45rem Georgia,serif;letter-spacing:.1em}
img{display:block;max-height:50px;max-width:140px;margin-bottom:1rem}
button{padding:.6rem 1.2rem;float:right;color:var(--on-gold);background:var(--gold);box-shadow:var(--bevel);border:1px solid var(--edge);border-radius:9px;font:inherit;font-weight:600;cursor:pointer}
button:focus-visible{outline:var(--focus);outline-offset:4px}
dl{border-block:1px solid var(--edge);padding:1rem 0;display:grid;grid-template-columns:32% minmax(0,1fr);gap:.65rem 1.1rem}
dd{margin:0;white-space:pre-line}
dt,small{color:var(--muted)}
dd.total{font-weight:bold}
p{white-space:pre-line}
@media screen and (max-width:450px){dl{display:block}dt:not(:first-child){margin-top:.8rem}}
@media print{
    html,body,main{padding:0;max-width:none;background:white!important;color:black!important;color-scheme:light!important;box-shadow:none;border:0}
    dt,small{color:#333} button{display:none} dl{break-inside:avoid;border-color:#666}
}
</style>
</head>
<body>
<main>
<button id="print">Print</button>
<script @if(Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
    document.getElementById('print').addEventListener('click', () => window.print());
</script>
<header>
@if($shop['logo'])<img alt="" src="{{ $shop['logo'] }}">@endif
{{ $shop['name'] }}
</header>
@if($shop['legal_name'] || $shop['business_id'])<p>{{ $shop['legal_name'] }} {{ $shop['business_id'] }}</p>@endif
<p>{{ implode(' · ',array_filter([$shop['branch'], $shop['branch_address'] ?? $shop['address'], $shop['branch_phone'] ?? $shop['phone']])) }}</p>
@if($doc->order_id && $doc->kind !== 'Packing slip' && !empty($shop['receipt_heading']))<p><strong>{{ $shop['receipt_heading'] }}</strong></p>@endif
<h1>{{ $doc->kind }}</h1>
<small>{{ $doc->number }} · {{ now()->parse($doc->created_at, 'UTC')->setTimezone($shop['timezone'])->format(match($shop['date_order']){'MDY'=>'M j, Y', 'YMD'=>'Y M d',default=>'d M Y'}.($shop['clock']==='12'?' g:i A':' H:i')) }} {{ $shop['timezone'] }}</small>
<dl>
@if(!empty($shop['delivery_area']))<dt>Delivery area</dt><dd>{{ $shop['delivery_area'] }}</dd>@endif
@php
    // PostgreSQL jsonb does not retain the insertion order of object keys.
    $sequence = $labels ?? array_unique(array_merge(['Order','Customer','Items','Fulfillment','Destination','Discount','Delivery','Total','Paid','Balance'],array_keys($details)));
@endphp
@foreach($sequence as $label)
@php
    $value = $details[$label] ?? null;
    if ($value && in_array($label, ['Promised date', 'Event date'], true)) {
        $value = \Carbon\CarbonImmutable::parse($value)->format(match($shop['date_order']) {'MDY'=>'M j, Y', 'YMD'=>'Y M d', default=>'d M Y'});
    }
@endphp
@if(filled($value))<dt>{{ $label }}</dt><dd @class(['total' => in_array($label, ['Total', 'Balance'], true)])>{{ $value }}</dd>@endif
@endforeach
</dl>
@if($doc->order_id && $doc->kind !== 'Packing slip')
<p>{{ $shop['policies'] }}</p>
@if(($shop['exchanges_enabled'] ?? true) === false)<p>Exchanges are unavailable for this order.</p>@endif
@endif
<p>{{ $shop['footer'] }}</p>
</main>
</body>
</html>
