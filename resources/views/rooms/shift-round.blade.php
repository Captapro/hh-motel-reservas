<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="light">
    @include('partials.pwa-head', ['appName' => 'HH Ronda', 'manifest' => 'manifest-ronda.webmanifest'])
    <title>Ronda de turno — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme:light; }
        * { box-sizing:border-box; }
        body { background:#f4f4f2; color:#1f2937; font-family:-apple-system,'Segoe UI',sans-serif; margin:0; }
        .page-inner { max-width:1100px; margin:0 auto; padding:18px 16px 50px; }
        .rd-title { font-size:24px; margin:4px 0 2px; letter-spacing:-.02em; color:#1f2937; }
        .rd-lead { margin:0 0 14px; color:#6b7280; font-size:14px; }
        .rd-banner { padding:11px 14px; border-radius:10px; margin-bottom:12px; font-size:14px; font-weight:600; background:#fff3e6; border:1px solid #ff7918; color:#9a3412; }
        .rd-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:8px; }
        @media (max-width:480px) { .rd-stats { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        .rd-stat { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:10px 12px; }
        .rd-stat b { display:block; font-size:21px; color:#1f2937; }
        .rd-stat span { font-size:11.5px; color:#6b7280; }
        .rd-bar { height:8px; background:#e5e7eb; border-radius:20px; margin:10px 0 12px; overflow:hidden; }
        .rd-bar i { display:block; height:100%; background:#ff7918; border-radius:20px; }
        a.rd-scan { display:flex; align-items:center; justify-content:center; min-height:52px; border-radius:11px; background:#ff7918; color:#21170e !important; font-size:16px; font-weight:800; text-decoration:none; }
        .rd-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:9px; }
        .rd-card { display:flex; justify-content:space-between; align-items:center; gap:10px; background:#f7f7f5; border:1px solid #e5e7eb; border-radius:14px; padding:12px 14px; color:inherit; text-decoration:none; }
        a.rd-card:hover { border-color:#ff7918; }
        .rd-card.aseo-urgent { border:2px solid #ff7918; }
        .rd-card.aseo-high { border:2px solid #ffb379; }
        .rd-name { font-size:16px; font-weight:800; color:#1f2937; }
        .rd-meta { font-size:12.5px; color:#4b5563; }
        .rd-go { flex:none; color:#c2410c; font-size:13px; font-weight:700; }
        .rd-tag { display:inline-block; margin-top:3px; padding:2px 9px; border-radius:999px; font-size:11.5px; font-weight:800; }
        .rd-tag.aseo-urgent, .rd-tag.aseo-high { background:#ff7918; color:#21170e; }
        .rd-tag.aseo-mid { background:#a8530f; color:#fff; }
        .rd-tag.aseo-info { background:#0a5cff; color:#fff; }
        .rd-warn { flex:none; color:#c2410c; font-size:12px; font-weight:700; }
        .rd-detail { grid-column:1 / -1; background:#f7f7f5; border:1px solid #e5e7eb; border-radius:14px; padding:0; }
        .rd-detail.has-fail { border-color:#fdba74; background:#fff7ed; }
        .rd-detail summary { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:12px 14px; cursor:pointer; list-style:none; }
        .rd-detail summary::-webkit-details-marker { display:none; }
        .rd-detail-body { padding:2px 14px 14px; border-top:1px solid #e5e7eb; }
        .rd-sub { font-size:11.5px; font-weight:800; text-transform:uppercase; letter-spacing:.05em; color:#6b7280; margin:10px 0 4px; }
        .rd-fails { margin:0; padding-left:18px; color:#9a3412; font-size:14px; }
        .rd-text { margin:0; font-size:14px; color:#1f2937; white-space:pre-line; }
        .rd-photos { display:flex; flex-wrap:wrap; gap:8px; }
        .rd-photos img { width:110px; height:110px; object-fit:cover; border-radius:10px; border:1px solid #d1d5db; }
        .rd-empty { grid-column:1 / -1; color:#6b7280; font-size:14px; padding:4px; margin:0; }
    </style>
    @include('partials.module-styles')
</head>
@include('partials.navbar')
<div class="page-inner">
    @if ($desk)
        @include('partials.aseo-tabs')
    @endif
    <h1 class="rd-title">Ronda de turno</h1>
    <p class="rd-lead">Al empezar tu turno: confirma ocupadas, sucias o en aseo y limpias; recorre cada Playroom lista y deja la pauta al día (si le falta algo, márcalo como falla y queda en Mantención); revisa lo que dejó el turno anterior y resuelve las novedades pendientes.</p>
    @if (auth()->user()?->isAdministrador())
        <form method="POST" action="{{ route('shift_round.heaters') }}" style="margin:0 0 12px;font-size:13px;color:#4b5563;">
            @csrf
            <input type="hidden" name="on" value="{{ $heatersOn ? 0 : 1 }}">
            Estufa en la pauta: <b>{{ $heatersOn ? 'se revisa (invierno)' : 'no se revisa (fuera de temporada)' }}</b>
            <button type="submit" style="margin-left:6px;border:1px solid #d1d5db;background:#fff;border-radius:7px;padding:4px 10px;font-size:12.5px;cursor:pointer;">{{ $heatersOn ? 'Quitar estufa' : 'Volver a revisar estufa' }}</button>
        </form>
    @endif

    @if (session('status'))
        <div class="rd-banner">{{ session('status') }}</div>
    @endif

    @if ($desk)
        @include('rooms._round-log', ['rounds' => $rounds])
        <h2 style="font-size:15px; margin:18px 0 10px;">Estado actual · tu ronda</h2>
    @endif

    <div class="rd-stats">
        <div class="rd-stat"><b>{{ $occupied->count() }}</b><span>ocupadas</span></div>
        <div class="rd-stat"><b>{{ $done->count() }} de {{ $total }}</b><span>{{ $perShift ? 'revisadas en tu turno' : 'revisadas hoy' }}</span></div>
        <div class="rd-stat"><b>{{ $pendingTotal }}</b><span>por revisar</span></div>
        <div class="rd-stat"><b>{{ $aseo->count() }}</b><span>en aseo</span></div>
    </div>
    <div class="rd-bar"><i style="width:{{ $total > 0 ? round($done->count() / $total * 100) : 0 }}%;"></i></div>

    <a class="rd-scan" href="{{ route('shift_round.scan') }}?ronda=1">Escanear QR del Playroom</a>
    <div style="height:12px;"></div>
    @include('shifts._previous-shift', ['previous' => $previous, 'openNotes' => $openNotes, 'resolvable' => true])

    <section class="mod mod-blue">
        <div class="mod-h"><span>Ocupadas</span><b>{{ $occupied->count() }}</b></div>
        <div class="mod-b rd-grid">
    @forelse ($occupied as $entry)
        <div class="rd-card">
            <div>
                <div class="rd-name">{{ $entry['room']->name }}</div>
                <div class="rd-meta">{{ $entry['room']->category->name }}@if ($entry['status']['occupancy'] === 'ocupada' && $entry['status']['eta_minutes'] !== null && $entry['status']['eta_minutes'] >= 0) · libera en {{ \App\Support\TimeFormat::minutes($entry['status']['eta_minutes']) }}@endif</div>
            </div>
        </div>
    @empty
        <p class="rd-empty">Ninguna ocupada ahora.</p>
    @endforelse
    </div>
    </section>

    @if ($upcoming->isNotEmpty())
        <section class="mod mod-orange">
            <div class="mod-h"><span>Próximas a llegar</span><b>{{ $upcoming->count() }}</b></div>
            <div class="mod-b rd-grid">
        @foreach ($upcoming as $entry)
            @php
                $room = $entry['room'];
                $priority = \App\Support\AseoPriority::for($entry['status']['next_booking']->starts_at);
                $isDone = $done->contains('id', $room->id);
            @endphp
            <a class="rd-card {{ $priority['class'] }}" href="{{ route('rooms.qr.show', $room) }}?ronda=1">
                <div>
                    <div class="rd-name">{{ $room->name }}</div>
                    <span class="rd-tag {{ $priority['class'] }}">{{ $priority['text'] }}</span>
                </div>
                <span class="{{ $isDone ? 'rd-meta' : 'rd-go' }}">{{ $isDone ? 'Revisada ✓' : 'Ir al Playroom →' }}</span>
            </a>
        @endforeach
        </div>
        </section>
    @endif

    <section class="mod mod-amber">
        <div class="mod-h"><span>En aseo</span><b>{{ $aseo->count() }}</b></div>
        <div class="mod-b rd-grid">
    @forelse ($aseo as $entry)
        @php
            $next = $entry['status']['next_booking'];
            $priority = $next ? \App\Support\AseoPriority::for($next->starts_at) : null;
        @endphp
        <div class="rd-card {{ $priority['class'] ?? '' }}">
            <div>
                <div class="rd-name">{{ $entry['room']->name }}</div>
                @if ($priority)<span class="rd-tag {{ $priority['class'] }}">{{ $priority['text'] }}</span>@endif
                <div class="rd-meta">{{ $entry['room']->aseo_reported_at ? 'Aseo terminado, falta confirmar' : 'Sin levantamiento hasta que quede lista' }}</div>
            </div>
        </div>
    @empty
        <p class="rd-empty">Ninguna en aseo.</p>
    @endforelse
    </div>
    </section>

    <section class="mod mod-dark">
        <div class="mod-h"><span>Por revisar</span><b>{{ $pending->count() }}</b></div>
        <div class="mod-b rd-grid">
    @forelse ($pending as $room)
        <a class="rd-card" href="{{ route('rooms.qr.show', $room) }}?ronda=1">
            <div>
                <div class="rd-name">{{ $room->name }}</div>
                <div class="rd-meta">{{ $room->category->name }}</div>
            </div>
            <span class="rd-go">Ir al Playroom →</span>
        </a>
    @empty
        <p class="rd-empty">{{ $total > 0 ? 'No queda ninguna otra por revisar hoy.' : 'No hay Playrooms listas en este momento.' }}</p>
    @endforelse
    </div>
    </section>

    <section class="mod mod-gray">
        <div class="mod-h"><span>Fuera de servicio</span><b>{{ $out->count() }}</b></div>
        <div class="mod-b rd-grid">
    @forelse ($out as $entry)
        <div class="rd-card">
            <div>
                <div class="rd-name">{{ $entry['room']->name }}</div>
                <div class="rd-meta">{{ \App\Services\Rooms\RoomClosingLog::STATUS_LABELS[$entry['room']->operational_status] }}@if ($entry['room']->operational_note) · {{ $entry['room']->operational_note }}@endif</div>
            </div>
        </div>
    @empty
        <p class="rd-empty">Ninguna fuera de servicio.</p>
    @endforelse
    </div>
    </section>

    @if ($done->isNotEmpty())
        <section class="mod">
            <div class="mod-h"><span>{{ $perShift ? 'Ya revisadas en tu turno' : 'Ya revisadas hoy' }}</span><b>{{ $done->count() }}</b></div>
            <div class="mod-b rd-grid">
        @foreach ($done as $room)
            @php
                $insp = $room->latestInspection;
                $labels = \App\Models\RoomInspection::activeItems();
                $check = $insp->checklist ?? [];
                $fails = collect($labels)->filter(fn ($l, $k) => ($check[$k] ?? 'ok') === 'falla')->values();
                $fails = $insp->failedItems();
                $failFurniture = collect();
                $totalItems = count($labels);
                $failCount = $fails->count();
            @endphp
            <details class="rd-detail {{ $insp->needs_maintenance ? 'has-fail' : '' }}">
                <summary>
                    <div>
                        <div class="rd-name">{{ $room->name }}</div>
                        <div class="rd-meta">{{ $insp->created_at->timezone('America/Santiago')->format('H:i') }} · {{ $insp->inspected_by }}@if ($insp->shift) · {{ $insp->shift }}@endif</div>
                    </div>
                    @if ($insp->needs_maintenance && $insp->resolved_at)
                        <span class="rd-meta">✓ Falla corregida por {{ $insp->resolved_by }} · ver detalle</span>
                    @elseif ($insp->needs_maintenance)
                        <span class="rd-warn">⚠ {{ $failCount }} con falla · ver detalle</span>
                    @else
                        <span class="rd-meta">✓ Todo en orden · ver detalle</span>
                    @endif
                </summary>
                <div class="rd-detail-body">
                    <p class="rd-meta" style="margin:0 0 8px;"><b>{{ $totalItems - $failCount }}</b> de {{ $totalItems }} puntos en orden.</p>
                    @if ($failCount > 0)
                        <div class="rd-sub">Con falla</div>
                        <ul class="rd-fails">
                            @foreach ($fails as $l)<li>{{ $l }}</li>@endforeach
                            @foreach ($failFurniture as $n)<li>{{ $n }} (mobiliario)</li>@endforeach
                        </ul>
                    @endif
                    @if ($insp->defects)
                        <div class="rd-sub">Desperfectos encontrados</div>
                        <p class="rd-text">{{ $insp->defects }}</p>
                    @endif
                    @if ($insp->notes)
                        <div class="rd-sub">Observaciones</div>
                        <p class="rd-text">{{ $insp->notes }}</p>
                    @endif
                    @if (! empty($insp->photos))
                        <div class="rd-sub">Fotos del levantamiento ({{ count($insp->photos) }})</div>
                        <div class="rd-photos hh-thumbs">
                            @foreach ($insp->photos as $i => $photo)
                                <a href="{{ route('rooms.inspections.photo', [$insp, $i]) }}" data-foto><img src="{{ route('rooms.inspections.photo', [$insp, $i]) }}" alt="Foto {{ $i + 1 }}" loading="lazy"></a>
                            @endforeach
                        </div>
                    @endif
                    <a class="rd-go" href="{{ route('rooms.qr.show', $room) }}?ronda=1" style="display:inline-block; margin-top:10px;">Volver a revisar este Playroom →</a>
                </div>
            </details>
        @endforeach
        </div>
        </section>
    @endif
</div>
@include('partials.thumb-viewer')
</body>
</html>
