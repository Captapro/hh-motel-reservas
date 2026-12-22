<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <title>Venta del {{ $day->format('d/m/Y') }} — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, "Segoe UI", sans-serif; margin: 0; }
        .page-inner { max-width: none; margin: 0; padding: 24px 24px 60px; }
        .topline { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; margin-bottom: 8px; }
        h1 { font-size: 19px; margin:0; }
        .sub { color:#999; font-size: 13px; margin: 4px 0 24px; }
        .sub a { color:#ff7918; text-decoration:none; }
        .nav-day { display:flex; align-items:center; gap:10px; }
        .nav-day a { color:#eee; text-decoration:none; background:#1c1c1c; border:1px solid #333; padding:8px 14px; border-radius:7px; font-size:13px; }
        .nav-day a:hover { border-color:#ff7918; }
        .nav-day .today { color:#999; font-size:12.5px; }

        .sec-label { font-size:12px; text-transform:uppercase; letter-spacing:.05em; color:#888; margin:30px 0 12px; padding-top:18px; border-top:1px solid #232323; }
        .sec-label:first-of-type { margin-top:0; padding-top:0; border-top:none; }
        .sec-note { font-size:12.5px; color:#e8c76f; margin:-6px 0 16px; }

        .cards { display:grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap:12px; margin-bottom:16px; }
        .card { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:14px 16px; }
        .card .label { font-size:11px; color:#999; text-transform:uppercase; letter-spacing:.04em; margin-bottom:6px; }
        .card .value { font-size:22px; font-family: ui-monospace, monospace; font-weight:600; }
        .card.revenue .value { color:#eee; }
        .card.collected .value, .card.cash-total .value { color:#6fd39a; }
        .card.pending .value { color:#e88a9a; }
        .card.count .value { color:#7fbcdc; }
        .card.advance .value { color:#e8c76f; }
        .card.late .value { color:#b088e8; }

        .cols { display:grid; grid-template-columns: 1fr 1fr; gap:16px; margin-bottom:20px; }
        @media (max-width: 640px) { .cols { grid-template-columns: minmax(0, 1fr); } }
        .panel { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:16px 18px; }
        .panel h3 { font-size:12px; text-transform:uppercase; letter-spacing:.04em; color:#999; margin:0 0 12px; }
        .row { display:flex; justify-content:space-between; padding:6px 0; font-size:14px; border-top:1px solid #262626; }
        .row:first-child { border-top:none; }
        .row.total { font-weight:700; color:#fff; border-top:1px solid #333; margin-top:4px; padding-top:10px; }

        table { width:100%; border-collapse: collapse; font-size:13.5px; }
        th { text-align:left; color:#888; font-weight:500; font-size:10.5px; text-transform:uppercase; padding:8px 10px; border-bottom:1px solid #333; }
        td { padding:9px 10px; border-bottom:1px solid #242424; }
        tr:last-child td { border-bottom:none; }
        tr.cancelada { opacity:.45; }
        .code { font-family: ui-monospace, monospace; color:#ff7918; text-decoration:none; }
        .pill { display:inline-block; font-size:10px; font-family: ui-monospace, monospace; padding:2px 7px; border-radius:20px; background:#2a2a2a; color:#ccc; }
        .pill.advance { background:#2a2410; color:#e8c76f; }
        .empty { color:#666; font-size:14px; padding: 30px 0; text-align:center; }
        .table-wrap { overflow-x:auto; background:#1c1c1c; border:1px solid #333; border-radius:10px; margin-bottom:16px; }
        th.n, td.n { text-align:right; font-variant-numeric: tabular-nums; white-space:nowrap; }
        td { white-space:nowrap; }
        tr.total td { font-weight:700; color:#fff; background:#202020; border-top:1px solid #444; }
        tr.zero td { color:#555; }
        .pill.ok { background:#16301f; color:#6fd39a; } .pill.warn { background:#2a2410; color:#e8c76f; } .pill.bad { background:#3a1c22; color:#e88a9a; }
        .miss { display:inline-block; font-size:10px; color:#e8c76f; background:#2a2410; border:1px solid #6b5a1e; border-radius:20px; padding:1px 7px; }
        details.adv { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:12px 16px; margin-bottom:16px; }
        details.adv summary { cursor:pointer; color:#e8c76f; font-size:13px; }
        /* Cuadrícula tipo Excel */
        table { border-collapse: collapse; }
        th { background:#2a2a2a; color:#d6d6d6; font-size:11px; border:1px solid #4a4a4a; padding:9px 10px; }
        td { border:1px solid #3a3a3a; background:#1c1c1c; }
        tr:last-child td { border-bottom:1px solid #3a3a3a; }
        tr.zero td { color:#7d7d7d; }
        tr.blank td { height:36px; }
        tr.total td { background:#2e2e2e !important; border-top:2px solid #555; color:#fff; }
        tr.today td { background:#33201a !important; }
        tr.cur-month td { background:#33201a !important; }
        details.planilla { margin-top:26px; border:1px solid #2e2e2e; border-radius:10px; padding:0 16px; }
        details.planilla > summary { cursor:pointer; padding:14px 0; font-weight:700; font-size:14px; color:#ddd; list-style:revert; }
        details.planilla > summary span { font-weight:400; color:#888; font-size:12.5px; }
        details.planilla[open] { padding-bottom:16px; }
        .filtros { display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end; margin:0 0 12px; }
        .filtros label { display:flex; flex-direction:column; gap:4px; font-size:11px; color:#888; text-transform:uppercase; margin:0; }
        .filtros select, .filtros input { height:36px; margin:0; min-width:150px; width:auto; padding:0 10px; font-size:13px; border-radius:8px; background:#1c1c1c; border:1px solid #333; color:#eee; }
        .filtros input { min-width:220px; }
        .filtros button { height:36px; margin:0; padding:0 14px; border-radius:8px; border:1px solid #ff7918; background:transparent; color:#ff7918; font-size:13px; cursor:pointer; }
        .filtros [hidden], tr[hidden] { display:none !important; }
        .filtros .cuenta { font-size:13px; color:#888; height:36px; display:flex; align-items:center; }
    </style>
</head>
<body>
    @include('partials.navbar')
    <div class="page-inner">
    {{-- El anfitrión ve solo el registro del día: ni historial, ni cuadros de totales, ni planilla. --}}
    @php $host = (bool) auth()->user()?->isRecepcion(); @endphp
    @unless ($host)
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px;">
        <a href="{{ route('sales.daily') }}" style="padding:7px 14px;border-radius:7px;background:#ff7918;color:#111;font-weight:600;font-size:13px;text-decoration:none;">Venta de hoy</a>
        <a href="{{ route('sales.monthly') }}" style="padding:7px 14px;border-radius:7px;background:#1c1c1c;border:1px solid #333;color:#eee;font-size:13px;text-decoration:none;">Historial de ventas</a>
    </div>
    @endunless
    @php
        $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
        $groupOf = fn ($name) => match (true) {
            in_array($name, ['Débito', 'Crédito', 'Mercado Pago'], true) => 'Tarjeta',
            $name === 'Efectivo' => 'Efectivo',
            $name === 'Transferencia' => 'Transferencia',
            default => 'Otro',
        };
        $live = $sold;
        $lodging = $live->sum('price_final');
        $coreSum = $live->sum(fn ($b) => $b->paidCoreExtrasAmount());
        $extrasSum = $live->sum(fn ($b) => $b->paidAddonsAmount()) - $coreSum + $counterTotal;
    @endphp

    <div class="topline">
        <div>
            <h1>Venta del día — {{ ucfirst($day->locale('es')->isoFormat('dddd D [de] MMMM')) }}</h1>
            @unless ($host)
            <p class="sub" style="margin-bottom:0;">Estadías que empiezan este día, solo las pagadas completas cuentan como venta · <a href="{{ route('sales.monthly', $day->format('Y-m')) }}">ver el mes completo →</a> · <a href="{{ route('cash.show', $day->toDateString()) }}">ver la caja de este día →</a>@if (auth()->user()?->isAdministrador()) · <a href="{{ route('admin.past_sales.create') }}">+ cargar venta de planilla</a>@endif</p>
            @endunless
        </div>
        <div class="nav-day">
            <a href="{{ route('sales.daily', $day->copy()->subDay()->toDateString()) }}">← Día anterior</a>
            @unless ($day->isToday())
                <a href="{{ route('sales.daily') }}" class="today">Ir a hoy</a>
            @endunless
            <a href="{{ route('sales.daily', $day->copy()->addDay()->toDateString()) }}">Día siguiente →</a>
        </div>
    </div>

    @unless ($host)
    <div class="cards" style="margin-top:14px;">
        <div class="card count" tabindex="0" data-tip="Estadías del día con su pago completo. No cuenta canceladas, vencidas ni las que aún tienen saldo por pagar."><div class="label">Playrooms vendidos</div><div class="value">{{ $live->count() }}</div></div>
        <div class="card revenue" tabindex="0" data-tip="Suma, de las estadías vendidas del día, del precio final (ya con descuentos) más los extras pagados, y las ventas sueltas del día (productos sin reserva)."><div class="label">Venta total</div><div class="value">{{ $money($revenue) }}</div></div>
        <div class="card collected" tabindex="0" data-tip="Pagos aprobados recibidos por las estadías de este día, aunque se hayan cobrado antes por adelantado, más las ventas sueltas del día. Incluye también las que aún tienen saldo."><div class="label">Cobrado de esas ventas</div><div class="value">{{ $money($collected) }}</div></div>
        <div class="card pending" tabindex="0" data-tip="Lo que falta por pagar de las estadías activas del día: precio + extras − lo ya cobrado (nunca menos de 0)."><div class="label">Pendiente</div><div class="value">{{ $money($pending) }}</div></div>
    </div>

    @endunless

    <div class="sec-label">Registro del día</div>
    @if ($bookings->isNotEmpty() || $counterSales->isNotEmpty())
    <div class="filtros" id="filtros" role="search">
        <label>Estado<select data-col="14"><option value="">Todos</option></select></label>
        <label>Categoría<select data-col="3"><option value="">Todas</option></select></label>
        <label>Habitación<select data-col="2"><option value="">Todas</option></select></label>
        <label>Medio de pago<select data-col="12"><option value="">Todos</option></select></label>
        <label>Origen<select data-col="15"><option value="">Todos</option></select></label>
        <label>Buscar<input type="search" id="f-texto" placeholder="Cliente, reserva o voucher"></label>
        <button type="button" id="f-limpiar" hidden>Quitar filtros</button>
        <span class="cuenta" id="f-cuenta" aria-live="polite"></span>
    </div>
    @endif
    <div class="table-wrap">
        <table id="registro">
            <thead>
                <tr>
                    <th>Hora</th><th>Reserva</th><th>Hab.</th><th>Categoría</th><th>Cliente</th><th>Tarifa</th>
                    <th class="n">Alojamiento</th><th class="n">Extras</th><th class="n">Extras core</th><th class="n">Total</th><th class="n">Pagado</th><th class="n">Saldo</th>
                    <th>Pago</th><th>Voucher / boleta</th><th>Estado</th><th>Origen</th>
                </tr>
            </thead>
            <tbody>
                {{-- Estadías y ventas sueltas juntas, con lo último arriba. --}}
                @php
                    $entries = $bookings->map(fn ($b) => ['at' => $b->starts_at->getTimestamp(), 'booking' => $b, 'sale' => null])
                        ->toBase()->concat($counterSales->map(fn ($s) => ['at' => $s->paid_at->getTimestamp(), 'booking' => null, 'sale' => $s])->toBase())
                        ->sortByDesc('at');
                @endphp
                @foreach ($entries as $entry)
                    @if ($booking = $entry['booking'])
                    @php
                        $cancelled = $booking->booking_status === 'CANCELADA';
                        $core = (int) $booking->addons->filter(fn ($a) => $a->isCoreExtra())->sum('amount');
                        $extras = (int) $booking->addons->sum('amount') - $core;
                        $docs = $booking->payments->where('status', 'aprobado')->map(fn ($p) => trim(($p->voucher_number ? 'V '.$p->voucher_number : '').' '.($p->receipt_number ? 'B '.$p->receipt_number : '')))->filter()->implode(' · ');
                        $methods = $booking->payments->where('status', 'aprobado')->map(fn ($p) => $groupOf($p->paymentMethod?->name))->unique()->implode(' + ');
                        $paid = $booking->paidAmount();
                        $balance = $booking->balanceDue();
                    @endphp
                    <tr class="{{ $cancelled ? 'cancelada' : '' }}" data-sale="{{ $booking->code }}" data-fila title="Ver el detalle completo">
                        <td>{{ $booking->starts_at->timezone('America/Santiago')->format('H:i') }}</td>
                        <td><a class="code" href="{{ route('reservations.show', $booking->code) }}">{{ $booking->code }}</a></td>
                        <td>{{ $booking->room->name }}</td>
                        <td>{{ $booking->room->category->name }}</td>
                        <td>{{ $booking->customer->name }}</td>
                        <td>{{ $booking->rate_rule_name_snapshot ?? '—' }}</td>
                        <td class="n">{{ $money($booking->price_final) }}</td>
                        <td class="n">{{ $money($extras) }}</td>
                        <td class="n">{{ $money($core) }}</td>
                        <td class="n"><b>{{ $money($booking->price_final + $extras + $core) }}</b></td>
                        <td class="n">{{ $money($paid) }}</td>
                        <td class="n">{{ $balance > 0 && ! $cancelled ? $money($balance) : '—' }}</td>
                        <td>{{ $methods ?: '—' }}</td>
                        <td>{!! $docs ?: ($paid > 0 ? '<span class="miss">falta</span>' : '—') !!}</td>
                        <td><span class="pill {{ $cancelled ? 'bad' : ($balance <= 0 ? 'ok' : 'warn') }}">{{ $booking->booking_status }}</span></td>
                        <td>{{ $booking->originLabel() }}</td>
                    </tr>
                    @else
                    @php $sale = $entry['sale']; @endphp
                    <tr data-fila>
                        <td>{{ $sale->paid_at->timezone('America/Santiago')->format('H:i') }}</td>
                        <td><a class="code" href="{{ route('cash.counter.index', ['dia' => $day->toDateString()]) }}#{{ $sale->code }}">{{ $sale->code }}</a></td>
                        <td>—</td>
                        <td>Venta suelta</td>
                        <td>{{ $sale->buyer_name ?: '—' }}</td>
                        <td title="{{ $sale->itemsLabel() }}">{{ \Illuminate\Support\Str::limit($sale->itemsLabel(), 40) }}</td>
                        <td class="n">{{ $money(0) }}</td>
                        <td class="n">{{ $money($sale->amount) }}</td>
                        <td class="n">{{ $money(0) }}</td>
                        <td class="n"><b>{{ $money($sale->amount) }}</b></td>
                        <td class="n">{{ $money($sale->amount) }}</td>
                        <td class="n">—</td>
                        <td>{{ $groupOf($sale->paymentMethod?->name) }}</td>
                        <td>{!! e(trim(($sale->voucher_number ? 'V '.$sale->voucher_number : '').' '.($sale->receipt_number ? 'B '.$sale->receipt_number : ''))) ?: '<span class="miss">falta</span>' !!}</td>
                        <td><span class="pill ok">VENTA SUELTA</span></td>
                        <td>Mostrador</td>
                    </tr>
                    @endif
                @endforeach
                @if ($bookings->isEmpty() && $counterSales->isEmpty())
                    <tr class="zero"><td colspan="15" style="text-align:center;padding:12px;">Sin reservas asignadas a este día</td></tr>
                @endif
                {{-- Filas en blanco para que se vea como hoja de cálculo --}}
                @for ($i = max(0, 10 - max($bookings->count(), 1)); $i > 0; $i--)
                    <tr class="blank">@for ($c = 0; $c < 16; $c++)<td>&nbsp;</td>@endfor</tr>
                @endfor
                <tr class="total" id="total-filtro" hidden>
                    <td colspan="6"></td>
                    <td class="n"></td><td class="n"></td><td class="n"></td><td class="n"></td><td class="n"></td><td class="n"></td><td colspan="4"></td>
                </tr>
                <tr class="total" id="total-dia">
                    <td colspan="6">Total del día ({{ $live->count() }} {{ $live->count() === 1 ? 'Playroom' : 'Playrooms' }}@if ($counterSales->isNotEmpty()) + {{ $counterSales->count() }} {{ $counterSales->count() === 1 ? 'venta suelta' : 'ventas sueltas' }}@endif)</td>
                    <td class="n">{{ $money($lodging) }}</td><td class="n">{{ $money($extrasSum) }}</td><td class="n">{{ $money($coreSum) }}</td><td class="n">{{ $money($revenue) }}</td>
                    <td class="n">{{ $money($collected) }}</td><td class="n">{{ $money($pending) }}</td><td colspan="4"></td>
                </tr>
            </tbody>
        </table>
    </div>
    @if ($cancelledCount > 0)
        <p class="sub">{{ $cancelledCount }} {{ Str::plural('reserva', $cancelledCount) }} cancelada{{ $cancelledCount > 1 ? 's' : '' }} ese día — no se cuenta en los totales, aparece atenuada en la tabla.</p>
    @endif
    @if (! $host && $planilla->isNotEmpty())
        @php
            $pLabels = ['alojamiento' => 'Alojamiento', 'hora_extra' => 'Hora extra', 'persona_adicional' => 'Persona adicional', 'servicios' => 'Otro extra core', 'extras' => 'Extra', 'fraccionado' => 'Pago fraccionado'];
            $pStays = $planilla->where('sale_type', 'ALOJAMIENTO');
            $showNames = (bool) auth()->user()?->isSoporte();
        @endphp
        {{-- La planilla va cerrada: lo principal es lo del sistema. --}}
        <details class="planilla">
        <summary>Planilla de recepción · {{ $money($planilla->sum(fn ($s) => $s->total())) }} <span>ventas anotadas a mano antes del sistema (toca para ver)</span></summary>
        <p class="sub">{{ $planilla->count() }} líneas · {{ $pStays->count() }} estadías · <b>{{ $money($planilla->sum(fn ($s) => $s->total())) }}</b> en total. No se suman a las cifras de arriba. Toca una fila para ver su detalle.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Hora</th><th>N°</th><th>Tipo</th><th>Detalle</th><th>Hab.</th><th>Categoría</th>@if ($showNames)<th>Titular</th>@endif
                        <th>Horas</th><th>Salida</th><th class="n">Monto</th><th>Pago</th><th>Voucher / boleta</th><th>Turno</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($planilla as $p)
                        @php $holder = $p->guests->firstWhere('is_holder', true); @endphp
                        <tr data-sale-url="{{ route('sales.historical', $p) }}" title="Ver el detalle completo">
                            <td>{{ $p->starts_time ?: '—' }}</td>
                            <td>{{ $p->source_row }}</td>
                            <td>{{ $pLabels[$p->concept()] ?? $p->sale_type }}</td>
                            <td>{{ $p->detail ?: '—' }}@if ($p->discount_note)<br><span style="color:#999;font-size:12px;">{{ $p->discount_note }}</span>@endif</td>
                            <td>{{ $p->room_label ?: '—' }}</td>
                            <td>{{ $p->category ?: '—' }}</td>
                            @if ($showNames)<td>{{ $holder?->name ?: '—' }}</td>@endif
                            <td>{{ $p->hours_paid ? $p->hours_paid.' h' : '—' }}</td>
                            <td>{{ $p->ends_time ?: '—' }}</td>
                            <td class="n"><b>{{ $money($p->total()) }}</b></td>
                            <td>{{ $p->payment_method ? ucfirst($p->payment_method) : '—' }}</td>
                            <td>{{ $p->receipt_number ? 'B '.$p->receipt_number : ($p->voucher_number ? 'V '.$p->voucher_number : '—') }}</td>
                            <td>{{ $p->shift ? ucfirst(mb_strtolower($p->shift)) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        </details>
    @endif
    </div>
    <script>
        // Filtros del registro: solo muestran u ocultan filas, las cifras de arriba no cambian.
        (() => {
            const bar = document.getElementById('filtros');
            if (!bar) return;
            const rows = [...document.querySelectorAll('#registro tr[data-fila]')];
            const blanks = [...document.querySelectorAll('#registro tr.blank')];
            const selects = [...bar.querySelectorAll('select')];
            const text = document.getElementById('f-texto');
            const clear = document.getElementById('f-limpiar');
            const filtered = document.getElementById('total-filtro');
            const day = document.getElementById('total-dia');
            const cell = (row, col) => row.cells[col].textContent.trim().replace(/\s+/g, ' ');
            // Un cobro mixto ("Tarjeta + Efectivo") aparece al filtrar por cualquiera de los dos.
            const values = (row, col) => col === 12 ? cell(row, col).split(' + ') : [cell(row, col)];
            const plain = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            for (const select of selects) {
                const col = Number(select.dataset.col);
                const found = new Set(rows.flatMap((row) => values(row, col)));
                for (const value of [...found].sort((a, b) => a.localeCompare(b, 'es', { numeric: true }))) {
                    if (col === 2 && value === '—') continue;
                    select.add(new Option(value === '—' ? 'Sin pago' : value, value));
                }
            }
            const apply = () => {
                const q = plain(text.value.trim());
                const active = q !== '' || selects.some((s) => s.value !== '');
                const shown = rows.filter((row) => {
                    const ok = selects.every((s) => s.value === '' || values(row, Number(s.dataset.col)).includes(s.value))
                        && (q === '' || [1, 2, 4, 13].some((col) => plain(cell(row, col)).includes(q)));
                    row.hidden = !ok;
                    return ok;
                });
                blanks.forEach((row) => row.hidden = active);
                clear.hidden = !active;
                day.hidden = active;
                filtered.hidden = !active;
                document.getElementById('f-cuenta').textContent = active ? shown.length + ' de ' + rows.length : '';
                // La suma de lo filtrado deja fuera las canceladas.
                const counted = shown.filter((row) => !row.classList.contains('cancelada'));
                filtered.cells[0].textContent = shown.length ? 'Suma de lo filtrado (' + shown.length + ', incluye lo no pagado)' : 'Nada coincide con estos filtros';
                for (let i = 0; i < 6; i++) {
                    const sum = counted.reduce((total, row) => total + (Number(row.cells[6 + i].textContent.replace(/\D/g, '')) || 0), 0);
                    filtered.cells[1 + i].textContent = '$' + sum.toLocaleString('es-CL');
                }
            };
            bar.addEventListener('input', apply);
            clear.addEventListener('click', () => {
                selects.forEach((s) => s.value = '');
                text.value = '';
                apply();
            });
            apply();
        })();
    </script>
    @include('sales._drawer')
</body>
</html>
