@extends('admin.layout')

@section('title', 'Cotizaciones')

@section('content')
@php
    $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
    $dur = fn ($m) => $m % 60 === 0 ? ($m / 60).' h' : intdiv($m, 60).' h '.($m % 60).' min';
@endphp
<div class="page-head">
    <div>
        <h1>Cotizaciones</h1>
        <p class="sub">Varios Playrooms para un mismo grupo, con un solo link de pago por el total.</p>
    </div>
</div>
@if ($errors->any())
    <div class="errors">{{ $errors->first() }}</div>
@endif

<div class="card">
    <h2>1. Cuándo</h2>
    <form method="GET" action="{{ route('admin.quotes.index') }}" class="add-row">
        <div><label for="q-date">Fecha</label><input id="q-date" type="date" name="date" required value="{{ old('date', $search['date'] ?? '') }}"></div>
        <div><label for="q-time">Hora de llegada</label><input id="q-time" type="time" name="time" required value="{{ old('time', $search['time'] ?? '') }}"></div>
        <div><label for="q-duration">Duración</label>
            <select id="q-duration" name="duration" required>
                @foreach ($durations as $m)
                    <option value="{{ $m }}" @selected((int) old('duration', $search['duration'] ?? 180) === (int) $m)>{{ $dur($m) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn secondary">Ver Playrooms libres</button>
    </form>
    @if ($problem)
        <p style="color:#e88a9a;">{{ $problem }}</p>
    @elseif ($searched && $options->isEmpty())
        <p style="color:#e88a9a;">No hay Playrooms libres en ese horario.</p>
    @endif
</div>

@if ($options->isNotEmpty())
<form method="POST" action="{{ route('admin.quotes.store') }}" id="quote-form">
    @csrf
    <input type="hidden" name="date" value="{{ $search['date'] }}">
    <input type="hidden" name="time" value="{{ $search['time'] }}">
    <input type="hidden" name="duration" value="{{ $search['duration'] }}">
    <div class="card">
        <h2>2. Playrooms y personas</h2>
        <table class="tbl-compact">
            <tr><th></th><th>Playroom</th><th>Valor</th><th>Incluye</th><th>Persona adicional</th><th>Personas</th><th style="text-align:right;">Subtotal</th></tr>
            @foreach ($options as $o)
                @php $id = $o['room']->id; @endphp
                <tr data-row data-price="{{ $o['price'] }}" data-extra="{{ $o['extra_price'] }}" data-base="{{ $o['base'] }}">
                    <td><input type="checkbox" name="rooms[]" value="{{ $id }}" style="width:auto;" aria-label="Elegir {{ $o['room']->name }}" @checked(in_array($id, (array) old('rooms', [])))></td>
                    <td>{{ $o['room']->name }}</td>
                    <td>{{ $money($o['price']) }}</td>
                    <td>{{ $o['base'] }} personas</td>
                    <td>{{ $money($o['extra_price']) }}</td>
                    <td><input type="number" name="guests[{{ $id }}]" min="1" max="{{ $o['max'] }}" value="{{ old('guests.'.$id, $o['base']) }}" style="width:76px;" aria-label="Personas en {{ $o['room']->name }}"> <span class="sub">máx. {{ $o['max'] }}</span></td>
                    <td style="text-align:right;" data-sub>—</td>
                </tr>
            @endforeach
        </table>
        <p style="text-align:right; font-size:17px; font-weight:700;">Total: <span id="quote-total">$0</span></p>
        <p class="sub" style="text-align:right;">Si hay una oferta vigente se descuenta al crear la cotización.</p>
    </div>
    <div class="card">
        <h2>3. Cliente</h2>
        <div class="row2">
            <div><label for="c-name">Nombre</label><input id="c-name" name="name" required value="{{ old('name') }}"></div>
            <div><label for="c-phone">Teléfono (WhatsApp)</label><input id="c-phone" name="phone" required value="{{ old('phone') }}" placeholder="+56 9 …"></div>
            <div><label for="c-email">Correo (opcional)</label><input id="c-email" type="email" name="email" value="{{ old('email') }}"></div>
        </div>
        <label for="c-hold">Guardar los Playrooms por</label>
        <select id="c-hold" name="hold_hours" style="max-width:220px;">
            @foreach ($holdHours as $h)
                <option value="{{ $h }}" @selected((int) old('hold_hours', 24) === $h)>{{ $h }} horas</option>
            @endforeach
        </select>
        <p class="sub">Si no paga en ese plazo, se liberan solos. El plazo nunca pasa de la hora de llegada.</p>
        <label for="c-notes">Mensaje para el cliente (opcional, lo ve en la cotización)</label>
        <textarea id="c-notes" name="notes" rows="2" maxlength="500">{{ old('notes') }}</textarea>
        <p><button type="submit" class="btn">Crear cotización y guardar Playrooms</button></p>
    </div>
</form>
<script>
    (function () {
        const rows = [...document.querySelectorAll('[data-row]')];
        const money = (n) => '$' + n.toLocaleString('es-CL');
        function refresh() {
            let total = 0;
            for (const row of rows) {
                const on = row.querySelector('input[type=checkbox]').checked;
                const guests = Number(row.querySelector('input[type=number]').value) || 0;
                const sub = Number(row.dataset.price) + Math.max(0, guests - Number(row.dataset.base)) * Number(row.dataset.extra);
                row.querySelector('[data-sub]').textContent = on ? money(sub) : '—';
                if (on) total += sub;
            }
            document.getElementById('quote-total').textContent = money(total);
        }
        document.getElementById('quote-form').addEventListener('input', refresh);
        refresh();
    })();
</script>
@endif

<div class="card">
    <h2>Cotizaciones enviadas</h2>
    @if ($quotes->isEmpty())
        <p class="sub">Todavía no hay cotizaciones.</p>
    @else
    <table class="tbl-compact">
        <tr><th>Código</th><th>Cliente</th><th>Llegada</th><th>Playrooms</th><th>Total</th><th>Estado</th><th></th></tr>
        @foreach ($quotes as $q)
            @php
                $state = $q->state();
                $first = $q->bookings->first();
                $url = route('quotes.show', $q->token);
                $message = 'Hola '.$q->customer->name.', esta es tu cotización '.$q->code.' de HH Motel por '.$money($q->total()).'. La puedes revisar y pagar aquí: '.$url;
            @endphp
            <tr>
                <td>{{ $q->code }}</td>
                <td>{{ $q->customer->name }}<br><span class="sub">{{ $q->customer->phone_e164 }}</span></td>
                <td>{{ $first?->starts_at->timezone('America/Santiago')->format('d/m H:i') }}</td>
                <td>@foreach ($q->bookings as $b)<a class="link" href="{{ route('reservations.show', $b->code) }}">{{ $b->room?->name }}</a>@if (! $loop->last), @endif @endforeach</td>
                <td>{{ $money($q->total()) }}</td>
                <td>
                    @if ($state === 'pagada') <span class="pill" style="background:#1d3b2a; color:#6fd39a;">PAGADA</span>
                    @elseif ($state === 'pendiente') <span class="pill pill-warn">POR PAGAR</span><br><span class="sub">hasta {{ $q->expires_at->timezone('America/Santiago')->format('d/m H:i') }}</span>
                    @else <span class="pill pill-bad">{{ strtoupper($state) }}</span>
                    @endif
                </td>
                <td class="actions">
                    <a class="link" href="{{ $url }}" target="_blank" rel="noopener">Ver</a>
                    @if ($state === 'pendiente')
                        <button type="button" class="btn secondary" data-copy="{{ $url }}">Copiar link</button>
                        <a class="link" href="https://wa.me/{{ preg_replace('/\D/', '', (string) $q->customer->phone_e164) }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener">WhatsApp</a>
                        <form class="inline" method="POST" action="{{ route('admin.quotes.destroy', $q) }}" onsubmit="return confirm('¿Anular {{ $q->code }} y liberar los Playrooms?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="danger-btn">Anular</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
    @endif
</div>
<script>
    document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(button.dataset.copy); button.textContent = 'Copiado ✓'; }
        catch (e) { window.prompt('Copia el link:', button.dataset.copy); }
    }));
</script>
@endsection
