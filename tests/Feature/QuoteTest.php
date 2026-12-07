<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CounterSale;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\QuoteDraft;
use App\Models\RateRule;
use App\Models\RateRulePrice;
use App\Models\RateRuleWindow;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Models\User;
use App\Services\Payments\MercadoPagoPayments;
use App\Services\Payments\MercadoPagoReconciler;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cotización de grupo: retiene varios Playrooms, se paga por el total con un
 * link y el cobro se reparte en un pago por reserva.
 */
class QuoteTest extends TestCase
{
    /** @var array<int, Room> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-01 12:00'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        // Todo el esquema real; las pocas migraciones propias de Postgres (restricciones) se saltan en sqlite.
        foreach (glob(database_path('migrations/*.php')) as $file) {
            try {
                (require $file)->up();
            } catch (QueryException) {
            }
        }

        $category = RoomCategory::create(['name' => 'GO', 'display_order' => 1, 'base_capacity' => 2, 'max_capacity' => 4]);
        foreach (['101', '102', '103'] as $number) {
            $this->rooms[] = Room::create(['room_category_id' => $category->id, 'name' => 'GO '.$number, 'operational_status' => 'activa']);
        }
        $rule = RateRule::create(['name' => 'HH', 'is_active' => true, 'extra_person_price' => 5000]);
        foreach (range(0, 6) as $weekday) {
            RateRuleWindow::create(['rate_rule_id' => $rule->id, 'weekday' => $weekday, 'start_time' => '10:00:00', 'end_time' => '03:00:00', 'wraps_midnight' => true]);
        }
        RateRulePrice::create(['rate_rule_id' => $rule->id, 'room_category_id' => $category->id, 'duration_minutes' => 180, 'price' => 20000]);

        $this->actingAs(User::factory()->create(['role' => 'administrador']));
    }

    protected function tearDown(): void
    {
        // El modelo recuerda si la tabla existe: sin esto contagia a las pruebas siguientes.
        CounterSale::forgetTableCheck();
        parent::tearDown();
    }

    private function createQuote(array $extra = []): Quote
    {
        [$a, $b, $c] = array_column(array_map(fn (Room $r) => ['id' => $r->id], $this->rooms), 'id');
        $this->post(route('admin.quotes.store'), $extra + [
            'date' => '2026-10-05', 'time' => '20:00', 'duration' => 180,
            'first_name' => 'Grupo', 'last_name' => 'Prueba', 'phone' => '911112222', 'hold_hours' => 24,
            'rooms' => [$a, $b, $c], 'guests' => [$a => 2, $b => 3, $c => 4],
        ])->assertSessionHasNoErrors();

        return Quote::with('bookings', 'customer')->latest('id')->firstOrFail();
    }

    private function approved(Quote $quote, int $amount, int $id = 900): array
    {
        return ['id' => $id, 'status' => 'approved', 'transaction_amount' => $amount, 'external_reference' => $quote->code,
            'date_approved' => now()->toIso8601String(), 'payment_type_id' => 'credit_card'];
    }

    public function test_it_holds_every_playroom_and_adds_the_extra_people(): void
    {
        $quote = $this->createQuote();

        $this->assertSame('COT-0001', $quote->code);
        $this->assertSame([20000, 25000, 30000], $quote->bookings->pluck('price_final')->all());
        $this->assertSame(75000, $quote->total());
        $this->assertSame(['PENDIENTE_PAGO'], $quote->bookings->pluck('booking_status')->unique()->all());
        $this->assertEquals(now()->addHours(24)->timestamp, $quote->expires_at->timestamp);

        $this->get(route('admin.quotes.index'))->assertOk()->assertSee('COT-0001')->assertSee('Copiar link');
        $this->get(route('admin.quotes.index', ['date' => '2026-10-06', 'time' => '20:00', 'duration' => 180]))
            ->assertOk()->assertSee('GO 101')->assertSee('Crear cotización');

        auth()->logout();
        $this->get(route('quotes.show', $quote->token))->assertOk()->assertSee('$75.000')->assertSee('Playroom GO 103');
    }

    public function test_a_coupon_discounts_every_playroom_of_the_quote(): void
    {
        \App\Models\Coupon::create(['code' => 'DALMORE15', 'internal_name' => 'Dalmore', 'is_active' => true, 'discount_type' => 'percentage', 'discount_value' => 15]);

        $quote = $this->createQuote(['coupon_code' => 'dalmore15', 'internal_notes' => 'Convenio Dalmore']);

        $this->assertSame([17000, 21250, 25500], $quote->bookings->pluck('price_final')->all());
        $this->assertSame(63750, $quote->total());
        $this->assertSame('Convenio Dalmore', $quote->internal_notes);

        $this->post(route('admin.quotes.store'), [
            'date' => '2026-10-06', 'time' => '20:00', 'duration' => 180, 'first_name' => 'Otro', 'phone' => '933334444', 'hold_hours' => 24,
            'rooms' => [$this->rooms[0]->id], 'guests' => [$this->rooms[0]->id => 2], 'coupon_code' => 'NOEXISTE',
        ])->assertSessionHasErrors('rooms');
        $this->assertSame(1, Quote::count());
    }

    public function test_notes_can_be_edited_after_the_quote_is_created(): void
    {
        $quote = $this->createQuote();

        $this->put(route('admin.quotes.notes', $quote), ['notes' => 'Gracias por elegirnos', 'internal_notes' => 'Autorizó Nestor'])->assertSessionHasNoErrors();

        $quote->refresh();
        $this->assertSame('Gracias por elegirnos', $quote->notes);
        $this->assertSame('Autorizó Nestor', $quote->internal_notes);
        auth()->logout();
        $this->get(route('quotes.show', $quote->token))->assertSee('Gracias por elegirnos')->assertDontSee('Autorizó Nestor');
    }

    public function test_the_whatsapp_message_has_the_amount_discount_and_pay_link(): void
    {
        \App\Models\Coupon::create(['code' => 'DALMORE15', 'internal_name' => 'Dalmore', 'is_active' => true, 'discount_type' => 'percentage', 'discount_value' => 15]);
        $quote = $this->createQuote(['coupon_code' => 'DALMORE15']);

        $message = $quote->whatsappMessage(route('quotes.show', $quote->token));

        $this->assertStringContainsString('Hola Grupo', $message);
        $this->assertStringContainsString('COT-0001', $message);
        $this->assertStringContainsString('Horario: de 20:00 a 23:00 (3 h)', $message);
        $this->assertStringContainsString('Total a pagar: $63.750', $message);
        $this->assertStringContainsString('Descuento aplicado: $11.250', $message);
        $this->assertStringContainsString(route('quotes.show', $quote->token), $message);
        $this->get(route('admin.quotes.index'))->assertOk()->assertSee('Ver / editar mensaje')->assertSee('Copiar mensaje');
    }

    public function test_annulled_quotes_are_hidden_from_the_list_unless_asked(): void
    {
        $quote = $this->createQuote();
        $this->get(route('admin.quotes.index'))->assertSee('COT-0001')->assertSee('hasta 23:00 · 3 h');

        $this->post(route('admin.quotes.reopen', $quote))->assertRedirect();

        $this->get(route('admin.quotes.index'))->assertDontSee('<td>COT-0001</td>', false)->assertSee('Ver 1 anuladas');
        $this->get(route('admin.quotes.index', ['anuladas' => 1]))->assertSee('<td>COT-0001</td>', false);
    }

    public function test_modifying_a_quote_keeps_its_code_and_link(): void
    {
        $quote = $this->createQuote();
        $token = $quote->token;
        $this->post(route('admin.quotes.reopen', $quote))->assertRedirect();
        $draft = \App\Models\QuoteDraft::latest('id')->firstOrFail();
        $this->assertSame($quote->id, $draft->data['replaces']);

        $this->post(route('admin.quotes.store'), [
            'draft_id' => $draft->id, 'date' => '2026-10-05', 'time' => '20:00', 'duration' => 180, 'first_name' => 'Grupo', 'phone' => '911112222', 'hold_hours' => 24,
            'rooms' => [$this->rooms[0]->id], 'guests' => [$this->rooms[0]->id => 2],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Quote::count());
        $fresh = $quote->fresh()->load('bookings');
        $this->assertSame($token, $fresh->token);
        $this->assertNull($fresh->annulled_at);
        $this->assertSame(1, $fresh->bookings->count());
        $this->assertSame(180, $fresh->durationMinutes());
        $this->assertSame($this->rooms[0]->id, $fresh->bookings->first()->room_id);
        $this->assertSame('pendiente', $fresh->state());
        auth()->logout();
        $this->get(route('quotes.show', $token))->assertSee('20:00 a 23:00')->assertSee('· 3 h');
    }

    public function test_an_annulled_quote_can_be_deleted_but_a_pending_one_cannot(): void
    {
        $quote = $this->createQuote();
        $this->delete(route('admin.quotes.forget', $quote))->assertSessionHasErrors('quote');
        $this->assertSame(1, Quote::count());

        $this->delete(route('admin.quotes.destroy', $quote));
        $this->delete(route('admin.quotes.forget', $quote))->assertSessionHasNoErrors();

        $this->assertSame(0, Quote::count());
        $this->assertSame(3, \App\Models\Booking::count());
    }

    public function test_the_preview_shows_the_discounted_total_without_creating_anything(): void
    {
        \App\Models\Coupon::create(['code' => 'DALMORE15', 'internal_name' => 'Dalmore', 'is_active' => true, 'discount_type' => 'percentage', 'discount_value' => 15]);

        $this->post(route('admin.quotes.preview'), [
            'date' => '2026-10-05', 'time' => '20:00', 'duration' => 180, 'first_name' => 'Grupo', 'phone' => '911112222',
            'rooms' => [$this->rooms[0]->id], 'guests' => [$this->rooms[0]->id => 2], 'coupon_code' => 'DALMORE15', 'notes' => 'Gracias por elegirnos',
        ])->assertOk()->assertSee('Vista previa')->assertSee('Playroom GO 101')->assertSee('$17.000')->assertSee('Gracias por elegirnos');

        $this->post(route('admin.quotes.preview'), [
            'date' => '2026-10-05', 'time' => '20:00', 'duration' => 180,
            'rooms' => [$this->rooms[0]->id], 'coupon_code' => 'NOEXISTE',
        ])->assertOk()->assertSee('no existe');

        $this->assertSame(0, Quote::count());
        $this->assertSame(0, \App\Models\Booking::count());
    }

    public function test_if_one_playroom_is_taken_nothing_is_held(): void
    {
        $this->createQuote(['rooms' => [$this->rooms[2]->id]]);

        $ids = array_map(fn (Room $r) => $r->id, $this->rooms);
        $this->post(route('admin.quotes.store'), [
            'date' => '2026-10-05', 'time' => '20:00', 'duration' => 180, 'first_name' => 'Otro', 'phone' => '933334444',
            'hold_hours' => 24, 'rooms' => $ids, 'guests' => array_fill_keys($ids, 2),
        ])->assertSessionHasErrors('rooms');

        $this->assertSame(1, Quote::count());
        $this->assertSame(1, Booking::count());
    }

    public function test_one_payment_is_split_between_the_bookings_only_once(): void
    {
        $quote = $this->createQuote();
        $payments = app(MercadoPagoPayments::class);

        $this->assertSame('registrado', $payments->record($this->approved($quote, 75000)));
        $this->assertSame('ya_registrado', $payments->record($this->approved($quote, 75000)));

        $this->assertSame([20000, 25000, 30000], Payment::orderBy('id')->pluck('amount')->all());
        $this->assertSame(['MP-900', 'MP-900-G2', 'MP-900-G3'], Payment::orderBy('id')->pluck('external_id')->all());
        $this->assertSame(['CONFIRMADA'], Booking::pluck('booking_status')->unique()->all());
        $this->assertSame('pagada', $quote->fresh()->state());

        $this->assertSame('devuelto', $payments->record(['status' => 'refunded'] + $this->approved($quote, 75000)));
        $this->assertSame(0, Payment::where('status', 'aprobado')->count());
    }

    public function test_the_pay_link_charges_the_total_and_stops_when_it_expires(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $quote = $this->createQuote();
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['init_point' => 'https://mp.test/pagar'])]);

        $this->get(route('quotes.pay', $quote->token))->assertRedirect('https://mp.test/pagar');
        Http::assertSent(fn ($request) => $request['external_reference'] === $quote->code && $request['items'][0]['unit_price'] === 75000);

        $this->travel(25)->hours();
        Cache::flush();
        Http::fake(['api.mercadopago.com/v1/payments/search*' => Http::response(['results' => []])]);
        app(MercadoPagoReconciler::class)->checkExpiring();
        Booking::releaseExpired();

        $this->assertSame(['EXPIRADA'], Booking::pluck('booking_status')->unique()->all());
        $this->get(route('quotes.pay', $quote->token))->assertRedirect(route('quotes.show', $quote->token));
    }

    public function test_the_mercado_pago_page_counts_the_group_charge_as_an_online_booking(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $quote = $this->createQuote();
        $charge = $this->approved($quote, 75000);
        app(MercadoPagoPayments::class)->record($charge);
        Http::fake(['api.mercadopago.com/*' => Http::response(['results' => [$charge]])]);
        Cache::flush();

        $data = $this->get(route('admin.mercadopago.index', ['mes' => '2026-10']))->assertOk()->viewData('data');

        $this->assertSame('Reserva online', $data['rows'][0]['channel']);
        $this->assertTrue($data['rows'][0]['in_system']);
        $this->assertSame(75000, $data['totals']['gross']);
        $this->assertCount(0, $data['missing_in_mp']);
    }

    public function test_annulling_frees_the_playrooms_but_not_after_paying(): void
    {
        $quote = $this->createQuote();
        $this->delete(route('admin.quotes.destroy', $quote))->assertSessionHasNoErrors();
        $this->assertSame(['CANCELADA'], Booking::pluck('booking_status')->unique()->all());
        $this->assertSame('anulada', $quote->fresh()->state());

        $paid = $this->createQuote();
        app(MercadoPagoPayments::class)->record($this->approved($paid, 75000, 901));
        $this->delete(route('admin.quotes.destroy', $paid))->assertSessionHasErrors('quote');
    }

    public function test_a_draft_holds_nothing_and_becomes_a_quote_that_can_be_reopened(): void
    {
        $id = $this->rooms[0]->id;
        $form = ['date' => '2026-10-05', 'time' => '20:00', 'duration' => 180, 'rooms' => [$id], 'guests' => [$id => 3]];

        $this->post(route('admin.quotes.store'), $form + ['action' => 'draft'])->assertSessionHasNoErrors();
        $draft = QuoteDraft::firstOrFail();
        $this->assertSame(0, Booking::count());
        $this->get(route('admin.quotes.index', ['draft' => $draft->id]))->assertOk()->assertSee('Borradores sin enviar')->assertSee('Guardar borrador');

        $this->post(route('admin.quotes.store'), $form + ['draft_id' => $draft->id, 'first_name' => 'Grupo', 'phone' => '911112222',
            'hold_hours' => 24, 'notes' => 'Nota de prueba', 'instructions' => "Traer cédula\nLlegar a la hora"])->assertSessionHasNoErrors();
        $this->assertSame(0, QuoteDraft::count());
        $quote = Quote::firstOrFail();
        $this->get(route('quotes.show', $quote->token))->assertOk()->assertSee('Nota de prueba')->assertSee('Llegar a la hora')->assertSee('hh-logo-wide.png');

        $this->post(route('admin.quotes.reopen', $quote))->assertSessionHasNoErrors();
        $this->assertSame('anulada', $quote->fresh()->state());
        $this->assertSame([$id], QuoteDraft::firstOrFail()->data['rooms']);
        $this->assertSame('20:00', QuoteDraft::firstOrFail()->data['time']);
    }

    public function test_it_says_why_a_playroom_is_not_offered(): void
    {
        $this->rooms[1]->update(['operational_status' => 'mantencion']);

        $this->get(route('admin.quotes.index', ['date' => '2026-10-05', 'time' => '20:00', 'duration' => 180]))
            ->assertOk()->assertSee('GO 102: fuera de servicio');
    }

    public function test_the_contact_can_be_corrected_without_remaking_the_quote(): void
    {
        $quote = $this->createQuote();
        $this->put(route('admin.quotes.contact', $quote), ['first_name' => 'Camila', 'last_name' => 'Rojas', 'phone' => '955556666', 'email' => 'camila@example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Camila Rojas', 'camila@example.com'], [$quote->customer->fresh()->name, $quote->customer->fresh()->email]);
        $this->assertSame($quote->token, $quote->fresh()->token);
        $this->get(route('quotes.show', $quote->token))->assertSee('Camila Rojas')->assertSee('camila@example.com');

        // El mismo teléfono en otra cotización actualiza la ficha con lo recién escrito.
        $this->createQuote(['first_name' => 'Camila', 'last_name' => 'Soto', 'phone' => '955556666', 'date' => '2026-10-08']);
        $this->assertSame('Camila Soto', $quote->customer->fresh()->name);
        $this->assertSame('camila@example.com', $quote->customer->fresh()->email);
    }

    public function test_only_an_administrator_can_quote(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'recepcion']))->get(route('admin.quotes.index'))->assertRedirect();
        $this->assertSame(0, Quote::count());
    }

    public function test_an_event_without_playrooms_is_paid_as_a_counter_sale(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token', 'services.ghl.webhook_confirmada' => 'https://ghl.test/confirmada']);
        Http::fake([
            'ghl.test/*' => Http::response(),
            'api.mercadopago.com/checkout/preferences' => Http::response(['init_point' => 'https://mp.test/pagar']),
        ]);
        $quote = $this->createQuote(['rooms' => [], 'guests' => [], 'items' => [
            ['description' => 'Arriendo 3er piso Sur', 'quantity' => 1, 'unit_price' => 150000],
            ['description' => 'Botella', 'quantity' => 2, 'unit_price' => 10000],
            ['description' => '', 'quantity' => 1, 'unit_price' => ''],
        ]]);

        $this->assertSame([170000, 'pendiente', 0], [$quote->total(), $quote->state(), Booking::count()]);
        $this->get(route('admin.quotes.index'))->assertOk()->assertSee('Arriendo 3er piso Sur');
        $this->get(route('quotes.show', $quote->token))->assertOk()->assertSee('$170.000')->assertSee('2 × $10.000')->assertDontSee('Playrooms guardados');
        $this->get(route('quotes.pay', $quote->token))->assertRedirect('https://mp.test/pagar');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'preferences') && $r['items'][0]['unit_price'] === 170000 && $r['items'][0]['description'] === 'Evento');

        $payments = app(MercadoPagoPayments::class);
        $this->assertSame('registrado', $payments->record($this->approved($quote, 170000)));
        $this->assertSame('ya_registrado', $payments->record($this->approved($quote, 170000)));
        $this->assertSame([1, 170000], [CounterSale::count(), CounterSale::first()->amount]);
        $this->assertSame('pagada', $quote->fresh()->state());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ghl.test') && $r['codigo'] === 'COT-0001' && $r['total'] === '$170.000' && $r['token'] === $quote->token);
        $this->get(route('bookings.pass.preview', $quote->token))->assertRedirect(route('quotes.show', $quote->token));
        $this->getJson(route('rooms.pass_scans'))->assertOk()->assertJsonFragment(['code' => 'COT-0001', 'room' => 'Evento']);
        $this->delete(route('admin.quotes.destroy', $quote))->assertSessionHasErrors('quote');

        Cache::flush();
        Http::fake(['api.mercadopago.com/*' => Http::response(['results' => [$this->approved($quote, 170000)]])]);
        $data = $this->get(route('admin.mercadopago.index', ['mes' => '2026-10']))->assertOk()->viewData('data');
        $this->assertSame(['Reserva online', true], [$data['rows'][0]['channel'], (bool) $data['rows'][0]['in_system']]);
        $this->assertCount(0, $data['missing_in_mp']);

        $this->assertSame('devuelto', $payments->record(['status' => 'refunded'] + $this->approved($quote, 170000)));
        $this->assertSame('anulada', $quote->fresh()->state());
    }

    public function test_free_lines_are_charged_with_the_playrooms_and_everyone_gets_the_full_confirmation(): void
    {
        config(['services.ghl.webhook_confirmada' => 'https://ghl.test/confirmada']);
        Http::fake(['ghl.test/*' => Http::response()]);
        $quote = $this->createQuote(['items' => [['description' => 'Decoración', 'quantity' => 1, 'unit_price' => 30000]]]);

        $this->assertSame(105000, $quote->total());
        $this->get(route('quotes.show', $quote->token))->assertOk()->assertSee('Decoración')->assertSee('$105.000')->assertDontSee('Consumos y extras');

        $this->assertSame('registrado', app(MercadoPagoPayments::class)->record($this->approved($quote, 105000)));
        $this->assertSame('pagada', $quote->fresh()->state());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ghl.test') && $r['total'] === '$105.000' && $r['saldo'] === '$0'
            && $r['habitacion'] === 'GO 101, GO 102 y GO 103' && $r['personas'] === '9');
        Http::assertSentCount(1);

        $token = $quote->bookings->first()->pass_token;
        $this->get(route('quotes.show', $quote->token))->assertSee('Tus pases')->assertSee(route('bookings.pass.preview', $token));
        $this->get(route('bookings.pass.preview', $token))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('catalog.booked', $token))->assertRedirect(route('quotes.show', $quote->token));
    }

    public function test_an_empty_quote_is_rejected_and_an_event_can_be_reopened(): void
    {
        $this->post(route('admin.quotes.store'), ['date' => '2026-10-05', 'time' => '20:00', 'duration' => 180,
            'first_name' => 'Grupo', 'phone' => '911112222', 'hold_hours' => 24])->assertSessionHasErrors('rooms');
        $quote = $this->createQuote(['rooms' => [], 'guests' => [], 'items' => [['description' => 'Evento', 'quantity' => 1, 'unit_price' => 50000]]]);

        $this->post(route('admin.quotes.reopen', $quote))->assertSessionHasNoErrors();
        $this->assertSame('anulada', $quote->fresh()->state());
        $this->assertSame('Evento', QuoteDraft::firstOrFail()->data['items'][0]['description']);
        $this->get(route('admin.quotes.index', ['draft' => QuoteDraft::firstOrFail()->id]))->assertOk()->assertSee('value="50000"', false);
    }
}
