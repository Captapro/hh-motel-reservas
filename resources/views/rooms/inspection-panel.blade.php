<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <title>Mantención — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, "Segoe UI", sans-serif; margin: 0; }
        .page-inner { max-width: none; margin: 0; padding: 24px 24px 60px; }
        h1 { font-size: 19px; margin:0 0 2px; }
        .sub { color:#999; font-size: 13px; margin: 0 0 24px; }
        .sec-label { font-size: 11px; color:#888; text-transform:uppercase; letter-spacing:.05em; margin: 24px 0 10px; display:flex; align-items:center; gap:8px; }
        .sec-label:first-of-type { margin-top:0; }
        .sec-label .count { background:#2a2a2a; color:#ccc; border-radius:20px; padding:1px 8px; font-size:10.5px; }
        .sec-label.warn .count { background:#3a1c22; color:#e88a9a; }
        .grid { display:grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap:12px; }
        .room-card { background:#1c1c1c; border:1px solid #333; border-radius:10px; padding:14px 16px; text-decoration:none; color:#eee; display:block; }
        .room-card:hover { border-color:#666; }
        .room-card.warn { border-color:#7a2d2d; background:#241419; }
        .room-card b { display:block; font-size:14.5px; margin-bottom:2px; }
        .room-card .cat { font-size:11px; color:#999; margin-bottom:8px; }
        .room-card .meta { font-size:12px; color:#aaa; }
        .room-card .meta.warn { color:#e88a9a; }
        .empty { color:#666; font-size:13.5px; padding: 8px 0 4px; }
        .room-card.done { border-color:#bbf7d0 !important; }
        .banner-ok { background:#ecfdf5; border:1px solid #86efac; color:#065f46; padding:10px 14px; border-radius:9px; margin:0 0 14px; font-size:13.5px; font-weight:600; }
        .banner-err { background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:10px 14px; border-radius:9px; margin:0 0 14px; font-size:13.5px; font-weight:600; }
        details.fix { margin-top:10px; }
        details.fix summary { cursor:pointer; font-size:12.5px; font-weight:700; color:#047857; }
        details.fix textarea { width:100%; min-height:56px; margin:8px 0 6px; border-radius:7px; padding:7px 9px; font:13px -apple-system,'Segoe UI',sans-serif; }
        details.fix button { background:#059669; color:#fff; border:0; border-radius:7px; padding:8px 13px; font-weight:700; cursor:pointer; }
    </style>
</head>
<body>
    @include('partials.navbar')
    <div class="page-inner">
    @include('partials.aseo-tabs')
    <h1>Mantención</h1>
    <p class="sub">Solo los Playrooms que tienen una falla pendiente. Cuando se arregle, márcala como corregida (las mucamas también pueden desde su panel). Toca el nombre para hacer una inspección nueva.</p>
    @if (session('status'))<div class="banner-ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="banner-err">{{ $errors->first() }}</div>@endif

    <div class="sec-label warn">Playrooms que necesitan mantención <span class="count">{{ $needsMaintenance->count() }}</span></div>
    @if (auth()->user()?->isSoporte() && $needsMaintenance->contains(fn ($e) => blank($e['inspection']->notes) && blank($e['inspection']->defects) && empty($e['inspection']->photos)))
        <form method="POST" action="{{ route('rooms.inspections.dismiss_empty') }}" style="margin:0 0 14px;" onsubmit="return confirm('¿Quitar de Mantención los Playrooms con falla sin detalle (sin nota, desperfectos ni fotos)? Solo cambia esa marca.')">
            @csrf
            <button type="submit" style="background:#2a1f12;border:1px solid #6b4a1e;color:#f0b45a;border-radius:8px;padding:9px 14px;font-weight:700;cursor:pointer;">Quitar los que no tienen detalle de falla</button>
        </form>
    @endif
    @if ($needsMaintenance->isEmpty())
        <p class="empty">✓ Ningún Playroom necesita mantención por ahora.</p>
    @else
        <div class="grid">
            @foreach ($needsMaintenance as $entry)
                <div class="room-card warn">
                    <a href="{{ route('rooms.inspections.create', $entry['room']) }}" style="color:inherit;text-decoration:none;"><b>{{ $entry['room']->name }}</b></a>
                    <div class="cat">{{ $entry['room']->category->name }}</div>
                    <div class="meta warn">
                        {{ $entry['inspection']->created_at->timezone('America/Santiago')->format('d/m H:i') }}
                        @if ($entry['inspection']->inspected_by) · {{ $entry['inspection']->inspected_by }} @endif
                    </div>
                    @php $failed = $entry['inspection']->setRelation('room', $entry['room'])->failedItems(); @endphp
                    @if ($failed->isNotEmpty())
                        <div class="meta warn" style="margin-top:4px;">Falla: {{ $failed->implode(', ') }}</div>
                    @endif
                    @if ($entry['inspection']->defects)
                        <div class="meta warn" style="margin-top:4px;">{{ $entry['inspection']->defects }}</div>
                    @endif
                    @if ($entry['inspection']->notes)
                        <div class="meta warn" style="margin-top:4px;">{{ $entry['inspection']->notes }}</div>
                    @endif
                    @if (! empty($entry['inspection']->photos))
                        <div class="hh-thumbs" style="margin-top:8px;">
                            @foreach ($entry['inspection']->photos as $i => $photo)
                                <a href="{{ route('rooms.inspections.photo', [$entry['inspection'], $i]) }}" data-foto><img src="{{ route('rooms.inspections.photo', [$entry['inspection'], $i]) }}" alt="Foto {{ $i + 1 }}" loading="lazy"></a>
                            @endforeach
                        </div>
                    @endif
                    <details class="fix">
                        <summary>✓ Marcar como corregido</summary>
                        <form method="POST" action="{{ route('rooms.inspections.resolve', $entry['inspection']) }}">
                            @csrf
                            <textarea name="resolved_note" maxlength="500" placeholder="Qué se hizo (opcional). Ej: se cambió la ampolleta"></textarea>
                            <button type="submit">Confirmar corregido</button>
                        </form>
                    </details>
                </div>
            @endforeach
        </div>
    @endif

    @if ($recentlyResolved->isNotEmpty())
        <div class="sec-label">Corregidas en los últimos 7 días <span class="count">{{ $recentlyResolved->count() }}</span></div>
        <div class="grid">
            @foreach ($recentlyResolved as $done)
                <div class="room-card done">
                    <b>{{ $done->room->name }}</b>
                    <div class="meta">Corregida {{ $done->resolved_at->timezone('America/Santiago')->format('d/m H:i') }} · {{ $done->resolved_by }}</div>
                    @if ($done->resolved_note)<div class="meta" style="margin-top:4px;">{{ $done->resolved_note }}</div>@endif
                    <div class="meta" style="margin-top:4px;color:#6b7280;">Falla de la ronda del {{ $done->created_at->timezone('America/Santiago')->format('d/m H:i') }}{{ $done->defects ? ': '.\Illuminate\Support\Str::limit($done->defects, 80) : '' }}</div>
                </div>
            @endforeach
        </div>
    @endif

    </div>
@include('partials.photo-viewer')
</body>
</html>
