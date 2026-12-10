<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="light">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Reservar — HH Motel</title>
    @include('partials.social-meta', ['shareTitle' => 'Reservar — HH Motel Santiago', 'shareDescription' => 'Elige tu playroom, fecha y duración, y confirma tu reserva en línea en HH Motel Santiago.'])
    @include('catalog._app-head')
    <style>
        :root {
            color-scheme: light;
            --hh-accent: #ff7918;
            --hh-accent-hover: #ee6909;
            --hh-canvas: #f5f5f4;
            --hh-surface: #353638;
            --hh-ink: #202124;
        }
        * { box-sizing: border-box; }
        body { background:var(--hh-canvas); color:var(--hh-ink); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; margin: 0; line-height: 1.45; }
        .wrap { max-width: 520px; margin: 0 auto; padding: 18px 16px calc(40px + var(--safe-b)); }
        a.back { color:#4b4e54; text-decoration:none; font-size:15.5px; display:inline-block; margin-bottom: 18px; }
        .brand { font-size: 15.5px; font-weight: 800; letter-spacing: .1em; color: var(--hh-accent); margin-bottom: 8px; }
        h1 { font-size: 27px; margin: 0 0 6px; letter-spacing: -.03em; }
        p.sub { color:#4b4e54; font-size: 16px; margin: 0 0 24px; }
        .card { background:var(--hh-surface); color:#f5f5f5; border-radius:12px; box-shadow: 0 3px 10px #1011120b; padding: 22px 22px 26px; }
        .hint-box { background:#1c2f1c; border:1px solid #2e5a2e; color:#8fe0ad; border-radius:9px; padding:12px 14px; font-size:15px; margin-bottom:22px; }
        .errors { background:#3a1c1c; border:1px solid #7a2d2d; color:#f3b8b8; padding:12px 14px; border-radius:8px; margin-bottom: 18px; font-size:16px; }
        .steps { display:flex; gap:8px; margin: 0 0 18px; font-size:13px; font-weight:700; color:#b4b7bc; text-transform:uppercase; letter-spacing:.06em; }
        .steps button { flex:1; padding:8px 4px; border:0; border-bottom:2px solid #4a4d53; background:none; color:#b4b7bc; font:inherit; text-transform:inherit; letter-spacing:inherit; text-align:center; cursor:default; }
        .steps button.done { color:#c1c3c7; border-color:#b4b7bc; cursor:pointer; }
        .steps button.on { color:var(--hh-accent); border-color:var(--hh-accent); }
        .step[hidden], [data-only-step][hidden] { display:none !important; }
        .step-title { font-size:19px; font-weight:800; margin:4px 0 2px; color:#fff; }
        .step-back { display:inline-block; margin-top:14px; background:none; border:0; padding:6px 0; color:#c1c3c7; font-size:15.5px; text-decoration:underline; cursor:pointer; }
        .recap { display:flex; justify-content:space-between; align-items:center; gap:10px; background:#202123; border:1px solid #4a4d53; border-radius:9px; padding:10px 12px; font-size:15.5px; color:#e4e5e7; margin-bottom:6px; }
        .recap button { flex:none; background:none; border:0; color:#ff9a4d; font-size:15px; font-weight:700; text-decoration:underline; cursor:pointer; padding:0; }
        .step-error { display:none; margin-top:12px; padding:10px 12px; border-radius:8px; background:#3a1c1c; border:1px solid #7a2d2d; color:#f3b8b8; font-size:15.5px; }
        .step-error.show { display:block; }
        label { display:block; font-size: 15px; color:#c1c3c7; margin: 16px 0 6px; }
        input, select { width:100%; box-sizing:border-box; background:#202123; border:1px solid #62656b; color:#f4f5f7; padding:11px 12px; border-radius:8px; font-size:17px; min-height:46px; }
        input[type="date"], input[type="time"] { color-scheme: dark; }
        /* En iOS/Safari los campos de fecha y hora tienen un ancho propio y se
           salían del rectángulo: se les quita el estilo nativo para que
           respeten el 100% del contenedor (el selector de fecha/hora del
           teléfono se abre igual al tocarlos). */
        input[type="date"], input[type="time"] { -webkit-appearance:none; appearance:none; display:block; width:100%; max-width:100%; min-width:0; margin:0; }
        .card, .card form, .card label, .card > * { min-width:0; }
        .people-stepper { display:grid; grid-template-columns:60px 1fr 60px; gap:8px; align-items:stretch; }
        .people-stepper button { min-height:54px; border-radius:12px; border:1px solid #4a4d53; background:#26272a; color:#f4f5f7; font-size:30px; font-weight:700; line-height:1; cursor:pointer; -webkit-tap-highlight-color:transparent; touch-action:manipulation; }
        .people-stepper button:active:not(:disabled) { background:#ff7918; border-color:#ff7918; color:#21170e; }
        .people-stepper button:disabled { opacity:.3; cursor:not-allowed; }
        .people-stepper input { text-align:center; font-size:26px; font-weight:800; min-height:54px; -moz-appearance:textfield; appearance:textfield; }
        .people-stepper input::-webkit-inner-spin-button, .people-stepper input::-webkit-outer-spin-button { -webkit-appearance:none; margin:0; }
        .tp { display:flex; align-items:center; justify-content:center; gap:10px; padding:12px; border:1px solid #4a4d53; border-radius:12px; background:#1b1c1e; }
        .tp-col { display:grid; grid-template-rows:auto auto auto; gap:6px; width:96px; }
        .tp-col button { min-height:46px; border-radius:10px; border:1px solid #4a4d53; background:#26272a; color:#f4f5f7; font-size:28px; font-weight:700; line-height:1; cursor:pointer; -webkit-tap-highlight-color:transparent; touch-action:manipulation; user-select:none; }
        .tp-col button:active:not(:disabled) { background:#ff7918; border-color:#ff7918; color:#21170e; }
        .tp-col button:disabled { opacity:.25; cursor:not-allowed; }
        .tp-col output { display:flex; align-items:center; justify-content:center; min-height:62px; border-radius:10px; background:#202123; border:2px solid #62656b; font-size:34px; font-weight:800; font-variant-numeric:tabular-nums; color:#f4f5f7; }
        .tp.set .tp-col output { border-color:var(--hh-accent); }
        .tp-colon { font-size:34px; font-weight:800; color:#b4b7bc; }
        .tp-note { text-align:center; font-size:15px; color:#ff9a4d; font-weight:600; margin-top:6px; min-height:16px; }
        .tp-empty { flex:1; text-align:center; font-size:15.5px; color:#b4b7bc; padding:10px 0; }
        .tp.missing { border-color:#e5747f; box-shadow:0 0 0 3px rgba(229,116,127,.2); }
        .time-range { font-size:14.5px; color:#b4b7bc; margin-top:6px; min-height:16px; }
        .time-range.err { color:#f3b8b8; }
        .time-parts { display:grid; grid-template-columns:1fr 1fr 1fr; gap:7px; }
        input:focus, select:focus { outline:none; border-color:var(--hh-accent); box-shadow: 0 0 0 3px #ff791833; }
        .row2 { display:grid; grid-template-columns: minmax(0,1fr) minmax(0,1fr); gap:12px; }
        .field-note { display:block; margin-top:6px; font-size:14px; color:#b4b7bc; line-height:1.4; }
        .doc-row { display:grid; grid-template-columns:120px minmax(0,1fr); gap:8px; }
        .honey-field { position:absolute; left:-9999px; top:-9999px; }
        button.submit { position:sticky; bottom:calc(10px + var(--safe-b)); z-index:30; box-shadow:0 10px 28px rgba(0,0,0,.45); min-height:56px; width:100%; margin-top:26px; background:var(--hh-accent); color:#21170e; border:none; padding:14px; border-radius:9px; font-size:17px; font-weight:750; cursor:pointer; }
        button.submit:hover { background:var(--hh-accent-hover); }
        .summary { background:#fff; color:var(--hh-ink); border:1px solid #dedfdf; border-radius:10px; padding:13px 14px; margin-top:18px; font-size:15.5px; }
        .summary strong { display:block; font-size:17px; margin-bottom:3px; }
        .summary small { color:#4b4e54; }
        .legal { font-size:14px; color:#b4b7bc; margin-top:14px; text-align:center; }
        .consent { margin-top:16px; display:flex; flex-direction:column; gap:10px; }
        .consent-row { display:flex; gap:10px; align-items:flex-start; font-size:15.5px; line-height:1.4; color:#d6d8dc; font-weight:400; margin:0; cursor:pointer; }
        .consent-row input { width:20px; height:20px; min-width:20px; margin:1px 0 0; accent-color:var(--hh-accent, #ff7918); flex:none; }
        .consent-row a { color:#ffb27a; text-decoration:underline; }
        .consent-error { color:#ff8a8a; font-size:15px; font-weight:600; }
        .coupon-applied { display:flex; align-items:center; justify-content:space-between; gap:10px; background:#12202b; border:1px solid #2e5a72; color:#9edaff; border-radius:9px; padding:11px 14px; font-size:15px; margin-bottom:22px; }
        .coupon-applied a { color:#9edaff; text-decoration:underline; flex:none; font-size:14.5px; }
        .coupon-warning { display:none; background:#3a2a12; border:1px solid #7a5a1f; color:#ffd699; border-radius:9px; padding:11px 14px; font-size:15px; margin-top:10px; }
        .coupon-warning.show { display:block; }
        .coupon-entry { display:grid; grid-template-columns:1fr auto; gap:8px; }
        .coupon-entry input { text-transform:uppercase; }
        .coupon-entry button { min-height:46px; padding:0 18px; border-radius:8px; border:1px solid var(--hh-accent); background:transparent; color:#ffb27a; font-size:16px; font-weight:750; cursor:pointer; }
        .coupon-entry button:active { background:var(--hh-accent); color:#21170e; }
        .coupon-error { margin-top:8px; color:#f3b8b8; font-size:15px; }
        .go-pay { position:fixed; inset:0; z-index:100; display:none; flex-direction:column; align-items:center; justify-content:center; gap:16px; background:rgba(16,17,18,.94); color:#fff; font-size:19px; font-weight:700; text-align:center; padding:24px; }
        .go-pay.show { display:flex; }
        .go-pay small { font-size:15px; font-weight:400; color:#c4c6ca; }
        .go-pay .spin { width:42px; height:42px; border-radius:50%; border:4px solid #ff7918; border-top-color:transparent; animation:hh-spin .8s linear infinite; }
        .avail-status { display:none; align-items:center; gap:7px; font-size:15px; margin-top:10px; padding:9px 12px; border-radius:8px; }
        .avail-status.show { display:flex; }
        .avail-status.checking { background:#242527; color:#c1c3c7; }
        .avail-status.ok { background:#1c2f1c; border:1px solid #2e5a2e; color:#8fe0ad; }
        .avail-status.no { background:#3a1c1c; border:1px solid #7a2d2d; color:#f3b8b8; }
        .avail-status.short { background:#2e2410; border:1px solid #c98a1b; color:#f3d9a4; display:block; line-height:1.45; }
        .avail-status.short b { color:#fff; }
        .short-accept { display:flex; gap:9px; align-items:center; margin-top:8px; padding:10px 12px; border-radius:8px; border:1px solid #c98a1b; color:#fff; font-weight:650; font-size:16px; cursor:pointer; }
        .short-accept[hidden] { display:none; }
        .short-accept input { width:18px; height:18px; flex:none; }
        .avail-status .spin { width:11px; height:11px; border-radius:50%; border:2px solid currentColor; border-top-color:transparent; animation:hh-spin .7s linear infinite; flex:none; }
        @keyframes hh-spin { to { transform:rotate(360deg); } }
        .extras { margin-top:14px; padding-top:4px; }
        .extras h2 { font-size:19px; margin:0 0 4px; }
        .extras p { color:#c1c3c7; font-size:14.5px; margin:0 0 12px; }
        .extra-list { display:grid; gap:9px; }
        .extra-item { display:flex; align-items:center; gap:10px; background:linear-gradient(105deg,#27201b,#202123 58%); border:1px solid #b45c24; border-left:4px solid var(--hh-accent); border-radius:10px; padding:11px 12px; box-shadow:0 3px 12px #0002; }
        .extra-item input { width:18px; min-height:18px; accent-color:var(--hh-accent); flex:none; }
        .extra-copy { flex:1; min-width:0; }
        .extra-name { display:block; color:#fff; font-size:16px; font-weight:800; line-height:1.25; }
        .extra-detail { display:block; color:#d5a27f; font-size:13px; margin-top:4px; line-height:1.25; }
        .extra-badge { display:inline-block; color:#21170e; background:#ffb37d; border-radius:999px; padding:2px 7px; font-size:11px; font-weight:900; letter-spacing:.04em; margin-bottom:5px; }
        .extra-price { color:#ffab72; font-size:15.5px; font-weight:750; white-space:nowrap; }
        .extra-qty { width:58px; min-height:34px; padding:6px; font-size:15.5px; }
        .extras-total { color:#ffbd91; font-size:14.5px; margin-top:10px; text-align:right; }
    </style>
    @include('catalog._estilo-nuevo')
    @include('catalog._estilo-reservar')
</head>
<body>
    @include('catalog._app-bar', ['appBack' => route('catalog.index'), 'appTitle' => 'Reservar'])
    <div class="wrap">
        <h1 id="reserve-heading">Elige tu Playroom</h1>
        <p class="sub">Tu momento empieza aquí. Elige cuándo venir.</p>

        @if ($errors->any())
            <div class="errors">
                @foreach (array_unique($errors->all()) as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="card">
        @php
            $hasExtras = $catalogCombos->isNotEmpty() || $categoryUpsells->isNotEmpty();
            $stepNames = $hasExtras ? ['Estadía', 'Extras', 'Tus datos'] : ['Estadía', 'Tus datos'];
            // Si el formulario vuelve con errores, se abre el paso donde está el problema.
            $dataFields = ['first_name', 'last_name', 'phone', 'email', 'document_type', 'document_number', 'nationality', 'birth_date'];
            $startStep = 1;
            if ($errors->any()) {
                $startStep = collect($errors->keys())->every(fn ($k) => in_array($k, $dataFields, true)) ? count($stepNames) : 1;
            }
        @endphp
        <div class="steps" id="steps" aria-label="Pasos de la reserva">
            @foreach ($stepNames as $i => $stepName)
                <button type="button" data-goto="{{ $i + 1 }}">{{ $i + 1 }}. {{ $stepName }}</button>
            @endforeach
        </div>


        @if ($selectedCoupon)
            <div class="coupon-applied" data-only-step="1">
                <span>🏷️ Cupón seleccionado: <strong>{{ $selectedCoupon->internal_name }}</strong></span>
                <a href="{{ route('catalog.reserve', request()->except('cupon')) }}">Quitar</a>
            </div>
            <div class="coupon-warning" id="coupon-warning"></div>
        @endif
        @if ($selectedCredit)
            <div class="coupon-applied" data-only-step="1">
                <span>💳 Saldo a favor <strong>{{ $selectedCredit->code }}</strong>: ${{ number_format($selectedCredit->balance, 0, ',', '.') }}. Se descuenta al pagar; si tu reserva cuesta más, pagas solo la diferencia.</span>
                <a href="{{ route('catalog.reserve', request()->except('cupon')) }}">Quitar</a>
            </div>
        @endif

        <form method="POST" action="{{ route('catalog.reserve.store') }}" id="reserve-form">
            @csrf
            <input type="hidden" name="room_id" value="{{ $selectedRoomId ?? '' }}">
            <input type="hidden" name="coupon_code" value="{{ $selectedCoupon->code ?? '' }}">
            <input type="hidden" name="credit_code" value="{{ $selectedCredit->code ?? '' }}">
            <div class="honey-field" aria-hidden="true">
                <label for="website">No completar</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="step" data-step="1">

            <figure class="room-hero" id="room-hero">
                <img id="room-hero-image" alt="" decoding="async">
                <figcaption>
                    <span>HH MOTEL · PLAYROOM</span>
                    <label for="room_category_id">Tu Playroom</label>
            <select id="room_category_id" name="room_category_id" aria-label="Tu Playroom" required onchange="hhUpdateDurations()">
                @foreach ($categories as $cat)
                    <option value="{{ $cat->id }}" @selected(old('room_category_id', $selectedCategoryId) == $cat->id)>{{ $cat->name }}</option>
                @endforeach
            </select>

                </figcaption>
            </figure>
            <div class="stay-grid">
                <div><label for="date-pick">Fecha</label><input type="date" id="date-pick" min="{{ now()->toDateString() }}" value="{{ old('date', $prefill['date'] ?? now()->toDateString()) }}" required></div>
                <div><label for="arrival-time">Hora de llegada</label><div id="time-picker"><select id="arrival-time" aria-label="Hora de llegada"><option value="">Elige una hora</option></select></div></div>
                <div><label for="duration_minutes">Duración</label><select id="duration_minutes" name="duration_minutes" required></select></div>
                <div><label for="guests_count">Personas</label><select id="guests_count" name="guests_count" required>@for ($people = 1; $people <= max(1, (int) ($categories->firstWhere('id', old('room_category_id', $selectedCategoryId))?->max_capacity ?: 10)); $people++)<option value="{{ $people }}" @selected(old('guests_count', 2) == $people)>{{ $people }} {{ $people == 1 ? 'persona' : 'personas' }}</option>@endfor</select></div>
            </div>
            <input type="hidden" name="date" id="date" value="{{ old('date', $prefill['date'] ?? now()->toDateString()) }}">
            <input type="hidden" id="time-select" value="">
            <input type="hidden" id="time" value="">
            <input type="hidden" name="time_hour" id="time_hour" value="{{ old('time_hour', $prefill['time']['hour'] ?? '') }}">
            <input type="hidden" name="time_minute" id="time_minute" value="{{ old('time_minute', $prefill['time']['minute'] ?? '') }}">

            <div class="tp-note" id="tp-note"></div><div class="time-range" id="time-range"></div>
            <div class="avail-status" id="avail-status" aria-live="polite"></div>
            <label class="short-accept" id="short-accept" hidden>
                <input type="checkbox" name="short_stay_accept" value="1" id="short-accept-input" @checked(old('short_stay_accept'))>
                <span id="short-accept-text">Acepto salir a la hora de cierre</span>
            </label>

            @unless ($hasExtras)
            @unless ($selectedCoupon || $selectedCredit)
                {{-- Cupón con código: recarga el formulario con lo ya elegido y el cupón aplicado. --}}
                <label for="coupon-input">¿Tienes un cupón de descuento?</label>
                <div class="coupon-entry">
                    <input type="text" id="coupon-input" value="{{ $couponNotFound ? request('cupon') : '' }}" placeholder="Escribe tu código" autocomplete="off" autocapitalize="characters" maxlength="50">
                    <button type="button" id="coupon-apply">Aplicar</button>
                </div>
                @if ($creditError)
                    <div class="coupon-error">{{ $creditError }}</div>
                @elseif ($couponNotFound)
                    <div class="coupon-error">Ese cupón no existe o ya no está vigente. Revisa que esté bien escrito.</div>
                @endif
            @endunless

            @endunless
            <div class="step-error" id="step1-error" role="alert"></div>
            </div>

            @if ($hasExtras)
                <div class="step" data-step="2" hidden>
                <div class="recap"><span data-recap></span><button type="button" data-goto="1">Cambiar</button></div>
                <section class="extras" aria-labelledby="extras-title">
                    <h2 id="extras-title">Hazlo a tu medida</h2>
                    <p>Los extras son opcionales. El total se actualiza al elegirlos.</p>
                    <div class="extra-list">
                        @foreach ($catalogCombos as $combo)
                            <label class="extra-item">
                                <input type="checkbox" name="combo_quantities[{{ $combo->id }}]" data-combo-id="{{ $combo->id }}" data-choices="{{ json_encode($combo->choicesSpec()) }}" data-choices-public value="1" data-extra-price="{{ $combo->price }}" data-extra-toggle>
                                <span class="extra-copy"><span class="extra-badge">OPORTUNIDAD ONLINE</span><span class="extra-name">{{ $combo->name }}</span><span class="extra-detail">{{ $combo->description ?: ($combo->itemsLabel() ?: 'Combo especial') }}</span></span>
                                <span class="extra-price">+ ${{ number_format($combo->price, 0, ',', '.') }}</span>
                            </label>
                        @endforeach
                        @foreach ($categoryUpsells as $upsell)
                            <label class="extra-item">
                                <input type="checkbox" name="accepted_upsells[]" value="{{ $upsell->id }}" data-from-category="{{ $upsell->from_room_category_id }}" data-extra-price="{{ $upsell->price }}" data-extra-toggle>
                                <span class="extra-copy"><span class="extra-badge">OPORTUNIDAD ONLINE</span><span class="extra-name">{{ $upsell->name }}</span><span class="extra-detail">Pasa de {{ $upsell->fromCategory?->name }} a {{ $upsell->toCategory?->name }} por un adicional preferencial</span></span>
                                <span class="extra-price">+ ${{ number_format($upsell->price, 0, ',', '.') }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="extras-total" id="extras-total">Sin extras seleccionados</div>
                </section>
                @unless ($selectedCoupon || $selectedCredit)
                {{-- Cupón con código: recarga el formulario con lo ya elegido y el cupón aplicado. --}}
                <label for="coupon-input">¿Tienes un cupón de descuento?</label>
                <div class="coupon-entry">
                    <input type="text" id="coupon-input" value="{{ $couponNotFound ? request('cupon') : '' }}" placeholder="Escribe tu código" autocomplete="off" autocapitalize="characters" maxlength="50">
                    <button type="button" id="coupon-apply">Aplicar</button>
                </div>
                @if ($creditError)
                    <div class="coupon-error">{{ $creditError }}</div>
                @elseif ($couponNotFound)
                    <div class="coupon-error">Ese cupón no existe o ya no está vigente. Revisa que esté bien escrito.</div>
                @endif
            @endunless


                <button type="button" class="step-back" data-goto="1">← Volver</button>
                </div>
            @endif

            <div class="step" data-step="{{ count($stepNames) }}" hidden>
            <div class="recap"><span data-recap></span><button type="button" data-goto="1">Cambiar</button></div>
            <div class="step-title">Tus datos</div>
            <div class="row2">
                <div>
                    <label for="first_name">Nombre</label>
                    <input type="text" id="first_name" name="first_name" autocomplete="given-name" value="{{ old('first_name') }}" required>
                </div>
                <div>
                    <label for="last_name">Apellido</label>
                    <input type="text" id="last_name" name="last_name" autocomplete="family-name" value="{{ old('last_name') }}" required>
                </div>
            </div>

            <label for="phone">Teléfono / WhatsApp</label>
            <input type="tel" id="phone" name="phone" autocomplete="tel" value="{{ old('phone') }}" placeholder="+56 9 1234 5678" required>
            <small class="field-note">Te escribiremos por WhatsApp para confirmar tu reserva y avisarte si queda algo pendiente.</small>

            <label for="email">Correo electrónico</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="email" placeholder="tucorreo@ejemplo.com">

            <label for="document_number">RUT o pasaporte</label>
            <div class="doc-row">
                <select id="document_type" name="document_type" aria-label="Tipo de documento" required>
                    <option value="rut" @selected(old('document_type', 'rut') === 'rut')>RUT</option>
                    <option value="pasaporte" @selected(old('document_type') === 'pasaporte')>Pasaporte</option>
                </select>
                <input type="text" id="document_number" name="document_number" value="{{ old('document_number') }}" required maxlength="30" autocomplete="off" placeholder="12.345.678-9">
            </div>
            <small class="field-note">Lo pedimos para tener lista tu ficha; al llegar igual se verifica tu documento.</small>

            <label for="nationality">Nacionalidad</label>
            <select id="nationality" name="nationality">
                @foreach (['Chilena', 'Argentina', 'Peruana', 'Venezolana', 'Colombiana', 'Boliviana', 'Ecuatoriana', 'Brasileña', 'Paraguaya', 'Uruguaya'] as $nat)
                    <option value="{{ $nat }}" @selected(old('nationality', 'Chilena') === $nat)>{{ $nat }}</option>
                @endforeach
                <option value="" @selected(old('nationality', 'Chilena') === '')>Otra</option>
            </select>

            @if ($selectedCoupon && $selectedCoupon->min_age)
                <label for="birth_date">Fecha de nacimiento <span style="color:#9edaff; font-weight:400;">— para aplicar el cupón ({{ $selectedCoupon->min_age }}+ años)</span></label>
                <input type="date" id="birth_date" name="birth_date" value="{{ old('birth_date') }}" max="{{ now()->toDateString() }}" required>
            @endif

            <div class="consent">
                <label class="consent-row">
                    <input type="checkbox" name="accept_privacy" value="1" required @checked(old('accept_privacy'))>
                    <span>Acepto que HH Motel use mis datos para gestionar mi reserva, según el <a href="{{ route('catalog.privacy') }}" target="_blank" rel="noopener">aviso de privacidad</a>.</span>
                </label>
                @error('accept_privacy')<div class="consent-error">{{ $message }}</div>@enderror
                <label class="consent-row">
                    <input type="checkbox" name="marketing_opt_in" value="1" @checked(old('marketing_opt_in'))>
                    <span>Quiero recibir ofertas y novedades de HH Motel por WhatsApp o correo (opcional).</span>
                </label>
            </div>

            <div class="summary" id="booking-summary" aria-live="polite"><strong>Resumen de tu reserva</strong><small>Selecciona Playroom, fecha, hora y duración para ver el detalle.</small></div>
            <button type="button" class="step-back" data-goto="{{ count($stepNames) - 1 }}">← Volver</button>
            <p class="legal">Al reservar aceptas presentar tu documento de identidad al llegar. HH se reserva el derecho de admisión.</p>
            </div>
            <section class="booking-price" aria-label="Precio de tu reserva" aria-live="polite" aria-atomic="true">
                <div class="price-heading">Tu reserva <span>CLP</span></div>
                <div id="price-empty">Elige habitación, horario y duración para ver el precio.</div>
                <div id="price-detail" hidden>
                    <div class="price-row"><span>Habitación</span><span id="price-original"></span></div>
                    <div class="price-row price-discount" id="price-discount-row" hidden><span id="price-discount-label">Descuento</span><span id="price-discount"></span></div>
                    <div class="price-row"><span>Extras</span><span id="price-extras"></span></div>
                    <div class="price-row price-total"><strong id="price-total-label">Total</strong><strong id="price-total"></strong></div>
                </div>
                <p class="price-note" id="price-note"></p>
                <button type="button" class="price-retry" id="price-retry" hidden onclick="hhCheckAvailability()">Volver a consultar</button>
                <button class="submit" type="button" data-next id="dock-next">Continuar</button>
                <button class="submit" type="submit" id="dock-pay" hidden>Continuar al pago</button>
                <a class="booking-help" href="{{ \App\Http\Controllers\CatalogController::whatsappUrl() }}" target="_blank" rel="noopener">¿Necesitas ayuda? Escríbenos por WhatsApp</a>
            </section>

        </form>
        </div>
    </div>
    <div class="go-pay" id="go-pay" role="status" aria-live="polite">
        <div class="spin"></div>
        <div>Estamos guardando tu reserva…</div>
        <small>En unos segundos pasas al pago.<br>No cierres esta página.</small>
    </div>
    <script>
        const hhPriceDock = document.querySelector('.booking-price');
        const hhResizeDock = () => {
            const space = hhPriceDock.getBoundingClientRect().height + 24;
            document.querySelector('.wrap').style.paddingBottom = space + 'px';
            document.documentElement.style.scrollPaddingBottom = space + 'px';
        };
        new ResizeObserver(hhResizeDock).observe(hhPriceDock);
        const hhGuestLimits = @json($categories->mapWithKeys(fn ($cat) => [(string) $cat->id => (int) ($cat->max_capacity ?: 10)]));
        function hhUpdateGuests() {
            const select = document.getElementById('guests_count');
            const limit = Math.max(1, hhGuestLimits[document.getElementById('room_category_id').value] || 10);
            const guests = Math.min(limit, Math.max(1, Number(select.value) || 2));
            select.replaceChildren();
            for (let n = 1; n <= limit; n++) select.add(new Option(n + (n === 1 ? ' persona' : ' personas'), n));
            select.value = String(guests);
        }
        document.getElementById('room_category_id').addEventListener('change', hhUpdateGuests);
        hhUpdateGuests();
        const hhRoomPhotos = @json($categories->mapWithKeys(fn ($cat) => [(string) $cat->id => $cat->rooms->flatMap(fn ($room) => $room->photos ?? [])->filter()->map(fn ($photo) => \App\Support\Img::url($photo, 960))->first()]));
        function hhUpdateHero() {
            const select = document.getElementById('room_category_id');
            const image = document.getElementById('room-hero-image');
            const photo = hhRoomPhotos[select.value];
            image.hidden = !photo;
            if (photo) image.src = photo; else image.removeAttribute('src');
            image.alt = select.selectedOptions[0]?.textContent || 'Playroom';
        }
        document.getElementById('room_category_id').addEventListener('change', hhUpdateHero);
        document.getElementById('room-hero-image').addEventListener('error', (event) => { event.target.hidden = true; });
        hhUpdateHero();
        const hhDurationsByCategory = @json($durationsByCategory->mapWithKeys(fn ($v, $k) => [(string) $k => $v]));
        const hhCouponConstraints = @json($couponConstraints);
        const hhDurationLabel = (min) => min >= 60 ? (min / 60) + ' h' : min + ' min';

        function hhUpdateDurations() {
            const catId = document.getElementById('room_category_id').value;
            const select = document.getElementById('duration_minutes');
            const options = hhDurationsByCategory[catId] || [];
            const prevValue = '{{ old('duration_minutes', $prefill['duration'] ?? '') }}';
            select.innerHTML = '';
            options.forEach((min) => {
                const opt = document.createElement('option');
                opt.value = min;
                opt.textContent = hhDurationLabel(min);
                if (String(min) === prevValue) opt.selected = true;
                select.appendChild(opt);
            });
        }

        // Selector de hora del día elegido, seguido de la madrugada siguiente (00:00 a 05:45 del
        // día después). Así, al pasar de 23:45 se sigue a 00:00 y la fecha de la reserva cambia
        // sola al día siguiente. Cada horario es
        // "AAAA-MM-DD HH:MM" con su fecha real, que es la que se envía.
        const HH_NIGHT_ENDS = 6;
        let hhAllowedTimes = null;
        let hhTimeList = [];
        let hhTimesLoading = false;
        const hhPad = (n) => String(n).padStart(2, '0');
        const hhIso = (d) => d.getFullYear() + '-' + hhPad(d.getMonth() + 1) + '-' + hhPad(d.getDate());
        const hhShiftDate = (iso, n) => { const [y, m, d] = iso.split('-').map(Number); return hhIso(new Date(y, m - 1, d + n)); };
        const hhTkDate = (v) => v.slice(0, 10);
        const hhTkTime = (v) => v.slice(11, 16);
        const hhTkHour = (v) => Number(v.slice(11, 13));
        const hhAbs = (v) => { const [y, m, d] = hhTkDate(v).split('-').map(Number); return Date.UTC(y, m - 1, d, hhTkHour(v), Number(v.slice(14, 16))) / 60000; };
        // La "noche" elegida (el día en que empieza). El campo de fecha muestra la fecha real del
        // horario: al pasar a la madrugada cambia solo al día siguiente, sin cambiar la noche.
        let hhNight = document.getElementById('date-pick').value;
        const hhPick = () => hhNight;
        document.getElementById('date-pick').addEventListener('change', (e) => {
            hhNight = e.target.value;
            ['time-select', 'time', 'time_hour', 'time_minute'].forEach((id) => { document.getElementById(id).value = ''; });
        });
        function hhFullDay(iso) {
            const out = [];
            for (let t = 0; t < 24 * 60; t += 15) out.push(hhPad(Math.floor(t / 60)) + ':' + hhPad(t % 60));
            return out;
        }
        // Horas realmente ofrecidas (según el horario de las tarifas) del día elegido y del siguiente.
        // Si la consulta falla, se usa la lista completa y la disponibilidad se valida igual al elegir.
        async function hhLoadTimes() {
            const date = hhPick();
            const category = document.getElementById('room_category_id').value;
            hhAllowedTimes = null;
            hhTimesLoading = true;
            hhBuildTimes();
            if (date && category) {
                const get = (d) => fetch('{{ route('catalog.reserve.times') }}?' + new URLSearchParams({ date: d, room_category_id: category }), { headers: { 'Accept': 'application/json' } })
                    .then((r) => r.ok ? r.json() : Promise.reject()).then((j) => j.times);
                try {
                    const [today, next] = await Promise.all([get(date), get(hhShiftDate(date, 1))]);
                    hhAllowedTimes = { [date]: today, [hhShiftDate(date, 1)]: next };
                } catch (e) { /* se usa la lista completa */ }
            }
            hhTimesLoading = false;
            hhBuildTimes();
        }
        function hhTimeOk(value) {
            return !!value && hhTimeList.includes(value);
        }
        function hhOpeningText() {
            if (!hhTimeList.length) return hhAllowedTimes ? 'Sin horarios disponibles para esta fecha.' : '';
            // Tramos continuos (ej. 10:30 a 02:00) para que se entienda el horario.
            const runs = [];
            let start = hhTimeList[0], prev = hhTimeList[0];
            for (let i = 1; i < hhTimeList.length; i++) {
                if (hhAbs(hhTimeList[i]) - hhAbs(prev) > 15) { runs.push(hhTkTime(start) + ' a ' + hhTkTime(prev)); start = hhTimeList[i]; }
                prev = hhTimeList[i];
            }
            runs.push(hhTkTime(start) + ' a ' + hhTkTime(prev));
            return 'Horario disponible: ' + runs.join(' y ');
        }
        function hhBuildTimes() {
            const pick = hhPick();
            if (!pick) { hhTimeList = []; hhValidateTime(false); hhRenderPicker(); return; }
            const next = hhShiftDate(pick, 1);
            const now = new Date();
            const nowAbs = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate(), now.getHours(), now.getMinutes()) / 60000;
            const of = (iso) => (hhAllowedTimes ? (hhAllowedTimes[iso] || []) : hhFullDay(iso)).map((t) => iso + ' ' + t);
            // Todo el día elegido (también su madrugada: 04:00 del sábado es del sábado) y,
            // a continuación, la madrugada del día siguiente.
            hhTimeList = of(pick)
                .concat(of(next).filter((v) => hhTkHour(v) < HH_NIGHT_ENDS))
                .filter((v) => hhAbs(v) >= nowAbs - 5);
            hhValidateTime(false);
            hhRenderPicker();
        }
        // Elige una hora: actualiza el campo y avisa al resto del formulario (resumen, disponibilidad).
        function hhSetTime(value) {
            const input = document.getElementById('time-select');
            input.value = value;
            document.getElementById('time-picker').classList.remove('missing');
            input.dispatchEvent(new Event('change', { bubbles: true }));
            hhRenderPicker();
        }
        document.getElementById('arrival-time').addEventListener('change', (event) => hhSetTime(event.target.value));
        function hhRenderPicker() {
            const picker = document.getElementById('time-picker');
            const value = document.getElementById('time-select').value;
            const i = hhTimeList.indexOf(value);
            const empty = hhTimesLoading || !hhTimeList.length;
            const arrival = document.getElementById('arrival-time');
            arrival.replaceChildren(new Option(hhTimesLoading ? 'Cargando…' : 'Elige una hora', ''));
            if (!hhTimesLoading) hhTimeList.forEach((time) => {
                const nextDay = hhTkDate(time) !== hhPick();
                arrival.add(new Option(hhTkTime(time) + (nextDay ? ' · día siguiente' : ''), time));
            });
            arrival.value = i >= 0 ? value : '';
            arrival.disabled = empty;
            picker.classList.toggle('set', i >= 0);
            // La madrugada es del día siguiente al elegido: se muestra la fecha real para que no se confunda.
            const note = document.getElementById('tp-note');
            if (i >= 0 && hhTkDate(value) !== hhPick()) {
                const [y, m, d] = hhTkDate(value).split('-').map(Number);
                note.textContent = 'Madrugada del ' + new Date(y, m - 1, d).toLocaleDateString('es-CL', { weekday: 'long', day: 'numeric', month: 'long' }) + ' (después de medianoche)';
            } else if (i >= 0 && hhTkHour(value) < HH_NIGHT_ENDS) {
                note.textContent = 'De madrugada (después de medianoche)';
            } else {
                note.textContent = '';
            }
        }
        // Si la hora elegida ya no está disponible (cambió la fecha o la categoría), se borra y se pide otra.
        function hhValidateTime(fromUser) {
            const input = document.getElementById('time-select');
            const range = document.getElementById('time-range');
            range.classList.remove('err');
            if (input.value && !hhTimesLoading && !hhTimeOk(input.value)) {
                input.value = '';
                document.getElementById('time').value = '';
                document.getElementById('time_hour').value = '';
                document.getElementById('time_minute').value = '';
                document.getElementById('date').value = hhPick();
                document.getElementById('date-pick').value = hhPick();
                range.classList.add('err');
                range.textContent = 'La hora que tenías no está disponible ese día. Elige otra.';
                hhUpdateSummary(); hhCheckAvailability();
            } else {
                range.textContent = hhTimesLoading ? '' : hhOpeningText();
            }
        }

        // Lo que se envía: la fecha real del horario (la del día siguiente si es de madrugada) y la hora.
        function hhSyncTime() {
            const value = document.getElementById('time-select').value;
            if (!value || !hhTimeOk(value)) { document.getElementById('date').value = document.getElementById('date-pick').value = hhPick(); return; }
            document.getElementById('date').value = document.getElementById('date-pick').value = hhTkDate(value);
            document.getElementById('time').value = hhTkTime(value);
            document.getElementById('time_hour').value = hhTkHour(value);
            document.getElementById('time_minute').value = Number(value.slice(14, 16));
        }
        function hhCheckCouponWindow() {
            if (!hhCouponConstraints) return;
            const warning = document.getElementById('coupon-warning');
            const date = document.getElementById('date').value;
            const time = document.getElementById('time').value;
            if (!date || !time) { warning.classList.remove('show'); return; }
            // new Date('YYYY-MM-DDT12:00:00').getDay() da 0=Dom..6=Sáb, igual
            // que allowed_weekdays en el modelo -- por eso el mediodía fijo,
            // para no depender de la zona horaria del navegador.
            const hhmm = time.length > 5 ? time.slice(-5) : time;
            const { timeStart: tStart, timeEnd: tEnd } = hhCouponConstraints;
            const crosses = tStart && tEnd && tEnd <= tStart;
            // En un horario nocturno la madrugada cuenta como la noche anterior.
            const nightShift = crosses && hhmm < tEnd ? -1 : 0;
            const base = new Date(date + 'T12:00:00');
            base.setDate(base.getDate() + nightShift);
            const weekday = base.getDay();
            const weekdayOk = hhCouponConstraints.weekdays.length === 0 || hhCouponConstraints.weekdays.includes(weekday);
            const timeOk = !tStart || !tEnd || (crosses ? (hhmm >= tStart || hhmm < tEnd) : (hhmm >= tStart && hhmm < tEnd));
            if (weekdayOk && timeOk) {
                warning.classList.remove('show');
            } else {
                warning.textContent = `⚠️ El cupón aplica solo ${hhCouponConstraints.label} — con la fecha/hora elegida no vas a poder usarlo.`;
                warning.classList.add('show');
            }
        }

        // Antes el cliente solo se enteraba de que no había disponibilidad
        // DESPUÉS de completar nombre/teléfono/email y enviar todo el
        // formulario -- ahora se chequea en vivo apenas elige categoría,
        // fecha, hora y duración, con un debounce para no pegarle al
        // servidor en cada tecla/cambio.
        var hhPriceQuote = null;
        var hhPriceMessage = 'Elige habitación, horario y duración para ver el precio.';
        var hhPriceFailed = false;
        function hhPaintPrice() {
            const quote = hhPriceQuote;
            const detail = document.getElementById('price-detail');
            const empty = document.getElementById('price-empty');
            const note = document.getElementById('price-note');
            detail.hidden = !quote;
            empty.hidden = !!quote;
            empty.textContent = hhPriceMessage;
            document.getElementById('price-retry').hidden = !hhPriceFailed;
            note.textContent = quote ? (quote.note || 'Disponibilidad y precio se vuelven a validar al confirmar.') : '';
            if (!quote) return;
            const money = n => '$' + Number(n).toLocaleString('es-CL');
            let extras = 0;
            document.querySelectorAll('[data-extra-toggle]:checked').forEach(input => { extras += Number(input.dataset.extraPrice || 0); });
            document.getElementById('price-original').textContent = money(quote.original);
            document.getElementById('price-extras').textContent = money(extras);
            document.getElementById('price-discount-row').hidden = !quote.discount;
            document.getElementById('price-discount-label').textContent = quote.discount_label || 'Descuento';
            document.getElementById('price-discount').textContent = '− ' + money(quote.discount);
            document.getElementById('price-total-label').textContent = quote.conditional ? 'Total estimado' : 'Total';
            document.getElementById('price-total').textContent = money(quote.stay_total + extras) + ' CLP';
        }
        let hhAvailTimer = null;
        let hhAvailSeq = 0;
        function hhCheckAvailability() {
            const status = document.getElementById('avail-status');
            const catId = document.getElementById('room_category_id').value;
            const date = document.getElementById('date').value;
            const duration = document.getElementById('duration_minutes').value;
            const timeHour = document.getElementById('time_hour').value;
            const timeMinute = document.getElementById('time_minute').value;
            clearTimeout(hhAvailTimer);
            const mySeq = ++hhAvailSeq;
            hhPriceQuote = null;
            hhPriceFailed = false;
            hhPriceMessage = 'Elige habitación, horario y duración para ver el precio.';
            if (!catId || !date || !duration || timeHour === '' || timeMinute === '') {
                status.classList.remove('show');
                hhShortStay(null);
                hhPaintPrice();
                return;
            }
            hhPriceMessage = 'Calculando precio y disponibilidad…';
            hhPaintPrice();
            status.className = 'avail-status show checking';
            status.innerHTML = '<span class="spin"></span> Verificando disponibilidad…';
            hhAvailTimer = setTimeout(() => {
                const params = new URLSearchParams({
                    room_category_id: catId, date, duration_minutes: duration,
                    time_hour: timeHour, time_minute: timeMinute,
                    guests_count: document.getElementById('guests_count').value,
                    coupon_code: document.querySelector('input[name="coupon_code"]').value,
                });
                const roomId = document.querySelector('input[name="room_id"]').value;
                if (roomId) params.set('room_id', roomId);
                fetch('{{ route('catalog.reserve.availability') }}?' + params.toString(), { headers: { 'Accept': 'application/json' } })
                    .then((r) => r.ok ? r.json() : Promise.reject())
                    .then((data) => {
                        if (mySeq !== hhAvailSeq) return;
                        hhSyncTime();
                        hhPriceQuote = data.available ? data.quote : null;
                        hhPriceMessage = 'No hay disponibilidad para esta selección. Prueba otra hora o categoría.';
                        hhPaintPrice();
                        hhShortStay(data.available ? data.short_stay : null);
                        if (data.available && data.short_stay) {
                            // Cerca del cierre: se vende hasta la hora de cierre, con precio menor.
                            const ss = data.short_stay;
                            const fmt = (n) => '$' + Number(n).toLocaleString('es-CL');
                            status.className = 'avail-status show short';
                            status.innerHTML = '⏱ <b>Estadía corta por cierre.</b> A esa hora quedan ' + ss.minutes_label + ' para el cierre: '
                                + 'sales a las <b>' + ss.closes_at + '</b> y pagas <b>' + fmt(ss.price) + '</b> en vez de ' + fmt(ss.full_price) + '.';
                        } else if (data.available) {
                            status.className = 'avail-status show ok';
                            status.textContent = '✓ Hay disponibilidad para ese horario';
                        } else {
                            status.className = 'avail-status show no';
                            status.textContent = '✗ No hay disponibilidad para ese horario — prueba otra fecha, hora o duración';
                        }
                    })
                    .catch(() => {
                        if (mySeq !== hhAvailSeq) return;
                        hhPriceQuote = null;
                        hhPriceFailed = true;
                        hhPriceMessage = 'No pudimos consultar el precio. Vuelve a intentarlo.';
                        hhPaintPrice();
                        hhShortStay(null);
                        status.className = 'avail-status show no';
                        status.textContent = 'No pudimos verificar esta selección. Vuelve a consultar.';
                    });
            }, 450);
        }

        // Muestra (y exige) la casilla "Acepto salir a las HH:MM" solo cuando aplica.
        var hhShortClose = null;
        function hhShortStay(ss) {
            const box = document.getElementById('short-accept');
            const input = document.getElementById('short-accept-input');
            hhShortClose = ss ? ss.closes_at : null;
            box.hidden = !ss;
            input.required = !!ss;
            if (ss) document.getElementById('short-accept-text').textContent = 'Acepto salir a las ' + ss.closes_at + ' (hora de cierre)';
            else input.checked = false;
            hhUpdateSummary();
        }

        function hhUpdateSummary() {
            const cat = document.getElementById('room_category_id');
            const date = document.getElementById('date').value;
            const time = document.getElementById('time').value;
            const duration = document.getElementById('duration_minutes').selectedOptions[0]?.textContent;
            const summary = document.getElementById('booking-summary');
            if (!cat.value || !date || !time || !duration) return;
            const formatted = new Date(date + 'T12:00:00').toLocaleDateString('es-CL', {day:'2-digit', month:'2-digit', year:'numeric'});
            summary.innerHTML = `<strong>${cat.selectedOptions[0].textContent} · ${duration}</strong><small>${formatted} a las ${time}${hhShortClose ? ' · salida a las ' + hhShortClose : ''} · disponibilidad se confirma al enviar</small>`;
        }

        function hhUpdateExtrasTotal() {
            const category = document.getElementById('room_category_id').value;
            document.querySelectorAll('[data-from-category]').forEach(input => {
                const matches = input.dataset.fromCategory === category;
                input.closest('.extra-item').hidden = !matches;
                if (!matches) input.checked = false;
            });
            let total = 0;
            document.querySelectorAll('[data-extra-toggle]:checked').forEach((input) => { total += Number(input.dataset.extraPrice || 0); });
            const el = document.getElementById('extras-total');
            if (el) el.textContent = total ? `Extras seleccionados: + $${total.toLocaleString('es-CL')}` : 'Sin extras seleccionados';
            hhPaintPrice();
        }

        // Personas: botones − y + (1 a 10), sin teclear.
        (function () {
            const input = document.getElementById('guests_count');
            const buttons = document.querySelectorAll('#people-stepper button');
            const paint = function () {
                const v = Number(input.value) || 1;
                buttons.forEach(function (b) { b.disabled = Number(b.dataset.d) < 0 ? v <= Number(input.min) : v >= Number(input.max); });
            };
            buttons.forEach(function (b) {
                b.addEventListener('click', function () {
                    const next = Math.min(Number(input.max), Math.max(Number(input.min), (Number(input.value) || 1) + Number(b.dataset.d)));
                    input.value = next;
                    paint();
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
            input.addEventListener('input', paint);
            paint();
        })();
        document.getElementById('reserve-form').addEventListener('submit', hhSyncTime);
        document.getElementById('reserve-form').addEventListener('submit', function (e) {
            if (!hhTimeOk(document.getElementById('time-select').value)) {
                e.preventDefault();
                const range = document.getElementById('time-range');
                range.textContent = 'Elige la hora de llegada.';
                range.classList.add('err');
                const picker = document.getElementById('time-picker');
                picker.classList.add('missing');
                picker.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
        // Un solo envío: sin esto, un doble toque creaba dos reservas en dos habitaciones.
        (function () {
            const form = document.getElementById('reserve-form');
            const btn = document.getElementById('dock-pay');
            let sending = false;
            form.addEventListener('submit', function (e) {
                if (sending) { e.preventDefault(); return; }
                // Si otra validación frenó el envío (ej. la hora), no se bloquea
                // el botón: antes quedaba en "Enviando…" sin haber enviado nada.
                if (e.defaultPrevented) return;
                sending = true;
                if (btn) { btn.disabled = true; btn.dataset.label = btn.textContent; btn.textContent = 'Enviando…'; }
                document.getElementById('go-pay').classList.add('show');
                // Red de seguridad: si la página no avanzó, se puede volver a intentar.
                setTimeout(function () {
                    sending = false;
                    document.getElementById('go-pay').classList.remove('show');
                    if (btn) { btn.disabled = false; btn.textContent = btn.dataset.label || 'Continuar al pago'; }
                }, 20000);
            });
            // Al volver atrás desde la confirmación, el botón debe quedar usable otra vez.
            window.addEventListener('pageshow', function () {
                sending = false;
                document.getElementById('go-pay').classList.remove('show');
                if (btn) { btn.disabled = false; btn.textContent = btn.dataset.label || 'Continuar al pago'; }
            });
        })();
        ['room_category_id','date-pick','time-select','duration_minutes'].forEach(id => document.getElementById(id).addEventListener('change', () => { hhSyncTime(); hhUpdateSummary(); hhCheckCouponWindow(); hhCheckAvailability(); }));
        hhBuildTimes();
        // Si el formulario vuelve con una hora ya elegida (por un error al enviar), se deja puesta.
        (function () {
            const oh = document.getElementById('time_hour').value;
            if (oh !== '') {
                document.getElementById('time-select').value = hhPick() + ' ' + hhPad(parseInt(oh, 10)) + ':' + hhPad(parseInt(document.getElementById('time_minute').value || '0', 10));
            }
        })();
        hhBuildTimes();
        hhLoadTimes();
        document.getElementById('date-pick').addEventListener('change', hhLoadTimes);
        document.getElementById('room_category_id').addEventListener('change', hhLoadTimes);
        hhUpdateDurations();
        hhUpdateSummary();
        hhCheckCouponWindow();
        hhCheckAvailability();
        document.querySelectorAll('[data-extra-toggle]').forEach((input) => input.addEventListener('change', hhUpdateExtrasTotal));
        hhUpdateExtrasTotal();
        document.getElementById('room_category_id').addEventListener('change', hhUpdateExtrasTotal);
        document.getElementById('guests_count').addEventListener('change', hhCheckAvailability);
        document.getElementById('guests_count').addEventListener('input', hhCheckAvailability);
        (function () {
            const apply = document.getElementById('coupon-apply');
            if (!apply) return;
            const input = document.getElementById('coupon-input');
            const go = function () {
                const code = input.value.trim();
                if (!code) { input.focus(); return; }
                hhSyncTime();
                const params = new URLSearchParams({ categoria: document.getElementById('room_category_id').value, cupon: code });
                const roomId = document.querySelector('input[name="room_id"]').value;
                if (roomId) params.set('room_id', roomId);
                params.set('fecha', document.getElementById('date').value || hhPick());
                if (document.getElementById('time').value) params.set('hora', document.getElementById('time').value);
                if (document.getElementById('duration_minutes').value) params.set('duracion', document.getElementById('duration_minutes').value);
                window.location = '{{ route('catalog.reserve') }}?' + params.toString();
            };
            apply.addEventListener('click', go);
            input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); go(); } });
        })();
    </script>

    <script>
        // Reserva en pasos (estadía → extras → datos), todo en el mismo formulario: cambiar de paso
        // solo muestra/oculta secciones. El botón "atrás" del teléfono vuelve al paso anterior.
        (function () {
            const form = document.getElementById('reserve-form');
            const steps = Array.from(form.querySelectorAll('.step'));
            const last = steps.length;
            let current = 1;
            const fmtDate = (iso) => { const [y, m, d] = iso.split('-').map(Number); return new Date(y, m - 1, d).toLocaleDateString('es-CL', { weekday: 'short', day: 'numeric', month: 'short' }); };

            function recap() {
                hhSyncTime();
                const cat = document.getElementById('room_category_id');
                const dur = document.getElementById('duration_minutes');
                const date = document.getElementById('date').value;
                const time = document.getElementById('time').value;
                const guests = document.getElementById('guests_count').value;
                const text = [cat.selectedOptions[0]?.textContent, date ? fmtDate(date) : '', time, dur.selectedOptions[0]?.textContent, guests + (guests === '1' ? ' persona' : ' personas')].filter(Boolean).join(' · ');
                form.querySelectorAll('[data-recap]').forEach((el) => { el.textContent = text; });
            }

            function show(n, push) {
                current = Math.min(Math.max(1, n), last);
                steps.forEach((st) => { st.hidden = Number(st.dataset.step) !== current; });
                document.querySelectorAll('[data-only-step]').forEach((el) => { el.hidden = Number(el.dataset.onlyStep) !== current; });
                document.querySelectorAll('#steps [data-goto]').forEach((b) => {
                    const k = Number(b.dataset.goto);
                    b.classList.toggle('on', k === current);
                    b.classList.toggle('done', k < current);
                });
                document.getElementById('dock-next').hidden = current === last;
                document.getElementById('dock-pay').hidden = current !== last;
                document.getElementById('dock-next').textContent = current === 2 ? 'Continuar con mis datos' : 'Continuar';
                document.getElementById('reserve-heading').textContent = current === 1 ? 'Elige tu Playroom' : (current === last ? 'Completa tu reserva' : 'Hazlo a tu medida');
                document.body.dataset.reserveStep = current;
                recap();
                if (push) history.pushState({ hhStep: current }, '');
                if (push) window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            function fail(msg, el) {
                const box = document.getElementById('step1-error');
                box.textContent = msg;
                box.classList.add('show');
                (el || box).scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }

            // Antes de seguir, el paso 1 tiene que estar completo y con disponibilidad.
            function validStep1() {
                document.getElementById('step1-error').classList.remove('show');
                if (!hhTimeOk(document.getElementById('time-select').value)) {
                    const picker = document.getElementById('time-picker');
                    const range = document.getElementById('time-range');
                    picker.classList.add('missing');
                    range.textContent = 'Selecciona tu hora de llegada.';
                    range.classList.add('err');
                    picker.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return false;
                }
                for (const id of ['room_category_id', 'date-pick', 'duration_minutes', 'guests_count']) {
                    const el = document.getElementById(id);
                    if (!el.checkValidity()) { el.reportValidity(); return false; }
                }
                const status = document.getElementById('avail-status');
                if (!hhPriceQuote && !status.classList.contains('checking')) return fail('Consulta el precio y la disponibilidad antes de continuar.', status);
                if (status.classList.contains('no')) return fail('No hay disponibilidad para ese horario. Prueba otra fecha, hora o duración.', status);
                if (status.classList.contains('checking')) return fail('Estamos revisando la disponibilidad, espera un segundo y vuelve a intentar.');
                const accept = document.getElementById('short-accept');
                if (!accept.hidden && !document.getElementById('short-accept-input').checked) return fail('Marca la casilla para aceptar la hora de salida.', accept);
                return true;
            }

            // Los combos "a elección" tienen que quedar elegidos antes de pasar a los datos.
            function validExtras() {
                const pending = Array.from(steps[1]?.querySelectorAll('.cc-box') || []).filter((b) => !b.querySelector('.cc-toggle.cc-done'));
                if (!pending.length) return true;
                pending.forEach((b) => b.classList.add('cc-missing', 'cc-open'));
                pending[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }

            form.querySelectorAll('[data-next]').forEach((b) => b.addEventListener('click', () => {
                if (current === 1 && !validStep1()) return;
                if (current === 2 && last === 3 && !validExtras()) return;
                show(current + 1, true);
            }));
            document.querySelectorAll('[data-goto]').forEach((b) => b.addEventListener('click', () => {
                const k = Number(b.dataset.goto);
                if (k < current) show(k, true);
            }));
            window.addEventListener('popstate', (e) => show(e.state?.hhStep || 1, false));
            ['room_category_id', 'date-pick', 'time-select', 'duration_minutes', 'guests_count'].forEach((id) => document.getElementById(id).addEventListener('change', () => document.getElementById('step1-error').classList.remove('show')));

            history.replaceState({ hhStep: {{ $startStep }} }, '');
            show({{ $startStep }}, false);
            window.scrollTo(0, 0);
        })();
    </script>
@include('partials.combo-choices')
    <script>
        if (window.fbq) fbq('track', 'InitiateCheckout');
        // Al enviar el formulario: dejó sus datos para reservar.
        document.querySelectorAll('form[action$="/catalogo/reservar"]').forEach((form) => form.addEventListener('submit', () => {
            if (window.fbq) fbq('track', 'AddPaymentInfo');
        }, { once: true }));
    </script>
    @unless ($selectedCoupon || $selectedCredit)
        @include('catalog._welcome-offer', ['welcomeApplyInPage' => true])
    @endunless
</body>
</html>
