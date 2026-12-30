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
            <p class="sub">Lo que cada anfitrión contó al recibir y al entregar su turno: productos, efectivo y cobros de la máquina. El stock solo lo corrigen administración y soporte: recepción informa su diferencia. Lo contado en efectivo es el punto de partida de la caja; lo que no cuadró trae la explicación de quien cerró.</p>
        </div>
        <a class="link" href="{{ route('cash.show') }}">← Volver a Caja</a>
    </div>

    @if (($undelivered ?? collect())->isNotEmpty())
        <div class="card" style="border-color:#7a2d2d; margin-bottom:14px;">
            <h2 style="margin:0 0 6px; color:#ffb0b0;">Turnos cerrados sin entregar ({{ $undelivered->count() }}, últimos 30 días)</h2>
            <p class="sub" style="margin:0 0 8px;">El anfitrión se fue sin «Entregar turno y salir»: el turno se cerró solo a la hora fijada (o lo cerró un administrador) y su sesión se cerró. Nadie contó productos ni efectivo al salir.</p>
            @foreach ($undelivered as $log)
                <div style="font-size:13.5px; padding:4px 0;">
                    <b>{{ $log->user?->name ?? '—' }}</b>
                    · desde {{ $log->started_at->timezone('America/Santiago')->format('d/m H:i') }}
                    · cerrado {{ $log->ended_at->timezone('America/Santiago')->format('d/m H:i') }}
                </div>
            @endforeach
        </div>
    @endif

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
                    @php $dep = $h->depositedCash(); $cashDiff = $h->cashDifference(); @endphp
                    Caja: contó <b>{{ $money($h->counted_cash) }}</b>{{ $dep ? ' + depositó '.$money($dep) : '' }} · sistema {{ $money($h->expected_cash) }}
                    @if ($cashDiff !== 0)
                        · <span style="color:{{ $cashDiff < 0 ? '#e88a9a' : '#e8c76f' }}; font-weight:700;">{{ $signed($cashDiff) }}</span>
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
                @if ($late = $h->details['postergado'] ?? null)
                    <div style="font-size:13.5px; margin-top:4px; color:#e8c76f;">Dejó el conteo de entrada para después (avisó a las {{ \Illuminate\Support\Carbon::parse($late)->timezone('America/Santiago')->format('H:i') }}, contó a las {{ $h->created_at->timezone('America/Santiago')->format('H:i') }}): bajo su responsabilidad.</div>
                @endif
                @if ($h->kind === 'entregar' && array_key_exists($h->id, $ownShift ?? []))
                    @php
                        $own = $ownShift[$h->id];
                        $list = fn (array $d) => collect($d)->map(fn ($n, $name) => ($n < 0 ? 'faltan ' : 'sobran ').abs($n).' '.$name)->implode(' · ');
                    @endphp
                    @if ($own === null)
                        <div class="sub" style="margin:6px 0 0;">Sin conteo al recibir: no se puede separar lo de este turno.</div>
                    @else
                        <div style="font-size:13.5px; margin-top:6px; padding:7px 10px; border-radius:8px; background:{{ $own['own'] ? '#2a1515' : '#14251c' }}; color:{{ $own['own'] ? '#ffb0b0' : '#8fe0ad' }};">
                            <b>Durante este turno:</b> {{ $own['own'] ? $list($own['own']) : 'los productos cerraron igual que como los recibió' }}
                            @if ($own['inherited'])<div style="color:#bbb;">Ya venía así al recibir: {{ $list($own['inherited']) }}</div>@endif
                            @if ($own['adjusted'])<div style="color:#e8c76f;">Ojo: se corrigió stock a mano durante el turno ({{ implode(', ', $own['adjusted']) }}).</div>@endif
                        </div>
                    @endif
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
                @if ($rc = $h->details['recuento'] ?? null)
                    <div style="font-size:13.5px; margin-top:4px; color:#e8c76f;">
                        Cambió al recontar:
                        @foreach ($rc['productos'] ?? [] as $c)
                            {{ $c['nombre'] }} {{ $c['primero'] }} → {{ $c['final'] }}{{ $loop->last && empty($rc['efectivo']) ? '' : ' · ' }}
                        @endforeach
                        @if ($m = $rc['efectivo'] ?? null)
                            caja {{ $money($m['primero']) }}{{ $m['primero_deposito'] ? ' + depósito '.$money($m['primero_deposito']) : '' }} → {{ $money($m['final']) }}{{ $m['final_deposito'] ? ' + depósito '.$money($m['final_deposito']) : '' }}
                        @endif
                    </div>
                @endif
                @foreach ($h->details['explicaciones'] ?? [] as $what => $text)
                    <div style="font-size:13.5px; margin-top:4px; color:#ffd2d2;">Explicación ({{ $what }}): “{{ $text }}”</div>
                @endforeach
                @if (isset($h->details['ronda']))
                    @php $rd = $h->details['ronda']; @endphp
                    <div style="font-size:13.5px; margin-top:4px; color:{{ ($rd['revisadas'] ?? 0) === 0 ? '#e88a9a' : '#ccc' }};">Ronda: revisó {{ $rd['revisadas'] ?? 0 }} Playrooms (había {{ $rd['listas'] ?? 0 }} listas al entregar){{ ($rd['revisadas'] ?? 0) === 0 ? ' · no hizo la ronda' : '' }}</div>
                @endif
                @if (array_key_exists('playrooms_confirmados', (array) $h->details))
                    @php $pl = $h->details['playrooms'] ?? []; @endphp
                    <div style="font-size:13.5px; margin-top:4px; color:#ccc;">Recibió: {{ count($pl['occupied'] ?? []) }} ocupadas · {{ count($pl['aseo'] ?? []) }} sucias o en aseo · {{ count($pl['ready'] ?? []) }} limpias{{ count($pl['failure'] ?? []) ? ' · '.count($pl['failure']).' con falla' : '' }} · {{ count($pl['out'] ?? []) }} fuera de servicio{{ $h->details['playrooms_confirmados'] ? ' · confirmado ✓' : '' }}</div>
                @endif
                @if ($h->notes)
                    <div style="font-size:13.5px; margin-top:4px; color:#ccc;">Nota: “{{ $h->notes }}”</div>
                @endif
            </div>
        @empty
            <p class="sub">Todavía no hay entregas de turno.</p>
        @endforelse
    </div>
@endsection
