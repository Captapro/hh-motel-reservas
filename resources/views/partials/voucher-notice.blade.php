{{-- Qué número escribir en el voucher recién cobrado (MachineVoucher). Franja delgada: no debe mover el tablero. --}}
@if ($notice = session('voucher_aviso'))
    <div role="status" style="margin:6px auto; max-width:760px; padding:6px 36px 6px 12px; position:relative; border-radius:8px; text-align:center; font-weight:700; line-height:1.3;
        font-size:{{ $notice['ok'] ? '15px' : '13px' }}; color:#fff; background:{{ $notice['ok'] ? '#1f7a43' : '#9a3b1b' }}; border:1px solid {{ $notice['ok'] ? '#52d68a' : '#ff9b6b' }};">
        {{ $notice['ok'] ? '✍️' : '⚠' }} {{ $notice['text'] }}
        <button type="button" aria-label="Cerrar aviso" onclick="this.parentElement.remove()" style="position:absolute; right:6px; top:50%; transform:translateY(-50%); background:transparent; border:0; color:#fff; font-size:16px; line-height:1; cursor:pointer; padding:4px 6px;">✕</button>
    </div>
@endif
