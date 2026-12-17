@extends('admin.layout')
@section('title', 'Productos')
@section('content')
    @include('admin.analytics._styles')
    @php
        $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
        $change = function (int $now, int $before) {
            if ($before <= 0) {
                return ['flat', 'sin período previo'];
            }
            $d = (int) round(($now - $before) / $before * 100);

            return [$d > 0 ? 'up' : ($d < 0 ? 'down' : 'flat'), ($d > 0 ? '▲ ' : ($d < 0 ? '▼ ' : '= ')).abs($d).'% vs período anterior'];
        };
        $maxUnits = max(1, (int) $ranking->max('units'));
        $maxFav = max(1, (int) $favorites->max('units'));
        $range = ['preset' => $preset, 'from' => $preset === 'custom' ? $from : null, 'to' => $preset === 'custom' ? $to : null];
    @endphp

    @include('admin.analytics._nav', ['on' => 'products'])
    <h1>Productos</h1>
    <p class="sub">{{ $rangeLabel }}. Productos y packs vendidos en reservas y en el mostrador, según la fecha en que se ingresaron al sistema. Las cifras cuentan solo lo pagado.</p>

    <form class="flt" method="GET" action="{{ route('admin.analytics.products') }}">
        <div class="flt-row">
            <label>Desde</label><input type="date" name="from" value="{{ $from }}">
            <label>Hasta</label><input type="date" name="to" value="{{ $to }}">
            <button class="go" type="submit">Aplicar</button>
            @foreach (['today' => 'Hoy', '7d' => '7 días', 'this_month' => 'Este mes', 'last_month' => 'Mes pasado', '90d' => '90 días'] as $p => $pl)
                <a class="chip {{ $preset === $p ? 'active' : '' }}" href="{{ route('admin.analytics.products', ['preset' => $p]) }}">{{ $pl }}</a>
            @endforeach
            <span style="flex:1"></span>
            <a class="export-btn" href="{{ route('admin.analytics.products', $range + ['export' => 'csv']) }}">Exportar a Excel/CSV ↓</a>
        </div>
    </form>

    <div class="kpis kpis-all">
        @php [$c1, $t1] = $change($revenue, $prevRevenue); [$c2, $t2] = $change($units, $prevUnitsTotal); @endphp
        <div class="kpi" tabindex="0" data-tip="Venta pagada de productos y packs en el período."><div class="k-label">Venta de productos</div><div class="k-value">{{ $money($revenue) }}</div><div class="k-delta {{ $c1 }}">{{ $t1 }}</div></div>
        <div class="kpi" tabindex="0" data-tip="Productos que salieron: los packs abiertos en lo que traen y lo anotado a mano. Son {{ $sales }} en la tabla Lo más vendido, donde un pack cuenta como uno.{{ $unidentified > 0 ? ' Unidades anotadas a mano sin producto reconocido: '.$unidentified.'.' : '' }}"><div class="k-label">Unidades vendidas</div><div class="k-value">{{ $units }}</div><div class="k-delta {{ $c2 }}">{{ $t2 }}</div></div>
        <div class="kpi" tabindex="0" data-tip="De las estadías pagadas del período, cuántas compraron al menos un producto o pack."><div class="k-label">Aceptación</div><div class="k-value">{{ $acceptance }}%</div><div class="k-delta flat">{{ $buyers }} de {{ $stays }} estadías compran{{ $prevAcceptance !== null ? ' · antes '.$prevAcceptance.'%' : '' }}</div></div>
        <div class="kpi" tabindex="0" data-tip="Cuánto gasta en productos, en promedio, una estadía que compra algo."><div class="k-label">Gasto por estadía que compra</div><div class="k-value">{{ $money($perBuyer) }}</div><div class="k-delta flat">{{ $unpaid > 0 ? $money($unpaid).' anotados por cobrar' : 'Nada por cobrar' }}</div></div>
    </div>

    <div class="an-grid">
        <div class="card t-orange span2">
            <h3>Lo más vendido</h3>
            @if ($ranking->isEmpty())
                <p class="empty">Sin ventas de productos en este período.</p>
            @else
                <div style="overflow-x:auto;">
                <table class="chart-table pr-table">
                    <thead><tr><th>#</th><th>Producto o pack</th><th title="Cuántas veces se vendió: un pack cuenta como uno">Vendidos</th><th>Venta</th><th title="Vendidos en el período anterior">Antes</th><th title="Porcentaje de las estadías que lo compraron">Lo compra</th></tr></thead>
                    <tbody>
                        @foreach ($ranking as $i => $r)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>{{ $r['name'] }} <span class="pr-tag">{{ $r['type'] }}</span><div class="pr-mini"><i style="width:{{ round($r['units'] / $maxUnits * 100) }}%"></i></div></td>
                                <td class="v"><b>{{ $r['units'] }}</b></td>
                                <td class="v">{{ $money($r['value']) }}</td>
                                <td class="v">{{ $r['prev'] }}</td>
                                <td class="v">{{ $stays ? round($r['stays'] / $stays * 100) : 0 }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @endif
        </div>
        <div class="card t-green">
            <h3>Favoritos (sueltos + dentro de packs)</h3>
            @forelse ($favorites as $f)
                <div class="bar-row" title="{{ $f['alone'] }} sueltos · {{ $f['packs'] }} en packs">
                    <div class="name">{{ $f['name'] }}<div class="cat">{{ $f['stock'] === null ? 'sin control de stock' : 'quedan '.$f['stock'].($f['low'] ? ' · stock bajo' : '') }}</div></div>
                    <div class="bar-track"><div class="bar-fill alt" style="width:{{ round($f['units'] / $maxFav * 100) }}%"></div></div>
                    <div class="val">{{ $f['units'] }}</div>
                </div>
            @empty
                <p class="empty">Sin ventas en este período.</p>
            @endforelse
        </div>
    </div>

    <div class="an-grid" style="margin-top:14px;">
        <div class="card">
            <h3>Cómo se vende</h3>
            @forelse ($channels as $label => $c)
                <div class="pr-line"><span>{{ $label }}</span><span><b>{{ $c['units'] }}</b> unid. · {{ $money($c['value']) }}</span></div>
            @empty
                <p class="empty">Sin ventas.</p>
            @endforelse
            <h3 style="margin-top:18px;">Sin ventas en el período</h3>
            <p class="legend">{{ $unsold->isEmpty() ? 'Todos los productos activos se vendieron.' : $unsold->pluck('name')->implode(', ') }}</p>
        </div>
        <div class="card">
            <h3>Días en que se compra (unidades)</h3>
            @foreach ($byWeekday as $day => $n)
                <div class="bar-row"><div class="name">{{ $day }}</div><div class="bar-track"><div class="bar-fill" style="width:{{ round($n / max(1, $byWeekday->max()) * 100) }}%"></div></div><div class="val">{{ $n }}</div></div>
            @endforeach
        </div>
        <div class="card">
            <h3>Hora en que se ingresa (unidades)</h3>
            <div class="hour-grid">
                @foreach ($byHour as $h => $n)
                    <div class="hour-cell"><div class="hour-track"><div class="hour-fill" style="height:{{ $n ? round($n / max(1, $byHour->max()) * 100) : 0 }}%"></div></div><div class="hour-label">{{ sprintf('%02d', $h) }}h</div><div class="hour-count">{{ $n ?: '' }}</div></div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card" style="margin-top:14px;">
        <h3>Registro de ventas ({{ $lines->count() }})</h3>
        <input type="search" id="pr-search" placeholder="Buscar producto, reserva, Playroom o persona" style="max-width:360px; margin:0 0 8px; background:#fff; color:#111827; border:1px solid #d1d5db; color-scheme:light;">
        <div class="pr-scroll">
            <table class="chart-table pr-table" id="pr-log">
                <thead><tr><th>Fecha y hora</th><th>Producto o pack</th><th>Unid.</th><th>Monto</th><th>Reserva / venta</th><th>Playroom</th><th>Cómo se vendió</th><th>Ingresado por</th><th>Pago</th></tr></thead>
                <tbody>
                    @forelse ($lines as $l)
                        <tr>
                            <td>{{ $l['at']->format('d/m H:i') }}</td>
                            <td>{{ $l['name'] }} <span class="pr-tag">{{ $l['type'] }}</span></td>
                            <td class="v">{{ $l['units'] }}</td>
                            <td class="v">{{ $money($l['amount']) }}</td>
                            <td><a class="link" href="{{ $l['url'] }}">{{ $l['code'] }}</a></td>
                            <td>{{ $l['room'] ?? '—' }}</td>
                            <td>{{ $l['channel'] }}</td>
                            <td>{{ $l['who'] ?? '—' }}</td>
                            <td>{!! $l['paid'] ? 'Pagado' : '<b style="color:#b45309;">Por cobrar</b>' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="empty">Sin ventas de productos en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="margin-top:14px;">
        <h3>Ingresos y ajustes de inventario ({{ $movements->count() }})</h3>
        <div class="pr-scroll">
            <table class="chart-table pr-table">
                <thead><tr><th>Fecha y hora</th><th>Producto</th><th>Movimiento</th><th>Cambio</th><th>Quedó en</th><th>Quién</th><th>Motivo</th></tr></thead>
                <tbody>
                    @forelse ($movements as $m)
                        <tr>
                            <td>{{ $m['at']->format('d/m H:i') }}</td>
                            <td>{{ $m['product'] }}</td>
                            <td>{{ $m['kind'] }}</td>
                            <td class="v" style="color:{{ $m['delta'] > 0 ? '#15803d' : '#b91c1c' }};">{{ $m['delta'] > 0 ? '+' : '' }}{{ $m['delta'] }}</td>
                            <td class="v">{{ $m['after'] }}</td>
                            <td>{{ $m['who'] ?? '—' }}</td>
                            <td>{{ $m['reason'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">Sin movimientos de inventario en este período.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <style>
        .pr-table th { font-size:10.5px; text-transform:uppercase; letter-spacing:.03em; color:#6b7280; text-align:left; padding:6px; border-bottom:1px solid #e5e7eb; white-space:nowrap; position:sticky; top:0; background:#fff; }
        .pr-table td { padding:7px 6px; vertical-align:middle; }
        .pr-table td.v { text-align:left; }
        .pr-scroll { max-height:460px; overflow:auto; }
        .pr-tag { font-size:10px; color:#6b7280; background:#f3f4f6; border-radius:999px; padding:1px 7px; white-space:nowrap; }
        .pr-mini { height:3px; background:#f1f2f4; border-radius:2px; margin-top:4px; min-width:120px; }
        .pr-mini i { display:block; height:3px; background:#ff7918; border-radius:2px; }
        .pr-line { display:flex; justify-content:space-between; gap:12px; padding:7px 0; border-top:1px solid #eef0f3; font-size:12.5px; }
        .pr-line:first-of-type { border-top:none; }
    </style>
    <script>
        (() => {
            const plain = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
            document.getElementById('pr-search').addEventListener('input', (event) => {
                const q = plain(event.target.value.trim());
                for (const row of document.querySelectorAll('#pr-log tbody tr')) row.hidden = q !== '' && !plain(row.textContent).includes(q);
            });
        })();
    </script>
@endsection
