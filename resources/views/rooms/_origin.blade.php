{{-- De dónde vino la reserva: online (catálogo), presencial o asistida (la anotó recepción para más tarde). --}}
@php $originShort = ['catalogo' => '🌐 Online', 'presencial' => '🚶 Presencial', 'recepcion' => '📞 Asistida'][$booking->origin] ?? null; @endphp
@if ($originShort)
    <span class="origin-tag origin-{{ $booking->origin }}" title="{{ $booking->originLabel() }}">{{ $originShort }}</span>
@endif
