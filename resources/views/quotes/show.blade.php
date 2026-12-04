@php
    $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
    $tz = 'America/Santiago';
    $first = $quote->bookings->first();
    $starts = $first?->starts_at->copy()->timezone($tz)->locale('es');
    $ends = $first?->ends_at->copy()->timezone($tz);
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Cotización {{ $quote->code }} — HH Motel</title>
    <style>
        * { box-sizing:border-box; }
        body { margin:0; background:#111; color:#eee; font-family:-apple-system,"Segoe UI",sans-serif; }
        main { max-width:560px; margin:0 auto; padding:24px 18px 48px; }
        .brand { color:#ff7918; font-weight:800; letter-spacing:.08em; }
        h1 { font-size:22px; margin:6px 0 2px; }
        .muted { color:#999; font-size:13.5px; line-height:1.5; }
        .card { background:#1c1c1c; border:1px solid #333; border-radius:12px; padding:14px 16px; margin-top:14px; }
        .line { display:flex; justify-content:space-between; gap:12px; padding:10px 0; border-bottom:1px solid #2a2a2a; }
        .line:last-child { border-bottom:0; }
        .line b { display:block; }
        .num { white-space:nowrap; font-variant-numeric:tabular-nums; }
        .total { display:flex; justify-content:space-between; font-size:21px; font-weight:800; }
        .pay { display:block; text-align:center; background:#ff7918; color:#fff; text-decoration:none; font-weight:800; font-size:17px; padding:15px; border-radius:10px; margin-top:16px; }
        .ok { border-color:#2e6e45; color:#6fd39a; }
        .warn { border-color:#7a6a2d; color:#e8c76f; }
    </style>
</head>
<body>
<main>
    <div class="brand">HH MOTEL</div>
    <h1>Cotización {{ $quote->code }}</h1>
    <div class="muted">
        {{ $quote->customer->name }}
        @if ($starts)
            <br>{{ ucfirst($starts->translatedFormat('l j \d\e F')) }}, de {{ $starts->format('H:i') }} a {{ $ends->format('H:i') }}
        @endif
    </div>

    @if (session('warning'))<div class="card warn">{{ session('warning') }}</div>@endif
    @if ($state === 'pagada')
        <div class="card ok"><b>✓ Pago recibido. Tu reserva está confirmada.</b></div>
    @elseif ($state === 'anulada')
        <div class="card warn">Esta cotización fue anulada. Escríbenos si quieres una nueva.</div>
    @elseif ($state === 'vencida')
        <div class="card warn">Esta cotización venció y los Playrooms se liberaron. Escríbenos para una nueva.</div>
    @elseif ($returned === 'fallo')
        <div class="card warn">El pago no se completó. Puedes intentarlo de nuevo.</div>
    @elseif ($returned)
        <div class="card warn">Estamos confirmando tu pago. Actualiza esta página en un momento.</div>
    @endif

    @if ($quote->notes)<div class="card muted">{{ $quote->notes }}</div>@endif

    <div class="card">
        @foreach ($quote->bookings as $b)
            @php $extra = $b->extraGuests(); @endphp
            <div class="line">
                <div>
                    <b>Playroom {{ $b->room?->name }}</b>
                    <span class="muted">{{ $b->guests_count }} persona(s)
                        @if ($extra > 0 && $b->extra_guests_fee > 0)<br>Incluye {{ $extra }} adicional(es): {{ $money($b->extra_guests_fee) }}@endif
                        @if ($b->discount_amount > 0)<br>Descuento: −{{ $money($b->discount_amount) }}@endif
                    </span>
                </div>
                <div class="num">{{ $money($b->price_final + $b->addonsTotal()) }}</div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="total"><span>Total</span><span class="num">{{ $money($quote->total()) }}</span></div>
        @if ($state === 'pendiente' && $quote->due() < $quote->total())
            <div class="muted">Ya pagado: {{ $money($quote->total() - $quote->due()) }} · Por pagar: {{ $money($quote->due()) }}</div>
        @endif
    </div>

    @if ($canPay)
        <a class="pay" href="{{ route('quotes.pay', $quote->token) }}">Pagar {{ $money($quote->due()) }}</a>
        <p class="muted" style="text-align:center;">Los Playrooms quedan guardados hasta el {{ $quote->expires_at->copy()->timezone($tz)->format('d/m \a \l\a\s H:i') }}. El pago es por el total, con Mercado Pago.</p>
    @elseif ($state === 'pendiente')
        <div class="card warn">El pago en línea no está disponible en este momento. Escríbenos para pagar.</div>
    @endif
</main>
</body>
</html>
