{{-- Registro de las rondas hechas, con el recorrido en el orden en que se revisó. Recibe $rounds. --}}
@php $tz = 'America/Santiago'; @endphp
<style>
    .rl { background:#fff; color:#1f2937; border:1px solid #e5e7eb; border-radius:12px; margin:0 0 14px; overflow:hidden; }
    .rl > h2 { margin:0; padding:12px 16px; font-size:15px; border-bottom:1px solid #e5e7eb; color:#1f2937; }
    .rl details { border-top:1px solid #f0f0f0; }
    .rl summary { cursor:pointer; padding:11px 16px; font-size:14px; color:#1f2937; }
    .rl-route { padding:0 16px 8px; font-size:12.5px; color:#1d4ed8; line-height:1.7; }
    .rl table { width:100%; border-collapse:collapse; font-size:13px; }
    .rl th { text-align:left; font-size:11px; text-transform:uppercase; color:#6b7280; padding:6px 8px; border-top:1px solid #e5e7eb; }
    .rl td { padding:7px 8px; border-top:1px solid #f0f0f0; vertical-align:top; color:#1f2937; }
    .rl .fail { color:#b45309; font-weight:700; }
    .rl .ok { color:#15803d; font-weight:700; }
    .rl .hh-thumbs img { width:56px; height:56px; }
    .rl .scroll { overflow-x:auto; padding:0 8px 8px; }
</style>
<div class="rl">
    <h2>Rondas realizadas · últimos 7 días</h2>
    @forelse ($rounds as $round)
        <details @if ($loop->first) open @endif>
            <summary>
                <b>{{ $loop->first ? 'Última ronda · ' : '' }}{{ $round['name'] }}</b>
                · {{ $round['from']->timezone($tz)->format('d-m H:i') }} a {{ $round['to']->timezone($tz)->format('H:i') }}
                · {{ $round['rooms'] }} {{ $round['rooms'] === 1 ? 'Playroom' : 'Playrooms' }}
                · @if ($round['failures'])<span class="fail">{{ $round['failures'] }} con falla</span>@else<span class="ok">sin fallas</span>@endif
            </summary>
            <div class="rl-route">Recorrido: {{ $round['steps']->map(fn ($s) => $s->room?->name)->filter()->implode(' → ') }}</div>
            <div class="scroll">
                <table>
                    <tr><th>#</th><th>Playroom</th><th>Hora</th><th>Desde el anterior</th><th>Resultado</th><th>Observaciones y fotos</th></tr>
                    @foreach ($round['steps'] as $step)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><b>{{ $step->room?->name }}</b></td>
                            <td>{{ $step->created_at->timezone($tz)->format('H:i') }}</td>
                            <td>{{ $loop->first ? '—' : \App\Support\TimeFormat::minutes((int) $round['steps'][$loop->index - 1]->created_at->diffInMinutes($step->created_at)) }}</td>
                            <td>
                                @if ($step->needs_maintenance)
                                    <span class="fail">⚠ {{ $step->failedItems()->implode(', ') ?: 'Con falla' }}</span>
                                    @if ($step->resolved_at)<div class="ok">Corregida por {{ $step->resolved_by }}</div>@endif
                                @else
                                    <span class="ok">✓ OK</span>
                                @endif
                            </td>
                            <td>
                                @if ($step->defects)<div>{{ $step->defects }}</div>@endif
                                @if ($step->notes)<div>{{ $step->notes }}</div>@endif
                                @if (! empty($step->photos))
                                    <div class="hh-thumbs">
                                        @foreach ($step->photos as $i => $photo)
                                            <a href="{{ route('rooms.inspections.photo', [$step, $i]) }}" data-foto><img src="{{ route('rooms.inspections.photo', [$step, $i]) }}" alt="Foto {{ $i + 1 }}" loading="lazy"></a>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </details>
    @empty
        <p style="padding:12px 16px; margin:0; color:#6b7280; font-size:14px;">No hay rondas registradas en los últimos 7 días.</p>
    @endforelse
</div>
