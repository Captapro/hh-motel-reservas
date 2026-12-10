@include('aseo._control-head', ['title' => 'Aseo '.$staff->name])
@use('App\Support\AseoFormat', 'F')
    <h1><a href="{{ route('aseo.control.staff', request()->only(['periodo', 'desde', 'hasta'])) }}">Por mucama /</a> {{ $staff->name }}@unless ($staff->is_active) <span class="muted" style="font-size:13px;">(inactiva)</span>@endunless</h1>
    <p class="sub">Ficha individual: sus cifras, en qué Playrooms trabaja, cuándo y cada aseo que registró.</p>
    <div class="bar-row">
        @include('aseo._control-period', ['routeName' => 'aseo.control.staff_show', 'routeParams' => ['staff' => $staff]])
        <a class="btn ghost" href="{{ route('aseo.control.log', request()->only(['periodo', 'desde', 'hasta']) + ['mucama' => $staff->id, 'formato' => 'csv']) }}">Descargar Excel (CSV)</a>
    </div>

    <div class="cards">
        <div class="card"><div class="label">Aseos</div><div class="value">{{ $stats['count'] }}</div><div class="hint">en {{ $stats['rooms'] }} Playrooms</div></div>
        <div class="card"><div class="label">Tiempo promedio</div><div class="value">{{ F::minutes($stats['avg']) }}</div></div>
        <div class="card"><div class="label">Eficiencia</div><div class="value {{ $stats['efficiency'] === null ? '' : ($stats['efficiency'] >= 100 ? 'fast' : 'slow') }}">{{ $stats['efficiency'] === null ? '—' : $stats['efficiency'].'%' }}</div><div class="hint">vs equipo, mismo tipo de Playroom</div></div>
        <div class="card"><div class="label">Lentos</div><div class="value">{{ $stats['slow'] }}</div><div class="hint">30 % sobre el promedio</div></div>
        <div class="card"><div class="label">Sin terminar</div><div class="value">{{ $stats['forgotten'] }}</div><div class="hint">quedaron abiertos</div></div>
        <div class="card"><div class="label">Espera promedio</div><div class="value">{{ F::minutes($stats['avg_wait']) }}</div><div class="hint">salida → empieza</div></div>
        <div class="card"><div class="label">Horas de turno</div><div class="value">{{ $stats['shift_minutes'] ? round($stats['shift_minutes'] / 60, 1) : '—' }}</div><div class="hint">{{ $stats['cleaning_share'] === null ? '' : $stats['cleaning_share'].'% limpiando' }}</div></div>
        <div class="card"><div class="label">Fotos / notas</div><div class="value">{{ $stats['with_photos'] }} / {{ $stats['with_notes'] }}</div></div>
    </div>

    <div class="grid2">
        <div class="panel">
            <h3>Por Playroom</h3>
            @if ($byRoom->isEmpty())<div class="empty">Sin aseos.</div>@else
            <table>
                <tr><th>Playroom</th><th class="n">Aseos</th><th class="n">Su promedio</th><th class="n">Prom. equipo</th><th class="n">Dif.</th></tr>
                @foreach ($byRoom as $name => $g)
                    <tr>
                        <td><a href="{{ route('aseo.control.room', $g['room']) }}">{{ $name }}</a></td>
                        <td class="n">{{ $g['count'] }}</td>
                        <td class="n">{{ F::minutes($g['avg']) }}</td>
                        <td class="n muted">{{ F::minutes($g['category_avg']) }}</td>
                        <td class="n">{!! F::delta($g['avg'] !== null && $g['category_avg'] ? $g['avg'] - $g['category_avg'] : null) !!}</td>
                    </tr>
                @endforeach
            </table>
            @endif
        </div>
        <div class="panel">
            <h3>Cuándo trabaja</h3>
            @php $days = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom']; $maxDay = max(1, $byWeekday->max() ?? 1); $maxHour = max(1, $byHour->max() ?? 1); @endphp
            <table>
                @foreach ($days as $n => $d)
                    <tr><td style="width:50px;">{{ $d }}</td><td class="n" style="width:40px;">{{ $byWeekday[$n] ?? 0 }}</td><td><div class="barline" style="width:{{ round(($byWeekday[$n] ?? 0) / $maxDay * 100) }}%"></div></td></tr>
                @endforeach
            </table>
            @if ($byHour->isNotEmpty())
                <h3 style="margin-top:14px;">Por hora de inicio</h3>
                <table>
                    @foreach ($byHour as $h => $c)
                        <tr><td style="width:50px;">{{ sprintf('%02d:00', $h) }}</td><td class="n" style="width:40px;">{{ $c }}</td><td><div class="barline" style="width:{{ round($c / $maxHour * 100) }}%"></div></td></tr>
                    @endforeach
                </table>
            @endif
        </div>
    </div>

    <div class="panel">
        <h3>Sus aseos</h3>
        @include('aseo._control-table', ['rows' => $rows, 'hideStaff' => true])
    </div>
</div>
</body>
</html>
