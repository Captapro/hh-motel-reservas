<div class="card {{ $class }}">
    <div class="amount">{{ $money($c['amount']) }} <span style="font-size:14px;font-weight:600;color:#ccc;">· {{ $c['type'] }}{{ $c['correlative'] ? ' · voucher V'.$c['correlative'] : '' }}</span></div>
    <div class="meta">Cobrado el {{ $c['at']->format('d-m') }} a las {{ $c['at']->format('H:i') }} · operación {{ $c['id'] }}</div>

    <div class="label">¿De quién es? Estadías en curso a esa hora:</div>
    <div class="stays">
        @forelse ($c['stays'] as $b)
            <a class="stay" href="{{ route('reservations.show', $b->code) }}">{{ $b->room?->name }} · {{ $b->customer?->name }} <span style="color:#999;">({{ $b->starts_at->format('H:i') }})</span></a>
        @empty
            <span class="meta">No había estadías en curso a esa hora.</span>
        @endforelse
        <a class="stay" href="{{ route('cash.counter.index') }}">Es una venta suelta →</a>
    </div>

    @if (auth()->user()->isAdministrador())
        <details>
            <summary>Liberar sin registrar (solo administrador)</summary>
            <form method="POST" action="{{ route('machine.release', $c['id']) }}">
                @csrf
                <textarea name="reason" rows="2" maxlength="255" placeholder="Motivo: por ejemplo, fue una prueba de la máquina y se devolvió" required></textarea>
                <button class="btn secondary" type="submit">Liberar</button>
            </form>
        </details>
    @endif
</div>
