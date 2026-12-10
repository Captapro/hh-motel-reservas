<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <title>Cobros de la máquina sin registrar — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, "Segoe UI", sans-serif; margin: 0; }
        .page-inner { max-width: 900px; margin: 0; padding: 18px 24px 40px; }
        h1 { font-size: 22px; margin:0 0 6px; }
        .sub { color:#999; font-size:13.5px; margin:0 0 16px; line-height:1.5; }
        .banner { background:#14301f; border:1px solid #2f8f55; color:#b6f0cb; padding:10px 14px; border-radius:9px; margin-bottom:14px; font-size:14px; }
        .errors { background:#3a1414; border:1px solid #b42323; color:#ffd2d2; padding:10px 12px; border-radius:8px; margin-bottom:14px; font-size:13.5px; }
        .card { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:14px 16px; margin-bottom:12px; }
        .card.bad { border-color:#b42323; }
        .card.warn { border-color:#93641a; }
        .amount { font-size:20px; font-weight:750; font-variant-numeric:tabular-nums; }
        .meta { color:#aaa; font-size:13px; margin-top:3px; }
        .stays { display:flex; flex-wrap:wrap; gap:8px; margin-top:10px; }
        .stay { display:inline-block; background:#2a2a2a; color:#eee; border:1px solid #3a3a3a; padding:7px 11px; border-radius:7px; font-size:13px; text-decoration:none; }
        .stay:hover { border-color:#ff7918; }
        .btn { display:inline-block; background:#ff7918; color:#fff; border:none; padding:9px 16px; border-radius:7px; font-size:13.5px; font-weight:700; text-decoration:none; cursor:pointer; }
        .btn.secondary { background:#2a2a2a; }
        .ok { color:#8be0a8; font-size:15px; }
        details { margin-top:10px; }
        summary { cursor:pointer; color:#aaa; font-size:12.5px; }
        textarea { width:100%; background:#111; border:1px solid #444; color:#fff; border-radius:8px; padding:8px 10px; font-family:inherit; font-size:14px; margin:8px 0; }
        h2 { font-size:13px; text-transform:uppercase; letter-spacing:.05em; color:#999; margin:20px 0 8px; }
        .label { font-size:12px; color:#999; margin-top:10px; }
    </style>
</head>
<body>
    @include('partials.navbar')
    @php $money = fn ($n) => '$'.number_format($n, 0, ',', '.'); @endphp
    <div class="page-inner">
        <h1>Cobros de la máquina sin registrar</h1>
        <p class="sub">Cuando la máquina cobra y pasan {{ $minutes }} minutos sin que el cobro quede anotado, no se pueden crear reservas ni hacer check-in. Anótalo en la reserva que corresponde (al cobrar, escribe el monto: el sistema le pone el voucher solo) o regístralo como venta suelta, y todo vuelve a la normalidad.</p>

        @if (session('status'))<div class="banner">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="errors">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

        @forelse ($overdue as $c)
            @include('machine._charge', ['c' => $c, 'class' => 'bad'])
        @empty
            <div class="card"><div class="ok">✓ Todos los cobros de la máquina están registrados.</div></div>
            <a class="btn secondary" href="{{ route('rooms.board') }}">Volver al tablero</a>
        @endforelse

        @if ($overdue->isNotEmpty() && ! auth()->user()->isAdministrador())
            <p class="sub">Si no sabes de quién es un cobro, pídele a un administrador que lo revise: solo él lo puede liberar.</p>
        @endif

        @if ($soon->isNotEmpty())
            <h2>Recién cobrados (aún sin bloqueo)</h2>
            @foreach ($soon as $c)
                @include('machine._charge', ['c' => $c, 'class' => 'warn'])
            @endforeach
        @endif
    </div>
</body>
</html>
