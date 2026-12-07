@extends('admin.layout')

@section('title', 'Cotizaciones')

@section('content')
<style>
    /* Todos los botones de la lista del mismo alto y en una sola línea. */
    .q-actions { display:flex; gap:8px; align-items:center; justify-content:flex-end; }
    .q-actions form { margin:0; display:flex; }
    /* Cuándo: una sola fila, como en el catálogo. */
    .q-when { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)) auto; gap:12px; align-items:end; max-width:900px; }
    .q-when label { margin:0 0 5px; }
    .q-when input, .q-when select { height:44px; margin:0; }
    .q-when .btn { height:44px; white-space:nowrap; padding:0 20px; }
    .q-quick { display:flex; gap:8px; margin-top:12px; align-items:center; flex-wrap:wrap; }
    .q-quick button { height:30px; margin:0; padding:0 14px; border-radius:20px; border:1px solid #ffd2ae !important; background:#fff4eb !important; color:#c2560a !important; font-size:12.5px; font-weight:600; cursor:pointer; }
    .q-quick span { font-size:13px; opacity:.75; margin-left:6px; }
    .q-when label { margin-top:0 !important; }
    @media (max-width:720px) { .q-when { grid-template-columns:1fr 1fr; } .q-when > :first-child, .q-when .btn { grid-column:1 / -1; } }
    .q-list td { vertical-align:middle; padding-top:12px; padding-bottom:12px; }
    .q-list td.actions { display:table-cell; }
    .q-list details summary { margin-top:4px; font-size:12.5px; }
    .q-actions .btn, .q-actions .danger-btn { display:inline-flex; align-items:center; justify-content:center; height:36px; padding:0 14px !important; margin:0; font-size:13px; line-height:1; white-space:nowrap; text-decoration:none; box-sizing:border-box; }
</style>
@php
    $money = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
    $dur = fn ($m) => $m % 60 === 0 ? ($m / 60).' h' : intdiv($m, 60).' h '.($m % 60).' min';
    // Lo escrito en el formulario manda; si no, lo guardado en el borrador.
    $val = fn (string $key, $default = null) => old($key, $draft?->data[$key] ?? $default);
    $chosen = array_map('intval', (array) $val('rooms', []));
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

@if ($drafts->isNotEmpty())
<div class="card">
    <h2>Borradores sin enviar</h2>
    <table class="tbl-compact">
        @foreach ($drafts as $d)
            <tr>
                <td>{{ trim(($d->data['first_name'] ?? '').' '.($d->data['last_name'] ?? '')) ?: 'Sin nombre' }}</td>
                <td>{{ \Carbon\Carbon::parse($d->data['date'].' '.$d->data['time'])->format('d/m H:i') }} · {{ $dur((int) $d->data['duration']) }}</td>
                <td>{{ count($d->data['rooms'] ?? []) }} Playroom(s)</td>
                <td class="sub">guardado {{ $d->updated_at->timezone('America/Santiago')->format('d/m H:i') }}</td>
                <td class="actions">
                    <a class="link" href="{{ route('admin.quotes.index', ['draft' => $d->id]) }}">Seguir editando</a>
                    <form class="inline" method="POST" action="{{ route('admin.quotes.drafts.destroy', $d) }}" onsubmit="return confirm('¿Eliminar este borrador?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="danger-btn">Eliminar</button>
                    </form>
                </td>
            </tr>
        @endforeach
    </table>
</div>
@endif

<div class="card">
    <h2>1. Cuándo</h2>
    @php
        $pickDate = old('date', $search['date'] ?? '');
        $pickTime = old('time', $search['time'] ?? '');
        $pickDuration = (int) old('duration', $search['duration'] ?? 180);
        $today = now()->timezone(config('app.timezone'))->startOfDay();
        $slots = [];
        for ($m = 600; $m <= 1440 + 120; $m += 30) {
            $slots[] = sprintf('%02d:%02d', intdiv($m, 60) % 24, $m % 60);
        }
        // Una hora guardada fuera de la lista no se pierde.
        if ($pickTime !== '' && ! in_array($pickTime, $slots, true)) {
            $slots[] = $pickTime;
        }
    @endphp
    <form method="GET" action="{{ route('admin.quotes.index') }}" id="q-when">
        @if ($draft)<input type="hidden" name="draft" value="{{ $draft->id }}">@endif
        <div class="q-when">
            <div><label for="q-date">Fecha</label><input id="q-date" type="date" name="date" required min="{{ $today->toDateString() }}" value="{{ $pickDate ?: $today->toDateString() }}"></div>
            <div><label for="q-time">Hora de llegada</label>
                <select id="q-time" name="time" required>
                    <option value="">Elige una hora</option>
                    @foreach (collect($slots)->groupBy(fn ($slot) => $slot < '06:00' ? 'Madrugada de esa fecha' : 'Durante el día') as $group => $times)
                        <optgroup label="{{ $group }}">
                            @foreach ($times as $slot)
                                <option value="{{ $slot }}" @selected($pickTime === $slot)>{{ $slot }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div><label for="q-duration">Duración</label>
                <select id="q-duration" name="duration" required>
                    @foreach ($durations as $m)
                        <option value="{{ $m }}" @selected($pickDuration === (int) $m)>{{ $dur($m) }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn">Ver Playrooms libres</button>
        </div>
        <p class="sub" id="q-range" style="margin-top:8px;"></p>
        <div class="q-quick">
            <button type="button" data-days="0">Hoy</button>
            <button type="button" data-days="1">Mañana</button>
            <button type="button" data-weekday="5">Este viernes</button>
            <button type="button" data-weekday="6">Este sábado</button>
            <span id="q-day" aria-live="polite"></span>
        </div>
    </form>
    <script>
        (() => {
            const form = document.getElementById('q-when');
            const date = document.getElementById('q-date');
            const time = document.getElementById('q-time');
            const today = '{{ $today->toDateString() }}';
            const now = '{{ now()->timezone(config('app.timezone'))->format('H:i') }}';
            // Fechas en UTC para que el huso del navegador no cambie el día.
            const base = new Date(today + 'T00:00:00Z');
            const paint = () => {
                document.getElementById('q-day').textContent = date.value
                    ? new Date(date.value + 'T00:00:00Z').toLocaleDateString('es-CL', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' })
                    : '';
                // Hoy: las horas que ya pasaron no se pueden elegir.
                for (const option of time.options) option.disabled = option.value !== '' && date.value === today && option.value <= now;
                if (time.selectedOptions[0]?.disabled) time.value = '';
            };
            form.addEventListener('click', (event) => {
                const quick = event.target.closest('.q-quick button');
                if (!quick) return;
                const days = quick.dataset.weekday ? (Number(quick.dataset.weekday) - base.getUTCDay() + 7) % 7 : Number(quick.dataset.days);
                date.value = new Date(base.getTime() + days * 86400000).toISOString().slice(0, 10);
                paint();
            });
            date.addEventListener('input', paint);
            paint();
        })();
    </script>
    @if ($unavailable->isNotEmpty())
        <p class="sub" style="margin-bottom:4px;"><b>No aparecen en la lista:</b></p>
        @foreach ($unavailable as $reason => $list)
            <p class="sub" style="margin:2px 0;">{{ $list->pluck('room')->implode(', ') }}: {{ $reason }}.</p>
        @endforeach
    @endif
    @if ($problem)
        <p style="color:#e88a9a;">{{ $problem }}</p>
    @elseif ($searched && $options->isEmpty())
        <p style="color:#e88a9a;">No hay Playrooms libres en ese horario. Puedes cotizar un evento o servicio.</p>
    @endif
</div>

@if ($canBuild)
<form method="POST" action="{{ route('admin.quotes.store') }}" id="quote-form">
    @csrf
    <input type="hidden" name="date" value="{{ $search['date'] }}">
    <input type="hidden" name="time" value="{{ $search['time'] }}">
    <input type="hidden" name="duration" value="{{ $search['duration'] }}">
    @if ($draft)<input type="hidden" name="draft_id" value="{{ $draft->id }}">@endif
    @if ($options->isNotEmpty())
    <div class="card">
        <h2>2. Playrooms y personas</h2>
        @php
            $qs = \Carbon\Carbon::parse($search['date'].' '.$search['time']); $qe = $qs->copy()->addMinutes((int) $search['duration']);
        @endphp
        <p class="sub"><strong>{{ $qs->locale('es')->isoFormat('dddd D [de] MMMM') }}</strong> · de {{ $qs->format('H:i') }} a {{ $qe->format('H:i') }}@if ($qe->toDateString() !== $qs->toDateString()) (del día siguiente)@endif · {{ $dur((int) $search['duration']) }}</p>
        <table class="tbl-compact">
            <tr><th></th><th>Playroom</th><th>Valor</th><th>Incluye</th><th>Persona adicional</th><th>Personas</th><th style="text-align:right;">Subtotal</th></tr>
            @foreach ($options as $o)
                @php $id = $o['room']->id; @endphp
                <tr data-row data-price="{{ $o['price'] }}" data-extra="{{ $o['extra_price'] }}" data-base="{{ $o['base'] }}">
                    <td><input type="checkbox" name="rooms[]" value="{{ $id }}" style="width:auto;" aria-label="Elegir {{ $o['room']->name }}" @checked(in_array($id, $chosen, true))></td>
                    <td>{{ $o['room']->name }}</td>
                    <td>{{ $money($o['price']) }}</td>
                    <td>{{ $o['base'] }} personas</td>
                    <td>{{ $money($o['extra_price']) }}</td>
                    <td><input type="number" name="guests[{{ $id }}]" min="1" max="{{ $o['max'] }}" value="{{ old('guests.'.$id, $draft?->data['guests'][$id] ?? $o['base']) }}" style="width:76px;" aria-label="Personas en {{ $o['room']->name }}"> <span class="sub">máx. {{ $o['max'] }}</span></td>
                    <td style="text-align:right;" data-sub>—</td>
                </tr>
            @endforeach
        </table>
        <label for="c-coupon">Cupón de descuento (opcional)</label>
        <input id="c-coupon" name="coupon_code" maxlength="40" value="{{ $val('coupon_code') }}" placeholder="Ej.: DALMORE15" style="max-width:260px; text-transform:uppercase;">
        <p class="sub">Se aplica a cada Playroom con las reglas del cupón (vigencia, horario, topes). Si el cupón no corresponde, te lo dice y no se crea la cotización. Una oferta programada vigente tiene prioridad sobre el cupón. Se descuenta al crear la cotización.</p>
    </div>
    @endif
    <div class="card">
        <h2>Eventos, espacios y servicios</h2>
        <p class="sub">Con tu propio valor: arriendo de un piso o sector, evento, producción, decoración… Pueden ir junto a Playrooms o solos.</p>
        <table class="tbl-compact">
            <tr><th>Qué se cobra</th><th>Cantidad</th><th>Valor unitario</th><th style="text-align:right;">Subtotal</th></tr>
            @php $rows = array_values($val('items', [])); @endphp
            @for ($i = 0; $i < max(4, count($rows) + 1); $i++)
                <tr data-item>
                    <td><input name="items[{{ $i }}][description]" maxlength="150" value="{{ $rows[$i]['description'] ?? '' }}" placeholder="{{ $i === 0 ? 'Ej.: Arriendo 3er piso Sur para evento' : '' }}" aria-label="Descripción {{ $i + 1 }}"></td>
                    <td><input type="number" name="items[{{ $i }}][quantity]" min="1" max="500" value="{{ $rows[$i]['quantity'] ?? 1 }}" style="width:80px;" aria-label="Cantidad {{ $i + 1 }}"></td>
                    <td><input type="number" name="items[{{ $i }}][unit_price]" min="0" step="1" value="{{ $rows[$i]['unit_price'] ?? '' }}" style="width:140px;" placeholder="$" aria-label="Valor {{ $i + 1 }}"></td>
                    <td style="text-align:right;" data-sub>—</td>
                </tr>
            @endfor
        </table>
        <p style="text-align:right; font-size:17px; font-weight:700;">Total: <span id="quote-total">$0</span></p>
        <p class="sub">Un evento sin Playrooms no bloquea habitaciones en el calendario: si usa un sector, bloquéalas aparte.</p>
    </div>
    <div class="card">
        <h2>3. Cliente</h2>
        <div class="row2">
            <div><label for="c-first">Nombre</label><input id="c-first" name="first_name" required value="{{ $val('first_name') }}"></div>
            <div><label for="c-last">Apellido</label><input id="c-last" name="last_name" value="{{ $val('last_name') }}"></div>
        </div>
        <div class="row2">
            <div><label for="c-phone">Teléfono (WhatsApp)</label><input id="c-phone" name="phone" required value="{{ $val('phone') }}" placeholder="+56 9 …"></div>
            <div><label for="c-email">Correo (opcional)</label><input id="c-email" type="email" name="email" value="{{ $val('email') }}"></div>
        </div>
        <p class="sub">Si el teléfono ya es de un cliente, se completan sus datos; lo que cambies actualiza su ficha.</p>
        <label for="c-hold">La cotización vale por</label>
        <select id="c-hold" name="hold_hours" style="max-width:220px;">
            @foreach ($holdHours as $h)
                <option value="{{ $h }}" @selected((int) $val('hold_hours', 24) === $h)>{{ $h }} horas</option>
            @endforeach
        </select>
        <p class="sub">Si no paga en ese plazo, se liberan solos. El plazo nunca pasa de la hora de llegada.</p>
        <label for="c-notes">Nota para el cliente (opcional, la ve en la cotización)</label>
        <textarea id="c-notes" name="notes" rows="2" maxlength="500" placeholder="Ej.: ¡Gracias por elegirnos! Les tendremos todo listo.">{{ $val('notes') }}</textarea>
        <label for="c-internal">Nota interna (solo recepción, el cliente no la ve)</label>
        <textarea id="c-internal" name="internal_notes" rows="2" maxlength="1000" placeholder="Ej.: Convenio Dalmore, 15% autorizado por …">{{ $val('internal_notes') }}</textarea>
        <label for="c-instructions">Indicaciones (una por línea; puedes cambiarlas)</label>
        <textarea id="c-instructions" name="instructions" rows="5" maxlength="1500">{{ $val('instructions', \App\Models\Quote::DEFAULT_INSTRUCTIONS) }}</textarea>
        <p>
            <button type="submit" class="btn">Crear cotización</button>
            <button type="submit" class="btn secondary" formaction="{{ route('admin.quotes.preview') }}" formtarget="_blank" formnovalidate>👁 Vista previa</button>
            <button type="submit" class="btn secondary" name="action" value="draft" formnovalidate>Guardar borrador</button>
        </p>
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
            for (const row of document.querySelectorAll('[data-item]')) {
                const [description, quantity, price] = row.querySelectorAll('input');
                const sub = description.value.trim() ? (Number(quantity.value) || 1) * (Number(price.value) || 0) : 0;
                row.querySelector('[data-sub]').textContent = sub ? money(sub) : '—';
                total += sub;
            }
            document.getElementById('quote-total').textContent = money(total);
        }
        document.getElementById('quote-form').addEventListener('input', refresh);
        refresh();

        // Con el teléfono completo se traen los datos del cliente, sin pisar lo ya escrito.
        const phone = document.getElementById('c-phone');
        phone.addEventListener('change', async () => {
            try {
                const response = await fetch(@json(route('customers.lookup')) + '?phone=' + encodeURIComponent(phone.value), { headers: { Accept: 'application/json' } });
                const data = await response.json();
                if (!data.found) return;
                for (const [id, value] of [['c-first', data.first_name], ['c-last', data.last_name], ['c-email', data.email]]) {
                    const input = document.getElementById(id);
                    if (!input.value && value) input.value = value;
                }
            } catch (e) { /* sin autocompletar: se escribe a mano */ }
        });
    })();
</script>
@endif

<div class="card">
    <h2>Cotizaciones enviadas</h2>
    @if ($annulledCount > 0)
        <p class="sub">@if ($showAnnulled)Mostrando también las anuladas. <a class="link" href="{{ route('admin.quotes.index') }}">Ocultarlas</a>@else Las anuladas (por ejemplo al modificar) no se muestran. <a class="link" href="{{ route('admin.quotes.index', ['anuladas' => 1]) }}">Ver {{ $annulledCount }} anuladas</a>@endif</p>
    @endif
    @if ($quotes->isEmpty())
        <p class="sub">Todavía no hay cotizaciones.</p>
    @else
    <table class="tbl-compact q-list">
        <tr><th>Código</th><th>Cliente</th><th>Llegada</th><th>Playrooms</th><th>Total</th><th>Estado</th><th></th></tr>
        @foreach ($quotes as $q)
            @php
                $state = $q->state();
                $first = $q->bookings->first();
                $url = route('quotes.show', $q->token);
                $message = $q->whatsappMessage($url);
                $waPhone = preg_replace('/\D/', '', (string) $q->customer->phone_e164);
            @endphp
            <tr>
                <td>{{ $q->code }}</td>
                <td>
                    {{ $q->customer->name }}<br><span class="sub">{{ $q->customer->phone_e164 }}@if ($q->customer->email)<br>{{ $q->customer->email }}@endif</span>
                    @php [$qFirst, $qLast] = array_pad(preg_split('/\s+/', trim($q->customer->name), 2), 2, ''); @endphp
                    @if ($q->internal_notes)<br><span class="sub" title="Nota interna">📝 {{ $q->internal_notes }}</span>@endif
                    <details>
                        <summary class="link" style="cursor:pointer;">Editar notas</summary>
                        <form method="POST" action="{{ route('admin.quotes.notes', $q) }}" style="min-width:220px; max-width:320px;">
                            @csrf @method('PUT')
                            <label>Nota para el cliente<textarea name="notes" rows="2" maxlength="500">{{ $q->notes }}</textarea></label>
                            <label>Nota interna (el cliente no la ve)<textarea name="internal_notes" rows="2" maxlength="1000">{{ $q->internal_notes }}</textarea></label>
                            <button type="submit" class="btn secondary">Guardar notas</button>
                        </form>
                    </details>
                    <details>
                        <summary class="link" style="cursor:pointer;">Editar datos</summary>
                        <form method="POST" action="{{ route('admin.quotes.contact', $q) }}" style="min-width:220px; max-width:320px;">
                            @csrf @method('PUT')
                            <p class="sub">Datos del cliente que salen en la cotización. El link no cambia.</p>
                            <label>Nombre<input name="first_name" value="{{ $qFirst }}" required></label>
                            <label>Apellido<input name="last_name" value="{{ $qLast }}"></label>
                            <label>Teléfono (WhatsApp)<input name="phone" value="{{ $q->customer->phone_e164 }}" placeholder="+56 9 …" required></label>
                            <label>Correo (opcional)<input type="email" name="email" value="{{ $q->customer->email }}"></label>
                            <button type="submit" class="btn secondary">Guardar datos</button>
                        </form>
                    </details>
                </td>
                <td>{{ $q->startsAt()?->timezone('America/Santiago')->format('d/m H:i') }}<br><span class="sub">hasta {{ $q->endsAt()?->timezone('America/Santiago')->format('H:i') }} · {{ $q->durationLabel() }}</span></td>
                <td>@foreach ($q->bookings as $b)<a class="link" href="{{ route('reservations.show', $b->code) }}">{{ $b->room?->name }}</a>@if (! $loop->last), @endif @endforeach
                    @foreach ($q->lines() as $line)<div class="sub">{{ $line['description'] }}</div>@endforeach</td>
                <td>{{ $money($q->total()) }}</td>
                <td>
                    @if ($state === 'pagada') <span class="pill" style="background:#1d3b2a; color:#6fd39a;">PAGADA</span>
                    @elseif ($state === 'pendiente') <span class="pill pill-warn">POR PAGAR</span><br><span class="sub">hasta {{ $q->expires_at->timezone('America/Santiago')->format('d/m H:i') }}</span>
                    @else <span class="pill pill-bad">{{ strtoupper($state) }}</span>
                    @endif
                </td>
                <td class="actions">
                    <div class="q-actions">
                    <a class="btn secondary" href="{{ $url }}" target="_blank" rel="noopener">Ver</a>
                    @if ($state === 'pendiente')
                        <button type="button" class="btn secondary" data-copy="{{ $url }}">Copiar link</button>
                        <a class="btn secondary" href="https://wa.me/{{ $waPhone }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener">WhatsApp</a>
                        <details style="flex-basis:100%;">
                            <summary class="link" style="cursor:pointer;">Ver / editar mensaje</summary>
                            <div style="min-width:260px; max-width:360px;">
                                <textarea rows="9" data-msg style="width:100%;">{{ $message }}</textarea>
                                <button type="button" class="btn secondary" data-msg-copy>Copiar mensaje</button>
                                <a class="btn secondary" data-msg-wa data-phone="{{ $waPhone }}" href="#" target="_blank" rel="noopener">Abrir WhatsApp</a>
                            </div>
                        </details>
                        <form class="inline" method="POST" action="{{ route('admin.quotes.reopen', $q) }}" onsubmit="return confirm('Se abre {{ $q->code }} para modificarla y se liberan los Playrooms. El link seguirá siendo el mismo, pero mostrará la cotización como anulada hasta que la crees de nuevo. ¿Seguir?')">
                            @csrf
                            <button type="submit" class="btn secondary">Modificar</button>
                        </form>
                        <form class="inline" method="POST" action="{{ route('admin.quotes.destroy', $q) }}" onsubmit="return confirm('¿Anular {{ $q->code }} y liberar los Playrooms?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="danger-btn">Anular</button>
                        </form>
                    @endif
                    @if (in_array($state, ['anulada', 'vencida'], true) && $q->bookings->every(fn ($b) => $b->paidAmount() <= 0) && ! $q->counter_sale_id)
                        <form class="inline" method="POST" action="{{ route('admin.quotes.forget', $q) }}" onsubmit="return confirm('¿Eliminar {{ $q->code }} de la lista? Las reservas canceladas se conservan.')">
                            @csrf @method('DELETE')
                            <button type="submit" class="danger-btn">Eliminar</button>
                        </form>
                    @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </table>
    @endif
</div>
<script>
    (() => {
        const t = document.getElementById('q-time'), d = document.getElementById('q-duration'), out = document.getElementById('q-range');
        if (!t || !d || !out) return;
        const show = () => {
            if (!t.value) { out.textContent = ''; return; }
            const [h, m] = t.value.split(':').map(Number);
            const total = h * 60 + m + Number(d.value);
            const end = String(Math.floor(total / 60) % 24).padStart(2, '0') + ':' + String(total % 60).padStart(2, '0');
            out.textContent = 'Llegan a las ' + t.value + ' y salen a las ' + end + (total >= 1440 ? ' (del día siguiente)' : '') + ' · ' + d.options[d.selectedIndex].text;
        };
        // Si ya hay una cotización armada y cambias fecha, hora o duración, se guarda lo escrito como borrador
        // y se recalculan los Playrooms, precios y detalles con el horario nuevo.
        const dt = document.getElementById('q-date'), form = document.getElementById('quote-form');
        const searched = form ? { date: form.querySelector('[name=date]').value, time: form.querySelector('[name=time]').value, duration: form.querySelector('[name=duration]').value } : null;
        let busy = false;
        const guard = () => {
            show();
            if (!form || busy || !t.value || !dt.value) return;
            if (dt.value === searched.date && t.value === searched.time && d.value === searched.duration) return;
            busy = true;
            form.querySelector('[name=date]').value = dt.value;
            form.querySelector('[name=time]').value = t.value;
            form.querySelector('[name=duration]').value = d.value;
            const act = document.createElement('input'); act.type = 'hidden'; act.name = 'action'; act.value = 'draft'; form.appendChild(act);
            form.noValidate = true;
            out.textContent = 'Actualizando precios y detalles con el horario nuevo…';
            form.submit();
        };
        t.addEventListener('change', guard); d.addEventListener('change', guard); dt.addEventListener('change', guard); show();
    })();
    document.querySelectorAll('[data-msg]').forEach((area) => {
        const box = area.parentElement;
        const wa = box.querySelector('[data-msg-wa]');
        const sync = () => { wa.href = 'https://wa.me/' + wa.dataset.phone + '?text=' + encodeURIComponent(area.value); };
        area.addEventListener('input', sync); sync();
        box.querySelector('[data-msg-copy]').addEventListener('click', async (e) => {
            try { await navigator.clipboard.writeText(area.value); e.target.textContent = 'Copiado ✓'; }
            catch (err) { window.prompt('Copia el mensaje:', area.value); }
        });
    });
    document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(button.dataset.copy); button.textContent = 'Copiado ✓'; }
        catch (e) { window.prompt('Copia el link:', button.dataset.copy); }
    }));
</script>
@endsection
