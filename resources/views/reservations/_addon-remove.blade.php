{{-- Consumo mal cargado: administración lo quita con motivo y vuelve al inventario.
     También en ventas finalizadas (si está pagado, primero se anula o devuelve el pago). --}}
@if (auth()->user()?->isAdministrador() && ! in_array($booking->booking_status, ['CANCELADA', 'EXPIRADA', 'NO_SHOW'], true))
    <details style="margin:-6px 0 12px;">
        <summary style="cursor:pointer; font-size:12.5px; color:#f0a3a3;">Quitar este consumo (se cargó por error)</summary>
        <form method="POST" action="{{ route('addons.destroy', [$booking->code, $addon->id]) }}" style="display:flex; gap:8px; flex-wrap:wrap; margin-top:8px;">
            @csrf
            @method('DELETE')
            <input type="text" id="quitar-consumo-{{ $addon->id }}" name="reason" required minlength="5" maxlength="300" placeholder="Motivo (queda registrado)" style="flex:1; min-width:180px;">
            @if (($combos ?? collect())->isNotEmpty())
                <select name="replace_combo" aria-label="Reemplazar por" style="min-width:180px;">
                    <option value="">Solo quitar (sin reemplazo)</option>
                    @foreach ($combos as $c)<option value="{{ $c->id }}">Reemplazar por: {{ $c->name }}</option>@endforeach
                </select>
            @endif
            <button type="submit" class="btn" style="background:#7f1d1d; color:#fff;">Quitar y devolver al inventario</button>
        </form>
    </details>
@endif
