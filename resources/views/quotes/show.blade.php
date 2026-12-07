@php
    $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
    $tz = 'America/Santiago';
    $first = $quote->bookings->first();
    $starts = $quote->startsAt()?->copy()->timezone($tz)->locale('es');
    $minutes = $first ? (int) $first->starts_at->diffInMinutes($first->ends_at) : (int) $quote->event_minutes;
    $ends = $first ? $first->ends_at->copy()->timezone($tz) : $starts?->copy()->addMinutes($minutes);
    $lines = $quote->lines();
    $hours = $minutes % 60 === 0 ? intdiv($minutes, 60).' h' : intdiv($minutes, 60).' h '.($minutes % 60).' min';
    $guests = (int) $quote->bookings->sum('guests_count');
    $steps = array_filter(array_map('trim', explode("\n", (string) $quote->instructions)));
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="light">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Cotización {{ $quote->code }} — HH Motel</title>
    <style>
        :root { --navy:#14161c; --ink:#1c1f26; --soft:#6a707c; --line:#e4e6ea; --accent:#ff7918; }
        * { box-sizing:border-box; }
        body { margin:0; background:#eef0f3; color:var(--ink); font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; line-height:1.45; font-size:14.5px; }
        .sheet { max-width:720px; margin:24px auto; background:#fff; box-shadow:0 6px 30px rgba(20,22,28,.08); }
        header { background:var(--navy); color:#fff; display:flex; justify-content:space-between; align-items:center; gap:16px; padding:22px 28px; border-bottom:3px solid var(--accent); }
        header img { width:170px; height:auto; }
        header .doc { text-align:right; }
        header .doc b { display:block; font-size:13px; letter-spacing:.18em; text-transform:uppercase; }
        header .doc span { font-size:13px; color:#c3c7cf; }
        .block { padding:18px 28px; border-bottom:1px solid var(--line); }
        h2 { font-size:11px; font-weight:700; letter-spacing:.14em; text-transform:uppercase; color:var(--soft); margin:0 0 8px; }
        .two { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:20px; }
        .two p { margin:0; overflow-wrap:anywhere; }
        .two p.main { font-size:17px; font-weight:700; }
        .muted { color:var(--soft); font-size:13px; }
        .item { display:grid; grid-template-columns:132px minmax(0,1fr) auto; gap:16px; padding:14px 0; border-top:1px solid var(--line); align-items:start; }
        .item:first-of-type { border-top:0; padding-top:4px; }
        .item .photo { display:block; aspect-ratio:4/3; background:#e8e9ec; border-radius:4px; overflow:hidden; }
        .item img { width:100%; height:100%; object-fit:cover; display:block; }
        .item b { font-size:15.5px; }
        .item .amount { text-align:right; font-weight:700; white-space:nowrap; font-variant-numeric:tabular-nums; }
        .item.nophoto { grid-template-columns:minmax(0,1fr) auto; }
        .total { display:flex; justify-content:space-between; align-items:baseline; font-size:22px; font-weight:800; font-variant-numeric:tabular-nums; border-top:2px solid var(--navy); padding-top:12px; margin-top:4px; }
        .pay { display:block; text-align:center; background:var(--accent); color:#1f1408; text-decoration:none; font-weight:800; font-size:16px; padding:14px; border-radius:6px; margin-top:14px; }
        .flag { padding:12px 28px; font-weight:600; }
        .ok { background:#eaf6ee; color:#1e6b3c; }
        .warn { background:#fff6e5; color:#7a5310; }
        ul.steps { margin:0; padding-left:18px; font-size:13.5px; color:#3a3f49; }
        ul.steps li { margin-bottom:4px; }
        footer { padding:16px 28px 22px; text-align:center; font-size:12.5px; color:var(--soft); }
        footer a { color:var(--ink); }
        @media (max-width:560px) {
            .sheet { margin:0; }
            header, .block, .flag, footer { padding-left:16px; padding-right:16px; }
            header img { width:130px; }
            .two { grid-template-columns:1fr; gap:12px; }
            .item { grid-template-columns:92px minmax(0,1fr); }
            .item .amount { grid-column:2; text-align:left; }
            .item.nophoto { grid-template-columns:minmax(0,1fr) auto; }
            .item.nophoto .amount { grid-column:auto; text-align:right; }
        }
        @media print { body { background:#fff; } .sheet { margin:0; box-shadow:none; } .pay { display:none; } * { -webkit-print-color-adjust:exact; print-color-adjust:exact; } }
    </style>
</head>
<body>
<div class="sheet">
    <header>
        <img src="{{ asset('images/hh-logo-wide.png') }}" alt="HH Motel Santiago Playrooms" width="720" height="280">
        <div class="doc"><b>Cotización</b><span>{{ $quote->code }} · {{ $quote->created_at->copy()->timezone($tz)->format('d/m/Y') }}</span></div>
    </header>

    @if (session('warning'))<div class="flag warn">{{ session('warning') }}</div>@endif
    @if ($state === 'pagada')
        <div class="flag ok">✓ Pago recibido. Tu reserva está confirmada.</div>
    @elseif ($state === 'anulada')
        <div class="flag warn">Esta cotización fue anulada. Escríbenos si quieres una nueva.</div>
    @elseif ($state === 'vencida')
        <div class="flag warn">Esta cotización venció. Escríbenos para una nueva.</div>
    @elseif ($returned === 'fallo')
        <div class="flag warn">El pago no se completó. Puedes intentarlo de nuevo.</div>
    @elseif ($returned)
        <div class="flag warn">Estamos confirmando tu pago. Actualiza esta página en un momento.</div>
    @endif

    <section class="block two">
        <div>
            <h2>Preparada para</h2>
            <p class="main">{{ $quote->customer->name }}</p>
            @if ($quote->customer->email)<p class="muted">{{ $quote->customer->email }}</p>@endif
            <p class="muted">{{ $quote->customer->phone_e164 }}</p>
        </div>
        <div>
            <h2>Tu visita</h2>
            @if ($starts)
                <p class="main">{{ ucfirst($starts->translatedFormat('l j \d\e F')) }}</p>
                <p class="muted">{{ $starts->format('H:i') }} a {{ $ends->format('H:i') }}{{ $ends->toDateString() !== $starts->toDateString() ? ' del día siguiente' : '' }} · {{ $hours }}</p>
            @endif
            @if ($quote->bookings->isNotEmpty())<p class="muted">{{ $quote->bookings->count() }} Playroom(s) · {{ $guests }} personas</p>@endif
        </div>
    </section>

    @if ($quote->notes)<section class="block"><div style="white-space:pre-line;">{{ $quote->notes }}</div></section>@endif

    <section class="block">
        <h2>Detalle</h2>
        @foreach ($quote->bookings as $b)
            @php
                $room = $b->room;
                $category = $room?->category;
                $photo = collect($room?->photos ?? [])->filter()->first();
                $extra = $b->extraGuests();
                $features = collect($category?->features ?? [])
                    ->merge($room?->furniture->where('pivot.condition', 'operativo')->pluck('name') ?? [])->unique()->values();
                $addons = (int) $b->addonsTotal();
                // Las líneas libres se cobran en la primera reserva, pero se muestran aparte.
                $ownAddons = $loop->first ? $addons - $quote->linesTotal() : $addons;
            @endphp
            <div class="item {{ $photo ? '' : 'nophoto' }}">
                @if ($photo)
                    <a class="photo" href="{{ \App\Support\Img::url($photo, 1280) }}" target="_blank" rel="noopener"><img src="{{ \App\Support\Img::url($photo, 480) }}" alt="Foto referencial {{ $room->name }}"></a>
                @endif
                <div>
                    <b>Playroom {{ $room?->name }}</b>
                    <div class="muted">{{ $b->guests_count }} persona(s) · capacidad hasta {{ $category?->max_capacity }}</div>
                    @if ($features->isNotEmpty())<div class="muted">{{ $features->implode(' · ') }}</div>@endif
                    @if ($extra > 0 && $b->extra_guests_fee > 0)<div class="muted">Incluye {{ $extra }} adicional(es): {{ $money($b->extra_guests_fee) }}</div>@endif
                    @if ($b->discount_amount > 0)<div class="muted">Descuento: −{{ $money($b->discount_amount) }}</div>@endif
                    @if ($ownAddons > 0)<div class="muted">Consumos y extras: {{ $money($ownAddons) }}</div>@endif
                </div>
                <div class="amount">{{ $money($b->price_final + $ownAddons) }}</div>
            </div>
        @endforeach
        @foreach ($lines as $line)
            <div class="item nophoto">
                <div><b>{{ $line['description'] }}</b>@if ($line['quantity'] > 1)<div class="muted">{{ $line['quantity'] }} × {{ $money($line['unit_price']) }}</div>@endif</div>
                <div class="amount">{{ $money($line['amount']) }}</div>
            </div>
        @endforeach
        <div class="total"><span>Total</span><span>{{ $money($quote->total()) }}</span></div>
        <div class="muted">Valores en pesos chilenos.@if ($quote->bookings->isNotEmpty()) Fotos referenciales.@endif</div>
        @if ($state === 'pendiente' && $quote->due() < $quote->total())
            <div class="muted">Ya pagado: {{ $money($quote->total() - $quote->due()) }} · Por pagar: {{ $money($quote->due()) }}</div>
        @endif
        @if ($canPay)
            <a class="pay" href="{{ route('quotes.pay', $quote->token) }}">Pagar {{ $money($quote->due()) }}</a>
            <p class="muted" style="text-align:center; margin:8px 0 0;">{{ $quote->bookings->isNotEmpty() ? 'Válida y con los Playrooms guardados hasta el' : 'Válida hasta el' }} {{ $quote->expires_at->copy()->timezone($tz)->format('d/m \a \l\a\s H:i') }}. Pago por el total con Mercado Pago.</p>
        @elseif ($state === 'pendiente')
            <p class="flag warn">El pago en línea no está disponible en este momento. Escríbenos para pagar.</p>
        @endif
    </section>

    @if ($state === 'pagada' && $quote->bookings->isNotEmpty())
        <section class="block">
            <h2>Tus pases</h2>
            <p class="muted" style="margin-top:0;">Muestren estos pases en recepción.</p>
            <a class="pay" href="{{ route('bookings.pass.preview', $quote->bookings->first()->pass_token) }}" target="_blank" rel="noopener">{{ $quote->bookings->count() === 1 ? 'Ver el pase en PDF' : 'Ver los '.$quote->bookings->count().' pases en PDF' }}</a>
        </section>
    @endif

    @if ($steps)
        <section class="block">
            <h2>Indicaciones</h2>
            <ul class="steps">@foreach ($steps as $step)<li>{{ $step }}</li>@endforeach</ul>
        </section>
    @endif

    <footer>
        HH Motel Santiago · Playrooms ·
        <a href="https://www.google.com/maps/search/?api=1&query=Almirante+Barroso+334+Santiago" target="_blank" rel="noopener">Almirante Barroso 334, Metro Santa Ana</a><br>
        <a href="https://wa.me/56977683108" target="_blank" rel="noopener">WhatsApp +56 9 7768 3108</a> · <a href="https://hhmotel.cl" target="_blank" rel="noopener">hhmotel.cl</a>
    </footer>
</div>
</body>
</html>
