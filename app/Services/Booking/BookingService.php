<?php

namespace App\Services\Booking;

use App\Exceptions\PricingException;
use App\Exceptions\RoomNotAvailableException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingGuest;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Customer;
use App\Models\OperationalSetting;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Models\UpsellOffer;
use App\Services\Integrations\GhlBookingSync;
use App\Services\Pricing\CouponValidator;
use App\Services\Pricing\PriceCalculator;
use App\Services\Pricing\PromotionResolver;
use App\Services\Pricing\RateRuleResolver;
use App\Services\Pricing\ShortStayPricer;
use App\Support\CouponCode;
use App\Support\GuestLine;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingService
{
    /** Cuántas horas hacia atrás puede recepción registrar una estadía que ya empezó. */
    public const LATE_REGISTRATION_HOURS = 12;

    public function __construct(
        private PriceCalculator $priceCalculator,
        private CouponValidator $couponValidator,
        private PromotionResolver $promotionResolver,
        private AvailabilityChecker $availabilityChecker,
        private BookingCodeGenerator $codeGenerator,
        private PaymentService $paymentService,
        private RateRuleResolver $rateRuleResolver,
        private ShortStayPricer $shortStayPricer,
    ) {}

    /**
     * @param  array{
     *     room: Room, customer: Customer, starts_at: Carbon, duration_minutes: int,
     *     guests_count: int, coupon_code: ?string, deposit_amount: int, created_by: ?int,
     *     verified_by: ?int, notes: ?string, short_stay?: bool,
     * }  $data
     */
    public function create(array $data): Booking
    {
        $booking = DB::transaction(function () use ($data) {
            // La habitación es el mutex compartido por crear, mover y extender.
            $data['room'] = Room::whereKey($data['room']->id)->lockForUpdate()->firstOrFail();

            return $this->createLocked($data);
        }, 3);
        GhlBookingSync::syncLater($booking);

        return $booking;
    }

    private function createLocked(array $data): Booking
    {
        /** @var Room $room */
        $room = $data['room'];
        /** @var Customer $customer */
        $customer = $data['customer'];
        /** @var Carbon $startsAt */
        $startsAt = $data['starts_at'];
        $durationMinutes = $data['duration_minutes'];
        // El upsell "más tiempo" alarga la ocupación real (ends_at) sin tocar
        // la duración tarifada: la habitación queda bloqueada ese rato extra y
        // el cobro va como consumo con precio fijo (no reprecia la tarifa).
        $extraMinutes = (int) ($data['extra_minutes'] ?? 0);
        $baseEndsAt = $startsAt->copy()->addMinutes($durationMinutes);
        $endsAt = $startsAt->copy()->addMinutes($durationMinutes + $extraMinutes);

        // Tolerancia de 5 min por el tiempo que toma llenar el formulario. Recepción
        // además puede registrar tarde a un pasajero que ya entró (hasta 12 horas atrás).
        if (! empty($data['created_by'])) {
            if ($startsAt->lt(now()->subHours(self::LATE_REGISTRATION_HOURS))) {
                throw new RoomNotAvailableException('Solo se puede registrar una estadía que empezó hace menos de '.self::LATE_REGISTRATION_HOURS.' horas.');
            }
        } elseif ($startsAt->lt(now()->subMinutes(5))) {
            throw new RoomNotAvailableException('No se puede crear una reserva con fecha y hora en el pasado.');
        }

        // Registro tardío de una estadía que ya terminó: la pieza quedó en aseo
        // porque esos mismos pasajeros acaban de salir, y así se queda.
        $pastStayInAseo = ! empty($data['room_in_aseo_after_stay']) && ! empty($data['created_by'])
            && $room->operational_status === 'aseo' && $startsAt->lt(now());
        if (! $room->isBookableAt($startsAt) && ! $pastStayInAseo) {
            throw new RoomNotAvailableException("El Playroom {$room->name} no está operativa ahora mismo.");
        }

        $this->assertRoomEnabled($room);
        $this->assertCapacity($room, (int) $data['guests_count']);

        // Estadía corta por cierre (recepción o catálogo, según las reglas de Administración): sale a la hora de
        // cierre con precio rebajado. Si con la hora elegida ya no hace
        // falta (cabe completa), sigue como reserva normal.
        $short = ! empty($data['short_stay']) ? $this->shortStayPricer->quote($room, $startsAt, $durationMinutes, ($data['created_by'] ?? null) ? 'recepcion' : 'catalogo') : null;
        if ($short) {
            if ($extraMinutes > 0) {
                throw new RoomNotAvailableException('A una estadía corta por cierre no se le puede sumar tiempo extra.');
            }
            $baseEndsAt = $short['closes_at']->copy();
            $endsAt = $short['closes_at']->copy();
        }

        // El precio se calcula contra baseEndsAt (la tarifa no conoce el
        // upsell), así que valida el horario operativo por su cuenta -- si
        // no, un "más tiempo" que cruza el cierre pasaba porque solo se
        // chequeaba la duración base, no la ocupación real con el extra ya
        // sumado.
        if ($extraMinutes > 0 && ! $this->rateRuleResolver->resolve($startsAt, $endsAt)) {
            throw new RoomNotAvailableException('Ese horario con el tiempo extra incluido pasa la hora de cierre.');
        }

        // Una retención vencida no debe bloquear la habitación mientras no corra el barrido periódico.
        Booking::releaseExpired();

        if (! $this->availabilityChecker->isAvailable($room, $startsAt, $endsAt)) {
            throw new RoomNotAvailableException("El Playroom {$room->name} ya no está disponible en ese horario.");
        }

        $pricing = $short
            ? $this->priceCalculator->priceWith($short['rate_rule'], $room, $durationMinutes, $data['guests_count'])
            : $this->priceCalculator->calculate($room, $startsAt, $baseEndsAt, $durationMinutes, $data['guests_count']);
        $priceOriginal = $pricing['price_original'] + $pricing['extra_guests_fee'];

        $coupon = null;
        $discountAmount = 0;
        $discountLabel = null;

        // Regla: la oferta programada gana. Un código promocional NO acumula
        // sobre una habitación en oferta — se ignora si hay oferta vigente.
        // La estadía corta ya es un precio especial: no acumula ofertas ni cupones.
        $offer = $short ? null : $this->promotionResolver->bestFor($room, $startsAt, $durationMinutes, $customer, $priceOriginal, (int) $data['guests_count'], (int) $pricing['rate_rule']->extra_person_price);

        if ($short) {
            $discountAmount = max(0, $short['full_price'] - $short['price']);
            $discountLabel = ShortStayPricer::LABEL;
        } elseif ($offer) {
            $coupon = $offer['coupon'];
            $discountAmount = $offer['discount'];
            $pricing['extra_guests_fee'] = max(0, $pricing['extra_guests_fee'] - $offer['waived']);
            $priceOriginal = $offer['price_original'];
        } elseif (! empty($data['coupon_code'])) {
            $coupon = CouponCode::find(Coupon::where('auto_apply', false)->lockForUpdate(), $data['coupon_code']);
            if (! $coupon) {
                throw new PricingException('El código de cupón no existe.');
            }
            $discountAmount = $this->couponValidator->validate($coupon, $room, $startsAt, $durationMinutes, $customer, $priceOriginal);
        }
        $discountLabel ??= $coupon?->label();

        $priceFinal = max(0, $priceOriginal - $discountAmount);

        // El código sale de un COUNT + insert, no es atómico: dos reservas
        // creadas al mismo tiempo pueden leer el mismo contador y chocar
        // contra el UNIQUE de bookings.code. Reintenta con un código nuevo
        // en vez de dejar caer la reserva con un 500.
        $attemptsLeft = 5;
        while (true) {
            try {
                $booking = DB::transaction(function () use ($room, $customer, $startsAt, $endsAt, $durationMinutes, $data, $pricing, $coupon, $discountAmount, $discountLabel, $short, $priceOriginal, $priceFinal) {
                    $booking = Booking::create([
                        'code' => $this->codeGenerator->generate($startsAt),
                        'pass_token' => Str::random(40),
                        'customer_id' => $customer->id,
                        'room_id' => $room->id,
                        'created_by' => $data['created_by'] ?? null,
                        // Cómo nació: ingreso presencial, reserva del equipo o catálogo en línea.
                        'origin' => ! empty($data['walk_in']) ? 'presencial' : (($data['created_by'] ?? null) ? 'recepcion' : 'catalogo'),
                        // Solo se manda si recepción lo preguntó (la columna es opcional).
                        ...(filled($data['heard_from'] ?? null) ? ['heard_from' => $data['heard_from']] : []),
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'duration_minutes' => $durationMinutes,
                        'short_stay' => (bool) $short,
                        'guests_count' => $data['guests_count'],
                        // Ingreso presencial: el cliente ya está en recepción, no es una
                        // reserva a la espera de que alguien le cobre ni la persigue
                        // "Pendientes de gestionar" -- nace confirmada; el saldo se
                        // sigue viendo como NO_PAGADA hasta que se cobre.
                        'booking_status' => ! empty($data['walk_in']) ? 'CONFIRMADA' : 'PENDIENTE_PAGO',
                        'payment_status' => 'NO_PAGADA',
                        'rate_rule_id' => $pricing['rate_rule']->id,
                        'rate_rule_name_snapshot' => $pricing['rate_rule']->name,
                        'price_original' => $priceOriginal,
                        'extra_guests_fee' => $pricing['extra_guests_fee'],
                        'coupon_id' => $coupon?->id,
                        'coupon_code_snapshot' => $discountLabel,
                        'discount_amount' => $discountAmount,
                        'price_final' => $priceFinal,
                        'deposit_amount' => $data['deposit_amount'] ?? 0,
                        'notes' => $data['notes'] ?? null,
                        // Reservas del catálogo: retenidas unos minutos hasta que se registre el pago.
                        'expires_at' => ! empty($data['hold_minutes']) && empty($data['walk_in']) ? now()->addMinutes((int) $data['hold_minutes']) : null,
                    ]);

                    foreach ($data['guest_names'] ?? [] as $guestLine) {
                        $guest = GuestLine::parse((string) $guestLine);
                        if ($guest['name'] !== '') {
                            BookingGuest::create(['booking_id' => $booking->id, 'name' => $guest['name'], 'id_document' => $guest['document']]);
                        }
                    }

                    if ($coupon) {
                        CouponRedemption::create([
                            'coupon_id' => $coupon->id,
                            'booking_id' => $booking->id,
                            'customer_id' => $customer->id,
                            'discount_amount' => $discountAmount,
                            'verified_by' => $coupon->requires_verification ? ($data['verified_by'] ?? null) : null,
                            'redeemed_at' => now(),
                        ]);
                    }

                    AuditLog::record($data['created_by'] ?? null, 'reserva.crear', 'Booking', $booking->id, null, $booking->toArray());

                    return $booking;
                });

                return $booking;
            } catch (QueryException $e) {
                // SQLSTATE 23P01 = exclusion_violation (choque con bookings_no_overlap)
                if ($e->getCode() === '23P01' || str_contains($e->getMessage(), 'bookings_no_overlap')) {
                    throw new RoomNotAvailableException("El Playroom {$room->name} acaba de ser reservado por otra persona en ese horario.");
                }
                // SQLSTATE 23505 = unique_violation -- dos reservas leyeron el
                // mismo contador de código en el mismo instante.
                if (($e->getCode() === '23505' || str_contains($e->getMessage(), 'bookings_code_unique')) && $attemptsLeft > 0) {
                    $attemptsLeft--;

                    continue;
                }
                throw $e;
            }
        }
    }

    /**
     * Reprograma una reserva ya creada: cambia habitación/fecha/hora/duración/personas
     * y recalcula el precio con el motor de tarifas vigente para el nuevo horario.
     * El descuento de cupón (si tenía) se conserva como monto fijo, no se revalida.
     * Sigue funcionando después del check-in real — por ejemplo cuando el
     * huésped llega antes de lo reservado y hay que correr la hora de inicio
     * para que coincida con la llegada real.
     *
     * @param  array{room: Room, starts_at: Carbon, duration_minutes: int, guests_count: int, updated_by: ?int}  $data
     */
    public function reschedule(Booking $booking, array $data): Booking
    {
        return DB::transaction(function () use ($booking, $data) {
            Room::whereIn('id', [$booking->room_id, $data['room']->id])->orderBy('id')->lockForUpdate()->get();
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $data['room'] = Room::findOrFail($data['room']->id);

            return $this->rescheduleLocked($booking, $data);
        }, 3);
    }

    /**
     * Pieza "para cotizar": si la reserva llegó a esta categoría por un upgrade cobrado como consumo
     * o por un "Cambiar de pieza" (que conserva el precio y cobra la diferencia aparte), se cotiza con
     * la categoría de origen (lo contratado). La pieza real no se toca; es una copia en memoria,
     * nunca se guarda.
     */
    private function upgradePricingRoom(Booking $booking, Room $room): Room
    {
        $categoryId = $this->categoryBeforeRoomChanges($booking, (int) $room->room_category_id);

        $offerIds = $booking->addons()->whereNotNull('upsell_offer_id')->pluck('upsell_offer_id');
        if ($offerIds->isNotEmpty()) {
            $offer = UpsellOffer::whereIn('id', $offerIds)->where('type', 'category_upgrade')
                ->where('to_room_category_id', $categoryId)
                ->whereNotNull('from_room_category_id')->orderByDesc('id')->first();
            $categoryId = (int) ($offer?->from_room_category_id ?? $categoryId);
        }

        $from = $categoryId !== (int) $room->room_category_id ? RoomCategory::find($categoryId) : null;
        if (! $from) {
            return $room;
        }
        $priced = clone $room;
        $priced->room_category_id = $from->id;
        $priced->setRelation('category', $from);

        return $priced;
    }

    /** Deshace los "Cambiar de pieza" desde el más nuevo: de qué categoría venía la que se quiere cotizar. */
    private function categoryBeforeRoomChanges(Booking $booking, int $categoryId): int
    {
        $changes = AuditLog::where('action', 'reserva.cambiar_pieza')->where('entity_type', 'Booking')
            ->where('entity_id', (string) $booking->id)->orderByDesc('id')->get();
        if ($changes->isEmpty()) {
            return $categoryId;
        }
        $names = $changes->flatMap(fn (AuditLog $c) => [$c->old_value['room'] ?? null, $c->new_value['room'] ?? null])->filter()->unique();
        $categories = Room::whereIn('name', $names)->pluck('room_category_id', 'name');

        foreach ($changes as $change) {
            $from = $categories[$change->old_value['room'] ?? ''] ?? null;
            $to = $categories[$change->new_value['room'] ?? ''] ?? null;
            if ($from && (int) $to === $categoryId) {
                $categoryId = (int) $from;
            }
        }

        return $categoryId;
    }

    private function rescheduleLocked(Booking $booking, array $data): Booking
    {
        if (in_array($booking->booking_status, ['CANCELADA', 'EXPIRADA', 'NO_SHOW', 'FINALIZADA'], true)) {
            throw new RoomNotAvailableException('Esta reserva ya está cerrada — no se puede modificar.');
        }

        /** @var Room $room */
        $room = $data['room'];
        /** @var Carbon $startsAt */
        $startsAt = $data['starts_at'];
        $durationMinutes = $data['duration_minutes'];

        // Guardar sin cambios reales (mismo room_id, horario, duración y
        // personas) no tiene que recalcular el precio. PriceCalculator
        // cotiza siempre según la CATEGORÍA de la pieza actual -- para una
        // reserva que tuvo un upgrade de categoría, eso ya no coincide con
        // lo cobrado originalmente (el upgrade se cobró aparte, como
        // consumo, sin tocar price_original). Recalcular acá de nuevo
        // terminaba subiéndole el precio a la tarifa completa de la
        // categoría nueva, solo por abrir "Modificar" y guardar sin tocar
        // nada.
        if ((int) $room->id === (int) $booking->room_id
            && $startsAt->eq($booking->starts_at)
            && (int) $durationMinutes === (int) $booking->duration_minutes
            && (int) $data['guests_count'] === (int) $booking->guests_count) {
            return $booking;
        }

        // "Hora adicional" (BookingAddonController::extraHour) y el corrimiento
        // por atraso al check-in alargan ends_at por encima de starts_at +
        // duration_minutes, sin tocar duration_minutes (que sigue siendo la
        // duración TARIFADA). Si acá se recalculaba ends_at solo con la
        // duración tarifada, ese tiempo ya pagado desaparecía del horario
        // mientras el cargo se quedaba en la cuenta.
        $currentExtraMinutes = max(0, (int) $booking->starts_at->copy()->addMinutes($booking->duration_minutes)->diffInMinutes($booking->ends_at, false));
        $endsAt = $startsAt->copy()->addMinutes($durationMinutes + $currentExtraMinutes);

        // Una estadía corta por cierre sigue siéndolo al moverla (sale a la
        // hora de cierre del nuevo horario); si el nuevo horario ya cabe
        // completo, pasa a ser una reserva normal con su precio completo.
        $short = $booking->short_stay ? $this->shortStayPricer->quote($this->upgradePricingRoom($booking, $room), $startsAt, $durationMinutes) : null;
        if ($short) {
            $endsAt = $short['closes_at']->copy();
        }

        // Si ya hay check-in real, se permite correr el inicio hacia el pasado
        // reciente para que coincida con la llegada real del huésped — no es
        // un error de tipeo, es una corrección deliberada.
        // Si el horario no cambia (solo se cambia la pieza o las personas), una
        // reserva cuya hora ya pasó sin check-in igual se puede modificar:
        // el huésped puede estar llegando tarde y hay que moverlo de pieza.
        if (! $booking->checked_in_at && ! $startsAt->eq($booking->starts_at) && $startsAt->lt(now()->subMinutes(5))) {
            throw new RoomNotAvailableException('No se puede reprogramar una reserva a una fecha y hora en el pasado.');
        }

        if (! $room->isBookableAt($startsAt)) {
            throw new RoomNotAvailableException("El Playroom {$room->name} no está operativa ahora mismo.");
        }

        $this->assertRoomEnabled($room);
        $this->assertCapacity($room, (int) $data['guests_count']);

        $occupancyStartsAt = $booking->checked_in_at && $booking->checked_in_at->lt($startsAt)
            ? $booking->checked_in_at : $startsAt;
        if (! $this->availabilityChecker->isAvailable($room, $occupancyStartsAt, $endsAt, $booking->id)) {
            throw new RoomNotAvailableException("El Playroom {$room->name} no está disponible en ese horario.");
        }

        if ($booking->checked_in_at && $this->availabilityChecker->hasGuestInside($room, $booking->id)) {
            throw new RoomNotAvailableException('El Playroom destino todavía tiene un huésped sin check-out.');
        }

        // Al cambiar solo personas conservamos la base contratada, incluso
        // después de un upgrade cobrado como consumo. Solo varía el recargo
        // por personas; las promociones se evalúan abajo con ese nuevo total.
        // Tras un "Sube a ..." cobrado como consumo, la base sigue siendo la tarifa de la categoría
        // de ORIGEN mientras la reserva esté en la categoría de destino: si no, al moverla de pieza
        // o de horario con "Modificar" se cobraba dos veces la subida (caso HH-20261125-00006).
        $pricingRoom = $this->upgradePricingRoom($booking, $room);
        $onlyGuestsChanged = (int) $room->id === (int) $booking->room_id
            && $startsAt->eq($booking->starts_at)
            && (int) $durationMinutes === (int) $booking->duration_minutes;
        if ($short) {
            $pricing = $this->priceCalculator->priceWith($short['rate_rule'], $pricingRoom, $durationMinutes, $data['guests_count']);
        } elseif ($onlyGuestsChanged && $booking->rateRule && ! $booking->short_stay) {
            $pricing = [
                'rate_rule' => $booking->rateRule,
                'price_original' => $booking->price_original - $booking->extra_guests_fee,
                'extra_guests_fee' => max(0, $data['guests_count'] - $room->category->base_capacity) * $booking->rateRule->extra_person_price,
            ];
        } else {
            $pricing = $this->priceCalculator->calculate($pricingRoom, $startsAt, $endsAt, $durationMinutes, $data['guests_count']);
        }
        $priceOriginal = $pricing['price_original'] + $pricing['extra_guests_fee'];

        // El descuento de un cupón CON código se conserva fijo (ya se validó al
        // crear). El de una OFERTA automática se recalcula para el nuevo
        // contexto — puede aparecer, cambiar o dejar de aplicar.
        $existingCoupon = $booking->coupon_id ? Coupon::find($booking->coupon_id) : null;
        $couponId = $booking->coupon_id;
        $couponSnapshot = $booking->coupon_code_snapshot;
        $discountAmount = $booking->discount_amount;
        $reResolveOffer = ($existingCoupon === null || $existingCoupon->auto_apply);

        if ($short) {
            $couponId = null;
            $couponSnapshot = ShortStayPricer::LABEL;
            $discountAmount = max(0, $short['full_price'] - $short['price']);
        } elseif ($reResolveOffer) {
            $offer = $this->promotionResolver->bestFor($pricingRoom, $startsAt, $durationMinutes, $booking->customer, $priceOriginal, (int) $data['guests_count'], (int) $pricing['rate_rule']->extra_person_price, $booking->id);
            if ($offer) {
                $couponId = $offer['coupon']->id;
                $couponSnapshot = $offer['coupon']->label();
                $discountAmount = $offer['discount'];
                $pricing['extra_guests_fee'] = max(0, $pricing['extra_guests_fee'] - $offer['waived']);
                $priceOriginal = $offer['price_original'];
            } else {
                $couponId = null;
                $couponSnapshot = null;
                $discountAmount = 0;
            }
        }

        $priceFinal = max(0, $priceOriginal - $discountAmount);

        try {
            return DB::transaction(function () use ($booking, $room, $startsAt, $endsAt, $durationMinutes, $data, $pricing, $priceOriginal, $priceFinal, $couponId, $couponSnapshot, $discountAmount, $reResolveOffer, $short) {
                $old = $booking->toArray();

                $booking->update([
                    'room_id' => $room->id,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'duration_minutes' => $durationMinutes,
                    'short_stay' => (bool) $short,
                    'guests_count' => $data['guests_count'],
                    'rate_rule_id' => $pricing['rate_rule']->id,
                    'rate_rule_name_snapshot' => $pricing['rate_rule']->name,
                    'price_original' => $priceOriginal,
                    'extra_guests_fee' => $pricing['extra_guests_fee'],
                    'coupon_id' => $couponId,
                    'coupon_code_snapshot' => $couponSnapshot,
                    'discount_amount' => $discountAmount,
                    'price_final' => $priceFinal,
                ]);

                // Solo re-sincroniza la redención cuando la oferta automática
                // se recalculó. Un cupón con código conserva su redención
                // original (incluido el verified_by).
                if ($reResolveOffer) {
                    CouponRedemption::where('booking_id', $booking->id)->delete();
                    if ($couponId) {
                        CouponRedemption::create([
                            'coupon_id' => $couponId,
                            'booking_id' => $booking->id,
                            'customer_id' => $booking->customer_id,
                            'discount_amount' => $discountAmount,
                            'redeemed_at' => now(),
                        ]);
                    }
                }

                // Reprogramar puede subir o bajar price_final — el estado de
                // pago (PAGADA/PARCIALMENTE_PAGADA/NO_PAGADA) se recalcula
                // siempre contra el monto ya cobrado, para que no quede
                // mostrando "PAGADA" con saldo pendiente real.
                $this->paymentService->recalculateStatus($booking->fresh());

                AuditLog::record($data['updated_by'] ?? null, 'reserva.modificar', 'Booking', $booking->id, $old, $booking->fresh()->toArray());

                return $booking->fresh();
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01' || str_contains($e->getMessage(), 'bookings_no_overlap')) {
                throw new RoomNotAvailableException("El Playroom {$room->name} acaba de ser reservado por otra persona en ese horario.");
            }
            throw $e;
        }
    }

    /**
     * Reabre una reserva vencida sin pago: vuelve a quedar pendiente con una
     * retención nueva, en el mismo Playroom. Si se pide otra hora, se reprograma
     * (y se recalcula el precio) igual que al modificar una reserva. Falla si el
     * horario ya pasó o si alguien más tomó el Playroom mientras tanto.
     */
    public function reactivate(Booking $booking, Carbon $startsAt, int $holdMinutes, ?int $userId = null): Booking
    {
        try {
            return DB::transaction(function () use ($booking, $startsAt, $holdMinutes, $userId) {
                Room::whereKey($booking->room_id)->lockForUpdate()->get();
                $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
                $room = Room::with('category')->findOrFail($booking->room_id);

                // Una CANCELADA solo vuelve si conserva dinero pagado: es el cliente que
                // canceló y prefiere otra fecha en vez de la devolución. Sin pago no hay
                // nada que mover: se le crea una reserva nueva.
                $cancelledPaid = $booking->booking_status === 'CANCELADA' && $booking->paidAmount() > 0;
                if ($booking->booking_status !== 'EXPIRADA' && ! $cancelledPaid) {
                    throw new RoomNotAvailableException($booking->booking_status === 'CANCELADA'
                        ? 'Esta reserva cancelada no tiene pagos vigentes: crea una reserva nueva.'
                        : 'Solo se pueden reactivar reservas vencidas o canceladas con pago.');
                }
                if ($booking->checked_in_at) {
                    throw new RoomNotAvailableException('Esta reserva ya tuvo check-in: no se puede reactivar.');
                }
                if ($cancelledPaid && ($credit = $booking->activeStoreCredit())) {
                    throw new RoomNotAvailableException('Su pago está en el código de saldo a favor '.$credit->code.': úsalo en una reserva nueva o anúlalo primero.');
                }
                if ($startsAt->lt(now()->subMinutes(5))) {
                    throw new RoomNotAvailableException('Ese horario ya pasó: elige una hora que todavía no haya empezado.');
                }
                if (! $room->isBookableAt($startsAt)) {
                    throw new RoomNotAvailableException("El Playroom {$room->name} no está operativa ahora mismo.");
                }
                $this->assertRoomEnabled($room);

                $length = (int) $booking->starts_at->diffInMinutes($booking->ends_at);
                $endsAt = $startsAt->copy()->addMinutes($length);
                if (! $this->availabilityChecker->isAvailable($room, $startsAt, $endsAt, $booking->id)) {
                    throw new RoomNotAvailableException("El Playroom {$room->name} ya no está disponible en ese horario. Prueba con otra hora.");
                }

                $old = $booking->toArray();
                $changed = ! $startsAt->eq($booking->starts_at);
                $oldStartsAt = $booking->starts_at->copy();
                $oldEndsAt = $booking->ends_at->copy();
                $label = $cancelledPaid ? 'Cancelada reprogramada por recepción (conserva su pago)' : 'Reactivada por recepción';
                // Al cambiar de hora, la reserva vuelve a la vida ya en el horario nuevo:
                // si se reabriera primero en el horario viejo, chocaría (bookings_no_overlap)
                // con quien haya tomado ese Playroom después de la cancelación o el vencimiento.
                $booking->update([
                    'booking_status' => 'PENDIENTE_PAGO',
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'expires_at' => now()->addMinutes($holdMinutes),
                    'payment_reminder_sent_at' => null,
                    'notes' => trim(($booking->notes ? $booking->notes."\n" : '').$label.($changed ? ' con nueva hora.' : '.')),
                ]);
                if ($changed) {
                    // rescheduleLocked recalcula el precio comparando con la hora anterior.
                    $moving = $booking->fresh();
                    $moving->starts_at = $oldStartsAt;
                    $moving->ends_at = $oldEndsAt;
                    $moving->syncOriginal();
                    $booking = $this->rescheduleLocked($moving, [
                        'room' => $room,
                        'starts_at' => $startsAt,
                        'duration_minutes' => (int) $booking->duration_minutes,
                        'guests_count' => (int) $booking->guests_count,
                        'updated_by' => $userId,
                    ]);
                }
                $this->paymentService->recalculateStatus($booking->fresh());

                AuditLog::record($userId, 'reserva.reactivar', 'Booking', $booking->id, $old, $booking->fresh()->toArray());

                return $booking->fresh();
            }, 3);
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01' || str_contains($e->getMessage(), 'bookings_no_overlap')) {
                throw new RoomNotAvailableException('El Playroom acaba de ser reservado por otra persona en ese horario.');
            }
            throw $e;
        }
    }

    private function assertCapacity(Room $room, int $guests): void
    {
        $max = (int) $room->category->max_capacity;
        if ($max > 0 && $guests > $max) {
            throw new RoomNotAvailableException("El Playroom {$room->name} admite como máximo {$max} personas (se pidieron {$guests}).");
        }
    }

    private function assertRoomEnabled(Room $room): void
    {
        if (! $room->category->is_active) {
            throw new RoomNotAvailableException('La categoría de este Playroom está deshabilitada.');
        }
        if (! $room->isFloorWingEnabled(OperationalSetting::current())) {
            throw new RoomNotAvailableException('El piso o ala de este Playroom está deshabilitado.');
        }
    }
}
