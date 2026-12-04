{{-- De dónde vino la reserva: online (catálogo), presencial o asistida (la anotó recepción para más tarde). --}}
@php $originParts = ['catalogo' => ['🌐', 'Online'], 'presencial' => ['🚶', 'Presencial'], 'recepcion' => ['📞', 'Asistida']][$booking->origin] ?? null; @endphp
@if ($originParts)
    <span class="origin-tag origin-{{ $booking->origin }}" title="{{ $booking->originLabel() }}">{{ $originParts[0] }}<span class="origin-txt"> {{ $originParts[1] }}</span></span>
@endif
