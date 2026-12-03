<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CounterSale;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Sales\DayBridge;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Caja: efectivo acumulado del mes (parte de cero cada mes y baja al registrar
 * un depósito o egreso) más el detalle día a día de qué entró
 * y qué salió — pagos en efectivo de reservas + movimientos manuales de
 * caja chica (ingresos y egresos que no vienen de una reserva).
 */
class CashRegisterController extends Controller
{
    public function show(?string $date = null): View
    {
        $day = $date ? Carbon::parse($date, 'America/Santiago')->startOfDay() : now('America/Santiago')->startOfDay();

        $cashMethodId = PaymentMethod::where('code', 'efectivo')->value('id');

        // Efectivo del mes del día elegido: al empezar un mes nuevo parte de cero.
        $month = [$day->copy()->startOfMonth(), $day->copy()->endOfMonth()];
        $monthCashSales = (int) Payment::where('payment_method_id', $cashMethodId)
            ->where('status', 'aprobado')
            ->whereBetween('created_at', $month)
            ->sum('amount');
        // Ventas sueltas (sin reserva) cuentan igual, por la hora real del cobro.
        $monthCounter = CounterSale::paidBetween($month[0], $month[1]);
        $monthCashSales += (int) $monthCounter->filter(fn (CounterSale $s) => $s->paymentMethod?->code === 'efectivo')->sum('amount');
        $monthMovements = CashMovement::whereBetween('created_at', $month)->get(['type', 'amount']);
        $monthIngresos = (int) $monthMovements->where('type', 'ingreso')->sum('amount');
        $monthEgresos = (int) $monthMovements->where('type', 'egreso')->sum('amount');

        // Detalle del día elegido, para el desglose día a día.
        $dayPayments = Payment::with(['booking.room', 'booking.customer'])
            ->where('payment_method_id', $cashMethodId)
            ->where('status', 'aprobado')
            ->whereBetween('created_at', [$day->copy(), $day->copy()->endOfDay()])
            ->get();
        $dayMovements = CashMovement::whereBetween('created_at', [$day->copy(), $day->copy()->endOfDay()])->get();
        $dayCounter = $monthCounter->filter(fn (CounterSale $s) => $s->paid_at->between($day, $day->copy()->endOfDay()))->values();
        $dayCounterCash = $dayCounter->filter(fn (CounterSale $s) => $s->paymentMethod?->code === 'efectivo');

        $timeline = $dayPayments->map(fn (Payment $p) => [
            'time' => $p->created_at->timezone('America/Santiago'),
            'kind' => 'ingreso',
            'label' => 'Pago en efectivo — '.($p->booking?->room?->name ?? '—').' · '.($p->booking?->customer?->name ?? '—'),
            'code' => $p->booking?->code,
            'url' => null,
            'amount' => $p->amount,
        ])->concat($dayCounterCash->map(fn (CounterSale $s) => [
            'time' => $s->paid_at->copy()->timezone('America/Santiago'),
            'kind' => 'ingreso',
            'label' => 'Venta suelta en efectivo — '.$s->itemsLabel(),
            'code' => null,
            'url' => ['label' => $s->code, 'href' => route('cash.counter.index', ['dia' => $day->toDateString()]).'#'.$s->code],
            'amount' => $s->amount,
        ]))->concat($dayMovements->map(fn (CashMovement $m) => [
            'time' => $m->created_at->timezone('America/Santiago'),
            'kind' => $m->type,
            'label' => ($m->type === 'ingreso' ? 'Ingreso manual' : 'Egreso').($m->description ? ' — '.$m->description : ''),
            'code' => null,
            'url' => null,
            'amount' => $m->amount,
        ]))->sortByDesc('time')->values();

        $dayCashCounter = (int) $dayCounterCash->sum('amount');
        $dayCashIn = (int) $dayPayments->sum('amount') + $dayCashCounter + (int) $dayMovements->where('type', 'ingreso')->sum('amount');
        $dayCashOut = (int) $dayMovements->where('type', 'egreso')->sum('amount');

        // Todo lo que se cobró este día, en cualquier medio de pago, y de
        // dónde viene: estadías de este mismo día, anticipos de reservas
        // futuras o saldos de días anteriores.
        $dayEnd = $day->copy()->endOfDay();
        $collected = Payment::with(['paymentMethod', 'booking.room', 'booking.customer'])
            ->where('status', 'aprobado')
            ->whereBetween('created_at', [$day->copy(), $dayEnd])
            ->get();
        // Mercado Pago va aparte de la máquina: al cerrar el turno se cuadra
        // la máquina por un lado y lo que entró por internet por el otro.
        $groupOf = fn (?string $code) => match ($code) {
            'debito', 'credito' => 'Tarjeta (máquina)',
            'mercado_pago' => 'Mercado Pago (online)',
            'efectivo' => 'Efectivo',
            'transferencia' => 'Transferencia',
            default => 'Otro',
        };
        $collectedByGroup = collect(['Tarjeta (máquina)', 'Mercado Pago (online)', 'Efectivo', 'Transferencia', 'Otro'])->mapWithKeys(
            fn ($g) => [$g => $collected->filter(fn (Payment $p) => $groupOf($p->paymentMethod?->code) === $g)->sum('amount')
                + $dayCounter->filter(fn (CounterSale $s) => $groupOf($s->paymentMethod?->code) === $g)->sum('amount')]
        );
        $stayOf = fn (Payment $p) => $p->booking?->starts_at->copy()->timezone('America/Santiago');
        $advance = $collected->filter(fn (Payment $p) => $stayOf($p)?->gt($dayEnd));
        $sameDay = $collected->filter(fn (Payment $p) => $stayOf($p)?->between($day, $dayEnd));
        $late = $collected->reject(fn (Payment $p) => $stayOf($p)?->gt($dayEnd) || $stayOf($p)?->between($day, $dayEnd));

        // Pagos en efectivo o transferencia a los que aún les falta la boleta: los
        // de la última semana y los de estadías que todavía no pasan, porque una
        // transferencia se paga antes y la boleta se entrega al llegar.
        $pendingReceipts = Payment::with(['booking.room'])
            ->where('status', 'aprobado')
            ->whereHas('paymentMethod', fn ($q) => $q->whereIn('code', ['efectivo', 'transferencia']))
            ->where(fn ($q) => $q->whereNull('receipt_number')->orWhere('receipt_number', ''))
            ->where(fn ($q) => $q->where('created_at', '>=', now()->subDays(7))
                ->orWhereHas('booking', fn ($b) => $b->where('starts_at', '>=', now()->subDays(7))))
            ->orderByDesc('created_at')
            ->get();

        return view('cash.show', [
            'bridge' => app(DayBridge::class)->for($day),
            'pendingReceipts' => $pendingReceipts,
            'collectedByGroup' => $collectedByGroup,
            'collectedTotal' => $collected->sum('amount') + (int) $dayCounter->sum('amount'),
            'collectedCounter' => (int) $dayCounter->sum('amount'),
            'counterCount' => $dayCounter->count(),
            'collectedSameDay' => $sameDay->sum('amount'),
            'collectedAdvance' => $advance->sum('amount'),
            'collectedLate' => $late->sum('amount'),
            'advancePayments' => $advance->values(),
            'day' => $day,
            'monthCashSales' => $monthCashSales,
            'monthIngresos' => $monthIngresos,
            'monthEgresos' => $monthEgresos,
            'monthCashTotal' => $monthCashSales + $monthIngresos - $monthEgresos,
            'timeline' => $timeline,
            'dayCashIn' => $dayCashIn,
            'dayCashSales' => (int) $dayPayments->sum('amount'),
            'dayCashCounter' => $dayCashCounter,
            'dayCashManual' => (int) $dayMovements->where('type', 'ingreso')->sum('amount'),
            'dayCashOut' => $dayCashOut,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:ingreso,egreso'],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        CashMovement::create([
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'description' => $validated['description'] ?? null,
            'created_by' => auth()->id(),
        ]);

        $label = $validated['type'] === 'ingreso' ? 'Ingreso' : 'Egreso';

        return redirect()->route('cash.show')
            ->with('status', $label.' de $'.number_format($validated['amount'], 0, ',', '.').' registrado en caja.');
    }
}
