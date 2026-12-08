<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <title>Rendimiento de aseo — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, "Segoe UI", sans-serif; margin: 0; }
        .page-inner { max-width: none; margin: 0; padding: 24px 24px 60px; }
        h1 { font-size: 19px; margin:0 0 2px; }
        .sub { color:#999; font-size: 13px; margin: 0 0 18px; }
        .period-tabs { display:flex; gap:6px; margin-bottom:20px; flex-wrap:wrap; }
        .period-tabs a { color:#aaa; text-decoration:none; font-size:12.5px; padding:7px 14px; border-radius:7px; background:#1c1c1c; border:1px solid #333; }
        .period-tabs a.active { background:#2a1420; border-color:#ff7918; color:#ff7918; }
        .cards { display:grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap:12px; margin-bottom:24px; }
        .card { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:14px 16px; }
        .card .label { font-size:11px; color:#999; text-transform:uppercase; letter-spacing:.04em; margin-bottom:6px; }
        .card .value { font-size:24px; font-family: ui-monospace, monospace; font-weight:600; }
        .grid2 { display:grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap:16px; }
        .panel { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:16px 18px; margin-bottom:16px; }
        .panel h3 { font-size:12px; text-transform:uppercase; letter-spacing:.04em; color:#999; margin:0 0 10px; }
        table { width:100%; border-collapse:collapse; font-size:13.5px; }
        th { text-align:left; color:#888; font-size:10.5px; font-weight:500; text-transform:uppercase; padding:6px 10px; border-bottom:1px solid #333; }
        td { padding:8px 10px; border-bottom:1px solid #262626; }
        th.n, td.n { text-align:right; font-family: ui-monospace, monospace; }
        .bar { height:8px; background:#ff7918; border-radius:4px; min-width:2px; }
        .empty { color:#666; font-size:13.5px; }
    </style>
</head>
<body>
@include('partials.navbar')
<div class="page-inner">
    @include('partials.aseo-tabs')
    <h1>Rendimiento de aseo</h1>
    <p class="sub">Cuántas habitaciones se limpiaron y cuánto tardó cada una. Cuenta los aseos que las mucamas empiezan y terminan en su panel.</p>

    <div class="period-tabs">
        @foreach (['hoy' => 'Hoy', 'semana' => 'Esta semana', 'mes' => 'Este mes', 'todo' => 'Todo'] as $key => $label)
            <a href="{{ route('aseo.performance', ['periodo' => $key]) }}" class="{{ $period === $key ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>

    @php $fmt = fn ($m) => $m === null ? '—' : ($m >= 60 ? intdiv($m, 60).' h '.($m % 60).' min' : $m.' min'); @endphp

    <div class="cards">
        <div class="card"><div class="label">Aseos terminados</div><div class="value">{{ $total['count'] }}</div></div>
        <div class="card"><div class="label">Tiempo promedio</div><div class="value">{{ $fmt($total['avg']) }}</div></div>
        <div class="card"><div class="label">Más rápido</div><div class="value">{{ $fmt($total['min']) }}</div></div>
        <div class="card"><div class="label">Más lento</div><div class="value">{{ $fmt($total['max']) }}</div></div>
        <div class="card"><div class="label">Tiempo total de aseo</div><div class="value">{{ $fmt($total['total']) }}</div></div>
        <div class="card"><div class="label">Sin terminar</div><div class="value">{{ $open }}</div></div>
    </div>

    @if ($team->isNotEmpty())
    <div class="panel">
        <h3>Equipo · eficiencia de cada integrante</h3>
        <table>
            <tr><th>Mucama</th><th class="n">Aseos</th><th class="n">Playrooms distintos</th><th class="n">Promedio</th><th class="n">Eficiencia</th><th class="n">Aseos por hora de turno</th><th class="n">% del turno limpiando</th></tr>
            @foreach ($team as $r)
                <tr>
                    <td>{{ $r['name'] }}</td>
                    <td class="n">{{ $r['count'] }}</td>
                    <td class="n">{{ $r['rooms'] }}</td>
                    <td class="n">{{ $fmt($r['avg']) }}</td>
                    <td class="n" style="color:{{ $r['efficiency'] === null ? '#888' : ($r['efficiency'] >= 100 ? '#6ee7b7' : '#e8a23f') }};">{{ $r['efficiency'] === null ? 'pocos datos' : $r['efficiency'].'%' }}</td>
                    <td class="n">{{ $r['per_hour'] ?? '—' }}</td>
                    <td class="n">{{ $r['busy_pct'] === null ? '—' : $r['busy_pct'].'%' }}</td>
                </tr>
            @endforeach
        </table>
        <p class="empty" style="margin:10px 0 0; line-height:1.5;">
            <strong>Eficiencia:</strong> 100% = tarda lo mismo que el equipo en el mismo tipo de Playroom; más de 100% es más rápida, menos de 100% es más lenta. Se calcula con al menos {{ \App\Http\Controllers\AseoPerformanceController::MIN_FOR_EFFICIENCY }} aseos.
            Los aseos de más de {{ $longMinutes / 60 }} horas se ignoran aquí (se olvidaron de terminar).
            «Aseos por hora» y «% del turno» usan las horas de turno registradas; sin turno registrado salen con guion.
        </p>
    </div>
    <div class="panel" style="overflow-x:auto;">
        <h3>Tiempo promedio por Playroom y por mucama</h3>
        <table>
            <tr>
                <th>Playroom</th><th>Categoría</th><th class="n">Equipo</th>
                @foreach ($matrixStaff as $st)<th class="n">{{ $st->name }}</th>@endforeach
            </tr>
            @foreach ($matrix as $row)
                <tr>
                    <td>{{ $row['room'] }}</td>
                    <td>{{ $row['category'] }}</td>
                    <td class="n">{{ $fmt($row['team_avg']) }} <small style="color:#777;">({{ $row['team_count'] }})</small></td>
                    @foreach ($matrixStaff as $st)
                        @php $cell = $row['cells'][$st->id] ?? null; @endphp
                        <td class="n" style="color:{{ $cell ? ($cell['avg'] <= $row['team_avg'] ? '#6ee7b7' : '#e8a23f') : '#555' }};">{!! $cell ? $fmt($cell['avg']).' <small style="color:#777;">('.$cell['count'].')</small>' : '—' !!}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
        <p class="empty" style="margin:10px 0 0;">Entre paréntesis, cuántos aseos de ese Playroom hizo cada una. Verde: tarda igual o menos que el equipo en ese Playroom; naranja: tarda más.</p>
    </div>
    @endif

    @if ($total['count'] === 0)
        <p class="empty">Todavía no hay aseos terminados en este período.</p>
    @else
    <div class="grid2">
        <div class="panel">
            <h3>Por categoría</h3>
            <table>
                <tr><th>Categoría</th><th class="n">Aseos</th><th class="n">Promedio</th><th class="n">Mín.</th><th class="n">Máx.</th></tr>
                @foreach ($byCategory as $name => $r)
                    <tr><td>{{ $name }}</td><td class="n">{{ $r['count'] }}</td><td class="n">{{ $fmt($r['avg']) }}</td><td class="n">{{ $fmt($r['min']) }}</td><td class="n">{{ $fmt($r['max']) }}</td></tr>
                @endforeach
            </table>
        </div>
        <div class="panel">
            <h3>Por mucama</h3>
            <table>
                <tr><th>Mucama</th><th class="n">Aseos</th><th class="n">Promedio</th><th class="n">Mín.</th><th class="n">Máx.</th></tr>
                @foreach ($byStaff as $name => $r)
                    <tr><td>{{ $name }}</td><td class="n">{{ $r['count'] }}</td><td class="n">{{ $fmt($r['avg']) }}</td><td class="n">{{ $fmt($r['min']) }}</td><td class="n">{{ $fmt($r['max']) }}</td></tr>
                @endforeach
            </table>
        </div>
        <div class="panel">
            <h3>Por día</h3>
            <table>
                <tr><th>Día</th><th class="n">Aseos</th><th class="n">Promedio</th><th class="n">Total</th></tr>
                @foreach ($byDay as $day => $r)
                    <tr><td>{{ \Carbon\Carbon::parse($day)->locale('es')->isoFormat('ddd D/M') }}</td><td class="n">{{ $r['count'] }}</td><td class="n">{{ $fmt($r['avg']) }}</td><td class="n">{{ $fmt($r['total']) }}</td></tr>
                @endforeach
            </table>
        </div>
        <div class="panel">
            <h3>A qué hora se empieza a limpiar</h3>
            @php $maxH = max($byHour->max(), 1); @endphp
            <table>
                @foreach ($byHour as $h => $n)
                    <tr><td style="width:70px;">{{ sprintf('%02d:00', $h) }}</td><td><div class="bar" style="width:{{ round($n / $maxH * 100) }}%;"></div></td><td class="n" style="width:50px;">{{ $n }}</td></tr>
                @endforeach
            </table>
        </div>
    </div>
    <div class="panel">
        <h3>Los aseos más largos</h3>
        <table>
            <tr><th>Playroom</th><th>Categoría</th><th>Mucama</th><th>Inicio</th><th class="n">Duración</th></tr>
            @foreach ($slowest as $c)
                <tr><td>{{ $c->room?->name }}</td><td>{{ $c->room?->category?->name }}</td><td>{{ $c->staff?->name }}</td><td>{{ $c->started_at->timezone('America/Santiago')->format('d/m H:i') }}</td><td class="n">{{ $fmt($c->minutes()) }}</td></tr>
            @endforeach
        </table>
    </div>
    @endif
</div>
</body>
</html>
