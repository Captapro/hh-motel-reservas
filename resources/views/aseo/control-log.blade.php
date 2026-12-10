@include('aseo._control-head', ['title' => 'Registro de aseos'])
@use('App\Support\AseoFormat', 'F')
    <h1>Registro de aseos</h1>
    <p class="sub">Cada salida de cliente con su aseo: quién lo hizo (escaneo de la mucama en el QR), cuánto tardó, cuánto esperó el Playroom y quién lo dio por listo.</p>

    <div class="bar-row">
        @include('aseo._control-period', ['routeName' => 'aseo.control.log'])
    </div>
    <form class="filters" method="GET" action="{{ route('aseo.control.log') }}" style="margin-bottom:18px;">
        @foreach (request()->only(['periodo', 'desde', 'hasta']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <select name="playroom">
            <option value="">Todos los Playrooms</option>
            @foreach ($rooms as $room)<option value="{{ $room->id }}" @selected(request('playroom') == $room->id)>{{ $room->name }}</option>@endforeach
        </select>
        <select name="mucama">
            <option value="">Todas las mucamas</option>
            @foreach ($staff as $s)<option value="{{ $s->id }}" @selected(request('mucama') == $s->id)>{{ $s->name }}{{ $s->is_active ? '' : ' (inactiva)' }}</option>@endforeach
        </select>
        <select name="solo">
            <option value="">Todos</option>
            <option value="sin_registro" @selected(request('solo') === 'sin_registro')>Solo sin registro de mucama</option>
            <option value="lentos" @selected(request('solo') === 'lentos')>Solo lentos</option>
        </select>
        <button type="submit">Filtrar</button>
        <a class="btn ghost" href="{{ route('aseo.control.log', request()->except('formato') + ['formato' => 'csv']) }}">Descargar Excel (CSV)</a>
    </form>

    <div class="cards">
        <div class="card"><div class="label">Salidas</div><div class="value">{{ $summary['exits'] }}</div></div>
        <div class="card"><div class="label">Aseos registrados</div><div class="value">{{ $summary['cleanings'] }}</div><div class="hint">escaneados por mucamas</div></div>
        <div class="card"><div class="label">Con registro</div><div class="value">{{ $summary['record_rate'] === null ? '—' : $summary['record_rate'].'%' }}</div><div class="hint">salidas con aseo escaneado</div></div>
        <div class="card"><div class="label">Sin registro</div><div class="value" style="{{ $summary['no_record'] ? 'color:#f3b8b8' : '' }}">{{ $summary['no_record'] }}</div><div class="hint">dadas por listas sin escaneo</div></div>
        <div class="card"><div class="label">Tiempo promedio</div><div class="value">{{ F::minutes($summary['avg']) }}</div></div>
        <div class="card"><div class="label">Espera promedio</div><div class="value">{{ F::minutes($summary['avg_wait']) }}</div><div class="hint">salida → inicio de aseo</div></div>
        <div class="card"><div class="label">Lentos</div><div class="value">{{ $summary['slow'] }}</div><div class="hint">30 % sobre el promedio</div></div>
    </div>

    <div class="panel">
        @include('aseo._control-table', ['rows' => $rows])
    </div>
</div>
</body>
</html>
