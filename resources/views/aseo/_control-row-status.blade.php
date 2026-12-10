{{-- Etiqueta de estado de una fila de aseo. Recibe $r. --}}
@if ($r['open'])
    <span class="tag t-info">Aseo en curso</span>
@elseif ($r['pending'])
    <span class="tag t-warn">Falta marcar listo</span>
@elseif ($r['no_record'])
    <span class="tag t-bad" title="Recepción lo dio por listo, pero ninguna mucama escaneó el aseo en el QR">Sin registro de mucama</span>
@elseif ($r['forgotten'])
    <span class="tag t-bad" title="El aseo quedó abierto más de 3 horas: se olvidó terminarlo">Olvidó terminar</span>
@elseif (! $r['booking'])
    <span class="tag t-info" title="Aseo sin salida de cliente en el período (repaso u otra salida)">Sin salida</span>
@elseif ($r['slow'])
    <span class="tag t-warn">Lento</span>
@else
    <span class="tag t-ok">OK</span>
@endif
