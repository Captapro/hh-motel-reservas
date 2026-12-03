@extends('contador.layout')
@section('title', 'Resumen')
@section('content')
    @php $money = fn ($n) => ($n < 0 ? '−$' : '$').number_format(abs((int) $n), 0, ',', '.'); @endphp
    @include('contador._month', ['heading' => 'Resumen', 'lead' => 'La venta se cuenta el día en que se usa la pieza; lo cobrado, el día en que entra la plata. Toca un día para ver cómo cuadra.', 'routeName' => 'contador.index', 'exports' => [['Resumen diario (CSV)', 'csv']]])

    @if ($noDoc > 0)
        <div class="alert">⚠ {{ $noDoc }} cobro(s) con tarjeta/efectivo/transferencia no tienen N° de voucher ni de boleta. Están marcados en el <a href="{{ route('contador.pagos', ['mes' => $first->format('Y-m')]) }}">libro de cobros</a>.</div>
    @endif

    <div class="kpis">
        <div class="kpi"><div class="k">Venta total · por día de uso</div><div class="v">{{ $money($sold) }}</div><div class="n">{{ $rooms }} Playroom(s) pagados</div></div>
        <div class="kpi"><div class="k">Alojamiento</div><div class="v">{{ $money($lodging) }}</div><div class="n">descuentos aplicados {{ $money($discounts) }}</div></div>
        <div class="kpi"><div class="k">Extras y consumos</div><div class="v">{{ $money($extras) }}</div>@if ($counterCount)<div class="n">incluye {{ $counterCount }} venta(s) suelta(s) sin reserva · {{ $money($counterTotal) }}</div>@endif</div>
        <div class="kpi"><div class="k">Cobrado en el mes · por día de pago</div><div class="v">{{ $money($collected) }}</div><div class="n">pagos aprobados{{ $counterCount ? ' y ventas sueltas' : '' }}</div></div>
        <div class="kpi"><div class="k">Devoluciones</div><div class="v">{{ $money($refunded) }}</div><div class="n">{{ $refundCount }} devolución(es)</div></div>
        <div class="kpi"><div class="k">IVA contenido (ref.)</div><div class="v">{{ $money($iva) }}</div><div class="n">neto {{ $money($net) }} · 19 % sobre venta total</div></div>
    </div>

    <div class="note">El IVA es referencial (19 % incluido en el precio). La fuente tributaria son las boletas emitidas. Las planillas se descargan en CSV separado por «;» para abrir directo en Excel.</div>

    <div class="card">
        <h2>Cobros por medio de pago</h2>
        <table>
            <thead><tr><th>Medio</th><th class="num">Cobros</th><th class="num">Monto</th></tr></thead>
            <tbody>
                @forelse ($byMethod as $m)
                    <tr><td>{{ $m['label'] }}</td><td class="num">{{ $m['count'] }}</td><td class="num">{{ $money($m['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="muted">Sin cobros este mes.</td></tr>
                @endforelse
            </tbody>
            @if ($byMethod->isNotEmpty())<tfoot><tr><td>Total</td><td class="num">{{ $byMethod->sum('count') }}</td><td class="num">{{ $money($collected) }}</td></tr></tfoot>@endif
        </table>
    </div>

    <div class="card">
        <style>
            .dia-link { text-decoration:none; font-weight:600; white-space:nowrap; }
            .dia-link::before { content:'▸'; display:inline-block; width:15px; }
            .dia-link[aria-expanded="true"]::before { content:'▾'; }
            tr.dia-det > td, tbody tr.dia-det:hover > td { background:#fff7ed; padding:0 10px 12px 25px; }
            .dia-cuadre { max-width:760px; background:#fff; border:1px solid var(--line); border-radius:10px; padding:12px 16px; }
            .dia-cuadre h3 { font-size:14px; margin:0; }
        </style>
        <h2>Día por día</h2>
        <p class="muted" style="margin:-4px 0 10px; font-size:13px;">Toca una fecha para desplegar cómo cuadra ese día; tócala de nuevo para cerrarlo.</p>
        <table>
            <thead><tr><th>Fecha</th><th class="num">Playrooms</th><th class="num">Alojamiento</th><th class="num">Extras</th><th class="num">Venta (por día de uso)</th><th class="num">Cobrado (por día de pago)</th></tr></thead>
            <tbody>
                @forelse ($daily as $r)
                    <tr>
                        @php $abierto = $bridge && $bridgeDay->isSameDay($r['date']); @endphp
                        <td><a class="dia-link" aria-expanded="{{ $abierto ? 'true' : 'false' }}" href="{{ route('contador.index', ['mes' => $first->format('Y-m'), 'dia' => $r['date']->toDateString()]) }}#cuadre">{{ ucfirst($r['date']->locale('es')->isoFormat('ddd D/MM')) }}</a></td>
                        <td class="num">{{ $r['rooms'] }}</td><td class="num">{{ $money($r['lodging']) }}</td><td class="num">{{ $money($r['extras']) }}</td>
                        <td class="num">{{ $money($r['lodging'] + $r['extras']) }}</td><td class="num">{{ $money($r['collected']) }}</td>
                    </tr>
                    @if ($abierto)
                        <tr class="dia-det"><td colspan="6"><div class="dia-cuadre" id="cuadre">
                            <h3>Cómo cuadra el {{ $bridgeDay->locale('es')->isoFormat('dddd D [de] MMMM') }}</h3>
                            @include('partials.day-bridge', ['bridge' => $bridge, 'bookingRoute' => 'contador.reserva'])
                        </div></td></tr>
                    @endif
                @empty
                    <tr><td colspan="6" class="muted">Sin movimientos este mes.</td></tr>
                @endforelse
            </tbody>
            @if ($daily->isNotEmpty())<tfoot><tr><td>Total</td><td class="num">{{ $rooms }}</td><td class="num">{{ $money($lodging) }}</td><td class="num">{{ $money($extras) }}</td><td class="num">{{ $money($sold) }}</td><td class="num">{{ $money($collected) }}</td></tr></tfoot>@endif
        </table>
    </div>

    {{-- El detalle se despliega bajo su fecha sin recargar; sin JavaScript el enlace igual lo muestra. --}}
    <script>
        document.querySelectorAll('.dia-link').forEach(link => link.addEventListener('click', async event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey) return;
            event.preventDefault();
            const row = link.closest('tr');
            if (row.nextElementSibling?.classList.contains('dia-det')) {
                row.nextElementSibling.remove();
                link.setAttribute('aria-expanded', 'false');
                return;
            }
            link.setAttribute('aria-expanded', 'true');
            const det = document.createElement('tr');
            det.className = 'dia-det';
            det.innerHTML = '<td colspan="6"><div class="dia-cuadre">Cargando…</div></td>';
            row.after(det);
            try {
                const response = await fetch(link.href, { credentials: 'same-origin' });
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                det.querySelector('.dia-cuadre').innerHTML = page.getElementById('cuadre').innerHTML;
            } catch (error) {
                window.location.href = link.href;
            }
        }));
    </script>
@endsection
