@php
    // Operaciones: «Control de aseo» concentra todo lo del aseo (día, en turno, registro,
    // por Playroom, por mucama, rendimiento); el resto de Operaciones va en la fila de arriba.
    $aseoPatterns = ['aseo.daily', 'aseo.week', 'aseo.month', 'aseo.performance', 'aseo.control.*', 'mucamas.activity*'];
    $inAseo = request()->routeIs(...$aseoPatterns);
    $tabs = [
        ['aseo.daily', $aseoPatterns, 'Control de aseo'],
        ['aseo.closing', 'aseo.closing', 'Cierre de Playrooms'],
        ['shift_round.index', 'shift_round.*', 'Ronda de turno'],
        ['rooms.inspections.panel', 'rooms.inspections.*', 'Mantención'],
    ];
    $subTabs = [
        ['aseo.daily', ['aseo.daily', 'aseo.week', 'aseo.month'], 'Aseo del día'],
        ['mucamas.activity', 'mucamas.activity*', 'Mucamas en turno'],
        ['aseo.control.log', 'aseo.control.log', 'Registro de aseos'],
        ['aseo.control.rooms', 'aseo.control.room*', 'Por Playroom'],
        ['aseo.control.staff', 'aseo.control.staff*', 'Por mucama'],
        ['aseo.performance', 'aseo.performance', 'Rendimiento'],
    ];
    if (auth()->user()?->isAdministrador()) {
        $missing = rescue(fn () => \App\Models\SupplyShortage::pending()->count(), 0, false);
        $tabs[] = ['aseo.supplies.index', 'aseo.supplies.*', 'Insumos faltantes'.($missing ? ' ('.$missing.')' : '')];
    }
    // El anfitrión solo ve Mucamas en turno, Ronda de turno y Mantención.
    $limited = auth()->user()?->role === 'recepcion';
    if ($limited) {
        $tabs = [
            ['mucamas.activity', 'mucamas.activity*', 'Mucamas en turno'],
            ['shift_round.index', 'shift_round.*', 'Ronda de turno'],
            ['rooms.inspections.panel', 'rooms.inspections.*', 'Mantención'],
        ];
        $inAseo = false;
    }
@endphp
<div style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 {{ $inAseo ? '10px' : '16px' }};">
    @foreach ($tabs as [$destination, $pattern, $label])
        @php $on = request()->routeIs(...(array) $pattern); @endphp
        <a href="{{ route($destination) }}" style="padding:7px 14px;border-radius:7px;font-size:13px;text-decoration:none;{{ $on ? 'background:#ff7918;color:#111;font-weight:600;' : 'background:#1c1c1c;border:1px solid #333;color:#eee;' }}">{{ $label }}</a>
    @endforeach
</div>
@if ($inAseo)
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin:0 0 16px;padding:6px;background:#fff;border:1px solid #e5e7eb;border-radius:9px;box-shadow:0 1px 2px rgba(16,24,40,.05);">
        @foreach ($subTabs as [$destination, $pattern, $label])
            @php $on = request()->routeIs(...(array) $pattern); @endphp
            <a href="{{ route($destination) }}" style="padding:6px 12px;border-radius:6px;font-size:12.5px;text-decoration:none;{{ $on ? 'background:#fff7ed;border:1px solid #ff7918;color:#c2410c;font-weight:600;' : 'border:1px solid transparent;color:#374151;' }}">{{ $label }}</a>
        @endforeach
    </div>
@endif
