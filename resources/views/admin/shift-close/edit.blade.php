@extends('admin.layout')
@section('title', 'Cierre de turnos')
@section('content')
    <h1>Cierre de turnos</h1>
    <p class="sub">Los turnos se cierran solos a la hora que pongas aquí, para que nunca queden abiertos. Cada turno se cierra en la primera hora de cierre que viene después de que empezó, y queda registrado con esa hora.</p>

    @if (session('status'))<div class="card" style="border-left:4px solid #16a34a;">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="card" style="border-left:4px solid #dc2626;">{{ $errors->first() }}</div>@endif

    <div class="card">
        <form method="POST" action="{{ route('admin.shift_close.update') }}">
            @csrf @method('PUT')
            <label style="display:flex; gap:10px; align-items:center; cursor:pointer; margin-bottom:14px;">
                <input type="checkbox" name="shifts_auto_close" value="1" style="width:auto;" @checked($enabled)>
                <strong>Cerrar turnos automáticamente</strong>
            </label>

            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                <thead><tr style="text-align:left; color:#6b7280; font-size:12px; text-transform:uppercase;"><th style="width:140px;">Día</th><th>Horas de cierre (separadas por coma)</th></tr></thead>
                <tbody>
                @foreach ($days as $d => $name)
                    <tr style="border-top:1px solid #e5e7eb;">
                        <td style="padding:8px 8px 8px 0; font-weight:600;">{{ $name }}</td>
                        <td><input type="text" name="times[{{ $d }}]" value="{{ old('times.'.$d, $times[$d]) }}" placeholder="ej: 03:00, 19:30" style="margin:6px 0; max-width:340px;"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p style="color:#6b7280; font-size:12.5px; line-height:1.5; margin:12px 0;">
                Pon la hora del día en que ocurre el cierre. Un turno de noche que termina de madrugada va en el día en que termina: por ejemplo, el martes a las 08:30.
                Si un día no tiene horas, el turno que empiece ese día se cierra en la próxima hora que haya. Si no hay ninguna hora cargada, no se cierra nada solo.
                Solo se cierran los turnos; un aseo abierto no se toca.
                Recepción tiene {{ \App\Services\Booking\ShiftAutoCloser::GRACE_MINUTES }} minutos después de la hora de cierre para entregar su turno (se le avisa en pantalla desde {{ \App\Services\Booking\ShiftAutoCloser::WARN_BEFORE_MINUTES }} minutos antes); si está en la pantalla de entrega cuadrando, no se le cierra hasta que termine (máximo {{ \App\Services\Booking\ShiftAutoCloser::MAX_EXTRA_MINUTES / 60 }} horas después de la hora).
            </p>
            <button class="btn" type="submit">Guardar</button>
        </form>
    </div>

    <div class="card">
        <h2 style="font-size:15px; margin:0 0 10px;">Turnos abiertos ahora</h2>
        @if ($open->isEmpty())
            <p style="color:#6b7280; margin:0;">No hay turnos abiertos.</p>
        @else
            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                <thead><tr style="text-align:left; color:#6b7280; font-size:12px; text-transform:uppercase;"><th>Quién</th><th>Desde</th><th>Se cierra solo</th><th></th></tr></thead>
                <tbody>
                @foreach ($open as $row)
                    @php $log = $row['log']; @endphp
                    <tr style="border-top:1px solid #e5e7eb;">
                        <td style="padding:8px 8px 8px 0;">{{ $log->staff->name ?? $log->user->name ?? '—' }}{{ $log->user ? ' (anfitrión)' : '' }}</td>
                        <td>{{ $log->started_at->timezone('America/Santiago')->format('d-m H:i') }}</td>
                        <td>{{ $row['closes_at'] ? $row['closes_at']->format('d-m H:i') : 'sin hora de cierre' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.shift_close.close_now', $log) }}" onsubmit="return confirm('¿Cerrar este turno ahora?')">
                                @csrf
                                <button class="btn" type="submit" style="margin:0;">Cerrar ahora</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
