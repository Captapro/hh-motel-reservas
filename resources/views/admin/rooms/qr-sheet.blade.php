@extends('admin.layout')
@section('title', 'QR de Playrooms')
@section('content')
    <div class="actions" style="justify-content:space-between; margin-bottom:18px; align-items:flex-start;">
        <div>
            <h1>QR de Playrooms</h1>
            <p class="sub">Tarjetas listas para imprimir (55 × 85 mm, con marco de tarjeta y marco de corte). Toca una tarjeta para imprimir solo esa; el paquete trae todas, 9 por hoja A4.</p>
        </div>
        <a class="btn" href="{{ route('admin.rooms.qr_cards_pdf') }}">Paquete para imprenta (PDF) →</a>
    </div>

    <div class="qr-sheet-grid">
        @foreach ($rooms as $room)
            <a class="qr-card" href="{{ route('admin.rooms.qr_card_pdf', $room) }}" target="_blank" rel="noopener" title="Imprimir esta tarjeta">
                <b>{{ $labels->label($room) }}</b>
                <img src="{{ route('rooms.qr.image', $room) }}" alt="QR de {{ $labels->label($room) }}">
            </a>
        @endforeach
        <a class="qr-card special" href="{{ route('rooms.qr.mucama_panel') }}" target="_blank" rel="noopener">
            <b>Panel de mucamas</b>
            <img src="{{ route('rooms.qr.mucama_panel_image') }}" alt="QR del panel de mucamas">
        </a>
        <a class="qr-card special" href="{{ route('shift_round.index') }}" target="_blank" rel="noopener">
            <b>Ronda de turno</b>
            <img src="{{ route('rooms.qr.shift_round_image') }}" alt="QR de ronda de turno">
        </a>
    </div>
    <style>
        .qr-sheet-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:16px; }
        .qr-card { display:block; background:#fff; border:2px solid #ff7918; border-radius:14px; padding:14px 12px; text-align:center; text-decoration:none; aspect-ratio:55 / 85; }
        .qr-card:hover { box-shadow:0 0 0 3px #ff791855; }
        .qr-card b { display:block; color:#111; font-size:16px; margin:6px 0 12px; }
        .qr-card img { width:86%; height:auto; }
        .qr-card.special { border-style:dashed; }
        @media print { .hh-rail, .hh-nav-wrap, .actions, header, nav { display:none !important; } }
    </style>
@endsection
