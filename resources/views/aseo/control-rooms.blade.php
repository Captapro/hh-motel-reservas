@include('aseo._control-head', ['title' => 'Aseo por Playroom'])
@use('App\Support\AseoFormat', 'F')
    <h1>Aseo por Playroom</h1>
    <p class="sub">Cómo se está atendiendo cada Playroom. Toca uno para ver su historial completo: cada salida, quién la limpió y las fallas de mantención.</p>
    <div class="bar-row">
        @include('aseo._control-period', ['routeName' => 'aseo.control.rooms'])
    </div>

    <div class="panel">
        <table>
            <tr>
                <th>Playroom</th><th class="n">Salidas</th><th class="n">Aseos registrados</th><th class="n">Con registro</th>
                <th class="n">Promedio</th><th class="n" title="Promedio del equipo en la categoría (últimos 90 días)">Prom. categoría</th>
                <th class="n">Espera prom.</th><th class="n">Lentos</th><th>Más lo limpia</th><th>Último aseo</th><th>Mantención</th>
            </tr>
            @foreach ($entries as $e)
                @php $s = $e['summary']; $catAvg = $averages[$e['room']->room_category_id] ?? null; @endphp
                <tr>
                    <td><a href="{{ route('aseo.control.room', ['room' => $e['room']] + request()->only(['periodo', 'desde', 'hasta'])) }}">{{ $e['room']->name }}</a> <span class="muted" style="font-size:11px;">{{ $e['room']->category?->name }}</span></td>
                    <td class="n">{{ $s['exits'] }}</td>
                    <td class="n">{{ $s['cleanings'] }}</td>
                    <td class="n">
                        @if ($s['record_rate'] === null) <span class="muted">—</span>
                        @else <span class="{{ $s['record_rate'] < 80 ? 'slow' : '' }}">{{ $s['record_rate'] }}%</span>@endif
                    </td>
                    <td class="n">{{ F::minutes($s['avg']) }}</td>
                    <td class="n muted">{{ F::minutes($catAvg) }}</td>
                    <td class="n">{{ F::minutes($s['avg_wait']) }}</td>
                    <td class="n">{{ $s['slow'] ?: '' }}</td>
                    <td>{{ $e['top_staff'] ?? '—' }}@if ($e['top_count']) <span class="muted">({{ $e['top_count'] }})</span>@endif</td>
                    <td style="white-space:nowrap;">@if ($e['last']){{ $e['last']['staff_name'] }} <span class="muted">{{ F::at($e['last']['at']) }}</span>@else<span class="muted">—</span>@endif</td>
                    <td>@if ($e['maintenance'])<a class="tag t-bad" href="{{ route('rooms.inspections.panel') }}" style="color:#f3b8b8;">Con falla</a>@endif</td>
                </tr>
            @endforeach
        </table>
    </div>
</div>
</body>
</html>
