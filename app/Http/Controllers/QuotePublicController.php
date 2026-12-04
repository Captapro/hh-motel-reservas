<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Quote;
use App\Services\Payments\MercadoPagoClient;
use App\Services\Payments\MercadoPagoPayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/** La cotización que ve el cliente (sin sesión; se entra con el token del link). */
class QuotePublicController extends Controller
{
    public function show(Request $request, string $token, MercadoPagoClient $mp, MercadoPagoPayments $payments): View
    {
        $quote = Quote::where('token', $token)->firstOrFail();

        // Al volver de Mercado Pago no se espera el aviso: se consulta el pago y se registra.
        if ($request->query('mp') && $mp->enabled()) {
            try {
                foreach ($mp->paymentsFor($quote->code) as $payment) {
                    $payments->record($payment);
                }
            } catch (Throwable $e) {
                Log::warning('Mercado Pago: no se pudo revisar la cotización', ['cotizacion' => $quote->code, 'error' => $e->getMessage()]);
            }
        }
        Booking::releaseExpired();
        $quote->load('customer', 'bookings.room.category', 'bookings.room.furniture', 'bookings.addons', 'bookings.payments');

        return view('quotes.show', [
            'quote' => $quote,
            'state' => $quote->state(),
            'canPay' => $mp->enabled() && $quote->state() === 'pendiente',
            'returned' => $request->query('mp'),
        ]);
    }

    public function pay(string $token, MercadoPagoClient $mp): RedirectResponse
    {
        Booking::releaseExpired();
        $quote = Quote::with('customer', 'bookings.addons', 'bookings.payments', 'counterSale')->where('token', $token)->firstOrFail();
        $back = redirect()->route('quotes.show', $quote->token);

        if (! $mp->enabled() || $quote->state() !== 'pendiente') {
            return $back;
        }

        try {
            return redirect()->away($mp->quoteCheckoutUrl($quote, $quote->due()));
        } catch (Throwable $e) {
            Log::warning('Mercado Pago: no se pudo abrir el cobro', ['cotizacion' => $quote->code, 'error' => $e->getMessage()]);

            return $back->with('warning', 'No pudimos abrir el pago en este momento. Intenta de nuevo en unos minutos.');
        }
    }
}
