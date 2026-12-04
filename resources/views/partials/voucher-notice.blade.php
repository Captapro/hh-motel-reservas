{{-- Qué número escribir en el voucher recién cobrado (MachineVoucher). --}}
@if ($notice = session('voucher_aviso'))
    <div role="status" style="margin:12px auto; max-width:760px; padding:16px 20px; border-radius:12px; text-align:center; font-weight:800; line-height:1.35;
        font-size:{{ $notice['ok'] ? '24px' : '16px' }}; color:#fff; background:{{ $notice['ok'] ? '#1f7a43' : '#9a3b1b' }}; border:2px solid {{ $notice['ok'] ? '#52d68a' : '#ff9b6b' }};">
        {{ $notice['ok'] ? '✍️' : '⚠' }} {{ $notice['text'] }}
    </div>
@endif
