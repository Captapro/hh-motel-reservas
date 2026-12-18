{{-- "Cómo cuadra el día". Recibe $bridge (App\Services\Sales\DayBridge) y $bookingRoute para abrir cada reserva. --}}
@php
    $bm = fn ($n) => ($n < 0 ? '−$' : '$').number_format(abs((int) $n), 0, ',', '.');
    $sum = fn ($lines) => (int) $lines->sum('amount');
    $sections = [
        ['Cobrado hoy que no es venta de hoy', '+', $bridge['plus']],
        ['Venta de hoy cobrada otro día', '−', $bridge['minus']],
    ];
@endphp
<style>
    .brg { width:100%; border-collapse:collapse; font-size:13.5px; margin-top:6px; }
    .brg td { padding:7px 4px; border:0; border-top:1px solid rgba(127,127,127,.22); background:transparent !important; vertical-align:top; }
    .brg td.n { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .brg tr.tot td { font-weight:800; font-size:14.5px; }
    .brg tr.sec td { font-weight:700; }
    .brg tr.line td { font-size:13px; opacity:.85; }
    .brg tr.line td:first-child { padding-left:29px; }
    .brg tr.warn td { color:#e5484d; font-weight:700; opacity:1; }
    .brg .sg { display:inline-flex; align-items:center; justify-content:center; width:20px; height:20px; border-radius:6px; margin-right:9px; font-size:13px; font-weight:800; background:#2e2e2e; color:#ddd; }
    .brg .sg.p { background:#14251c; color:#8fe0ad; } .brg .sg.m { background:#2a1416; color:#e88a9a; }
    .brg .sg.w { background:#e5484d; color:#fff; } .brg .sg.e { background:#ff7918; color:#fff; }
    .brg tr.tot:last-child td, .brg tr.tot:nth-last-child(1) td { border-top:2px solid rgba(127,127,127,.45); }
    .brg tr.tot td:first-child small, .brg tr.tot td small { padding-left:29px; }
    .brg a { color:#ff7918; text-decoration:none; font-size:12px; }
    .brg small { display:block; opacity:.7; font-size:12px; font-weight:400; }
</style>
<table class="brg">
    <tr class="tot">
        <td>Venta del día <small>por día de uso · {{ $bridge['stays'] }} estadía(s){{ $bridge['counter'] ? ' y '.$bridge['counter'].' venta(s) suelta(s)' : '' }}</small></td>
        <td class="n">{{ $bm($bridge['sold']) }}</td>
    </tr>
    @foreach ($sections as [$title, $sign, $lines])
        <tr class="sec"><td><span class="sg {{ $sign === '+' ? 'p' : 'm' }}">{{ $sign === '+' ? '+' : '−' }}</span>{{ $title }}</td><td class="n">{{ $sign }}{{ $bm($sum($lines)) }}</td></tr>
        @foreach ($lines as $l)
            <tr class="line">
                <td>{{ $l['customer'] ?? '—' }} · {{ $l['why'] }}
                    @if ($l['code'])<br><a href="{{ route($bookingRoute, $l['code']) }}">{{ $l['code'] }}</a>@endif</td>
                <td class="n">{{ $bm($l['amount']) }}</td>
            </tr>
        @endforeach
    @endforeach
    @if ($bridge['extra']->isNotEmpty())
        <tr class="sec warn"><td><span class="sg w">!</span>Revisar: plata de más</td><td class="n">+{{ $bm($sum($bridge['extra'])) }}</td></tr>
        @foreach ($bridge['extra'] as $l)
            <tr class="line warn">
                <td>{{ $l['customer'] ?? '—' }} · {{ $l['why'] }}<br><a href="{{ route($bookingRoute, $l['code']) }}">{{ $l['code'] }}</a></td>
                <td class="n">{{ $bm($l['amount']) }}</td>
            </tr>
        @endforeach
    @endif
    <tr class="tot">
        <td><span class="sg e">=</span>Cobrado del día <small>por día de pago{{ $bridge['byMethod']->isNotEmpty() ? ' · ' : '' }}{{ $bridge['byMethod']->map(fn ($v, $k) => $k.' '.$bm($v))->implode(' · ') }}</small></td>
        <td class="n">{{ $bm($bridge['collected']) }}</td>
    </tr>
</table>
<p style="font-size:12px; opacity:.7; margin:8px 0 0;">El día cambia a las 00:00, no con el turno: lo que se cobra pasada la medianoche entra en la caja del día siguiente, aunque la venta sea de la noche anterior.</p>
