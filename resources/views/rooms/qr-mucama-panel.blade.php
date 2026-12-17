<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="light">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @include('partials.pwa-head', ['appName' => 'HH Aseo', 'manifest' => 'manifest-aseo.webmanifest'])
    <title>Aseo — HH Motel</title>
    <style>
        :root { color-scheme:light; }
        * { box-sizing:border-box; }
        body { margin:0; background:#f4f4f2; color:#1f2937; font-family:-apple-system,'Segoe UI',sans-serif; min-height:100vh; padding-bottom:30px; }
        .top { position:sticky; top:0; z-index:5; display:flex; justify-content:space-between; align-items:center; gap:12px; padding:12px 16px; background:#111; color:#fff; font-size:14px; font-weight:700; }
        .top form { margin:0; }
        .top button { background:none; border:none; color:#ff9a4d; font:inherit; font-size:13px; cursor:pointer; padding:0; }
        .wrap { max-width:560px; margin:0 auto; padding:14px 16px; }
        h1 { font-size:24px; margin:4px 0 2px; letter-spacing:-.02em; }
        .lead { margin:0 0 14px; color:#6b7280; font-size:14px; }
        h2 { font-size:12px; text-transform:uppercase; letter-spacing:.05em; color:#6b7280; margin:20px 0 8px; }
        .banner, .errors { padding:11px 14px; border-radius:10px; margin-bottom:12px; font-size:14px; font-weight:600; }
        .banner { background:#fff3e6; border:1px solid #ff7918; color:#9a3412; }
        .errors { background:#fde8e8; border:1px solid #e88a8a; color:#991b1b; }
        .stats { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; margin-bottom:6px; }
        .stat { background:#fff; border:1px solid #e5e7eb; border-radius:12px; padding:10px 12px; }
        .stat b { display:block; font-size:21px; }
        .stat span { font-size:11.5px; color:#6b7280; }
        .current { background:#111; color:#fff; border-radius:16px; padding:16px; margin-bottom:6px; }
        .current small { color:#ffb379; font-weight:700; font-size:12px; }
        .current h3 { margin:2px 0 4px; font-size:24px; }
        .timer { font:700 34px ui-monospace,monospace; margin:2px 0 12px; }
        .card { background:#fff; border:1px solid #e5e7eb; border-radius:14px; padding:12px 14px; margin-bottom:9px; }
        .card.aseo-urgent { border:2px solid #ff7918; }
        .card.aseo-high { border:2px solid #ffb379; }
        .row { display:flex; justify-content:space-between; align-items:center; gap:10px; }
        .name { font-size:16px; font-weight:800; }
        .meta { font-size:12.5px; color:#4b5563; }
        .tag { display:inline-block; margin-top:3px; padding:2px 9px; border-radius:999px; font-size:11.5px; font-weight:800; }
        .tag.aseo-urgent, .tag.aseo-high { background:#ff7918; color:#21170e; }
        .tag.aseo-mid { background:#a8530f; color:#fff; }
        .tag.aseo-info { background:#0a5cff; color:#fff; }
        .go { flex:none; min-height:46px; border:none; border-radius:11px; background:#ff7918; color:#21170e; font:800 15px -apple-system,'Segoe UI',sans-serif; padding:0 16px; cursor:pointer; }
        .go.full { width:100%; min-height:52px; font-size:17px; }
        .go:disabled { background:#e5e7eb; color:#9ca3af; cursor:not-allowed; }
        .empty { color:#6b7280; font-size:14px; padding:6px 2px; }
        a.card { display:block; color:inherit; text-decoration:none; }
        label { display:block; font-size:13px; font-weight:600; color:#374151; margin:9px 0 4px; }
        select, textarea { width:100%; border:1px solid #d1d5db; border-radius:9px; background:#fff; color:#1f2937; font:15px -apple-system,'Segoe UI',sans-serif; padding:10px; }
        textarea { min-height:78px; resize:vertical; }
        .checks { display:flex; flex-wrap:wrap; gap:16px; margin:10px 0 12px; }
        .checks label { display:flex; align-items:center; gap:7px; margin:0; font-weight:500; }
        .checks input { width:20px; height:20px; accent-color:#ff7918; }
        details { background:#fff; border:1px solid #e5e7eb; border-radius:14px; padding:12px 14px; margin-bottom:9px; }
        summary { cursor:pointer; font-weight:800; }
        .mod-b > .card:last-child, .mod-b > .note:last-child { margin-bottom:0; }
        .mod .card { background:#f7f7f5; }
        .mod .empty { margin:0; padding:4px 4px; }
        .note { background:#fff7ef; border:1px solid #ffd2ad; border-left:5px solid #ff7918; border-radius:10px; padding:10px 12px; margin-bottom:9px; color:#1f2937; }
        .note .meta { color:#7c4a1e; font-weight:600; }
        .card.fail { border-left:5px solid #dc2626; }
        details.fix { margin:8px 0 0; padding:8px 10px; background:#ecfdf5; border-color:#86efac; }
        details.fix summary { color:#047857; }
        details.fix.miss { background:#fff7ed; border-color:#fdba74; }
        details.fix.miss summary { color:#9a3412; }
        .alert-note { background:#fff7ed; border:2px solid #ff7918; border-radius:14px; padding:14px; margin-bottom:12px; }
        .alert-note > b { display:block; color:#9a3412; font-size:15px; margin-bottom:4px; }
        .alert-note .body { font-size:16px; line-height:1.45; margin:6px 0 10px; white-space:pre-wrap; }
        .alert-note form { margin:0; }
        details.pinned { margin:0 0 6px; padding:8px 10px; background:#f9fafb; border:1px solid #e5e7eb; border-radius:10px; }
        details.pinned summary { display:flex; gap:6px; margin:0; font-size:13.5px; font-weight:600; color:#1f2937; list-style:none; cursor:pointer; }
        details.pinned summary::-webkit-details-marker { display:none; }
        details.pinned summary span { flex:1; min-width:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        details.pinned summary::after { content:'▸'; color:#6b7280; }
        details.pinned[open] summary::after { content:'▾'; }
        details.pinned[open] summary { margin-bottom:6px; }
        #novedad { margin:10px 0 0; background:#f3f4f6; border-color:#d1d5db; }
        #novedad[open] { background:#e5e7eb; border-color:#9ca3af; }
    </style>
    @include('partials.module-styles')
</head>
<body>
    <div class="top">
        <span>HH MOTEL · Aseo</span>
        @if ($shift)
            <a href="{{ route('mucamas.shift.scan', 'terminar') }}" style="color:#fff;font-weight:700;font-size:13px;text-decoration:none;">📷 Terminar turno</a>
        @else
            <form method="POST" action="{{ route('mucamas.logout') }}">@csrf<button type="submit">Salir</button></form>
        @endif
    </div>
    <div class="wrap">
        <h1>Hola, {{ $mucama->name }}</h1>
        <p class="lead">Empieza un Playroom y termínalo aquí: el tiempo queda registrado.</p>

        @if (! $shift)
            <div class="note" style="border-left-color:#dc2626;background:#fef2f2;">
                <strong>Aún no inicias tu turno.</strong>
                <a class="go full" style="display:flex;align-items:center;justify-content:center;text-decoration:none;margin-top:8px;" href="{{ route('mucamas.shift.scan', 'iniciar') }}">📷 Escanear QR para iniciar turno</a>
            </div>
        @else
            <p class="meta" style="margin:0 0 10px;">🟢 En turno desde {{ $shift->started_at->timezone('America/Santiago')->format('H:i') }}</p>
        @endif

        @if (session('status'))<div class="banner">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="errors">{{ $errors->first() }}</div>@endif

        @foreach ($alerts as $note)
            <div class="alert-note" role="alert">
                <b>⚠ Aviso importante</b>
                <div class="meta">{{ $note->category }}@if ($note->room) · {{ $note->room->name }}@endif · {{ $note->authorName() }} · {{ $note->created_at->timezone('America/Santiago')->format('d/m H:i') }}</div>
                <div class="body">{{ $note->body }}</div>
                <form method="POST" action="{{ route('mucamas.work.note.ack', $note) }}">
                    @csrf
                    <button class="go full" type="submit">Entendido</button>
                </form>
            </div>
        @endforeach

        <div class="stats">
            <div class="stat"><b>{{ $occupied->count() }}</b><span>ocupadas</span></div>
            <div class="stat"><b>{{ $pendingAseo->count() }}</b><span>por limpiar</span></div>
            <div class="stat"><b>{{ $doneToday->count() }}</b><span>tus aseos de hoy</span></div>
            <div class="stat"><b>{{ $doneToday->isNotEmpty() ? round($doneToday->avg(fn ($c) => $c->minutes())).' min' : '—' }}</b><span>tu promedio</span></div>
        </div>

        @if ($current)
            <h2>En curso</h2>
            <div class="current">
                <small>Limpiando ahora</small>
                <h3>{{ $current->room->name }}</h3>
                <div class="timer" id="timer" data-start="{{ $current->started_at->timestamp }}">00:00</div>
                <a class="go full" style="display:flex;align-items:center;justify-content:center;text-decoration:none;" href="{{ route('mucamas.work.scan', [$current->room, 'terminar']) }}">📷 Escanear QR para terminar</a>
            </div>
        @endif

        <section class="mod mod-blue">
            <div class="mod-h"><span>Ocupadas</span><b>{{ $occupied->count() }}</b></div>
            <div class="mod-b">
        @forelse ($occupied as $entry)
            <div class="card row">
                <span class="name">{{ $entry['room']->name }}</span>
                <span class="meta">
                    @if ($entry['status']['occupancy'] === 'ocupada' && $entry['status']['eta_minutes'] !== null && $entry['status']['eta_minutes'] >= 0)
                        Libera en {{ \App\Support\TimeFormat::minutes($entry['status']['eta_minutes']) }}
                    @else
                        Ocupada
                    @endif
                </span>
            </div>
        @empty
            <p class="empty">Ninguna ocupada ahora.</p>
        @endforelse
            </div>
        </section>

        @if ($upcoming->isNotEmpty())
            <section class="mod mod-orange">
                <div class="mod-h"><span>Próximas a llegar</span><b>{{ $upcoming->count() }}</b></div>
                <div class="mod-b">
            @foreach ($upcoming as $entry)
                @php
                    $next = $entry['status']['next_booking'];
                    $priority = \App\Support\AseoPriority::for($next->starts_at);
                @endphp
                <a class="card {{ $priority['class'] }}" href="{{ route('rooms.qr.show', $entry['room']) }}">
                    <div class="row">
                        <div>
                            <div class="name">{{ $entry['room']->name }}</div>
                            <span class="tag {{ $priority['class'] }}">{{ $priority['text'] }}</span>
                        </div>
                        <span class="meta">{{ $next->room_checked_at ? 'Confirmada' : 'Falta confirmar' }}</span>
                    </div>
                </a>
            @endforeach
                </div>
            </section>
        @endif

        <section class="mod mod-orange">
            <div class="mod-h"><span>Por limpiar</span><b>{{ $pendingAseo->count() }}</b></div>
            <div class="mod-b">
        @forelse ($pendingAseo as $entry)
            @php
                $room = $entry['room'];
                $next = $entry['status']['next_booking'];
                $priority = $next ? \App\Support\AseoPriority::for($next->starts_at) : null;
                $busy = $openByRoom->get($room->id);
            @endphp
            @continue($current && $current->room_id === $room->id)
            <div class="card {{ $priority['class'] ?? '' }}">
                <div class="row">
                    <div>
                        <div class="name">{{ $room->name }}</div>
                        @if ($priority)<span class="tag {{ $priority['class'] }}">{{ $priority['text'] }}</span>
                        @else<div class="meta">Sin reserva próxima</div>@endif
                        @if ($busy)<div class="meta">{{ $busy->staff->name }} lo está limpiando</div>@endif
                    </div>
                    @if ($current || $busy)
                        <button class="go" type="button" disabled>Empezar</button>
                    @else
                        <a class="go" style="display:flex;align-items:center;text-decoration:none;" href="{{ route('mucamas.work.scan', [$room, 'empezar']) }}">📷 Escanear</a>
                    @endif
                </div>
            </div>
        @empty
            <p class="empty">Nada pendiente ahora mismo.</p>
        @endforelse
        @if ($current)<p class="meta">Termina el aseo en curso para empezar otro.</p>@endif
            </div>
        </section>

        @if ($maintenance->isNotEmpty())
        <section class="mod mod-red">
            <div class="mod-h"><span>Fallas por corregir</span><b>{{ $maintenance->count() }}</b></div>
            <div class="mod-b">
            @foreach ($maintenance as $room)
                @php $insp = $room->latestInspection->setRelation('room', $room); $failed = $insp->failedItems(); @endphp
                <div class="card fail">
                    <div class="name">{{ $room->name }}</div>
                    @if ($failed->isNotEmpty())<div class="meta"><b>Falla:</b> {{ $failed->implode(', ') }}</div>@endif
                    @if ($insp->defects)<div class="meta">{{ $insp->defects }}</div>@endif
                    @if ($insp->notes)<div class="meta">{{ $insp->notes }}</div>@endif
                    <div class="meta" style="color:#6b7280;">Ronda {{ $insp->created_at->timezone('America/Santiago')->format('d/m H:i') }} · {{ $insp->inspected_by }}</div>
                    @php $short = $shortages->get($insp->id); @endphp
                    @if ($short)
                        <div class="meta" style="color:#b91c1c; font-weight:700;">⏳ Faltan insumos: {{ $short->summary() }} · avisó {{ $short->reported_by }}</div>
                    @endif
                    <details class="fix miss">
                        <summary>✗ No puedo: faltan insumos</summary>
                        <form method="POST" action="{{ route('mucamas.maintenance.shortage', $insp) }}">
                            @csrf
                            <div class="checks">
                                @foreach (\App\Models\SupplyShortage::SUPPLIES as $supply)
                                    <label><input type="checkbox" name="items[]" value="{{ $supply }}" @checked(in_array($supply, $short?->items ?? [], true))> {{ $supply }}</label>
                                @endforeach
                            </div>
                            <label for="other-{{ $insp->id }}">Otro</label>
                            <input type="text" name="other" id="other-{{ $insp->id }}" maxlength="100" placeholder="Ej: cortina de ducha" style="width:100%; box-sizing:border-box; padding:10px; border:1px solid #d1d5db; border-radius:8px; font-size:16px;">
                            <label for="miss-{{ $insp->id }}">Nota (opcional)</label>
                            <textarea name="note" id="miss-{{ $insp->id }}" maxlength="500" placeholder="Ej: quedan 2, faltan 4">{{ $short?->note }}</textarea>
                            <button class="go full" type="submit" style="margin-top:8px;">Avisar que faltan insumos</button>
                        </form>
                    </details>
                    <details class="fix">
                        <summary>✓ Ya está corregido</summary>
                        <form method="POST" action="{{ route('mucamas.maintenance.resolve', $insp) }}">
                            @csrf
                            <label for="fix-{{ $insp->id }}">Qué se hizo (opcional)</label>
                            <textarea name="resolved_note" id="fix-{{ $insp->id }}" maxlength="500" placeholder="Ej: repuse las toallas"></textarea>
                            <button class="go full" type="submit" style="margin-top:8px;">Marcar como corregido</button>
                        </form>
                    </details>
                </div>
            @endforeach
            </div>
        </section>
        @endif

        <section class="mod mod-dark">
            <div class="mod-h"><span>Novedades de hoy</span><b>{{ $todayNotes->count() }}</b></div>
            <div class="mod-b">
            @forelse ($todayNotes as $note)
                @if ($note->pinned)
                    {{-- Las fijas se repiten todos los días: van plegadas y se abren al tocarlas. --}}
                    <details class="pinned" data-note="{{ $note->id }}">
                        <summary><span>📌 @if ($note->urgent)<b style="color:#c2410c;">Urgente · </b>@endif{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($note->body), 80) }}</span></summary>
                        <div class="meta">{{ $note->category }}@if ($note->room) · {{ $note->room->name }}@endif · {{ $note->authorName() }} · {{ $note->created_at->timezone('America/Santiago')->format('d/m H:i') }}</div>
                        <div style="font-size:14.5px; line-height:1.4; margin-top:3px; white-space:pre-wrap;">{{ $note->body }}</div>
                    </details>
                @else
                <div class="note">
                    <div class="meta">@if ($note->urgent)<b style="color:#c2410c;">Urgente · </b>@endif{{ $note->category }}@if ($note->room) · {{ $note->room->name }}@endif · {{ $note->authorName() }} · {{ $note->created_at->timezone('America/Santiago')->format('H:i') }}</div>
                    <div style="font-size:14.5px; line-height:1.4; margin-top:3px; white-space:pre-wrap;">{{ $note->body }}</div>
                </div>
                @endif
            @empty
                <p class="empty">Sin novedades por ahora.</p>
            @endforelse
        <details id="novedad" @if ($errors->has('body')) open @endif>
            <summary>Avisar algo a recepción</summary>
            <form method="POST" action="{{ route('mucamas.work.note') }}">
                @csrf
                <label for="note-category">Categoría</label>
                <select name="category" id="note-category" required>
                    @foreach (\App\Models\ShiftNote::CATEGORIES as $category)
                        <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
                <label for="note-room">Playroom (opcional)</label>
                <select name="room_id" id="note-room">
                    <option value="">—</option>
                    @foreach ($rooms as $option)
                        <option value="{{ $option->id }}" @selected((int) old('room_id', $current?->room_id) === $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
                <label for="note-body">Novedad</label>
                <textarea name="body" id="note-body" maxlength="1000" required placeholder="Ej: falta jabón, ampolleta quemada">{{ old('body') }}</textarea>
                <div class="checks">
                    <label><input type="checkbox" name="urgent" value="1"> Urgente</label>
                    <label><input type="checkbox" name="pending" value="1"> Queda pendiente</label>
                </div>
                <button class="go full" type="submit">Enviar novedad</button>
            </form>
        </details>
            </div>
        </section>

        <section class="mod mod-amber">
            <div class="mod-h"><span>Esperan confirmación de recepción</span><b>{{ $reportedAseo->count() }}</b></div>
            <div class="mod-b">
        @forelse ($reportedAseo as $entry)
            <div class="card row"><span class="name">{{ $entry['room']->name }}</span><span class="meta">{{ $entry['room']->aseo_reported_by }} · {{ $entry['room']->aseo_reported_at->timezone('America/Santiago')->format('H:i') }}</span></div>
        @empty
            <p class="empty">Nada esperando confirmación.</p>
        @endforelse
            </div>
        </section>

        <section class="mod mod-gray">
            <div class="mod-h"><span>Fuera de servicio</span><b>{{ $outOfService->count() }}</b></div>
            <div class="mod-b">
        @forelse ($outOfService as $entry)
            <div class="card row">
                <span class="name">{{ $entry['room']->name }}</span>
                <span class="meta">{{ \App\Services\Rooms\RoomClosingLog::STATUS_LABELS[$entry['room']->operational_status] }}@if ($entry['room']->operational_note) · {{ $entry['room']->operational_note }}@endif</span>
            </div>
        @empty
            <p class="empty">Ninguna fuera de servicio.</p>
        @endforelse
            </div>
        </section>
    </div>
    @include('partials.staff-notice-alert')
    <script>
        (function () {
            const timer = document.getElementById('timer');
            if (timer) {
                const start = Number(timer.dataset.start);
                const pad = (n) => String(n).padStart(2, '0');
                const tick = () => {
                    const s = Math.max(0, Math.floor(Date.now() / 1000) - start);
                    timer.textContent = (s >= 3600 ? Math.floor(s / 3600) + ':' : '') + pad(Math.floor(s / 60) % 60) + ':' + pad(s % 60);
                };
                tick(); setInterval(tick, 1000);
            }
            // Se actualiza solo, salvo mientras escriben una novedad.
            setInterval(function () {
                if (document.getElementById('novedad').open || document.getElementById('note-body').value || document.querySelector('details.fix[open], details.pinned[open]')) return;
                window.location.reload();
            }, 60000);
        })();
    </script>
</body>
</html>
