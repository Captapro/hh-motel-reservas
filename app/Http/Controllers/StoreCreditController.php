<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\StoreCredit;
use App\Services\Credits\StoreCreditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoreCreditController extends Controller
{
    /** Reserva cancelada y pagada → código de saldo a favor por lo pagado. */
    public function store(string $code, StoreCreditService $credits): RedirectResponse
    {
        $booking = Booking::where('code', $code)->firstOrFail();
        $credit = $credits->issue($booking, auth()->id());

        return redirect()->route('reservations.show', $booking->code)
            ->with('status', 'Código '.$credit->code.' creado por $'.number_format($credit->amount, 0, ',', '.').', vigente hasta el '.$credit->expires_at->timezone('America/Santiago')->format('d/m/Y').'. Envíaselo al cliente con el botón de WhatsApp.');
    }

    /** Recepción usa un código en una reserva que tiene saldo pendiente. */
    public function apply(Request $request, string $code, StoreCreditService $credits): RedirectResponse
    {
        $validated = $request->validate(['credit_code' => ['required', 'string', 'max:20']], [], ['credit_code' => 'código']);
        $booking = Booking::where('code', $code)->firstOrFail();
        $use = $credits->apply($validated['credit_code'], $booking, 'recepcion', auth()->id());
        $booking->refresh();
        $due = $booking->balanceDue();

        return redirect()->route('reservations.show', $booking->code)
            ->with('status', 'Saldo a favor aplicado: $'.number_format($use->amount, 0, ',', '.').'.'
                .($due > 0 ? ' Falta cobrar $'.number_format($due, 0, ',', '.').'.' : ' La reserva quedó pagada.')
                .($use->storeCredit->balance > 0 ? ' Al código le quedan $'.number_format($use->storeCredit->balance, 0, ',', '.').'.' : ''));
    }

    public function void(Request $request, StoreCredit $credit, StoreCreditService $credits): RedirectResponse
    {
        $validated = $request->validate(['void_reason' => ['required', 'string', 'max:255']], [], ['void_reason' => 'motivo']);
        $credits->void($credit, $validated['void_reason'], auth()->id());

        return redirect()->route('reservations.show', $credit->sourceBooking->code)
            ->with('status', 'Código '.$credit->code.' anulado. Si corresponde, ahora puedes devolver el pago.');
    }
}
