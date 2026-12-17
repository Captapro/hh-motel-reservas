<style>
    .hh-nav-wrap { position: sticky; top: 0; z-index: 100; }
    .hh-navbar { display:flex; align-items:center; gap:6px; padding:14px 24px; border-bottom:1px solid #292929; flex-wrap:wrap; background:#111; }
    .hh-navbar .hh-brand { font-size:14px; font-weight:700; letter-spacing:.03em; color:#eee; margin-right:10px; white-space:nowrap; }
    .hh-navbar a { color:#aaa; text-decoration:none; font-size:13px; padding:6px 11px; border-radius:6px; }
    .hh-navbar a.hh-active, .hh-navbar a:hover { background:#222; color:#fff; }
    .hh-navbar .hh-spacer { flex:1; }
    .hh-reception { position:relative; }
    .hh-reception summary { list-style:none; cursor:pointer; display:flex; align-items:center; gap:6px; padding:6px 10px; border:1px solid #d1d5db; border-radius:7px; background:#fff !important; color:#1f2937 !important; font-size:12.5px; font-weight:600; white-space:nowrap; opacity:1 !important; }
    .hh-reception summary::-webkit-details-marker { display:none; }
    .hh-reception .hh-dot { display:inline-block; width:9px; height:9px; border-radius:50%; background:#9ca3af; margin-right:5px; }
    .hh-reception .hh-dot.on { background:#16a34a; } .hh-reception .hh-dot.idle { background:#f59e0b; } .hh-reception .hh-dot.off { background:#9ca3af; }
    .hh-reception-pop { position:absolute; left:0; top:calc(100% + 6px); z-index:9990; min-width:260px; background:#fff; color:#1f2937; border:1px solid #e5e7eb; border-radius:10px; box-shadow:0 8px 24px rgba(0,0,0,.15); padding:6px 0; }
    .hh-reception-row { padding:8px 12px; font-size:12.5px; line-height:1.45; color:#4b5563; border-bottom:1px solid #f3f4f6; white-space:normal; }
    .hh-reception-row:last-child { border-bottom:0; }
    .hh-reception-row b { color:#111827; display:flex; align-items:center; font-size:13px; }
    .hh-navbar .hh-new-btn { background:#ff7918; color:#fff !important; padding:9px 16px; border-radius:7px; font-size:13.5px; font-weight:600; white-space:nowrap; }
    .hh-navbar .hh-new-btn:hover { background:#df6209; }
    .hh-navbar .hh-new-btn.hh-alt-btn { background:transparent !important; border:1px solid #ff7918; color:#ff7918 !important; box-shadow:none; }
    .hh-navbar .hh-new-btn.hh-alt-btn:hover { background:#ff791822 !important; }
    .hh-tariff-chip {
        display:flex; align-items:center; gap:7px; white-space:nowrap;
        background:#1c2f1c; border:1px solid #2e5a2e; border-radius:8px;
        padding:9px 13px; font-size:12px;
    }
    .hh-tariff-chip.hh-closed { background:#2a2a1c; border-color:#5a5230; }
    .hh-tariff-chip .hh-tag {
        font-family: ui-monospace, monospace; font-weight:700; font-size:11px;
        padding:2px 8px; border-radius:20px; background:#2e6e45; color:#eafff0;
    }
    .hh-tariff-chip.hh-closed .hh-tag { background:#93641a; color:#fff3d6; }
    .hh-tariff-chip .hh-when { color:#aaa; }
    .hh-subnav { display:flex; align-items:center; gap:4px; padding:10px 24px; border-bottom:1px solid #222; flex-wrap:wrap; background:#161616; }
    .hh-subnav a { color:#888; text-decoration:none; font-size:12.5px; padding:5px 10px; border-radius:6px; }
    .hh-subnav a.hh-active, .hh-subnav a:hover { background:#222; color:#eee; }
    .hh-subnav-group { display:flex; align-items:center; gap:4px; }
    .hh-subnav-group + .hh-subnav-group { border-left:1px solid #2e2e2e; padding-left:12px; margin-left:8px; }
    /* Antes era "a.hh-danger", pero el botón de Salir es un <button>, no un
       <a> -- ese selector nunca calzaba, así que heredaba el --hh-ink casi
       negro que hh-theme.css fuerza en el body (pensado para fondo claro),
       invisible sobre el fondo oscuro del navbar. */
    .hh-navbar .hh-danger { color:#a87878; }
    .hh-navbar .hh-danger:hover { background:#2e1c1c; color:#e88a8a; }
    .hh-shift-pending { display:flex; align-items:center; justify-content:center; gap:12px; flex-wrap:wrap; padding:9px 16px; background:#3a2a10; border-bottom:1px solid #93641a; color:#ffd89a; font-size:13.5px; }
    .hh-close-blocked { background:#4a1414; border-bottom-color:#b42323; color:#ffd2d2; }
    .hh-shift-pending a { background:#ff7918; color:#21170e; font-weight:700; text-decoration:none; padding:6px 12px; border-radius:6px; }
</style>
{{-- Se incrusta el CSS en vez de enlazarlo: al ser un archivo externo, la
     latencia de red (notoria en Render) dejaba una fraccion de segundo con
     el texto sin estilo antes de que cargara -- ese era el "flash" al
     navegar entre secciones. Incrustado no depende de una segunda descarga. --}}
<style>{!! file_get_contents(public_path('css/hh-theme.css')) !!}</style>
{{-- Clientes, Productos, Caja, Operaciones, Ventas, Opiniones y toda Administración van en fondo blanco, como Analytics. --}}
@php
    $hhRoute = request()->route()?->getName();
    $hhLight = (! \Illuminate\Support\Str::is('admin.analytics.*', (string) $hhRoute) || $hhRoute === 'admin.analytics.returning') && (
        \Illuminate\Support\Str::is('admin.*', (string) $hhRoute)
        || in_array(\App\Support\AccessSections::forRoute($hhRoute), ['clientes', 'productos', 'caja', 'operaciones', 'ventas', 'opiniones', 'claves'], true)
    );
@endphp
@if ($hhLight)
    <style>{!! file_get_contents(public_path('css/hh-light.css')) !!}</style>
    <style>#hh-host-view-btn { width:auto; margin:0; background:#111827; border:1px solid #111827; border-radius:6px; color:#fff; cursor:pointer; font:inherit; font-size:12.5px; font-weight:700; padding:6px 10px; }</style>
@endif
<script>
    // Si la explicación se saldría por la derecha de la pantalla, se abre hacia la izquierda.
    document.addEventListener('mouseover', function (e) {
        var el = e.target.closest ? e.target.closest('[data-tip]') : null;
        if (el) { el.classList.toggle('tip-r', el.getBoundingClientRect().left + 330 > window.innerWidth); }
    });
</script>
@php
    // La ronda de turno es un panel aparte: solo registrar y revisar cada Playroom.
    $hhRondaOnly = (bool) session(\App\Http\Middleware\RestrictRondaSession::SESSION_KEY);
    // Con la sesión completa (computador de recepción) la ronda es una pantalla más del
    // sistema; el modo «app» queda para el ingreso con PIN y para lo que se abre desde él.
    $hhRound = $hhRondaOnly || request()->boolean('ronda');
@endphp
@if ($hhRound)
    <style>body { margin-left:0 !important; padding-left:0 !important; }</style>
    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; padding:12px 16px; background:#111; color:#eee; border-bottom:1px solid #292929; font:700 14px -apple-system,'Segoe UI',sans-serif;">
        <span>HH MOTEL · Ronda de turno</span>
        @if ($hhRondaOnly)
            <form method="POST" action="{{ route('ronda.logout') }}" style="margin:0;">@csrf<button type="submit" style="background:none; border:none; padding:0; color:#ff9a4d; font-size:13px; cursor:pointer;">Salir de la ronda</button></form>
        @else
            <a href="{{ route('rooms.board') }}" style="color:#ff9a4d; font-size:13px; text-decoration:none;">Salir de la ronda</a>
        @endif
    </div>
@else
@include('partials.sidebar')
<div class="hh-nav-wrap">
    @if (! empty($closeOverdue) && $closeOverdue->isNotEmpty())
        <div class="hh-shift-pending hh-close-blocked">⛔ {{ $closeOverdue->count() === 1 ? 'Hay 1 estadía sin cerrar' : 'Hay '.$closeOverdue->count().' estadías sin cerrar' }} ({{ $closeOverdue->map(fn ($b) => $b->room?->name)->filter()->implode(', ') }}): no se puede reservar, hacer check-in ni vender hasta cerrarlas. <a href="{{ route('stays.pending') }}">Cerrar ahora</a></div>
    @elseif (! empty($closeSoon) && $closeSoon->isNotEmpty())
        <div class="hh-shift-pending">⚠ {{ $closeSoon->map(fn ($b) => $b->room?->name.' (salió a las '.$b->ends_at->format('H:i').')')->implode(', ') }} pasó su hora de salida: ciérrala antes de que se bloqueen las reservas. <a href="{{ route('stays.pending') }}">Ver</a></div>
    @endif
    @if (! empty($checkinOverdue) && $checkinOverdue->isNotEmpty())
        <div class="hh-shift-pending hh-close-blocked">⛔ {{ $checkinOverdue->count() === 1 ? 'Hay 1 ingreso sin check-in' : 'Hay '.$checkinOverdue->count().' ingresos sin check-in' }} ({{ $checkinOverdue->map(fn ($b) => $b->room?->name)->filter()->implode(', ') }}): no se puede reservar ni vender hasta hacerlo. <a href="{{ route('checkin.pending') }}">Hacer check-in</a></div>
    @elseif (! empty($checkinSoon) && $checkinSoon->isNotEmpty())
        <div class="hh-shift-pending">⚠ {{ $checkinSoon->map(fn ($b) => $b->room?->name)->filter()->implode(', ') }}: ingreso creado sin check-in. Hazlo antes de que se bloqueen las reservas. <a href="{{ route('checkin.pending') }}">Ver</a></div>
    @endif
    @if (! empty($machineOverdue) && $machineOverdue->isNotEmpty())
        <div class="hh-shift-pending hh-close-blocked">⛔ {{ $machineOverdue->count() === 1 ? 'Hay 1 cobro de la máquina sin registrar' : 'Hay '.$machineOverdue->count().' cobros de la máquina sin registrar' }} ({{ $machineOverdue->map(fn ($c) => '$'.number_format($c['amount'], 0, ',', '.').' a las '.$c['at']->format('H:i'))->implode(', ') }}): no se puede reservar ni hacer check-in hasta anotarlos. <a href="{{ route('machine.pending') }}">Registrar ahora</a></div>
    @elseif (! empty($machineSoon) && $machineSoon->isNotEmpty())
        <div class="hh-shift-pending">⚠ La máquina cobró {{ $machineSoon->map(fn ($c) => '$'.number_format($c['amount'], 0, ',', '.').' a las '.$c['at']->format('H:i'))->implode(', ') }} y todavía no está anotado: regístralo en su reserva antes de que se bloqueen las reservas. <a href="{{ route('machine.pending') }}">Ver</a></div>
    @endif
    @if (! empty($shiftClosing))
        <div class="hh-shift-pending" style="background:{{ $shiftClosing['passed'] ? '#dc2626' : '#f59e0b' }}; color:#fff;">
            @if ($shiftClosing['passed'])
                ⏰ Tu turno cerró a las {{ $shiftClosing['at']->timezone('America/Santiago')->format('H:i') }}. Tienes hasta las <b>{{ $shiftClosing['deadline']->timezone('America/Santiago')->format('H:i') }}</b> para entregarlo; si no, se cierra tu sesión.
            @else
                ⏰ Tu turno cierra a las {{ $shiftClosing['at']->timezone('America/Santiago')->format('H:i') }}. Entrégalo (cuadra caja y productos) antes de las {{ $shiftClosing['deadline']->timezone('America/Santiago')->format('H:i') }}.
            @endif
            <a href="{{ route('shift.deliver') }}" style="color:#fff; font-weight:800; text-decoration:underline;">Entregar turno ahora</a>
        </div>
    @endif
    @if (! empty($shiftRound) && ! request()->routeIs('shift_round.*'))
        <div class="hh-shift-pending" style="background:#1d4ed8;color:#fff;">
            🧭 Te falta la ronda de tu turno: llevas {{ $shiftRound['done'] }} de {{ $shiftRound['total'] }} Playrooms listas revisadas. Revisa también lo que dejó el turno anterior y las novedades pendientes.
            <a href="{{ route('shift_round.index') }}" style="color:#fff;font-weight:800;text-decoration:underline;">Ir a la ronda</a>
        </div>
    @endif
    @if (! empty($shiftReceivePending))
        <div class="hh-shift-pending">⚠ Te falta recibir el turno (contar caja y productos). <a href="{{ route('shift.receive') }}">Recibir turno ahora</a></div>
    @endif
    <div class="hh-navbar">
        <span class="hh-brand">HH MOTEL</span>
        @php $u = auth()->user(); @endphp
        @if ($u?->canAccess('tablero'))<a href="{{ route('rooms.board') }}" class="{{ request()->routeIs('rooms.board') ? 'hh-active' : '' }}">Tablero</a>@endif
        @if ($u?->canAccess('tablero'))<a href="{{ route('rooms.packs') }}" class="{{ request()->routeIs('rooms.packs') ? 'hh-active' : '' }}">Packs</a>@endif
        @if ($u?->canAccess('tablero') || $u?->canAccess('calendario'))<a href="{{ route('reservations.search') }}" class="{{ request()->routeIs('reservations.search') ? 'hh-active' : '' }}">Buscar reserva</a>@endif
        @if ($u?->canAccess('ventas'))<a href="{{ route('sales.monthly') }}" class="{{ request()->routeIs('sales.*') ? 'hh-active' : '' }}">Ventas</a>@endif
        @if ($u?->canAccess('caja'))<a href="{{ route('cash.show') }}" class="{{ request()->routeIs('cash.show') ? 'hh-active' : '' }}">Caja</a>@endif
        @if ($u?->canAccess('operaciones'))
            @if ($u->role === 'recepcion')
                <a href="{{ route('mucamas.activity') }}" class="{{ request()->routeIs('mucamas.activity*') ? 'hh-active' : '' }}">Mucamas</a>
            @else
                <a href="{{ route('aseo.daily') }}" class="{{ request()->routeIs('aseo.daily') ? 'hh-active' : '' }}">Aseo del día</a>
            @endif
            <a href="{{ route('rooms.inspections.panel') }}" class="{{ request()->routeIs('rooms.inspections.*') ? 'hh-active' : '' }}">Mantención</a>
        @endif
        @if ($u?->isAdministrador())
            <a href="{{ route('admin.customers.index') }}" class="{{ request()->routeIs('admin.*') ? 'hh-active' : '' }}">Admin</a>
        @elseif ($u?->canAccess('clientes'))
            <a href="{{ route('admin.customers.index') }}" class="{{ request()->routeIs('admin.customers.*') ? 'hh-active' : '' }}">Clientes</a>
        @endif
        <span class="hh-spacer"></span>
        @stack('nav-before-tariff')
        @if (isset($showTariff) && $showTariff)
            @if ($tariff)
                <div class="hh-tariff-chip">
                    <span class="hh-tag">{{ $tariff['rate_rule']->name }}</span>
                    <span class="hh-when">cierra en {{ $closesLabel }}</span>
                </div>
            @else
                <div class="hh-tariff-chip hh-closed">
                    <span class="hh-tag">FUERA DE HORARIO</span>
                    <span class="hh-when">@if($nextOpeningLabel) abre en {{ $nextOpeningLabel }} @else sin tarifas @endif</span>
                </div>
            @endif
        @endif
        @stack('nav-actions')
        <a class="hh-new-btn" href="{{ route('reservations.create', ['modo' => 'ingreso']) }}">+ Ingreso presencial</a>
        <a class="hh-new-btn hh-alt-btn" href="{{ route('reservations.create') }}">+ Reserva</a>
        <a class="hh-new-btn hh-alt-btn" href="https://eboleta.sii.cl/emitir/" target="hh_sii_boleta" rel="noopener" data-sii-boleta title="Abre el SII en una ventana al lado del sistema">Emitir boleta</a>
        @auth
            @if (auth()->user()->isRecepcion() || auth()->user()->isAdministrador())
                @include('partials.hh-sound')
                <button type="button" id="hh-sound-btn" data-state="on" aria-label="Sonido de alarmas" title="Sonido de alarmas">🔊</button>
            @endif
            @if (auth()->user()->isAdministrador())
                @php $hhReception = \App\Support\ReceptionPresence::current(); $hhOnline = $hhReception->where('active', true); @endphp
                <details class="hh-reception">
                    <summary title="Quién tiene la sesión de recepción abierta">
                        <span class="hh-dot {{ $hhOnline->isNotEmpty() ? 'on' : ($hhReception->isNotEmpty() ? 'idle' : 'off') }}"></span>
                        Recepción: {{ $hhOnline->isNotEmpty() ? $hhOnline->pluck('name')->implode(', ') : ($hhReception->isNotEmpty() ? $hhReception->first()['name'].' (inactivo)' : 'nadie') }}
                    </summary>
                    <div class="hh-reception-pop">
                        @forelse ($hhReception as $p)
                            <div class="hh-reception-row">
                                <b><span class="hh-dot {{ $p['active'] ? 'on' : 'idle' }}"></span>{{ $p['name'] }}</b>
                                <div>{{ $p['shift_since'] ? 'Turno abierto desde '.$p['shift_since']->timezone('America/Santiago')->format('H:i') : 'Sin turno abierto' }}</div>
                                <div>{{ $p['last_seen'] ? ($p['active'] ? 'Usando el sistema ahora' : 'Último movimiento '.$p['last_seen']->timezone('America/Santiago')->format('H:i')) : 'Sin sesión abierta en la última hora' }}@if ($p['device']) · {{ $p['device'] }}@endif</div>
                            </div>
                        @empty
                            <div class="hh-reception-row">Ningún anfitrión con turno abierto ni sesión usada en la última hora.</div>
                        @endforelse
                    </div>
                </details>
            @endif
            @if (auth()->user()->isAdministrador() && ($hhShiftAlerts = \App\Models\ShiftHandover::pendingReviewCount()) > 0)
                <a href="{{ route('cash.shifts') }}" style="background:#ffc233; color:#3a2a00; font-weight:700;">⚠ Turnos con diferencias ({{ $hhShiftAlerts }})</a>
            @endif
            <a href="{{ route('account.password') }}" title="Cambiar mi contraseña" style="color:#aaa; font-size:12.5px; padding:0 4px;">{{ auth()->user()->name }} · 🔑</a>
            @if (auth()->user()->isSoporte())
                <form method="POST" action="{{ route('host_view.start') }}" style="display:inline;">
                    @csrf
                    <button type="submit" id="hh-host-view-btn">Ver como anfitrión</button>
                </form>
            @endif
            @if ($hostView ?? false)
                {{-- Nada de entregar turno: es soporte mirando, no un turno real. --}}
            @elseif (auth()->user()->isRecepcion())
                {{-- El anfitrión sale entregando el turno: cuenta los productos. --}}
                <a href="{{ route('shift.deliver') }}" class="hh-danger">Entregar turno y salir</a>
            @else
                <form method="POST" action="{{ route('logout') }}" style="display:inline;">
                    @csrf
                    <button type="submit" class="hh-danger" style="background:none; border:none; cursor:pointer; font:inherit;">Salir</button>
                </form>
            @endif
        @endauth
    </div>
    {{-- Analytics, Opiniones, Analista de IA y Mercado Pago son herramientas de uso diario: no llevan la barra de configuración. --}}
    @if (request()->routeIs('admin.*') && ! request()->routeIs('admin.analytics.*', 'admin.reviews.*', 'admin.analyst.*', 'admin.mercadopago.*', 'admin.conversations.*', 'admin.quotes.*') && auth()->user()?->isAdministrador())
        {{-- Solo configuraciones generales acá, agrupadas por tema. Clientes,
             Analytics y Personal/Turnos ya tienen su propio ícono en el riel
             izquierdo -- repetirlos acá era puro ruido. --}}
        <div class="hh-subnav">
            <span class="hh-subnav-group">
                <a href="{{ route('admin.categories.index') }}" class="{{ request()->routeIs('admin.categories.*') ? 'hh-active' : '' }}">Categorías</a>
                <a href="{{ route('admin.rooms.index') }}" class="{{ request()->routeIs('admin.rooms.*') ? 'hh-active' : '' }}">Playrooms</a>
                <a href="{{ route('admin.furniture.index') }}" class="{{ request()->routeIs('admin.furniture.*') ? 'hh-active' : '' }}">Mobiliario</a>
            </span>
            <span class="hh-subnav-group">
                <a href="{{ route('admin.rates.index') }}" class="{{ request()->routeIs('admin.rates.*') ? 'hh-active' : '' }}">Tarifas</a>
                <a href="{{ route('admin.offers.index') }}" class="{{ request()->routeIs('admin.offers.*') ? 'hh-active' : '' }}">Ofertas</a>
                <a href="{{ route('admin.upsells.index') }}" class="{{ request()->routeIs('admin.upsells.*') ? 'hh-active' : '' }}">Upsells</a>
                <a href="{{ route('admin.coupons.index') }}" class="{{ request()->routeIs('admin.coupons.*') ? 'hh-active' : '' }}">Cupones</a>
                <a href="{{ route('admin.short_stay.edit') }}" class="{{ request()->routeIs('admin.short_stay.*') ? 'hh-active' : '' }}">Estadía corta</a>
                <a href="{{ route('admin.late_arrival.edit') }}" class="{{ request()->routeIs('admin.late_arrival.*') ? 'hh-active' : '' }}">Atrasos</a>
                <a href="{{ route('admin.forgotten_close.edit') }}" class="{{ request()->routeIs('admin.forgotten_close.*') ? 'hh-active' : '' }}">Cierres olvidados</a>
                <a href="{{ route('admin.closing_extensions.index') }}" class="{{ request()->routeIs('admin.closing_extensions.*') ? 'hh-active' : '' }}">Horario especial</a>
            </span>
            <span class="hh-subnav-group">
                <a href="{{ route('admin.products.index') }}" class="{{ request()->routeIs('admin.products.*') ? 'hh-active' : '' }}">Productos</a>
                <a href="{{ route('admin.combos.index') }}" class="{{ request()->routeIs('admin.combos.*') ? 'hh-active' : '' }}">Combos</a>
                <a href="{{ route('admin.tv_screen.edit') }}" class="{{ request()->routeIs('admin.tv_screen.*') ? 'hh-active' : '' }}">Pantalla TV</a>
                <a href="{{ route('admin.core_extras.index') }}" class="{{ request()->routeIs('admin.core_extras.*') ? 'hh-active' : '' }}">Extras core</a>
            </span>
            <span class="hh-subnav-group">
                <a href="{{ route('admin.customers.index') }}" class="{{ request()->routeIs('admin.customers.*') ? 'hh-active' : '' }}">Clientes</a>
            </span>
            <span class="hh-subnav-group">
                <a href="{{ route('admin.staff.index') }}" class="{{ request()->routeIs('admin.staff.*') ? 'hh-active' : '' }}">Personal</a>
                <a href="{{ route('admin.shift_logs.index') }}" class="{{ request()->routeIs('admin.shift_logs.*') ? 'hh-active' : '' }}">Registro de turnos</a>
                <a href="{{ route('admin.shift_close.edit') }}" class="{{ request()->routeIs('admin.shift_close.*') ? 'hh-active' : '' }}">Cierre de turnos</a>
                @if (auth()->user()?->isSoporte())
                    <a href="{{ route('admin.access.index') }}" class="{{ request()->routeIs('admin.access.*') ? 'hh-active' : '' }}">Perfiles y accesos</a>
                    <a href="{{ route('admin.activity.index') }}" class="{{ request()->routeIs('admin.activity.*') ? 'hh-active' : '' }}">Actividad y accesos</a>
                    <a href="{{ route('admin.mucama_settings.edit') }}" class="{{ request()->routeIs('admin.mucama_settings.*') ? 'hh-active' : '' }}">Ajustes de mucamas</a>
                @endif
                <a href="{{ route('admin.help.index') }}" class="{{ request()->routeIs('admin.help.*') ? 'hh-active' : '' }}">Asistente de ayuda</a>
            </span>
            @if (auth()->user()?->isSoporte())
                <span class="hh-subnav-group">
                    <a href="{{ route('admin.historical.index') }}" class="{{ request()->routeIs('admin.historical.*') ? 'hh-active' : '' }}">Ventas históricas</a>
                    <a href="{{ route('admin.ghl.index') }}" class="{{ request()->routeIs('admin.ghl.*') ? 'hh-active' : '' }}">Integración GHL</a>
                    <a href="{{ route('admin.cleanup.index') }}" class="{{ request()->routeIs('admin.cleanup.*') ? 'hh-active' : '' }}">Limpieza</a>
                </span>
            @endif
        </div>
    @endif
</div>
@endif
@if ($hostView ?? false)
    <div style="position:fixed; left:50%; bottom:16px; transform:translateX(-50%); z-index:9990; display:flex; align-items:center; gap:12px; flex-wrap:wrap; justify-content:center; background:#3a2a12; border:1px solid #ff7918; color:#ffd2ad; padding:10px 16px; border-radius:10px; font:13.5px -apple-system,'Segoe UI',sans-serif; box-shadow:0 6px 24px rgba(0,0,0,.5); max-width:calc(100vw - 32px);">
        <span><b>Vista de anfitrión</b> · {{ session('host_view_blocked') ? 'no se guardó: solo es para mirar' : 'solo para mirar, no guarda cambios' }}</span>
        <form method="POST" action="{{ route('host_view.stop') }}" style="margin:0;">
            @csrf
            <button type="submit" style="background:#ff7918; color:#fff; border:none; border-radius:6px; padding:7px 12px; font:inherit; font-weight:600; cursor:pointer;">Volver a soporte</button>
        </form>
    </div>
@endif
<script>
    // El SII no permite abrirse dentro de otro sitio: va en una ventana aparte, siempre la misma, pegada a la derecha.
    document.addEventListener('click', function (e) {
        const link = e.target.closest && e.target.closest('[data-sii-boleta]');
        if (!link) return;
        e.preventDefault();
        const width = 560, height = Math.min(900, screen.availHeight);
        const win = window.open(link.href, 'hh_sii_boleta', 'width=' + width + ',height=' + height + ',left=' + Math.max(0, screen.availWidth - width) + ',top=0');
        if (win) win.focus();
    });
</script>
<script>
    // Pantalla completa / aplicación instalada (sin pestañas ni barra de direcciones).
    (function () {
        if (!document.querySelector('link[rel="manifest"]')) {
            var l = document.createElement('link'); l.rel = 'manifest'; l.href = '{{ asset('manifest-recepcion.webmanifest') }}'; document.head.appendChild(l);
        }
        var btn = document.getElementById('hh-app-btn'); if (!btn) return;
        var installed = window.matchMedia('(display-mode: standalone)').matches || window.matchMedia('(display-mode: fullscreen)').matches || navigator.standalone;
        var deferred = null;
        window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferred = e; });
        var ua = navigator.userAgent, mac = /Mac/.test(ua), safari = /Safari/.test(ua) && !/Chrome|Chromium|Edg/.test(ua);
        var keys = mac ? 'Ctrl + Cmd + F' : 'F11';
        if (installed) btn.textContent = '⛶ Pantalla completa (' + keys + ')';
        btn.addEventListener('click', function () {
            if (installed) {
                var el = document.documentElement;
                if (document.fullscreenElement) { document.exitFullscreen(); return; }
                if (el.requestFullscreen) el.requestFullscreen().catch(function () {});
                return;
            }
            if (deferred) { deferred.prompt(); deferred = null; return; }
            alert(safari
                ? 'Para instalar el sistema como aplicación en Safari: menú Archivo → Añadir al Dock. Después ábrelo desde el Dock y pásalo a pantalla completa con ' + keys + '.'
                : 'Para instalar el sistema como aplicación: en Chrome o Edge, menú ⋮ → Guardar y compartir → Instalar (o el ícono de instalar en la barra de direcciones). Después ábrelo desde el escritorio y pásalo a pantalla completa con ' + keys + '.');
        });
    })();
</script>
{{-- Aviso del número de voucher retirado a pedido (6-dic): el sistema sigue anotándolo solo. --}}
@unless ($hhRound)
    @include('partials.help-widget')
@endunless
@auth
    @if (auth()->user()->isRecepcion() || auth()->user()->isAdministrador())
        @include('partials.staff-notice-alert')
    @endif
    @if (auth()->user()->isRecepcion() && ! $hhRound)
        @include('partials.ending-soon-bar')
    @endif
    {{-- Soporte no recibe avisos de conversaciones (pedido del usuario, 30-nov): los revisa en Conversaciones. --}}
    @if ((auth()->user()->isRecepcion() || auth()->user()->isAdministrador()) && ! auth()->user()->isSoporte() && ! $hhRound)
        @include('partials.attention-bar')
    @endif
    @include('partials.id-scanner')
    @unless ($hhRound)
        @include('partials.shift-notes-alert')
    @endunless
@endauth
