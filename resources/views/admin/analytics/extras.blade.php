@extends('admin.layout')
@section('title', 'Extras por mes')
@section('content')
    @include('admin.analytics._styles')
    @php
        $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
        $label = fn ($m) => ucfirst($m->copy()->locale('es')->isoFormat('MMM YY'));
        $full = fn ($m) => ucfirst($m->copy()->locale('es')->isoFormat('MMMM YYYY'));
        $delta = function (?int $d) {
            if ($d === null) {
                return '<span style="color:#9ca3af;">—</span>';
            }
            if ($d === 0) {
                return '<span style="color:#6b7280;">= 0%</span>';
            }

            return '<span style="color:'.($d > 0 ? '#15803d' : '#b91c1c').';">'.($d > 0 ? '▲ ' : '▼ ').abs($d).'%</span>';
        };
    @endphp

    @include('admin.analytics._nav', ['on' => 'extras'])
    <h1>Extras por mes</h1>

    @if ($rows->isEmpty())
        <p class="sub">Todavía no hay planillas cargadas. Súbelas en Ventas históricas y vuelve aquí.</p>
    @else
        @php
            $maxExtras = max(1, $rows->max('extras'));
            $maxAll = max(1, $rows->max('all'));
            $maxPerStay = max(1, $rows->max('per_stay'));
            $complete = $rows->reject(fn ($r) => $r['partial'])->values();
            $best = $rows->sortByDesc('extras')->first();
            $firstC = $complete->first();
            $lastC = $complete->last();
        @endphp
        <p class="sub">Venta de extras mes a mes, para ver cómo va creciendo: las planillas cargadas y, desde el mes siguiente a la última, lo que vende el sistema (se actualiza solo). <b>Extras</b> son los consumos (bebidas, preservativos, etc.); <b>extras core</b> son hora extra, persona adicional y otros servicios. Como los meses tienen distinta cantidad de estadías, mira también los <b>extras por estadía</b>: es la cifra más justa para comparar.</p>

        <div class="kpis kpis-all">
            <div class="kpi" tabindex="0" data-tip="El mes con más venta de extras (consumos) entre los cargados."><div class="k-label">Mejor mes en extras</div><div class="k-value">{{ $money($best['extras']) }}</div><div class="k-delta flat">{{ $full($best['month']) }}</div></div>
            @if ($firstC && $lastC && $firstC['month']->ne($lastC['month']) && $firstC['per_stay'] > 0)
                @php $growth = (int) round(($lastC['per_stay'] - $firstC['per_stay']) / $firstC['per_stay'] * 100); @endphp
                <div class="kpi" tabindex="0" data-tip="Extras por estadía del último mes completo frente al primer mes completo cargado. Extras por estadía = venta de extras ÷ estadías de alojamiento del mes."><div class="k-label">Extras por estadía: primero → último mes</div><div class="k-value">{{ $money($firstC['per_stay']) }} → {{ $money($lastC['per_stay']) }}</div><div class="k-delta {{ $growth > 0 ? 'up' : ($growth < 0 ? 'down' : 'flat') }}">{{ $growth > 0 ? '▲' : ($growth < 0 ? '▼' : '=') }} {{ abs($growth) }}% · {{ $label($firstC['month']) }} a {{ $label($lastC['month']) }}</div></div>
            @endif
            <div class="kpi" tabindex="0" data-tip="Promedio mensual de la venta de extras (consumos), contando solo los meses completos."><div class="k-label">Promedio mensual de extras</div><div class="k-value">{{ $money($complete->isEmpty() ? 0 : $complete->avg('extras')) }}</div><div class="k-delta flat">{{ $complete->count() }} {{ $complete->count() === 1 ? 'mes completo' : 'meses completos' }}</div></div>
        </div>

        <div class="card" style="margin-top:14px;">
            <h3>¿Qué cuenta como extra y qué como extra core?</h3>
            <div class="xk-grid">
                <div class="xk xk-extras">
                    <b><i></i>Extras (consumos)</b>
                    <p>Productos que el cliente consume o se lleva:</p>
                    <ul>
                        <li>Bebidas, cervezas, tragos y agua.</li>
                        <li>Packs (Brindis, Romance, etc.).</li>
                        <li>Sex shop: preservativos, lubricantes, juguetes, lencería.</li>
                        <li>Venta suelta de mostrador, sin reserva.</li>
                        <li>Consumos escritos a mano en la reserva («2 Stella», «agua»…).</li>
                    </ul>
                </div>
                <div class="xk xk-core">
                    <b><i></i>Extras core</b>
                    <p>Servicios que se suman a la estadía:</p>
                    <ul>
                        <li>Persona adicional.</li>
                        <li>Hora adicional y extensiones de tiempo.</li>
                        <li>Otros servicios que no son productos.</li>
                    </ul>
                </div>
                <div class="xk xk-none">
                    <b><i></i>No es extra</b>
                    <p>Va al alojamiento, porque es el precio de la Playroom:</p>
                    <ul>
                        <li>Subir de categoría («Sube a MAX»).</li>
                        <li>Cambio de pieza y diferencias de estadía.</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="card" style="margin-top:14px;">
            <h3>Volumen de extras: consumos y extras core</h3>
            <p class="legend" style="margin:0 0 10px;"><span class="xk-sw" style="background:#ff7918;"></span> Extras (consumos) &nbsp; <span class="xk-sw" style="background:#3b82f6;"></span> Extras core &nbsp; · &nbsp; El total de cada mes es la suma de los dos.</p>
            @foreach ($rows as $r)
                <div class="xv-row">
                    <div class="xv-name">{{ $label($r['month']) }}{{ $r['partial'] ? '*' : '' }}</div>
                    <div class="bar-track" style="display:flex;">
                        <div class="bar-fill" style="width:{{ round($r['extras'] / $maxAll * 100, 1) }}%; border-radius:5px 0 0 5px;" title="Extras {{ $money($r['extras']) }}"></div>
                        <div class="bar-fill" style="background:#3b82f6; width:{{ round($r['core'] / $maxAll * 100, 1) }}%; border-radius:0 5px 5px 0;" title="Extras core {{ $money($r['core']) }}"></div>
                    </div>
                    <div class="xv-val"><b>{{ $money($r['all']) }}</b></div>
                    <div class="xv-split"><span style="color:#c2410c;">{{ $money($r['extras']) }}</span> + <span style="color:#2563eb;">{{ $money($r['core']) }}</span></div>
                </div>
            @endforeach
            @if ($rows->contains('partial', true))<p class="legend" style="margin-top:8px;">* mes incompleto (cargado hasta el {{ $rows->last()['last_day']->format('d/m') }}).</p>@endif
        </div>
        <style>
            .xk-grid { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:12px; }
            @media (max-width:900px) { .xk-grid { grid-template-columns:minmax(0, 1fr); } }
            .xk { border:1px solid #e5e7eb; border-radius:10px; padding:12px 14px; background:#f9fafb; }
            .xk b { display:flex; align-items:center; gap:7px; font-size:13.5px; color:#111827; }
            .xk b i { display:inline-block; width:11px; height:11px; border-radius:3px; }
            .xk-extras b i { background:#ff7918; } .xk-core b i { background:#3b82f6; } .xk-none b i { background:#9ca3af; }
            .xk p { margin:6px 0 4px; font-size:12.5px; color:#4b5563; }
            .xk ul { margin:0; padding-left:18px; font-size:12.5px; color:#374151; line-height:1.55; }
            .xk-sw { display:inline-block; width:10px; height:10px; border-radius:2px; vertical-align:middle; }
            .xv-row { display:grid; grid-template-columns:72px minmax(0, 1fr) 100px 170px; align-items:center; gap:12px; padding:6px 0; }
            .xv-name { font-size:12.5px; color:#374151; white-space:nowrap; }
            .xv-val { text-align:right; font-family:ui-monospace, monospace; font-size:12.5px; color:#111827; white-space:nowrap; }
            .xv-split { font-family:ui-monospace, monospace; font-size:11.5px; white-space:nowrap; color:#6b7280; }
            @media (max-width:700px) { .xv-row { grid-template-columns:56px minmax(0, 1fr) 90px; } .xv-split { grid-column:2 / -1; text-align:right; margin-top:-4px; } }
        </style>

        <div class="an-grid" style="margin-top:14px;">
            <div class="card t-orange" tabindex="0" data-tip="Venta de extras (consumos) de cada mes. El mes en curso, si está incompleto, queda más bajo solo porque faltan días.">
                <h3>Extras vendidos por mes</h3>
                @foreach ($rows as $r)
                    <div class="bar-row">
                        <div class="name">{{ $label($r['month']) }}{{ $r['partial'] ? '*' : '' }}</div>
                        <div class="bar-track"><div class="bar-fill" style="width:{{ round($r['extras'] / $maxExtras * 100) }}%"></div></div>
                        <div class="val">{{ $money($r['extras']) }}</div>
                    </div>
                @endforeach
                @if ($rows->contains('partial', true))<p class="legend" style="margin-top:8px;">* mes incompleto (cargado hasta el {{ $rows->last()['last_day']->format('d/m') }}).</p>@endif
            </div>
            <div class="card t-green" tabindex="0" data-tip="Extras por estadía = venta de extras del mes ÷ estadías de alojamiento del mes. Permite comparar meses con distinta cantidad de estadías, también el incompleto.">
                <h3>Extras por estadía</h3>
                @foreach ($rows as $r)
                    <div class="bar-row">
                        <div class="name">{{ $label($r['month']) }}{{ $r['partial'] ? '*' : '' }}</div>
                        <div class="bar-track"><div class="bar-fill alt" style="width:{{ round($r['per_stay'] / $maxPerStay * 100) }}%"></div></div>
                        <div class="val">{{ $money($r['per_stay']) }}</div>
                    </div>
                @endforeach
            </div>
        </div>

        @php $cur = $rows->last(); @endphp
        <div class="card" style="margin-top:14px;">
            <h3>Mes a mes</h3>
            @if ($cur && $cur['partial'] && $cur['base_all'] !== null)
                @php $prevRow = $rows->count() > 1 ? $rows[$rows->count() - 2] : null; @endphp
                <div class="mm-note">
                    <b>¿Cómo va {{ mb_strtolower($full($cur['month'])) }}?</b>
                    Del 1 al {{ $cur['last_day']->format('d') }} lleva <b>{{ $money($cur['all']) }}</b> en extras.
                    Los mismos días de {{ mb_strtolower($cur['compared_to']->locale('es')->isoFormat('MMMM')) }} (1 al {{ $cur['compared_to']->format('d') }}) sumaron <b>{{ $money($cur['base_all']) }}</b>:
                    {!! $delta($cur['change_all']) !!}.
                    @if ($prevRow)
                        Ojo: {{ mb_strtolower($full($prevRow['month'])) }} completo sumó {{ $money($prevRow['all']) }}; se compara solo hasta el mismo día porque el mes en curso todavía no termina.
                    @endif
                </div>
            @endif
            <div style="overflow-x:auto;">
            <table class="chart-table mm-table">
                <thead><tr>
                    <th style="text-align:left;">Mes</th>
                    <th>Estadías</th>
                    <th><span class="xk-sw" style="background:#ff7918;"></span> Extras</th>
                    <th><span class="xk-sw" style="background:#3b82f6;"></span> Extras core</th>
                    <th>Total extras</th>
                    <th>Total por estadía</th>
                    <th>Comparado con el mes anterior</th>
                    <th class="mm-dmg-h">Daños <span class="mm-sub" style="display:inline;">(aparte)</span></th>
                </tr></thead>
                <tbody>
                @foreach ($rows as $r)
                    <tr @class(['mm-cur' => $r['partial']])>
                        <td style="text-align:left;">{{ $full($r['month']) }}@if ($r['partial'])<span class="mm-sub">del 1 al {{ $r['last_day']->format('d/m') }}, va en curso</span>@endif</td>
                        <td class="v">{{ $r['stays'] }}</td>
                        <td class="v">{{ $money($r['extras']) }}</td>
                        <td class="v">{{ $money($r['core']) }}</td>
                        <td class="v"><b>{{ $money($r['all']) }}</b></td>
                        <td class="v">{{ $money($r['all_per_stay']) }}</td>
                        <td class="v">
                            @if ($r['base_all'] === null)
                                <span style="color:#9ca3af;">primer mes</span>
                            @else
                                {!! $delta($r['change_all']) !!}
                                <span class="mm-sub">antes {{ $money($r['base_all']) }}{{ $r['compared_to'] ? ' (1 al '.$r['compared_to']->format('d/m').')' : '' }}</span>
                            @endif
                        </td>
                        <td class="v mm-dmg">{{ ($r['damages'] ?? 0) > 0 ? $money($r['damages']) : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            <p class="legend" style="margin-top:10px;"><b>Total extras</b> = extras + extras core. <b>Total por estadía</b> = total extras ÷ estadías: sirve para comparar meses con distinta cantidad de clientes. <b>Comparado con el mes anterior</b>: cuánto subió o bajó el total de extras; debajo, cuánto sumó el mes anterior. <b>Daños</b>: cobros por reparaciones o daños (por ejemplo $300.000 el 31-oct). Se muestran aparte porque no son venta de extras: no se suman al total ni a la comparación. Meses de planilla: lo anotado por recepción; meses del sistema: reservas con su pago completo.</p>
        </div>
        <style>
            .mm-note { background:#eff6ff; border:1px solid #bfdbfe; border-radius:10px; padding:10px 14px; font-size:13.5px; color:#1f2937; line-height:1.55; margin-bottom:12px; }
            .mm-table { min-width:820px; }
            .mm-table th { font-size:10.5px; text-transform:uppercase; letter-spacing:.03em; color:#6b7280; font-weight:600; text-align:right; padding:6px; border-bottom:1px solid #e5e7eb; white-space:nowrap; }
            .mm-table td { padding:8px 6px; vertical-align:top; }
            .mm-sub { display:block; font-size:11px; color:#9ca3af; font-family:inherit; }
            .mm-cur td { background:#f9fafb; }
            .mm-table th.mm-dmg-h, .mm-table td.mm-dmg { border-left:1px dashed #e5e7eb; color:#6b7280; }
        </style>

        @if ($system->isNotEmpty())
            <div class="card" style="margin-top:14px;">
                <h3>Extras vendidos por el sistema (aparte de las planillas)</h3>
                <table class="chart-table">
                    <thead><tr><th style="text-align:left;">Mes</th><th style="text-align:right;">Estadías</th><th style="text-align:right;">Extras</th><th style="text-align:right;">Extras por estadía</th></tr></thead>
                    <tbody>
                    @foreach ($system as $m)
                        <tr>
                            <td>{{ ucfirst(\Carbon\Carbon::parse($m['month'].'-01')->locale('es')->isoFormat('MMMM YYYY')) }}</td>
                            <td class="v">{{ $m['stays'] }}</td>
                            <td class="v">{{ $money($m['extras']) }}</td>
                            <td class="v">{{ $money($m['stays'] ? round($m['extras'] / $m['stays']) : 0) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="legend" style="margin-top:8px;">Reservas del sistema con su pago completo. No se suman a las planillas de la tabla de arriba porque un mismo mes puede tener ventas en ambos lados.</p>
            </div>
        @endif
    @endif
@endsection
