@include('aseo._control-head', ['title' => 'Aseo por mucama'])
@use('App\Support\AseoFormat', 'F')
    <h1>Aseo por mucama</h1>
    <p class="sub">Lo que hizo cada integrante en el período. La eficiencia compara su tiempo con el promedio del equipo en el mismo tipo de Playroom: más de 100 % es más rápida. Toca un nombre para ver su ficha.</p>
    <div class="bar-row">
        @include('aseo._control-period', ['routeName' => 'aseo.control.staff'])
    </div>

    <div class="panel">
        @if ($entries->isEmpty())
            <div class="empty">No hay mucamas registradas.</div>
        @else
        <table>
            <tr>
                <th>Mucama</th><th class="n">Aseos</th><th class="n">Playrooms</th><th class="n">Promedio</th><th class="n">Eficiencia</th>
                <th class="n">Lentos</th><th class="n" title="Aseos que quedaron abiertos (olvidó terminar)">Sin terminar</th><th class="n">Con fotos</th><th class="n">Con notas</th>
                <th class="n">Espera prom.</th><th class="n">Horas de turno</th><th class="n">% turno limpiando</th><th>Último aseo</th>
            </tr>
            @foreach ($entries as $e)
                <tr>
                    <td><a href="{{ route('aseo.control.staff_show', ['staff' => $e['staff']] + request()->only(['periodo', 'desde', 'hasta'])) }}">{{ $e['staff']->name }}</a>@unless ($e['staff']->is_active) <span class="muted">(inactiva)</span>@endunless</td>
                    <td class="n">{{ $e['count'] }}</td>
                    <td class="n">{{ $e['rooms'] }}</td>
                    <td class="n">{{ F::minutes($e['avg']) }}</td>
                    <td class="n">@if ($e['efficiency'] === null)<span class="muted">—</span>@else<span class="{{ $e['efficiency'] >= 100 ? 'fast' : 'slow' }}">{{ $e['efficiency'] }}%</span>@endif</td>
                    <td class="n">{{ $e['slow'] ?: '' }}</td>
                    <td class="n">{{ $e['forgotten'] ?: '' }}</td>
                    <td class="n">{{ $e['with_photos'] ?: '' }}</td>
                    <td class="n">{{ $e['with_notes'] ?: '' }}</td>
                    <td class="n">{{ F::minutes($e['avg_wait']) }}</td>
                    <td class="n">{{ $e['shift_minutes'] ? round($e['shift_minutes'] / 60, 1) : '—' }}</td>
                    <td class="n">{{ $e['cleaning_share'] === null ? '—' : $e['cleaning_share'].'%' }}</td>
                    <td style="white-space:nowrap;" class="muted">{{ F::at($e['last']) }}</td>
                </tr>
            @endforeach
        </table>
        @endif
    </div>
</div>
</body>
</html>
