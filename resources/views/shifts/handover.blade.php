<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="dark">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $kind === 'recibir' ? 'Recibir turno' : 'Entregar turno' }} — HH Motel</title>
    <style>
        :root { --hh-accent: #ff7918; --hh-accent-hover: #ee6909; }
        * { box-sizing: border-box; }
        body { background:#111; color:#eee; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; margin:0; padding:20px 28px 28px; }
        .card { max-width:1800px; margin:0 auto; background:#1a1a1a; border:1px solid #2a2a2a; border-radius:14px; padding:22px 28px; }
        .layout { display:grid; grid-template-columns:minmax(0,1fr) 380px; gap:32px; align-items:start; }
        .side { position:sticky; top:16px; background:#151515; border:1px solid #2a2a2a; border-radius:12px; padding:18px 20px; }
        .side h2:first-child { margin-top:0; }
        .prod-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(250px,1fr)); gap:0 28px; }
        @media (max-width:1100px) { .layout { grid-template-columns:1fr; } .side { position:static; } }
        .brand { font-size:13px; font-weight:800; letter-spacing:.1em; color:var(--hh-accent); margin-bottom:6px; }
        h1 { font-size:22px; margin:0 0 6px; letter-spacing:-.02em; }
        .lead { color:#aaa; font-size:14px; line-height:1.5; margin:0 0 20px; }
        h2 { font-size:12px; text-transform:uppercase; letter-spacing:.06em; color:#999; margin:24px 0 10px; }
        label.big { display:block; font-size:13px; color:#ccc; margin-bottom:6px; }
        input[type=number], textarea { width:100%; background:#111; border:1px solid #3a3a3a; color:#f4f5f7; padding:11px 12px; border-radius:8px; font-size:16px; font-family:inherit; }
        input[readonly] { opacity:.6; }
        input:focus, textarea:focus { outline:none; border-color:var(--hh-accent); box-shadow:0 0 0 3px #ff791833; }
        .money { position:relative; }
        .money span { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#888; font-size:16px; }
        .money input { padding-left:26px; font-size:20px; font-weight:700; font-variant-numeric:tabular-nums; }
        .prod { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:9px 0; border-top:1px solid #262626; }
                .prod .name { font-size:14.5px; flex:1; min-width:0; }
        .prod input { width:84px; text-align:center; }
        .empty { color:#777; font-size:13.5px; }
        .hint { color:#888; font-size:12.5px; margin-top:6px; line-height:1.5; }
        .accept { display:flex; gap:10px; align-items:flex-start; margin-top:20px; font-size:14px; color:#ddd; line-height:1.45; }
        .accept input { margin-top:3px; width:18px; height:18px; flex:none; }
        button.go { width:100%; margin-top:18px; background:var(--hh-accent); color:#21170e; border:none; padding:14px; border-radius:9px; font-size:16px; font-weight:750; cursor:pointer; }
        button.go:hover { background:var(--hh-accent-hover); }
        button.later { width:100%; margin-top:10px; background:transparent; color:#ddd; border:1px solid #3a3a3a; padding:12px; border-radius:9px; font-size:14.5px; font-weight:600; cursor:pointer; }
        button.later:hover { border-color:var(--hh-accent); color:#fff; }
        .errors { background:#3a1c1c; border:1px solid #7a2d2d; color:#f3b8b8; padding:11px 13px; border-radius:8px; margin-bottom:16px; font-size:13.5px; line-height:1.45; }
        .issue { border:1px solid #7a2d2d; background:#2a1515; border-radius:10px; padding:4px 12px 12px; margin-top:14px; }
        .issue h2 { color:#ffb0b0; margin-top:10px; }
        .issue-msg { color:#f3c2c2; font-size:13px; line-height:1.45; margin:0 0 8px; }
        .foot { display:flex; justify-content:space-between; align-items:center; margin-top:18px; font-size:13px; }
        .foot a, .foot button { color:#888; background:none; border:none; font:inherit; cursor:pointer; text-decoration:none; padding:0; }
        .foot a:hover, .foot button:hover { color:#ddd; }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand">HH MOTEL</div>
        @if ($kind === 'recibir')
            <h1>Recibir turno</h1>
            <p class="lead">Hola {{ auth()->user()->name }}. Cuenta los productos{{ $countCash ? ' y el efectivo de la caja' : '' }} y anota lo que ves. Al aceptar, lo que recibes queda a tu cargo.</p>
        @else
            <h1>Entregar turno</h1>
            <p class="lead">Antes de salir, cuenta los productos{{ $countCash ? ' y el efectivo' : '' }} que dejas. El sistema revisa también los cobros de la máquina de tu turno: si algo no cuadra, arréglalo o explica qué pasó para poder cerrar.</p>
        @endif

        @php $explainKeys = collect(\App\Services\Shifts\ShiftHandoverService::CHECKS)->filter(fn ($k) => $errors->has('explain.'.$k) || filled(old('explain.'.$k))); @endphp
        @php $otherErrors = collect($errors->getMessages())->reject(fn ($m, $k) => str_starts_with($k, 'explain.'))->flatten()->unique(); @endphp
        @if ($otherErrors->isNotEmpty())
            <div class="errors">
                @foreach ($otherErrors as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif
        @if ($explainKeys->isNotEmpty())
            <div class="errors">⛔ Algo no cuadra. Revisa cada punto de la derecha: arréglalo (recuenta, anota el cobro o la venta que falta) o explica qué pasó para poder {{ $kind === 'recibir' ? 'aceptar' : 'entregar' }} el turno.</div>
        @endif

        @if ($kind === 'recibir' && isset($openNotes))
            @include('shifts._previous-shift', ['previous' => $previous ?? null, 'openNotes' => $openNotes, 'resolvable' => false])
        @endif

        @if ($locked)
            <div class="errors">🔒 Ya hiciste tu recuento: las cifras quedaron fijas. Si falta anotar una venta o un cobro, anótalo; si no, explica qué pasó y envía.</div>
        @elseif ($recounting)
            <div class="errors">Cuenta de nuevo con calma: es tu <b>único recuento</b>. Lo que envíes ahora queda fijo.</div>
        @endif

        <form method="POST" action="{{ route('shift.store', $kind) }}" id="handover-form">
            @csrf
            <div class="layout">
                <div>
                    @if ($kind === 'recibir' && ! empty($roomStates))
                        @php
                            $stateLabels = [
                                'occupied' => ['Ocupadas', '#2563eb'],
                                'aseo' => ['Sucias o en aseo', '#d97706'],
                                'ready' => ['Limpias y activas', '#15803d'],
                                'failure' => ['Listas con falla anotada', '#b45309'],
                                'out' => ['Mantención / fuera de servicio', '#6b7280'],
                            ];
                        @endphp
                        <h2 style="margin-top:6px;">Estado de los Playrooms</h2>
                        <p class="hint" style="margin:0 0 8px;">Revisa que coincida con lo que ves. Si a una le falta algo, déjala anotada en la ronda o en Mantención.</p>
                        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px;margin-bottom:10px;">
                            @foreach ($stateLabels as $key => [$label, $color])
                                <div style="background:#fff;color:#1f2937;border:1px solid #e5e7eb;border-left:4px solid {{ $color }};border-radius:9px;padding:9px 11px;">
                                    <div style="font-size:12px;font-weight:800;text-transform:uppercase;color:{{ $color }};">{{ $label }} · {{ $roomStates[$key]->count() }}</div>
                                    <div style="font-size:13px;margin-top:3px;line-height:1.45;">{{ $roomStates[$key]->pluck('name')->implode(', ') ?: '—' }}</div>
                                </div>
                            @endforeach
                        </div>
                        <label class="accept" style="margin-top:4px;margin-bottom:16px;">
                            <input type="checkbox" name="rooms_confirmed" value="1" required>
                            <span>Revisé el estado de los Playrooms y lo que dejó el turno anterior.</span>
                        </label>
                    @endif
                    <h2 style="margin-top:6px;">Productos</h2>
                    @if ($products->isNotEmpty())
                        <p class="hint" style="margin:0 0 8px;">Escribe cuántas unidades hay de cada uno, contándolas. Si no queda ninguna, pon 0.</p>
                    @endif
                    <div class="prod-grid">
                        @forelse ($products as $product)
                            <div class="prod">
                                <label class="name" for="p{{ $product->id }}">{{ $product->name }}</label>
                                <input type="number" id="p{{ $product->id }}" name="counts[{{ $product->id }}]" min="0" step="1" inputmode="numeric" value="{{ $locked['conteo'][$product->id] ?? old('counts.'.$product->id) }}" autocomplete="off" required @readonly(isset($locked['conteo'][$product->id]))>
                            </div>
                        @empty
                            <p class="empty">No hay productos con control de stock.</p>
                        @endforelse
                    </div>
                </div>

                <aside class="side">
                    @if ($products->isNotEmpty())
                        <h2>Avance</h2>
                        <p id="count-progress" aria-live="polite" style="margin:0; font-size:20px; font-weight:700;"></p>
                    @endif

                    @if ($countCash)
                        @if ($kind === 'entregar')
                            <h2>Depósito a la caja fuerte</h2>
                            <label class="big" for="deposit">¿Cuánto depositas en la caja fuerte al entregar?</label>
                            <div class="money"><span>$</span><input type="number" id="deposit" name="deposit" min="0" step="1" inputmode="numeric" value="{{ $locked ? $locked['deposito'] : old('deposit') }}" autocomplete="off" placeholder="0" @readonly($locked)></div>
                            <p class="hint">Queda anotado solo como depósito en Caja; no lo anotes aparte. Si no depositas, deja 0.</p>
                            @if ($deposited > 0)
                                <p class="hint" style="color:#e8c76f;">Ya hay ${{ number_format($deposited, 0, ',', '.') }} anotados en Caja en este turno: no los escribas de nuevo.</p>
                            @endif
                        @endif

                        <h2>Efectivo en caja</h2>
                        <label class="big" for="cash">{{ $kind === 'entregar' ? 'Cuenta lo que queda en la caja, sin lo depositado' : 'Cuenta billetes y monedas y escribe el total' }}</label>
                        <div class="money"><span>$</span><input type="number" id="cash" name="cash" min="0" step="1" inputmode="numeric" value="{{ $locked ? $locked['efectivo'] : old('cash') }}" autocomplete="off" required @readonly($locked)></div>
                    @endif

                    @foreach ($explainKeys as $key)
                        <div class="issue">
                            <h2>{{ ['productos' => 'Productos', 'efectivo' => 'Efectivo', 'maquina' => 'Máquina'][$key] }}: no cuadra</h2>
                            @if ($errors->has('explain.'.$key))<p class="issue-msg">{{ $errors->first('explain.'.$key) }}</p>@endif
                            <textarea name="explain[{{ $key }}]" rows="3" maxlength="500" placeholder="Qué pasó (ej: vendí 2 bebidas a la 204 y no las anoté)">{{ old('explain.'.$key) }}</textarea>
                        </div>
                    @endforeach

                    <h2>Notas</h2>
                    <textarea name="notes" rows="4" placeholder="Algo más que deba saber el siguiente turno">{{ old('notes') }}</textarea>

                    <label class="accept">
                        <input type="checkbox" required>
                        <span>{{ $kind === 'recibir' ? 'Conté los productos'.($countCash ? ' y el efectivo' : '').' y acepto el turno.' : 'Conté los productos'.($countCash ? ' y el efectivo' : '').' y entrego el turno.' }}</span>
                    </label>

                    <button type="submit" class="go">{{ $kind === 'recibir' ? 'Acepto el turno' : 'Entregar turno y salir' }}</button>

                    @if ($kind === 'recibir')
                        <button type="submit" class="later" formaction="{{ route('shift.later') }}" formnovalidate onclick="return confirm('Si no cuentas ahora, arriesgas descuadres en el cierre. Tú eres responsable de cómo declares el turno. ¿Atender primero y contar después?')">🚪 Hay gente esperando — atender primero y contar después</button>
                        <p class="hint">⚠ Si cuentas después, arriesgas descuadres en el cierre y tú eres responsable de cómo declares el turno. Queda registrado y no podrás salir sin contar.</p>
                    @endif
                </aside>
            </div>
        </form>

        <div class="foot">
            @if ($kind === 'entregar')
                <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route(auth()->user()->homeRoute()) }}">← Volver sin salir</a>
            @else
                <span></span>
            @endif
            @if ($kind === 'recibir')
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">No soy yo, salir</button>
                </form>
            @endif
        </div>
    </div>
    <script>
        // Cuántos van contados, para no perderse en la lista.
        (function () {
            var fields = Array.prototype.slice.call(document.querySelectorAll('input[name^="counts["]'));
            var progress = document.getElementById('count-progress');
            if (!progress) return;
            var paint = function () {
                var done = fields.filter(function (f) { return f.value !== ''; }).length;
                progress.textContent = done + ' de ' + fields.length + ' contados';
            };
            document.getElementById('handover-form').addEventListener('input', paint);
            paint();
        })();
        @if ($kind === 'entregar')
        // Mientras esta pantalla esté abierta (cuadrando), el turno no se cierra solo.
        setInterval(function () {
            fetch(@json(route('shift.delivering')), { method: 'POST', headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' }, credentials: 'same-origin' }).catch(function () {});
        }, 60000);
        @endif
        // Evita el doble envío si la conexión está lenta.
        document.getElementById('handover-form').addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            var b = this.querySelector('button.go');
            setTimeout(function () { b.disabled = true; b.textContent = 'Guardando…'; }, 0);
            setTimeout(function () { b.disabled = false; }, 20000);
        });
    </script>
</body>
</html>
