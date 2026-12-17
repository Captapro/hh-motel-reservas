@include('aseo._control-head', ['title' => 'Aseo '.$room->name])
@use('App\Support\AseoFormat', 'F')
    <h1><a href="{{ route('aseo.control.rooms', request()->only(['periodo', 'desde', 'hasta'])) }}">Por Playroom /</a> {{ $room->name }} <span class="muted" style="font-size:13px;font-weight:400;">{{ $room->category?->name }}</span></h1>
    <p class="sub">Historial del Playroom: cada salida con su aseo y las inspecciones de la ronda, del más nuevo al más antiguo.</p>

    <div class="bar-row">
        @include('aseo._control-period', ['routeName' => 'aseo.control.room', 'routeParams' => ['room' => $room]])
        <form class="filters" method="GET" onsubmit="location.href=this.r.value+location.search.replace(/[?&]formato=[^&]*/,''); return false;">
            <select name="r">
                @foreach ($rooms as $r)<option value="{{ route('aseo.control.room', $r) }}" @selected($r->id === $room->id)>{{ $r->name }}</option>@endforeach
            </select>
            <button type="submit">Ir</button>
        </form>
        <a class="btn ghost" href="{{ route('aseo.control.room', ['room' => $room] + request()->except('formato') + ['formato' => 'csv']) }}">Descargar Excel (CSV)</a>
    </div>

    <div class="cards">
        <div class="card"><div class="label">Salidas</div><div class="value">{{ $summary['exits'] }}</div></div>
        <div class="card"><div class="label">Con registro</div><div class="value">{{ $summary['record_rate'] === null ? '—' : $summary['record_rate'].'%' }}</div><div class="hint">{{ $summary['no_record'] }} sin registro de mucama</div></div>
        <div class="card"><div class="label">Tiempo promedio</div><div class="value">{{ F::minutes($summary['avg']) }}</div><div class="hint">categoría: {{ F::minutes($categoryAvg) }}</div></div>
        <div class="card"><div class="label">Espera promedio</div><div class="value">{{ F::minutes($summary['avg_wait']) }}</div><div class="hint">salida → inicio de aseo</div></div>
        <div class="card"><div class="label">Lentos</div><div class="value">{{ $summary['slow'] }}</div></div>
        <div class="card"><div class="label">Mantención</div><div class="value" style="font-size:15px;{{ $room->latestInspection?->hasPendingFailure() ? 'color:#f3b8b8' : '' }}">{{ $room->latestInspection ? ($room->latestInspection->needs_maintenance ? 'Con falla' : 'Sin fallas') : 'Sin inspección' }}</div><div class="hint">última inspección {{ F::at($room->latestInspection?->created_at) }}</div></div>
    </div>

    @if ($byStaff->isNotEmpty())
        <div class="panel">
            <h3>Quién lo limpia</h3>
            <table>
                <tr><th>Mucama</th><th class="n">Aseos</th><th class="n">Promedio</th><th class="n">vs categoría</th><th style="width:40%"></th></tr>
                @php $maxCount = $byStaff->max('count'); @endphp
                @foreach ($byStaff as $name => $s)
                    <tr>
                        <td>{{ $name }}</td>
                        <td class="n">{{ $s['count'] }}</td>
                        <td class="n">{{ F::minutes($s['avg']) }}</td>
                        <td class="n">{!! F::delta($s['avg'] !== null && $categoryAvg ? $s['avg'] - $categoryAvg : null) !!}</td>
                        <td><div class="barline" style="width:{{ round($s['count'] / max(1, $maxCount) * 100) }}%"></div></td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    <div class="panel">
        <h3>Historial</h3>
        @if ($timeline->isEmpty())
            <div class="empty">Sin salidas ni inspecciones en este período.</div>
        @else
            <table>
                <tr><th>Fecha</th><th>Qué</th><th>Mucama / quién</th><th>Aseo</th><th class="n">Min</th><th class="n">vs prom.</th><th class="n">Espera</th><th>Listo por</th><th>Estado</th><th>Detalle</th></tr>
                @foreach ($timeline as $e)
                    @if ($e['type'] === 'aseo')
                        @php $r = $e['row']; @endphp
                        <tr>
                            <td style="white-space:nowrap;">{{ F::at($e['at']) }}</td>
                            <td>@if ($r['booking'])Salida <a href="{{ route('reservations.show', $r['booking']->code) }}">{{ $r['booking']->code }}</a>@else<span class="muted">Aseo sin salida</span>@endif</td>
                            <td>
                                @if ($r['cleaning']?->staff)<a href="{{ route('aseo.control.staff_show', $r['cleaning']->staff) }}">{{ $r['staff_name'] }}</a>
                                @elseif ($r['staff_name']){{ $r['staff_name'] }} <span class="muted">(recepción)</span>
                                @else<span class="muted">—</span>@endif
                            </td>
                            <td style="white-space:nowrap;">{{ $r['cleaning'] ? F::time($r['cleaning']->started_at).' → '.F::time($r['cleaning']->finished_at) : '—' }}</td>
                            <td class="n">{{ $r['minutes'] ?? '—' }}</td>
                            <td class="n">{!! F::delta($r['delta']) !!}</td>
                            <td class="n">{{ $r['wait'] === null ? '—' : ($r['wait'] < 0 ? 'antes' : $r['wait']) }}</td>
                            <td style="white-space:nowrap;">{{ $r['ready_by'] ?? '' }}@if ($r['ready_at']) <span class="muted">{{ F::time($r['ready_at']) }}</span>@endif</td>
                            <td>@include('aseo._control-row-status', ['r' => $r])</td>
                            <td style="font-size:12px;max-width:260px;">
                                @if ($r['photos'])<div class="hh-thumbs">@foreach ($r['cleaning']->photos as $photo)<a href="{{ route('mucamas.cleanings.photo', $photo) }}" data-foto><img src="{{ route('mucamas.cleanings.photo', $photo) }}" alt="Foto del aseo" loading="lazy"></a>@endforeach</div>@endif
                                {{ $r['notes'] }}
                            </td>
                        </tr>
                    @else
                        @php $i = $e['inspection']; @endphp
                        <tr class="insp-row">
                            <td style="white-space:nowrap;">{{ F::at($e['at']) }}</td>
                            <td>🔎 Inspección{{ $i->shift ? ' · '.$i->shift : '' }}</td>
                            <td>{{ $i->inspected_by }}</td>
                            <td colspan="5"></td>
                            <td>@if ($i->needs_maintenance && $i->resolved_at)<span class="tag t-ok" title="{{ $i->resolved_by }}{{ $i->resolved_note ? ': '.$i->resolved_note : '' }}">Falla corregida</span>@elseif ($i->needs_maintenance)<span class="tag t-bad">Con falla</span>@else<span class="tag t-ok">Sin fallas</span>@endif</td>
                            <td style="font-size:12px;max-width:260px;">{{ collect([$i->defects, $i->notes])->filter()->implode(' · ') }}</td>
                        </tr>
                    @endif
                @endforeach
            </table>
        @endif
    </div>
</div>
@include('partials.photo-viewer')
</body>
</html>
