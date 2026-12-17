<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Insumos faltantes — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        * { box-sizing:border-box; }
        body { background:#f4f4f2; color:#1f2937; font-family:-apple-system,'Segoe UI',sans-serif; margin:0; }
        .page-inner { max-width:1100px; margin:0 auto; padding:18px 16px 50px; }
        h1 { font-size:22px; margin:0 0 4px; color:#1f2937; }
        .lead { margin:0 0 16px; color:#6b7280; font-size:14px; }
        h2 { font-size:12px; text-transform:uppercase; letter-spacing:.05em; color:#6b7280; margin:22px 0 8px; }
        .box { background:#fff; border:1px solid #e5e7eb; border-radius:12px; overflow-x:auto; }
        table { width:100%; border-collapse:collapse; font-size:13.5px; }
        th { text-align:left; font-size:11px; text-transform:uppercase; color:#6b7280; padding:9px 12px; }
        td { padding:10px 12px; border-top:1px solid #f0f0f0; vertical-align:top; color:#1f2937; }
        td button { border:0; background:#ff7918; color:#21170e; font-weight:800; border-radius:7px; padding:7px 12px; font-size:13px; cursor:pointer; white-space:nowrap; }
        .empty { padding:16px; margin:0; color:#6b7280; font-size:14px; }
        .banner { padding:11px 14px; border-radius:10px; margin-bottom:12px; font-size:14px; font-weight:600; background:#fff3e6; border:1px solid #ff7918; color:#9a3412; }
    </style>
</head>
<body>
@include('partials.navbar')
@php $tz = 'America/Santiago'; @endphp
<div class="page-inner">
    @include('partials.aseo-tabs')
    @if (session('status'))<div class="banner">{{ session('status') }}</div>@endif
    <h1>Insumos faltantes</h1>
    <p class="lead">Lo que las mucamas marcaron como faltante y por lo que no pudieron corregir una falla de mantención.</p>

    <h2>Por reponer · {{ $pending->count() }}</h2>
    <div class="box">
        @if ($pending->isEmpty())
            <p class="empty">No hay insumos pendientes.</p>
        @else
            <table>
                <tr><th>Fecha</th><th>Playroom</th><th>Falta</th><th>Nota</th><th>Reportó</th><th></th></tr>
                @foreach ($pending as $s)
                    <tr>
                        <td style="white-space:nowrap;">{{ $s->created_at->timezone($tz)->format('d-m H:i') }}</td>
                        <td><b>{{ $s->room->name }}</b></td>
                        <td>{{ $s->summary() }}</td>
                        <td>{{ $s->note }}</td>
                        <td>{{ $s->reported_by }}</td>
                        <td><form method="POST" action="{{ route('aseo.supplies.resolve', $s) }}">@csrf<button type="submit">Ya se repuso</button></form></td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>

    <h2>Repuestos en los últimos 30 días · {{ $resolved->count() }}</h2>
    <div class="box">
        @if ($resolved->isEmpty())
            <p class="empty">Todavía nada.</p>
        @else
            <table>
                <tr><th>Reportado</th><th>Playroom</th><th>Faltaba</th><th>Reportó</th><th>Repuesto</th></tr>
                @foreach ($resolved as $s)
                    <tr>
                        <td style="white-space:nowrap;">{{ $s->created_at->timezone($tz)->format('d-m H:i') }}</td>
                        <td><b>{{ $s->room->name }}</b></td>
                        <td>{{ $s->summary() }}</td>
                        <td>{{ $s->reported_by }}</td>
                        <td>{{ $s->resolved_at->timezone($tz)->format('d-m H:i') }} · {{ $s->resolved_by }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>
</div>
</body>
</html>
