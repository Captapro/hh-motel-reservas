@extends('admin.layout')
@section('title', 'Cierres olvidados')
@section('content')
    <h1>Cierres olvidados</h1>
    <p class="sub">Si una estadía pasa su hora de salida (más la tolerancia) sin cerrarse, recepción no puede crear reservas, hacer check-in ni registrar ventas sueltas hasta cerrarla. Los administradores no se bloquean y pueden liberar un caso puntual con un motivo.</p>

    @if (! $ready)
        <div class="card">Falta aplicar una actualización de la base de datos para activar esta regla.</div>
    @else
        <form method="POST" action="{{ route('admin.forgotten_close.update') }}">
            @csrf
            @method('PUT')
            <label style="display:flex; gap:8px; align-items:center;">
                <input type="checkbox" name="close_block_enabled" value="1" style="width:auto;" @checked(old('close_block_enabled', $setting->close_block_enabled))>
                Bloqueo activado
            </label>
            <label>Tolerancia (minutos después de la hora de salida)</label>
            <input type="number" name="close_block_tolerance_minutes" min="0" max="240" step="5" value="{{ old('close_block_tolerance_minutes', $setting->close_block_tolerance_minutes) }}" required style="max-width:180px;">
            @if ($machineReady)
                <h2 style="margin-top:24px;">Cobros de la máquina sin registrar</h2>
                <p class="sub" style="margin:0 0 8px;">Si la máquina cobra y el cobro no se anota en una reserva o venta suelta dentro del margen, recepción no puede crear reservas ni hacer check-in hasta anotarlo. Solo cuentan los cobros desde que se activa{{ $setting->machine_block_since ? ' (desde el '.$setting->machine_block_since->timezone('America/Santiago')->format('d-m H:i').')' : '' }}.</p>
                <label style="display:flex; gap:8px; align-items:center;">
                    <input type="checkbox" name="machine_block_enabled" value="1" style="width:auto;" @checked(old('machine_block_enabled', $setting->machine_block_enabled))>
                    Bloqueo por cobros de la máquina activado
                </label>
                <label>Margen para anotar el cobro (minutos)</label>
                <input type="number" name="machine_block_minutes" min="1" max="120" step="1" value="{{ old('machine_block_minutes', $setting->machine_block_minutes) }}" required style="max-width:180px;">
            @endif
            <div class="actions" style="margin-top:18px;"><button class="btn" type="submit">Guardar</button></div>
        </form>

        <h2 style="margin-top:26px;">Bloqueando ahora</h2>
        <div class="card">
            @forelse ($overdue as $b)
                <div>{{ $b->room?->name }} · {{ $b->customer?->name }} · salía {{ $b->ends_at->format('d-m H:i') }} · <a class="link" href="{{ route('stays.pending') }}">liberar o cerrar</a></div>
            @empty
                <span style="color:#8be0a8;">Nada pendiente.</span>
            @endforelse
        </div>

        <h2>Últimas liberaciones</h2>
        <div class="card">
            @forelse ($released as $b)
                <div style="padding:4px 0;">{{ $b->close_released_at->format('d-m H:i') }} · {{ $b->room?->name }} · {{ $b->code }} — {{ $b->close_release_reason }}</div>
            @empty
                <span style="color:#999;">Todavía no se ha liberado ninguna.</span>
            @endforelse
        </div>
    @endif
@endsection
