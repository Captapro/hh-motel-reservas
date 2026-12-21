<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <title>Efectivo diario — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, "Segoe UI", sans-serif; margin: 0; }
        .page-inner { max-width: 1240px; margin: 0 auto; padding: 18px 24px 40px; }
        .topline { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px; }
        h1 { font-size:22px; margin:0; }
        .sub { color:#8a8a8a; font-size:13px; margin:4px 0 0; }
        .btn { color:#eee; text-decoration:none; background:#1c1c1c; border:1px solid #333; padding:8px 14px; border-radius:7px; font-size:13px; cursor:pointer; }
        .btn:hover { border-color:#ff7918; }
        .btn.primary { background:#ff7918; border-color:#ff7918; color:#fff; font-weight:700; }
        .panel { background:#1c1c1c; border:1px solid #333; border-radius:12px; padding:14px 16px; margin-bottom:14px; }
        .filters { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; }
        .filters label { display:flex; flex-direction:column; gap:4px; font-size:11px; text-transform:uppercase; letter-spacing:.05em; color:#999; }
        .filters input[type=date] { background:#141414; border:1px solid #333; color:#fff; padding:8px 10px; border-radius:7px; font-size:14px; font-family:inherit; }
        .quick { display:flex; gap:8px; flex-wrap:wrap; margin-left:auto; }
        .kpis { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:12px; margin-bottom:14px; }
        @media (max-width: 800px) { .kpis { grid-template-columns:1fr 1fr; } }
        .kpi { background:#1c1c1c; border:1px solid #333; border-radius:12px; padding:12px 16px; }
        .kpi .label { font-size:11px; text-transform:uppercase; letter-spacing:.05em; color:#999; margin-bottom:6px; }
        .kpi .value { font-size:22px; font-family: ui-monospace, monospace; font-weight:700; }
        .kpi.saldo { background:#14211a; border-color:#2e6e45; } .kpi.saldo .value { color:#8fe0ad; }
        .kpi.out .value { color:#e88a9a; }
        .warn { background:#2a2010; border:1px solid #6b5a1e; color:#e8c76f; padding:9px 14px; border-radius:9px; margin-bottom:14px; font-size:13px; }
        table.d { width:100%; border-collapse:collapse; font-size:13.5px; }
        table.d th { text-align:right; font-size:11px; text-transform:uppercase; letter-spacing:.05em; color:#999; font-weight:600; padding:8px 10px; border-bottom:1px solid #333; white-space:nowrap; }
        table.d th:first-child, table.d td:first-child { text-align:left; }
        table.d td { padding:9px 10px; border-bottom:1px solid #262626; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; vertical-align:top; }
        table.d tr.zero td { color:#6a6a6a; }
        table.d tr.total td { font-weight:800; background:#2a2a2a; border-top:2px solid #555; color:#fff; }
        td.acc { font-weight:700; color:#8fe0ad; }
        td.out { color:#e88a9a; }
        .day-name { font-weight:600; color:#fff; }
        .day-name small { color:#888; font-weight:400; margin-left:6px; }
        tr.zero .day-name { color:#777; }
        details summary { cursor:pointer; list-style:none; }
        details summary::-webkit-details-marker { display:none; }
        details[open] summary .day-name::before { content:'▾ '; } details:not([open]) summary .day-name::before { content:'▸ '; color:#777; }
        .rows { margin:6px 0 4px 16px; border-left:2px solid #333; padding-left:12px; }
        .r { display:flex; justify-content:space-between; gap:14px; padding:4px 0; font-size:12.5px; color:#bbb; white-space:normal; }
        .r .t { color:#777; font-family:ui-monospace,monospace; flex:none; margin-right:8px; }
        .r a { color:#ff7918; text-decoration:none; font-size:11.5px; }
        .r.egreso .a { color:#e88a9a; } .r .a { white-space:nowrap; font-family:ui-monospace,monospace; color:#8fe0ad; }
        .tools { display:flex; align-items:center; gap:8px; font-size:13px; color:#aaa; margin-bottom:10px; }
        @media (max-width: 760px) { .hide-sm { display:none; } }
    </style>
</head>
<body>
    @include('partials.navbar')
    @php
        $m = fn ($n) => ($n < 0 ? '−$' : '$').number_format(abs((int) $n), 0, ',', '.');
        $es = fn ($d) => ucfirst($d->locale('es')->isoFormat('ddd D [de] MMM'));
        $prevMonth = $monthStart->copy()->subMonthNoOverflow();
    @endphp
    <div class="page-inner">
        <div class="topline">
            <div>
                <h1>Efectivo diario</h1>
                <p class="sub">Lo que entra y sale en efectivo cada día, con el acumulado del rango elegido.</p>
            </div>
            <a class="btn" href="{{ route('cash.show') }}">← Volver a Caja</a>
        </div>

        <form class="panel filters" method="GET" action="{{ route('cash.daily') }}">
            <label>Desde <input type="date" name="desde" value="{{ $from->toDateString() }}"></label>
            <label>Hasta <input type="date" name="hasta" value="{{ $to->toDateString() }}"></label>
            <button class="btn primary" type="submit">Ver</button>
            <div class="quick">
                <a class="btn" href="{{ route('cash.daily', ['desde' => $monthStart->toDateString(), 'hasta' => $today->toDateString()]) }}">Este mes</a>
                <a class="btn" href="{{ route('cash.daily', ['desde' => $prevMonth->toDateString(), 'hasta' => $prevMonth->copy()->endOfMonth()->toDateString()]) }}">Mes anterior</a>
                <a class="btn" href="{{ route('cash.daily', ['desde' => $today->copy()->subDays(6)->toDateString(), 'hasta' => $today->toDateString()]) }}">Últimos 7 días</a>
            </div>
        </form>

        @if ($clamped)
            <div class="warn">Se muestran como máximo {{ $maxDays }} días seguidos: el rango se acortó a {{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}.</div>
        @endif

        <div class="kpis">
            <div class="kpi saldo"><div class="label">Acumulado del rango</div><div class="value">{{ $m($accum) }}</div></div>
            <div class="kpi"><div class="label">Entró en efectivo</div><div class="value">{{ $m($totals['reservas'] + $totals['sueltas'] + $totals['ingresos']) }}</div></div>
            <div class="kpi out"><div class="label">Depósitos y egresos</div><div class="value">{{ $m($totals['egresos']) }}</div></div>
            <div class="kpi"><div class="label">Días</div><div class="value">{{ count($days) }}</div></div>
        </div>

        <div class="panel">
            <label class="tools"><input type="checkbox" id="only-moves"> Mostrar solo los días con movimiento</label>
            <table class="d">
                <thead>
                    <tr>
                        <th>Día</th><th>Reservas</th><th class="hide-sm">Ventas sueltas</th><th class="hide-sm">Ingresos a mano</th>
                        <th>Depósitos / egresos</th><th>Neto del día</th><th>Acumulado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($days as $d)
                        @php $empty = $d['rows']->isEmpty(); @endphp
                        <tr class="{{ $empty ? 'zero' : '' }}" data-empty="{{ $empty ? 1 : 0 }}">
                            <td>
                                @if ($empty)
                                    <span class="day-name">{{ $es($d['date']) }}</span>
                                @else
                                    <details>
                                        <summary><span class="day-name">{{ $es($d['date']) }}<small>{{ $d['rows']->count() }} mov.</small></span></summary>
                                        <div class="rows">
                                            @foreach ($d['rows'] as $r)
                                                <div class="r {{ $r['kind'] === 'egreso' ? 'egreso' : '' }}">
                                                    <span><span class="t">{{ $r['time']->format('H:i') }}</span>{{ $r['label'] }}
                                                        @if ($r['code']) · <a href="{{ route('reservations.show', $r['code']) }}">{{ $r['code'] }}</a>@endif
                                                        @if ($r['voucher']) · boleta {{ $r['voucher'] }}@endif</span>
                                                    <span class="a">{{ $r['kind'] === 'egreso' ? '−' : '+' }}{{ $m($r['amount']) }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @endif
                            </td>
                            <td>{{ $m($d['reservas']) }}</td>
                            <td class="hide-sm">{{ $m($d['sueltas']) }}</td>
                            <td class="hide-sm">{{ $m($d['ingresos']) }}</td>
                            <td class="{{ $d['egresos'] ? 'out' : '' }}">{{ $d['egresos'] ? '−' : '' }}{{ $m($d['egresos']) }}</td>
                            <td>{{ $m($d['net']) }}</td>
                            <td class="acc">{{ $m($d['accum']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Total del rango</td>
                        <td>{{ $m($totals['reservas']) }}</td>
                        <td class="hide-sm">{{ $m($totals['sueltas']) }}</td>
                        <td class="hide-sm">{{ $m($totals['ingresos']) }}</td>
                        <td>{{ $totals['egresos'] ? '−' : '' }}{{ $m($totals['egresos']) }}</td>
                        <td>{{ $m($accum) }}</td>
                        <td>{{ $m($accum) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="sub">El día cambia a las 00:00 (igual que en Caja). El acumulado parte de cero al inicio del rango elegido. Toca un día para ver cada pago.</p>
    </div>
    <script>
        document.getElementById('only-moves').addEventListener('change', function () {
            document.querySelectorAll('tbody tr[data-empty="1"]').forEach(function (r) { r.hidden = this.checked; }, this);
        });
    </script>
</body>
</html>
