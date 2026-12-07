<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    @page { margin: {{ $single ? '0' : '5mm 6mm' }}; }
    body { margin:0; font-family: DejaVu Sans, sans-serif; color:#1a1a1a; }
    table.sheet { border-collapse:separate; border-spacing:{{ $single ? '0' : '2.5mm' }}; margin:0 auto; }
    td.slot { padding:0; vertical-align:top; }
    /* Marco de corte: línea punteada por donde se corta, a 2 mm por fuera de la tarjeta. */
    .cut { padding:2mm; width:{{ $w }}mm; height:{{ $h }}mm; border:0.25mm dashed #8a8a8a; overflow:hidden; page-break-inside:avoid; }
    /* Marco de tarjeta: el borde naranja con las puntas redondeadas. */
    .card { width:{{ $w - 1.6 }}mm; height:{{ $h - 1.6 }}mm; margin:0; border:0.8mm solid #ff7918; border-radius:4mm; text-align:center; position:relative; }
    .inner { margin:2.2mm; border:0.25mm solid #f4c9a3; border-radius:2.6mm; height:{{ $h - 2 * 0.8 - 2 * 2.2 - 0.5 - 1.6 }}mm; }
    .name { font-weight:bold; letter-spacing:.2mm; padding:5.5mm 1.5mm 0; height:10mm; line-height:1.1; }
    .name.long { font-size:12.5pt; padding-top:4.5mm; }
    .name.short { font-size:{{ $nameSize }}pt; }
    .logo { width:{{ $w - 25 }}mm; margin-top:4mm; }
    .qr { width:{{ $w - 17 }}mm; height:{{ $w - 17 }}mm; margin-top:3mm; }
</style>
</head>
<body>
@if ($single)
    @php $c = $cards[0]; @endphp
    <div class="cut"><div class="card"><div class="inner">
        <div class="name {{ mb_strlen($c['name']) > 9 ? 'long' : 'short' }}">{{ $c['name'] }}</div>
        <img class="qr" src="{{ $c['qr'] }}" alt=""><br><img class="logo" src="{{ $logo }}" alt="">
    </div></div></div>
@else
    <table class="sheet">
        @foreach (array_chunk($cards, 3) as $row)
            <tr>
                @foreach ($row as $c)
                    <td class="slot"><div class="cut"><div class="card"><div class="inner">
                        <div class="name {{ mb_strlen($c['name']) > 9 ? 'long' : 'short' }}">{{ $c['name'] }}</div>
                        <img class="qr" src="{{ $c['qr'] }}" alt=""><br><img class="logo" src="{{ $logo }}" alt="">
                    </div></div></div></td>
                @endforeach
            </tr>
            @if ($loop->iteration % 3 === 0 && ! $loop->last)
                </table><div style="page-break-after:always;"></div><table class="sheet">
            @endif
        @endforeach
    </table>
@endif
</body>
</html>
