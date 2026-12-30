<?php

namespace App\Services\Shifts;

use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\CounterSale;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use App\Models\ShiftHandover;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ShiftHandoverService
{
    /** Qué se revisa al recibir o entregar. Cada uno, si no cuadra, exige su explicación. */
    public const CHECKS = ['productos', 'efectivo', 'maquina'];

    /** Productos que se cuentan en la entrega: activos y con inventario. */
    public function countableProducts(): Collection
    {
        return Product::where('is_active', true)->where('track_inventory', true)
            ->orderBy('display_order')->orderBy('name')->get();
    }

    /** Falso si falta la migración del conteo de efectivo. */
    public static function cashReady(): bool
    {
        return Schema::hasColumn('shift_handovers', 'cash_counted');
    }

    /**
     * Efectivo que debería haber en la caja ahora: lo contado en la última
     * entrega o recepción de turno, más lo cobrado en efectivo desde entonces
     * (reservas y ventas sueltas) y los ingresos de caja, menos los egresos
     * (depósitos, retiros, gastos) y las devoluciones en efectivo. Sin un
     * conteo anterior no hay con qué comparar: devuelve null.
     */
    public function expectedCash(?CarbonInterface $at = null): ?int
    {
        $at ??= now();
        $last = ShiftHandover::where('cash_counted', true)->where('created_at', '<=', $at)->latest('created_at')->latest('id')->first();
        if (! $last) {
            return null;
        }
        $from = $last->created_at;

        $payments = (int) Payment::where('status', 'aprobado')
            ->whereHas('paymentMethod', fn ($q) => $q->where('code', 'efectivo'))
            ->where('created_at', '>', $from)->where('created_at', '<=', $at)->sum('amount');
        $counter = (int) CounterSale::paidBetween($from->copy()->addSecond(), $at, ['paymentMethod'])
            ->filter(fn (CounterSale $s) => $s->paymentMethod?->code === 'efectivo')->sum('amount');
        $movements = CashMovement::where('created_at', '>', $from)->where('created_at', '<=', $at)->get(['type', 'amount']);
        $refunds = Schema::hasTable('refunds') ? (int) Refund::where('created_at', '>', $from)->where('created_at', '<=', $at)
            ->whereHas('payment', fn ($q) => $q->where('status', 'aprobado')->whereHas('paymentMethod', fn ($m) => $m->where('code', 'efectivo')))
            ->sum('amount') : 0;

        return (int) $last->counted_cash + $payments + $counter
            + (int) $movements->where('type', 'ingreso')->sum('amount')
            - (int) $movements->where('type', 'egreso')->sum('amount')
            - $refunds;
    }

    /**
     * Guarda el cuadre del turno. El efectivo contado es el punto de partida del
     * siguiente turno. El stock NO cambia con lo que cuenta recepción: solo informa
     * la diferencia y la corrigen administración y soporte (si cuenta un administrador,
     * lo contado sí queda como stock). Si algo no cuadra (productos, efectivo o, al entregar,
     * los cobros de la máquina) y no está explicado, no se guarda nada: se
     * le muestra qué no cuadra para que recuente, lo arregle o lo explique.
     *
     * @param  array<int, int>  $counts  product_id => unidades contadas
     * @param  array<string, ?string>  $explain  por cada revisión que no cuadró, qué pasó
     * @param  array{unassigned: BaseCollection, without_charge: BaseCollection, error: bool}|null  $machine
     * @param  int  $deposit  efectivo que se deja en la caja fuerte al entregar: queda como egreso
     *                        y $cash es solo lo que queda en la caja
     */
    public function record(User $user, string $kind, array $counts, ?string $notes, ?int $cash = null, array $explain = [], ?array $machine = null, int $deposit = 0): ShiftHandover
    {
        return DB::transaction(function () use ($user, $kind, $counts, $notes, $cash, $explain, $machine, $deposit) {
            $products = Product::whereIn('id', $this->countableProducts()->pluck('id'))->lockForUpdate()->get();
            $stockDiffs = $products->filter(fn (Product $p) => (int) ($counts[$p->id] ?? 0) !== (int) $p->stock);

            $withCash = $cash !== null && self::cashReady();
            $expected = $withCash ? $this->expectedCash() : null;
            $deposit = $withCash && $kind === 'entregar' ? max(0, $deposit) : 0;
            $cashDiff = $withCash && $expected !== null ? $cash + $deposit - $expected : 0;

            $unassigned = collect($machine['unassigned'] ?? []);
            $withoutCharge = collect($machine['without_charge'] ?? []);

            $problems = array_filter([
                'productos' => $stockDiffs->isEmpty() ? null : 'Los productos no cuadran: '.$stockDiffs->map(fn (Product $p) => $p->name.' contaste '.(int) ($counts[$p->id] ?? 0).', el sistema tiene '.(int) $p->stock)->implode(' · ')
                    .'. Vuelve a contar; si la diferencia es real, registra la venta que falta o explica qué pasó.',
                'efectivo' => $cashDiff === 0 ? null : 'El efectivo no cuadra: contaste '.$this->money($cash).($deposit > 0 ? ' más '.$this->money($deposit).' depositados' : '').' y el sistema espera '.$this->money((int) $expected)
                    .' ('.($cashDiff > 0 ? 'sobran ' : 'faltan ').$this->money(abs($cashDiff)).'). Vuelve a contar; si es real, revisa cobros en efectivo sin anotar o explica qué pasó.',
                'maquina' => $unassigned->isEmpty() && $withoutCharge->isEmpty() ? null : trim(
                    ($unassigned->isEmpty() ? '' : 'La máquina cobró y no está anotado: '.$unassigned->map(fn (array $c) => $this->money($c['amount']).' a las '.$c['at']->format('H:i'))->implode(', ').'. ')
                    .($withoutCharge->isEmpty() ? '' : 'Anotado con tarjeta y la máquina no lo tiene: '.$withoutCharge->map(fn (array $p) => $this->money($p['amount']).' ('.($p['label'] ?: 'sin reserva').', '.$p['at']->format('H:i').')')->implode(', ').'. ')
                    .'Anótalos o corrige el medio de pago; si no se puede, explica qué pasó.'),
            ]);

            $explain = array_map(fn ($t) => trim((string) $t), array_intersect_key($explain, array_flip(self::CHECKS)));
            $missing = array_filter($problems, fn ($msg, $key) => mb_strlen($explain[$key] ?? '') < 5, ARRAY_FILTER_USE_BOTH);
            if ($missing) {
                throw ValidationException::withMessages(collect($missing)->mapWithKeys(fn ($msg, $key) => ['explain.'.$key => $msg])->all());
            }

            $details = [
                'productos' => $stockDiffs->map(fn (Product $p) => ['nombre' => $p->name, 'sistema' => (int) $p->stock, 'contado' => (int) ($counts[$p->id] ?? 0)])->values()->all(),
                'efectivo' => $withCash ? ['esperado' => $expected, 'contado' => $cash, 'depositado' => $deposit] : null,
                'maquina' => $machine === null ? null : [
                    'sin_registrar' => $unassigned->map(fn (array $c) => ['operacion' => $c['id'], 'monto' => $c['amount'], 'hora' => $c['at']->toIso8601String(), 'voucher' => $c['correlative']])->values()->all(),
                    'sin_cobro' => $withoutCharge->map(fn (array $p) => ['pago' => $p['id'], 'monto' => $p['amount'], 'hora' => $p['at']->toIso8601String(), 'detalle' => $p['label'], 'reserva' => $p['code']])->values()->all(),
                    'sin_conexion' => (bool) ($machine['error'] ?? false),
                ],
                'explicaciones' => array_intersect_key($explain, $problems),
            ];

            $handover = ShiftHandover::create([
                'user_id' => $user->id,
                'staff_shift_log_id' => $user->openShiftLog()?->id,
                'kind' => $kind,
                'expected_cash' => $withCash ? ($expected ?? $cash + $deposit) : 0,
                'counted_cash' => $withCash ? $cash : 0,
                'has_differences' => $problems !== [],
                // Sin la migración nueva no hay dónde guardar el detalle: las explicaciones van a la nota.
                'notes' => (self::cashReady() ? trim((string) $notes) : trim(implode("\n", array_filter([trim((string) $notes), ...array_values(array_intersect_key($explain, $problems))])))) ?: null,
            ] + (self::cashReady() ? ['cash_counted' => $withCash, 'details' => $details] : []));

            // El egreso lleva la misma hora que la entrega: el siguiente turno parte de lo que
            // quedó en la caja y no lo vuelve a descontar (expectedCash mira solo lo posterior).
            if ($deposit > 0) {
                (new CashMovement([
                    'type' => 'egreso',
                    'amount' => $deposit,
                    'description' => 'Depósito caja fuerte — entrega de turno de '.$user->name,
                    'created_by' => $user->id,
                ]))->forceFill(['created_at' => $handover->created_at])->save();
            }

            foreach ($products as $product) {
                $counted = (int) ($counts[$product->id] ?? 0);
                $handover->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'expected_stock' => (int) $product->stock,
                    'counted_stock' => $counted,
                ]);
                if ($counted !== (int) $product->stock) {
                    // Recepción solo informa su descuadre: el stock lo corrigen administración y soporte.
                    if ($user->isAdministrador()) {
                        AuditLog::record($user->id, 'producto.cuadre_turno', 'Product', $product->id, ['stock' => $product->stock], ['stock' => $counted, 'entrega_turno' => $handover->id]);
                        $product->update(['stock' => $counted]);
                    } else {
                        AuditLog::record($user->id, 'producto.descuadre_turno', 'Product', $product->id, ['stock' => $product->stock], ['contado' => $counted, 'entrega_turno' => $handover->id]);
                    }
                }
            }
            if ($cashDiff !== 0) {
                AuditLog::record($user->id, 'caja.cuadre_turno', 'ShiftHandover', $handover->id, ['efectivo' => $expected], ['efectivo' => $cash, 'depositado' => $deposit, 'explicacion' => $explain['efectivo'] ?? null]);
            }

            return $handover;
        });
    }

    private function money(int $amount): string
    {
        return ($amount < 0 ? '−' : '').'$'.number_format(abs($amount), 0, ',', '.');
    }
}
