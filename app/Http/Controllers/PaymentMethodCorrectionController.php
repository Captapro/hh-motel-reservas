<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentMethodCorrectionController extends Controller
{
    /**
     * Corregir con qué se pagó un cobro ya registrado (30-nov), según la máquina o el banco:
     * - el monto completo: cambia el medio (y el voucher) del mismo pago;
     * - una parte: esa parte pasa a un pago nuevo con el otro medio, misma fecha y hora.
     * El total cobrado de la reserva no cambia. Solo administrador; queda en auditoría.
     * Ej.: $43.920 anotados en efectivo, pero $7.920 pasaron por la máquina (voucher 269).
     */
    public function update(Request $request, string $code, Payment $payment): RedirectResponse
    {
        abort_unless($payment->booking && $payment->booking->code === $code && $payment->status === 'aprobado', 404);
        $methods = PaymentMethod::whereIn('code', ['efectivo', 'transferencia', 'debito', 'credito'])->pluck('id', 'code');
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.(int) $payment->amount],
            'payment_method' => ['required', 'in:'.$methods->keys()->implode(',')],
            'voucher_number' => ['nullable', 'string', 'max:30'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [], ['amount' => 'monto', 'payment_method' => 'medio de pago', 'reason' => 'motivo']);

        $methodId = (int) $methods[$validated['payment_method']];
        $voucher = filled($validated['voucher_number'] ?? null) ? trim($validated['voucher_number']) : null;
        $amount = (int) $validated['amount'];
        $whole = $amount === (int) $payment->amount;
        if ($whole && $methodId === (int) $payment->payment_method_id && $voucher === $payment->voucher_number) {
            return back()->withErrors(['booking' => 'No hay nada que cambiar: el pago ya tiene ese medio y ese voucher.']);
        }

        $before = $payment->only(['amount', 'payment_method_id', 'voucher_number']);
        $new = DB::transaction(function () use ($payment, $whole, $amount, $methodId, $voucher, $validated) {
            if ($whole) {
                $payment->update(['payment_method_id' => $methodId, 'voucher_number' => $voucher]);

                return null;
            }
            $payment->update(['amount' => (int) $payment->amount - $amount]);
            // Sin eventos: no es un cobro nuevo y no debe avisar a los administradores.
            return Payment::withoutEvents(function () use ($payment, $amount, $methodId, $voucher, $validated) {
                $split = new Payment([
                    'booking_id' => $payment->booking_id,
                    'payment_method_id' => $methodId,
                    'amount' => $amount,
                    'status' => 'aprobado',
                    'voucher_number' => $voucher,
                    'registered_by' => auth()->id(),
                    'notes' => 'Separado del pago #'.$payment->id.': '.$validated['reason'],
                ]);
                $split->created_at = $payment->created_at;
                $split->save();

                return $split;
            });
        });

        AuditLog::record(auth()->id(), 'pago.medio', 'Payment', $payment->id,
            $before + ['reason' => $validated['reason']],
            $payment->fresh()->only(['amount', 'payment_method_id', 'voucher_number']) + ($new ? ['nuevo_pago' => $new->id, 'nuevo_monto' => $amount, 'nuevo_medio' => $methodId, 'nuevo_voucher' => $voucher] : []));

        $label = ['efectivo' => 'efectivo', 'transferencia' => 'transferencia', 'debito' => 'débito', 'credito' => 'crédito'][$validated['payment_method']];

        return back()->with('status', $whole
            ? 'Medio del pago corregido a '.$label.'.'
            : '$'.number_format($amount, 0, ',', '.').' pasaron a un pago aparte con '.$label.($voucher ? ' (voucher '.$voucher.')' : '').'.');
    }
}
