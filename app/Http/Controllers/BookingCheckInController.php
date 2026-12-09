<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingGuest;
use App\Models\Combo;
use App\Models\Product;
use App\Models\Room;
use App\Models\UpsellImpression;
use App\Models\UpsellOffer;
use App\Services\Booking\AvailabilityChecker;
use App\Services\Booking\BookingAllocationService;
use App\Services\Booking\ConsumptionService;
use App\Services\Booking\CouponProofs;
use App\Services\Booking\LateArrivalPolicy;
use App\Services\Pricing\RateRuleResolver;
use App\Services\Pricing\UpsellResolver;
use App\Support\GuestLine;
use App\Support\PassScans;
use App\Support\Rut;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BookingCheckInController extends Controller
{
    private const TERMINAL = ['CANCELADA', 'EXPIRADA', 'NO_SHOW', 'FINALIZADA'];

    /**
     * Destino del QR del pase. Recepción lo escanea y cae directo en lo que
     * queda pendiente: cobrar el saldo (si hay) y después el check-in completo
     * con acompañantes y consumo. Si ya entró o la reserva está cerrada, va a
     * su ficha.
     */
    public function validatePass(Request $request, string $code): View|RedirectResponse
    {
        $booking = Booking::with(['customer', 'room'])->where('code', $code)->firstOrFail();

        // Escaneo con el celular: solo verifica el pase y avisa en el computador
        // de recepción, donde se hace el cobro y el check-in. Nada que hacer acá.
        if (! $request->boolean('ir')) {
            $valid = ! $booking->checked_in_at && ! in_array($booking->booking_status, self::TERMINAL, true);
            if ($valid) {
                PassScans::record($booking->code);
            }

            return view('reservations.pass-check', ['booking' => $booking, 'valid' => $valid]);
        }

        PassScans::forget($booking->code);

        if ($booking->checked_in_at || in_array($booking->booking_status, self::TERMINAL, true)) {
            return redirect()->route('reservations.show', $booking->code);
        }
        if ($booking->balanceDue() > 0) {
            return redirect()->route('payments.create', ['code' => $booking->code, 'after' => 'pase'])
                ->with('status', 'Pase de '.$booking->customer->name.' — '.$booking->room->name.'. Falta cobrar el saldo; después se hace el check-in.');
        }

        return redirect()->route('bookings.checkin.show', $booking->code)
            ->with('status', 'Pase de '.$booking->customer->name.' — '.$booking->room->name.'. Completa el check-in.');
    }

    /** Sin el Playroom pagado no hay check-in: primero se registra el pago. */
    private function toPaymentFirst(Booking $booking, int $due, string $after): RedirectResponse
    {
        return redirect()->route('payments.create', ['code' => $booking->code, 'after' => $after])
            ->withErrors(['booking' => 'El Playroom tiene que estar pagado antes del check-in. Falta cobrar $'.number_format($due, 0, ',', '.').'.']);
    }

    public function show(string $code, UpsellResolver $upsells, CouponProofs $proofs): View|RedirectResponse
    {
        $booking = Booking::with(['room.category', 'customer', 'addons', 'guests', 'coupon'])->where('code', $code)->firstOrFail();

        if ($booking->checked_in_at || in_array($booking->booking_status, self::TERMINAL, true)) {
            return redirect()->route('reservations.show', $booking->code);
        }
        if ($due = $booking->roomBalanceDue()) {
            return $this->toPaymentFirst($booking, $due, request()->query('flujo') === 'ingreso' ? 'checkin' : 'pase');
        }

        $products = Product::where('is_active', true)->orderBy('display_order')->get();
        $combos = Combo::with('items.product')->where('is_active', true)->orderBy('display_order')->get();

        $applicable = $upsells->applicableFor($booking->room, $booking->duration_minutes, $booking->starts_at, $booking->id, $booking->ends_at)
            ->map(fn ($u) => [
                'id' => $u['offer']->id,
                'type' => $u['offer']->type,
                'label' => $u['label'],
                'price' => $u['price'],
                'detail' => $u['detail'],
            ]);

        // Vista previa de la regla de atrasos: recepción ve antes de confirmar
        // si tiene el tiempo completo o cuánto se le descuenta.
        $late = $booking->starts_at->lt(now()) && ! $booking->isLateRegistration() ? app(LateArrivalPolicy::class)->resolve($booking, now()) : null;
        $proofRequired = $proofs->required($booking);

        return view('reservations.checkin', [
            'booking' => $booking,
            'late' => $late,
            'products' => $products,
            'combos' => $combos,
            'upsells' => $applicable,
            'proofRequired' => $proofRequired,
            'proof' => $proofRequired ? $proofs->latest($booking) : null,
        ]);
    }

    public function store(Request $request, string $code, ConsumptionService $consumption, AvailabilityChecker $availability, RateRuleResolver $rateRules): RedirectResponse
    {
        return DB::transaction(function () use ($request, $code, $consumption, $availability, $rateRules) {
            // Antes esto bloqueaba TODAS los Playrooms (Room::orderBy('id')
            // ->lockForUpdate()->get() sin filtro) "por si" el check-in traía
            // un upgrade -- de paso dejaba a cualquier otra operación sobre
            // CUALQUIER pieza (crear una reserva nueva, extender otra, etc.)
            // esperando a que este check-in terminara, aunque fueran piezas
            // sin ninguna relación entre sí. Alcanza con bloquear la pieza
            // propia de esta reserva; los posibles destinos de upgrade ya
            // los bloquea BookingAllocationService::upgrade() por su cuenta,
            // acotado a la categoría destino real.
            $booking = Booking::with('room')->where('code', $code)->lockForUpdate()->firstOrFail();
            Room::whereKey($booking->room_id)->lockForUpdate()->get();

            return $this->checkInLocked($booking, $consumption, $availability, $rateRules, $request);
        }, 3);
    }

    private function checkInLocked(Booking $booking, ConsumptionService $consumption, AvailabilityChecker $availability, RateRuleResolver $rateRules, Request $request): RedirectResponse
    {
        if ($booking->checked_in_at) {
            return redirect()->route('reservations.show', $booking->code);
        }

        // Defensa además del filtro que ya hace show() — si llega un envío
        // directo a este endpoint (pestaña vieja, reenvío) para una reserva
        // que ya quedó cancelada/vencida, no hay que dejarla pasar igual.
        if (in_array($booking->booking_status, self::TERMINAL, true)) {
            return redirect()->route('reservations.show', $booking->code);
        }

        if ($due = $booking->roomBalanceDue()) {
            return $this->toPaymentFirst($booking, $due, $request->query('flujo') === 'ingreso' ? 'checkin' : 'pase');
        }

        // Cupón con verificación (ej. estudiante): sin foto del documento no
        // hay check-in con descuento — o se sube la foto o se quita el cupón.
        // Excepción puntual (sin internet, celular sin señal): un administrador puede
        // dejar pasar el check-in sin la foto; queda registrado en la auditoría.
        $skipProof = $request->boolean('skip_coupon_proof') && auth()->user()?->isAdministrador();
        if ($skipProof && app(CouponProofs::class)->missing($booking)) {
            AuditLog::record(auth()->id(), 'reserva.check_in_sin_documento', 'Booking', $booking->id, null, ['coupon' => $booking->coupon_code_snapshot]);
        } elseif (app(CouponProofs::class)->missing($booking)) {
            return back()->withInput()->withErrors([
                'booking' => 'Falta la foto del documento del cupón '.$booking->coupon_code_snapshot.'. Sácala con el celular (QR) o quita el cupón y cobra la diferencia.',
            ]);
        }

        // La reserva pudo haberse hecho con la pieza disponible, pero si
        // después quedó en aseo/mantención (por ejemplo el huésped anterior
        // salió tarde) no se puede habilitar hasta reactivarla.
        // Excepción: registro tardío de pasajeros que ya salieron (la pieza quedó
        // en aseo por ellos mismos).
        $lateRegistration = $booking->isLateRegistration();
        $roomInAseoAfterStay = $lateRegistration && $booking->room->operational_status === 'aseo';
        if ($booking->room->operational_status !== 'activa' && ! $roomInAseoAfterStay) {
            return back()->withInput()->withErrors([
                'booking' => 'El Playroom '.$booking->room->name.' está en estado "'.$booking->room->operational_status.'" — hay que reactivarlo antes de poder hacer el check-in.',
            ]);
        }

        // operational_status no refleja si hay alguien adentro ahora mismo
        // (eso se calcula solo, ver RoomBoardService) -- si el huésped
        // anterior se pasó de horario y todavía no hizo check-out, no se
        // puede meter a otro encima.
        if ($this->roomHasGuestInside($booking->room, $booking->id)) {
            return back()->withInput()->withErrors([
                'booking' => 'El Playroom '.$booking->room->name.' todavía tiene un huésped adentro (sin check-out) — hay que finalizar esa reserva antes de hacer este check-in.',
            ]);
        }

        $validated = $request->validate([
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:20'],
            'combo_quantities' => ['nullable', 'array'],
            'combo_quantities.*' => ['nullable', 'integer', 'min:0', 'max:20'],
            'accepted_upsells' => ['nullable', 'array'],
            'accepted_upsells.*' => ['integer', 'exists:upsell_offers,id'],
            'offered_upsells' => ['nullable', 'array'],
            'offered_upsells.*' => ['integer'],
            'guest_names' => ['nullable', 'string'],
            'guests_later' => ['nullable', 'boolean'],
            'real_arrival' => ['nullable', 'date_format:H:i'],
        ]);

        // El registro de acompañantes es obligatorio para mayores de 18 —
        // no bloquea crear/gestionar la reserva, pero sí habilitar la
        // Playroom: sin el registro completo no se puede hacer check-in.
        // "Personas" incluye al titular (ya identificado por su cuenta), así
        // que hacen falta guests_count - 1 acompañantes con nombre y apellido.
        $guestNames = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $validated['guest_names'] ?? ''))));
        $requiredGuests = max(0, $booking->guests_count - 1);
        // Llegadas separadas: recepción puede dejar a los acompañantes para cuando lleguen.
        if (! $request->boolean('guests_later') && count($guestNames) < $requiredGuests) {
            return back()->withInput()->withErrors([
                'guest_names' => 'Esta reserva es para '.$booking->guests_count.' personas — falta registrar nombre y apellido de '.($requiredGuests - count($guestNames)).' acompañante(s) más antes de poder hacer el check-in.',
            ]);
        }

        // Llegaron más personas que las contratadas (ej. reserva online para 2 y entran 3):
        // se sube el número de personas y se recalcula el precio, así queda el saldo por cobrar.
        $people = 1 + count($guestNames);
        if ($people > (int) $booking->guests_count) {
            $error = $this->syncGuestCount($booking, $people);
            if ($error) {
                return back()->withInput()->withErrors(['guest_names' => $error]);
            }
            $booking->refresh();
        }

        // Documento y nacionalidad del titular: obligatorios para habilitar el
        // Playroom. Solo se piden si faltan en su ficha (por ejemplo, reservas
        // del catálogo), y lo que se ingresa acá completa la ficha.
        $holder = $this->holderData($booking, $request);
        if (is_string($holder)) {
            return back()->withInput()->withErrors(['holder' => $holder]);
        }

        // Registro tardío: entró a la hora que se registró, no ahora.
        $arrival = $lateRegistration ? $booking->starts_at->copy() : now();

        // Un administrador puede indicar la hora real de ingreso cuando recepción
        // no alcanzó a marcar el check-in al momento. Si entró antes de la hora
        // anotada, el horario completo se corre a esa hora (misma duración).
        $realArrival = false;
        if (filled($request->input('real_arrival')) && auth()->user()?->isAdministrador()) {
            $tz = 'America/Santiago';
            $given = Carbon::createFromFormat('H:i', (string) $request->input('real_arrival'), $tz);
            $real = now($tz)->setTime((int) $given->format('H'), (int) $given->format('i'), 0)->setTimezone(config('app.timezone'));
            // El campo solo lleva hora: si esa hora de hoy aún no llega (por ejemplo
            // las 19:25 pasada la medianoche), fue la de ayer.
            if ($real->gt(now())) {
                $real = $real->subDay();
            }
            if ($real->gt(now()) || $real->lt(now()->subHours(24))) {
                return back()->withInput()->withErrors(['booking' => 'La hora real de ingreso todavía no pasa.']);
            }
            $arrival = $real;
            $realArrival = true;
            if ($arrival->lt($booking->starts_at)) {
                if (! $availability->isAvailable($booking->room, $arrival, $booking->ends_at, $booking->id)) {
                    return back()->withInput()->withErrors(['booking' => 'No se puede adelantar el ingreso a esa hora: hay otra reserva en la pieza.']);
                }
                $shift = (int) $arrival->diffInMinutes($booking->starts_at);
                $booking->booked_ends_at = $booking->booked_ends_at?->copy()->subMinutes($shift);
                $booking->ends_at = $booking->ends_at->copy()->subMinutes($shift);
                $booking->starts_at = $arrival->copy();
            }
        }
        if ($arrival->lt($booking->starts_at)
            && ! $availability->isAvailable($booking->room, $arrival, $booking->ends_at, $booking->id)) {
            return back()->withInput()->withErrors([
                'booking' => 'No se puede adelantar el check-in: hay otra reserva o un margen de aseo pendiente antes del horario reservado.',
            ]);
        }

        // Resolver el horario antes de registrar la entrada evita confirmar
        // una estancia cuya salida ya pasó y que no puede extenderse.
        // Regla de atrasos (Administración → Atrasos): dentro de la
        // tolerancia el contador parte de cero; pasada, se descuenta tiempo.
        $late = app(LateArrivalPolicy::class)->resolve($booking, $arrival);
        $delay = $late['delay'];
        $endsAt = $late['ends_at'];
        if ($delay > 0) {
            if ($endsAt->lte($arrival)) {
                return back()->withInput()->withErrors([
                    'booking' => 'El horario de esta reserva ya terminó y no se puede extender. Reprograma la reserva antes de hacer el check-in.',
                ]);
            }
        }

        $old = $booking->getOriginal() ? Arr::only($booking->getOriginal(), ['booking_status', 'checked_in_at', 'ends_at', 'starts_at']) : [];

        $booking->update([
            'checked_in_at' => $arrival,
            'ends_at' => $endsAt,
            'booking_status' => in_array($booking->booking_status, ['PENDIENTE_PAGO', 'RETENIDA', 'BORRADOR', 'CONFIRMADA'], true)
                ? 'CHECK_IN'
                : $booking->booking_status,
        ]);

        AuditLog::record(auth()->id(), 'reserva.check_in', 'Booking', $booking->id, $old, $booking->only(['booking_status', 'checked_in_at', 'ends_at', 'starts_at']) + ($realArrival ? ['hora_real_indicada' => true] : []));

        if ($holder) {
            $booking->customer->update($holder);
            AuditLog::record(auth()->id(), 'cliente.datos_check_in', 'Customer', $booking->customer_id, null, array_keys($holder));
        }

        // El check-in es la fuente de verdad del registro de acompañantes —
        // reemplaza lo que hubiera quedado (de la creación, si algo) por lo
        // recién confirmado con el huésped presente.
        $booking->guests()->delete();
        foreach ($guestNames as $line) {
            $guest = GuestLine::parse($line);
            BookingGuest::create(['booking_id' => $booking->id, 'name' => $guest['name'], 'id_document' => $guest['document']]);
        }

        // Lo vendido antes del check-in (packs, consumos online) se entrega ahora: recién aquí baja el inventario.
        $consumption->deductPending($booking, auth()->id());

        $this->applyUpsells($booking, $validated['accepted_upsells'] ?? [], $consumption, $availability, $rateRules);
        UpsellImpression::record($booking->id, $validated['offered_upsells'] ?? [], $validated['accepted_upsells'] ?? [], 'checkin', auth()->id());

        $status = match (true) {
            $delay <= 0 => 'Check-in registrado.',
            $late['lost'] > 0 => "Check-in registrado — {$delay} min de atraso, se descuentan {$late['lost']} min. Sale a las ".$endsAt->copy()->timezone('America/Santiago')->format('H:i').'.',
            default => "Check-in registrado — {$delay} min de atraso, tiempo completo.",
        };
        if ($request->input('flujo') === 'ingreso') {
            // Ingreso presencial: el cierre del flujo crear -> cobrar -> entrar.
            $status = '✓ Ingreso registrado con éxito · '.$booking->customer->name;
        }

        try {
            foreach ($validated['combo_quantities'] ?? [] as $comboId => $qty) {
                if ((int) $qty > 0) {
                    $consumption->addCombo($booking, Combo::findOrFail($comboId), (int) $qty, auth()->id(), (array) request()->input("combo_choices.$comboId", []));
                }
            }
            foreach ($validated['quantities'] ?? [] as $productId => $qty) {
                if ((int) $qty > 0) {
                    $consumption->addProduct($booking, Product::findOrFail($productId), (int) $qty, auth()->id());
                }
            }
        } catch (InsufficientStockException $e) {
            $roomName = $booking->fresh()->room->name;

            return redirect()->route('rooms.board')
                ->with('status', $status.' — '.$roomName.'. '.$e->getMessage().' Ese consumo no se pudo agregar — cárgalo manualmente.');
        }

        $roomName = $booking->fresh()->room->name;

        // Pasajeros que ya salieron (la pieza quedó en aseo por ellos): con todo
        // pagado la estadía se cierra aquí mismo; si queda saldo, se cobra y se
        // finaliza desde la reserva.
        if ($roomInAseoAfterStay) {
            $booking = $booking->fresh();
            if ($booking->balanceDue() > 0) {
                return redirect()->route('reservations.show', $booking->code)
                    ->with('status', $status.' — '.$roomName.'. Ya salieron: cobra el saldo y finaliza la reserva. El Playroom sigue en aseo.');
            }
            $old = $booking->only(['booking_status', 'checked_out_at', 'ends_at']);
            $booking->update([
                'booking_status' => 'FINALIZADA',
                'consumption_offered_at' => now(),
                'consumption_offered_by' => auth()->id(),
                'checked_out_at' => now(),
                'ends_at' => $booking->ends_at->min(now()),
            ]);
            AuditLog::record(auth()->id(), 'reserva.finalizar', 'Booking', $booking->id, $old, $booking->fresh()->only(['booking_status', 'checked_out_at', 'ends_at']));

            return redirect()->route('rooms.board')
                ->with('status', '✓ Registrado · '.$booking->customer->name.' — '.$roomName.'. Ya salieron: la estadía queda finalizada y el Playroom sigue en aseo.');
        }

        return redirect()->route('rooms.board')->with('status', $status.' — '.$roomName.'.');
    }

    /**
     * Lo que falta del titular, validado: [] si su ficha ya está completa,
     * los campos a guardar, o el mensaje de error para recepción.
     *
     * @return array<string, string>|string
     */
    private function holderData(Booking $booking, Request $request): array|string
    {
        $customer = $booking->customer;
        $data = [];

        if (! $customer->documentNumber()) {
            $type = (string) $request->input('holder_document_type');
            $number = trim((string) $request->input('holder_document_number'));
            if (! in_array($type, ['rut', 'pasaporte'], true) || $number === '') {
                return 'Falta el documento del titular (RUT o pasaporte) para hacer el check-in.';
            }
            if ($type === 'rut' && ! Rut::isValid($number)) {
                return 'El RUT del titular no es válido — revisa el dígito verificador.';
            }
            $data += $type === 'rut'
                ? ['document_type' => 'rut', 'rut' => Rut::normalize($number)]
                : ['document_type' => 'pasaporte', 'passport_number' => mb_substr($number, 0, 30)];
        }

        if (! $customer->nationality) {
            $nationality = trim((string) $request->input('holder_nationality'));
            if ($nationality === '') {
                return 'Falta la nacionalidad del titular para hacer el check-in.';
            }
            $data['nationality'] = mb_substr($nationality, 0, 60);
        }

        return $data;
    }

    /**
     * @param  array<int>  $upsellIds
     */
    private function applyUpsells(Booking $booking, array $upsellIds, ConsumptionService $consumption, AvailabilityChecker $availability, RateRuleResolver $rateRules): void
    {
        if (! $upsellIds) {
            return;
        }

        $offers = UpsellOffer::active()->with('combo')->whereIn('id', $upsellIds)
            ->orderByRaw("type = 'time_extension' desc")
            ->get();

        foreach ($offers as $u) {
            if ($u->type === 'time_extension' && $u->extra_minutes) {
                $newEndsAt = $booking->ends_at->copy()->addMinutes($u->extra_minutes);
                // Si la extensión pasa la hora de cierre o choca con la
                // siguiente reserva de la misma pieza, se omite (y no se
                // cobra) en vez de dejar el check-in a medio hacer con un
                // error de la restricción EXCLUDE de Postgres.
                if ($rateRules->resolve($booking->starts_at, $newEndsAt)
                    && $availability->isAvailable($booking->room, $booking->starts_at, $newEndsAt, $booking->id)) {
                    $booking->update(['ends_at' => $newEndsAt]);
                    $consumption->addCustom($booking, $u->name, (int) $u->price, auth()->id(), $u->id);
                }
            } elseif ($u->type === 'category_upgrade' && $u->to_room_category_id) {
                app(BookingAllocationService::class)->upgrade($booking, $u, auth()->id());
            } elseif ($u->type === 'combo' && $u->combo) {
                try {
                    $consumption->addCombo($booking, $u->combo, 1, auth()->id(), (array) request()->input("upsell_combo_choices.{$u->combo->id}", []), $u->id);
                } catch (InsufficientStockException $e) {
                    // sin stock — se omite
                }
            }
        }
    }

    /** Registra a un acompañante que llegó después del check-in (llegadas separadas). */
    public function addGuest(Request $request, string $code): RedirectResponse
    {
        $booking = Booking::where('code', $code)->firstOrFail();
        if (! $booking->checked_in_at || $booking->checked_out_at || in_array($booking->booking_status, self::TERMINAL, true)) {
            return back()->withErrors(['guest' => 'Solo se pueden agregar acompañantes mientras la reserva está en curso.']);
        }
        $v = $request->validate(['name' => ['required_without:first_name', 'nullable', 'string', 'max:120'], 'first_name' => ['nullable', 'string', 'max:60'], 'last_name' => ['nullable', 'string', 'max:60'], 'id_document' => ['nullable', 'string', 'max:20']]);
        $fullName = trim(($v['first_name'] ?? '').' '.($v['last_name'] ?? '')) ?: trim($v['name'] ?? '');
        // Si con este acompañante hay más personas que las contratadas, se cobra la persona adicional.
        $people = 1 + $booking->guests()->count() + 1;
        if ($people > (int) $booking->guests_count) {
            $error = $this->syncGuestCount($booking, $people);
            if ($error) {
                return back()->withErrors(['guest' => $error]);
            }
        }
        $guest = BookingGuest::create(['booking_id' => $booking->id, 'name' => $fullName, 'id_document' => filled($v['id_document'] ?? null) ? mb_strtoupper(trim($v['id_document'])) : null]);
        AuditLog::record(auth()->id(), 'reserva.acompanante_agregado', 'Booking', $booking->id, null, ['guest_id' => $guest->id]);

        return back()->with('status', 'Acompañante registrado.');
    }

    /** Sube las personas de la reserva (mismo horario y Playroom) y recalcula el precio; devuelve un error o null. */
    private function syncGuestCount(Booking $booking, int $people): ?string
    {
        try {
            app(\App\Services\Booking\BookingService::class)->reschedule($booking, [
                'room' => $booking->room,
                'starts_at' => $booking->starts_at,
                'duration_minutes' => (int) $booking->duration_minutes,
                'guests_count' => $people,
                'updated_by' => auth()->id(),
            ]);
        } catch (\App\Exceptions\RoomNotAvailableException|\App\Exceptions\PricingException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * $excludeBookingId es la reserva que está por hacer check-in ahora
     * mismo -- nunca cuenta contra sí misma. isAvailable() solo pelea por
     * el HORARIO agendado; esto pelea por quién está adentro DE VERDAD en
     * este instante, que puede no coincidir si el huésped anterior se pasó
     * de hora.
     */
    private function roomHasGuestInside(Room $room, ?int $excludeBookingId = null): bool
    {
        return $room->bookings()
            ->when($excludeBookingId, fn ($q) => $q->where('id', '!=', $excludeBookingId))
            ->whereNotIn('booking_status', self::TERMINAL)
            ->whereNotNull('checked_in_at')
            ->whereNull('checked_out_at')
            ->exists();
    }
}
