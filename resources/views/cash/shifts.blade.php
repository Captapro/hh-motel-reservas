@extends('admin.layout')
@section('title', 'Entregas de turno')
@section('content')
    @php
        $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
        $signed = fn ($n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')).'$'.number_format(abs((int) $n), 0, ',', '.');
    @endphp
    <div class="page-head">
        <div>
            <h1>Entregas de turno</h1>
            <p class="sub">Lo que cada anfitrión contó al recibir y al entregar su turno: los productos. Lo contado queda como saldo y stock del sistema; las diferencias se registran como ajuste.</p>
        </div>
        <a class="link" href="{{ route('cash.show') }}">← Volver a Caja</a>
    </div>

    <div class="card">
        @forelse ($handovers as $h)
            @php $diffItems = $h->items->filter(fn ($i) => $i->difference() !== 0); @endphp
            <div style="padding:12px 0; border-bottom:1px solid #262626;">
                <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; align-items:baseline;">
                    <div>
                        <b>{{ $h->user?->name ?? '—' }}</b>
                        <span class="pill">{{ $h->kind === 'recibir' ? 'Recibió' : 'Entregó' }}</span>
                        <span class="sub" style="margin-left:6px;">{{ $h->created_at->timezone('America/Santiago')->format('d/m H:i') }}</span>
                    </div>
                    <div>
                        @if (! $h->has_differences)
                            <span class="pill" style="background:#14251c; color:#8fe0ad;">Cuadró</span>
                        @elseif ($h->reviewed_at)
                            <span class="pill">Diferencia revisada</span>
                        @else
                            <span class="pill pill-bad">Con diferencias</span>
                            <form class="inline" method="POST" action="{{ route('cash.shifts.review', $h) }}">
                                @csrf
                                <button class="btn secondary" type="submit" style="padding:5px 10px; font-size:12px; margin-left:6px;">Marcar revisada</button>
                            </form>
                        @endif
                    </div>
                </div>
                {{-- El efectivo se cuenta desde el 10-dic; los cuadres de productos solos no lo traen. --}}
                @if ($h->cash_counted || $h->counted_cash || $h->expected_cash)
                <div style="font-size:13.5px; margin-top:6px;">
                    Caja: contó <b>{{ $money($h->counted_cash) }}</b> · sistema {{ $money($h->expected_cash) }}
                    @if ($h->cashDifference() !== 0)
                        · <span style="color:{{ $h->cashDifference() < 0 ? '#e88a9a' : '#e8c76f' }}; font-weight:700;">{{ $signed($h->cashDifference()) }}</span>
                    @endif
                </div>
                @endif
                @if ($diffItems->isNotEmpty())
                    <div style="font-size:13.5px; margin-top:4px;">
                        Productos:
                        @foreach ($diffItems as $i)
                            {{ $i->product_name }} contó {{ $i->counted_stock }} (sistema {{ $i->expected_stock }}, <span style="color:{{ $i->difference() < 0 ? '#e88a9a' : '#e8c76f' }}; font-weight:700;">{{ $i->difference() > 0 ? '+' : '' }}{{ $i->difference() }}</span>){{ $loop->last ? '' : ' · ' }}
                        @endforeach
                    </div>
                @elseif ($h->items->isNotEmpty())
                    <div class="sub" style="margin:4px 0 0;">Productos: {{ $h->items->count() }} contados, todos cuadran.</div>
                @endif
                @php $maq = $h->details['maquina'] ?? null; @endphp
                @if ($maq && (! empty($maq['sin_registrar']) || ! empty($maq['sin_cobro'])))
                    <div style="font-size:13.5px; margin-top:4px;">
                        Máquina:
                        @foreach ($maq['sin_registrar'] ?? [] as $c)
                            <span style="color:#e8c76f;">cobró {{ $money($c['monto']) }} a las {{ \Illuminate\Support\Carbon::parse($c['hora'])->format('H:i') }} sin anotar</span>{{ $loop->last && empty($maq['sin_cobro']) ? '' : ' · ' }}
                        @endforeach
                        @foreach ($maq['sin_cobro'] ?? [] as $p)
                            <span style="color:#e88a9a;">{{ $money($p['monto']) }} con tarjeta ({{ $p['detalle'] ?: 'sin reserva' }}) que la máquina no tiene</span>{{ $loop->last ? '' : ' · ' }}
                        @endforeach
                    </div>
                @elseif ($maq && ! empty($maq['sin_conexion']))
                    <div class="sub" style="margin:4px 0 0;">Máquina: no se pudo revisar (Mercado Pago no respondió).</div>
                @elseif ($maq)
                    <div class="sub" style="margin:4px 0 0;">Máquina: todos los cobros del turno anotados.</div>
                @endif
                @foreach ($h->details['explicaciones'] ?? [] as $what => $text)
                    <div style="font-size:13.5px; margin-top:4px; color:#ffd2d2;">Explicación ({{ $what }}): “{{ $text }}”</div>
                @endforeach
                @if ($h->notes)
                    <div style="font-size:13.5px; margin-top:4px; color:#ccc;">Nota: “{{ $h->notes }}”</div>
                @endif
            </div>
        @empty
            <p class="sub">Todavía no hay entregas de turno.</p>
        @endforelse
    </div>
@endsection
