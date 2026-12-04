<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Quote;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Response;

class BookingPassController extends Controller
{
    private function pdf(string $token)
    {
        $booking = Booking::with(['room.category', 'customer', 'payments', 'addons'])->where('pass_token', $token)->first();
        // El aviso de un evento manda el token de la cotización: no hay pase, se abre la cotización.
        if (! $booking) {
            $quote = Quote::where('token', $token)->firstOrFail();
            abort(redirect()->route('quotes.show', $quote->token));
        }
        // Grupo cotizado: un solo PDF con el pase de cada Playroom.
        $group = $booking->quote_id
            ? Booking::with(['room.category', 'customer', 'payments', 'addons'])->where('quote_id', $booking->quote_id)
                ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA', 'NO_SHOW'])->orderBy('id')->get()
            : collect();
        $bookings = $group->contains('id', $booking->id) ? $group : collect([$booking]);

        // Antes esto era un "▣ ▦ ▣" decorativo, no un QR de verdad -- ahora
        // codifica la ficha interna de la reserva, para que recepción la
        // escanee con /reservas/escanear y la identifique al toque, sin
        // buscarla a mano.
        $passes = $bookings->map(fn (Booking $b) => [
            'booking' => $b,
            'paid' => $b->paidAmount(),
            'balance' => $b->balanceDue(),
            'qrDataUri' => (new Builder(
                writer: new PngWriter,
                data: route('bookings.validate', $b->code),
                size: 220,
                margin: 0,
            ))->build()->getDataUri(),
        ]);

        return Pdf::loadView('reservations.pass-pdf', [
            'passes' => $passes,
            'logo' => public_path('images/hh-logo-wide.png'),
        ])->setPaper([0, 0, 396, 720], 'portrait');
    }

    public function preview(string $token): Response
    {
        return $this->pdf($token)->stream('pase.pdf');
    }

    public function download(string $token): Response
    {
        return $this->pdf($token)->download('pase.pdf');
    }
}
