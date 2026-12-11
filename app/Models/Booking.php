<?php

namespace App\Models;

use App\Services\Integrations\GhlBookingSync;
use App\Services\Marketing\MetaConversions;
use App\Services\Notifications\AdminPush;
use App\Services\Payments\MercadoPagoClient;
use App\Services\Payments\MercadoPagoReconciler;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable([
    'code', 'pass_token', 'customer_id', 'room_id', 'created_by', 'origin', 'heard_from', 'starts_at', 'ends_at', 'duration_minutes', 'short_stay', 'guests_count',
    'booking_status', 'payment_status',
    'rate_rule_id', 'rate_rule_name_snapshot', 'price_original', 'extra_guests_fee',
    'coupon_id', 'coupon_code_snapshot', 'discount_amount', 'price_final', 'deposit_amount',
    'notes', 'expires_at', 'consumption_offered_at', 'consumption_offered_by',
    'checked_in_at', 'checked_out_at', 'payment_instructions_sent_at',
    'room_checked_at', 'room_checked_by', 'payment_reminder_sent_at', 'abandon_notified_at', 'review_requested_at',
    'meta_purchase_sent_at', 'ghl_opportunity_id', 'ghl_opportunity_state', 'booked_ends_at', 'checkout_regularized',
    'close_released_at', 'close_released_by', 'close_release_reason',
    'checkin_released_at', 'checkin_released_by', 'checkin_release_reason',
])]
class Booking extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::created(fn (Booking $booking) => AdminPush::newBooking($booking));
        // Al cerrar la estadía se guarda la hora de salida contratada: si salen
        // antes, ends_at se acorta a la salida real (para liberar el Playroom).
        static::saving(function (Booking $booking) {
            if ($booking->checked_out_at && ! $booking->booked_ends_at) {
                $booking->booked_ends_at = $booking->getOriginal('ends_at') ?? $booking->ends_at;
            }
        });
        // Al cerrarse la estadía, GHL vuelve a tratar al cliente como contacto
        // nuevo para la bienvenida de WhatsApp (ver GhlBookingSync::releaseStay).
        static::updated(function (Booking $booking) {
            if ($booking->wasChanged('booking_status')
                && in_array($booking->booking_status, GhlBookingSync::CLOSED_STATUSES, true)
                && ! in_array($booking->getOriginal('booking_status'), GhlBookingSync::CLOSED_STATUSES, true)) {
                GhlBookingSync::releaseStayLater($booking);
            }
            // Venta pagada completa: se le avisa a Meta (una sola vez por reserva).
            if ($booking->wasChanged('payment_status') && $booking->payment_status === 'PAGADA' && ! $booking->meta_purchase_sent_at) {
                MetaConversions::purchaseLater($booking);
            }
        });
        static::deleted(fn (Booking $booking) => GhlBookingSync::releaseStayLater($booking));
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'short_stay' => 'boolean',
            'ends_at' => 'datetime',
            'expires_at' => 'datetime',
            'consumption_offered_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'close_released_at' => 'datetime',
            'checkin_released_at' => 'datetime',
            'booked_ends_at' => 'datetime',
            'payment_instructions_sent_at' => 'datetime',
            'room_checked_at' => 'datetime',
            'payment_reminder_sent_at' => 'datetime',
            'abandon_notified_at' => 'datetime',
            'review_requested_at' => 'datetime',
            'meta_purchase_sent_at' => 'datetime',
        ];
    }

    /**
     * Minutos de atraso respecto a la hora agendada — negativo si llegó antes.
     * Null si todavía no se marca el check-in.
     */
    /**
     * Recepción la registró después de que el pasajero entró ("¿Entró antes?"
     * o una hora pasada en + Reserva): el check-in toma como entrada la hora
     * registrada, sin descuento por atraso.
     */
    public function isLateRegistration(): bool
    {
        return $this->created_by && $this->created_at && $this->starts_at
            && $this->created_at->gt($this->starts_at->copy()->addMinutes(5));
    }

    public function checkInDelayMinutes(): ?int
    {
        if (! $this->checked_in_at) {
            return null;
        }

        return (int) $this->starts_at->diffInMinutes($this->checked_in_at, false);
    }

    /** Hora de salida contratada (ends_at se acorta si salen antes). */
    public function bookedEndsAt(): Carbon
    {
        return $this->booked_ends_at ?? $this->ends_at;
    }

    /** Minutos entre la salida contratada y la real: negativo = salieron antes. */
    public function checkOutDiffMinutes(): ?int
    {
        return $this->checked_out_at ? (int) $this->bookedEndsAt()->diffInMinutes($this->checked_out_at, false) : null;
    }

    public function consumptionOfferedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consumption_offered_by');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rateRule(): BelongsTo
    {
        return $this->belongsTo(RateRule::class);
    }

    /**
     * Tarifa de la que sale el precio de la hora adicional: la que se aplicó
     * (rate_rule_id) y, en reservas antiguas sin ese dato, la del nombre
     * guardado sin importar mayúsculas. La ficha (precio que se muestra) y el
     * cobro usan esta misma búsqueda, para que nunca difieran.
     */
    public function extraHourRateRule(): ?RateRule
    {
        if ($this->rate_rule_id && ($rule = RateRule::find($this->rate_rule_id))) {
            return $rule;
        }
        $name = mb_strtoupper(trim((string) ($this->rate_rule_name_snapshot ?: 'HH')));

        return RateRule::whereRaw('UPPER(name) = ?', [$name])->first();
    }

    public function extraHourPrice(): int
    {
        return (int) ($this->extraHourRateRule()?->extra_hour_price ?? 0);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function guests(): HasMany
    {
        return $this->hasMany(BookingGuest::class);
    }

    /**
     * Discreción: recepción ve a los acompañantes solo mientras dura la estadía.
     * Con quién vino alguien antes lo ve únicamente administración.
     */
    public function guestsVisibleTo(?User $user): bool
    {
        if ($user?->isAdministrador()) {
            return true;
        }

        return ! $this->checked_out_at && ! in_array($this->booking_status, ['CANCELADA', 'EXPIRADA', 'NO_SHOW', 'FINALIZADA'], true);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(BookingAddon::class);
    }

    /** De dónde llegó la reserva (solo las del catálogo). */
    public function trackingData(): HasOne
    {
        return $this->hasOne(TrackingData::class)->latestOfMany();
    }

    /** Anuncio de Meta del que llegó el cliente, leído de GHL por su teléfono. */
    public function adOrigin(): HasOne
    {
        return $this->hasOne(BookingAdOrigin::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Código de saldo a favor vigente que respalda el dinero de esta reserva cancelada. */
    public function activeStoreCredit(): ?StoreCredit
    {
        return StoreCredit::where('source_booking_id', $this->id)->where('status', 'activo')
            ->where('balance', '>', 0)->where('expires_at', '>', now())->first();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(GuestReview::class);
    }

    public function couponRedemption(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** Cómo nació la reserva (columna origin). Las antiguas sin dato se muestran como "—". */
    public const ORIGIN_LABELS = ['presencial' => 'Presencial', 'recepcion' => 'Reserva asistida', 'catalogo' => 'Reserva en línea'];

    /** «¿Cómo nos conoció?» que recepción le pregunta al cliente (columna heard_from). */
    public const HEARD_FROM_LABELS = [
        'paso' => 'PASABA POR FUERA',
        'google' => 'GOOGLE',
        'instagram' => 'INSTAGRAM',
        'facebook' => 'FACEBOOK',
        'amigo' => 'ME LO RECOMENDÓ UN AMIGO',
        'otro' => 'OTRO',
    ];

    /** Lo mismo, corto, para los botones de recepción: ahí se contesta de un toque. */
    public const HEARD_FROM_CHIPS = [
        'paso' => 'Pasaba por fuera',
        'google' => 'Google',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'amigo' => 'Un amigo',
        'otro' => 'Otro',
    ];

    public function heardFromLabel(): ?string
    {
        return self::HEARD_FROM_LABELS[$this->heard_from] ?? null;
    }

    public function originLabel(): string
    {
        return self::ORIGIN_LABELS[$this->origin] ?? '—';
    }

    /** Suma de pagos aprobados — nunca se resta el saldo directo, siempre se recalcula. */
    public function paidAmount(): int
    {
        return (int) $this->payments()->where('status', 'aprobado')->sum('amount');
    }

    /**
     * Lo que falta pagar de la habitación (sin consumos). Tiene que quedar en
     * cero antes del check-in: una reserva activa se ocupa pagada. Los
     * consumos y upsells que se sumen al entrar se cobran durante la estadía.
     */
    public function roomBalanceDue(): int
    {
        return max(0, (int) $this->price_final - $this->approvedPaidFast());
    }

    /** Consumo/extras cargados durante la estadía — no altera el snapshot de precio de la habitación. */
    /**
     * Se puede eliminar (junto con sus pagos y consumos) solo si nunca
     * ocurrió: que nunca tuvo check-in ni se finalizó
     * (vigente, cancelada, vencida o no show). Sirve para
     * limpiar reservas de prueba; una estadía real no se borra.
     */
    /** Minutos que una reserva del catálogo queda retenida esperando el pago. */
    public const HOLD_MINUTES = 10;

    /**
     * Libera las reservas pendientes cuya retención venció: pasan a EXPIRADA y la
     * habitación vuelve a estar disponible. Las que recepción marcó como "pagará
     * en recepción / pago tardío" no tienen vencimiento y no se tocan.
     */
    /**
     * Las reservas del catálogo se pagan en línea: solo se vencen después de
     * preguntarle a Mercado Pago si ya están pagadas (MercadoPagoReconciler,
     * cada 30 s). Mientras no se haya revisado, siguen retenidas.
     */
    public static function releaseExpired(): int
    {
        $expired = static::where('booking_status', 'PENDIENTE_PAGO')
            ->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->get()
            ->filter(fn (Booking $b) => ($b->origin !== 'catalogo' && ! $b->quote_id) || ! app(MercadoPagoClient::class)->enabled() || MercadoPagoReconciler::wasChecked($b->id));

        foreach ($expired as $booking) {
            $booking->update(['booking_status' => 'EXPIRADA', 'notes' => trim(($booking->notes ? $booking->notes."\n" : '').'Retención vencida: no se registró el pago a tiempo.')]);
            AuditLog::record(null, 'reserva.expirar', 'Booking', $booking->id, ['booking_status' => 'PENDIENTE_PAGO'], ['booking_status' => 'EXPIRADA']);
        }

        return $expired->count();
    }

    /** Devuelve al inventario los productos (y los de cada combo) que esta reserva había descontado. */
    public function restoreConsumedStock(): void
    {
        foreach ($this->addons as $addon) {
            // Lo vendido por adelantado y aún no entregado nunca salió del inventario.
            if ($addon->stock_deducted_at === null) {
                continue;
            }
            if ($addon->product_id) {
                Product::where('id', $addon->product_id)->where('track_inventory', true)->increment('stock', (int) $addon->quantity);
            } elseif ($addon->combo_id && $addon->components) {
                // Lo que ese combo descontó de verdad (incluye los sabores elegidos).
                foreach ($addon->components as $component) {
                    Product::where('id', $component['product_id'])->where('track_inventory', true)->increment('stock', (int) $component['units']);
                }
            } elseif ($addon->combo_id) {
                foreach (ComboItem::where('combo_id', $addon->combo_id)->whereNotNull('product_id')->get() as $item) {
                    Product::where('id', $item->product_id)->where('track_inventory', true)->increment('stock', (int) $item->quantity * (int) $addon->quantity);
                }
            }
        }
    }

    public function canBeDeleted(): bool
    {
        return ! in_array($this->booking_status, ['CHECK_IN', 'FINALIZADA'], true) && $this->checked_in_at === null;
    }

    /** Valor del Playroom por el tiempo: price_original ya incluye a las personas adicionales. */
    public function basePrice(): int
    {
        return max(0, (int) $this->price_original - (int) $this->extra_guests_fee);
    }

    /** Personas sobre la capacidad base de la categoría. */
    public function extraGuests(): int
    {
        return max(0, (int) $this->guests_count - (int) $this->room?->category?->base_capacity);
    }

    public function addonsTotal(): int
    {
        return (int) $this->addons()->sum('amount');
    }

    /**
     * Estado operativo de la reserva para la agenda del día: en qué punto
     * de la estadía está (no el estado interno de pago).
     *
     * @return array{key: string, label: string}
     */
    public function agendaState(): array
    {
        return match (true) {
            $this->booking_status === 'CANCELADA' => ['key' => 'cancelada', 'label' => 'Cancelada'],
            $this->booking_status === 'EXPIRADA' => ['key' => 'vencida', 'label' => 'Vencida (sin pago)'],
            $this->booking_status === 'NO_SHOW' => ['key' => 'no_show', 'label' => 'No llegó'],
            $this->booking_status === 'FINALIZADA' => ['key' => 'finalizada', 'label' => 'Finalizada'],
            $this->booking_status === 'CHECK_IN' => ['key' => 'en_alojamiento', 'label' => 'En alojamiento'],
            $this->booking_status === 'PENDIENTE_PAGO' => ['key' => 'pendiente', 'label' => 'Pendiente de pago'],
            $this->starts_at->lt(now()) => ['key' => 'atrasada', 'label' => 'Atrasada · sin check-in'],
            default => ['key' => 'por_llegar', 'label' => 'Por llegar'],
        };
    }

    /** Pagos aprobados, usando la relación ya cargada si existe (evita una consulta por fila). */
    private function approvedPaidFast(): int
    {
        return $this->relationLoaded('payments')
            ? (int) $this->payments->where('status', 'aprobado')->sum('amount')
            : $this->paidAmount();
    }

    private function isClosedForSales(): bool
    {
        return in_array($this->booking_status, ['CANCELADA', 'EXPIRADA'], true);
    }

    /**
     * La habitación cuenta como venta solo cuando está pagada completa: ni
     * las canceladas o vencidas, ni las que aún no pagan (aunque lleguen hoy).
     */
    public function isPaidSale(): bool
    {
        return ! $this->isClosedForSales() && $this->approvedPaidFast() >= $this->price_final;
    }

    /**
     * Consumos ya cubiertos por pagos: el dinero paga primero la habitación y
     * luego el consumo más antiguo, línea por línea (igual que
     * addonsByPaymentStatus). Un consumo sin pagar no suma a la venta ni
     * saca la habitación de ella.
     */
    public function paidAddons(): Collection
    {
        if ($this->isClosedForSales()) {
            return collect();
        }

        $remaining = max(0, $this->approvedPaidFast() - $this->price_final);
        $addons = $this->relationLoaded('addons') ? $this->addons : $this->addons()->get();

        return $addons->sortBy('created_at')->values()->filter(function ($addon) use (&$remaining) {
            if ($remaining >= $addon->amount) {
                $remaining -= $addon->amount;

                return true;
            }

            return false;
        })->values();
    }

    /** Venta de consumos de esta reserva: solo lo ya pagado. */
    public function paidAddonsAmount(): int
    {
        return (int) $this->paidAddons()->sum('amount');
    }

    /** Parte de lo pagado en consumos que es extra core (no producto ni combo). */
    public function paidCoreExtrasAmount(): int
    {
        return (int) $this->paidAddons()->filter(fn ($addon) => $addon->isCoreExtra())->sum('amount');
    }

    /** Total a cobrar: precio final de la habitación + consumo, menos lo ya pagado. */
    public function balanceDue(): int
    {
        return max(0, $this->price_final + $this->addonsTotal() - $this->paidAmount());
    }

    /**
     * Separa el consumo entre lo que ya quedó cubierto por pagos existentes
     * ("congelado", como pidió el usuario) y lo que es una orden nueva
     * todavía sin cobrar. Se calcula al vuelo, en el orden en que se pidió
     * cada ítem — el dinero ya pagado cubre primero la habitación y luego
     * el consumo más antiguo, línea por línea.
     *
     * @return array{paid: Collection, pending: Collection}
     */
    public function addonsByPaymentStatus(): array
    {
        $remaining = max(0, $this->paidAmount() - $this->price_final);

        $ordered = $this->addons->sortBy('created_at')->values();
        $paid = collect();
        $pending = collect();

        foreach ($ordered as $addon) {
            if ($remaining >= $addon->amount) {
                $remaining -= $addon->amount;
                $paid->push($addon);
            } else {
                $pending->push($addon);
            }
        }

        return ['paid' => $paid, 'pending' => $pending];
    }
}
