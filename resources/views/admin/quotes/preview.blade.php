@php
    $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
    $tz = 'America/Santiago';
    $starts = $startsAt->copy()->timezone($tz)->locale('es');
    $ends = $starts->copy()->addMinutes($minutes);
    $hours = $minutes % 60 === 0 ? intdiv($minutes, 60).' h' : intdiv($minutes, 60).' h '.($minutes % 60).' min';
    $name = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));
    $steps = array_filter(array_map('trim', explode("\n", (string) ($data['instructions'] ?? ''))));
    $saved = (int) collect($rows)->sum('discount');
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Vista previa de la cotización — HH Motel</title>
    <style>
        :root { --navy:#14161c; --ink:#1c1f26; --soft:#6a707c; --line:#e4e6ea; --accent:#ff7918; }
        * { box-sizing:border-box; }
        body { margin:0; background:#eef0f3; color:var(--ink); font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; line-height:1.45; font-size:14.5px; }
        .preview-bar { background:#fff3e6; border-bottom:2px solid var(--accent); color:#9a3412; padding:10px 16px; text-align:center; font-weight:700; }
        .problem { background:#fdecec; color:#8a1f1f; padding:10px 28px; font-weight:600; }
        .sheet { max-width:720px; margin:24px auto; background:#fff; box-shadow:0 6px 30px rgba(20,22,28,.08); }
        header { background:var(--navy); color:#fff; display:flex; justify-content:space-between; align-items:center; gap:16px; padding:22px 28px; border-bottom:3px solid var(--accent); }
        header img { width:170px; height:auto; }
        header .doc { text-align:right; } header .doc b { display:block; font-size:13px; letter-spacing:.18em; text-transform:uppercase; } header .doc span { font-size:13px; color:#c3c7cf; }
        .block { padding:18px 28px; border-bottom:1px solid var(--line); }
        h2 { font-size:11px; font-weight:700; letter-spacing:.14em; text-transform:uppercase; color:var(--soft); margin:0 0 8px; }
        .two { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:20px; } .two p { margin:0; } .main { font-size:17px; font-weight:700; }
        .muted { color:var(--soft); font-size:13px; }
        .item { display:flex; justify-content:space-between; gap:16px; padding:12px 0; border-top:1px solid var(--line); } .item:first-of-type { border-top:0; }
        .amount { text-align:right; font-weight:700; white-space:nowrap; }
        .total { display:flex; justify-content:space-between; align-items:baseline; font-size:22px; font-weight:800; border-top:2px solid var(--navy); padding-top:12px; margin-top:4px; }
        .pay { display:block; text-align:center; background:var(--accent); color:#1f1408; font-weight:800; font-size:16px; padding:14px; border-radius:6px; margin-top:14px; }
        ul.steps { margin:0; padding-left:18px; font-size:13.5px; color:#3a3f49; }
    </style>
</head>
<body>
<div class="preview-bar">Vista previa — así la verá el cliente. Todavía no está creada ni retiene Playrooms.</div>
@foreach ($problems as $p)<div class="problem">⚠ {{ $p }}</div>@endforeach
<div class="sheet">
    <header>
        <img src="{{ asset('images/hh-logo-wide.png') }}" alt="HH Motel Santiago Playrooms">
        <div class="doc"><b>Cotización</b><span>(borrador) · {{ now($tz)->format('d/m/Y') }}</span></div>
    </header>
    <section class="block two">
        <div>
            <h2>Preparada para</h2>
            <p class="main">{{ $name !== '' ? $name : '—' }}</p>
            @if (! empty($data['email']))<p class="muted">{{ $data['email'] }}</p>@endif
            @if (! empty($data['phone']))<p class="muted">{{ $data['phone'] }}</p>@endif
        </div>
        <div>
            <h2>Tu visita</h2>
            <p class="main">{{ ucfirst($starts->translatedFormat('l j \d\e F')) }}</p>
            <p class="muted">{{ $starts->format('H:i') }} a {{ $ends->format('H:i') }}{{ $ends->toDateString() !== $starts->toDateString() ? ' del día siguiente' : '' }} · {{ $hours }}</p>
            @if (count($rows))<p class="muted">{{ count($rows) }} Playroom(s) · {{ collect($rows)->sum('guests') }} personas</p>@endif
        </div>
    </section>
    @if (! empty($data['notes']))<section class="block"><div style="white-space:pre-line;">{{ $data['notes'] }}</div></section>@endif
    <section class="block">
        <h2>Detalle</h2>
        @forelse ($rows as $r)
            <div class="item">
                <div>
                    <b>Playroom {{ $r['room']->name }}</b>
                    <div class="muted">{{ $r['guests'] }} persona(s) · capacidad hasta {{ $r['room']->category->max_capacity }}</div>
                    @if ($r['extra_fee'] > 0)<div class="muted">Incluye personas adicionales: {{ $money($r['extra_fee']) }}</div>@endif
                    @if ($r['discount'] > 0)<div class="muted">Descuento{{ $r['label'] ? ' ('.$r['label'].')' : '' }}: −{{ $money($r['discount']) }}</div>@endif
                </div>
                <div class="amount">{{ $money($r['final']) }}</div>
            </div>
        @empty
            @if (! count($items))<p class="muted">Sin Playrooms elegidos.</p>@endif
        @endforelse
        @foreach ($items as $i)
            <div class="item">
                <div><b>{{ $i['description'] }}</b>@if ($i['quantity'] > 1)<div class="muted">{{ $i['quantity'] }} × {{ $money($i['unit_price']) }}</div>@endif</div>
                <div class="amount">{{ $money($i['quantity'] * $i['unit_price']) }}</div>
            </div>
        @endforeach
        @if ($saved > 0)<div class="muted" style="text-align:right; margin-top:8px;">Ahorras {{ $money($saved) }} con tu descuento</div>@endif
        <div class="total"><span>Total</span><span>{{ $money($total) }}</span></div>
        <span class="pay">Pagar ahora</span>
    </section>
    @if ($steps)
        <section class="block"><h2>Indicaciones</h2><ul class="steps">@foreach ($steps as $step)<li>{{ $step }}</li>@endforeach</ul></section>
    @endif
</div>
</body>
</html>
