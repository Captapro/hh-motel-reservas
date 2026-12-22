<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Booking\PaymentService;
use App\Support\CorrectionWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Anular un cobro MAL ANOTADO en recepción: no devuelve plata, solo borra el
 * registro equivocado (queda con su motivo). Los pagos en línea no se anulan
 * así: esos se devuelven, y lo hace un administrador. Si la máquina sí cobró,
 * el cobro vuelve a aparecer «sin registrar» para anotarlo donde corresponde.
 */
class PaymentEntryVoidController extends Controller
{
    public function store(Request $request, string $code, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $booking = Booking::where('code', $code)->firstOrFail();
        abort_unless($payment->booking_id === $booking->id, 404);
        $validated = $request->validate(
            ['reason' => ['required', 'string', 'min:5', 'max:300']],
            ['reason.required' => 'Escribe el motivo para anular el cobro.', 'reason.min' => 'Escribe el motivo para anular el cobro.'],
        );
        if (! CorrectionWindow::allows($request->user(), $payment->created_at)) {
            return back()->withErrors(['booking' => 'Pasaron más de '.CorrectionWindow::HOURS.' horas: este cobro lo corrige un administrador.']);
        }
        if ($payment->mercadoPagoOperation() || $booking->quote_id) {
            return back()->withErrors(['booking' => 'Es un pago en línea: no se anula, un administrador lo devuelve.']);
        }
        if ($booking->activeStoreCredit()) {
            return back()->withErrors(['booking' => 'Este pago respalda un código de saldo a favor: primero hay que anular el código.']);
        }

        $voided = DB::transaction(function () use ($booking, $payment, $validated, $payments) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'aprobado') {
                return false;
            }
            $locked->update(['status' => 'reembolsado']);
            $payments->recalculateStatus($booking->fresh());
            AuditLog::record(auth()->id(), 'pago.anular_registro', 'Booking', $booking->id,
                $locked->only(['id', 'amount', 'payment_method_id', 'voucher_number', 'receipt_number']) + ['status' => 'aprobado'],
                ['motivo' => $validated['reason']]);

            return true;
        });

        return $voided
            ? back()->with('status', 'Cobro de $'.number_format($payment->amount, 0, ',', '.').' anulado. Ya no suma en caja ni ventas.')
            : back()->withErrors(['booking' => 'Este pago ya no está vigente.']);
    }
}
