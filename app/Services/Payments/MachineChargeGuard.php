<?php

namespace App\Services\Payments;

use App\Models\CounterSale;
use App\Models\MachineChargeRelease;
use App\Models\OperationalSetting;
use App\Models\Payment;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Cobros de la máquina (Point) que nadie registró en el sistema. Pasado el
 * margen bloquean a recepción (ver EnsureMachineChargesAssigned) hasta que se
 * anoten en su reserva o venta suelta; al entregar el turno se revisan todos
 * los del turno, más los cobros con tarjeta anotados que la máquina no tiene.
 *
 * Si Mercado Pago no responde nunca se bloquea: se avisa y se sigue.
 */
class MachineChargeGuard
{
    /** Rutas que se bloquean. La venta suelta queda libre: es una forma de asignar el cobro. */
    public const BLOCKED_ROUTES = [
        'reservations.create', 'reservations.store',
        'bookings.checkin.show', 'bookings.checkin',
    ];

    private const CACHE = 'machine-guard:charges';

    /** Lo que se mira hacia atrás para el bloqueo: un cobro olvidado de ayer sigue contando. */
    private const LOOKBACK_HOURS = 36;

    /** Un cobro con tarjeta anotado hace menos que esto puede no haber llegado todavía a Mercado Pago. */
    private const CARD_GRACE_MINUTES = 3;

    private static bool $ready = false;

    public function __construct(private readonly MercadoPagoHistory $history, private readonly MercadoPagoClient $client) {}

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    public static function forgetSchema(): void
    {
        self::$ready = false;
    }

    /** Falso si falta la migración: sin ella nunca se bloquea nada. */
    public static function ready(): bool
    {
        if (self::$ready) {
            return true;
        }

        try {
            return self::$ready = Schema::hasColumn('operational_settings', 'machine_block_enabled')
                && Schema::hasTable('machine_charge_releases');
        } catch (QueryException $e) {
            return false;
        }
    }

    public function enabled(): bool
    {
        try {
            return self::ready() && $this->client->enabled() && OperationalSetting::current()->machine_block_enabled;
        } catch (QueryException $e) {
            return false;
        }
    }

    public static function minutes(): int
    {
        try {
            return max(1, (int) OperationalSetting::current()->machine_block_minutes);
        } catch (QueryException $e) {
            return 10;
        }
    }

    /** Desde cuándo cuentan los cobros: lo anterior a activar el bloqueo no bloquea. */
    public static function since(): Carbon
    {
        try {
            return OperationalSetting::current()->machine_block_since ?? now();
        } catch (QueryException $e) {
            return now();
        }
    }

    /** Cobros sin registrar que ya pasaron el margen: son los que bloquean. */
    public function overdue(): Collection
    {
        if (! $this->enabled()) {
            return collect();
        }
        $limit = now()->subMinutes(self::minutes());

        return $this->unassigned()->filter(fn (array $c) => $c['at']->lte($limit))->values();
    }

    /** Sin registrar pero todavía dentro del margen: solo aviso. */
    public function soon(): Collection
    {
        if (! $this->enabled()) {
            return collect();
        }
        $limit = now()->subMinutes(self::minutes());

        return $this->unassigned()->filter(fn (array $c) => $c['at']->gt($limit))->values();
    }

    /** Cobros aprobados de la máquina sin registrar, desde que se activó el bloqueo. */
    private function unassigned(): Collection
    {
        $since = self::since();
        $charges = $this->cached();
        if ($charges === null) {
            return collect();
        }
        $released = $this->releasedIds();

        return $charges->filter(fn (array $c) => ! $c['in_system'] && $c['at']->gte($since)
            && ! in_array($c['id'], $released, true))->values();
    }

    /**
     * Lo que no cuadra con la máquina en un tramo (el turno que se entrega):
     * cobros sin registrar y cobros con tarjeta anotados que la máquina no tiene.
     * Se lee en vivo, sin caché. `error` = Mercado Pago no respondió.
     *
     * @return array{unassigned: Collection, without_charge: Collection, error: bool}
     */
    public function check(CarbonInterface $from, CarbonInterface $to): array
    {
        $empty = ['unassigned' => collect(), 'without_charge' => collect(), 'error' => false];
        if (! self::ready() || ! $this->client->enabled()) {
            return $empty;
        }

        try {
            $charges = $this->plain($this->history->machineCharges($from->copy()->subHours(2), $to));
        } catch (Throwable $e) {
            report($e);

            return ['error' => true] + $empty;
        }
        $released = $this->releasedIds();
        $unassigned = $charges->filter(fn (array $c) => ! $c['in_system'] && $c['at']->between($from, $to)
            && ! in_array($c['id'], $released, true))->values();

        $matched = $charges->pluck('payment_ids')->flatten()->map(fn ($id) => (string) $id)->all();
        $cardsUntil = Carbon::instance($to)->subMinutes(self::CARD_GRACE_MINUTES);
        $payments = Payment::with(['booking:id,code,room_id,customer_id', 'booking.room:id,name', 'booking.customer:id,name', 'paymentMethod'])
            ->where('status', 'aprobado')
            ->whereHas('paymentMethod', fn ($q) => $q->whereIn('code', ['debito', 'credito']))
            ->whereBetween('created_at', [$from, $cardsUntil])
            ->get()
            ->reject(fn (Payment $p) => in_array((string) $p->id, $matched, true))
            ->map(fn (Payment $p) => [
                'id' => (string) $p->id, 'amount' => (int) $p->amount, 'at' => $p->created_at->copy()->timezone('America/Santiago'),
                'label' => trim(($p->booking?->room?->name ?? '').' · '.($p->booking?->customer?->name ?? ''), ' ·'),
                'code' => $p->booking?->code, 'voucher' => $p->voucher_number,
            ]);
        $counter = CounterSale::paidBetween($from, $cardsUntil, ['paymentMethod', 'items'])
            ->filter(fn (CounterSale $c) => in_array($c->paymentMethod?->code, ['debito', 'credito'], true))
            ->reject(fn (CounterSale $c) => in_array('vs'.$c->id, $matched, true))
            ->map(fn (CounterSale $c) => [
                'id' => 'vs'.$c->id, 'amount' => (int) $c->amount, 'at' => $c->paid_at->copy()->timezone('America/Santiago'),
                'label' => 'Venta suelta '.$c->code, 'code' => null, 'voucher' => $c->voucher_number,
            ]);

        return [
            'unassigned' => $unassigned,
            'without_charge' => $payments->concat($counter)->sortBy(fn (array $p) => $p['at']->getTimestamp())->values(),
            'error' => false,
        ];
    }

    /** Cobros recientes de la máquina, guardados un minuto para no consultar Mercado Pago en cada clic. */
    private function cached(): ?Collection
    {
        try {
            $rows = Cache::remember(self::CACHE, 60, fn () => $this->plain(
                $this->history->machineCharges(now()->subHours(self::LOOKBACK_HOURS), now())
            )->map(fn (array $c) => ['at' => $c['at']->toIso8601String()] + $c)->all());
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return collect($rows)->map(fn (array $c) => ['at' => Carbon::parse($c['at'])] + $c);
    }

    /** Solo lo que hace falta de cada cobro aprobado de la máquina, sin modelos. */
    private function plain(Collection $rows): Collection
    {
        return $rows->filter(fn (array $r) => $r['point'] && $r['status'] === 'approved')
            ->map(fn (array $r) => [
                'id' => (string) $r['id'],
                'at' => $r['at'],
                'amount' => (int) $r['amount'],
                'type' => $r['type'],
                'correlative' => $r['correlative'],
                'in_system' => (bool) $r['in_system'],
                'payment_ids' => $r['payment_ids'] ?? [],
            ])->values();
    }

    /** @return array<int, string> */
    private function releasedIds(): array
    {
        try {
            return MachineChargeRelease::pluck('mp_payment_id')->map(fn ($id) => (string) $id)->all();
        } catch (QueryException $e) {
            return [];
        }
    }
}
