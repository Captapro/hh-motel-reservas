{{--
    Lo que dejó el turno anterior y las novedades abiertas. Se usa al recibir el turno
    (sin botón de resolver: todavía no acepta el turno) y en la Ronda de turno (con botón).
    Recibe: $previous (ShiftRoundService::previousShift), $openNotes, $resolvable.
--}}
@php
    $tz = 'America/Santiago';
    $resolvable = $resolvable ?? false;
@endphp
<style>
    .ps-box { background:#fff; color:#1f2937; border:1px solid #e5e7eb; border-radius:12px; padding:14px 16px; margin:0 0 14px; }
    .ps-box h3 { margin:0 0 4px; font-size:15px; color:#1f2937; }
    .ps-box .ps-sub { margin:0 0 10px; font-size:12.5px; color:#6b7280; }
    .ps-box .ps-title { font-size:11.5px; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:#6b7280; margin:12px 0 6px; }
    .ps-box .ps-row { border-top:1px solid #f0f0f0; padding:7px 0; font-size:13.5px; color:#1f2937; }
    .ps-box .ps-row:first-of-type { border-top:none; }
    .ps-box .ps-fail { color:#b45309; font-weight:700; }
    .ps-box .ps-ok { color:#15803d; font-weight:700; }
    .ps-box .ps-muted { color:#6b7280; font-size:12.5px; }
    .ps-box .ps-warn { background:#fff7ed; border:1px solid #fdba74; color:#9a3412; border-radius:8px; padding:8px 10px; font-size:13px; font-weight:600; margin-bottom:8px; }
    .ps-box .ps-note { background:#f9fafb; border-radius:8px; padding:8px 10px; font-size:13.5px; white-space:pre-line; }
    .ps-box form.ps-resolve { display:flex; gap:6px; margin-top:6px; }
    .ps-box form.ps-resolve input { flex:1; min-width:0; border:1px solid #d1d5db; border-radius:7px; padding:7px 9px; font-size:13px; background:#fff; color:#1f2937; }
    .ps-box form.ps-resolve button { border:0; background:#ff7918; color:#21170e; font-weight:800; border-radius:7px; padding:7px 12px; font-size:13px; cursor:pointer; }
</style>

<div class="ps-box">
    @if ($previous)
        <h3>Lo que dejó el turno anterior · {{ $previous['name'] }}</h3>
        <p class="ps-sub">{{ $previous['from']->timezone($tz)->format('d-m H:i') }} a {{ $previous['to']->timezone($tz)->format('d-m H:i') }}</p>
        @if (! $previous['delivered'])
            <div class="ps-warn">⚠ No entregó el turno: se cerró sin contar al salir. Revisa con más cuidado.</div>
        @endif
        @if ($previous['handover_notes'])
            <div class="ps-title">Nota al entregar</div>
            <div class="ps-note">{{ $previous['handover_notes'] }}</div>
        @endif

        <div class="ps-title">Su ronda · {{ $previous['inspections']->unique('room_id')->count() }} {{ $previous['inspections']->unique('room_id')->count() === 1 ? 'Playroom revisado' : 'Playrooms revisados' }}</div>
        @forelse ($previous['inspections'] as $insp)
            @php $fails = $insp->needs_maintenance ? $insp->failedItems() : collect(); @endphp
            <div class="ps-row">
                <b>{{ $insp->room?->name }}</b> · {{ $insp->created_at->timezone($tz)->format('H:i') }} · {{ $insp->inspected_by }}
                @if ($insp->needs_maintenance)
                    · <span class="ps-fail">⚠ Falla: {{ $fails->implode(', ') ?: 'ver detalle' }}</span>
                    @if ($insp->resolved_at)<span class="ps-ok"> · corregida</span>@endif
                @else
                    · <span class="ps-ok">✓ OK</span>
                @endif
                @if ($insp->defects)<div class="ps-muted">Desperfectos: {{ $insp->defects }}</div>@endif
                @if ($insp->notes)<div class="ps-muted">Observación: {{ $insp->notes }}</div>@endif
            </div>
        @empty
            <div class="ps-row ps-fail">No hizo la ronda: no revisó ningún Playroom.</div>
        @endforelse

        @if ($previous['notes']->isNotEmpty())
            <div class="ps-title">Lo que anotó en el cuaderno</div>
            @foreach ($previous['notes'] as $note)
                <div class="ps-row">{{ $note->created_at->timezone($tz)->format('H:i') }}@if ($note->room) · {{ $note->room->name }}@endif · {{ $note->body }}</div>
            @endforeach
        @endif
    @else
        <h3>Lo que dejó el turno anterior</h3>
        <p class="ps-sub">No hay un turno de recepción anterior registrado.</p>
    @endif

    <div class="ps-title">Novedades pendientes por resolver · {{ $openNotes->count() }}</div>
    @forelse ($openNotes as $note)
        <div class="ps-row">
            <span class="ps-muted">{{ $note->created_at->timezone($tz)->format('d-m H:i') }} · {{ $note->authorName() }}@if ($note->room) · {{ $note->room->name }}@endif</span>
            <div>{{ $note->urgent ? '🔴 ' : '' }}{{ $note->body }}</div>
            @if ($resolvable)
                <form class="ps-resolve" method="POST" action="{{ route('shift_notes.resolve', $note) }}">
                    @csrf
                    <input name="resolution" maxlength="500" required placeholder="Qué se hizo para resolverla">
                    <button type="submit">Resuelta</button>
                </form>
            @endif
        </div>
    @empty
        <div class="ps-row ps-ok">✓ No hay novedades pendientes.</div>
    @endforelse
    @if (! $resolvable && $openNotes->isNotEmpty())
        <p class="ps-muted" style="margin:8px 0 0;">Las resuelves después de aceptar el turno, en la Ronda de turno o en Novedades.</p>
    @endif
</div>
