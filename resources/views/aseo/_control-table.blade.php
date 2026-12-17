{{-- Tabla de aseos. Recibe $rows y opcionales $hideRoom, $hideStaff. --}}
@use('App\Support\AseoFormat', 'F')
@if ($rows->isEmpty())
    <div class="empty">No hay aseos en este período.</div>
@else
<table>
    <tr>
        <th>Salida</th>
        @unless ($hideRoom ?? false)<th>Playroom</th>@endunless
        <th>Reserva</th>
        @unless ($hideStaff ?? false)<th>Mucama</th>@endunless
        <th>Aseo</th>
        <th class="n">Minutos</th>
        <th class="n" title="Diferencia contra el promedio del equipo en esta categoría">vs prom.</th>
        <th class="n" title="Minutos desde la salida del cliente hasta que la mucama empezó">Espera</th>
        <th>Listo por</th>
        <th>Estado</th>
        <th>Detalle</th>
    </tr>
    @foreach ($rows as $r)
        <tr>
            <td style="white-space:nowrap;">{{ F::at($r['checkout_at'] ?? $r['cleaning']?->started_at) }}</td>
            @unless ($hideRoom ?? false)<td><a href="{{ route('aseo.control.room', $r['room']) }}">{{ $r['room']->name }}</a></td>@endunless
            <td>@if ($r['booking'])<a href="{{ route('reservations.show', $r['booking']->code) }}">{{ $r['booking']->code }}</a>@else<span class="muted">—</span>@endif</td>
            @unless ($hideStaff ?? false)
                <td>
                    @if ($r['cleaning']?->staff)
                        <a href="{{ route('aseo.control.staff_show', $r['cleaning']->staff) }}">{{ $r['staff_name'] }}</a>
                    @elseif ($r['staff_name'])
                        {{ $r['staff_name'] }} <span class="muted" title="Nombre elegido por recepción al marcar listo, sin escaneo de la mucama">(recepción)</span>
                    @else
                        <span class="muted">—</span>
                    @endif
                </td>
            @endunless
            <td style="white-space:nowrap;">{{ $r['cleaning'] ? F::time($r['cleaning']->started_at).' → '.F::time($r['cleaning']->finished_at) : '—' }}</td>
            <td class="n">{{ $r['minutes'] ?? '—' }}</td>
            <td class="n">{!! F::delta($r['delta']) !!}</td>
            <td class="n">{{ $r['wait'] === null ? '—' : ($r['wait'] < 0 ? 'antes' : $r['wait']) }}</td>
            <td style="white-space:nowrap;">{{ $r['ready_by'] ?? '' }}@if ($r['ready_at']) <span class="muted">{{ F::time($r['ready_at']) }}</span>@endif</td>
            <td>@include('aseo._control-row-status', ['r' => $r])</td>
            <td style="font-size:12px;max-width:260px;">
                @if ($r['photos'])
                    <div class="hh-thumbs">
                        @foreach ($r['cleaning']->photos as $photo)
                            <a href="{{ route('mucamas.cleanings.photo', $photo) }}" data-foto><img src="{{ route('mucamas.cleanings.photo', $photo) }}" alt="Foto del aseo" loading="lazy"></a>
                        @endforeach
                    </div>
                @endif
                {{ $r['notes'] }}
            </td>
        </tr>
    @endforeach
</table>
@include('partials.photo-viewer')
@endif
