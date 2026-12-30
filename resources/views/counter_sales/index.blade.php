<!doctype html>
<html lang="es" style="background:#111;color:#eee">
<head>
    <meta charset="utf-8"><meta name="color-scheme" content="dark">
    <title>Venta suelta — HH Motel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, "Segoe UI", sans-serif; margin: 0; }
        .page-inner { max-width: 1400px; margin: 0; padding: 18px 24px 40px; }
        .topline { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; margin-bottom: 14px; }
        h1 { font-size: 22px; margin:0; display:inline-block; }
        .day-label { color:#6b7280; font-size:14px; margin-left:12px; }
        .sub { color:#6b7280; font-size:13px; margin:4px 0 0; }
        .nav-day { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
        .nav-day a { color:#374151; text-decoration:none; background:#fff; border:1px solid #d1d5db; padding:8px 14px; border-radius:7px; font-size:13px; }
        .nav-day a:hover { border-color:#ff7918; }
        .banner { background:#ecfdf5; border:1px solid #10b981; color:#065f46; padding:10px 16px; border-radius:9px; margin-bottom:14px; font-size:14px; font-weight:600; }
        .errors { background:#fef2f2; border:1px solid #f87171; color:#991b1b; padding:10px 12px; border-radius:8px; margin-bottom: 14px; font-size:13.5px; }
        .panel { border-radius:12px; padding:16px 18px; margin-bottom:16px; }
        .panel h2 { font-size:13px; text-transform:uppercase; letter-spacing:.05em; color:#6b7280; margin:0 0 6px; }
        .hint { font-size:12.5px; color:#888; margin:0 0 10px; line-height:1.45; }

        /* Esta pantalla es de la sección Caja: se ve en el tema claro
           (partials.navbar inyecta hh-light.css). Los colores van ya en claro;
           #cs-form gana a los !important genéricos de los campos. */
        .cs-cat { font-size:10.5px; text-transform:uppercase; letter-spacing:.06em; color:#6b7280; margin:14px 0 6px; font-weight:700; }
        .cs-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(175px, 1fr)); gap:8px; }
        .cs-tile { display:flex; flex-direction:column; gap:6px; padding:10px 11px; background:#fff; border:1px solid #e5e7eb; border-radius:10px; }
        .cs-tile:has(.qty.has) { border-color:#ff7918; background:#fff7ed; box-shadow:0 0 0 2px #ff791826; }
        .cs-tile.out { display:none; }
        .cs-tile:has(> .cc-box.cc-open) { grid-column: span 2; }
        .show-out .cs-tile.out { display:flex; opacity:.45; }
        .cs-tile.hide, .cs-block.hide { display:none !important; }
        .cs-name { font-size:13.5px; font-weight:700; color:#111827; line-height:1.25; min-height:34px; }
        .cs-items { font-size:11.5px; color:#6b7280; line-height:1.3; }
        .cs-meta { display:flex; justify-content:space-between; align-items:baseline; gap:6px; }
        .cs-price { font-size:15px; font-weight:800; color:#ea580c; }
        .cs-stock { font-size:11.5px; color:#6b7280; }
        .cs-tile.low .cs-stock { color:#b45309; font-weight:700; }
        #cs-form .qty { display:flex; align-items:center; justify-content:space-between; gap:2px; }
        #cs-form .qty button { width:34px; height:32px; margin:0; padding:0; border-radius:7px; background:#fff; border:1px solid #d1d5db; color:#374151; font-size:17px; line-height:1; font-weight:600; cursor:pointer; }
        #cs-form .qty button:hover:not(:disabled) { border-color:#ff7918; color:#ea580c; }
        #cs-form .qty button:disabled { opacity:.4; cursor:default; }
        #cs-form .qty input[type=number] { width:40px; height:30px; padding:0 !important; text-align:center; background:transparent !important; border:none !important; box-shadow:none !important; color:#9ca3af !important; font-size:16px; font-weight:700; -moz-appearance:textfield; appearance:textfield; }
        #cs-form .qty input::-webkit-inner-spin-button, #cs-form .qty input::-webkit-outer-spin-button { -webkit-appearance:none; margin:0; }
        #cs-form .qty.has input[type=number] { color:#ea580c !important; }
        .cs-tools { display:flex; flex-wrap:wrap; align-items:center; gap:8px 12px; margin:4px 0; }
        .cs-tools input[type=search] { flex:1 1 220px; min-width:0; }
        #cs-form .cs-chips { display:flex; flex-wrap:wrap; gap:6px; }
        #cs-form .cs-chips button { padding:6px 12px; border-radius:999px; background:#fff; border:1px solid #d1d5db; color:#374151; font-size:12.5px; font-weight:600; cursor:pointer; }
        #cs-form .cs-chips button.on { background:#ff7918; border-color:#ff7918; color:#fff; }
        .cs-show-out { display:flex; align-items:center; gap:6px; font-size:12.5px; color:#6b7280; cursor:pointer; }

        /* Cobro */
        .pay-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px; }
        label.f { display:flex; flex-direction:column; gap:5px; font-size:12.5px; color:#374151; font-weight:700; }
        label.f small { font-weight:400; color:#6b7280; }
        input, select, textarea { width:100%; padding:10px 12px; border-radius:7px; font-size:14px; font-family:inherit; }
        .methods { display:flex; flex-wrap:wrap; gap:8px; margin:2px 0 12px; }
        .methods label { display:flex; align-items:center; gap:7px; padding:9px 14px; background:#fff; border:1.5px solid #d1d5db; border-radius:9px; cursor:pointer; font-size:14px; font-weight:600; color:#374151; }
        .methods label:has(input:checked) { border-color:#ff7918; background:#fff7ed; color:#c2410c; }
        .methods input { width:auto; margin:0; }
        .bar { position:sticky; bottom:0; z-index:5; display:flex; justify-content:flex-end; align-items:center; gap:14px; margin-top:14px; padding:12px 0 4px; background:linear-gradient(to top, #fff 75%, rgba(255,255,255,0)); flex-wrap:wrap; }
        .bar .sum { font-size:14px; font-family:ui-monospace,monospace; color:#6b7280; }
        .bar .sum.has { color:#111827; font-weight:700; }
        #cs-form button.submit { background:#ff7918; color:#fff; border:none; padding:11px 22px; border-radius:9px; font-size:15px; font-weight:700; cursor:pointer; }
        #cs-form button.submit:disabled { background:#e5e7eb; color:#9ca3af; cursor:not-allowed; }
        .warn { background:#fffbeb; border:1px solid #f59e0b; color:#92400e; padding:10px 12px; border-radius:8px; font-size:13px; margin-top:10px; }
        .warn label { display:flex; gap:8px; align-items:center; margin-top:6px; font-weight:700; color:#92400e; }
        .warn input { width:auto; }

        /* Listado del día */
        table.g { width:100%; border-collapse:collapse; font-size:13.5px; }
        table.g th { text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.04em; padding:8px 10px; }
        table.g td { padding:9px 10px; border-bottom:1px solid #eef0f3; vertical-align:top; }
        table.g td.n { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; font-weight:700; }
        table.g tr.voided td { color:#9ca3af; }
        table.g tr.voided td.n { text-decoration:line-through; }
        table.g tr:target td { background:#fff7ed; }
        .tag { display:inline-block; font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; background:#fee2e2; color:#b91c1c; }
        .muted { color:#6b7280; font-size:12px; }
        .table-wrap { overflow-x:auto; }
        details.void summary { cursor:pointer; color:#b91c1c; font-size:12.5px; margin-top:4px; }
        details.void form { display:flex; gap:8px; flex-wrap:wrap; margin-top:8px; }
        details.void button { background:#b91c1c; color:#fff; border:0; border-radius:7px; padding:8px 12px; font-weight:700; cursor:pointer; }
        .empty { color:#6b7280; font-size:14px; padding: 20px 0; text-align:center; }
    </style>
</head>
<body>
    @include('partials.navbar')
    @php
        $m = fn ($n) => '$'.number_format((int) $n, 0, ',', '.');
        $catLabels = ['bebida' => 'Bebidas', 'snack' => 'Snacks', 'sexshop' => 'Sexshop', 'servicio' => 'Servicios', 'cortesia' => 'Cortesía'];
        $productGroups = $products->sortBy(fn ($p) => [$p->isOutOfStock() ? 1 : 0, $p->display_order, $p->name])->groupBy(fn ($p) => $p->category ?: 'otros');
        $outCount = $products->filter->isOutOfStock()->count() + $combos->filter->isOutOfStock()->count();
        $oldMethod = (string) old('payment_method_id');
    @endphp
    <div class="page-inner">
    <div class="topline">
        <div>
            <h1>Venta suelta</h1><span class="day-label">{{ ucfirst($day->locale('es')->isoFormat('dddd D [de] MMMM')) }}</span>
            <p class="sub">Productos y packs que se venden en recepción sin Playroom ni reserva. Suma en la caja y en las ventas del día.</p>
        </div>
        <div class="nav-day">
            <a href="{{ route('cash.counter.index', ['dia' => $day->copy()->subDay()->toDateString()]) }}">← Día anterior</a>
            @unless ($isToday)
                <a href="{{ route('cash.counter.index') }}">Ir a hoy</a>
                <a href="{{ route('cash.counter.index', ['dia' => $day->copy()->addDay()->toDateString()]) }}">Día siguiente →</a>
            @endunless
            <a href="{{ route('cash.show', $day->toDateString()) }}">Caja del día</a>
            <a href="{{ route('rooms.board') }}">Tablero</a>
        </div>
    </div>

    @if (session('status'))
        <div class="banner">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="errors">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('cash.counter.store') }}" class="panel" id="cs-form">
        @csrf
        <input type="hidden" name="request_token" value="{{ old('request_token', $requestToken) }}">
        <h2>Nueva venta</h2>
        <p class="hint">Elige lo que se lleva, cómo pagó y registra. El inventario se descuenta al tiro.</p>

        <div class="cs-tools">
            <input type="search" id="cs-search" placeholder="🔍 Buscar producto o pack…" autocomplete="off">
            <div class="cs-chips" id="cs-chips">
                <button type="button" class="on" data-cat="">Todos</button>
                @if ($combos->isNotEmpty())<button type="button" data-cat="packs">Packs</button>@endif
                @foreach ($productGroups->keys() as $cat)
                    <button type="button" data-cat="{{ $cat }}">{{ $catLabels[$cat] ?? ucfirst($cat) }}</button>
                @endforeach
            </div>
            @if ($outCount)
                <label class="cs-show-out"><input type="checkbox" id="cs-show-out" style="width:auto;"> Ver agotados ({{ $outCount }})</label>
            @endif
        </div>

        @if ($combos->isNotEmpty())
            <div class="cs-block" data-cat="packs">
                <div class="cs-cat">Packs</div>
                <div class="cs-grid">
                    @foreach ($combos as $combo)
                        <div class="cs-tile {{ $combo->isOutOfStock() ? 'out' : '' }}" data-name="{{ mb_strtolower($combo->name) }}">
                            <div class="cs-name">{{ $combo->name }}</div>
                            <div class="cs-items">{{ $combo->description ?: $combo->itemsLabel() }}</div>
                            <div class="cs-meta">
                                <span class="cs-price">{{ $m($combo->price) }}</span>
                                @if ($combo->isOutOfStock())<span class="cs-stock">Agotado</span>@endif
                            </div>
                            <div class="qty" data-cc-anchor>
                                <button type="button" class="q-minus" aria-label="Menos" @disabled($combo->isOutOfStock())>−</button>
                                <input type="number" name="combo_quantities[{{ $combo->id }}]" data-combo-id="{{ $combo->id }}" data-choices="{{ json_encode($combo->choicesSpec()) }}" value="{{ (int) old('combo_quantities.'.$combo->id, 0) }}" min="0" max="{{ $combo->availableCount() !== null ? min(20, $combo->availableCount()) : 20 }}" data-price="{{ $combo->price }}" @disabled($combo->isOutOfStock())>
                                <button type="button" class="q-plus" aria-label="Más" @disabled($combo->isOutOfStock())>+</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @foreach ($productGroups as $cat => $items)
            <div class="cs-block" data-cat="{{ $cat }}">
                <div class="cs-cat">{{ $catLabels[$cat] ?? ucfirst($cat) }}</div>
                <div class="cs-grid">
                    @foreach ($items as $product)
                        <div class="cs-tile {{ $product->isOutOfStock() ? 'out' : ($product->isLowStock() ? 'low' : '') }}" data-name="{{ mb_strtolower($product->name) }}">
                            @include('partials.product-thumb')
                            <div class="cs-name">{{ $product->name }}</div>
                            <div class="cs-meta">
                                <span class="cs-price">{{ $m($product->price) }}</span>
                                @if ($product->track_inventory)
                                    <span class="cs-stock">{{ $product->isOutOfStock() ? 'Agotado' : (auth()->user()?->isAdministrador() ? $product->stock.' disp.' : 'Disponible') }}</span>
                                @endif
                            </div>
                            <div class="qty">
                                <button type="button" class="q-minus" aria-label="Menos" @disabled($product->isOutOfStock())>−</button>
                                <input type="number" name="quantities[{{ $product->id }}]" value="{{ (int) old('quantities.'.$product->id, 0) }}" min="0" max="{{ $product->track_inventory ? max(0, min(20, $product->stock)) : 20 }}" data-price="{{ $product->price }}" @disabled($product->isOutOfStock())>
                                <button type="button" class="q-plus" aria-label="Más" @disabled($product->isOutOfStock())>+</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
        <p class="empty" id="cs-empty" hidden>No hay productos con ese nombre.</p>

        <h2 style="margin-top:20px;">Cobro</h2>
        <div class="methods" id="cs-methods">
            @foreach ($methods as $method)
                <label><input type="radio" name="payment_method_id" value="{{ $method->id }}" data-code="{{ $method->code }}" @checked($oldMethod === (string) $method->id) required> {{ $method->name }}</label>
            @endforeach
        </div>
        <div class="pay-grid">
            <label class="f">Monto cobrado
                <input type="number" name="amount" id="cs-amount" min="1" value="{{ old('amount') }}" placeholder="Se completa solo" required>
                <small>Si cobraste menos que el total, explica en la nota.</small>
            </label>
            <label class="f" id="cs-voucher-wrap">N° voucher <small id="cs-voucher-hint">(solo débito o crédito)</small>
                <input type="text" name="voucher_number" id="cs-voucher" value="{{ old('voucher_number') }}" inputmode="numeric" autocomplete="off">
            </label>
            <label class="f">N° boleta <small>(puede ir después)</small>
                <input type="text" name="receipt_number" value="{{ old('receipt_number') }}" autocomplete="off">
            </label>
            <label class="f">Nombre del comprador <small>(opcional)</small>
                <input type="text" name="buyer_name" value="{{ old('buyer_name') }}" maxlength="120" autocomplete="off">
            </label>
            <label class="f">Hora real del cobro <small>(solo si se cobró antes de anotarlo)</small>
                <input type="datetime-local" name="paid_at" value="{{ old('paid_at') }}" max="{{ now('America/Santiago')->format('Y-m-d\TH:i') }}">
            </label>
            <label class="f">Nota <small>(opcional)</small>
                <input type="text" name="notes" value="{{ old('notes') }}" maxlength="300" autocomplete="off">
            </label>
        </div>
        @if (session('voucher_repetido'))
            <div class="warn">
                Revisa el N° de voucher. Si de verdad es el mismo cobro de la máquina, confírmalo:
                <label><input type="checkbox" name="voucher_ok" value="1"> Sí, el voucher está bien</label>
            </div>
        @endif

        <label style="display:flex; gap:8px; align-items:flex-start; margin:10px 0; font-size:13px; cursor:pointer;">
            <input type="checkbox" name="delivered" id="cs-delivered" value="1" @checked(old('delivered')) style="width:auto; margin-top:2px;">
            <span><b>Ya se entregó</b> aunque el sistema diga que no queda (corrige un error). Escribe en la nota qué pasó.</span>
        </label>

        <div class="bar">
            <span class="sum" id="cs-sum">Nada seleccionado</span>
            <button type="submit" class="submit" id="cs-submit" disabled>Registrar venta</button>
        </div>
    </form>

    <div class="panel">
        <h2>Ventas sueltas del día · {{ $m($dayTotal) }}</h2>
        @if ($sales->isEmpty())
            <p class="empty">Sin ventas sueltas este día.</p>
        @else
            <div class="table-wrap">
            <table class="g">
                <thead>
                    <tr><th>Hora</th><th>Venta</th><th>Detalle</th><th>Medio</th><th>Voucher / boleta</th><th style="text-align:right;">Monto</th><th>Registró</th></tr>
                </thead>
                <tbody>
                    @foreach ($sales as $sale)
                        <tr class="{{ $sale->isVoided() ? 'voided' : '' }}" id="{{ $sale->code }}">
                            <td>{{ $sale->paid_at->timezone('America/Santiago')->format('H:i') }}@if ($sale->paid_at->diffInMinutes($sale->created_at) > 5)<br><span class="muted">anotada {{ $sale->created_at->timezone('America/Santiago')->format('d/m H:i') }}</span>@endif</td>
                            <td><b>{{ $sale->code }}</b>@if ($sale->isVoided())<br><span class="tag">Anulada</span>@endif</td>
                            <td>
                                {{ $sale->itemsLabel() }}
                                @if ($sale->buyer_name)<br><span class="muted">Comprador: {{ $sale->buyer_name }}</span>@endif
                                @if ($sale->notes)<br><span class="muted">Nota: {{ $sale->notes }}</span>@endif
                                @if ($sale->amount !== $sale->total)<br><span class="muted">Precio de lista {{ $m($sale->total) }}</span>@endif
                                @if ($sale->isVoided())<br><span class="muted">Anulada por {{ $sale->voidedBy?->name ?? '—' }} el {{ $sale->voided_at?->timezone('America/Santiago')->format('d/m H:i') }}: {{ $sale->void_reason }}</span>@endif
                            </td>
                            <td>{{ $sale->paymentMethod?->name }}</td>
                            <td>
                                @if ($sale->voucher_number)Voucher {{ $sale->voucher_number }}@endif
                                @if ($sale->receipt_number)<br>Boleta {{ $sale->receipt_number }}@endif
                                @if (! $sale->voucher_number && ! $sale->receipt_number)<span class="muted">—</span>@endif
                            </td>
                            <td class="n">{{ $m($sale->amount) }}</td>
                            <td>
                                {{ $sale->registeredBy?->name ?? '—' }}
                                @if (! $sale->isVoided() && \App\Support\CorrectionWindow::allows(auth()->user(), $sale->paid_at))
                                    <details class="void">
                                        <summary>Anular</summary>
                                        <form method="POST" action="{{ route('cash.counter.void', $sale) }}" onsubmit="return confirm('¿Anular la venta {{ $sale->code }}? Lo vendido vuelve al inventario.');">
                                            @csrf
                                            <input type="text" name="reason" required minlength="5" maxlength="300" placeholder="Motivo (queda registrado)" style="flex:1; min-width:160px;">
                                            <button type="submit">Anular venta</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
    </div>

    <script>
        (function () {
            const form = document.getElementById('cs-form');
            const inputs = Array.from(form.querySelectorAll('.qty input'));
            const sum = document.getElementById('cs-sum');
            const submit = document.getElementById('cs-submit');
            const amount = document.getElementById('cs-amount');
            const money = (n) => '$' + Number(n).toLocaleString('es-CL');
            // El monto sigue al total mientras nadie lo cambie a mano.
            let amountTouched = amount.value !== '';
            amount.addEventListener('input', () => { amountTouched = amount.value !== ''; });

            function refresh() {
                let total = 0, items = 0;
                inputs.forEach((i) => {
                    const q = i.disabled ? 0 : Math.max(0, Number(i.value) || 0);
                    total += q * (Number(i.dataset.price) || 0);
                    items += q;
                    i.closest('.qty').classList.toggle('has', q > 0);
                });
                if (!amountTouched) amount.value = items ? total : '';
                sum.textContent = items ? (money(total) + ' · ' + items + (items === 1 ? ' ítem' : ' ítems')) : 'Nada seleccionado';
                sum.classList.toggle('has', items > 0);
                submit.disabled = items === 0;
                submit.textContent = items ? ('Registrar venta · ' + money(Number(amount.value) || total)) : 'Registrar venta';
            }
            form.querySelectorAll('.qty').forEach((box) => {
                const input = box.querySelector('input');
                const step = (d) => {
                    const max = Number(input.max) || 20;
                    input.value = Math.min(max, Math.max(0, (Number(input.value) || 0) + d));
                    refresh();
                };
                box.querySelector('.q-minus').addEventListener('click', () => step(-1));
                box.querySelector('.q-plus').addEventListener('click', () => step(1));
                input.addEventListener('input', refresh);
            });
            amount.addEventListener('input', refresh);
            refresh();

            // Débito y crédito: el voucher es obligatorio (como en el pago de una reserva).
            const voucher = document.getElementById('cs-voucher');
            const hint = document.getElementById('cs-voucher-hint');
            function syncMethod() {
                const checked = form.querySelector('input[name=payment_method_id]:checked');
                const card = checked && ['debito', 'credito'].includes(checked.dataset.code);
                const auto = @json(app(\App\Services\Payments\MachineVoucher::class)->enabled());
                voucher.required = !!card && !auto;
                voucher.placeholder = card && auto ? 'Automático' : '';
                hint.textContent = card ? (auto ? '(se completa solo desde la máquina)' : '(obligatorio)') : '(solo débito o crédito)';
            }
            form.querySelectorAll('input[name=payment_method_id]').forEach((r) => r.addEventListener('change', syncMethod));
            syncMethod();

            // «Ya se entregó»: habilita agotados y topes de stock.
            const delivered = document.getElementById('cs-delivered');
            const stockLimits = inputs.map(i => ({ i, max: i.max, off: i.disabled }));
            function applyDelivered() {
                stockLimits.forEach(({ i, max, off }) => {
                    i.max = delivered.checked ? 20 : max;
                    i.disabled = ! delivered.checked && off;
                    i.parentElement.querySelectorAll('button').forEach(b => { b.disabled = i.disabled; });
                });
                if (delivered.checked && showOut) { showOut.checked = true; showOut.dispatchEvent(new Event('change')); }
                refresh();
            }
            delivered.addEventListener('change', applyDelivered);
            if (delivered.checked) setTimeout(applyDelivered, 0);

            // Buscador, categorías y agotados: solo esconden, lo elegido no se pierde.
            const search = document.getElementById('cs-search');
            const chips = document.getElementById('cs-chips');
            const showOut = document.getElementById('cs-show-out');
            let cat = '';
            function filter() {
                const q = (search.value || '').trim().toLowerCase();
                let visible = 0;
                form.querySelectorAll('.cs-block').forEach((block) => {
                    let any = false;
                    block.querySelectorAll('.cs-tile').forEach((t) => {
                        const ok = (!cat || block.dataset.cat === cat) && (!q || t.dataset.name.includes(q));
                        t.classList.toggle('hide', !ok);
                        if (ok && (!t.classList.contains('out') || form.classList.contains('show-out'))) any = true;
                    });
                    block.classList.toggle('hide', !any);
                    if (any) visible++;
                });
                document.getElementById('cs-empty').hidden = visible > 0;
            }
            search.addEventListener('input', filter);
            chips.addEventListener('click', (e) => {
                const b = e.target.closest('button');
                if (!b) return;
                cat = b.dataset.cat;
                chips.querySelectorAll('button').forEach((x) => x.classList.toggle('on', x === b));
                filter();
            });
            if (showOut) showOut.addEventListener('change', () => { form.classList.toggle('show-out', showOut.checked); filter(); });
            filter();

            // Un solo envío: evita registrar dos veces con un doble toque.
            form.addEventListener('submit', (e) => { if (!e.defaultPrevented) setTimeout(() => { submit.disabled = true; submit.textContent = 'Registrando…'; }, 0); });
        })();
    </script>
    @include('partials.combo-choices')
</body>
</html>
