<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <title>Ingresos sin check-in — HH Motel</title>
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
        .row { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
        .room { font-size:17px; font-weight:700; }
        .meta { color:#aaa; font-size:13px; margin-top:3px; }
        .late { color:#ff8a8a; font-weight:700; }
        .btn { display:inline-block; background:#ff7918; color:#fff; border:none; padding:9px 16px; border-radius:7px; font-size:13.5px; font-weight:700; text-decoration:none; cursor:pointer; }
        .btn.secondary { background:#2a2a2a; }
        .ok { color:#8be0a8; font-size:15px; }
        details { margin-top:10px; }
        summary { cursor:pointer; color:#aaa; font-size:12.5px; }
        textarea { width:100%; background:#111; border:1px solid #444; color:#fff; border-radius:8px; padding:8px 10px; font-family:inherit; font-size:14px; margin:8px 0; }
        h2 { font-size:13px; text-transform:uppercase; letter-spacing:.05em; color:#999; margin:20px 0 8px; }
    </style>
</head>
<body>
    @include('partials.navbar')
    <div class="page-inner">
        <h1>Ingresos sin check-in</h1>
        <p class="sub">Cuando un ingreso presencial lleva más de {{ $minutes }} minutos creado sin check-in, no se pueden crear otras reservas ni registrar ventas sueltas. Haz el check-in (cobrando lo pendiente si falta) y todo vuelve a la normalidad. Si el cliente no entró, cancela la reserva.</p>

        @if (session('status'))<div class="banner">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="errors">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

        @forelse ($overdue as $b)
            <div class="card bad">
                <div class="row">
                    <div>
                        <div class="room">{{ $b->room?->name }} · {{ $b->customer?->name }}</div>
                        <div class="meta">Creada a las {{ $b->created_at->timezone('America/Santiago')->format('H:i') }} · <span class="late">{{ $b->created_at->diffForHumans(null, true) }} sin check-in</span> · {{ $b->code }}@if ($b->balanceDue() > 0) · saldo ${{ number_format($b->balanceDue(), 0, ',', '.') }}@endif</div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        @if ($b->balanceDue() > 0)
                            <a class="btn" href="{{ route('reservations.show', $b->code) }}">Cobrar y entrar</a>
                        @else
                            <a class="btn" href="{{ route('bookings.checkin.show', $b->code) }}">Hacer check-in</a>
                        @endif
                        <a class="btn secondary" href="{{ route('reservations.show', $b->code) }}">Abrir reserva</a>
                    </div>
                </div>
                @if (auth()->user()->isAdministrador())
                    <details>
                        <summary>Liberar sin check-in (solo administrador)</summary>
                        <form method="POST" action="{{ route('checkin.release', $b->code) }}">
                            @csrf
                            <textarea name="reason" rows="2" maxlength="255" placeholder="Motivo: por ejemplo, el cliente se arrepintió y se devolvió el pago" required></textarea>
                            <button class="btn secondary" type="submit">Liberar</button>
                        </form>
                    </details>
                @endif
            </div>
        @empty
            <div class="card"><div class="ok">✓ No hay ingresos pendientes de check-in. Todo está al día.</div></div>
            <a class="btn secondary" href="{{ route('rooms.board') }}">Volver al tablero</a>
        @endforelse

        @if ($overdue->isNotEmpty() && ! auth()->user()->isAdministrador())
            <p class="sub">Si el ingreso no se puede completar, cancela la reserva desde «Abrir reserva» o pídele a un administrador que la libere.</p>
        @endif

        @if ($soon->isNotEmpty())
            <h2>Por bloquear (aún dentro del margen)</h2>
            @foreach ($soon as $b)
                <div class="card warn">
                    <div class="row">
                        <div>
                            <div class="room">{{ $b->room?->name }} · {{ $b->customer?->name }}</div>
                            <div class="meta">Creada a las {{ $b->created_at->timezone('America/Santiago')->format('H:i') }} · {{ $b->code }}</div>
                        </div>
                        <a class="btn" href="{{ route('bookings.checkin.show', $b->code) }}">Hacer check-in</a>
                    </div>
                </div>
            @endforeach
        @endif
    </div>
</body>
</html>
