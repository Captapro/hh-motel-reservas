@extends('admin.layout')
@section('title', 'Detalle de ventas del día')
@section('content')
    @php
        $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
        // Cada botón cambia un filtro y conserva el otro (y la fecha).
        $link = fn (array $change = []) => route('cash.detail', array_filter(array_merge(
            ['date' => $day->format('Y-m-d'), 'tipo' => $type === 'todo' ? null : $type, 'medio' => $method ?: null], $change)));
    @endphp
    <style>
        /* A todo el ancho del monitor. */
        .wrap { max-width: none; }
        .dd-kpis { display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:12px; margin-bottom:14px; }
        .dd-kpi .k { color:#888; font-size:11px; text-transform:uppercase; letter-spacing:.04em; }
        .dd-kpi .v { font-size:22px; font-weight:800; margin-top:4px; }
        .dd-nav { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
        .dd-note { background:rgba(255,121,24,.10); border:1px solid rgba(255,121,24,.4); border-radius:10px; padding:11px 14px; margin-bottom:14px; font-size:13.5px; line-height:1.5; }
        td.num, th.num { text-align:right; white-space:nowrap; }
        .dd-muted { color:#888; }
        .dd-tag { display:inline-block; background:#2f2f2f; color:#ddd; font-size:11.5px; font-weight:700; padding:2px 8px; border-radius:999px; white-space:nowrap; }
        .dd-tag.pre { background:#ff7918; color:#fff; }
        tr.dd-first > td { border-top:2px solid #333; }
        .dd-filters { display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:10px; }
        .dd-filters .lbl { color:#888; font-size:11px; text-transform:uppercase; letter-spacing:.04em; min-width:96px; }
        .dd-chip { display:inline-block; border:1px solid #444; border-radius:999px; padding:7px 14px; font-size:13px; font-weight:700; color:inherit; text-decoration:none; }
        .dd-chip.on { background:#ff7918; border-color:#ff7918; color:#fff; }
    </style>

    <div class="page-head">
        <div>
            <h1>Detalle de ventas · {{ ucfirst($day->locale('es')->isoFormat('dddd D [de] MMMM YYYY')) }}</h1>
            <p class="sub">Sacado del sistema, por día de la estadía (check-in): lo mismo que va en la hoja «Detalle de Ventas» de la planilla.</p>
        </div>
        <div class="dd-nav">
            <a class="btn secondary" href="{{ $link(['date' => $prev]) }}">← Día anterior</a>
            @unless ($isToday)<a class="btn secondary" href="{{ $link(['date' => $next]) }}">Día siguiente →</a>@endunless
            <a class="btn" href="{{ $link(['export' => 'csv']) }}">⬇ Descargar (CSV)</a>
            <a class="btn secondary" href="{{ route('cash.show', ['date' => $day->format('Y-m-d')]) }}">Ver caja del día</a>
        </div>
    </div>

    <div class="dd-note">
        <strong>Cómo usarlo:</strong> descarga el CSV y pégalo en la planilla (abre en Excel o Google Sheets), o copia las filas desde esta tabla.
        Cada fila es un cobro. Las reservas online aparecen el día de la estadía, aunque se hayan pagado antes
        (etiqueta <span class="dd-tag pre">pagado otro día</span>). Los montos con tarjeta coinciden con la máquina de Mercado Pago:
        el sistema está conectado con ella y se cruza en Admin → Mercado Pago.
    </div>

    <div class="dd-filters">
        <span class="lbl">Ver</span>
        @foreach ($types as $key => $label)
            <a class="dd-chip {{ $type === $key ? 'on' : '' }}" href="{{ $link(['tipo' => $key === 'todo' ? null : $key]) }}">{{ $label }}</a>
        @endforeach
    </div>
    <div class="dd-filters">
        <span class="lbl">Medio de pago</span>
        <a class="dd-chip {{ $method === '' ? 'on' : '' }}" href="{{ $link(['medio' => null]) }}">Todos</a>
        @foreach ($byMethod as $code => $g)
            <a class="dd-chip {{ $method === $code ? 'on' : '' }}" href="{{ $link(['medio' => $code]) }}">{{ $g['label'] }} · {{ $g['count'] }} · {{ $money($g['total']) }}</a>
        @endforeach
        @if ($method !== '' && ! $byMethod->has($method))
            <span class="dd-chip on">{{ $methodLabel }} · 0</span>
        @endif
    </div>

    <div class="dd-kpis">
        @if ($type === 'productos')
            <div class="card dd-kpi"><div class="k">Unidades vendidas</div><div class="v">{{ $lines->sum('quantity') }}</div></div>
            <div class="card dd-kpi"><div class="k">Vendido en productos</div><div class="v">{{ $money($lines->sum('amount')) }}</div></div>
        @else
            <div class="card dd-kpi"><div class="k">Estadías del día</div><div class="v">{{ $stays }}@if ($counterCount)<small style="font-size:13px;font-weight:600;"> + {{ $counterCount }} {{ $counterCount === 1 ? 'venta suelta' : 'ventas sueltas' }}</small>@endif</div></div>
            <div class="card dd-kpi"><div class="k">Vendido (alojamiento + extras)</div><div class="v">{{ $money($staysTotal) }}</div></div>
            <div class="card dd-kpi"><div class="k">Cobrado{{ $methodLabel ? ' en '.$methodLabel : ' por estas ventas' }}</div><div class="v">{{ $money($collectedTotal) }}</div></div>
        @endif
    </div>

    @if ($byMethod->isNotEmpty())
    <div class="card" style="overflow-x:auto">
        <h2>Detalle por medio de pago</h2>
        @if ($type === 'productos')<p class="sub">Si una estadía se pagó con dos medios, su producto cuenta en ambos.</p>@endif
        <table>
            <thead><tr><th>Medio de pago</th><th class="num">{{ $type === 'productos' ? 'Ventas' : 'Cobros' }}</th><th class="num">Monto</th></tr></thead>
            <tbody>
            @foreach ($byMethod as $code => $g)
                @continue($method !== '' && $method !== $code)
                <tr><td><a href="{{ $link(['medio' => $code]) }}">{{ $g['label'] }}</a></td><td class="num">{{ $g['count'] }}</td><td class="num">{{ $money($g['total']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif

    @if ($type === 'productos')
    <div class="card" style="overflow-x:auto">
        <h2>Resumen por producto</h2>
        <table>
            <thead><tr><th>Producto</th><th class="num">Unidades</th><th class="num">Monto</th></tr></thead>
            <tbody>
            @forelse ($products as $p)
                <tr><td>{{ $p['name'] }}</td><td class="num">{{ $p['units'] }}</td><td class="num">{{ $money($p['total']) }}</td></tr>
            @empty
                <tr><td colspan="3" class="dd-muted">No hay productos vendidos con este filtro.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($lines->isNotEmpty())
    <div class="card" style="overflow-x:auto">
        <h2>Cada venta</h2>
        <p class="sub">En una estadía se muestra el medio con que se pagó la estadía; si fueron dos, aparecen ambos.</p>
        <table>
            <thead><tr><th>Hora</th><th>Venta</th><th>Playroom</th><th>Producto</th><th class="num">Cant.</th><th class="num">Monto</th><th>Medio de pago</th></tr></thead>
            <tbody>
            @foreach ($lines as $l)
                <tr>
                    <td>{{ $l['start']->format('H:i') }}</td>
                    <td>{{ $l['code'] }}</td>
                    <td>{{ $l['room'] }}</td>
                    <td>{{ $l['name'] }}@if ($l['contents'])<div class="dd-muted" style="font-size:12px;">{{ $l['contents'] }}</div>@endif</td>
                    <td class="num">{{ $l['quantity'] }}</td>
                    <td class="num">{{ $money($l['amount']) }}</td>
                    <td>{{ $l['methods'] ?: '— sin cobro —' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
    @else
    <div class="card" style="overflow-x:auto">
        <table>
            <thead>
                <tr>
                    <th>Ingreso</th><th>Reserva</th><th>Cliente</th><th>Playroom</th>
                    <th class="num">Alojamiento</th><th class="num">Extras</th><th class="num">Total</th>
                    <th>Medio de pago</th><th class="num">Cobrado</th><th>Voucher</th><th>Boleta</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($rows as $r)
                <tr class="{{ $r['first'] ? 'dd-first' : '' }}">
                    <td>{{ $r['first'] ? $r['start']->format('H:i') : '' }}</td>
                    <td>@if ($r['counter'])<a href="{{ route('cash.counter.index', ['dia' => $day->format('Y-m-d')]) }}#{{ $r['code'] }}">{{ $r['code'] }}</a> <span class="dd-tag pre">venta suelta</span>@else{{ $r['first'] ? $r['code'] : '' }}@endif
                        @if ($r['first'] && $r['no_checkin']) <span class="dd-tag pre" title="Está pagada pero nadie marcó su llegada en el sistema">sin check-in</span>@endif</td>
                    <td>{{ $r['first'] ? $r['customer'] : '' }}</td>
                    <td>{{ $r['first'] ? $r['room'] : '' }}</td>
                    <td class="num">{{ $r['first'] ? $money($r['lodging']) : '' }}</td>
                    <td class="num">{{ $r['first'] ? $money($r['extras']) : '' }}@if ($r['first'] && $r['products'])<div class="dd-muted" style="font-size:12px;white-space:normal;max-width:220px;margin-left:auto;">{{ $r['products'] }}</div>@endif</td>
                    <td class="num">{{ $r['first'] ? $money($r['total']) : '' }}</td>
                    <td>{{ $r['method'] }}@if ($r['prepaid']) <span class="dd-tag pre" title="Cobrado el {{ $r['paid_at']->format('d/m H:i') }}">pagado otro día · {{ $r['paid_at']->format('d/m') }}</span>@endif</td>
                    <td class="num">{{ $r['amount'] ? $money($r['amount']) : '' }}</td>
                    <td>{{ $r['voucher'] }}</td>
                    <td>{{ $r['receipt'] }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="dd-muted">{{ $method !== '' || $type !== 'todo' ? 'No hay ventas con este filtro.' : 'No hay estadías con check-in este día.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @endif

    @if ($otherDays->isNotEmpty())
        <div class="card" style="overflow-x:auto">
            <h2>Cobrado este día por estadías de otra fecha</h2>
            <p class="sub">Entraron al sistema hoy, pero su estadía no es de hoy (reservas online pagadas antes del check-in, saldos de días anteriores). No suman arriba.</p>
            <table>
                <thead><tr><th>Hora</th><th>Reserva</th><th>Cliente</th><th>Playroom</th><th>Medio de pago</th><th class="num">Monto</th><th>Voucher</th></tr></thead>
                <tbody>
                @foreach ($otherDays as $p)
                    <tr>
                        <td>{{ $p->created_at->timezone('America/Santiago')->format('H:i') }}</td>
                        <td>{{ $p->booking?->code }}</td>
                        <td>{{ $p->booking?->customer?->name }}</td>
                        <td>{{ $p->booking?->room?->name }}</td>
                        <td>{{ $p->methodLabel() }}</td>
                        <td class="num">{{ $money($p->amount) }}</td>
                        <td>{{ $p->voucher_number }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
