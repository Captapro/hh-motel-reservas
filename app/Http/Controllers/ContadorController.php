<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CounterSale;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Payments\MercadoPagoClient;
use App\Services\Payments\MercadoPagoHistory;
use App\Services\Sales\DayBridge;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Panel del contador / auditor: solo lectura. Resumen del mes, libro de
 * ventas, libro de cobros y conciliación con Mercado Pago, cada uno con su
 * planilla (CSV con tildes bien para Excel). Cada descarga queda en la
 * bitácora de auditoría.
 */
class ContadorController extends Controller
{
    private const TZ = 'America/Santiago';

    private function month(Request $request): Carbon
    {
        $m = (string) $request->query('mes');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)
            ? Carbon::createFromFormat('Y-m-d', $m.'-01', self::TZ)->startOfDay()
            : now(self::TZ)->startOfMonth();
    }

    /** Variables comunes: navegación entre meses. */
    private function nav(Carbon $first): array
    {
        return [
            'first' => $first,
            'prev' => $first->copy()->subMonth()->format('Y-m'),
            'next' => $first->copy()->addMonth()->format('Y-m'),
            'isCurrent' => $first->format('Y-m') === now(self::TZ)->format('Y-m'),
        ];
    }

    /** Ventas del mes: por fecha de la estadía, sin canceladas, solo pagadas completas (igual que Ventas). */
    private function sales(Carbon $first): Collection
    {
        return Booking::with(['room.category', 'addons', 'customer', 'payments.paymentMethod'])
            ->whereBetween('starts_at', [$first->copy(), $first->copy()->endOfMonth()])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale())
            ->values();
    }

    /** Cobros aprobados del mes, por fecha de pago. */
    private function payments(Carbon $first): Collection
    {
        return Payment::with(['paymentMethod', 'booking:id,code', 'registeredBy:id,name', 'refunds'])
            ->where('status', 'aprobado')
            ->whereBetween('created_at', [$first->copy(), $first->copy()->endOfMonth()])
            ->orderBy('created_at')
            ->get();
    }

    /** Ventas sueltas (sin reserva) vigentes del mes, por la hora real del cobro: son venta (extras) y cobro a la vez. */
    private function counterSales(Carbon $first): Collection
    {
        return CounterSale::paidBetween($first->copy(), $first->copy()->endOfMonth(), ['paymentMethod', 'items', 'registeredBy:id,name']);
    }

    private function refunds(Carbon $first): Collection
    {
        return Refund::with(['payment.paymentMethod', 'payment.booking:id,code', 'processedBy:id,name'])
            ->where('status', 'procesado')
            ->whereBetween('created_at', [$first->copy(), $first->copy()->endOfMonth()])
            ->orderBy('created_at')
            ->get();
    }

    /** IVA contenido en un monto con IVA incluido (19 %). Referencial: la fuente tributaria es la boleta. */
    private function iva(int $gross): int
    {
        return (int) round($gross * 19 / 119);
    }

    public function index(Request $request): View|StreamedResponse
    {
        $first = $this->month($request);
        $bookings = $this->sales($first);
        $payments = $this->payments($first);
        $refunds = $this->refunds($first);
        $counter = $this->counterSales($first);

        $lodging = (int) $bookings->sum('price_final');
        $counterTotal = (int) $counter->sum('amount');
        $extras = (int) $bookings->sum(fn (Booking $b) => $b->paidAddonsAmount()) + $counterTotal;
        $discounts = (int) $bookings->sum('discount_amount');
        $sold = $lodging + $extras;
        $collected = (int) $payments->sum('amount') + $counterTotal;

        $byMethod = $payments->map(fn (Payment $p) => ['label' => $p->methodLabel(), 'amount' => (int) $p->amount])
            ->concat($counter->map(fn (CounterSale $c) => ['label' => $c->methodLabel(), 'amount' => (int) $c->amount]))
            ->groupBy('label')
            ->map(fn (Collection $rows, $label) => ['label' => $label, 'count' => $rows->count(), 'amount' => (int) $rows->sum('amount')])
            ->sortByDesc('amount')->values();

        $daily = collect();
        $sellByDay = $bookings->groupBy(fn (Booking $b) => $b->starts_at->copy()->timezone(self::TZ)->toDateString());
        $payByDay = $payments->groupBy(fn (Payment $p) => $p->created_at->copy()->timezone(self::TZ)->toDateString());
        $counterByDay = $counter->groupBy(fn (CounterSale $c) => $c->paid_at->copy()->timezone(self::TZ)->toDateString());
        for ($d = $first->copy(); $d->lte($first->copy()->endOfMonth()); $d->addDay()) {
            $k = $d->toDateString();
            $s = $sellByDay->get($k, collect());
            $c = $payByDay->get($k, collect());
            $v = $counterByDay->get($k, collect());
            if ($s->isEmpty() && $c->isEmpty() && $v->isEmpty()) {
                continue;
            }
            $daily->push([
                'date' => $d->copy(), 'rooms' => $s->count(),
                'lodging' => (int) $s->sum('price_final'),
                'extras' => (int) $s->sum(fn (Booking $b) => $b->paidAddonsAmount()) + (int) $v->sum('amount'),
                'collected' => (int) $c->sum('amount') + (int) $v->sum('amount'),
            ]);
        }

        if ($request->query('export') === 'csv') {
            $this->audit('resumen', $first);

            return $this->csv('resumen-diario-'.$first->format('Y-m'), ['Fecha', 'Playrooms vendidos', 'Alojamiento', 'Extras', 'Venta total', 'Cobrado ese día'],
                $daily->map(fn ($r) => [$r['date']->format('d/m/Y'), $r['rooms'], $r['lodging'], $r['extras'], $r['lodging'] + $r['extras'], $r['collected']])
                    ->push(['TOTAL', $bookings->count(), $lodging, $extras, $sold, $collected]));
        }

        $noDoc = $payments->filter(fn (Payment $p) => ! $p->voucher_number && ! $p->receipt_number && $p->paymentMethod?->code !== 'mercado_pago')->count()
            + $counter->filter(fn (CounterSale $c) => ! $c->voucher_number && ! $c->receipt_number)->count();

        // "Cómo cuadra el día": solo para un día del mes que se está viendo.
        $dia = (string) $request->query('dia');
        $bridgeDay = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia) && str_starts_with($dia, $first->format('Y-m-'))
            && checkdate((int) substr($dia, 5, 2), (int) substr($dia, 8, 2), (int) substr($dia, 0, 4))
            ? Carbon::createFromFormat('Y-m-d', $dia, self::TZ)->startOfDay() : null;

        return view('contador.index', $this->nav($first) + [
            'bridgeDay' => $bridgeDay,
            'bridge' => $bridgeDay ? app(DayBridge::class)->for($bridgeDay) : null,
            'sold' => $sold, 'lodging' => $lodging, 'extras' => $extras, 'discounts' => $discounts, 'rooms' => $bookings->count(),
            'collected' => $collected, 'refunded' => (int) $refunds->sum('amount'), 'refundCount' => $refunds->count(),
            'iva' => $this->iva($sold), 'net' => $sold - $this->iva($sold),
            'byMethod' => $byMethod, 'daily' => $daily, 'noDoc' => $noDoc,
            'counterTotal' => $counterTotal, 'counterCount' => $counter->count(),
        ]);
    }

    public function ventas(Request $request): View|StreamedResponse
    {
        $first = $this->month($request);
        $all = $this->sales($first)->map(function (Booking $b) {
            $approved = $b->payments->where('status', 'aprobado')->sortBy('created_at');
            $extras = (int) $b->paidAddonsAmount();
            $lines = $approved->map(fn (Payment $p) => [
                'at' => $p->created_at->copy()->timezone(self::TZ),
                'method' => $p->methodLabel(),
                'amount' => (int) $p->amount,
                'voucher' => trim((string) $p->voucher_number),
                'receipt' => trim((string) $p->receipt_number),
                'doc' => $this->docState($p),
            ])->values();
            $states = $lines->pluck('doc');

            return [
                'date' => $b->starts_at->copy()->timezone(self::TZ),
                'code' => $b->code,
                'customer' => $b->customer?->name,
                'doc' => $b->customer?->documentNumber(),
                'room' => $b->room->name,
                'category' => $b->room->category->name,
                'minutes' => $b->duration_minutes,
                'lodging' => (int) $b->price_final,
                'discount' => (int) $b->discount_amount,
                'coupon' => $b->coupon_code_snapshot,
                'extras' => $extras,
                'total' => (int) $b->price_final + $extras,
                'lines' => $lines,
                'methods' => $approved->map(fn ($p) => $p->methodLabel())->unique()->implode(' + '),
                'vouchers' => $approved->pluck('voucher_number')->filter()->implode(' / '),
                'receipts' => $approved->pluck('receipt_number')->filter()->implode(' / '),
                // Estado del documento de la venta: con boleta en todos los pagos, solo voucher en alguno, o sin documento.
                'docstate' => $states->isEmpty() || $states->contains('sin') ? 'sin' : ($states->contains('voucher') ? 'voucher' : 'boleta'),
                'status' => $b->booking_status,
                'counter' => false,
            ];
        })->concat($this->counterSales($first)->map(function (CounterSale $c) {
            // Venta suelta: sin Playroom ni cliente obligatorio; todo es extra.
            $line = [
                'at' => $c->paid_at->copy()->timezone(self::TZ),
                'method' => $c->methodLabel(),
                'amount' => (int) $c->amount,
                'voucher' => trim((string) $c->voucher_number),
                'receipt' => trim((string) $c->receipt_number),
            ];
            $line['doc'] = $line['receipt'] !== '' ? 'boleta' : ($line['voucher'] !== '' ? 'voucher' : 'sin');

            return [
                'date' => $line['at'], 'code' => $c->code,
                'customer' => trim(($c->buyer_name ? $c->buyer_name.' · ' : '').$c->itemsLabel()),
                'doc' => null, 'room' => 'Venta suelta', 'category' => 'sin reserva', 'minutes' => 0,
                'lodging' => 0, 'discount' => max(0, (int) $c->total - (int) $c->amount), 'coupon' => null,
                'extras' => (int) $c->amount, 'total' => (int) $c->amount,
                'lines' => collect([$line]), 'methods' => $line['method'],
                'vouchers' => $line['voucher'], 'receipts' => $line['receipt'], 'docstate' => $line['doc'],
                'status' => 'VENTA SUELTA', 'counter' => true,
            ];
        }))->sortBy(fn ($r) => $r['date']->getTimestamp())->values();

        $summary = [];
        foreach (['boleta' => 'Con boleta en todos los pagos', 'voucher' => 'Con voucher pero sin boleta en algún pago', 'sin' => 'Sin documento en algún pago'] as $key => $label) {
            $group = $all->where('docstate', $key);
            $summary[$key] = ['label' => $label, 'count' => $group->count(), 'total' => (int) $group->sum('total')];
        }

        $filter = in_array($request->query('doc'), ['boleta', 'voucher', 'sin'], true) ? $request->query('doc') : null;
        $rows = $filter ? $all->where('docstate', $filter)->values() : $all;

        if ($request->query('export') === 'csv') {
            $this->audit('ventas', $first);
            $stateLabel = ['boleta' => 'Con boleta', 'voucher' => 'Solo voucher', 'sin' => 'Sin documento'];

            return $this->csv('libro-de-ventas-'.$first->format('Y-m'),
                ['Fecha', 'Reserva', 'Cliente', 'RUT / documento', 'Playroom', 'Categoría', 'Duración (min)', 'Alojamiento', 'Descuento', 'Cupón', 'Extras', 'Total', 'IVA contenido (19%, ref.)', 'Medios de pago', 'N° voucher', 'N° boleta', 'Estado del documento', 'Estado'],
                $all->map(fn ($r) => [$r['date']->format('d/m/Y H:i'), $r['code'], $r['customer'], $r['doc'], $r['room'], $r['category'], $r['minutes'], $r['lodging'], $r['discount'], $r['coupon'], $r['extras'], $r['total'], $this->iva($r['total']), $r['methods'], $r['vouchers'], $r['receipts'], $stateLabel[$r['docstate']], $r['status']]));
        }

        // Una fila por pago: para cruzar cada cobro con su boleta en el SII.
        if ($request->query('export') === 'boletas') {
            $this->audit('ventas-boletas', $first);

            return $this->csv('detalle-boletas-por-pago-'.$first->format('Y-m'),
                ['Fecha de pago', 'Reserva', 'Cliente', 'Playroom', 'Medio de pago', 'Monto', 'N° voucher', 'N° boleta', 'Estado del documento'],
                $all->flatMap(fn ($r) => $r['lines']->map(fn ($l) => [$l['at']->format('d/m/Y H:i'), $r['code'], $r['customer'], $r['room'], $l['method'], $l['amount'], $l['voucher'], $l['receipt'], $l['doc'] === 'boleta' ? 'Con boleta' : ($l['doc'] === 'voucher' ? 'Solo voucher' : 'Sin documento')])));
        }

        return view('contador.ventas', $this->nav($first) + ['rows' => $rows, 'summary' => $summary, 'filter' => $filter]);
    }

    /** boleta: tiene N° de boleta · voucher: solo voucher de la máquina · sin: ningún documento. */
    private function docState(Payment $p): string
    {
        if (trim((string) $p->receipt_number) !== '') {
            return 'boleta';
        }

        return trim((string) $p->voucher_number) !== '' ? 'voucher' : 'sin';
    }

    public function pagos(Request $request): View|StreamedResponse
    {
        $first = $this->month($request);
        $allRefunds = $this->refunds($first);
        // Una fila por cobro: pagos de reservas y ventas sueltas (sin reserva), en orden de fecha.
        $allPayments = $this->payments($first)->map(fn (Payment $p) => [
            'at' => $p->created_at->copy()->timezone(self::TZ), 'kind' => 'Cobro',
            'code' => $p->booking?->code, 'counter' => false, 'method_code' => $p->paymentMethod?->code,
            'method' => $p->methodLabel(), 'amount' => (int) $p->amount,
            'voucher' => $p->voucher_number, 'receipt' => $p->receipt_number,
            'operation' => $p->mercadoPagoOperation(), 'by' => $p->registeredBy?->name,
        ])->concat($this->counterSales($first)->map(fn (CounterSale $c) => [
            'at' => $c->paid_at->copy()->timezone(self::TZ), 'kind' => 'Venta suelta',
            'code' => $c->code, 'counter' => true, 'method_code' => $c->paymentMethod?->code,
            'method' => $c->methodLabel(), 'amount' => (int) $c->amount,
            'voucher' => $c->voucher_number, 'receipt' => $c->receipt_number,
            'operation' => null, 'by' => $c->registeredBy?->name,
        ]))->sortBy(fn ($r) => $r['at']->getTimestamp())->values();

        // Filtro por forma de cobro: transferencia, pago online, máquina presencial o efectivo.
        $groups = [
            'transferencia' => ['Transferencia', ['transferencia']],
            'online' => ['Pago online', ['mercado_pago']],
            'maquina' => ['Máquina presencial', ['debito', 'credito']],
            'efectivo' => ['Efectivo', ['efectivo']],
        ];
        $filter = array_key_exists((string) $request->query('medio'), $groups) ? (string) $request->query('medio') : null;
        $inGroup = fn (?string $code, string $key) => in_array($code, $groups[$key][1], true);
        $chips = collect($groups)->map(fn ($g, $key) => [
            'label' => $g[0],
            'count' => $allPayments->filter(fn (array $p) => $inGroup($p['method_code'], $key))->count(),
            'total' => (int) $allPayments->filter(fn (array $p) => $inGroup($p['method_code'], $key))->sum('amount'),
        ]);
        $payments = $filter ? $allPayments->filter(fn (array $p) => $inGroup($p['method_code'], $filter))->values() : $allPayments;
        $refunds = $filter ? $allRefunds->filter(fn (Refund $r) => $inGroup($r->payment?->paymentMethod?->code, $filter))->values() : $allRefunds;

        if ($request->query('export') === 'csv') {
            $this->audit('cobros', $first);
            $rows = $payments->map(fn (array $p) => [
                $p['at']->format('d/m/Y H:i'), $p['kind'], $p['code'], $p['method'], $p['amount'],
                $p['voucher'], $p['receipt'], $p['operation'], $p['by'], '',
            ])->concat($refunds->map(fn (Refund $r) => [
                $r->created_at->copy()->timezone(self::TZ)->format('d/m/Y H:i'), 'Devolución', $r->payment?->booking?->code, $r->payment?->methodLabel(), -(int) $r->amount,
                $r->payment?->voucher_number, $r->payment?->receipt_number, $r->payment?->mercadoPagoOperation(), $r->processedBy?->name, $r->reason,
            ]))->sortBy(fn ($r) => Carbon::createFromFormat('d/m/Y H:i', $r[0], self::TZ))->values();

            return $this->csv('libro-de-cobros-'.$first->format('Y-m'),
                ['Fecha', 'Tipo', 'Reserva', 'Medio de pago', 'Monto', 'N° voucher', 'N° boleta', 'N° operación MP', 'Registrado por', 'Motivo (devoluciones)'], $rows);
        }

        return view('contador.pagos', $this->nav($first) + ['payments' => $payments, 'refunds' => $refunds, 'chips' => $chips, 'filter' => $filter, 'allCount' => $allPayments->count(), 'allTotal' => (int) $allPayments->sum('amount')]);
    }

    public function conciliacion(Request $request, MercadoPagoClient $client, MercadoPagoHistory $history): View|StreamedResponse
    {
        $first = $this->month($request);
        $data = null;
        $error = null;
        if (! $client->enabled()) {
            $error = 'Mercado Pago no está conectado (falta la credencial en el servidor).';
        } else {
            try {
                $data = $history->month($first);
            } catch (Throwable $e) {
                Log::warning('Contador: no se pudo leer Mercado Pago', ['error' => $e->getMessage()]);
                $error = 'Mercado Pago no respondió. Intenta de nuevo en un minuto.';
            }
        }

        if ($data && $request->query('export') === 'movimientos') {
            $this->audit('conciliacion-movimientos', $first);

            return $this->csv('mercado-pago-movimientos-'.$first->format('Y-m'),
                ['Fecha', 'N° operación', 'Estado', 'Medio', 'Canal', 'Monto cobrado', 'Devuelto', 'Comisión MP', 'Neto recibido', 'Reserva', 'Código autorización', 'N° voucher', 'En el sistema', 'Observación'],
                $data['rows']->sortBy('at')->map(fn (array $r) => [
                    $r['at']->format('d/m/Y H:i'), $r['id'], $r['status_label'], $r['type'], $r['channel'], $r['amount'], $r['refunded'], $r['fee'], $r['net'],
                    $r['code'], $r['auth'], $r['voucher'], $r['in_system'] ? 'Sí' : 'No',
                    $r['missing'] ? 'Aprobado en MP y falta en el sistema' : ($r['deleted_booking'] ? 'Reserva ya no existe' : ''),
                ]));
        }
        if ($data && $request->query('export') === 'dias') {
            $this->audit('conciliacion-dias', $first);

            return $this->csv('conciliacion-diaria-'.$first->format('Y-m'),
                ['Fecha', 'Movimientos MP', 'Cobrado MP (bruto)', 'Neto MP', 'Máquina (Point)', 'Tarjeta anotada en sistema', 'Diferencia máquina − sistema', 'Estado'],
                $data['days']->sortBy(fn ($d) => $d['day']->timestamp)->map(fn (array $d) => [
                    $d['day']->format('d/m/Y'), $d['count'], $d['gross'], $d['net'], $d['machine'], $d['system'], $d['machine'] - $d['system'],
                    $d['machine'] === $d['system'] ? 'Cuadra' : ($d['compensated_with'] ? 'Compensada con '.$d['compensated_with']->format('d/m') : 'Diferencia'),
                ]));
        }

        // Detalle de un día: el elegido o, si no, el último del mes con movimientos.
        $day = null;
        $dayRows = collect();
        if ($data) {
            $wanted = (string) $request->query('dia');
            $available = $data['rows']->map(fn (array $r) => $r['at']->toDateString())->unique()->sortDesc()->values();
            $day = $available->contains($wanted) ? $wanted : $available->first();
            $dayRows = $data['rows']->filter(fn (array $r) => $r['at']->toDateString() === $day)->sortBy(fn (array $r) => $r['at']->getTimestamp())->values();
        }

        return view('contador.conciliacion', $this->nav($first) + ['data' => $data, 'error' => $error, 'day' => $day, 'dayRows' => $dayRows]);
    }

    /** Ficha de una reserva, solo lectura: lo que el contador necesita para revisar una venta. */
    public function reserva(string $code): View
    {
        $booking = Booking::with(['customer', 'room.category', 'addons', 'payments.paymentMethod', 'payments.refunds', 'payments.registeredBy:id,name'])
            ->where('code', $code)->firstOrFail();

        return view('contador.reserva', [
            'booking' => $booking,
            'extras' => (int) $booking->paidAddonsAmount(),
            'mes' => $booking->starts_at->copy()->timezone(self::TZ)->format('Y-m'),
        ]);
    }

    private function audit(string $what, Carbon $first): void
    {
        AuditLog::record(auth()->id(), 'contador.exportar', 'Planilla', $what.'-'.$first->format('Y-m'), null, ['mes' => $first->format('Y-m')]);
    }

    /** CSV con BOM (Excel respeta tildes y ñ) y celdas de texto a salvo de fórmulas. */
    private function csv(string $name, array $headers, iterable $rows): StreamedResponse
    {
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;

        return response()->streamDownload(function () use ($headers, $rows, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($out, array_map($safe, $row), ';');
            }
            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
