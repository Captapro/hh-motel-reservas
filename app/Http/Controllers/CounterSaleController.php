<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Models\Combo;
use App\Models\CounterSale;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Services\Payments\MachineVoucher;
use App\Services\Payments\VoucherNumber;
use App\Services\Sales\CounterSaleService;
use App\Support\CorrectionWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Venta suelta / mostrador: vender productos o packs sin reserva ni Playroom
 * (ej. un gin en recepción a las 2 AM). Recepción y administración la
 * registran con su cobro y la anulan con motivo (el anfitrión, dentro de 48 horas).
 */
class CounterSaleController extends Controller
{
    private const TZ = 'America/Santiago';

    private const METHODS = ['efectivo', 'transferencia', 'debito', 'credito'];

    public function index(Request $request): View
    {
        $dia = (string) $request->query('dia');
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia) ? Carbon::createFromFormat('Y-m-d', $dia, self::TZ)->startOfDay() : now(self::TZ)->startOfDay();

        $sales = CounterSale::with(['items', 'paymentMethod', 'registeredBy:id,name', 'voidedBy:id,name'])
            ->whereBetween('paid_at', [$day->copy(), $day->copy()->endOfDay()])
            ->orderByDesc('paid_at')
            ->get();

        return view('counter_sales.index', [
            'day' => $day,
            'isToday' => $day->isSameDay(now(self::TZ)),
            'sales' => $sales,
            'dayTotal' => (int) $sales->where('status', CounterSale::VIGENTE)->sum('amount'),
            'products' => Product::where('is_active', true)->orderBy('display_order')->orderBy('name')->get(),
            'combos' => Combo::with('items.product')->where('is_active', true)->orderBy('display_order')->get(),
            'methods' => PaymentMethod::where('is_active', true)->whereIn('code', self::METHODS)->orderBy('name')->get(),
            'requestToken' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, CounterSaleService $service): RedirectResponse
    {
        $request->validate(['payment_method_id' => ['required', 'exists:payment_methods,id']], ['payment_method_id.required' => 'Elige el medio de pago.']);
        $method = PaymentMethod::findOrFail($request->input('payment_method_id'));
        if (! in_array($method->code, self::METHODS, true)) {
            return back()->withInput()->withErrors(['payment_method_id' => 'Ese medio de pago no se usa en la venta suelta.']);
        }

        // Igual que al registrar el pago de una reserva: débito y crédito
        // llevan voucher; en efectivo y transferencia la boleta puede venir después.
        $validated = $request->validate([
            'request_token' => ['required', 'uuid'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:20'],
            'combo_quantities' => ['nullable', 'array'],
            'combo_quantities.*' => ['nullable', 'integer', 'min:0', 'max:20'],
            'buyer_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:300'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'voucher_number' => [in_array($method->code, ['debito', 'credito'], true) && ! app(MachineVoucher::class)->enabled() ? 'required' : 'nullable', 'string', 'max:100'],
            'receipt_number' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], [
            'voucher_number.required' => 'Ingresa el N° de voucher de la máquina.',
            'quantities.*.max' => 'Máximo 20 unidades por producto.',
            'combo_quantities.*.max' => 'Máximo 20 unidades por pack.',
        ], ['paid_at' => 'hora real del cobro']);

        $products = collect($validated['quantities'] ?? [])->map(fn ($q) => (int) $q)->filter(fn ($q) => $q > 0)->all();
        $combos = collect($validated['combo_quantities'] ?? [])->map(fn ($q) => (int) $q)->filter(fn ($q) => $q > 0)->all();
        if (! $products && ! $combos) {
            return back()->withInput()->withErrors(['items' => 'Elige al menos un producto o pack.']);
        }

        // Un doble clic o recargar la página no vende dos veces.
        if ($existing = CounterSale::where('request_token', $validated['request_token'])->first()) {
            return redirect()->route('cash.counter.index', ['dia' => $existing->paid_at->timezone(self::TZ)->toDateString()])
                ->with('status', 'Esa venta ya estaba registrada ('.$existing->code.').');
        }

        // Hora real del cobro: si se anota después (ej. se vendió a las 2 AM y
        // se registra al rato), cuenta para el día y la caja en que se cobró.
        // Recepción puede ir hasta 48 horas atrás; más atrás, administración.
        $paidAt = null;
        if (filled($validated['paid_at'] ?? null)) {
            $paidAt = Carbon::createFromFormat('Y-m-d\TH:i', $validated['paid_at'], self::TZ);
            if ($paidAt->isFuture()) {
                return back()->withInput()->withErrors(['paid_at' => 'La hora real del cobro no puede ser futura.']);
            }
            if (! $request->user()?->isAdministrador() && $paidAt->lt(now()->subHours(48))) {
                return back()->withInput()->withErrors(['paid_at' => 'Una venta de hace más de 48 horas la registra un administrador.']);
            }
        }

        // Voucher ya usado en el mes (en una reserva o en otra venta suelta):
        // se avisa antes de guardar, sin bloquear si recepción confirma.
        $voucher = (string) VoucherNumber::clean($validated['voucher_number'] ?? null);
        if ($voucher !== '' && ctype_digit($voucher) && ! $request->boolean('voucher_ok')) {
            if ($where = self::voucherInUse($voucher, ($paidAt ?? now())->copy()->timezone(self::TZ)->startOfMonth())) {
                return back()->withInput()->with('voucher_repetido', true)->withErrors(['voucher_number' => 'El voucher '.$voucher.' ya está anotado en '.$where.'. Mira el número en el voucher de la máquina: si te equivocaste, corrígelo.']);
            }
        }

        $notes = trim((string) ($validated['notes'] ?? '')) ?: null;
        // Ya se entregó pero el inventario dice que no queda: se vende igual, explicando qué pasó.
        $delivered = $request->boolean('delivered');
        if ($delivered && mb_strlen((string) $notes) < 5) {
            return back()->withInput()->withErrors(['items' => 'Escribe en la nota por qué se vende sin stock en el sistema.']);
        }
        try {
            $sale = $service->create($products, $combos, (array) $request->input('combo_choices', []), $method, [
                'request_token' => $validated['request_token'],
                'buyer_name' => trim((string) ($validated['buyer_name'] ?? '')) ?: null,
                'notes' => $notes,
                'amount' => isset($validated['amount']) ? (int) $validated['amount'] : null,
                'voucher_number' => $voucher ?: null,
                'receipt_number' => trim((string) ($validated['receipt_number'] ?? '')) ?: null,
                'paid_at' => $paidAt,
                'delivered' => $delivered,
            ], auth()->id());
        } catch (InsufficientStockException $e) {
            return back()->withInput()->withErrors(['items' => $e->getMessage()]);
        }

        if ($notice = app(MachineVoucher::class)->forCounterSale($sale->load('paymentMethod'), auth()->id())) {
            $request->session()->flash('voucher_aviso', $notice);
        }

        return redirect()->route('cash.counter.index', ['dia' => $sale->paid_at->timezone(self::TZ)->toDateString()])
            ->with('status', '✅ Venta suelta '.$sale->code.' registrada: '.$sale->itemsLabel().' · '.$method->name.' · $'.number_format($sale->amount, 0, ',', '.').'.');
    }

    public function void(Request $request, CounterSale $sale, CounterSaleService $service): RedirectResponse
    {
        $validated = $request->validate(
            ['reason' => ['required', 'string', 'min:5', 'max:300']],
            ['reason.required' => 'Escribe el motivo para anular la venta.', 'reason.min' => 'Escribe el motivo para anular la venta.'],
        );
        if ($sale->isVoided()) {
            return back()->withErrors(['void' => 'Esa venta ya estaba anulada.']);
        }
        if (! CorrectionWindow::allows($request->user(), $sale->paid_at)) {
            return back()->withErrors(['void' => 'Pasaron más de '.CorrectionWindow::HOURS.' horas: esta venta la anula un administrador.']);
        }
        $service->void($sale, $validated['reason'], auth()->id());

        return redirect()->route('cash.counter.index', ['dia' => $sale->paid_at->timezone(self::TZ)->toDateString()])
            ->with('status', 'Venta '.$sale->code.' anulada. Lo vendido volvió al inventario y ya no suma en caja ni ventas.');
    }

    /** Dónde está anotado ya ese voucher este mes ("HH-… (PLUS 307) por $…" o "la venta suelta VS-0003 por $…"), o null. */
    public static function voucherInUse(string $voucher, Carbon $monthStart, ?int $ignoreCounterSale = null): ?string
    {
        $payment = Payment::with(['booking:id,code,room_id', 'booking.room:id,name'])
            ->where('status', 'aprobado')
            ->whereNotNull('voucher_number')
            ->where('created_at', '>=', $monthStart)
            ->orderByDesc('created_at')
            ->get()
            ->first(fn (Payment $p) => VoucherNumber::number($p->voucher_number) === (int) $voucher);
        if ($payment) {
            $where = $payment->booking?->code
                ? $payment->booking->code.($payment->booking->room?->name ? ' ('.$payment->booking->room->name.')' : '')
                : 'otro pago';

            return $where.' por $'.number_format((int) $payment->amount, 0, ',', '.').' ('.$payment->created_at->timezone(self::TZ)->format('d/m H:i').')';
        }
        if (! CounterSale::tableReady()) {
            return null;
        }
        $sale = CounterSale::valid()
            ->whereNotNull('voucher_number')
            ->where('paid_at', '>=', $monthStart)
            ->when($ignoreCounterSale, fn ($q) => $q->whereKeyNot($ignoreCounterSale))
            ->orderByDesc('paid_at')
            ->get()
            ->first(fn (CounterSale $c) => VoucherNumber::number($c->voucher_number) === (int) $voucher);

        return $sale ? 'la venta suelta '.$sale->code.' por $'.number_format((int) $sale->amount, 0, ',', '.').' ('.$sale->paid_at->timezone(self::TZ)->format('d/m H:i').')' : null;
    }
}
