@extends('admin.layout')
@section('title', 'Registro de turnos')
@section('content')
    <h1>Registro de turnos</h1>
    <p class="sub">Entrada y salida reales de cada persona de aseo (y de los anfitriones). El turno de una mucama empieza y termina escaneando el QR de inicio de ronda.</p>

    <form method="GET" class="card" style="display:flex; gap:10px; align-items:end; flex-wrap:wrap;">
        <div><label style="font-size:12px;">Desde</label><input type="date" name="desde" value="{{ $from->format('Y-m-d') }}" style="margin:0;"></div>
        <div><label style="font-size:12px;">Hasta</label><input type="date" name="hasta" value="{{ $to->format('Y-m-d') }}" style="margin:0;"></div>
        <button class="btn" type="submit" style="margin:0;">Ver</button>
    </form>

    <div class="card">
        @if ($logs->isEmpty())
            <p style="color:#6b7280; margin:0;">No hay turnos en ese período.</p>
        @else
            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                <thead><tr style="text-align:left; color:#6b7280; font-size:12px; text-transform:uppercase;"><th>Fecha</th><th>Quién</th><th>Entrada</th><th>Salida</th><th>Duración</th></tr></thead>
                <tbody>
                @foreach ($logs as $log)
                    <tr style="border-top:1px solid #e5e7eb;">
                        <td style="padding:8px 8px 8px 0;">{{ $log->started_at->timezone('America/Santiago')->format('d-m-Y') }}</td>
                        <td>{{ $log->staff->name ?? $log->user->name ?? '—' }}{{ $log->user ? ' (anfitrión)' : '' }}</td>
                        <td>{{ $log->started_at->timezone('America/Santiago')->format('H:i') }}</td>
                        <td style="{{ $log->ended_at ? '' : 'color:#16a34a; font-weight:700;' }}">{{ $log->ended_at ? $log->ended_at->timezone('America/Santiago')->format('H:i') : 'En turno' }}</td>
                        <td>{{ intdiv($log->durationMinutes(), 60) }}h {{ str_pad($log->durationMinutes() % 60, 2, '0', STR_PAD_LEFT) }}min</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
