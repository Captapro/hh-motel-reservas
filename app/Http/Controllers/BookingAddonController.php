<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Combo;
use App\Models\Product;
use App\Models\Room;
use App\Services\Booking\AvailabilityChecker;
use App\Services\Booking\ConsumptionService;
use App\Services\Pricing\RateRuleResolver;
use App\Support\CorrectionWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingAddonController extends Controller
{
    private const CLOSED = ['CANCELADA', 'EXPIRADA', 'NO_SHOW', 'FINALIZADA'];

    public function extraHour(string $code, ConsumptionService $consumption, AvailabilityChecker $availability, RateRuleResolver $rateRules): RedirectResponse
    {
        return DB::transaction(function () use ($code, $consumption, $availability, $rateRules) {
            // La reserva se bloquea PRIMERO -- si se leyera room_id sin
            // bloquear antes de bloquear la pieza, un traslado (reschedule)
            // corriendo al mismo tiempo podía cambiar el room_id justo en el
            // medio: esto terminaba bloqueando la pieza VIEJA en vez de la
            // pieza real de la reserva, dejando el margen de aseo de la
            // pieza nueva sin protección real.
            $booking = Booking::where('code', $code)->lockForUpdate()->firstOrFail();
            Room::whereKey($booking->room_id)->lockForUpdate()->firstOrFail();

            return $this->extraHourLocked($booking, $consumption, $availability, $rateRules);
        }, 3);
    }

    private function extraHourLocked(Booking $booking, ConsumptionService $consumption, AvailabilityChecker $availability, RateRuleResolver $rateRules): RedirectResponse
    {
        $booking->load('room');

        if (in_array($booking->booking_status, self::CLOSED, true)) {
            return back()->withErrors(['booking' => 'Esta reserva ya está cerrada — no se le puede agregar más tiempo.']);
        }
        if (! $booking->checked_in_at) {
            return back()->withErrors(['booking' => 'La reserva todavía no tiene check-in — la hora adicional se vende durante la estadía.']);
        }

        $newEndsAt = $booking->ends_at->copy()->addHour();
        // isAvailable() solo pelea por otra reserva encima -- sin esto se
        // podía vender una hora que dejaba a la pieza "ocupada" en el
        // sistema después de la hora de cierre de la tarifa vigente, algo
        // que ni crear ni reprogramar una reserva permiten.
        if (! $rateRules->resolve($booking->starts_at, $newEndsAt)) {
            return back()->withErrors(['booking' => 'No se puede vender esa hora adicional porque pasa la hora de cierre.']);
        }
        if (! $availability->isAvailable($booking->room, $booking->ends_at, $newEndsAt, $booking->id)) {
            return back()->withErrors(['booking' => 'No se puede vender la hora adicional porque existe otra reserva después.']);
        }
        $rateName = $booking->extraHourRateRule()?->name ?? ($booking->rate_rule_name_snapshot ?: 'HH');
        $amount = $booking->extraHourPrice();
        // Sin precio configurado en la tarifa, vender la hora la dejaba
        // cargada a $0 sin avisar -- mejor frenar y decir dónde se configura.
        if ($amount <= 0) {
            return back()->withErrors(['booking' => 'La tarifa '.$rateName.' no tiene precio de hora adicional. Configúralo en Administración, Tarifas, y vuelve a intentar.']);
        }
        $booking->update(['ends_at' => $newEndsAt]);
        $consumption->addCustom($booking, 'Hora adicional (1 hora)', $amount, auth()->id());

        return $this->toPaymentIfOwed($booking, 'Hora adicional agregada por $'.number_format($amount, 0, ',', '.').'. Nueva salida: '.$newEndsAt->timezone('America/Santiago')->format('H:i').'.');
    }

    public function store(Request $request, string $code, ConsumptionService $consumption): RedirectResponse
    {
        $validated = $request->validate([
            'item' => ['nullable', 'string'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:20'],
            'combo_quantities' => ['nullable', 'array'],
            'combo_quantities.*' => ['nullable', 'integer', 'min:0', 'max:20'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['nullable', 'integer', 'min:1', 'max:200000'],
            // Motivo: solo lo pide el cobro sobre una reserva ya finalizada.
            'reason' => ['nullable', 'string', 'min:5', 'max:300'],
        ], [
            'quantity.max' => 'Máximo 20 unidades por línea — si son más, agrégalo en dos veces.',
            'amount.max' => 'Ese monto parece demasiado alto para un ítem de consumo — revísalo.',
        ]);
        [$type, $id] = array_pad(explode(':', $validated['item'] ?? '', 2), 2, null);
        $productQuantities = collect($validated['quantities'] ?? [])->map(fn ($q) => (int) $q)->filter(fn ($q) => $q > 0);
        $comboQuantities = collect($validated['combo_quantities'] ?? [])->map(fn ($q) => (int) $q)->filter(fn ($q) => $q > 0);
        $several = $productQuantities->isNotEmpty() || $comboQuantities->isNotEmpty();
        if (! $several && ! (($type === 'combo' || $type === 'product') && $id)) {
            $request->validate(['description' => ['required'], 'amount' => ['required']]);
        }

        try {
            return DB::transaction(function () use ($type, $id, $validated, $code, $consumption, $productQuantities, $comboQuantities, $several) {
                // Bloqueo de fila: mismo motivo que en BookingFinalizeController
                // -- si finalizar corre al mismo tiempo, uno de los dos tiene
                // que esperar al otro para que ninguno vea un estado a medio
                // actualizar.
                $booking = Booking::where('code', $code)->lockForUpdate()->firstOrFail();

                // Cobro después del cierre: pasa a veces que el cliente paga
                // algo (horas de más, un consumo) y la reserva ya se finalizó,
                // y entonces la plata quedaba en la máquina sin poder anotarse
                // en ninguna parte. Un administrador puede agregarlo con el
                // motivo escrito; el resto de los estados cerrados (cancelada,
                // expirada, no llegó) no tienen estadía que cobrar.
                $motivo = trim((string) ($validated['reason'] ?? ''));
                $cobroTrasCierre = $booking->booking_status === 'FINALIZADA'
                    && CorrectionWindow::allows(auth()->user(), $booking->starts_at)
                    && $motivo !== '';

                if (in_array($booking->booking_status, self::CLOSED, true) && ! $cobroTrasCierre) {
                    return back()->withErrors(['booking' => $booking->booking_status === 'FINALIZADA'
                        ? 'La reserva está finalizada: para agregarle un cobro hay que escribir el motivo. Pasadas '.CorrectionWindow::HOURS.' horas, solo un administrador.'
                        : 'Esta reserva ya está cerrada — no se le puede agregar más consumo.']);
                }
                if (! $booking->checked_in_at) {
                    return back()->withErrors(['booking' => 'La reserva todavía no tiene check-in — el consumo se ofrece en el check-in o durante la estadía.']);
                }

                $quantity = (int) ($validated['quantity'] ?? 1);

                if ($several) {
                    // Todo o nada: si un producto no tiene stock, no se agrega nada de este envío.
                    foreach ($comboQuantities as $comboId => $qty) {
                        $consumption->addCombo($booking, Combo::findOrFail($comboId), $qty, auth()->id(), (array) request()->input("combo_choices.$comboId", []));
                    }
                    foreach ($productQuantities as $productId => $qty) {
                        $consumption->addProduct($booking, Product::findOrFail($productId), $qty, auth()->id());
                    }
                } elseif ($type === 'combo' && $id) {
                    $consumption->addCombo($booking, Combo::findOrFail($id), $quantity, auth()->id(), (array) request()->input("combo_choices.$id", []), delivered: $cobroTrasCierre);
                } elseif ($type === 'product' && $id) {
                    $consumption->addProduct($booking, Product::findOrFail($id), $quantity, auth()->id(), delivered: $cobroTrasCierre);
                } else {
                    $consumption->addCustom($booking, $validated['description'], (int) $validated['amount'], auth()->id());
                }

                if ($cobroTrasCierre) {
                    AuditLog::record(auth()->id(), 'reserva.cobro_tras_cierre', 'Booking', $booking->id,
                        ['descripcion' => $validated['description'] ?? null, 'monto' => $validated['amount'] ?? null, 'item' => $type ? "$type:$id" : null],
                        ['motivo' => $motivo]);

                    return $this->toPaymentIfOwed($booking, 'Cobro agregado a una reserva ya finalizada. Queda registrado quién lo hizo y por qué.');
                }

                return $this->toPaymentIfOwed($booking, 'Consumo agregado.');
            }, 3);
        } catch (InsufficientStockException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }
    }

    /** Lo que se agrega durante la estadía queda por cobrar: se pasa directo a registrar ese pago. */
    private function toPaymentIfOwed(Booking $booking, string $message): RedirectResponse
    {
        if ($booking->fresh()->balanceDue() > 0) {
            return redirect()->route('payments.create', ['code' => $booking->code, 'after' => 'board'])
                ->with('status', $message.' Registra el pago.');
        }

        return redirect()->route('reservations.show', $booking->code)->with('status', $message);
    }

    /**
     * Quitar un consumo mal cargado (administración, o anfitrión dentro del plazo): por ejemplo, cervezas anotadas para
     * «cuadrar» una diferencia que en realidad era otro cobro (caso 305, 14-nov). Pide motivo,
     * devuelve al inventario lo que se había descontado y deja el antes en la bitácora. No se
     * puede si la reserva ya está cerrada, ni si lo pagado quedaría mayor que lo vendido
     * (primero hay que devolver o corregir el pago).
     */
    public function destroy(Request $request, string $code, int $addon, ConsumptionService $consumption): RedirectResponse
    {
        $validated = $request->validate(
            ['reason' => ['required', 'string', 'min:5', 'max:300'], 'replace_combo' => ['nullable', 'integer'], 'replace' => ['nullable', 'regex:/^(combo|product):\d+$/']],
            ['reason.required' => 'Escribe el motivo para quitar el consumo.', 'reason.min' => 'Escribe el motivo para quitar el consumo.'],
        );

        try {
            return $this->destroyLocked($code, $addon, $validated, $consumption);
        } catch (InsufficientStockException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }
    }

    private function destroyLocked(string $code, int $addon, array $validated, ConsumptionService $consumption): RedirectResponse
    {
        return DB::transaction(function () use ($code, $addon, $validated, $consumption) {
            $booking = Booking::where('code', $code)->lockForUpdate()->firstOrFail();
            $line = $booking->addons()->whereKey($addon)->firstOrFail();

            if (! CorrectionWindow::allows(auth()->user(), $booking->starts_at)) {
                return back()->withErrors(['booking' => 'Pasaron más de '.CorrectionWindow::HOURS.' horas: este consumo lo corrige un administrador.']);
            }
            // Una venta finalizada sí se puede regularizar.
            if (in_array($booking->booking_status, self::CLOSED, true) && $booking->booking_status !== 'FINALIZADA') {
                return back()->withErrors(['booking' => 'Esta reserva ya está cerrada — el consumo no se puede quitar desde aquí.']);
            }
            // Primero se quita la línea mal cargada (y vuelve al inventario lo que ya había salido): así el
            // reemplazo no choca con el stock que esa misma línea estaba ocupando.
            $wasDeducted = (bool) $line->stock_deducted_at;
            if ($wasDeducted) {
                foreach ($line->stockNeeds() as $productId => $units) {
                    Product::whereKey($productId)->lockForUpdate()->first()?->increment('stock', $units);
                }
            }
            AuditLog::record(auth()->id(), 'reserva.consumo_quitado', 'Booking', $booking->id, $line->only(['id', 'description', 'quantity', 'amount', 'product_id', 'combo_id', 'components', 'stock_deducted_at']), ['motivo' => $validated['reason']]);
            $description = $line->description;
            $line->delete();

            // «Reemplazar por»: el cliente sí compró algo (ej. un pack) y se cargó otra cosa. Se agrega lo
            // correcto en el mismo paso, así el pago ya hecho queda respaldado y no choca con el sobrepago.
            $replacement = null;
            [$type, $id] = array_pad(explode(':', $validated['replace'] ?? ''), 2, null);
            if (! empty($validated['replace_combo'])) {
                [$type, $id] = ['combo', $validated['replace_combo']];
            }
            if ($type === 'combo') {
                $replacement = $consumption->addCombo($booking, Combo::where('is_active', true)->findOrFail($id), 1, auth()->id(), delivered: true);
            } elseif ($type === 'product') {
                $replacement = $consumption->addProduct($booking, Product::where('is_active', true)->findOrFail($id), 1, auth()->id(), delivered: true);
            }
            // Lanzar (no `return`) deshace todo: el quitado, el stock devuelto y el reemplazo.
            if ($booking->fresh()->paidAmount() > (int) $booking->price_final + (int) $booking->addonsTotal()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['booking' => 'Ese consumo ya está pagado: al quitarlo quedaría un sobrepago. Anula o devuelve el cobro primero, o elige «Reemplazar por» lo que sí compró.']);
            }
            // Sin esto una venta podía quedar «parcialmente pagada» y salirse de las ventas del tablero.
            app(\App\Services\Booking\PaymentService::class)->recalculateStatus($booking->fresh());

            $message = 'Consumo quitado: '.$description.'.'.($replacement ? ' Se cargó en su lugar: '.$replacement->description.'.' : '').($wasDeducted ? ' Se devolvió al inventario.' : '');

            // Con reemplazo puede quedar una diferencia por cobrar: se pasa directo a anotarla.
            return $replacement
                ? $this->toPaymentIfOwed($booking, $message)
                : redirect()->route('reservations.show', $booking->code)->with('status', $message);
        });
    }
}
