<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CounterSale;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Efectivo día a día de un rango de fechas, con el acumulado: lo que entró en efectivo
 * (reservas, ventas sueltas, ingresos a mano), lo que salió (depósitos y egresos) y lo que
 * va quedando. Usa los mismos cortes de día que la pantalla de Caja, así las cifras calzan.
 */
class CashDailyController extends Controller
{
    private const MAX_DAYS = 92;
    private const TZ = 'America/Santiago';

    public function index(Request $request): View
    {
        $today = now(self::TZ)->startOfDay();
        $from = $this->parse($request->query('desde')) ?? $today->copy()->startOfMonth();
        $to = $this->parse($request->query('hasta')) ?? $today->copy();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        // Los días se cuentan por fecha (no por horas): el cambio de hora de Chile alarga o acorta un día.
        $count = (int) Carbon::parse($from->toDateString(), 'UTC')->diffInDays(Carbon::parse($to->toDateString(), 'UTC')) + 1;
        $clamped = false;
        if ($count > self::MAX_DAYS) {
            $from = Carbon::parse($to->toDateString(), self::TZ)->subDays(self::MAX_DAYS - 1)->startOfDay();
            $count = self::MAX_DAYS;
            $clamped = true;
        }
        $end = $to->copy()->endOfDay();

        $cashMethodId = PaymentMethod::where('code', 'efectivo')->value('id');
        $payments = Payment::with(['booking.room', 'booking.customer'])
            ->where('payment_method_id', $cashMethodId)
            ->where('status', 'aprobado')
            ->whereBetween('created_at', [$from->copy(), $end])
            ->orderBy('created_at')
            ->get();
        $counter = CounterSale::paidBetween($from->copy(), $end)
            ->filter(fn (CounterSale $s) => $s->paymentMethod?->code === 'efectivo');
        $movements = CashMovement::whereBetween('created_at', [$from->copy(), $end])->orderBy('created_at')->get();

        $dayKey = fn ($t) => Carbon::parse($t)->timezone(self::TZ)->toDateString();
        $byDay = [];
        $put = function (string $key, array $row) use (&$byDay) {
            $byDay[$key][] = $row;
        };
        foreach ($payments as $p) {
            $put($dayKey($p->created_at), [
                'kind' => 'reserva', 'time' => $p->created_at->copy()->timezone(self::TZ), 'amount' => (int) $p->amount,
                'label' => ($p->booking?->room?->name ?? '—').' · '.($p->booking?->customer?->name ?? '—'),
                'code' => $p->booking?->code, 'voucher' => $p->receipt_number ?: null,
            ]);
        }
        foreach ($counter as $s) {
            $put($dayKey($s->paid_at), [
                'kind' => 'suelta', 'time' => $s->paid_at->copy()->timezone(self::TZ), 'amount' => (int) $s->amount,
                'label' => 'Venta suelta · '.$s->itemsLabel(), 'code' => null, 'voucher' => null,
            ]);
        }
        foreach ($movements as $m) {
            $put($dayKey($m->created_at), [
                'kind' => $m->type === 'ingreso' ? 'ingreso' : 'egreso', 'time' => $m->created_at->copy()->timezone(self::TZ),
                'amount' => (int) $m->amount, 'label' => ($m->type === 'ingreso' ? 'Ingreso a mano' : 'Depósito / egreso').($m->description ? ' — '.$m->description : ''),
                'code' => null, 'voucher' => null,
            ]);
        }

        $days = [];
        $accum = 0;
        $totals = ['reservas' => 0, 'sueltas' => 0, 'ingresos' => 0, 'egresos' => 0];
        for ($i = 0; $i < $count; $i++) {
            $d = Carbon::parse($from->toDateString(), self::TZ)->addDays($i)->startOfDay();
            $rows = collect($byDay[$d->toDateString()] ?? [])->sortBy('time')->values();
            $reservas = (int) $rows->where('kind', 'reserva')->sum('amount');
            $sueltas = (int) $rows->where('kind', 'suelta')->sum('amount');
            $ingresos = (int) $rows->where('kind', 'ingreso')->sum('amount');
            $egresos = (int) $rows->where('kind', 'egreso')->sum('amount');
            $net = $reservas + $sueltas + $ingresos - $egresos;
            $accum += $net;
            $totals['reservas'] += $reservas;
            $totals['sueltas'] += $sueltas;
            $totals['ingresos'] += $ingresos;
            $totals['egresos'] += $egresos;
            $days[] = [
                'date' => $d->copy(), 'reservas' => $reservas, 'sueltas' => $sueltas, 'ingresos' => $ingresos,
                'egresos' => $egresos, 'net' => $net, 'accum' => $accum, 'rows' => $rows,
            ];
        }

        return view('cash.daily', [
            'from' => $from, 'to' => $to, 'days' => $days, 'totals' => $totals,
            'accum' => $accum, 'clamped' => $clamped, 'maxDays' => self::MAX_DAYS,
            'monthStart' => $today->copy()->startOfMonth(),
            'today' => $today,
        ]);
    }

    private function parse(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::parse($value, self::TZ)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
