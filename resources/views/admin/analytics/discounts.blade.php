@extends('admin.layout')
@section('title', 'Descuentos y upsells')
@section('content')
    @include('admin.analytics._styles')
    @php
        $money = fn ($n) => '$'.number_format($n, 0, ',', '.');
        $pct = fn ($x) => number_format($x * 100, 0).'%';
    @endphp
    <style>
        .dz-notes { margin:0; padding-left:18px; }
        .dz-notes li { font-size:14px; color:#1f2937; line-height:1.6; margin-bottom:8px; }
        .dz-notes li b { color:#111827; }
        .tone { display:inline-block; padding:2px 9px; border-radius:999px; font-size:11.5px; font-weight:600; white-space:nowrap; }
        .tone.green { background:#ecfdf3; color:#15803d; border:1px solid #bbf7d0; }
        .tone.yellow { background:#fefce8; color:#a16207; border:1px solid #fde68a; }
        .tone.red { background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; }
        .tone.gray { background:#f3f4f6; color:#6b7280; border:1px solid #e5e7eb; }
        .dz-table { table-layout:auto !important; }
        .dz-table tr > * { width:auto !important; }
        .dz-table td.n small { color:#6b7280; }
        .dz-base td { color:#4b5563 !important; background:#f9fafb; }
        .dz-wrap { overflow-x:auto; }
    </style>

    @include('admin.analytics._nav', ['on' => 'discounts'])
    <h1>Descuentos y upsells</h1>
    <p class="sub">{{ $rangeLabel }}. Solo estadías del sistema con su pago completo.</p>

    <form class="flt" method="GET" action="{{ route('admin.analytics.discounts') }}">
        <div class="flt-row">
            <label>Desde</label>
            <input type="date" name="from" value="{{ $from }}">
            <label>Hasta</label>
            <input type="date" name="to" value="{{ $to }}">
            <button class="go" type="submit">Aplicar</button>
            @foreach (['today' => 'Hoy', '7d' => '7 días', 'this_month' => 'Este mes', 'last_month' => 'Mes pasado', '90d' => '90 días'] as $p => $pl)
                <a class="chip {{ $preset === $p ? 'active' : '' }}" href="{{ route('admin.analytics.discounts', ['preset' => $p]) }}">{{ $pl }}</a>
            @endforeach
            @if ($isLive)
                <span class="live-note" title="Con un rango que incluye hoy, la página se vuelve a cargar sola cada minuto.">● Al día · {{ $refreshedAt->format('H:i') }}</span>
            @endif
        </div>
    </form>

    @if ($all['count'] === 0)
        <div class="card"><p class="empty">Sin ventas en el rango.</p></div>
    @else

    <div class="an-grid">
    <div class="card t-green span2" style="grid-column:1 / -1;">
        <h3>En resumen</h3>
        <ul class="dz-notes">
            @foreach ($notes as $note)
                <li>{!! $note !!}</li>
            @endforeach
        </ul>
    </div>
    </div>

    <div class="an-title">Descuentos</div>
    <div class="an-grid">
    <div class="card t-orange" style="grid-column:1 / -1;">
        <h3>¿Cada descuento trae clientes nuevos?</h3>
        <div class="dz-wrap">
        <table class="rank-table ch-table dz-table" style="min-width:900px;">
            <thead><tr>
                <th>Descuento</th>
                <th class="n">Estadías</th>
                <th class="n">Regalado</th>
                <th class="n">Clientes nuevos</th>
                <th class="n">Costo por cliente nuevo</th>
                <th class="n">Volvieron después</th>
                <th class="n">Ticket promedio</th>
                <th class="n">Extras por estadía</th>
                <th>Veredicto</th>
            </tr></thead>
            <tbody>
            @foreach ($byCoupon as $r)
                <tr>
                    <td class="nm">{{ $r['label'] }}</td>
                    <td class="n">{{ $r['count'] }}</td>
                    <td class="n">{{ $money($r['discount']) }}</td>
                    <td class="n">{{ $r['new'] }} <small>({{ $pct($r['new_share']) }})</small></td>
                    <td class="n">{{ $r['cost_per_new'] ? $money($r['cost_per_new']) : '—' }}</td>
                    <td class="n">{{ $r['back'] }} <small>({{ $pct($r['back_share']) }})</small></td>
                    <td class="n">{{ $money($r['ticket']) }}</td>
                    <td class="n">{{ $money($r['extras_per_stay']) }}</td>
                    <td><span class="tone {{ $r['verdict']['tone'] }}">{{ $r['verdict']['text'] }}</span></td>
                </tr>
            @endforeach
            <tr style="font-weight:700;">
                <td class="nm">Todos los descuentos</td>
                <td class="n">{{ $total['count'] }}</td>
                <td class="n">{{ $money($total['discount']) }}</td>
                <td class="n">{{ $total['new'] }} <small>({{ $pct($total['new_share']) }})</small></td>
                <td class="n">{{ $total['new'] > 0 ? $money((int) round($total['discount'] / $total['new'])) : '—' }}</td>
                <td class="n">{{ $total['back'] }} <small>({{ $pct($total['back_share']) }})</small></td>
                <td class="n">{{ $money($total['ticket']) }}</td>
                <td class="n">{{ $money($total['extras_per_stay']) }}</td>
                <td></td>
            </tr>
            @foreach ([['Sin descuento (para comparar)', $plain], ['Sin descuento · lunes a jueves', $plainWeekday]] as [$label, $s])
                <tr class="dz-base">
                    <td class="nm">{{ $label }}</td>
                    <td class="n">{{ $s['count'] }}</td>
                    <td class="n">—</td>
                    <td class="n">{{ $s['new'] }} <small>({{ $pct($s['new_share']) }})</small></td>
                    <td class="n">—</td>
                    <td class="n">{{ $s['back'] }} <small>({{ $pct($s['back_share']) }})</small></td>
                    <td class="n">{{ $money($s['ticket']) }}</td>
                    <td class="n">{{ $money($s['extras_per_stay']) }}</td>
                    <td></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <p class="legend" style="margin-top:10px;">
            <b>Cliente nuevo:</b> el titular nunca había venido antes, ni en las planillas de recepción ni en el sistema (se busca por RUT y por cliente).
            <b>Veredicto:</b> compara el % de clientes nuevos del cupón con el de las estadías sin descuento ({{ $pct($plain['new_share']) }}).
            <span class="tone green">Trae clientes nuevos</span> = al menos 10 puntos más;
            <span class="tone yellow">Igual que sin descuento</span> = parecido;
            <span class="tone red">Lo usan clientes que ya venían</span> = menos (el descuento se lo llevan clientes que igual habrían venido);
            <span class="tone gray">Pocos datos</span> = menos de 5 estadías.
            <b>Volvieron después:</b> cuántos regresaron más adelante, con o sin descuento. En el mes en curso todavía es bajo porque no ha pasado tiempo.
        </p>
    </div>
    </div>

    <div class="an-title">Upsells</div>
    <div class="an-grid">
    <div class="card t-orange span2">
        <h3>Ofrecidos y aceptados en el cuadro de recepción</h3>
        <div class="dz-wrap">
        <table class="rank-table ch-table dz-table">
            <thead><tr><th>Upsell</th><th>Tipo</th><th class="n">Ofrecido</th><th class="n">Aceptado</th><th class="n">% que acepta</th><th class="n">Monto</th><th class="n">Estado</th></tr></thead>
            <tbody>
            @forelse ($upsellRows as $r)
                <tr>
                    <td class="nm">{{ $r['name'] }}</td>
                    <td>{{ $r['type'] }}</td>
                    <td class="n">{{ $r['offered'] ?: '—' }}</td>
                    <td class="n">{{ $r['sold'] }}</td>
                    <td class="n">{{ $r['offered'] > 0 ? $pct($r['accepted_offered'] / $r['offered']) : '—' }}</td>
                    <td class="n">{{ $money($r['amount']) }}</td>
                    <td class="n">{{ $r['active'] ? 'Activo' : 'Pausado' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No hay upsells configurados.</td></tr>
            @endforelse
            <tr style="font-weight:700;">
                <td class="nm">Total</td><td></td>
                <td class="n">{{ $upsellTotal['offered'] ?: '—' }}</td>
                <td class="n">{{ $upsellTotal['sold'] }}</td>
                <td class="n">{{ $upsellTotal['rate'] !== null ? $pct($upsellTotal['rate']) : '—' }}</td>
                <td class="n">{{ $money($upsellTotal['amount']) }}</td>
                <td></td>
            </tr>
            </tbody>
        </table>
        </div>
        <p class="legend" style="margin-top:8px;">
            Un upsell cuenta solo cuando recepción lo ofrece en el cuadro «¿Le ofreciste algo al cliente?» (al crear la reserva o en el check-in) y el cliente lo acepta.
            @if ($impressionsSince)
                «Ofrecido» se registra desde el {{ \Illuminate\Support\Carbon::parse($impressionsSince)->timezone('America/Santiago')->format('d/m/Y') }}.
            @else
                «Ofrecido» se empieza a registrar desde esta versión; por eso todavía sale «—».
            @endif
            El cuadro aparece solo cuando la reserva no trae nada cargado.
        </p>
    </div>

    <div class="card t-blue">
        <h3>Vendido fuera del cuadro</h3>
        <p class="legend" style="margin:0 0 10px;">Recepción lo cargó directo. Es venta, pero no se sabe si se ofreció.</p>
        <table class="rank-table ch-table dz-table">
            <thead><tr><th>Qué</th><th class="n">Cantidad</th><th class="n">Monto</th></tr></thead>
            <tbody>
            @foreach ($otherSales['packs'] as $p)
                <tr><td class="nm">{{ $p['name'] }}</td><td class="n">{{ $p['units'] }}</td><td class="n">{{ $money($p['amount']) }}</td></tr>
            @endforeach
            <tr><td class="nm">Hora adicional durante la estadía</td><td class="n">{{ $otherSales['hours']['count'] }}</td><td class="n">{{ $money($otherSales['hours']['amount']) }}</td></tr>
            <tr><td class="nm">Subir de categoría (a mano)</td><td class="n">{{ $otherSales['ups']['count'] }}</td><td class="n">{{ $money($otherSales['ups']['amount']) }}</td></tr>
            </tbody>
        </table>
    </div>
    </div>
    @endif

    @if ($isLive)
        <script>
            setInterval(function () {
                var el = document.activeElement;
                if (document.hidden || (el && (el.tagName === 'INPUT' || el.tagName === 'SELECT'))) return;
                location.reload();
            }, 60000);
        </script>
    @endif
@endsection
