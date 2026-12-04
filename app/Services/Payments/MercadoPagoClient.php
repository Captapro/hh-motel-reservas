<?php

namespace App\Services\Payments;

use App\Models\Booking;
use App\Models\Quote;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente mínimo de la API de Mercado Pago (Checkout Pro): abrir el cobro de
 * una reserva, leer un pago, buscar los pagos de una reserva y devolverlos.
 */
class MercadoPagoClient
{
    private const BASE = 'https://api.mercadopago.com';

    public function enabled(): bool
    {
        return filled(config('services.mercadopago.access_token'));
    }

    private function http(): PendingRequest
    {
        // trim: una clave pegada en Render con un salto de línea al final hacía fallar todos los cobros.
        return Http::withToken(trim((string) config('services.mercadopago.access_token')))->acceptJson()->timeout(15);
    }

    /** Abre el cobro por el saldo de la reserva y devuelve la dirección de pago. */
    public function checkoutUrl(Booking $booking, int $amount): string
    {
        $isHttps = str_starts_with(url('/'), 'https://');
        $back = fn (string $result) => route('catalog.booked', ['token' => $booking->pass_token, 'mp' => $result]);

        $payload = [
            'items' => [[
                'id' => $booking->code,
                'title' => 'Reserva HH Motel '.$booking->code,
                'description' => ($booking->room?->name ?? 'Playroom').' · '.$booking->starts_at->timezone('America/Santiago')->format('d/m/Y H:i'),
                'quantity' => 1,
                'currency_id' => 'CLP',
                'unit_price' => $amount,
            ]],
            'external_reference' => $booking->code,
            'statement_descriptor' => 'HH MOTEL',
            // Solo aprobado o rechazado: nada de pagos "en proceso" que dejen la reserva en el aire.
            'binary_mode' => true,
            'back_urls' => ['success' => $back('ok'), 'pending' => $back('pendiente'), 'failure' => $back('fallo')],
        ];
        if ($isHttps) {
            $payload['auto_return'] = 'approved';
            $payload['notification_url'] = route('webhooks.mercadopago');
        }
        if ($booking->customer?->email) {
            $payload['payer'] = ['email' => $booking->customer->email];
        }
        // El cobro vence junto con la retención de la habitación.
        if ($booking->expires_at && $booking->expires_at->isFuture()) {
            $payload['expires'] = true;
            $payload['expiration_date_to'] = $booking->expires_at->copy()->setTimezone('America/Santiago')->format('Y-m-d\TH:i:s.vP');
        }

        $response = $this->http()->post(self::BASE.'/checkout/preferences', $payload);
        if (! $response->successful() || ! $response->json('init_point')) {
            throw new RuntimeException('Mercado Pago no abrió el cobro (HTTP '.$response->status().').');
        }

        return (string) $response->json('init_point');
    }

    /** Un solo cobro por todas las reservas de una cotización; la referencia es el código COT-. */
    public function quoteCheckoutUrl(Quote $quote, int $amount): string
    {
        $back = fn (string $result) => route('quotes.show', ['token' => $quote->token, 'mp' => $result]);
        $payload = [
            'items' => [[
                'id' => $quote->code,
                'title' => 'Cotización HH Motel '.$quote->code,
                'description' => $quote->bookings->count() ? $quote->bookings->count().' Playroom(s)' : 'Evento',
                'quantity' => 1,
                'currency_id' => 'CLP',
                'unit_price' => $amount,
            ]],
            'external_reference' => $quote->code,
            'statement_descriptor' => 'HH MOTEL',
            'binary_mode' => true,
            'back_urls' => ['success' => $back('ok'), 'pending' => $back('pendiente'), 'failure' => $back('fallo')],
        ];
        if (str_starts_with(url('/'), 'https://')) {
            $payload['auto_return'] = 'approved';
            $payload['notification_url'] = route('webhooks.mercadopago');
        }
        if ($quote->customer?->email) {
            $payload['payer'] = ['email' => $quote->customer->email];
        }
        if ($quote->expires_at->isFuture()) {
            $payload['expires'] = true;
            $payload['expiration_date_to'] = $quote->expires_at->copy()->setTimezone('America/Santiago')->format('Y-m-d\TH:i:s.vP');
        }

        $response = $this->http()->post(self::BASE.'/checkout/preferences', $payload);
        if (! $response->successful() || ! $response->json('init_point')) {
            throw new RuntimeException('Mercado Pago no abrió el cobro (HTTP '.$response->status().').');
        }

        return (string) $response->json('init_point');
    }

    /** Datos reales de un pago, leídos directo de Mercado Pago (nunca se confía en lo que trae el aviso). */
    public function payment(string $id): array
    {
        $response = $this->http()->get(self::BASE.'/v1/payments/'.urlencode($id));
        if (! $response->successful()) {
            throw new RuntimeException('No se pudo leer el pago '.$id.' en Mercado Pago (HTTP '.$response->status().').');
        }

        return $response->json();
    }

    /**
     * Pagos de una reserva buscados por su código (external_reference), del
     * más nuevo al más viejo. Respaldo por si el aviso de Mercado Pago no llegó.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paymentsFor(string $code): array
    {
        return $this->searchPayments(['external_reference' => $code, 'sort' => 'date_created', 'criteria' => 'desc']);
    }

    /**
     * Búsqueda de pagos de la cuenta (GET /v1/payments/search).
     *
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public function searchPayments(array $query): array
    {
        $response = $this->http()->get(self::BASE.'/v1/payments/search', $query);
        if (! $response->successful()) {
            throw new RuntimeException('No se pudieron buscar pagos en Mercado Pago (HTTP '.$response->status().').');
        }

        return (array) $response->json('results', []);
    }

    /** Devolución total del pago. */
    /**
     * Devuelve un pago completo o, con $amount, solo esa parte. La clave de
     * idempotencia identifica cada devolución para que un reintento no la repita.
     */
    public function refund(string $paymentId, ?int $amount = null, ?string $idempotencyKey = null): array
    {
        $response = $this->http()->withHeaders(['X-Idempotency-Key' => $idempotencyKey ?? 'hh-refund-'.$paymentId])
            ->post(self::BASE.'/v1/payments/'.urlencode($paymentId).'/refunds', $amount !== null ? ['amount' => $amount] : []);
        if (! $response->successful()) {
            throw new RuntimeException('Mercado Pago no aceptó la devolución: '.($response->json('message') ?: 'HTTP '.$response->status()));
        }

        return $response->json();
    }
}
