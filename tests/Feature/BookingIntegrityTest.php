<?php

namespace Tests\Feature;

use App\Exceptions\InvalidCouponException;
use App\Exceptions\RoomNotAvailableException;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\BookingCancelController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\RoomBoardController;
use App\Http\Middleware\ApplyHostView;
use App\Http\Middleware\CaptureAttribution;
use App\Models\AttentionRequest;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\BookingGuest;
use App\Models\CashMovement;
use App\Models\Combo;
use App\Models\CoreExtra;
use App\Models\Coupon;
use App\Models\CouponProof;
use App\Models\CouponRedemption;
use App\Models\Customer;
use App\Models\GuestReview;
use App\Models\HistoricalGuest;
use App\Models\HistoricalSale;
use App\Models\LateArrivalSetting;
use App\Models\OperationalSetting;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\RateRule;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Models\ShiftNote;
use App\Models\Staff;
use App\Models\TrackingData;
use App\Models\UpsellImpression;
use App\Models\UpsellOffer;
use App\Models\User;
use App\Services\Booking\AseoReportService;
use App\Services\Booking\AvailabilityChecker;
use App\Services\Booking\BookingAllocationService;
use App\Services\Booking\BookingService;
use App\Services\Booking\ConsumptionService;
use App\Services\Booking\CouponProofs;
use App\Services\Booking\PaymentService;
use App\Services\Booking\RoomBoardService;
use App\Services\Customers\NameSuggestions;
use App\Services\Historical\HistoricalCustomerAnalysis;
use App\Services\Historical\HistoricalSalesImporter;
use App\Services\Integrations\CustomerActivityTags;
use App\Services\Integrations\GhlAbandonedBookings;
use App\Services\Integrations\GhlBookingSync;
use App\Services\Integrations\GhlClient;
use App\Services\Integrations\GhlMarketingConsent;
use App\Services\Integrations\GhlOpportunitySync;
use App\Services\Integrations\GhlReviewRequests;
use App\Services\Marketing\Attribution;
use App\Services\Marketing\MetaConversions;
use App\Services\Payments\MercadoPagoClient;
use App\Services\Payments\MercadoPagoHistory;
use App\Services\Payments\MercadoPagoPayments;
use App\Services\Pricing\CatalogPriceQuote;
use App\Services\Pricing\CouponValidator;
use App\Services\Rooms\RoomClosingLog;
use App\Services\Sales\WeekdayAverages;
use App\Support\GuestLine;
use App\Support\Rut;
use App\Support\SalesProjection;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PaysBookings;
use Tests\TestCase;

class BookingIntegrityTest extends TestCase
{
    use PaysBookings;

    private Room $room;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->travelTo(Carbon::parse('2026-10-01 12:00'));
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_08_18_120001_add_role_to_users_table.php',
            '2026_10_23_210000_allow_soporte_role_on_users.php',
            '2026_08_18_120002_create_room_categories_table.php',
            '2026_08_18_120003_create_rooms_table.php',
            '2026_08_18_120004_create_rate_rules_table.php',
            '2026_08_18_120005_create_rate_rule_windows_table.php',
            '2026_12_06_120000_create_closing_extensions_table.php',
            '2026_08_18_120006_create_rate_rule_prices_table.php',
            '2026_08_18_120007_create_calendar_overrides_table.php',
            '2026_08_18_120008_create_coupons_table.php',
            '2026_08_18_120009_create_coupon_rooms_table.php',
            '2026_08_18_120010_create_customers_table.php',
            '2026_09_11_090000_add_identity_fields_to_customers_table.php',
            '2026_09_16_010000_create_staff_and_shifts_tables.php',
            '2026_11_04_150000_create_staff_notices_tables.php',
            '2026_08_26_120001_add_aseo_override_to_rooms_table.php',
            '2026_08_26_140001_add_aseo_started_to_rooms_table.php',
            '2026_09_22_004138_add_aseo_report_to_rooms_table.php',
            '2026_08_18_120011_create_bookings_table.php',
            '2026_10_26_030000_add_origin_to_bookings_table.php',
            '2026_10_26_200000_add_short_stay_to_bookings_table.php',
            '2026_10_26_210000_create_short_stay_settings_table.php',
            '2026_10_26_220000_create_late_arrival_settings_table.php',
            '2026_10_28_120000_add_abandon_notices_to_bookings.php',
            '2026_10_28_130000_add_privacy_consent_to_customers.php',
            '2026_10_28_140000_create_historical_sales_tables.php',
            '2026_10_28_150000_create_core_extras_table.php',
            '2026_08_18_120012_create_coupon_redemptions_table.php',
            '2026_08_18_120013_create_booking_guests_table.php',
            '2026_08_18_120014_create_booking_addons_table.php',
            '2026_11_10_150000_add_stock_deducted_at_to_booking_addons.php',
            '2026_08_18_120015_create_payment_methods_table.php',
            '2026_08_18_120016_create_payments_table.php',
            '2026_12_10_150000_create_store_credits.php',
            '2026_08_18_120017_create_refunds_table.php',
            '2026_08_18_120018_create_audit_logs_table.php',
            '2026_08_19_090001_create_products_table.php',
            '2026_08_19_090002_add_product_id_to_booking_addons_table.php',
            '2026_08_19_180001_add_checkin_checkout_to_bookings_table.php',
            '2026_08_20_110001_create_combos_table.php',
            '2026_08_20_110002_add_combo_id_to_booking_addons_table.php',
            '2026_09_10_130000_add_auto_apply_offers_to_coupons.php',
            '2026_09_10_140000_create_upsell_offers_table.php',
            '2026_09_11_090001_add_min_age_to_coupons_table.php',
            '2026_09_15_233000_add_voucher_receipt_to_payments.php',
            '2026_09_16_000000_add_included_extra_guests_to_coupons.php',
            '2026_09_16_040000_add_wing_to_rooms.php',
            '2026_09_16_040100_create_operational_settings_table.php',
            '2026_09_17_002913_add_floor_toggles_to_operational_settings.php',
            '2026_09_21_135116_split_floor_toggles_by_wing_in_operational_settings.php',
            '2026_09_28_120000_add_pass_token_to_bookings_table.php',
            '2026_09_29_100000_add_request_token_to_payments.php',
            '2026_10_04_130000_add_max_capacity_to_room_categories.php',
            '2026_08_18_120020_create_tracking_data_table.php',
            '2026_11_03_000000_add_marketing_tracking.php',
            '2026_11_11_140000_add_ghl_sync_failure_to_bookings.php',
            '2026_11_11_170000_add_checkout_regularized_to_bookings.php',
            '2026_11_16_100000_add_heard_from_to_bookings_table.php',
            '2026_11_16_120000_add_upsell_offer_id_to_booking_addons.php',
            '2026_11_30_150000_create_upsell_impressions_table.php',
            '2026_11_03_100000_add_room_closing_log_and_booked_ends.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $category = RoomCategory::create(['name' => 'GO', 'base_capacity' => 2, 'is_active' => true]);
        $this->room = Room::create(['name' => 'GO 101', 'room_category_id' => $category->id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        $this->customer = Customer::create(['name' => 'Cliente de prueba', 'phone_e164' => '+56911111111', 'document_type' => 'rut', 'rut' => '11111111-1', 'nationality' => 'Chilena']);
        $rate = RateRule::create(['name' => 'HH', 'is_active' => true, 'extra_person_price' => 10000]);
        $rate->windows()->create(['weekday' => 1, 'start_time' => '00:00:00', 'end_time' => '00:00:00', 'wraps_midnight' => true]);
        $rate->prices()->create(['room_category_id' => $category->id, 'duration_minutes' => 60, 'price' => 20000]);
        $this->mock(GhlBookingSync::class, fn ($mock) => $mock->shouldReceive('sync')->andReturnNull());
    }

    private function booking(array $overrides = []): Booking
    {
        return app(BookingService::class)->create(array_merge([
            'room' => $this->room, 'customer' => $this->customer, 'starts_at' => Carbon::parse('2026-10-05 12:00'),
            'duration_minutes' => 60, 'guests_count' => 2,
        ], $overrides));
    }

    private function offer(array $overrides = []): Coupon
    {
        return Coupon::create(array_merge(['internal_name' => 'Oferta prueba', 'auto_apply' => true, 'is_active' => true, 'discount_type' => 'percentage', 'discount_value' => 20], $overrides));
    }

    public function test_modifying_after_a_room_change_does_not_charge_the_difference_twice(): void
    {
        $max = RoomCategory::create(['name' => 'MAX', 'base_capacity' => 2, 'is_active' => true]);
        $target = Room::create(['name' => 'MAX 201', 'room_category_id' => $max->id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        RateRule::firstOrFail()->prices()->create(['room_category_id' => $max->id, 'duration_minutes' => 60, 'price' => 30000]);
        $booking = $this->booking();
        $moved = app(BookingAllocationService::class)->changeRoom($booking, $target, 10000, null, auth()->id(), 'prefiere otra pieza');

        $moved = app(BookingService::class)->reschedule($moved, [
            'room' => $target, 'starts_at' => $moved->starts_at->copy()->addMinutes(10), 'duration_minutes' => 60, 'guests_count' => 2,
        ]);

        $this->assertSame(20000, (int) $moved->price_final);
        $this->assertSame(10000, (int) $moved->addons()->sum('amount'));
    }

    public function test_a_forgotten_discount_code_can_be_applied_to_an_open_booking(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));
        Coupon::create(['code' => 'MORNING ESCAPE', 'internal_name' => 'Morning', 'is_active' => true, 'discount_type' => 'percentage', 'discount_value' => 20,
            'allowed_time_start' => '10:30:00', 'allowed_time_end' => '13:00:00']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:40')]);
        $original = (int) $booking->price_original;

        $this->post(route('bookings.coupon.apply', $booking->code), ['coupon_code' => 'morning escape'])->assertRedirect(route('reservations.show', $booking->code));
        $booking->refresh();
        $this->assertSame((int) round($original * 0.2), (int) $booking->discount_amount);
        $this->assertSame($original - (int) $booking->discount_amount, (int) $booking->price_final);
        $this->assertSame(1, CouponRedemption::where('booking_id', $booking->id)->count());

        // No se acumula una segunda promoción, y fuera de horario no aplica.
        $this->post(route('bookings.coupon.apply', $booking->code), ['coupon_code' => 'MORNING ESCAPE'])->assertSessionHasErrors('coupon_code');
        $late = $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00')]);
        $this->post(route('bookings.coupon.apply', $late->code), ['coupon_code' => 'MORNING ESCAPE'])->assertSessionHasErrors('coupon_code');
        $this->assertSame(0, (int) $late->fresh()->discount_amount);
    }

    public function test_a_new_catalog_booking_alerts_the_board_for_twenty_minutes_but_reception_bookings_do_not(): void
    {
        Cache::flush();
        $online = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00'), 'created_by' => null]);
        $this->booking(['starts_at' => Carbon::parse('2026-11-09 12:00'), 'created_by' => auth()->id()]);

        $this->getJson(route('rooms.pass_scans'))->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['type' => 'nueva', 'id' => 'nueva:'.$online->code, 'customer' => 'Cliente de prueba', 'paid' => false, 'amount' => 20000]);

        $this->travel(21)->minutes();
        $this->getJson(route('rooms.pass_scans'))->assertExactJson([]);
    }

    public function test_pass_qr_verifies_on_the_phone_and_alerts_the_desktop_which_then_goes_to_what_is_pending(): void
    {
        Cache::flush();
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00'), 'created_by' => auth()->id()]);

        // Celular: solo verifica el pase, no pide hacer nada ahí.
        $this->get(route('bookings.validate', $booking->code))
            ->assertOk()->assertSee('Pase válido')->assertSee('No necesitas hacer nada en el celular');
        // El computador de recepción recibe el aviso.
        $this->getJson(route('rooms.pass_scans'))->assertOk()->assertJsonFragment(['code' => $booking->code]);

        // Desde el aviso: con saldo, primero cobrar, y el pago lleva al check-in completo.
        $go = route('bookings.validate', ['code' => $booking->code, 'ir' => 1]);
        $this->get($go)->assertRedirect(route('payments.create', ['code' => $booking->code, 'after' => 'pase']));
        $this->getJson(route('rooms.pass_scans'))->assertExactJson([]);
        $this->post(route('payments.store', $booking->code), [
            'payment_method_id' => $method->id, 'amount' => $booking->balanceDue(), 'request_token' => (string) Str::uuid(),
            'receipt_number' => '1', 'after' => 'pase',
        ])->assertRedirect(route('bookings.checkin.show', $booking->code));

        // Sin saldo: directo al check-in. Con check-in hecho: el pase ya no es válido y va a la ficha.
        $this->get($go)->assertRedirect(route('bookings.checkin.show', $booking->code));
        $booking->update(['checked_in_at' => now(), 'booking_status' => 'CHECK_IN']);
        $this->get($go)->assertRedirect(route('reservations.show', $booking->code));
        $this->get(route('bookings.validate', $booking->code))->assertOk()->assertSee('Pase no válido');
        $this->getJson(route('rooms.pass_scans'))->assertExactJson([]);
    }

    public function test_online_booking_asks_mercado_pago_before_expiring_and_records_a_payment_that_never_got_notified(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $paid = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $unpaid = $this->booking(['starts_at' => Carbon::parse('2026-10-05 15:00')]);
        foreach ([$paid, $unpaid] as $b) {
            $this->assertSame('catalogo', $b->origin);
            $b->update(['booking_status' => 'PENDIENTE_PAGO', 'expires_at' => now()->subMinute()]);
        }
        Http::fake([
            'api.mercadopago.com/v1/payments/search*' => fn ($request) => Http::response(['results' => $request['external_reference'] === $paid->code
                ? [['id' => 555, 'external_reference' => $paid->code, 'status' => 'approved', 'transaction_amount' => $paid->balanceDue()]]
                : []]),
            '*' => Http::response([], 200),
        ]);

        // Sin revisar a Mercado Pago (p. ej. al cargar el tablero) no se vence ninguna del catálogo.
        $this->assertSame(0, Booking::releaseExpired());

        $this->artisan('app:reservas-expirar')->assertSuccessful();

        $this->assertSame('CONFIRMADA', $paid->fresh()->booking_status);
        $this->assertSame(0, $paid->fresh()->balanceDue());
        $this->assertDatabaseHas('payments', ['booking_id' => $paid->id, 'external_id' => 'MP-555', 'status' => 'aprobado']);
        $this->assertSame('EXPIRADA', $unpaid->fresh()->booking_status);
    }

    public function test_mercado_pago_history_crosses_the_account_with_the_system(): void
    {
        Cache::flush();
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $registered = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $lost = $this->booking(['starts_at' => Carbon::parse('2026-10-05 15:00')]);
        $mpMethod = PaymentMethod::create(['code' => 'mercado_pago', 'name' => 'Mercado Pago', 'requires_external_id' => true]);
        $debito = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        Payment::create(['booking_id' => $registered->id, 'payment_method_id' => $mpMethod->id, 'amount' => 20000, 'status' => 'aprobado', 'external_id' => 'MP-101']);
        Payment::create(['booking_id' => $registered->id, 'payment_method_id' => $debito->id, 'amount' => 7000, 'status' => 'aprobado', 'external_id' => 'REC-1', 'voucher_number' => '07']);
        Http::fake(['api.mercadopago.com/v1/payments/search*' => Http::response(['results' => [
            ['id' => 101, 'status' => 'approved', 'external_reference' => $registered->code, 'transaction_amount' => 20000, 'payment_type_id' => 'credit_card', 'date_approved' => '2026-10-01T10:00:00.000-03:00', 'fee_details' => [['amount' => 700]], 'transaction_details' => ['net_received_amount' => 19300]],
            ['id' => 102, 'status' => 'approved', 'external_reference' => $lost->code, 'transaction_amount' => 20000, 'payment_type_id' => 'debit_card', 'date_approved' => '2026-10-01T11:00:00.000-03:00'],
            ['id' => 103, 'status' => 'approved', 'authorization_code' => '012345', 'external_reference' => 'Venta presencial', 'transaction_amount' => 7000, 'payment_type_id' => 'debit_card', 'point_of_interaction' => ['type' => 'POINT'], 'date_approved' => '2026-10-01T11:50:00.000-03:00'],
            // Mismo monto pero otra hora (más de 20 min): no se cruza con el mismo pago de caja.
            ['id' => 106, 'status' => 'approved', 'external_reference' => 'Venta presencial', 'transaction_amount' => 7000, 'payment_type_id' => 'debit_card', 'point_of_interaction' => ['type' => 'POINT'], 'date_approved' => '2026-10-01T09:00:00.000-03:00'],
            ['id' => 105, 'status' => 'refunded', 'external_reference' => 'HH-20260901-00009', 'transaction_amount' => 250, 'date_created' => '2026-10-01T08:00:00.000-03:00'],
            ['id' => 104, 'status' => 'rejected', 'transaction_amount' => 5000, 'date_created' => '2026-10-01T09:00:00.000-03:00'],
        ]])]);

        $data = $this->get(route('admin.mercadopago.index', ['mes' => '2026-10']))->assertOk()
            ->assertSee('Faltan en el sistema')->assertSee($lost->code)->viewData('data');

        $this->assertSame(54000, $data['totals']['gross']);
        $this->assertSame(40000, $data['totals']['online']);
        $this->assertSame(14000, $data['totals']['point']);
        $this->assertSame(1, $data['totals']['missing']);
        $this->assertTrue($data['rows']->firstWhere('id', '102')['missing']);
        $this->assertTrue($data['rows']->firstWhere('id', '101')['in_system']);
        // Sin elegir día, el detalle es el de hoy; abajo, el resumen por día con máquina vs caja.
        $this->assertCount(6, $data['rows']);
        $this->assertSame(['count' => 6, 'gross' => 54000, 'machine' => 14000, 'system' => 7000], collect($data['days']->first())->only(['count', 'gross', 'machine', 'system'])->all());

        $this->assertSame('Máquina (Point)', $data['rows']->firstWhere('id', '103')['channel']);
        // La máquina se cruza con el pago de tarjeta de caja por monto y hora, y muestra el correlativo del motel.
        $this->assertTrue($data['rows']->firstWhere('id', '103')['in_system']);
        $this->assertSame('07', $data['rows']->firstWhere('id', '103')['voucher']);
        $this->assertSame($registered->code, $data['rows']->firstWhere('id', '103')['booking']->code);
        $this->assertFalse($data['rows']->firstWhere('id', '106')['in_system']);
        // Correlativo de la máquina en el mes, como el voucher interno: 106 (09:00) es el 01, 103 (11:50) el 02.
        $this->assertSame('01', $data['rows']->firstWhere('id', '106')['correlative']);
        $this->assertSame('02', $data['rows']->firstWhere('id', '103')['correlative']);
        $this->assertNull($data['rows']->firstWhere('id', '101')['correlative']);
        $this->assertSame('Reserva online', $data['rows']->firstWhere('id', '105')['channel']);
        $this->assertTrue($data['rows']->firstWhere('id', '105')['deleted_booking']);

        // Filtro por día: el detalle se acota, los totales siguen siendo del mes.
        $other = $this->get(route('admin.mercadopago.index', ['mes' => '2026-10', 'dia' => '2026-10-02']))->assertOk()->viewData('data');
        $this->assertCount(0, $other['rows']);
        $this->assertSame(54000, $other['totals']['gross']);

        // Sin credencial: avisa en vez de romperse. Anfitrión no entra.
        config(['services.mercadopago.access_token' => null]);
        $this->get(route('admin.mercadopago.index'))->assertOk()->assertSee('no está conectado');
        $this->actingAs(User::factory()->create(['role' => 'recepcion']))->get(route('admin.mercadopago.index'))->assertForbidden();
    }

    public function test_an_overpayment_is_only_recorded_with_a_reason_and_leaves_the_difference_logged(): void
    {
        $efectivo = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $total = $booking->balanceDue();
        $pay = fn (array $extra = []) => $this->post(route('payments.store', $booking->code), [
            'payment_method_id' => $efectivo->id, 'amount' => $total + 4000, 'request_token' => (string) Str::uuid(), 'receipt_number' => 'B9',
        ] + $extra);

        // Sin marcar nada: se rechaza y se ofrece registrarlo igual.
        $pay()->assertSessionHasErrors('amount')->assertSessionHas('overpay_offer');
        $this->assertSame(0, $booking->payments()->count());

        // Marcado pero sin motivo: tampoco.
        $pay(['overpay' => 1])->assertSessionHasErrors('overpay_reason');
        $this->assertSame(0, $booking->payments()->count());

        // Con motivo: queda el pago completo y la diferencia en el historial.
        $pay(['overpay' => 1, 'overpay_reason' => 'Se cobró sin el descuento'])->assertSessionHasNoErrors();
        $this->assertSame($total + 4000, $booking->fresh()->paidAmount());
        $this->assertSame('PAGADA', $booking->fresh()->payment_status);
        $log = AuditLog::where('action', 'pago.cobro_de_mas')->first();
        $this->assertSame(4000, $log->new_value['diferencia'] ?? null);
    }

    public function test_cancelling_or_rescheduling_warns_the_customer_only_when_reception_ticks_the_box(): void
    {
        config(['services.ghl.webhook_cancelada' => 'https://services.leadconnectorhq.com/hooks/cancelada', 'services.ghl.webhook_modificada' => 'https://services.leadconnectorhq.com/hooks/modificada']);
        Http::fake(['services.leadconnectorhq.com/*' => Http::response(['ok' => true])]);
        $this->customer->update(['phone_e164' => '+56911112222']);
        $this->travelTo(Carbon::parse('2026-11-02 09:00'));

        // Modificar sin marcar la casilla: no se avisa; marcándola, sí, con lo de antes y lo de ahora.
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $form = ['room_id' => $this->room->id, 'date' => '2026-11-02', 'time_hour' => 14, 'time_minute' => 0, 'duration_minutes' => 60, 'guests_count' => 2];
        $this->put(route('reservations.update', $booking->code), $form)->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $this->put(route('reservations.update', $booking->code), ['time_hour' => 16, 'notify_customer' => 1] + $form)->assertSessionHas('status');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/hooks/modificada') && $r['codigo'] === $booking->code
            && str_contains($r['fecha_hora_anterior'], '14:00') && str_contains($r['fecha_ffecha_hora'] ?? $r['fecha_hora'], '16:00'));

        // Cancelar: sin casilla no avisa; con casilla avisa, sin el motivo interno.
        $this->post(route('bookings.cancel', $booking->code), ['reason' => 'Motivo interno'])->assertRedirect();
        Http::assertSentCount(1);
        $other = $this->booking(['starts_at' => Carbon::parse('2026-11-02 20:00')]);
        $this->post(route('bookings.cancel', $other->code), ['reason' => 'Motivo interno', 'notify_customer' => 1])->assertRedirect();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/hooks/cancelada') && $r['codigo'] === $other->code && ! str_contains(json_encode($r->data()), 'Motivo interno'));

        // Presencial: el cliente está en recepción, no se avisa aunque se marque.
        $walkIn = $this->booking(['starts_at' => Carbon::parse('2026-11-02 22:00'), 'walk_in' => true]);
        $this->post(route('bookings.cancel', $walkIn->code), ['notify_customer' => 1])->assertRedirect();
        Http::assertSentCount(2);
    }

    public function test_split_payment_returns_to_the_form_with_the_rest_before_check_in(): void
    {
        $debito = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $efectivo = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $total = $booking->balanceDue();

        // Primera parte con débito: vuelve al formulario con lo que falta, sin error.
        $this->post(route('payments.store', $booking->code), [
            'payment_method_id' => $debito->id, 'amount' => $total - 5000, 'request_token' => (string) Str::uuid(),
            'voucher_number' => 'V1', 'after' => 'checkin',
        ])->assertRedirect(route('payments.create', ['code' => $booking->code, 'after' => 'checkin']))
            ->assertSessionHasNoErrors()->assertSessionHas('split');

        $this->get(route('payments.create', ['code' => $booking->code, 'after' => 'checkin']))
            ->assertOk()->assertSee('Falta $5.000')->assertSee('value="5000"', false);

        // El resto en efectivo: ahora sí pasa al check-in.
        $this->post(route('payments.store', $booking->code), [
            'payment_method_id' => $efectivo->id, 'amount' => 5000, 'request_token' => (string) Str::uuid(),
            'receipt_number' => 'B1', 'after' => 'checkin',
        ])->assertRedirect(route('bookings.checkin.show', ['code' => $booking->code, 'flujo' => 'ingreso']));

        $this->assertSame(0, $booking->fresh()->balanceDue());
        $this->assertSame(2, $booking->payments()->count());

        // Ingreso presencial: con todo listo entra solo; si falta un acompañante, se detiene a pedirlo.
        $express = route('bookings.checkin.show', ['code' => $booking->code, 'flujo' => 'ingreso']);
        $this->get($express)->assertOk()->assertDontSee('id="auto-checkin"', false);
        BookingGuest::create(['booking_id' => $booking->id, 'name' => 'Luz Prueba']);
        $this->get($express)->assertOk()->assertSee('id="auto-checkin"', false);
        $this->get(route('bookings.checkin.show', $booking->code))->assertOk()->assertDontSee('id="auto-checkin"', false);
    }

    public function test_credential_qr_opens_the_camera_on_a_phone_with_a_rounds_session(): void
    {
        (require database_path('migrations/2026_10_31_150000_create_coupon_proofs_table.php'))->up();
        Coupon::create(['code' => 'ESTUDIANTE', 'internal_name' => 'Estudiante', 'is_active' => true, 'discount_type' => 'percentage',
            'discount_value' => 20, 'requires_verification' => true]);
        $student = $this->booking(['coupon_code' => 'ESTUDIANTE', 'guests_count' => 1]);
        $link = URL::temporarySignedRoute('coupon_proof.phone', now()->addHour(), ['code' => $student->code]);
        $host = User::factory()->create(['role' => 'recepcion']);
        $this->actingAs($host)->withSession([\App\Http\Middleware\RestrictRondaSession::SESSION_KEY => true]);

        $this->get($link)->assertOk();
        $this->post($link, ['photo' => UploadedFile::fake()->image('credencial.jpg', 800, 500)])->assertRedirect($link);
        $this->assertSame(1, CouponProof::where('booking_id', $student->id)->count());
    }

    public function test_student_coupon_needs_a_photo_of_the_credential_or_is_removed_before_check_in(): void
    {
        (require database_path('migrations/2026_10_31_150000_create_coupon_proofs_table.php'))->up();
        Coupon::create(['code' => 'ESTUDIANTE', 'internal_name' => 'Estudiante', 'is_active' => true, 'discount_type' => 'percentage',
            'discount_value' => 20, 'requires_verification' => true, 'verification_note' => 'Credencial de estudiante vigente']);
        $student = $this->booking(['coupon_code' => 'ESTUDIANTE', 'guests_count' => 1]);
        $this->assertSame(4000, $student->discount_amount);

        // Sin foto: el check-in muestra el QR y no deja pasar.
        $this->payRoom($student)->get(route('bookings.checkin.show', $student->code))
            ->assertOk()->assertSee('Credencial de estudiante vigente')->assertSee(route('bookings.coupon_proof.qr', $student->code));
        $this->post(route('bookings.checkin', $student->code))->assertSessionHasErrors('booking');
        $this->assertNull($student->fresh()->checked_in_at);

        // El celular sube la foto: queda guardada comprimida y el check-in pasa.
        $this->getJson(route('bookings.coupon_proof.status', $student->code))->assertExactJson(['ok' => false]);
        $this->post(route('bookings.coupon_proof.store', $student->code), ['photo' => UploadedFile::fake()->image('credencial.jpg', 800, 500)])
            ->assertRedirect(route('bookings.coupon_proof.create', $student->code));
        $this->getJson(route('bookings.coupon_proof.status', $student->code))->assertExactJson(['ok' => true]);
        $this->get(route('bookings.coupon_proof.show', $student->code))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->post(route('bookings.checkin', $student->code))->assertSessionHasNoErrors();
        $this->assertNotNull($student->fresh()->checked_in_at);

        // Otra reserva sin credencial: se quita el cupón y hay que cobrar la diferencia.
        $other = $this->booking(['coupon_code' => 'ESTUDIANTE', 'guests_count' => 1, 'starts_at' => Carbon::parse('2026-10-05 15:00')]);
        $this->payRoom($other)->post(route('bookings.coupon_proof.remove', $other->code))
            ->assertRedirect(route('payments.create', ['code' => $other->code, 'after' => 'pase']))->assertSessionHas('split');
        $other->refresh();
        $this->assertNull($other->coupon_id);
        $this->assertSame(0, $other->discount_amount);
        $this->assertSame(4000, $other->roomBalanceDue());
        $this->assertDatabaseMissing('coupon_redemptions', ['booking_id' => $other->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'cupon.quitado_sin_respaldo', 'entity_id' => $other->id]);

        // Las fotos se borran solas a los 30 días.
        $this->travel(31)->days();
        $this->assertSame(1, app(CouponProofs::class)->prune());
    }

    public function test_administrator_can_skip_the_coupon_photo_once_but_reception_cannot(): void
    {
        (require database_path('migrations/2026_10_31_150000_create_coupon_proofs_table.php'))->up();
        Coupon::create(['code' => 'ESTUDIANTE', 'internal_name' => 'Estudiante', 'is_active' => true, 'discount_type' => 'percentage',
            'discount_value' => 20, 'requires_verification' => true, 'verification_note' => 'Credencial de estudiante vigente']);
        $student = $this->booking(['coupon_code' => 'ESTUDIANTE', 'guests_count' => 1]);
        $this->payRoom($student);

        $this->actingAs(User::factory()->create(['role' => 'recepcion']))
            ->post(route('bookings.checkin', $student->code), ['skip_coupon_proof' => 1])->assertSessionHasErrors('booking');
        $this->assertNull($student->fresh()->checked_in_at);

        $this->actingAs(User::factory()->create(['role' => 'administrador']))
            ->post(route('bookings.checkin', $student->code), ['skip_coupon_proof' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull($student->fresh()->checked_in_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.check_in_sin_documento', 'entity_id' => $student->id]);
    }

    public function test_administrator_can_set_the_real_arrival_time_at_check_in(): void
    {
        $booking = $this->booking(['guests_count' => 1]);
        $this->payRoom($booking);
        Carbon::setTestNow(Carbon::parse('2026-10-05 12:40'));

        // Recepción no puede indicar la hora: se ignora y entra "ahora".
        $this->actingAs(User::factory()->create(['role' => 'recepcion']))
            ->post(route('bookings.checkin', $booking->code), ['real_arrival' => '08:30']);
        $this->assertEqualsWithDelta(Carbon::parse('2026-10-05 12:40')->timestamp, $booking->fresh()->checked_in_at->timestamp, 1);
    }

    public function test_check_in_with_more_people_than_booked_charges_the_extra_person(): void
    {
        $booking = $this->booking(['guests_count' => 2]); // GO base 2: 20000
        $this->payRoom($booking);
        Carbon::setTestNow(Carbon::parse('2026-10-05 12:10'));

        $this->post(route('bookings.checkin', $booking->code), ['guest_names' => "Ana Perez\nLuis Soto"])->assertSessionHasNoErrors();

        $fresh = $booking->fresh();
        $this->assertSame(3, (int) $fresh->guests_count);
        $this->assertSame(30000, (int) $fresh->price_final);
        $this->assertSame(10000, (int) $fresh->extra_guests_fee);
        $this->assertSame(10000, $fresh->balanceDue());
        $this->assertNotNull($fresh->checked_in_at);
    }

    public function test_reservation_shows_who_attended_it(): void
    {
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $host = User::factory()->create(['role' => 'recepcion', 'name' => 'Alexander Prueba']);
        $booking = $this->booking();
        $booking->update(['created_by' => $host->id]);
        \App\Models\AuditLog::record($host->id, 'reserva.check_in', 'Booking', $booking->id, null, []);

        $this->get(route('reservations.show', $booking->code))->assertOk()
            ->assertSee('Quién la atendió')->assertSee('Creó la reserva')->assertSee('Check-in')->assertSee('Alexander Prueba');
    }

    public function test_real_arrival_after_midnight_takes_the_time_as_yesterdays(): void
    {
        $booking = $this->booking(['guests_count' => 1, 'starts_at' => Carbon::parse('2026-10-05 19:25')]);
        $this->payRoom($booking);
        // Pasada la medianoche: las 19:25 ya fueron ayer, no son "hoy en el futuro".
        Carbon::setTestNow(Carbon::parse('2026-10-06 00:25'));

        $this->actingAs(User::factory()->create(['role' => 'administrador']))
            ->post(route('bookings.checkin', $booking->code), ['real_arrival' => '19:25'])->assertSessionHasNoErrors();
        $booking = $booking->fresh();
        $this->assertSame('2026-10-05 19:25', $booking->checked_in_at->format('Y-m-d H:i'));
        $this->assertSame('CHECK_IN', $booking->booking_status);
    }

    public function test_real_arrival_before_booked_time_moves_the_whole_schedule(): void
    {
        $booking = $this->booking(['guests_count' => 1]);
        $this->payRoom($booking);
        Carbon::setTestNow(Carbon::parse('2026-10-05 12:40'));
        $originalEnd = $booking->ends_at->copy();

        // Media hora antes de la hora anotada (12:00).
        $this->actingAs(User::factory()->create(['role' => 'administrador']))
            ->post(route('bookings.checkin', $booking->code), ['real_arrival' => '11:30'])->assertSessionHasNoErrors();
        $booking = $booking->fresh();
        $this->assertSame('11:30', $booking->checked_in_at->format('H:i'));
        $this->assertSame('11:30', $booking->starts_at->format('H:i'));
        $this->assertSame($originalEnd->copy()->subMinutes(30)->format('H:i'), $booking->ends_at->format('H:i'));
        $this->assertSame('CHECK_IN', $booking->booking_status);
    }

    public function test_checkin_with_separate_arrivals_lets_companions_be_added_later(): void
    {
        $booking = $this->booking(['guests_count' => 2]);
        $this->payRoom($booking);
        $user = User::factory()->create(['role' => 'recepcion']);

        $this->actingAs($user)->post(route('bookings.checkin', $booking->code), [])->assertSessionHasErrors('guest_names');
        $this->actingAs($user)->post(route('bookings.checkin', $booking->code), ['guests_later' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('CHECK_IN', $booking->fresh()->booking_status);

        $this->actingAs($user)->post(route('bookings.guests.add', $booking->code), ['first_name' => 'Ana', 'last_name' => 'Prueba', 'id_document' => '11111111-1'])->assertSessionHasNoErrors();
        $this->assertSame(1, $booking->fresh()->guests()->count());
        $this->assertSame('Ana Prueba', $booking->fresh()->guests()->first()->name);
    }

    public function test_administrator_can_undo_a_wrong_check_in_but_reception_cannot(): void
    {
        $booking = $this->booking(['guests_count' => 2]);
        $this->payRoom($booking);
        $this->actingAs(User::factory()->create(['role' => 'administrador']))
            ->post(route('bookings.checkin', $booking->code), ['guest_names' => 'Ana Prueba | 11111111-1'])->assertSessionHasNoErrors();
        $this->assertSame('CHECK_IN', $booking->fresh()->booking_status);
        $this->assertSame(1, $booking->fresh()->guests()->count());

        $this->actingAs(User::factory()->create(['role' => 'recepcion']))
            ->post(route('bookings.undo_checkin', $booking->code))->assertForbidden();
        $this->assertSame('CHECK_IN', $booking->fresh()->booking_status);

        $this->actingAs(User::factory()->create(['role' => 'administrador']))
            ->post(route('bookings.undo_checkin', $booking->code))->assertRedirect(route('reservations.show', $booking->code));
        $undone = $booking->fresh();
        $this->assertSame('CONFIRMADA', $undone->booking_status);
        $this->assertNull($undone->checked_in_at);
        $this->assertSame(0, $undone->guests()->count());
        $this->assertTrue($undone->ends_at->eq($undone->starts_at->copy()->addMinutes($undone->duration_minutes)));
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.deshacer_check_in', 'entity_id' => $booking->id]);
    }

    public function test_administrator_can_reopen_a_paid_cancelled_booking_in_another_room(): void
    {
        $booking = $this->booking();
        $this->payRoom($booking);
        $booking->update(['booking_status' => 'CANCELADA']);
        $target = Room::create(['name' => 'GO 110', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa']);

        $this->actingAs(User::factory()->create(['role' => 'recepcion']))
            ->post(route('bookings.reopen', $booking->code), ['room_id' => $target->id])->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'administrador']))
            ->post(route('bookings.reopen', $booking->code), ['room_id' => $target->id])->assertSessionHasNoErrors();
        $reopened = $booking->fresh();
        $this->assertSame('CONFIRMADA', $reopened->booking_status);
        $this->assertSame($target->id, $reopened->room_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.reabrir', 'entity_id' => $booking->id]);
    }

    public function test_catalog_top_shows_price_location_and_reserve_button(): void
    {
        $this->get('/catalogo')->assertOk()
            ->assertSee('Almirante Barroso 334', false)
            ->assertSee('Metro Santa Ana', false)
            ->assertSee('Reservar ahora', false)
            ->assertSee('class="qp" href="#cat-', false)
            ->assertSee(route('catalog.reserve'), false);
    }

    public function test_a_room_in_aseo_can_be_booked_with_enough_lead_time_but_not_for_right_now(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-05 09:00'));
        $this->room->update(['operational_status' => 'aseo']);

        // Para dentro de pocas horas (margen suficiente) sí se reserva.
        $later = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $this->assertSame($this->room->id, $later->room_id);
        $this->assertSame('aseo', $this->room->fresh()->operational_status);

        // Para otro día (la tarifa de prueba solo cubre lunes) también.
        $tomorrow = $this->booking(['starts_at' => Carbon::parse('2026-10-12 12:00')]);
        $this->assertSame($this->room->id, $tomorrow->room_id);

        // Para dentro de menos del margen, sigue bloqueada.
        $this->expectException(RoomNotAvailableException::class);
        $this->booking(['starts_at' => Carbon::parse('2026-10-05 09:30')]);
    }

    public function test_catalog_offers_a_room_in_aseo_only_for_later_arrivals(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-05 09:00'));
        $this->room->update(['operational_status' => 'aseo']);
        $query = fn (string $date, int $hour, int $minute) => '/catalogo/reservar/disponibilidad?'.http_build_query([
            'room_category_id' => $this->room->room_category_id, 'date' => $date, 'time_hour' => $hour, 'time_minute' => $minute, 'duration_minutes' => 60,
        ]);

        $this->getJson($query('2026-10-12', 12, 0))->assertOk()->assertJsonPath('available', true);
        $this->getJson($query('2026-10-05', 12, 0))->assertOk()->assertJsonPath('available', true);
        $this->getJson($query('2026-10-05', 9, 30))->assertOk()->assertJsonPath('available', false);

        $this->room->update(['operational_status' => 'mantencion']);
        $this->getJson($query('2026-10-12', 12, 0))->assertOk()->assertJsonPath('available', false);
    }

    public function test_a_room_in_maintenance_is_never_bookable(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-05 10:00'));
        $this->room->update(['operational_status' => 'mantencion']);
        $this->expectException(RoomNotAvailableException::class);
        $this->booking(['starts_at' => Carbon::parse('2026-10-06 12:00')]);
    }

    public function test_reception_can_keep_a_pending_booking_without_expiry_and_payment_clears_the_hold(): void
    {
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $held = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $held->update(['expires_at' => now()->addMinutes(10)]);
        $paid = $this->booking(['starts_at' => Carbon::parse('2026-11-02 15:00')]);
        $paid->update(['expires_at' => now()->addMinutes(10)]);

        // Recepción: "pagará en recepción" -> sin vencimiento.
        $this->post(route('bookings.hold', $held->code), ['reason' => 'recepcion'])->assertSessionHasNoErrors();
        $this->assertNull($held->fresh()->expires_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.mantener_retencion', 'entity_id' => $held->id]);

        // Un pago registrado también deja la reserva firme.
        app(PaymentService::class)->register($paid, $method, 1000, null, null, auth()->id());
        $this->assertNull($paid->fresh()->expires_at);

        // Pasado el límite, ninguna de las dos se libera.
        $this->travel(30)->minutes();
        $this->assertSame(0, Booking::releaseExpired());
        $this->assertSame('PENDIENTE_PAGO', $held->fresh()->booking_status);
        $this->assertSame('CONFIRMADA', $paid->fresh()->booking_status);
    }

    public function test_cash_card_adds_up_the_month_and_starts_at_zero_the_next_month(): void
    {
        (require database_path('migrations/2026_09_11_100000_create_cash_movements_table.php'))->up();
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $this->travelTo(Carbon::parse('2026-10-30 12:00', 'America/Santiago'));
        app(PaymentService::class)->register($this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]), $method, 1000, null, null, auth()->id(), null, null);
        $this->travelTo(Carbon::parse('2026-11-02 12:00', 'America/Santiago'));

        $this->assertSame(0, $this->get(route('cash.show'))->assertOk()->assertSee('Efectivo del mes')->assertSee('noviembre')->viewData('monthCashSales'));
        $this->assertSame(1000, $this->get(route('cash.show', '2026-10-15'))->assertOk()->viewData('monthCashSales'));
        CashMovement::create(['type' => 'ingreso', 'amount' => 500]);
        CashMovement::create(['type' => 'egreso', 'amount' => 200]);
        $this->assertSame(300, $this->get(route('cash.show'))->assertSee('Total acumulado del mes')->viewData('monthCashTotal'));
        $this->assertSame(1000, $this->get(route('cash.show', '2026-10-15'))->assertOk()->viewData('monthCashTotal'));
    }

    public function test_sale_detail_panel_shows_payments_and_consumptions(): void
    {
        $method = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        app(PaymentService::class)->register($booking, $method, 1000, null, null, auth()->id(), '4455', null);

        $this->get(route('sales.detail', $booking->code))
            ->assertOk()->assertSee($booking->code)->assertSee('Débito')->assertSee('Voucher 4455')->assertSee('Abrir la reserva completa');
        $this->get(route('sales.detail', 'NO-EXISTE'))->assertNotFound();
    }

    public function test_each_booking_becomes_a_ghl_opportunity_that_follows_its_status_with_amount_and_source(): void
    {
        config(['services.ghl.private_token' => 'pit-prueba', 'services.ghl.location_id' => 'loc-prueba', 'services.ghl.opportunities_since' => '2026-09-01']);
        $stages = collect(GhlOpportunitySync::STAGES)->map(fn ($s, $k) => ['id' => 'st-'.$k, 'name' => $s['name']])->values()->all();
        Http::fake([
            'services.leadconnectorhq.com/opportunities/pipelines*' => Http::response(['pipelines' => [
                ['id' => 'p-otro', 'name' => 'REMATE 7 sep', 'stages' => []],
                ['id' => 'p-hh', 'name' => 'Reservas HH', 'stages' => $stages],
            ]]),
            'services.leadconnectorhq.com/opportunities/' => Http::response(['opportunity' => ['id' => 'opp-1']]),
            'services.leadconnectorhq.com/opportunities/opp-1' => Http::response(['ok' => true]),
        ]);
        $this->customer->update(['ghl_contact_id' => 'c-123']);
        $sinTelefono = Customer::create(['name' => 'Sin teléfono', 'document_type' => 'rut', 'rut' => '22222222-2']);
        $this->booking(['starts_at' => Carbon::parse('2026-10-12 12:00'), 'customer' => $sinTelefono]);

        $online = $this->booking(['created_by' => null]);
        TrackingData::create(['booking_id' => $online->id, 'utm_source' => 'ig', 'utm_campaign' => 'bio', 'source_label' => 'Instagram · bio']);
        $sync = app(GhlOpportunitySync::class);

        $this->assertSame(1, $sync->syncPending());
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/opportunities/')
            && $r['pipelineId'] === 'p-hh' && $r['pipelineStageId'] === 'st-reservo' && $r['status'] === 'open'
            && $r['contactId'] === 'c-123' && $r['monetaryValue'] === 20000 && $r['source'] === 'Instagram · bio');
        $this->assertSame('opp-1', $online->fresh()->ghl_opportunity_id);
        // Ya al día: la pasada siguiente no vuelve a llamar a GHL.
        $this->assertSame(0, $sync->syncPending());

        $online->update(['booking_status' => 'FINALIZADA']);
        $this->assertSame(1, $sync->syncPending());
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/opportunities/opp-1')
            && $r['pipelineStageId'] === 'st-vino' && $r['status'] === 'won');
    }

    public function test_a_returning_customer_keeps_one_ghl_opportunity_that_follows_the_latest_booking(): void
    {
        config(['services.ghl.private_token' => 'pit-prueba', 'services.ghl.location_id' => 'loc-prueba', 'services.ghl.opportunities_since' => '2026-09-01']);
        $stages = collect(GhlOpportunitySync::STAGES)->map(fn ($s, $k) => ['id' => 'st-'.$k, 'name' => $s['name']])->values()->all();
        Http::fake([
            'services.leadconnectorhq.com/opportunities/pipelines*' => Http::response(['pipelines' => [['id' => 'p-hh', 'name' => 'Reservas HH', 'stages' => $stages]]]),
            'services.leadconnectorhq.com/opportunities/search*' => Http::response(['opportunities' => [['id' => 'opp-viejo']]]),
            'services.leadconnectorhq.com/opportunities/' => Http::response(['statusCode' => 400, 'message' => 'Can not create duplicate opportunity for the contact.', 'code' => 'OPPORTUNITY_NO_DUPLICATE'], 400),
            'services.leadconnectorhq.com/opportunities/opp-viejo' => Http::response(['ok' => true]),
        ]);
        $this->customer->update(['ghl_contact_id' => 'c-123']);
        $first = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $first->update(['booking_status' => 'FINALIZADA']);
        $second = $this->booking(['starts_at' => Carbon::parse('2026-10-12 12:00')]);

        // Ninguna traba el embudo: las dos quedan en la oportunidad que el cliente ya tenía,
        // y solo la reserva más nueva la actualiza (la vieja no la devuelve a "Vino").
        $this->assertSame(2, app(GhlOpportunitySync::class)->syncPending());
        $this->assertSame(['opp-viejo', 'opp-viejo'], [$first->fresh()->ghl_opportunity_id, $second->fresh()->ghl_opportunity_id]);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/opportunities/search') && $r['contact_id'] === 'c-123' && $r['pipeline_id'] === 'p-hh');
        $updates = Http::recorded(fn ($r) => $r->method() === 'PUT')->map(fn ($pair) => $pair[0]['pipelineStageId'])->values()->all();
        $this->assertSame(['st-reservo'], $updates);
        $this->assertNull(Cache::get(GhlOpportunitySync::ERROR_KEY));
    }

    public function test_the_host_can_not_register_an_entry_with_a_past_time_but_the_administrator_can(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 16:25'));
        $data = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 15, 'time_minute' => 0,
            'duration_minutes' => 60, 'guests_count' => 1, 'customer_first_name' => 'Hora', 'customer_last_name' => 'Atrasada',
            'document_type' => 'rut', 'document_number' => '12.345.678-5', 'nationality' => 'Chilena', 'walk_in' => 1,
        ];
        $admin = auth()->user();
        $host = User::factory()->create(['role' => 'recepcion']);

        $this->actingAs($host);
        $this->get(route('reservations.create', ['modo' => 'ingreso']))->assertOk()->assertDontSee('¿Entró antes?')->assertDontSee('ya salieron');
        // Tampoco se puede forzando el formulario, ni con la reserva normal, ni con "ya salieron".
        $this->post('/reservar', $data)->assertSessionHasErrors('date');
        $this->post('/reservar', ['walk_in' => 0] + $data)->assertSessionHasErrors('date');
        $this->room->update(['operational_status' => 'aseo']);
        $this->post('/reservar', ['time_hour' => 16, 'time_minute' => 25, 'aseo_mode' => 'ya_salieron'] + $data)->assertSessionHasErrors('date');
        $this->room->update(['operational_status' => 'activa']);
        $this->assertSame(0, Booking::count());

        // En el momento sí.
        $this->post('/reservar', ['time_hour' => 16, 'time_minute' => 25] + $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());
        Booking::query()->delete();

        $this->actingAs($admin);
        $this->get(route('reservations.create', ['modo' => 'ingreso']))->assertOk()->assertSee('¿Entró antes?');
        $this->post('/reservar', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(Booking::firstOrFail()->isLateRegistration());
    }

    public function test_the_administrator_corrects_the_real_times_of_a_stay_without_touching_the_room(): void
    {
        foreach (['consumption_offered_at', 'consumption_offered_by', 'review_requested_at'] as $column) {
            if (! Schema::hasColumn('bookings', $column)) {
                Schema::table('bookings', fn ($t) => $t->string($column)->nullable());
            }
        }
        $this->travelTo(Carbon::parse('2026-10-05 19:00'));
        $url = fn (Booking $b) => route('bookings.real_times', $b->code);
        $times = ['checked_in_at' => '2026-10-05T17:30', 'checked_out_at' => '2026-10-05T18:05'];
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 19:00'), 'created_by' => auth()->id()]);
        $booking->update(['payment_status' => 'PAGADA', 'booking_status' => 'CONFIRMADA', 'price_final' => 0, 'price_original' => 0]);

        // Solo administrador, y con salida posterior a la entrada y ya ocurrida.
        $admin = auth()->user();
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));
        $this->post($url($booking), $times)->assertForbidden();
        $this->actingAs($admin);
        $this->post($url($booking), ['checked_out_at' => '2026-10-05T17:00'] + $times)->assertSessionHasErrors('checked_out_at');
        $this->post($url($booking), ['checked_out_at' => '2026-10-05T20:00'] + $times)->assertSessionHasErrors('checked_out_at');

        // Nunca tuvo check-in: el horario se mueve a la entrada real, con su misma duración.
        $this->post($url($booking), $times)->assertRedirect(route('reservations.show', $booking->code))->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame('FINALIZADA', $booking->booking_status);
        $this->assertSame(['17:30', '18:05', '17:30', '18:05', '18:30'], [
            $booking->checked_in_at->format('H:i'), $booking->checked_out_at->format('H:i'),
            $booking->starts_at->format('H:i'), $booking->ends_at->format('H:i'), $booking->bookedEndsAt()->format('H:i'),
        ]);
        $this->assertNotNull($booking->review_requested_at);
        $this->assertSame('activa', $this->room->fresh()->operational_status);
        $this->assertSame(1, AuditLog::where('action', 'reserva.corregir_horas')->count());

        // Salida cargada después del hecho: el aseo no queda pendiente, figura como regularizada.
        $this->assertTrue((bool) $booking->checkout_regularized);
        $row = collect(app(AseoReportService::class)->rowsBetween(Carbon::parse('2026-10-05 00:00'), Carbon::parse('2026-10-05 23:59')))->first();
        $this->assertFalse($row['pending']);
        $this->assertTrue($row['regularized']);

        // Una estadía ya cerrada: se corrige solo la salida, y el contratado no cambia.
        $this->post($url($booking), ['checked_out_at' => '2026-10-05T18:50'] + $times)->assertSessionHasNoErrors();
        $this->assertSame(['18:50', '18:30', '18:30'], [$booking->fresh()->checked_out_at->format('H:i'), $booking->fresh()->ends_at->format('H:i'), $booking->fresh()->bookedEndsAt()->format('H:i')]);
    }

    public function test_core_extras_are_reported_apart_from_products_and_the_day_still_adds_up(): void
    {
        $method = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $product = Product::create(['name' => 'Agua', 'category' => 'bebidas', 'price' => 1500, 'stock_quantity' => 5, 'is_active' => true]);
        $this->travelTo(Carbon::parse('2026-11-02 11:00'));
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00'), 'created_by' => auth()->id()]);
        $booking->addons()->create(['description' => 'Hora adicional', 'quantity' => 1, 'amount' => 15000]);
        $booking->addons()->create(['product_id' => $product->id, 'description' => 'Agua', 'quantity' => 1, 'amount' => 1500]);
        app(PaymentService::class)->register($booking->fresh(), $method, 36500, null, null, auth()->id());

        $totals = $this->get(route('sales.monthly', '2026-11'))->assertOk()->viewData('totals');
        $this->assertSame([20000, 1500, 15000, 36500], [(int) $totals['lodging'], (int) $totals['extras'], (int) $totals['core'], (int) $totals['total']]);
        $board = $this->boardDailySummary();
        $this->assertSame([1, 1500, 15000], [$board['extras_count'], $board['extras_revenue'], $board['core_revenue']]);
        $this->get(route('sales.daily', '2026-11-02'))->assertOk()->assertSee('Extras core');
    }

    public function test_the_credential_qr_works_on_a_phone_without_login_and_expires(): void
    {
        (require database_path('migrations/2026_10_31_150000_create_coupon_proofs_table.php'))->up();
        $coupon = $this->offer(['requires_verification' => true, 'verification_note' => 'Credencial de estudiante vigente']);
        $booking = $this->booking();
        $booking->update(['coupon_id' => $coupon->id, 'coupon_code_snapshot' => 'ESTUDIANTE']);
        $staff = auth()->id();
        $link = URL::temporarySignedRoute('coupon_proof.phone', now()->addHours(2), ['code' => $booking->code, 'por' => $staff]);
        auth()->logout();

        // Sin firma no entra nadie; con el enlace del QR, el celular sin sesión sube la foto.
        $this->get('/credencial/'.$booking->code)->assertForbidden();
        $this->get($link)->assertOk()->assertSee('Sacar foto')->assertSee('action="'.e($link).'"', false);
        $this->post($link, ['photo' => UploadedFile::fake()->image('credencial.jpg', 800, 500)])->assertRedirect($link);
        $this->get($link)->assertOk()->assertSee('Foto guardada');
        $this->assertSame($staff, CouponProof::where('booking_id', $booking->id)->value('uploaded_by'));

        // El enlace vence.
        $this->travel(3)->hours();
        $this->get($link)->assertForbidden();
    }

    public function test_account_movements_without_machine_or_booking_stay_out_of_the_motel_totals(): void
    {
        config(['services.mercadopago.access_token' => 'tok']);
        $this->travelTo(Carbon::parse('2026-11-03 20:00'));
        Http::fake(['api.mercadopago.com/v1/payments/search*' => Http::response(['paging' => ['total' => 2], 'results' => [
            ['id' => 1, 'status' => 'approved', 'transaction_amount' => 32000, 'date_approved' => '2026-11-03T18:31:00-03:00', 'payment_type_id' => 'debit_card', 'point_of_interaction' => ['type' => 'POINT'], 'fee_details' => [['amount' => 605]]],
            ['id' => 2, 'status' => 'approved', 'transaction_amount' => 79944, 'date_approved' => '2026-11-03T05:17:00-03:00', 'payment_type_id' => 'credit_card', 'external_reference' => '2000015834486205'],
        ]])]);

        $data = $this->get(route('admin.mercadopago.index', ['mes' => '2026-11']))->assertOk()->assertSee('Otros movimientos de la cuenta')->viewData('data');
        $this->assertSame([32000, 32000, 79944, 1], [$data['totals']['gross'], $data['totals']['point'], $data['totals']['other'], $data['totals']['other_count']]);
        $this->assertSame(32000, $data['days']->first()['gross']);
        $this->assertCount(2, $data['rows']);
    }

    public function test_attribution_names_the_channel_and_the_catalog_remembers_where_the_visitor_came_from(): void
    {
        $this->assertSame('Meta Ads · HH | MENSAJES', Attribution::labelFor(new TrackingData(['utm_source' => 'meta', 'utm_campaign' => 'HH | MENSAJES'])));
        $this->assertSame('Meta Ads', Attribution::labelFor(new TrackingData(['fbclid' => 'abc'])));
        $this->assertSame('Instagram', Attribution::labelFor(new TrackingData(['referrer' => 'https://l.instagram.com/?u=x'])));
        $this->assertSame('Sitio hhmotel.cl', Attribution::labelFor(new TrackingData(['referrer' => 'https://www.hhmotel.cl/playrooms'])));
        $this->assertSame('Directo', Attribution::labelFor(new TrackingData));
        $this->assertSame('Presencial', Attribution::sourceOf($this->booking(['walk_in' => true, 'created_by' => auth()->id()])));

        $session = app('session')->driver('array');
        $visit = function (string $url, ?string $referrer = null) use ($session) {
            $request = Request::create($url, 'GET', server: $referrer ? ['HTTP_REFERER' => $referrer] : []);
            $request->setLaravelSession($session);
            (new CaptureAttribution)->handle($request, fn () => response('ok'));
        };
        $visit('https://app.hhmotel.cl/catalogo?utm_source=ig&utm_campaign=bio&fbclid=XYZ');
        // Seguir navegando dentro del catálogo no borra el origen.
        $visit('https://app.hhmotel.cl/catalogo/reservar', 'https://app.hhmotel.cl/catalogo');
        $data = $session->get(CaptureAttribution::SESSION_KEY);
        $this->assertSame('ig', $data['utm_source']);
        $this->assertSame('bio', $data['utm_campaign']);
        $this->assertStringStartsWith('fb.1.', $data['fbc']);
        $this->assertStringEndsWith('.XYZ', $data['fbc']);
    }

    public function test_a_paid_sale_is_reported_to_meta_once_with_hashed_contact_data(): void
    {
        config(['services.meta.pixel_id' => '123', 'services.meta.capi_token' => 'token-prueba']);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $this->customer->update(['email' => 'Cliente@Correo.cl']);
        $walkIn = $this->booking(['walk_in' => true, 'created_by' => auth()->id()]);
        $meta = app(MetaConversions::class);

        $this->assertTrue($meta->sendPurchase($walkIn->fresh()));
        Http::assertSent(function ($r) use ($walkIn) {
            $event = $r['data'][0];

            return str_contains($r->url(), '/123/events') && $event['event_name'] === 'Purchase'
                && $event['event_id'] === 'purchase-'.$walkIn->code && $event['action_source'] === 'physical_store'
                && $event['custom_data']['value'] === 20000 && $event['custom_data']['currency'] === 'CLP'
                && $event['user_data']['ph'] === [hash('sha256', '56911111111')]
                && $event['user_data']['em'] === [hash('sha256', 'cliente@correo.cl')];
        });
        $this->assertNotNull($walkIn->fresh()->meta_purchase_sent_at);
        $this->assertFalse($meta->sendPurchase($walkIn->fresh()));
        Http::assertSentCount(1);
    }

    public function test_booking_remembers_how_it_was_born_walk_in_team_or_catalog(): void
    {
        $walkIn = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00'), 'walk_in' => true, 'created_by' => auth()->id()]);
        $team = $this->booking(['starts_at' => Carbon::parse('2026-11-02 15:00'), 'created_by' => auth()->id()]);
        $online = $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00'), 'created_by' => null]);

        $this->assertSame('presencial', $walkIn->fresh()->origin);
        $this->assertSame('recepcion', $team->fresh()->origin);
        $this->assertSame('catalogo', $online->fresh()->origin);
        $this->assertSame('Presencial', $walkIn->fresh()->originLabel());
        $this->assertSame('Reserva en línea', $online->fresh()->originLabel());
        $this->assertSame('Reserva asistida', $team->fresh()->originLabel());
    }

    public function test_reception_asks_how_the_client_found_us_and_it_is_saved_optionally(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 16:25'));
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));
        $this->get(route('reservations.create', ['modo' => 'ingreso']))->assertOk()->assertSee('¿Cómo nos conoció?')->assertSee('ME LO RECOMENDÓ UN AMIGO');

        $data = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 16, 'time_minute' => 25,
            'duration_minutes' => 60, 'guests_count' => 1, 'customer_first_name' => 'Con', 'customer_last_name' => 'Respuesta',
            'document_type' => 'rut', 'document_number' => '12.345.678-5', 'nationality' => 'Chilena', 'walk_in' => 1,
        ];
        // Valor inventado: se rechaza. Sin responder: la reserva se crea igual.
        $this->post('/reservar', ['heard_from' => 'inventado'] + $data)->assertSessionHasErrors('heard_from');
        $this->assertSame(0, Booking::count());
        $this->post('/reservar', ['heard_from' => 'instagram'] + $data)->assertSessionHasNoErrors();
        $this->assertSame('instagram', Booking::first()->heard_from);
        $this->assertSame('INSTAGRAM', Booking::first()->heardFromLabel());
    }

    public function test_how_they_arrive_shows_what_reception_heard_and_how_often_it_was_asked(): void
    {
        foreach (['2026_08_18_120020_create_tracking_data_table.php' => 'tracking_data', '2026_11_11_130000_create_booking_ad_origins_table.php' => 'booking_ad_origins'] as $file => $table) {
            if (! Schema::hasTable($table)) {
                (require database_path('migrations/'.$file))->up();
            }
        }
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        foreach ([['12:00', 'instagram'], ['14:00', 'instagram'], ['16:00', 'google'], ['18:00', null]] as [$hour, $heard]) {
            $b = $this->booking(['starts_at' => Carbon::parse('2026-10-05 '.$hour), 'walk_in' => true, 'created_by' => auth()->id(), 'heard_from' => $heard]);
            Payment::create(['booking_id' => $b->id, 'payment_method_id' => $debit->id, 'amount' => (int) $b->price_final, 'status' => 'aprobado', 'voucher_number' => $hour]);
        }
        $this->actingAs(User::factory()->create(['role' => 'soporte']));

        $page = $this->get(route('admin.analytics.channels', ['from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()->assertSee('¿Cómo nos conocieron?');
        $heard = $page->viewData('heardFrom');
        $this->assertSame(3, $heard['asked']);
        $this->assertSame(4, $heard['total']);
        $this->assertSame(['INSTAGRAM' => 2, 'GOOGLE' => 1], $heard['rows']->pluck('count', 'label')->all());
    }

    public function test_discounts_and_upsells_section_compares_coupons_and_counts_upsells(): void
    {
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $coupon = Coupon::create(['code' => 'MORNING ESCAPE', 'internal_name' => 'Morning Escape', 'is_active' => true, 'discount_type' => 'percentage', 'discount_value' => 20]);
        // El cliente del cupón ya había venido el 28-sep (sin pagar: no entra a la venta, sí al historial).
        $before = $this->booking(['starts_at' => Carbon::parse('2026-10-12 12:00')]);
        $before->update(['starts_at' => Carbon::parse('2026-09-28 12:00'), 'ends_at' => Carbon::parse('2026-09-28 13:00')]);
        $withCoupon = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $withCoupon->update(['coupon_id' => $coupon->id, 'discount_amount' => 2000, 'price_final' => $withCoupon->price_original - 2000]);
        $newcomer = Customer::create(['name' => 'Cliente Nuevo', 'phone_e164' => '+56911112222']);
        $plain = $this->booking(['starts_at' => Carbon::parse('2026-10-05 15:00'), 'customer' => $newcomer]);
        $offer = UpsellOffer::create(['name' => '+1 hora más', 'type' => 'time_extension', 'extra_minutes' => 60, 'price' => 7000, 'is_active' => true]);
        UpsellOffer::create(['name' => 'Sube a MAX', 'type' => 'category_upgrade', 'price' => 6000, 'is_active' => true]);
        app(ConsumptionService::class)->addCustom($plain, '+1 hora más', 7000, auth()->id(), $offer->id);
        // Cargado a mano, sin pasar por el cuadro: es venta, no upsell.
        app(ConsumptionService::class)->addCustom($plain, 'Sube a MAX', 6000, auth()->id());
        $pack = Combo::create(['name' => 'Pack Brindis', 'price' => 5000, 'is_active' => true]);
        UpsellOffer::create(['name' => 'Pack Brindis', 'type' => 'combo', 'combo_id' => $pack->id, 'price' => 0, 'is_active' => true]);
        BookingAddon::create(['booking_id' => $plain->id, 'combo_id' => $pack->id, 'description' => 'Pack Brindis', 'quantity' => 2, 'amount' => 10000]);
        foreach ([$withCoupon, $plain] as $b) {
            Payment::create(['booking_id' => $b->id, 'payment_method_id' => $debit->id, 'amount' => (int) $b->fresh()->price_final + (int) $b->addonsTotal(), 'status' => 'aprobado', 'voucher_number' => $b->code]);
        }
        // El cuadro se mostró dos veces con «+1 hora más» y se aceptó una.
        UpsellImpression::record($plain->id, [$offer->id], [$offer->id], 'reserva', null);
        UpsellImpression::record($withCoupon->id, [$offer->id, 999999], [], 'checkin', null);
        UpsellImpression::query()->update(['created_at' => Carbon::parse('2026-10-05 16:00')]);

        // Solo soporte.
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $this->get(route('admin.analytics.discounts'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'soporte']));

        $page = $this->get(route('admin.analytics.discounts', ['from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()
            ->assertSee('Descuentos y upsells')->assertSee('Morning Escape')->assertSee('En resumen');
        $row = $page->viewData('byCoupon')->first();
        $this->assertSame('Morning Escape', $row['label']);
        $this->assertSame([1, 2000, 0], [$row['count'], $row['discount'], $row['new']]);
        $this->assertSame('Pocos datos', $row['verdict']['text']);
        $this->assertSame([1, 1], [$page->viewData('plain')['count'], $page->viewData('plain')['new']]);

        $rows = $page->viewData('upsellRows')->keyBy('name');
        $this->assertSame([2, 1, 1, 7000], [$rows['+1 hora más']['offered'], $rows['+1 hora más']['accepted_offered'], $rows['+1 hora más']['sold'], $rows['+1 hora más']['amount']]);
        $this->assertSame(0, $rows['Sube a MAX']['sold']);
        $this->assertSame(0, $rows['Pack Brindis']['sold']);
        $this->assertSame([1, 7000, 2], [$page->viewData('upsellTotal')['sold'], $page->viewData('upsellTotal')['amount'], $page->viewData('upsellTotal')['offered']]);
        $other = $page->viewData('otherSales');
        $this->assertSame([['name' => 'Pack Brindis', 'units' => 2, 'amount' => 10000]], $other['packs']->all());
        $this->assertSame(['count' => 1, 'amount' => 6000], $other['ups']);
    }

    public function test_admin_moves_part_of_a_payment_to_another_method_without_changing_the_total(): void
    {
        $cash = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        PaymentMethod::create(['code' => 'credito', 'name' => 'Crédito']);
        $booking = $this->booking();
        $payment = Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $cash->id, 'amount' => 20000, 'status' => 'aprobado', 'receipt_number' => '96614']);
        $payment->created_at = Carbon::parse('2026-10-05 12:10');
        $payment->save();

        // Recepción no puede.
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));
        $this->post(route('payments.method', [$booking->code, $payment]), ['amount' => 7920, 'payment_method' => 'debito', 'voucher_number' => '269', 'reason' => 'máquina voucher 269'])->assertForbidden();

        // Una parte: pasa a un pago aparte con débito, misma hora; el total no cambia.
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $this->post(route('payments.method', [$booking->code, $payment]), ['amount' => 7920, 'payment_method' => 'debito', 'voucher_number' => '269', 'reason' => 'la máquina tiene voucher 269'])->assertSessionHasNoErrors();
        $this->assertSame(12080, (int) $payment->fresh()->amount);
        $split = Payment::where('booking_id', $booking->id)->where('id', '!=', $payment->id)->first();
        $this->assertSame([7920, $debit->id, '269', '2026-10-05 12:10'], [(int) $split->amount, (int) $split->payment_method_id, $split->voucher_number, $split->created_at->format('Y-m-d H:i')]);
        $this->assertSame(20000, (int) Payment::where('booking_id', $booking->id)->sum('amount'));

        // El monto completo: cambia el medio del mismo pago.
        $this->post(route('payments.method', [$booking->code, $split]), ['amount' => 7920, 'payment_method' => 'credito', 'voucher_number' => '269', 'reason' => 'fue con crédito'])->assertSessionHasNoErrors();
        $this->assertSame('credito', $split->fresh()->paymentMethod->code);
        $this->assertSame(2, Payment::where('booking_id', $booking->id)->count());
        $this->assertSame(2, AuditLog::where('action', 'pago.medio')->count());
    }

    public function test_checkin_records_which_upsells_were_offered_and_accepted(): void
    {
        $booking = $this->booking(['guests_count' => 1]);
        $hour = UpsellOffer::create(['name' => '+1 hora más', 'type' => 'time_extension', 'extra_minutes' => 60, 'price' => 7000, 'is_active' => true]);
        $other = UpsellOffer::create(['name' => 'Otro', 'type' => 'time_extension', 'extra_minutes' => 30, 'price' => 4000, 'is_active' => true]);

        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin', ['offered_upsells' => [$hour->id, $other->id], 'accepted_upsells' => [$hour->id]])
            ->assertSessionHasNoErrors();

        $rows = UpsellImpression::where('booking_id', $booking->id)->get()->keyBy('upsell_offer_id');
        $this->assertCount(2, $rows);
        $this->assertTrue($rows[$hour->id]->accepted);
        $this->assertFalse($rows[$other->id]->accepted);
        $this->assertSame('checkin', $rows[$hour->id]->context);
    }

    private function mpWebhook(string $paymentId, string $secret = 'sekret', ?string $signature = null)
    {
        $ts = '1700000000';
        $manifest = 'id:'.strtolower($paymentId).';request-id:req-1;ts:'.$ts.';';
        $v1 = $signature ?? hash_hmac('sha256', $manifest, $secret);

        return $this->postJson('/webhooks/mercadopago?data.id='.$paymentId.'&type=payment', ['type' => 'payment', 'data' => ['id' => $paymentId]], [
            'x-signature' => 'ts='.$ts.',v1='.$v1, 'x-request-id' => 'req-1',
        ]);
    }

    public function test_mercado_pago_webhook_confirms_the_booking_once_and_rejects_bad_signatures(): void
    {
        Cache::flush();
        config(['services.mercadopago.access_token' => 'TEST-token', 'services.mercadopago.webhook_secret' => 'sekret']);
        PaymentMethod::create(['code' => 'mercado_pago', 'name' => 'Mercado Pago', 'requires_external_id' => true]);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $booking->update(['expires_at' => now()->addMinutes(10)]);
        Http::fake(['api.mercadopago.com/v1/payments/777' => Http::response([
            'id' => 777, 'status' => 'approved', 'external_reference' => $booking->code, 'transaction_amount' => 20000.0, 'payment_type_id' => 'credit_card',
        ])]);

        $this->mpWebhook('777', signature: 'firma-falsa')->assertStatus(401);
        $this->assertSame(0, $booking->payments()->count());

        $this->mpWebhook('777')->assertOk();
        $this->mpWebhook('777')->assertOk();   // aviso repetido: no duplica el pago

        $booking->refresh();
        $this->assertSame(1, $booking->payments()->count());
        $this->assertSame('MP-777', $booking->payments()->first()->external_id);
        $this->assertSame(20000, $booking->paidAmount());
        $this->assertSame('CONFIRMADA', $booking->booking_status);
        $this->assertNull($booking->expires_at);

        // El pago aparece en el banner de avisos del tablero.
        $this->getJson(route('rooms.pass_scans'))->assertOk()
            ->assertJsonFragment(['type' => 'pago', 'code' => $booking->code, 'amount' => 20000, 'review' => false]);
    }

    public function test_returning_from_mercado_pago_confirms_the_booking_without_waiting_for_the_webhook(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        PaymentMethod::create(['code' => 'mercado_pago', 'name' => 'Mercado Pago', 'requires_external_id' => true]);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $booking->update(['expires_at' => now()->addMinutes(10)]);
        $other = $this->booking(['starts_at' => Carbon::parse('2026-11-09 12:00')]);
        Http::fake([
            'api.mercadopago.com/v1/payments/901' => Http::response(['id' => 901, 'status' => 'approved', 'external_reference' => $booking->code, 'transaction_amount' => 20000]),
            'api.mercadopago.com/v1/payments/902' => Http::response(['id' => 902, 'status' => 'approved', 'external_reference' => $other->code, 'transaction_amount' => 20000]),
        ]);

        // Un pago de otra reserva no confirma esta.
        $this->get(route('catalog.booked', $booking->pass_token).'?payment_id=902')->assertOk();
        $this->assertSame('PENDIENTE_PAGO', $booking->fresh()->booking_status);

        $this->get(route('catalog.booked', $booking->pass_token).'?payment_id=901')->assertOk();
        $this->get(route('catalog.booked', $booking->pass_token).'?payment_id=901')->assertOk();

        $booking->refresh();
        $this->assertSame('CONFIRMADA', $booking->booking_status);
        $this->assertSame(1, $booking->payments()->count());
    }

    public function test_mercado_pago_payment_fills_the_customer_rut_only_when_missing_and_valid(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token', 'services.mercadopago.webhook_secret' => 'sekret']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $booking->customer->update(['rut' => null, 'document_type' => null]);
        Http::fake(['api.mercadopago.com/v1/payments/701' => Http::response([
            'id' => 701, 'status' => 'approved', 'external_reference' => $booking->code, 'transaction_amount' => 20000,
            'payer' => ['identification' => ['type' => 'RUT', 'number' => '11.111.111-1']],
        ])]);

        $this->mpWebhook('701')->assertOk();

        $customer = $booking->customer->fresh();
        $this->assertSame('11111111-1', $customer->rut);
        $this->assertSame('rut', $customer->document_type);

        // Con documento ya cargado, el de Mercado Pago no lo reemplaza.
        $other = $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00')]);
        $other->customer->update(['rut' => '22222222-2', 'document_type' => 'rut']);
        Http::fake(['api.mercadopago.com/v1/payments/702' => Http::response([
            'id' => 702, 'status' => 'approved', 'external_reference' => $other->code, 'transaction_amount' => 20000,
            'payer' => ['identification' => ['type' => 'RUT', 'number' => '11.111.111-1']],
        ])]);
        $this->mpWebhook('702')->assertOk();
        $this->assertSame('22222222-2', $other->customer->fresh()->rut);
    }

    public function test_mercado_pago_webhook_ignores_merchant_order_notices_without_signature(): void
    {
        config(['services.mercadopago.webhook_secret' => 'sekret']);

        $this->postJson('/webhooks/mercadopago?id=45568092227&topic=merchant_order')
            ->assertOk()->assertJsonPath('ignored', true);
    }

    public function test_mercado_pago_payment_after_the_hold_expired_is_recorded_and_flagged(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token', 'services.mercadopago.webhook_secret' => 'sekret']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $booking->update(['booking_status' => 'EXPIRADA']);
        Http::fake(['api.mercadopago.com/v1/payments/888' => Http::response([
            'id' => 888, 'status' => 'approved', 'external_reference' => $booking->code, 'transaction_amount' => 20000,
        ])]);

        $this->mpWebhook('888')->assertOk()->assertJsonPath('result', 'registrado_revisar');

        $booking->refresh();
        $this->assertSame(20000, $booking->paidAmount());
        $this->assertSame('EXPIRADA', $booking->booking_status);
        $this->assertStringContainsString('Pago de Mercado Pago recibido', (string) $booking->notes);
        $this->getJson(route('rooms.pass_scans'))->assertJsonFragment(['type' => 'pago', 'review' => true]);
    }

    public function test_pay_now_opens_the_mercado_pago_checkout_for_the_full_balance(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['init_point' => 'https://www.mercadopago.cl/checkout/v1/redirect?pref_id=abc'])]);

        $this->get(route('catalog.pay', $booking->pass_token))->assertRedirect('https://www.mercadopago.cl/checkout/v1/redirect?pref_id=abc');

        Http::assertSent(fn ($request) => $request['external_reference'] === $booking->code
            && (int) $request['items'][0]['unit_price'] === 20000 && $request['items'][0]['currency_id'] === 'CLP');
    }

    public function test_refund_marks_the_payment_returned_and_the_caja_stops_counting_it(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $payment = app(PaymentService::class)->register($booking, $method, 20000, null, null, auth()->id(), null, '123');

        $this->post(route('payments.refund', ['code' => $booking->code, 'payment' => $payment]), [])->assertSessionHasErrors('reason');
        $this->post(route('payments.refund', ['code' => $booking->code, 'payment' => $payment]), ['reason' => 'Cliente canceló'])->assertSessionHasNoErrors();

        $this->assertSame('reembolsado', $payment->fresh()->status);
        $this->assertSame(0, $booking->fresh()->paidAmount());
        $this->assertSame('NO_PAGADA', $booking->fresh()->payment_status);
        $this->assertDatabaseHas('refunds', ['payment_id' => $payment->id, 'amount' => 20000, 'status' => 'procesado', 'reason' => 'Cliente canceló']);
    }

    public function test_online_payment_is_refunded_through_mercado_pago(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $method = PaymentMethod::create(['code' => 'mercado_pago', 'name' => 'Mercado Pago']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $payment = app(PaymentService::class)->register($booking, $method, 20000, 'MP-555', null, auth()->id());
        Http::fake(['api.mercadopago.com/v1/payments/555/refunds' => Http::response(['id' => 1, 'status' => 'approved'])]);

        $this->post(route('payments.refund', ['code' => $booking->code, 'payment' => $payment]), ['reason' => 'Pagó dos veces'])->assertSessionHasNoErrors();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/payments/555/refunds'));
        $this->assertSame('reembolsado', $payment->fresh()->status);
    }

    public function test_partial_refund_keeps_the_rest_as_paid_on_the_original_day(): void
    {
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $payment = app(PaymentService::class)->register($booking, $method, 20000, null, null, auth()->id(), null, '123');
        $paidAt = $payment->fresh()->created_at;

        $this->post(route('payments.refund', ['code' => $booking->code, 'payment' => $payment]), ['reason' => 'x', 'amount' => 25000])->assertSessionHasErrors('amount');

        $this->travel(2)->days();
        $this->post(route('payments.refund', ['code' => $booking->code, 'payment' => $payment]), ['reason' => 'Se fue antes', 'amount' => 5000])->assertSessionHasNoErrors();

        $this->assertSame('reembolsado', $payment->fresh()->status);
        $this->assertDatabaseHas('refunds', ['payment_id' => $payment->id, 'amount' => 5000]);
        $rest = Payment::where('booking_id', $booking->id)->where('status', 'aprobado')->sole();
        $this->assertSame(15000, (int) $rest->amount);
        $this->assertSame('123', $rest->receipt_number);
        $this->assertTrue($paidAt->eq($rest->created_at), 'el resto queda en el día del pago original');
        $this->assertSame(15000, $booking->fresh()->paidAmount());
    }

    public function test_partial_refund_of_an_online_payment_sends_the_amount_to_mercado_pago(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $method = PaymentMethod::create(['code' => 'mercado_pago', 'name' => 'Mercado Pago']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $payment = app(PaymentService::class)->register($booking, $method, 20000, 'MP-777', null, auth()->id());
        Http::fake(['api.mercadopago.com/v1/payments/777/refunds' => Http::response(['id' => 2, 'status' => 'approved'])]);

        $this->post(route('payments.refund', ['code' => $booking->code, 'payment' => $payment]), ['reason' => 'Descuento olvidado', 'amount' => 4000])->assertSessionHasNoErrors();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/payments/777/refunds') && (int) $request['amount'] === 4000);
        $rest = Payment::where('booking_id', $booking->id)->where('status', 'aprobado')->sole();
        $this->assertSame(16000, (int) $rest->amount);
        $this->assertStringStartsWith('MP-777-RESTO-', $rest->external_id);

        // Si después Mercado Pago informa la devolución total, el resto también queda devuelto.
        app(MercadoPagoPayments::class)->record(['id' => 777, 'external_reference' => $booking->code, 'status' => 'refunded']);
        $this->assertSame('reembolsado', $rest->fresh()->status);
    }

    public function test_ghl_is_told_only_when_the_booking_is_confirmed_and_skips_walk_ins_but_not_clients_without_email(): void
    {
        config(['services.ghl.webhook_confirmada' => 'https://services.leadconnectorhq.com/hooks/confirmada']);
        Http::fake(['services.leadconnectorhq.com/*' => Http::response(['ok' => true])]);
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $this->customer->update(['email' => 'cliente@example.com', 'name' => 'Camila Rojas']);

        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        app(PaymentService::class)->register($booking, $method, 10000, null, null, auth()->id(), null, '1');   // confirma
        app(PaymentService::class)->register($booking, $method, 10000, null, null, auth()->id(), null, '2');   // segundo pago: no manda nada

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/hooks/confirmada') && $r['codigo'] === $booking->code
            && $r['email'] === 'cliente@example.com' && $r['first_name'] === 'Camila' && str_ends_with($r['fecha_hora'], ' a las 12:00') && str_starts_with($r['fecha_hora'], $r['fecha']) && $r['pagado'] === '$10.000' && $r['saldo'] === '$10.000' && $r['token'] === $booking->pass_token);

        // Ingreso presencial: no se avisa, el cliente está en recepción.
        Http::fake(['services.leadconnectorhq.com/*' => Http::response(['ok' => true])]);
        $walkIn = $this->booking(['starts_at' => Carbon::parse('2026-11-09 12:00'), 'walk_in' => true, 'created_by' => auth()->id()]);
        app(PaymentService::class)->register($walkIn, $method, 20000, null, null, auth()->id(), null, '3');
        Http::assertNothingSent();

        // Cliente sin correo pero con teléfono: se avisa igual, para el WhatsApp.
        $this->customer->update(['email' => null]);
        $noEmail = $this->booking(['starts_at' => Carbon::parse('2026-11-16 12:00')]);
        app(PaymentService::class)->register($noEmail, $method, 20000, null, null, auth()->id(), null, '4');
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['codigo'] === $noEmail->code && $r['email'] === '' && $r['phone'] === '+56911111111');
    }

    public function test_closing_the_stay_frees_the_client_for_the_whatsapp_welcome_unless_another_booking_is_alive(): void
    {
        config(['services.ghl.private_token' => 'pit-prueba', 'services.ghl.location_id' => 'loc-prueba']);
        Http::fake(['services.leadconnectorhq.com/*' => Http::response(['ok' => true])]);
        $this->customer->update(['ghl_contact_id' => 'c-123']);
        $sync = new GhlBookingSync(new GhlClient);

        $first = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $second = $this->booking(['starts_at' => Carbon::parse('2026-11-09 12:00')]);

        // Con otra reserva viva no se toca nada: sigue siendo cliente en curso.
        $first->update(['booking_status' => 'CANCELADA']);
        $sync->releaseStay($first);
        Http::assertNothingSent();

        $second->update(['booking_status' => 'FINALIZADA']);
        $sync->releaseStay($second);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/contacts/c-123/tags')
            && $r['tags'] === [GhlBookingSync::ACTIVE_STAY_TAG, GhlBookingSync::WELCOME_TAG]);
        // Vino de verdad (FINALIZADA): queda marcado para los públicos de Meta; la cancelada no.
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/contacts/c-123/tags') && $r['tags'] === [GhlBookingSync::ATTENDED_TAG]);
        Http::assertSentCount(2);
    }

    public function test_marketing_permission_is_reflected_in_ghl_and_ghl_can_unsubscribe(): void
    {
        config(['services.ghl.private_token' => 'pit-prueba', 'services.ghl.location_id' => 'loc-prueba', 'services.ghl.inbound_secret' => 'token-ghl']);
        Http::fake(['services.leadconnectorhq.com/*' => Http::response(['ok' => true])]);
        $this->customer->update(['ghl_contact_id' => 'c-123', 'marketing_opt_in' => true]);
        $consent = new GhlMarketingConsent(new GhlClient);

        // Con permiso: lleva el tag de marketing y se le saca el de "no".
        $this->assertTrue($consent->sync($this->customer));
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/contacts/c-123/tags') && $r['tags'] === [GhlMarketingConsent::MARKETING_YES]);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/contacts/c-123/tags') && $r['tags'] === [GhlMarketingConsent::MARKETING_NO]);

        // GHL avisa la baja: sin token no se acepta; con token queda sin permiso y con el tag "no".
        $this->postJson(route('webhooks.ghl.marketing_optout'), ['phone' => '+56 9 1111 1111'])->assertStatus(401);
        $this->assertTrue($this->customer->fresh()->marketing_opt_in);
        $this->postJson(route('webhooks.ghl.marketing_optout', ['token' => 'token-ghl']), ['phone' => '+56 9 1111 1111'])->assertOk()->assertJsonPath('result', 'baja');
        $this->assertFalse($this->customer->fresh()->marketing_opt_in);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/contacts/c-123/tags') && $r['tags'] === [GhlMarketingConsent::MARKETING_NO]);
    }

    public function test_after_checkout_the_guest_is_asked_once_and_gets_a_personal_ten_percent_coupon(): void
    {
        foreach (['2026_09_23_193653_create_guest_reviews_table.php', '2026_10_31_120000_add_review_rewards.php', '2026_11_18_120000_add_google_clicked_at_to_guest_reviews.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        config(['services.ghl.webhook_pedir_opinion' => 'https://services.leadconnectorhq.com/hooks/opinion', 'services.ghl.webhook_cupon_opinion' => 'https://services.leadconnectorhq.com/hooks/cupon']);
        Http::fake(['services.leadconnectorhq.com/*' => Http::response(['ok' => true])]);
        $this->customer->update(['marketing_opt_in' => true]);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $next = $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00')]);
        Carbon::setTestNow(Carbon::parse('2026-11-02 15:00'));
        $booking->update(['booking_status' => 'FINALIZADA', 'checked_in_at' => Carbon::parse('2026-11-02 12:00'), 'checked_out_at' => Carbon::parse('2026-11-02 14:55')]);
        $requests = app(GhlReviewRequests::class);

        // Antes de los 10 minutos no se pide; después, una sola vez.
        $requests->sendDue();
        Http::assertNothingSent();
        Carbon::setTestNow(Carbon::parse('2026-11-02 15:06'));
        $requests->sendDue();
        $requests->sendDue();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/hooks/opinion') && str_ends_with($r['link_opinion'], '/opinion/'.$booking->pass_token));

        // Opina (aunque sea con nota baja): recibe su cupón personal del 10%, que no sale en el catálogo.
        // Con el código de la reserva (correlativo, adivinable) no queda ligada a la estadía ni da cupón.
        $this->post(route('reviews.store', $booking->code), ['rating' => 5]);
        $this->assertSame(0, Coupon::where('customer_id', $this->customer->id)->count());
        $this->assertSame(0, GuestReview::whereNotNull('booking_id')->count());
        GuestReview::query()->delete();

        $this->post(route('reviews.store', $booking->pass_token), ['rating' => 2])->assertRedirect();
        $coupon = Coupon::where('customer_id', $this->customer->id)->firstOrFail();
        $this->assertSame(10, (int) $coupon->discount_value);
        $this->assertSame(1, $coupon->max_uses_total);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/hooks/cupon') && $r['cupon_codigo'] === $coupon->code);
        $review = GuestReview::firstOrFail();
        $this->get(route('reviews.thanks', $review))->assertOk()->assertSee($coupon->code);

        // Volver a opinar no da otro cupón; y a quien ya opinó no se le vuelve a pedir.
        $this->post(route('reviews.store', $booking->pass_token), ['rating' => 5]);
        $this->assertSame(1, Coupon::where('customer_id', $this->customer->id)->count());
        $next->update(['booking_status' => 'FINALIZADA', 'checked_out_at' => Carbon::parse('2026-11-02 14:40')]);
        $requests->sendDue();
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/hooks/opinion') && ($r['codigo'] ?? null) === $next->code);

        // Es personal: otro cliente no lo puede usar.
        $other = Customer::create(['name' => 'Otra persona', 'phone_e164' => '+56977777777']);
        $this->expectException(InvalidCouponException::class);
        app(CouponValidator::class)->validate($coupon, $this->room, Carbon::parse('2026-11-05 12:00'), 60, $other, 20000);
    }

    public function test_good_rating_gets_prominent_google_step_that_counts_the_tap(): void
    {
        foreach (['2026_09_23_193653_create_guest_reviews_table.php', '2026_10_31_120000_add_review_rewards.php', '2026_11_18_120000_add_google_clicked_at_to_guest_reviews.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        config(['services.hh_reviews.google_review_link' => 'https://g.page/r/hh/review']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);

        $this->post(route('reviews.store', $booking->code), ['rating' => 5])->assertRedirect();
        $review = GuestReview::firstOrFail();
        $this->get(route('reviews.thanks', $review))->assertOk()->assertSee('Dejar mi reseña en Google')->assertSee(route('reviews.google', $review));

        $this->assertNull($review->fresh()->google_clicked_at);
        $this->get(route('reviews.google', $review))->assertRedirect('https://g.page/r/hh/review');
        $this->assertNotNull($review->fresh()->google_clicked_at);
    }

    public function test_review_requests_respect_consent_go_out_10_minutes_after_checkout_at_any_hour_and_retry_when_ghl_fails(): void
    {
        foreach (['2026_09_23_193653_create_guest_reviews_table.php', '2026_10_31_120000_add_review_rewards.php', '2026_11_18_120000_add_google_clicked_at_to_guest_reviews.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        config(['services.ghl.webhook_pedir_opinion' => 'https://services.leadconnectorhq.com/hooks/opinion']);
        Http::fake(['services.leadconnectorhq.com/*' => Http::sequence()->push([], 500)->push([], 500)->push(['ok' => true])]);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $booking->update(['booking_status' => 'FINALIZADA', 'checked_in_at' => Carbon::parse('2026-11-02 12:00'), 'checked_out_at' => Carbon::parse('2026-11-03 04:00', 'UTC')]);
        $requests = app(GhlReviewRequests::class);

        // A los 5 minutos de la salida: todavía no.
        $this->customer->update(['marketing_opt_in' => true]);
        Carbon::setTestNow(Carbon::parse('2026-11-03 07:05', 'UTC'));
        $requests->sendDue();
        Http::assertNothingSent();

        // Pasados los 10 minutos, aunque sea de madrugada: quien se dio de baja no recibe nada, pero queda pendiente por si vuelve a aceptar.
        $this->customer->update(['marketing_opt_in' => false, 'marketing_opt_in_at' => now()]);
        Carbon::setTestNow(Carbon::parse('2026-11-03 07:11', 'UTC'));
        $requests->sendDue();
        Http::assertNothingSent();
        $this->assertNull($booking->fresh()->review_requested_at);
        // Nunca se le preguntó (sin fecha): igual recibe la invitación.
        $this->customer->update(['marketing_opt_in' => false, 'marketing_opt_in_at' => null]);

        // GHL falla: no se reintenta en cada vuelta, sí a los 15 minutos, y no se pierde el pedido.
        $requests->sendDue();
        $requests->sendDue();
        Http::assertSentCount(1);
        $this->assertNull($booking->fresh()->review_requested_at);
        Carbon::setTestNow(Carbon::parse('2026-11-03 07:27', 'UTC'));
        $requests->sendDue();
        Http::assertSentCount(2);
        Carbon::setTestNow(Carbon::parse('2026-11-03 07:43', 'UTC'));
        $requests->sendDue();
        Http::assertSentCount(3);
        $this->assertNotNull($booking->fresh()->review_requested_at);

        // Ya salió: no se repite.
        Carbon::setTestNow(Carbon::parse('2026-11-03 08:00', 'UTC'));
        $requests->sendDue();
        Http::assertSentCount(3);
    }

    public function test_the_ghl_page_shows_what_happened_to_each_checkout_and_a_failing_step_does_not_block_review_requests(): void
    {
        foreach (['2026_09_23_193653_create_guest_reviews_table.php', '2026_10_31_120000_add_review_rewards.php', '2026_11_18_120000_add_google_clicked_at_to_guest_reviews.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        config(['services.ghl.webhook_pedir_opinion' => 'https://services.leadconnectorhq.com/hooks/opinion', 'services.ghl.webhook_cupon_opinion' => null]);
        Http::fake(['services.leadconnectorhq.com/*' => Http::response(['ok' => true])]);
        $this->customer->update(['marketing_opt_in' => true]);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        Carbon::setTestNow(Carbon::parse('2026-11-02 15:06'));
        $booking->update(['booking_status' => 'FINALIZADA', 'checked_in_at' => Carbon::parse('2026-11-02 12:00'), 'checked_out_at' => Carbon::parse('2026-11-02 14:50')]);

        // El rescate de reservas sin pagar falla: igual se pide la opinión y el error queda a la vista.
        $this->mock(GhlAbandonedBookings::class)->shouldReceive('run')->andThrow(new \RuntimeException('falla de prueba'));
        $this->artisan('app:reservas-expirar')->assertSuccessful();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/hooks/opinion'));

        $this->actingAs(User::factory()->create(['role' => 'soporte']));
        $this->get(route('admin.ghl.index'))->assertOk()
            ->assertSee('GHL_WEBHOOK_PEDIR_OPINION configurado')
            ->assertSee('GHL_WEBHOOK_CUPON_OPINION vacío')
            ->assertSee('Proceso automático corriendo')
            ->assertSee('falla de prueba')
            ->assertSee($booking->code)
            ->assertSee('Enviado a GHL')
            ->assertSee('GHL respondió 200')
            ->assertDontSee('services.leadconnectorhq.com');
    }

    public function test_customer_activity_tags_follow_days_since_last_visit_and_only_change_when_the_bucket_changes(): void
    {
        (require database_path('migrations/2026_10_31_140000_add_activity_tag_to_customers.php'))->up();
        config(['services.ghl.private_token' => 'pit-prueba', 'services.ghl.location_id' => 'loc-prueba']);
        Http::fake(['services.leadconnectorhq.com/*' => Http::response(['ok' => true])]);
        $this->customer->update(['ghl_contact_id' => 'c-123']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $booking->update(['booking_status' => 'FINALIZADA', 'checked_out_at' => Carbon::parse('2026-11-02 13:00')]);
        $tags = new CustomerActivityTags(new GhlClient);

        $this->assertSame('hh_pausa', CustomerActivityTags::tagForDays(3));
        $this->assertNull(CustomerActivityTags::tagForDays(20));
        $this->assertSame('hh_inactivo_45', CustomerActivityTags::tagForDays(50));
        $this->assertSame('hh_inactivo_90', CustomerActivityTags::tagForDays(200));

        // Recién vino: en pausa. Una segunda pasada sin cambios no llama a GHL.
        Carbon::setTestNow(Carbon::parse('2026-11-05 10:00'));
        $this->assertSame(1, $tags->sync());
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['tags'] === ['hh_pausa']);
        $this->assertSame(0, $tags->sync());

        // A los 31 días pasa a "30 días sin venir" y se le saca la pausa.
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00'));
        $this->assertSame(1, $tags->sync());
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['tags'] === ['hh_inactivo_30']);
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && in_array('hh_pausa', $r['tags'], true));
        $this->assertSame('hh_inactivo_30', $this->customer->fresh()->activity_tag);
        $this->assertSame(1, $tags->report()['hh_inactivo_30']['customers']->count());
    }

    public function test_stay_in_progress_is_not_counted_as_an_upcoming_booking(): void
    {
        $current = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $this->booking(['starts_at' => Carbon::parse('2026-11-02 15:00')]);
        $current->update(['checked_in_at' => Carbon::parse('2026-11-02 12:05')]);

        $status = app(RoomBoardService::class)->statusFor($this->room, Carbon::parse('2026-11-02 12:20'));

        $this->assertSame('ocupada', $status['occupancy']);
        $this->assertSame(1, $status['upcoming_count']);
    }

    public function test_several_products_can_be_added_at_once_during_the_stay_all_or_nothing(): void
    {
        (require database_path('migrations/2026_08_19_150001_add_inventory_to_products_table.php'))->up();
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $booking->update(['checked_in_at' => now(), 'booking_status' => 'CHECK_IN']);
        $water = Product::create(['name' => 'Agua', 'price' => 2000, 'track_inventory' => true, 'stock' => 5, 'is_active' => true]);
        $beer = Product::create(['name' => 'Cerveza', 'price' => 3000, 'track_inventory' => true, 'stock' => 1, 'is_active' => true]);

        // Una cerveza de más: no se agrega nada, ni siquiera el agua.
        $this->post(route('addons.store', $booking->code), ['quantities' => [$water->id => 2, $beer->id => 2]])->assertSessionHasErrors('booking');
        $this->assertSame(0, $booking->fresh()->addons()->count());
        $this->assertSame(5, $water->fresh()->stock);

        $this->post(route('addons.store', $booking->code), ['quantities' => [$water->id => 2, $beer->id => 1]])
            ->assertRedirect(route('payments.create', ['code' => $booking->code, 'after' => 'board']));
        $this->assertSame(2, $booking->fresh()->addons()->count());
        $this->assertSame(7000, (int) $booking->fresh()->addons()->sum('amount'));
        $this->assertSame(3, $water->fresh()->stock);
    }

    public function test_cleanup_can_remove_all_sales_history_and_orphan_clients_restoring_stock(): void
    {
        (require database_path('migrations/2026_08_19_150001_add_inventory_to_products_table.php'))->up();
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $product = Product::create(['name' => 'Agua', 'price' => 2000, 'track_inventory' => true, 'stock' => 10, 'is_active' => true]);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $booking->update(['checked_in_at' => now(), 'booking_status' => 'CHECK_IN']);
        app(ConsumptionService::class)->addProduct($booking, $product, 3, auth()->id());
        app(PaymentService::class)->register($booking->fresh(), $method, 5000, null, null, auth()->id());
        $this->assertSame(7, $product->fresh()->stock);
        $extra = Customer::create(['name' => 'Sin reservas', 'phone_e164' => '+56977777777']);

        $this->actingAs(User::factory()->create(['role' => 'soporte']));
        $this->delete(route('admin.cleanup.destroy'), ['what' => ['ventas', 'clientes'], 'confirm_text' => 'ELIMINAR'])->assertRedirect(route('admin.cleanup.index'));

        $this->assertSame(0, Booking::count());
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('booking_addons', 0);
        $this->assertSame(10, $product->fresh()->stock);
        // Se van los clientes que quedaron sin reservas, tanto el de la reserva borrada como el suelto.
        $this->assertDatabaseMissing('customers', ['id' => $extra->id]);
        $this->assertDatabaseMissing('customers', ['id' => $this->customer->id]);
    }

    public function test_companion_document_is_optional_and_saved_when_given(): void
    {
        $booking = $this->booking([
            'starts_at' => Carbon::parse('2026-11-02 12:00'),
            'guest_names' => ['Ana Pérez | 12.345.678-5', 'Luis Gómez'],
        ]);

        $guests = $booking->guests()->orderBy('id')->get();
        $this->assertSame(['Ana Pérez', 'Luis Gómez'], $guests->pluck('name')->all());
        $this->assertSame('12.345.678-5', $guests[0]->id_document);
        $this->assertNull($guests[1]->id_document);
        $this->assertSame('Ana Pérez | 12.345.678-5', GuestLine::format($guests[0]->name, $guests[0]->id_document));
    }

    public function test_planilla_goloso_and_extras_on_their_own_rows_join_the_stay_above(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $row = fn (int $n, string $type, int $amount, array $more = []) => DB::table('historical_sales')->insertGetId($more + ['source' => 'planilla-test', 'source_row' => $n, 'sold_on' => '2026-06-12', 'sale_type' => $type, 'amount_main' => $amount]);
        $row(1, 'ALOJAMIENTO', 30000, ['guests_count' => 2, 'starts_time' => '20:00']);
        $row(2, 'EXTRA CORE', 17500, ['detail' => 'GOLOSO', 'quantity' => 1]);
        $row(3, 'EXTRAS', 7000, ['detail' => 'Cerveza']);
        $row(4, 'ALOJAMIENTO', 36000, ['guests_count' => 2, 'starts_time' => '22:00']);
        $row(5, 'EXTRA CORE', 15000, ['detail' => 'HORA EXTRA', 'quantity' => 1]);
        // Otro día: no se une a la estadía de arriba.
        $row(6, 'EXTRA CORE', 17500, ['detail' => 'GOLOSO', 'sold_on' => '2026-06-13']);

        $page = $this->get(route('admin.analytics.customers', ['preset' => 'all']))->assertOk();
        $this->assertSame(1, $page->viewData('party')->firstWhere('label', '3 o más personas')['count']);
        $added = $page->viewData('added')->pluck('count', 'label');
        $this->assertSame([1, 1, 1], [$added['Persona adicional (goloso)'], $added['Hora extra'], $added['Consumos (bebidas, preservativos…)']]);
        // Venta por estadía: (30.000 + 17.500 + 7.000 + 36.000 + 15.000) / 2.
        $this->assertSame(52750, $page->viewData('kpis')['ticket']);
    }

    public function test_a_customer_found_in_the_old_planilla_by_rut_is_not_counted_as_new(): void
    {
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $known = Customer::create(['name' => 'Ya Venía', 'phone_e164' => '+56955555511', 'rut' => '12345678-5', 'document_type' => 'rut']);
        $fresh = Customer::create(['name' => 'Primera Vez', 'phone_e164' => '+56955555512', 'rut' => '11111111-1', 'document_type' => 'rut']);
        // En la planilla (antes del sistema) el primero vino en junio, con el RUT escrito con puntos.
        $saleId = DB::table('historical_sales')->insertGetId(['source' => 'resumen-junio', 'source_row' => 1, 'sold_on' => '2026-06-12', 'sale_type' => 'ALOJAMIENTO', 'amount_main' => 30000]);
        DB::table('historical_guests')->insert(['historical_sale_id' => $saleId, 'name' => 'Ya Venía', 'document' => Rut::normalize('12.345.678-5'), 'document_kind' => 'rut', 'is_holder' => true]);

        $today = now();
        $this->travelTo(Carbon::parse('2026-03-01 09:00'));
        $this->booking(['customer' => $known, 'starts_at' => Carbon::parse('2026-08-03 12:00')]);
        $this->booking(['customer' => $fresh, 'starts_at' => Carbon::parse('2026-08-10 12:00')]);
        $this->travelTo($today);

        $page = $this->get(route('admin.analytics.customers', ['from' => '2026-08-01', 'to' => '2026-08-31']))->assertOk();
        $kpis = $page->viewData('kpis');
        // Un solo historial: la vuelta de junio (planilla) a agosto (sistema) son 52 días.
        $this->assertSame(52, $kpis['median_gap']);
        $this->assertSame(1, $page->viewData('gapBuckets')->firstWhere('label', '31 a 60 días')['count']);
        $august = $page->viewData('monthly')->firstWhere('month', '2026-08');
        $this->assertSame([2, 1, 1, 50], [$august['people'], $august['new'], $august['returning'], $august['rate']]);
        // Con ventana fija: en los 30 días previos nadie había venido; 60 y 90 días antes de agosto aún no había datos.
        $this->assertSame(['back' => 0, 'pct' => 0], $august['windows'][30]);
        $this->assertNull($august['windows'][60]);
        $this->assertNull($august['windows'][90]);
        $this->assertSame(['days' => 15, 'eligible' => 1, 'back' => 0, 'pct' => 0], $page->viewData('retention')->first());
        $this->assertSame(2, $kpis['people']);
        $this->assertSame(1, $kpis['new']);       // solo el que nunca vino
        $this->assertSame(1, $kpis['repeaters']); // el de la planilla ya había venido
        // La etiqueta de la ficha (CLIENTE NUEVO) también cuenta la planilla.
        $this->assertNotSame('nuevo', $known->segment()['type']);
        $this->assertSame(2, $known->segment()['total_stays']);
        $this->assertSame('nuevo', $fresh->segment()['type']);
    }

    public function test_analytics_segment_counts_in_bulk_match_each_customer_segment(): void
    {
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $known = Customer::create(['name' => 'Ya Venía', 'phone_e164' => '+56955555511', 'rut' => '12345678-5', 'document_type' => 'rut']);
        $regular = Customer::create(['name' => 'Frecuente', 'phone_e164' => '+56955555513']);
        $saleId = DB::table('historical_sales')->insertGetId(['source' => 'resumen-junio', 'source_row' => 1, 'sold_on' => '2026-06-12', 'sale_type' => 'ALOJAMIENTO', 'amount_main' => 30000]);
        DB::table('historical_guests')->insert(['historical_sale_id' => $saleId, 'name' => 'Ya Venía', 'document' => Rut::normalize('12.345.678-5'), 'document_kind' => 'rut', 'is_holder' => true]);

        $today = now();
        $this->travelTo(Carbon::parse('2026-03-01 09:00'));
        $this->booking(['customer' => $known, 'starts_at' => Carbon::parse('2026-08-03 12:00')]);
        foreach (['2026-09-07', '2026-09-21', '2026-10-05', '2026-10-19'] as $day) {
            $this->booking(['customer' => $regular, 'starts_at' => Carbon::parse($day.' 12:00')]);
        }
        $this->booking(['starts_at' => Carbon::parse('2026-08-10 12:00')]); // el cliente base: 1 estadía
        $this->travelTo(Carbon::parse('2026-10-25 12:00'));

        $expected = ['nuevo' => 0, 'frecuente' => 0, 'ocasional' => 0, 'esporadico' => 0];
        foreach (Customer::all() as $customer) {
            $expected[$customer->segment()['type']]++;
        }
        $segments = new \ReflectionMethod(AnalyticsController::class, 'segments');
        $this->assertSame($expected, $segments->invoke(new AnalyticsController));
        $this->assertGreaterThan(1, count(array_filter($expected)), 'el ejemplo debe cubrir más de un segmento');
        $this->travelTo($today);
    }

    public function test_customer_behavior_page_counts_new_returning_and_at_risk_clients(): void
    {
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $loyal = $this->customer;
        $newbie = Customer::create(['name' => 'Cliente Nuevo', 'phone_e164' => '+56955555501']);
        $returning = Customer::create(['name' => 'Cliente Que Vuelve', 'phone_e164' => '+56955555502']);

        // Las estadías son del pasado: se crean viajando a esa fecha y se vuelve al "hoy" del test.
        $today = now();
        $this->travelTo(Carbon::parse('2026-03-01 09:00'));
        // El "fiel" vino 3 veces cada ~2 semanas y lleva meses sin volver; el "que vuelve" ya había venido antes del rango.
        foreach (['2026-04-06', '2026-04-20', '2026-05-04'] as $day) {
            $this->booking(['customer' => $loyal, 'starts_at' => Carbon::parse($day.' 12:00')]);
        }
        $this->booking(['customer' => $returning, 'starts_at' => Carbon::parse('2026-07-06 12:00')]);
        $this->booking(['customer' => $returning, 'starts_at' => Carbon::parse('2026-08-03 12:00')]);
        $this->booking(['customer' => $newbie, 'starts_at' => Carbon::parse('2026-08-10 12:00')]);

        $this->travelTo($today);
        $page = $this->get(route('admin.analytics.customers', ['from' => '2026-08-01', 'to' => '2026-08-31']));
        $page->assertOk()->assertSee('Comportamiento de clientes');
        $data = $page->viewData('kpis');
        $this->assertSame(2, $data['people']);      // newbie + returning vinieron en agosto
        $this->assertSame(1, $data['new']);         // solo newbie es la primera vez
        $this->assertSame(1, $data['repeaters']);   // returning ya había venido antes
        $this->assertSame(50, $data['repeat_rate']);
        // En riesgo: el fiel (3 visitas cada ~14 días, meses sin volver) y el que vuelve (cada ~28 días, ya van 58); el recién llegado no.
        $this->assertSame(2, $data['at_risk']);
        $this->assertSame($loyal->id, $page->viewData('risk')->first()['customer']->id);
    }

    public function test_analytics_pending_balance_counts_unpaid_stays_in_the_range(): void
    {
        $owing = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $this->booking(['starts_at' => Carbon::parse('2026-10-12 12:00')]); // fuera del rango
        $cancelled = $this->booking(['starts_at' => Carbon::parse('2026-10-05 15:00')]);
        $cancelled->update(['booking_status' => 'CANCELADA']);

        // Antes salía siempre $0: el saldo se calculaba solo con las reservas ya pagadas completas.
        $pending = new \ReflectionMethod(AnalyticsController::class, 'pending');
        $result = $pending->invoke(new AnalyticsController,
            Carbon::parse('2026-10-01', 'America/Santiago')->startOfDay(), Carbon::parse('2026-10-10', 'America/Santiago')->endOfDay(), null);

        $this->assertSame(['balance' => (int) $owing->price_final, 'balance_count' => 1], $result);
    }

    public function test_analytics_months_before_the_system_come_from_the_old_planilla(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 12:00'));
        DB::table('historical_sales')->insert([
            ['source' => 'planilla', 'source_row' => 1, 'sold_on' => '2026-09-10', 'sale_type' => 'ALOJAMIENTO', 'amount_main' => 30000, 'amount_extras' => 0],
            ['source' => 'planilla', 'source_row' => 2, 'sold_on' => '2026-09-11', 'sale_type' => 'EXTRAS', 'amount_main' => 0, 'amount_extras' => 5000],
        ]);

        $monthly = new \ReflectionMethod(AnalyticsController::class, 'monthlyComparison');
        $rows = $monthly->invoke(new AnalyticsController, 'revenue', null)['rows'];

        // Antes salían 12 meses en $0; ahora parte en el primer mes con datos (la planilla).
        $this->assertSame(['Sep. 2026', 'Oct. 2026', 'Nov. 2026'], $rows->pluck('label')->all());
        $this->assertEquals(['value' => 35000, 'count' => 1, 'source' => 'planilla'], array_intersect_key($rows->first(), array_flip(['value', 'count', 'source'])));
        $this->assertSame('sistema', $rows->last()['source']);

        // Producción guarda la caché en la base y no deja leer objetos de vuelta
        // (cache.serializable_classes = false): la segunda carga, ya desde la caché, no debe romperse.
        config(['cache.default' => 'file', 'cache.serializable_classes' => false]);
        \Illuminate\Support\Facades\Cache::flush();
        foreach ([1, 2] as $load) {
            $again = $monthly->invoke(new AnalyticsController, 'revenue', null)['rows'];
            $this->assertSame(['Sep. 2026', 'Oct. 2026', 'Nov. 2026'], $again->pluck('label')->all(), 'carga '.$load);
        }
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $segments = new \ReflectionMethod(AnalyticsController::class, 'segments');
        foreach ([1, 2] as $load) {
            $this->assertIsInt($segments->invoke(new AnalyticsController)['nuevo']);
        }
        \Illuminate\Support\Facades\Cache::flush();
    }

    public function test_records_extras_and_returning_clients_keep_adding_system_days_after_the_planilla(): void
    {
        // Planilla hasta el 28-sep; luego una estadía pagada en el sistema el 5-oct (lunes).
        $saleId = DB::table('historical_sales')->insertGetId(['source' => 'planilla', 'source_row' => 1, 'sold_on' => '2026-09-28', 'sale_type' => 'ALOJAMIENTO', 'amount_main' => 30000, 'amount_extras' => 0]);
        DB::table('historical_guests')->insert(['historical_sale_id' => $saleId, 'name' => 'Cliente Fiel', 'document' => Rut::normalize('12.345.678-5'), 'document_kind' => 'rut', 'is_holder' => true]);
        $this->customer->update(['rut' => '12345678-5', 'document_type' => 'rut']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $debit->id, 'amount' => (int) $booking->price_final, 'status' => 'aprobado', 'voucher_number' => '1']);
        $this->travelTo(Carbon::parse('2026-10-06 12:00'));
        $this->actingAs(User::factory()->create(['role' => 'soporte']));

        // Récords: el día del sistema aparece junto a los de la planilla.
        $records = $this->get(route('admin.analytics.records', ['desde' => '2026-09', 'hasta' => '2026-10']))->assertOk()->viewData('records');
        $this->assertSame(2, $records['days_with_sales']);
        $this->assertSame(30000 + (int) $booking->price_final, $records['total']);

        // Extras por mes: octubre sale del sistema.
        $rows = $this->get(route('admin.analytics.extras'))->assertOk()->viewData('rows');
        $this->assertSame(['2026-09', '2026-10'], $rows->map(fn ($r) => $r['month']->format('Y-m'))->all());
        $this->assertSame('sistema', $rows->last()['source']);

        // Clientes que vuelven: la persona de la planilla volvió por el sistema.
        $people = app(HistoricalCustomerAnalysis::class)->withSystem()
            ->people(Carbon::parse('2026-09-01'), Carbon::parse('2026-10-31'));
        $this->assertSame(2, $people->firstWhere('document', Rut::normalize('12.345.678-5'))['visits']);
    }

    public function test_extras_by_month_separates_typed_consumos_extra_guests_and_lodging_adjustments(): void
    {
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $booking->update(['extra_guests_fee' => 5000]);
        foreach (['Hora adicional (1 hora)' => 15000, '2 Cerveza Stella + 2 Agua 600 cc' => 6000, 'Sube a MAX' => 6000] as $description => $amount) {
            BookingAddon::create(['booking_id' => $booking->id, 'description' => $description, 'quantity' => 1, 'amount' => $amount]);
        }
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $debit->id, 'amount' => (int) $booking->price_final + 27000, 'status' => 'aprobado', 'voucher_number' => '1']);
        $this->travelTo(Carbon::parse('2026-10-20 12:00'));
        $this->actingAs(User::factory()->create(['role' => 'soporte']));

        $row = $this->get(route('admin.analytics.extras'))->assertOk()->viewData('rows')->last();

        // Antes: la cerveza escrita a mano y el "Sube a" iban a extras core, y la persona adicional no estaba.
        $this->assertSame(6000, $row['extras']);
        $this->assertSame(15000 + 5000, $row['core']);
        $this->assertSame((int) $booking->price_final - 5000 + 6000, $row['lodging']);
    }

    public function test_extras_by_month_compares_the_running_month_with_the_same_days_before(): void
    {
        DB::table('historical_sales')->insert([
            ['source' => 'planilla', 'source_row' => 1, 'sold_on' => '2026-10-02', 'sale_type' => 'ALOJAMIENTO', 'amount_main' => 30000, 'amount_extras' => 0],
            ['source' => 'planilla', 'source_row' => 2, 'sold_on' => '2026-10-02', 'sale_type' => 'EXTRAS', 'amount_main' => 0, 'amount_extras' => 4000],
            ['source' => 'planilla', 'source_row' => 3, 'sold_on' => '2026-10-25', 'sale_type' => 'EXTRAS', 'amount_main' => 0, 'amount_extras' => 10000],
        ]);
        // Un cobro por daños anotado como «extra core» no es venta de extras (31-oct, $300.000).
        DB::table('historical_sales')->insert(['source' => 'planilla', 'source_row' => 4, 'sold_on' => '2026-10-31', 'sale_type' => 'EXTRA CORE', 'amount_main' => 300000, 'amount_extras' => 0, 'notes' => 'Reparación por daños inferidos']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        BookingAddon::create(['booking_id' => $booking->id, 'description' => '2 Cerveza Stella 330 cc', 'quantity' => 1, 'amount' => 6000]);
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $debit->id, 'amount' => (int) $booking->price_final + 6000, 'status' => 'aprobado', 'voucher_number' => '1']);
        $this->travelTo(Carbon::parse('2026-11-10 12:00'));
        $this->actingAs(User::factory()->create(['role' => 'soporte']));

        $page = $this->get(route('admin.analytics.extras'))->assertOk()->assertSee('Volumen de extras');
        $nov = $page->viewData('rows')->last();

        // Antes quedaba "—": noviembre (hasta el 2) contra el 1 y 2 de octubre ($4.000), no contra octubre completo.
        $this->assertSame(50, $nov['change_extras']);
        $this->assertSame('2026-10-02', $nov['compared_to']->toDateString());
        $this->assertSame(6000, $nov['all']);
        $this->assertSame(4000, $nov['base_all']);
        $oct = $page->viewData('rows')->first();
        $this->assertSame([14000, 0, 300000], [$oct['extras'], $oct['core'], $oct['damages']]);
    }

    public function test_analytics_compares_a_running_period_with_the_same_stretch_before(): void
    {
        $this->travelTo(Carbon::parse('2026-11-12 23:30', 'America/Santiago'));
        $method = new \ReflectionMethod(AnalyticsController::class, 'previousRange');
        $c = new AnalyticsController;
        $tz = 'America/Santiago';

        // Este mes (1 al 12 de noviembre, en curso) vs 1 al 12 de octubre hasta la misma hora.
        [$from, $to] = $method->invoke($c, Carbon::parse('2026-11-01', $tz)->startOfDay(), Carbon::parse('2026-11-12', $tz)->endOfDay(), 'this_month');
        $this->assertSame(['2026-10-01 00:00', '2026-10-12 23:30'], [$from->format('Y-m-d H:i'), $to->format('Y-m-d H:i')]);

        // Hoy (en curso) vs ayer hasta la misma hora, no ayer completo.
        [$from, $to] = $method->invoke($c, Carbon::parse('2026-11-12', $tz)->startOfDay(), Carbon::parse('2026-11-12', $tz)->endOfDay(), 'today');
        $this->assertSame(['2026-11-11 00:00', '2026-11-11 23:30'], [$from->format('Y-m-d H:i'), $to->format('Y-m-d H:i')]);

        // Un mes cerrado se compara con el mes anterior completo.
        [$from, $to] = $method->invoke($c, Carbon::parse('2026-10-01', $tz)->startOfDay(), Carbon::parse('2026-10-31', $tz)->endOfDay(), 'last_month');
        $this->assertSame(['2026-09-01', '2026-09-30'], [$from->toDateString(), $to->toDateString()]);
    }

    public function test_how_customers_arrive_has_its_own_section_with_channels_and_change(): void
    {
        foreach (['2026_08_18_120020_create_tracking_data_table.php' => 'tracking_data', '2026_11_11_130000_create_booking_ad_origins_table.php' => 'booking_ad_origins'] as $file => $table) {
            if (! Schema::hasTable($table)) {
                (require database_path('migrations/'.$file))->up();
            }
        }
        foreach (['2026_11_03_000000_add_marketing_tracking.php', '2026_11_10_120000_add_google_click_ids_to_tracking_data.php', '2026_11_11_160000_add_ctwa_to_booking_ad_origins.php'] as $file) {
            try {
                (require database_path('migrations/'.$file))->up();
            } catch (\Throwable) {
            }
        }
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $debit->id, 'amount' => (int) $booking->price_final, 'status' => 'aprobado', 'voucher_number' => '1']);
        // Por ahora solo soporte (13-nov): administración no la ve.
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $this->get(route('admin.analytics.channels'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'soporte']));

        $page = $this->get(route('admin.analytics.channels', ['from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()->assertSee('Cómo llegan los clientes');
        $row = $page->viewData('table')->first();
        $this->assertSame(1, $row['count']);
        $this->assertSame((int) $booking->price_final, $row['value']);
        $this->assertNull($row['delta']); // septiembre no vendió por ese canal
        $this->assertSame(1, $page->viewData('byOrigin')['total']);
    }

    public function test_clients_that_return_lives_inside_analytics_for_soporte_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'soporte']));
        $this->get(route('admin.analytics.customers'))->assertOk()->assertSee('Clientes que vuelven');
        $this->get(route('admin.analytics.returning'))->assertOk()->assertSee('Clientes que vuelven');
        $this->get(route('admin.analytics.records'))->assertOk()->assertSee('Récords de venta');
        $this->get(route('admin.analytics.extras'))->assertOk()->assertSee('Extras por mes');
        app(HistoricalSalesImporter::class)->import(__DIR__.'/../fixtures/planilla_ventas_ejemplo.csv', 'planilla-2026-10', 2026);
        $this->get(route('admin.analytics.records'))->assertOk()->assertSee('Récord por día de la semana')->assertSee('Los 10 días de mayor venta');
        $this->get(route('admin.analytics.extras'))->assertOk()->assertSee('Extras vendidos por mes')->assertSee('Extras por estadía');
        $this->get('/admin/historico/clientes')->assertRedirect('/admin/analytics/clientes-que-vuelven');

        // Muestra nombres y RUT: el administrador no ve la pestaña ni entra.
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $this->get(route('admin.analytics.customers'))->assertOk()->assertDontSee('Clientes que vuelven');
        $this->get(route('admin.analytics.returning'))->assertForbidden();
    }

    public function test_booking_code_does_not_collide_after_deleting_one_from_the_middle(): void
    {
        $first = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $second = $this->booking(['starts_at' => Carbon::parse('2026-10-05 14:00')]);
        $third = $this->booking(['starts_at' => Carbon::parse('2026-10-05 16:00')]);
        $this->assertSame(['00001', '00002', '00003'], [substr($first->code, -5), substr($second->code, -5), substr($third->code, -5)]);

        $first->delete();
        // Antes: contaba 2 reservas y volvía a generar ...00003, que ya existe (error 500).
        $fourth = $this->booking(['starts_at' => Carbon::parse('2026-10-05 18:00')]);
        $this->assertSame('00004', substr($fourth->code, -5));
    }

    public function test_monthly_summary_lists_each_sale_and_exports_csv(): void
    {
        // Cliente sin documento: el detalle lo marca como dato faltante.
        $this->customer->update(['rut' => null, 'document_type' => null]);
        $booking = $this->booking();
        $method = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $payment = app(PaymentService::class)->register($booking, $method, 20000, null, null, auth()->id());

        $page = $this->get(route('sales.monthly', '2026-10'));
        $page->assertOk()->assertSee($booking->code)->assertSee('Detalle de ventas')->assertSee('Tarjeta');

        $csv = $this->get(route('sales.monthly', ['month' => '2026-10', 'export' => 'detalle']));
        $csv->assertOk();
        $this->assertStringContainsString($booking->code, $csv->streamedContent());
        $this->assertStringContainsString('RUT / documento', $csv->streamedContent());

        $this->put(route('payments.document', $payment), ['voucher_number' => ' 4521 ', 'receipt_number' => ''])->assertSessionHasNoErrors();
        $payment->refresh();
        $this->assertSame('4521', $payment->voucher_number);
        $this->assertNull($payment->receipt_number);

        $again = $this->get(route('sales.monthly', '2026-10'));
        $again->assertSee('Voucher')->assertSee('4521');
    }

    public function test_analytics_ranks_categories_by_number_of_bookings(): void
    {
        $other = RoomCategory::create(['name' => 'MAX', 'display_order' => 9, 'base_capacity' => 2, 'max_capacity' => 4, 'extra_guest_from' => 3]);
        $maxRoom = Room::create(['room_category_id' => $other->id, 'name' => 'MAX 999', 'operational_status' => 'activa']);
        $make = fn (Room $room, int $price) => (new Booking(['price_final' => $price]))->setRelation('room', $room->load('category'))->setRelation('addons', collect());
        $current = collect([$make($this->room, 20000), $make($this->room, 20000), $make($maxRoom, 50000)]);
        $previous = collect([$make($this->room, 20000), $make($maxRoom, 50000), $make($maxRoom, 50000)]);

        $method = new \ReflectionMethod(AnalyticsController::class, 'byCategory');
        $rows = $method->invoke(app(AnalyticsController::class), $current, $previous);

        $this->assertSame([$this->room->category->name, 'MAX'], $rows->pluck('label')->all());
        $this->assertSame([2, 1], $rows->pluck('count')->all());
        $this->assertSame([1, 2], $rows->pluck('prev')->all());
        $this->assertSame(40000, $rows->first()['value']);
        $this->assertEqualsWithDelta(2 / 3, $rows->first()['share'], 0.001);
    }

    public function test_month_end_projection_counts_only_closed_days_by_itself(): void
    {
        $this->travelTo(Carbon::parse('2026-11-04 15:00', 'America/Santiago'));
        $first = Carbon::parse('2026-11-01', 'America/Santiago');
        $sales = [1 => 300000, 2 => 100000, 3 => 100000, 4 => 999999]; // el 4 es hoy: no cuenta todavía
        $daily = collect(range(1, 30))->map(fn ($d) => ['date' => $first->copy()->day($d), 'total' => $sales[$d] ?? 0]);
        $p = SalesProjection::forMonth($daily, $first);
        $this->assertSame(3, $p['closed_days']);
        $this->assertSame(5000000, $p['simple']); // 500.000 ÷ 3 × 30
        // Domingos a 300.000, lunes y martes a 100.000, el resto al promedio general.
        $this->assertSame(5066667, $p['by_weekday']);

        // Un mes que no es el actual no se proyecta.
        $this->assertNull(SalesProjection::forMonth($daily, Carbon::parse('2026-10-01', 'America/Santiago')));
    }

    public function test_only_fully_paid_stays_count_as_sales(): void
    {
        $paid = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $unpaid = $this->booking(['starts_at' => Carbon::parse('2026-10-12 12:00')]);
        $expired = $this->booking(['starts_at' => Carbon::parse('2026-10-19 12:00')]);
        $expired->update(['booking_status' => 'EXPIRADA']);
        $method = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        app(PaymentService::class)->register($paid, $method, (int) $paid->price_final, null, null, auth()->id());
        app(PaymentService::class)->register($unpaid, $method, 1000, null, null, auth()->id());   // solo un anticipo

        $totals = $this->get(route('sales.monthly', '2026-10'))->assertOk()->viewData('totals');

        $this->assertSame(1, $totals['rooms']);
        $this->assertSame((int) $paid->price_final, (int) $totals['total']);
        $this->assertSame((int) $paid->price_final + 1000, (int) $totals['cash_total']);   // la caja sí tiene los dos pagos
    }

    public function test_unpaid_consumption_does_not_remove_the_room_from_sales(): void
    {
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $method = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        app(PaymentService::class)->register($booking, $method, (int) $booking->price_final, null, null, auth()->id());
        $booking->addons()->create(['description' => 'Agua', 'quantity' => 1, 'amount' => 3000]);

        // Habitación pagada, consumo aún sin pagar: la habitación cuenta, el consumo no.
        $totals = $this->get(route('sales.monthly', '2026-10'))->viewData('totals');
        $this->assertSame(1, $totals['rooms']);
        $this->assertSame((int) $booking->price_final, (int) $totals['total']);
        $this->assertSame(0, (int) $totals['extras']);

        app(PaymentService::class)->register($booking->fresh(), $method, 3000, null, null, auth()->id());

        $totals = $this->get(route('sales.monthly', '2026-10'))->viewData('totals');
        $this->assertSame(3000, (int) $totals['extras'] + (int) $totals['core']);
        $this->assertSame((int) $booking->price_final + 3000, (int) $totals['total']);
    }

    public function test_admin_removes_a_wrongly_loaded_consumption_and_stock_comes_back(): void
    {
        (require database_path('migrations/2026_08_19_150001_add_inventory_to_products_table.php'))->up();
        if (! Schema::hasColumn('booking_addons', 'stock_deducted_at')) {
            (require database_path('migrations/2026_11_10_150000_add_stock_deducted_at_to_booking_addons.php'))->up();
        }
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $method = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        app(PaymentService::class)->register($booking, $method, (int) $booking->price_final, null, null, auth()->id());
        $booking->update(['checked_in_at' => Carbon::parse('2026-10-05 12:05'), 'booking_status' => 'CHECK_IN']);
        $beer = Product::create(['name' => 'Cerveza', 'price' => 3000, 'track_inventory' => true, 'stock' => 8, 'is_active' => true]);
        $addon = $booking->addons()->create(['product_id' => $beer->id, 'description' => '2 x Cerveza', 'quantity' => 2, 'amount' => 6000, 'stock_deducted_at' => now()]);

        // Sin motivo no se quita.
        $this->delete(route('addons.destroy', [$booking->code, $addon->id]), ['reason' => ''])->assertSessionHasErrors('reason');

        $this->delete(route('addons.destroy', [$booking->code, $addon->id]), ['reason' => 'Se cargó para cuadrar una diferencia'])
            ->assertRedirect(route('reservations.show', $booking->code));
        $this->assertSame(0, $booking->addons()->count());
        $this->assertSame(10, (int) $beer->fresh()->stock);
        $this->assertSame(0, $booking->fresh()->balanceDue());
        $this->assertSame(1, AuditLog::where('action', 'reserva.consumo_quitado')->count());

        // Un consumo ya pagado no se quita: dejaría un sobrepago.
        $paid = $booking->addons()->create(['description' => 'Agua', 'quantity' => 1, 'amount' => 1500]);
        app(PaymentService::class)->register($booking->fresh(), $method, 1500, null, null, auth()->id());
        $this->delete(route('addons.destroy', [$booking->code, $paid->id]), ['reason' => 'Prueba de sobrepago'])->assertSessionHasErrors('booking');
        $this->assertSame(1, $booking->addons()->count());

        // Se cargaron 3 cervezas sueltas pero el cliente pagó un pack: «Reemplazar por» deja el pago respaldado.
        if (! Schema::hasColumn('booking_addons', 'components')) {
            (require database_path('migrations/2026_10_27_130000_add_choice_items_to_combos.php'))->up();
        }
        $pack = \App\Models\Combo::create(['name' => 'Pack Brindis', 'price' => 1500, 'is_active' => true]);
        $this->delete(route('addons.destroy', [$booking->code, $paid->id]), ['reason' => 'Era el pack, no sueltas', 'replace_combo' => $pack->id])
            ->assertRedirect(route('reservations.show', $booking->code));
        $this->assertNull($booking->addons()->find($paid->id));
        $this->assertSame(1, $booking->addons()->count());
        $this->assertSame(0, $booking->fresh()->balanceDue());
        $paid = $booking->addons()->first();

        // Con el huésped adentro, administración puede dejar el precio en lo cobrado (cambio de pieza con diferencia).
        $paid->delete();
        $booking->payments()->where('amount', 1500)->delete();
        $real = (int) $booking->price_final - 1000;
        $first = $booking->payments()->first();
        $this->post(route('bookings.sale_correction', $booking->code), ['price_final' => $real, 'payments' => [$first->id => $real], 'reason' => 'Se cobró menos por cambio de pieza'])
            ->assertRedirect(route('reservations.show', $booking->code));
        $this->assertSame([$real, 0], [(int) $booking->fresh()->price_final, $booking->fresh()->balanceDue()]);
        $paid = $booking->addons()->create(['description' => 'Agua', 'quantity' => 1, 'amount' => 1500]);

        // Una venta finalizada también se puede regularizar (quitar lo que no se consumió).
        $booking->update(['booking_status' => 'FINALIZADA']);
        $extra = $booking->addons()->create(['description' => 'Gatorade', 'quantity' => 1, 'amount' => 2000]);
        $this->delete(route('addons.destroy', [$booking->code, $extra->id]), ['reason' => 'No lo consumieron'])
            ->assertRedirect(route('reservations.show', $booking->code));
        $this->assertNull($booking->addons()->find($extra->id));
        $expected = $booking->fresh()->balanceDue() > 0 ? 'PARCIALMENTE_PAGADA' : 'PAGADA';
        $this->assertSame($expected, $booking->fresh()->payment_status);

        // Recepción corrige dentro de 48 horas y siempre con motivo; después, solo administración.
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));
        $this->travelTo($booking->starts_at->copy()->addHours(49));
        $this->delete(route('addons.destroy', [$booking->code, $paid->id]), ['reason' => 'Pasó el plazo'])->assertSessionHasErrors('booking');
        $this->assertNotNull($booking->addons()->find($paid->id));
        $this->travelTo($booking->starts_at->copy()->addHours(2));
        $this->delete(route('addons.destroy', [$booking->code, $paid->id]), ['reason' => ''])->assertSessionHasErrors('reason');

        $this->travelTo($booking->payments()->where('status', 'aprobado')->first()->created_at->copy()->addHour());
        foreach (['2026_08_20_090001_add_loyalty_card_to_customers_table.php', '2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->get(route('reservations.show', $booking->code))->assertOk()
            ->assertSee('Quitar este consumo')->assertSee('Agregar venta o cobro que faltó')->assertSee('Anular este cobro')
            ->assertDontSee('Devolver este pago');

        // Anula un cobro mal anotado: deja de sumar y queda el motivo.
        $entry = $booking->payments()->where('status', 'aprobado')->first();
        $before = $booking->fresh()->paidAmount();
        $this->post(route('payments.void_entry', [$booking->code, $entry]), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('payments.void_entry', [$booking->code, $entry]), ['reason' => 'Anotado en la reserva equivocada'])->assertSessionHasNoErrors();
        $this->assertSame($before - (int) $entry->amount, $booking->fresh()->paidAmount());
        $this->assertDatabaseHas('audit_logs', ['action' => 'pago.anular_registro', 'entity_id' => (string) $booking->id]);

        // Agrega lo que faltó a la venta cerrada eligiendo el producto, aunque el sistema diga que no queda.
        $beer->update(['stock' => 0]);
        $count = $booking->addons()->count();
        $this->post(route('addons.store', $booking->code), ['item' => 'product:'.$beer->id, 'reason' => 'Se entregó y no se anotó'])->assertSessionHasNoErrors();
        $this->assertSame($count + 1, $booking->addons()->count());
        $this->assertSame(0, (int) $beer->fresh()->stock);
    }

    public function test_room_marked_occupied_by_hand_is_not_sellable(): void
    {
        $this->post(route('rooms.status', $this->room), ['operational_status' => 'ocupada', 'operational_note' => 'Entró con la planilla'])
            ->assertRedirect(route('rooms.board'));
        $this->assertSame('ocupada', $this->room->fresh()->operational_status);
        $this->assertFalse($this->room->fresh()->isOperational());
    }

    public function test_maintenance_needs_a_reason_that_is_cleared_when_the_room_is_back(): void
    {
        $this->from(route('rooms.board'))->post(route('rooms.status', $this->room), ['operational_status' => 'mantencion'])
            ->assertSessionHasErrors('operational_note');
        $this->assertSame('activa', $this->room->fresh()->operational_status);

        $this->post(route('rooms.status', $this->room), ['operational_status' => 'mantencion', 'operational_note' => 'Aire acondicionado en reparación'])
            ->assertRedirect(route('rooms.board'));
        $this->assertSame('Aire acondicionado en reparación', $this->room->fresh()->operational_note);

        $this->post(route('rooms.status', $this->room), ['operational_status' => 'activa']);
        $this->assertSame('activa', $this->room->fresh()->operational_status);
        $this->assertNull($this->room->fresh()->operational_note);
    }

    /** Resumen del día del tablero (método privado): se lee directo para no depender de toda la vista. */
    private function boardDailySummary(): array
    {
        $method = new \ReflectionMethod(RoomBoardController::class, 'dailySummary');

        return $method->invoke(app(RoomBoardController::class));
    }

    public function test_full_lifecycle_online_payment_then_consumption_keeps_sales_cash_and_board_consistent(): void
    {
        Cache::flush();
        config(['services.mercadopago.access_token' => 'TEST-token', 'services.mercadopago.webhook_secret' => 'sekret']);
        PaymentMethod::create(['code' => 'mercado_pago', 'name' => 'Mercado Pago', 'requires_external_id' => true]);
        $cash = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $this->travelTo(Carbon::parse('2026-11-02 11:00'));

        // 1) Reserva del catálogo: retenida y todavía sin pago -> no es venta.
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00'), 'origin' => 'catalogo']);
        $booking->update(['expires_at' => now()->addMinutes(10)]);
        $this->assertSame('PENDIENTE_PAGO', $booking->booking_status);
        $this->assertSame(0, $this->get(route('sales.monthly', '2026-11'))->viewData('totals')['rooms']);

        // 2) Mercado Pago avisa el pago completo -> confirmada, sin vencimiento, ya es venta y entra a caja.
        Http::fake(['api.mercadopago.com/v1/payments/9001' => Http::response(['id' => 9001, 'status' => 'approved', 'external_reference' => $booking->code, 'transaction_amount' => 20000])]);
        $this->mpWebhook('9001')->assertOk();
        $booking->refresh();
        $this->assertSame('CONFIRMADA', $booking->booking_status);
        $this->assertNull($booking->expires_at);
        $totals = $this->get(route('sales.monthly', '2026-11'))->viewData('totals');
        $this->assertSame([1, 20000, 20000], [$totals['rooms'], (int) $totals['total'], (int) $totals['cash_total']]);

        // 3) Check-in y consumo sin pagar: la habitación sigue siendo venta, el consumo no.
        $booking->update(['booking_status' => 'CHECK_IN', 'checked_in_at' => now()]);
        $booking->addons()->create(['description' => 'Cerveza', 'quantity' => 2, 'amount' => 5000]);
        $this->assertSame(5000, $booking->fresh()->balanceDue());
        $board = $this->boardDailySummary();
        $this->assertSame([1, 20000, 0], [$board['rooms_count'], $board['rooms_revenue'], $board['extras_revenue']]);

        // 4) Se paga el consumo en efectivo -> suma a la venta y a la caja, sin deuda.
        app(PaymentService::class)->register($booking->fresh(), $cash, 5000, null, null, auth()->id());
        $this->assertSame(0, $booking->fresh()->balanceDue());
        $totals = $this->get(route('sales.monthly', '2026-11'))->viewData('totals');
        $this->assertSame([25000, 5000, 25000], [(int) $totals['total'], (int) $totals['extras'] + (int) $totals['core'], (int) $totals['cash_total']]);
        $board = $this->boardDailySummary();
        $this->assertSame(5000, $board['extras_revenue'] + $board['core_revenue']);
    }

    public function test_late_online_payment_after_hold_expired_is_cash_but_not_a_sale_and_frees_the_slot(): void
    {
        Cache::flush();
        config(['services.mercadopago.access_token' => 'TEST-token', 'services.mercadopago.webhook_secret' => 'sekret']);
        $this->travelTo(Carbon::parse('2026-11-02 11:00'));
        $held = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00'), 'origin' => 'catalogo']);
        $held->update(['expires_at' => now()->addMinutes(10)]);

        // Pasados los 10 minutos (y revisado en Mercado Pago que no se pagó), otro cliente puede tomar el mismo horario.
        $this->travelTo(now()->addMinutes(11));
        Http::fake(['api.mercadopago.com/v1/payments/search*' => Http::response(['results' => []])]);
        $this->artisan('app:reservas-expirar')->assertSuccessful();
        $other = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00'), 'customer' => Customer::create(['name' => 'Otro', 'phone_e164' => '+56922222222'])]);
        $this->assertSame('EXPIRADA', $held->fresh()->booking_status);
        $this->assertNotSame($held->id, $other->id);

        // El pago del primero llega tarde: queda registrado y marcado para revisar, pero no es venta.
        Http::fake(['api.mercadopago.com/v1/payments/9002' => Http::response(['id' => 9002, 'status' => 'approved', 'external_reference' => $held->code, 'transaction_amount' => 20000])]);
        $this->mpWebhook('9002')->assertOk()->assertJsonPath('result', 'registrado_revisar');
        $this->assertSame('EXPIRADA', $held->fresh()->booking_status);
        $totals = $this->get(route('sales.monthly', '2026-11'))->viewData('totals');
        $this->assertSame(0, $totals['rooms']);
        $this->assertSame(20000, (int) $totals['cash_total']);
        $this->getJson(route('rooms.pass_scans'))->assertJsonFragment(['type' => 'pago', 'review' => true]);
    }

    public function test_expired_booking_can_be_reactivated_with_same_or_new_time_and_offers_the_pay_link(): void
    {
        Cache::flush();
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $this->travelTo(Carbon::parse('2026-11-02 11:00'));
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 14:00'), 'origin' => 'catalogo']);
        $booking->update(['booking_status' => 'EXPIRADA', 'expires_at' => now()->subMinutes(5)]);

        // La ficha ofrece reactivar, con la hora actual de la reserva.
        $this->get(route('reservations.show', $booking->code))->assertOk()
            ->assertSee('Reactivar reserva')->assertSee('value="14:00"', false);

        // Misma hora: vuelve a quedar pendiente con retención nueva y ofrece el link de pago.
        $this->post(route('bookings.reactivate', $booking->code), ['date' => '2026-11-02', 'time' => '14:00', 'hold_minutes' => 30])
            ->assertRedirect(route('reservations.show', $booking->code));
        $fresh = $booking->fresh();
        $this->assertSame('PENDIENTE_PAGO', $fresh->booking_status);
        $this->assertEquals(now()->addMinutes(30)->toDateTimeString(), $fresh->expires_at->toDateTimeString());
        $this->get(route('reservations.show', $booking->code))->assertSee(route('catalog.pay', $booking->pass_token), false);

        // Vence otra vez y esta vez se reactiva con otra hora: se reprograma.
        $fresh->update(['booking_status' => 'EXPIRADA', 'expires_at' => now()->subMinute()]);
        $this->post(route('bookings.reactivate', $booking->code), ['date' => '2026-11-02', 'time' => '16:00', 'hold_minutes' => 15])
            ->assertRedirect(route('reservations.show', $booking->code));
        $moved = $booking->fresh();
        $this->assertSame('PENDIENTE_PAGO', $moved->booking_status);
        $this->assertSame('16:00', $moved->starts_at->format('H:i'));
        $this->assertSame('17:00', $moved->ends_at->format('H:i'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.reactivar', 'entity_id' => $booking->id]);
    }

    public function test_regression_payment_on_expired_booking_reactivates_it_or_warns_if_the_slot_was_taken(): void
    {
        // 25-nov: Daniel Toro transfirió después de que su reserva venció. Recepción registró el pago,
        // pero la reserva siguió VENCIDA (fuera del tablero, con la pieza libre para otro).
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-11-02 11:00'));
        $method = PaymentMethod::create(['code' => 'transferencia', 'name' => 'Transferencia']);
        $pay = fn (Booking $b) => $this->post(route('payments.store', $b->code), [
            'payment_method_id' => $method->id, 'amount' => $b->balanceDue(), 'request_token' => (string) Str::uuid(), 'receipt_number' => '1',
        ]);

        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 14:00'), 'origin' => 'catalogo']);
        $booking->update(['booking_status' => 'EXPIRADA', 'expires_at' => now()->subMinutes(5)]);
        $pay($booking)->assertRedirect(route('reservations.show', $booking->code))->assertSessionHasNoErrors();
        $fresh = $booking->fresh();
        $this->assertSame('CONFIRMADA', $fresh->booking_status);
        $this->assertSame('PAGADA', $fresh->payment_status);
        $this->assertNull($fresh->expires_at);
        $this->assertSame('14:00', $fresh->starts_at->format('H:i'));

        // Reactivar a mano una vencida que ya estaba pagada no se cae: queda confirmada al tiro.
        $fresh->update(['booking_status' => 'EXPIRADA']);
        $this->post(route('bookings.reactivate', $booking->code), ['date' => '2026-11-02', 'time' => '14:00', 'hold_minutes' => 15])
            ->assertRedirect(route('reservations.show', $booking->code))->assertSessionHasNoErrors();
        $this->assertSame('CONFIRMADA', $booking->fresh()->booking_status);

        // Si otro cliente tomó la pieza en ese horario: el pago queda, la reserva sigue vencida y se avisa.
        $late = $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00'), 'origin' => 'catalogo', 'customer' => Customer::create(['name' => 'Tarde', 'phone_e164' => '+56944444444'])]);
        $late->update(['booking_status' => 'EXPIRADA', 'expires_at' => now()->subMinutes(5)]);
        $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00'), 'customer' => Customer::create(['name' => 'Otro', 'phone_e164' => '+56955555555'])]);
        $pay($late)->assertRedirect(route('reservations.show', $late->code))->assertSessionHasErrors('reactivar');
        $this->assertSame('EXPIRADA', $late->fresh()->booking_status);
        $this->assertSame('PAGADA', $late->fresh()->payment_status);
    }

    public function test_cancelled_paid_booking_can_be_moved_to_a_new_date_keeping_its_payment(): void
    {
        // 9-dic: HH-20261209-00017 pagó en línea y canceló; quería venir otro día en vez de la devolución.
        Cache::flush();
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->travelTo(Carbon::parse('2026-11-02 11:00'));
        $method = PaymentMethod::create(['code' => 'transferencia', 'name' => 'Transferencia']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 14:00'), 'origin' => 'catalogo']);
        $this->post(route('payments.store', $booking->code), [
            'payment_method_id' => $method->id, 'amount' => $booking->balanceDue(), 'request_token' => (string) Str::uuid(), 'receipt_number' => '1',
        ])->assertSessionHasNoErrors();
        $paid = $booking->fresh()->paidAmount();
        $this->post(route('bookings.cancel', $booking->code), ['reason' => 'no puede venir'])->assertSessionHasNoErrors();
        $this->assertSame('CANCELADA', $booking->fresh()->booking_status);

        // Otro cliente toma el horario original: igual se puede mover a otra hora.
        $this->booking(['starts_at' => Carbon::parse('2026-11-02 14:00'), 'customer' => Customer::create(['name' => 'Otro', 'phone_e164' => '+56922222222'])]);

        $this->get(route('reservations.show', $booking->code))->assertOk()->assertSee('Pasar a nueva fecha');
        $this->post(route('bookings.reactivate', $booking->code), ['date' => '2026-11-02', 'time' => '16:00', 'hold_minutes' => 15])
            ->assertRedirect(route('reservations.show', $booking->code))->assertSessionHasNoErrors();
        $moved = $booking->fresh();
        $this->assertSame('CONFIRMADA', $moved->booking_status);
        $this->assertNull($moved->expires_at);
        $this->assertSame('2026-11-02 16:00', $moved->starts_at->format('Y-m-d H:i'));
        $this->assertSame($paid, $moved->paidAmount());
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.reactivar', 'entity_id' => $booking->id]);

        // Una cancelada sin pago no se reactiva: se crea una reserva nueva.
        $unpaid = $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00'), 'customer' => Customer::create(['name' => 'Sin pago', 'phone_e164' => '+56933333333'])]);
        $unpaid->update(['booking_status' => 'CANCELADA']);
        $this->get(route('reservations.show', $unpaid->code))->assertOk()->assertDontSee('Pasar a nueva fecha');
        $this->post(route('bookings.reactivate', $unpaid->code), ['date' => '2026-11-03', 'time' => '18:00', 'hold_minutes' => 15])
            ->assertSessionHasErrors('reactivar');
        $this->assertSame('CANCELADA', $unpaid->fresh()->booking_status);
    }

    public function test_store_credit_from_a_cancelled_paid_booking_moves_the_payment_and_keeps_the_rest(): void
    {
        Cache::flush();
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->travelTo(Carbon::parse('2026-11-02 11:00'));
        $method = PaymentMethod::create(['code' => 'transferencia', 'name' => 'Transferencia']);
        $pay = fn (Booking $b, int $amount) => $this->post(route('payments.store', $b->code), [
            'payment_method_id' => $method->id, 'amount' => $amount, 'request_token' => (string) Str::uuid(), 'receipt_number' => '1',
        ])->assertSessionHasNoErrors();

        $source = $this->booking(['starts_at' => Carbon::parse('2026-11-02 14:00'), 'origin' => 'catalogo']);
        $price = (int) $source->price_final;
        $pay($source, $price);
        $paidAt = $source->payments()->first()->created_at;
        $this->post(route('bookings.cancel', $source->code))->assertSessionHasNoErrors();

        // Crear el código por lo pagado, con 30 días de vigencia.
        $this->get(route('reservations.show', $source->code))->assertSee('Crear código de saldo a favor');
        $this->post(route('store_credits.store', $source->code))->assertSessionHasNoErrors();
        $credit = \App\Models\StoreCredit::firstOrFail();
        $this->assertSame($price, (int) $credit->balance);
        $this->assertSame('2026-12-02', $credit->expires_at->toDateString());
        $this->get(route('reservations.show', $source->code))->assertSee($credit->code)->assertSee('Enviar código por WhatsApp')->assertDontSee('Pasar a nueva fecha');
        $this->post(route('store_credits.store', $source->code))->assertSessionHasErrors('saldo_favor');

        // Con el código vigente no se devuelve el pago ni se reprograma la cancelada.
        $payment = $source->payments()->first();
        $this->post(route('payments.refund', [$source->code, $payment]), ['reason' => 'x'])->assertSessionHasErrors('booking');
        $this->post(route('bookings.reactivate', $source->code), ['date' => '2026-11-02', 'time' => '16:00', 'hold_minutes' => 15])->assertSessionHasErrors('reactivar');

        // Nueva reserva que ya tiene $5.000 abonados: el código cubre el resto y le sobra.
        $target = $this->booking(['starts_at' => Carbon::parse('2026-11-02 16:00'), 'customer' => Customer::create(['name' => 'Mismo', 'phone_e164' => '+56977777777'])]);
        $pay($target, 5000);
        $this->get(route('reservations.show', $target->code))->assertSee('Usar saldo a favor');
        $this->post(route('store_credits.apply', $target->code), ['credit_code' => strtolower($credit->code)])->assertSessionHasNoErrors();

        $target->refresh();
        $this->assertSame(0, $target->balanceDue());
        $this->assertSame('CONFIRMADA', $target->booking_status);
        $this->assertSame(5000, (int) $credit->fresh()->balance);
        $this->assertSame(5000, $source->fresh()->paidAmount());
        // El dinero no se duplica: la suma de pagos aprobados es lo que realmente entró, con su fecha de cobro.
        $this->assertSame($price + 5000, (int) \App\Models\Payment::where('status', 'aprobado')->sum('amount'));
        $moved = $target->payments()->where('notes', 'like', 'Saldo a favor%')->firstOrFail();
        $this->assertSame($price - 5000, (int) $moved->amount);
        $this->assertEquals($paidAt->toDateTimeString(), $moved->created_at->toDateTimeString());

        // Una reserva sin saldo pendiente no usa el código; uno inventado tampoco sirve.
        $this->post(route('store_credits.apply', $target->code), ['credit_code' => $credit->code])->assertSessionHasErrors('saldo_favor');
        $other = $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00'), 'customer' => Customer::create(['name' => 'Otro', 'phone_e164' => '+56988888888'])]);
        $this->post(route('store_credits.apply', $other->code), ['credit_code' => 'SF-AAAAAA'])->assertSessionHasErrors('saldo_favor');

        // Vencido a los 30 días: ya no se usa.
        $this->travelTo(Carbon::parse('2026-12-03 10:00'));
        $this->post(route('store_credits.apply', $other->code), ['credit_code' => $credit->code])->assertSessionHasErrors('saldo_favor');
        $this->travelTo(Carbon::parse('2026-11-02 12:00'));

        // Anularlo (administrador) libera la devolución del sobrante.
        $this->post(route('store_credits.void', $credit), ['void_reason' => 'prefiere la devolución'])->assertSessionHasNoErrors();
        $this->assertSame('anulado', $credit->fresh()->status);
        $this->post(route('store_credits.apply', $other->code), ['credit_code' => $credit->code])->assertSessionHasErrors('saldo_favor');
        $this->assertDatabaseHas('audit_logs', ['action' => 'saldo_favor.usar']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'saldo_favor.anular']);
    }

    public function test_aseo_control_traces_each_checkout_to_its_cleaning_room_history_and_staff_sheet(): void
    {
        foreach (['2026_09_22_010022_add_pin_to_staff_table.php', '2026_09_22_010843_add_last_qr_scan_to_staff_table.php', '2026_09_22_012410_create_staff_shift_logs_table.php',
            '2026_09_25_231158_add_user_id_to_staff_shift_logs_table.php',
            '2026_09_15_231000_create_room_inspections_table.php', '2026_09_15_234000_add_round_details_to_room_inspections.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        \Illuminate\Support\Facades\Schema::create('room_cleanings', function ($t) {
            $t->id(); $t->foreignId('room_id'); $t->foreignId('staff_id'); $t->timestamp('started_at'); $t->timestamp('finished_at')->nullable(); $t->text('notes')->nullable(); $t->timestamps();
        });
        \Illuminate\Support\Facades\Schema::create('cleaning_photos', function ($t) {
            $t->id(); $t->foreignId('room_cleaning_id'); $t->string('mime', 30); $t->longText('data'); $t->unsignedInteger('size'); $t->timestamp('created_at')->nullable();
        });
        $admin = User::factory()->create(['role' => 'administrador', 'name' => 'Recepción Uno']);
        $this->actingAs($admin);
        $ana = \App\Models\Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        \App\Models\Staff::create(['name' => 'Bea', 'role' => 'Mucama', 'is_active' => true]);

        // Salida 1: Ana escanea el aseo (5 min después de la salida, 25 min) y recepción lo da por listo.
        $first = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $first->update(['checked_in_at' => Carbon::parse('2026-11-02 12:00'), 'checked_out_at' => Carbon::parse('2026-11-02 13:00'), 'booking_status' => 'FINALIZADA']);
        $cleaning = \App\Models\RoomCleaning::create(['room_id' => $this->room->id, 'staff_id' => $ana->id, 'started_at' => Carbon::parse('2026-11-02 13:05'), 'finished_at' => Carbon::parse('2026-11-02 13:30'), 'notes' => 'Faltaba una toalla']);
        AuditLog::create(['user_id' => $admin->id, 'action' => 'habitacion.aseo_listo', 'entity_type' => 'Room', 'entity_id' => $this->room->id, 'new_value' => ['cleaned_by' => 'Ana'], 'created_at' => Carbon::parse('2026-11-02 13:40')]);
        // Salida 2: recepción la da por lista a nombre de Bea, sin que nadie escanee.
        $second = $this->booking(['starts_at' => Carbon::parse('2026-11-02 15:00')]);
        $second->update(['checked_in_at' => Carbon::parse('2026-11-02 15:00'), 'checked_out_at' => Carbon::parse('2026-11-02 16:00'), 'booking_status' => 'FINALIZADA']);
        AuditLog::create(['user_id' => $admin->id, 'action' => 'habitacion.aseo_listo', 'entity_type' => 'Room', 'entity_id' => $this->room->id, 'new_value' => ['cleaned_by' => 'Bea'], 'created_at' => Carbon::parse('2026-11-02 16:30')]);
        $this->travelTo(Carbon::parse('2026-11-02 18:00'));
        \App\Models\RoomInspection::create(['room_id' => $this->room->id, 'inspected_by' => 'Turno noche', 'checklist' => [], 'needs_maintenance' => true, 'defects' => 'Luz quemada']);

        $log = $this->get(route('aseo.control.log', ['periodo' => 'hoy']))->assertOk()->assertSee('Control de aseo')->assertSee('Sin registro de mucama');
        $summary = $log->viewData('summary');
        $this->assertSame(2, $summary['exits']);
        $this->assertSame(1, $summary['cleanings']);
        $this->assertSame(1, $summary['no_record']);
        $row = $log->viewData('rows')->firstWhere('cleaning.id', $cleaning->id);
        $this->assertSame($first->id, $row['booking']->id);
        $this->assertSame(5, $row['wait']);
        $this->assertSame(25, $row['minutes']);
        $this->assertSame('Recepción Uno', $row['ready_by']);
        $this->assertSame('Bea', $log->viewData('rows')->firstWhere('no_record', true)['staff_name']);

        // Filtro por mucama y descarga para Excel.
        $this->assertCount(1, $this->get(route('aseo.control.log', ['periodo' => 'hoy', 'mucama' => $ana->id]))->viewData('rows'));
        $csv = $this->get(route('aseo.control.log', ['periodo' => 'hoy', 'formato' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Sin registro de mucama', $csv);
        $this->assertStringContainsString('Faltaba una toalla', $csv);

        // Historial del Playroom: las dos salidas y la inspección con falla.
        $this->get(route('aseo.control.rooms', ['periodo' => 'hoy']))->assertOk()->assertSee('GO 101')->assertSee('Con falla');
        $this->get(route('aseo.control.room', [$this->room, 'periodo' => 'hoy']))->assertOk()
            ->assertSee($first->code)->assertSee($second->code)->assertSee('Inspección')->assertSee('Luz quemada');

        // Ficha de la mucama y lista del equipo (Bea sin aseos escaneados no rompe nada).
        $sheet = $this->get(route('aseo.control.staff_show', [$ana, 'periodo' => 'hoy']))->assertOk()->assertSee('Faltaba una toalla');
        $this->assertSame(1, $sheet->viewData('stats')['count']);
        $this->get(route('aseo.control.staff', ['periodo' => 'hoy']))->assertOk()->assertSee('Ana')->assertSee('Bea');
        $this->get(route('aseo.performance'))->assertOk()->assertSee('Por Playroom');
    }

    public function test_a_maintenance_failure_can_be_marked_fixed_by_reception_or_a_mucama_and_stops_alerting(): void
    {
        foreach (['2026_09_22_010022_add_pin_to_staff_table.php', '2026_09_22_010843_add_last_qr_scan_to_staff_table.php', '2026_09_22_012410_create_staff_shift_logs_table.php',
            '2026_09_25_231158_add_user_id_to_staff_shift_logs_table.php', '2026_09_15_231000_create_room_inspections_table.php', '2026_09_15_234000_add_round_details_to_room_inspections.php',
            '2026_12_10_170000_add_resolution_to_room_inspections.php', '2026_09_15_230000_create_room_furniture_tables.php', '2026_09_15_232000_add_icon_to_furniture_items.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $admin = User::factory()->create(['role' => 'administrador', 'name' => 'Recepción Uno']);
        $this->actingAs($admin);
        $other = Room::create(['name' => 'GO 102', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        $old = \App\Models\RoomInspection::create(['room_id' => $this->room->id, 'inspected_by' => 'Turno', 'checklist' => ['luces' => 'falla'], 'needs_maintenance' => true, 'defects' => 'Vieja']);
        $this->travel(1)->minutes();
        $failure = \App\Models\RoomInspection::create(['room_id' => $this->room->id, 'inspected_by' => 'Turno noche', 'checklist' => ['luces' => 'falla'], 'needs_maintenance' => true, 'defects' => 'Luz quemada']);
        $second = \App\Models\RoomInspection::create(['room_id' => $other->id, 'inspected_by' => 'Turno noche', 'checklist' => ['toallas' => 'falla'], 'needs_maintenance' => true, 'defects' => 'Faltan toallas']);

        $panel = $this->get(route('rooms.inspections.panel'))->assertOk()->assertSee('Luz quemada')->assertSee('Marcar como corregido');
        $this->assertCount(2, $panel->viewData('needsMaintenance'));
        $this->assertSame(['Luces'], $failure->failedItems()->all());

        // Una inspección vieja (ya reemplazada) no se puede marcar.
        $this->post(route('rooms.inspections.resolve', $old), ['resolved_note' => 'x'])->assertSessionHasErrors('resolved_note');
        $this->assertNull($old->fresh()->resolved_at);

        // Recepción la marca corregida: sale de las alertas, queda en «corregidas» y en el historial.
        $this->post(route('rooms.inspections.resolve', $failure), ['resolved_note' => 'Se cambió la ampolleta'])->assertSessionHas('status');
        $failure->refresh();
        $this->assertSame('Recepción Uno', $failure->resolved_by);
        $this->assertTrue($failure->needs_maintenance);
        $this->assertFalse($failure->hasPendingFailure());
        $this->assertTrue(AuditLog::where('action', 'habitacion.mantencion_corregida')->where('entity_id', $this->room->id)->exists());
        $panel = $this->get(route('rooms.inspections.panel'))->assertOk()->assertSee('Se cambió la ampolleta');
        $this->assertCount(1, $panel->viewData('needsMaintenance'));
        $this->post(route('rooms.inspections.resolve', $failure))->assertSessionHasErrors('resolved_note');

        // La mucama la ve en su panel y la marca corregida con su nombre.
        $ana = \App\Models\Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        auth()->logout();
        $this->withSession(['mucama_staff_id' => $ana->id]);
        $this->post(route('mucamas.maintenance.resolve', $second), ['resolved_note' => 'Repuse las toallas'])->assertRedirect(route('rooms.qr.mucama_panel'));
        $second->refresh();
        $this->assertSame('Ana', $second->resolved_by);
        $this->assertSame($ana->id, $second->resolved_staff_id);
        $this->assertSame('Repuse las toallas', $second->resolved_note);
    }

    public function test_daily_aseo_adds_the_cleanings_left_undone_from_previous_days(): void
    {
        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin);
        $other = Room::create(['name' => 'GO 102', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        $third = Room::create(['name' => 'GO 103', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        $hour = 8;
        $checkout = function (Room $room, string $at) use (&$hour) {
            $hour += 3;
            $b = $this->booking(['room' => $room, 'starts_at' => Carbon::parse('2026-11-02 '.$hour.':00')]);
            $b->forceFill(['checked_in_at' => Carbon::parse($at)->subHour(), 'checked_out_at' => Carbon::parse($at, 'America/Santiago'), 'booking_status' => 'FINALIZADA'])->save();

            return $b;
        };
        $ready = fn (Room $room, string $at) => AuditLog::create(['user_id' => $admin->id, 'action' => 'habitacion.aseo_listo', 'entity_type' => 'Room', 'entity_id' => $room->id, 'new_value' => [], 'created_at' => Carbon::parse($at, 'America/Santiago')]);

        // Ayer: 101 quedó sin hacer, 102 se hizo ayer, 103 se hizo hoy en la mañana.
        $stillDirty = $checkout($this->room, '2026-12-09 23:30');
        $checkout($other, '2026-12-09 22:00'); $ready($other, '2026-12-09 22:40');
        $doneToday = $checkout($third, '2026-12-09 23:50'); $ready($third, '2026-12-10 00:30');
        // Hoy: una salida nueva en 102, todavía pendiente.
        $today = $checkout($other, '2026-12-10 09:00');
        $this->travelTo(Carbon::parse('2026-12-10 10:00', 'America/Santiago'));

        $page = $this->get(route('aseo.daily', '2026-12-10'))->assertOk()->assertSee('Día anterior');
        $this->assertSame([$today->id], $page->viewData('todayRows')->pluck('booking.id')->all());
        $this->assertEqualsCanonicalizing([$stillDirty->id, $doneToday->id], $page->viewData('carried')->pluck('booking.id')->all());
        $this->assertSame(2, $page->viewData('rows')->where('pending', true)->count());
        $this->assertSame(1, $page->viewData('rows')->where('pending', false)->count());
    }

    public function test_admin_sees_who_is_at_reception_in_the_top_bar(): void
    {
        foreach (['2026_09_22_010022_add_pin_to_staff_table.php', '2026_09_22_010843_add_last_qr_scan_to_staff_table.php', '2026_09_22_012410_create_staff_shift_logs_table.php',
            '2026_09_25_231158_add_user_id_to_staff_shift_logs_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $host = User::factory()->create(['role' => 'recepcion', 'name' => 'Ana Anfitriona', 'is_active' => true]);
        User::factory()->create(['role' => 'recepcion', 'name' => 'Luis Sin Turno', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'administrador']);

        $this->actingAs($admin)->get(route('aseo.daily'))->assertOk()->assertSee('Recepción: nadie');

        \App\Models\StaffShiftLog::create(['user_id' => $host->id, 'started_at' => now()->subHours(2)]);
        $people = \App\Support\ReceptionPresence::current();
        $this->assertSame(['Ana Anfitriona'], $people->pluck('name')->all());
        $this->actingAs($admin)->get(route('aseo.daily'))->assertOk()->assertSee('Ana Anfitriona (inactivo)')->assertSee('Turno abierto desde');

        // Recepción no ve el aviso.
        $this->actingAs($host)->get(route('aseo.daily'))->assertDontSee('Recepción: ')->assertDontSee('Turno abierto desde');
    }

    public function test_reactivation_is_refused_when_the_slot_was_taken_or_the_time_already_passed(): void
    {
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-11-02 11:00'));
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 14:00'), 'origin' => 'catalogo']);
        $booking->update(['booking_status' => 'EXPIRADA', 'expires_at' => now()->subMinutes(5)]);

        // Otro cliente tomó el horario mientras tanto.
        $this->booking(['starts_at' => Carbon::parse('2026-11-02 14:00'), 'customer' => Customer::create(['name' => 'Otro', 'phone_e164' => '+56922222222'])]);
        $this->post(route('bookings.reactivate', $booking->code), ['date' => '2026-11-02', 'time' => '14:00', 'hold_minutes' => 30])
            ->assertSessionHasErrors('reactivar');
        $this->assertSame('EXPIRADA', $booking->fresh()->booking_status);

        // Un horario que ya pasó tampoco sirve.
        $this->post(route('bookings.reactivate', $booking->code), ['date' => '2026-11-02', 'time' => '09:00', 'hold_minutes' => 30])
            ->assertSessionHasErrors('reactivar');
        $this->assertSame('EXPIRADA', $booking->fresh()->booking_status);

        // Una reserva activa no se "reactiva".
        $active = $this->booking(['starts_at' => Carbon::parse('2026-11-02 18:00'), 'customer' => Customer::create(['name' => 'Tercero', 'phone_e164' => '+56933333333'])]);
        $this->post(route('bookings.reactivate', $active->code), ['date' => '2026-11-02', 'time' => '18:00', 'hold_minutes' => 30])
            ->assertSessionHasErrors('reactivar');
    }

    public function test_historical_sales_upload_is_support_only_simulates_without_saving_and_can_be_removed(): void
    {
        $file = fn () => new UploadedFile(base_path('tests/fixtures/planilla_ventas_ejemplo.csv'), 'planilla.csv', 'text/csv', null, true);
        $payload = fn (string $action) => ['archivo' => $file(), 'fuente' => 'planilla-2026-10', 'anio' => 2026, 'accion' => $action];

        // Un administrador no entra: es solo de soporte.
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $this->get(route('admin.historical.index'))->assertForbidden();
        $this->post(route('admin.historical.store'), $payload('cargar'))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'soporte']));
        $this->get(route('admin.historical.index'))->assertOk()->assertSee('Todavía no hay planillas cargadas');

        // Simular muestra el resumen y no guarda nada.
        $this->post(route('admin.historical.store'), $payload('simular'))->assertRedirect(route('admin.historical.index'));
        $this->assertSame(0, HistoricalSale::count());
        $this->get(route('admin.historical.index'))->assertSee('Revisión (no se guardó nada)')->assertSee('Venta total');

        // Un Excel no sirve (tiene que ser CSV) y un archivo sin ventas tampoco.
        $excel = new UploadedFile(base_path('tests/fixtures/planilla_ventas_ejemplo.csv'), 'planilla.xlsx', 'application/octet-stream', null, true);
        $this->post(route('admin.historical.store'), ['archivo' => $excel] + $payload('cargar'))->assertSessionHasErrors('archivo');
        $empty = UploadedFile::fake()->createWithContent('vacio.csv', "A,B\n1,2\n");
        $this->post(route('admin.historical.store'), ['archivo' => $empty] + $payload('simular'))->assertSessionHasErrors('archivo');
        $this->assertSame(0, HistoricalSale::count());

        // Cargar guarda; el nombre se arregla solo ("Planilla 2026 10" queda "planilla-2026-10").
        $this->post(route('admin.historical.store'), ['fuente' => 'Planilla 2026 10'] + $payload('cargar'))->assertRedirect(route('admin.historical.index'));
        $this->assertSame(5, HistoricalSale::count());
        $this->get(route('admin.historical.index'))->assertSee('planilla-2026-10');

        // Detalle por día: el mes día a día, y al elegir un día cada una de sus ventas.
        $this->get(route('admin.historical.sales', ['mes' => '2026-10']))->assertOk()->assertSee('02/10')->assertSee('Total del mes')->assertSee('$139.000');
        $this->get(route('admin.historical.sales', ['mes' => '2026-10', 'dia' => '2026-10-02']))->assertOk()->assertSee('Ventas del')->assertSee('R0001')->assertSee('Boleta 900')->assertSee('Estudiantes $5000 OFF');

        // Ventas ("Historial de ventas"): el mes aparece en el historial y trae su bloque de la planilla.
        $this->get(route('sales.monthly', '2026-10'))->assertOk()
            ->assertSee('Planilla de recepción')->assertSee('Hora extra')->assertSee('Persona adicional')->assertSee('Otros extra core')->assertSee('Extras (consumos)')->assertSee('$139.000')->assertSee('Total planilla')->assertSee('planilla</span>', false)
            ->assertSeeInOrder(['Registro diario', 'Detalle de ventas', '<details class="planilla">'], false);

        // Un mes sin planilla no muestra el bloque.
        $this->get(route('sales.monthly', '2026-08'))->assertOk()->assertDontSee('<details class="planilla">', false);

        // Ventas del día: las ventas de la planilla de ese día, con su detalle en el panel; los nombres solo los ve soporte.
        $sale = HistoricalSale::where('source_row', 3)->firstOrFail();
        $this->get(route('sales.daily', '2026-10-02'))->assertOk()->assertSee('Planilla de recepción')->assertSee('Ana Prueba Uno')->assertSee(route('sales.historical', $sale), false);
        $this->get(route('sales.historical', $sale))->assertOk()->assertSee('Ana Prueba Uno')->assertSee('Boleta 900')->assertSee('R0001')->assertSee('Estudiantes $5000 OFF');
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $this->get(route('sales.daily', '2026-10-02'))->assertOk()->assertSee('Planilla de recepción')->assertDontSee('Ana Prueba Uno');
        $this->get(route('sales.historical', $sale))->assertOk()->assertDontSee('Ana Prueba Uno')->assertSee('solo los ve soporte');
        $this->actingAs(User::factory()->create(['role' => 'soporte']));

        // Quitarla borra sus ventas y a las personas ligadas.
        $this->delete(route('admin.historical.destroy'), ['fuente' => 'planilla-2026-10'])->assertRedirect();
        $this->assertSame(0, HistoricalSale::count());
        $this->assertSame(0, HistoricalGuest::count());
    }

    public function test_core_extras_list_starts_empty_and_can_take_names_found_in_the_sheets(): void
    {
        (new HistoricalSalesImporter)->import(base_path('tests/fixtures/planilla_ventas_ejemplo.csv'), 'planilla-2026-10', 2026);

        $this->get(route('admin.core_extras.index'))->assertOk()
            ->assertSee('El listado está vacío')->assertSee('HORA EXTRA')->assertSee('Agregar al listado');

        // Agregar uno de los de la planilla, y uno propio; no se repiten.
        $this->post(route('admin.core_extras.store'), ['name' => 'Hora extra'])->assertRedirect(route('admin.core_extras.index'));
        $this->post(route('admin.core_extras.store'), ['name' => 'Toalla adicional', 'price' => 3000])->assertSessionHasNoErrors();
        $this->post(route('admin.core_extras.store'), ['name' => '  toalla   ADICIONAL '])->assertSessionHasErrors('name');
        $this->assertSame(2, CoreExtra::count());
        $this->get(route('admin.core_extras.index'))->assertSee('En el listado')->assertSee('Toalla adicional');

        // Editar y quitar.
        $towel = CoreExtra::where('name', 'Toalla adicional')->firstOrFail();
        $this->put(route('admin.core_extras.update', $towel), ['name' => 'Toalla extra', 'price' => 3500, 'is_active' => 1])->assertRedirect();
        $this->assertSame(3500, $towel->fresh()->price);
        $this->delete(route('admin.core_extras.destroy', $towel))->assertRedirect();
        $this->assertSame(1, CoreExtra::count());
    }

    public function test_payment_screen_offers_the_mercado_pago_link_to_send_by_whatsapp(): void
    {
        PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);

        // Sin Mercado Pago configurado no se ofrece.
        $this->get(route('payments.create', $booking->code))->assertOk()->assertDontSee('Enviar por WhatsApp');

        config(['services.mercadopago.access_token' => 'TEST-token']);
        $page = $this->get(route('payments.create', $booking->code))->assertOk();
        $page->assertSeeInOrder(['Resumen de la reserva', 'Datos del pago', 'O cobra por link de pago', 'Cobrar por link (Mercado Pago)']);
        $page->assertSee('Cobrar por link (Mercado Pago)')
            ->assertSee(route('catalog.pay', $booking->pass_token), false)
            ->assertSee('https://wa.me/56911111111?text=', false);

        // Saldado: ya no hay nada que cobrar por link.
        app(PaymentService::class)->register($booking, PaymentMethod::where('code', 'efectivo')->first(), (int) $booking->price_final, null, null, auth()->id());
        $this->get(route('payments.create', $booking->code))->assertDontSee('Enviar por WhatsApp');
    }

    public function test_day_agenda_lists_every_reservation_with_its_operational_state(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 09:00'));
        $day = fn (string $time) => ['starts_at' => Carbon::parse('2026-11-02 '.$time)];
        $late = $this->booking($day('12:00'));
        $coming = $this->booking($day('14:00'));
        $inside = $this->booking($day('16:00'));
        $done = $this->booking($day('18:00'));
        $pending = $this->booking($day('20:00'));
        $lapsed = $this->booking($day('22:00'));
        foreach ([$late, $coming] as $b) {
            $b->update(['booking_status' => 'CONFIRMADA']);
        }
        $inside->update(['booking_status' => 'CHECK_IN', 'checked_in_at' => Carbon::parse('2026-11-02 16:05')]);
        $done->update(['booking_status' => 'FINALIZADA', 'checked_in_at' => Carbon::parse('2026-11-02 18:02'), 'checked_out_at' => Carbon::parse('2026-11-02 19:01')]);
        $lapsed->update(['booking_status' => 'EXPIRADA']);

        // 13:00: la de las 12:00 ya debería haber llegado y no hizo check-in.
        $this->travelTo(Carbon::parse('2026-11-02 13:00'));
        $page = $this->get(route('calendar.index', ['view' => 'day', 'date' => '2026-11-02']))->assertOk();

        $page->assertSeeInOrder(['Check-in', 'Check-out', 'Salida real', 'Hab.']);

        $states = $page->viewData('agenda')->mapWithKeys(fn ($b) => [$b->code => $b->agendaState()['key']]);
        $this->assertSame('atrasada', $states[$late->code]);
        $this->assertSame('por_llegar', $states[$coming->code]);
        $this->assertSame('en_alojamiento', $states[$inside->code]);
        $this->assertSame('finalizada', $states[$done->code]);
        $this->assertSame('pendiente', $states[$pending->code]);
        $this->assertSame('vencida', $states[$lapsed->code]);

        $page->assertSee('Reservas del día')->assertSee('Atrasada · sin check-in')->assertSee('En alojamiento')
            ->assertSee('Finalizada')->assertSee('Vencida (sin pago)')->assertSee('16:05')->assertSee('19:01')
            ->assertSee(route('bookings.checkin.show', $coming->code), false)
            ->assertSee(route('bookings.finalize.show', $inside->code), false);
    }

    public function test_public_confirmation_shows_qr_and_payment_data_when_configured(): void
    {
        $booking = $this->booking();

        $this->get(route('catalog.booked', $booking->pass_token))
            ->assertOk()->assertSee('data:image/png;base64', false)->assertSee('Descargar mi pase')
            ->assertDontSee('Prefiero pagar por transferencia');

        config(['services.hh_payment.bank_titular' => 'Titular de prueba', 'services.hh_payment.bank_account_number' => '000111', 'services.hh_payment.mercadopago_link' => 'https://mpago.test/pago']);
        $this->get(route('catalog.booked', $booking->pass_token))
            ->assertSee('Prefiero pagar por transferencia')->assertSee('Titular de prueba')->assertSee('000111')->assertSee('https://mpago.test/pago', false)->assertSee('ahora →', false);
    }

    public function test_public_page_puts_payment_first_and_hides_the_qr_while_the_online_hold_runs(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        $booking = $this->booking();
        $booking->update(['expires_at' => now()->addMinutes(10)]);

        $html = $this->get(route('catalog.booked', $booking->pass_token))->assertOk()
            ->assertSee('Falta un paso: paga tu reserva')->assertSee('hold-countdown', false)
            ->assertDontSee('data:image/png;base64', false)->assertSee('aparecerán aquí apenas se confirme el pago')
            ->getContent();
        $this->assertLessThan(strpos($html, 'Código</span>'), strpos($html, 'pay-btn'), 'el botón de pago va antes del resumen');
    }

    public function test_extra_hour_is_blocked_when_the_rate_has_no_price(): void
    {
        (require database_path('migrations/2026_09_16_001000_add_extra_hour_price_to_rate_rules.php'))->up();
        $booking = $this->booking();
        // La hora adicional se vende durante la estadía, no antes del check-in.
        $this->post(route('addons.extra-hour', $booking->code))->assertSessionHasErrors('booking');
        $booking->update(['checked_in_at' => now(), 'booking_status' => 'CHECK_IN']);
        $endsAt = $booking->ends_at->copy();
        $rule = RateRule::where('name', 'HH')->first();

        $rule->update(['extra_hour_price' => 0]);
        $this->post(route('addons.extra-hour', $booking->code))->assertSessionHasErrors('booking');
        $this->assertTrue($booking->fresh()->ends_at->eq($endsAt));
        $this->assertSame(0, $booking->fresh()->addons()->count());

        $rule->update(['extra_hour_price' => 10000]);
        // Lo agregado en la estadía queda por cobrar: va directo a registrar el pago.
        $this->post(route('addons.extra-hour', $booking->code))->assertSessionHasNoErrors()->assertRedirect(route('payments.create', ['code' => $booking->code, 'after' => 'board']));
        $this->assertSame(10000, (int) $booking->fresh()->addons()->sum('amount'));
    }

    public function test_only_soporte_can_delete_bookings_even_after_check_in_and_stock_is_restored(): void
    {
        $booking0 = $this->booking(['starts_at' => Carbon::parse('2026-10-26 12:00')]);
        // Un administrador común no puede eliminar reservas.
        $this->delete(route('bookings.destroy', $booking0->code), ['confirm_text' => 'ELIMINAR'])->assertForbidden();
        $this->assertDatabaseHas('bookings', ['id' => $booking0->id]);
        $this->actingAs(User::factory()->create(['role' => 'soporte']));

        (require database_path('migrations/2026_08_19_150001_add_inventory_to_products_table.php'))->up();
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-12 12:00')]);
        app(PaymentService::class)->register($booking, $method, 20000, null, null, auth()->id());

        // Sin la palabra de confirmación: no se borra, aunque esté vigente.
        $this->delete(route('bookings.destroy', $booking->code), ['confirm_text' => 'si'])->assertSessionHasErrors('booking');
        $this->assertDatabaseHas('bookings', ['id' => $booking->id]);

        $this->delete(route('bookings.destroy', $booking->code), ['confirm_text' => 'ELIMINAR'])->assertRedirect(route('rooms.board'));
        $this->assertDatabaseMissing('bookings', ['id' => $booking->id]);
        $this->assertDatabaseMissing('payments', ['booking_id' => $booking->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.eliminar', 'entity_id' => $booking->id]);

        // Una estadía con check-in, finalizada, con pago y consumo también se puede limpiar (puesta en marcha).
        $product = Product::create(['name' => 'Bebida prueba', 'price' => 2000, 'track_inventory' => true, 'stock' => 10, 'is_active' => true]);
        $stay = $this->booking(['starts_at' => Carbon::parse('2026-10-19 12:00')]);
        $stay->update(['checked_in_at' => now(), 'booking_status' => 'CHECK_IN']);
        app(ConsumptionService::class)->addProduct($stay, $product, 3, auth()->id());
        $this->assertSame(7, $product->fresh()->stock);
        app(PaymentService::class)->register($stay->fresh(), $method, $stay->fresh()->balanceDue(), null, null, auth()->id());
        $stay->update(['booking_status' => 'FINALIZADA', 'checked_in_at' => now(), 'checked_out_at' => now()]);

        $this->delete(route('bookings.destroy', $stay->code), ['confirm_text' => 'ELIMINAR'])->assertRedirect(route('rooms.board'));
        $this->assertDatabaseMissing('bookings', ['id' => $stay->id]);
        $this->assertDatabaseMissing('payments', ['booking_id' => $stay->id]);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.eliminar', 'entity_id' => $stay->id]);
    }

    public function test_force_delete_cleans_test_clients_but_never_real_stays(): void
    {
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);

        // Cliente de prueba: reserva cancelada con un pago.
        $test = Customer::create(['name' => 'Prueba pagada', 'phone_e164' => '+56944444444']);
        $cancelled = $this->booking(['customer' => $test, 'starts_at' => Carbon::parse('2026-10-12 12:00')]);
        app(PaymentService::class)->register($cancelled, $method, 20000, null, null, auth()->id());
        $cancelled->update(['booking_status' => 'CANCELADA']);

        $this->get(route('admin.customers.show', $test))->assertOk()->assertSee('Eliminar cliente y su historial de prueba')->assertSee('ELIMINAR');
        $this->delete(route('admin.customers.destroy', $test), ['with_bookings' => 1])->assertSessionHasErrors('customer');
        $this->delete(route('admin.customers.destroy', $test), ['force' => 1, 'confirm_text' => 'eliminar'])->assertSessionHasErrors('customer');
        $this->assertDatabaseHas('customers', ['id' => $test->id]);

        $this->delete(route('admin.customers.destroy', $test), ['force' => 1, 'confirm_text' => 'ELIMINAR'])->assertRedirect(route('admin.customers.index'));
        $this->assertDatabaseMissing('customers', ['id' => $test->id]);
        $this->assertDatabaseMissing('bookings', ['id' => $cancelled->id]);
        $this->assertDatabaseMissing('payments', ['booking_id' => $cancelled->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'cliente.eliminar', 'entity_id' => $test->id]);

        // Cliente con una estadía que sí ocurrió: nunca, ni con force.
        $real = Customer::create(['name' => 'Estadía real', 'phone_e164' => '+56955555555']);
        $stay = $this->booking(['customer' => $real, 'starts_at' => Carbon::parse('2026-10-19 12:00')]);
        $stay->update(['booking_status' => 'FINALIZADA', 'checked_in_at' => now()]);
        $this->delete(route('admin.customers.destroy', $real), ['force' => 1, 'confirm_text' => 'ELIMINAR'])->assertSessionHasErrors('customer');
        $this->assertDatabaseHas('customers', ['id' => $real->id]);
        $this->assertDatabaseHas('bookings', ['id' => $stay->id]);
    }

    public function test_customer_deletion_respects_history(): void
    {
        $booking = $this->booking();

        // Con reservas, sin confirmar que se borran también: se rechaza.
        $this->delete(route('admin.customers.destroy', $this->customer))->assertSessionHasErrors('customer');
        $this->assertDatabaseHas('customers', ['id' => $this->customer->id]);

        // Con un pago registrado nunca se borra, aunque se confirme.
        $method = PaymentMethod::create(['code' => 'test', 'name' => 'Prueba']);
        app(PaymentService::class)->register($booking, $method, 5000, null, null, auth()->id());
        $this->delete(route('admin.customers.destroy', $this->customer), ['with_bookings' => 1])->assertSessionHasErrors('customer');
        $this->assertDatabaseHas('bookings', ['id' => $booking->id]);

        // Sin pagos ni consumos, con confirmación, se borra el cliente y sus reservas.
        $other = Customer::create(['name' => 'Solo prueba', 'phone_e164' => '+56933333333']);
        $test = $this->booking(['customer' => $other, 'starts_at' => Carbon::parse('2026-10-12 12:00')]);
        $this->delete(route('admin.customers.destroy', $other), ['with_bookings' => 1])->assertRedirect(route('admin.customers.index'));
        $this->assertDatabaseMissing('customers', ['id' => $other->id]);
        $this->assertDatabaseMissing('bookings', ['id' => $test->id]);

        // Un cliente que nunca reservó se elimina directo.
        $fresh = Customer::create(['name' => 'Sin reservas', 'phone_e164' => '+56922222222']);
        $this->delete(route('admin.customers.destroy', $fresh))->assertRedirect(route('admin.customers.index'));
        $this->assertDatabaseMissing('customers', ['id' => $fresh->id]);
    }

    public function test_booking_over_the_category_max_capacity_is_rejected(): void
    {
        $this->room->category->update(['max_capacity' => 4]);

        $ok = $this->booking(['guests_count' => 4]);
        $this->assertSame(4, $ok->guests_count);

        $this->expectException(RoomNotAvailableException::class);
        $this->expectExceptionMessage('admite como máximo 4 personas');
        $this->booking(['guests_count' => 5, 'starts_at' => Carbon::parse('2026-10-12 12:00')]);
    }

    public function test_fixed_price_with_included_guest_is_not_discounted_twice(): void
    {
        $this->offer(['discount_type' => 'precio_fijo', 'discount_value' => 15000, 'included_extra_guests' => 1]);
        $booking = $this->booking(['guests_count' => 3]);
        $this->assertSame(15000, $booking->price_final);
        $this->assertSame(0, $booking->extra_guests_fee);
        $response = $this->getJson('/reservar/precio?'.http_build_query(['room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 12, 'time_minute' => 0, 'duration_minutes' => 60, 'guests_count' => 3]));
        $response->assertOk()->assertJsonPath('applied.price_final', 15000);
    }

    public function test_percentage_is_applied_after_included_guest_and_best_offer_uses_total_saving(): void
    {
        $this->offer(['discount_type' => 'fixed', 'discount_value' => 6000]);
        $best = $this->offer(['discount_value' => 10, 'included_extra_guests' => 1]);
        $booking = $this->booking(['guests_count' => 3]);
        $this->assertSame($best->id, $booking->coupon_id);
        $this->assertSame(18000, $booking->price_final);
    }

    public function test_rescheduling_excludes_own_redemption_from_both_limits(): void
    {
        $offer = $this->offer(['max_uses_total' => 1, 'max_uses_per_customer' => 1]);
        $booking = $this->booking();
        $updated = app(BookingService::class)->reschedule($booking, ['room' => $this->room, 'starts_at' => $booking->starts_at, 'duration_minutes' => 60, 'guests_count' => 2]);
        $this->assertSame(16000, $updated->price_final);
        $this->assertSame($offer->id, $updated->coupon_id);
        $this->assertSame(1, $offer->redemptions()->count());
    }

    public function test_late_booking_can_change_room_without_moving_its_time(): void
    {
        $booking = $this->booking();
        Carbon::setTestNow(Carbon::parse('2026-10-05 12:40'));
        $target = Room::create(['name' => 'GO 109', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa']);

        $updated = app(BookingService::class)->reschedule($booking, ['room' => $target, 'starts_at' => $booking->starts_at, 'duration_minutes' => 60, 'guests_count' => 2]);
        $this->assertSame($target->id, $updated->room_id);

        // Mover la hora hacia el pasado sigue prohibido.
        $this->expectException(RoomNotAvailableException::class);
        app(BookingService::class)->reschedule($updated, ['room' => $target, 'starts_at' => Carbon::parse('2026-10-05 10:00'), 'duration_minutes' => 60, 'guests_count' => 2]);
    }

    public function test_moving_checked_in_booking_to_overdue_occupied_room_is_rejected(): void
    {
        $booking = $this->booking();
        $booking->update(['checked_in_at' => now(), 'booking_status' => 'CHECK_IN']);
        $target = Room::create(['name' => 'GO 102', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa']);
        $old = $booking->replicate();
        $old->fill(['code' => 'OLD', 'pass_token' => Str::random(40), 'room_id' => $target->id, 'starts_at' => now()->subHours(3), 'ends_at' => now()->subHour()])->save();
        try {
            app(BookingService::class)->reschedule($booking, ['room' => $target, 'starts_at' => $booking->starts_at, 'duration_minutes' => 60, 'guests_count' => 2]);
            $this->fail('El traslado debe rechazarse');
        } catch (RoomNotAvailableException $e) {
            $this->assertSame($this->room->id, $booking->fresh()->room_id);
        }
    }

    public function test_buffer_is_preserved_and_exact_boundary_is_allowed(): void
    {
        $this->booking();
        try {
            $this->booking(['starts_at' => Carbon::parse('2026-10-05 13:10')]);
            $this->fail('El margen debe respetarse');
        } catch (RoomNotAvailableException $e) {
            $this->assertSame(1, Booking::count());
        }
        $this->booking(['starts_at' => Carbon::parse('2026-10-05 13:30')]);
        $this->assertSame(2, Booking::count());
    }

    private function paymentData(int $amount): array
    {
        $method = PaymentMethod::firstOrCreate(['code' => 'efectivo'], ['name' => 'Efectivo']);

        return ['payment_method_id' => $method->id, 'amount' => $amount, 'receipt_number' => '123', 'request_token' => (string) Str::uuid()];
    }

    public function test_repeated_partial_payment_without_optional_reference_is_idempotent(): void
    {
        $booking = $this->booking();
        $data = $this->paymentData(5000);
        foreach ([1, 2] as $_) {
            $this->post('/reservas/'.$booking->code.'/pago', $data)->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(5000, $booking->paidAmount());
        $this->assertSame(1, $booking->payments()->count());
        $this->post('/reservas/'.$booking->code.'/pago', $this->paymentData(5000))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(10000, $booking->paidAmount());
    }

    public function test_full_payment_replay_succeeds_and_changed_payload_is_rejected(): void
    {
        $booking = $this->booking();
        $data = $this->paymentData(20000);
        $this->post('/reservas/'.$booking->code.'/pago', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/reservas/'.$booking->code.'/pago', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/reservas/'.$booking->code.'/pago', array_replace($data, ['amount' => 10000]))->assertSessionHasErrors('amount');
        $this->assertSame(20000, $booking->paidAmount());
    }

    public function test_cancel_without_optional_reason_succeeds(): void
    {
        $booking = $this->booking();
        $this->post('/reservas/'.$booking->code.'/cancelar')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('CANCELADA', $booking->fresh()->booking_status);
    }

    public function test_checkin_upgrade_revalidates_origin_category_and_floor(): void
    {
        $booking = $this->booking(['guests_count' => 1]);
        $targetCategory = RoomCategory::create(['name' => 'MAX', 'is_active' => true]);
        $wrongOrigin = RoomCategory::create(['name' => 'PLUS']);
        $target = Room::create(['name' => 'MAX 301', 'wing' => 'norte', 'room_category_id' => $targetCategory->id, 'operational_status' => 'activa']);
        $offer = UpsellOffer::create(['name' => 'Upgrade', 'type' => 'category_upgrade', 'from_room_category_id' => $wrongOrigin->id, 'to_room_category_id' => $targetCategory->id, 'price' => 1000, 'is_active' => true]);
        $allocator = app(BookingAllocationService::class);
        $this->assertFalse($allocator->upgrade($booking, $offer, auth()->id()));
        $offer->update(['from_room_category_id' => $this->room->room_category_id]);
        $targetCategory->update(['is_active' => false]);
        $this->assertFalse($allocator->upgrade($booking, $offer, auth()->id()));
        $targetCategory->update(['is_active' => true]);
        OperationalSetting::current()->update(['piso_3_norte_enabled' => false]);
        $this->assertFalse($allocator->upgrade($booking, $offer, auth()->id()));
        OperationalSetting::current()->update(['piso_3_norte_enabled' => true]);
        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin', ['accepted_upsells' => [$offer->id]])->assertRedirect(route('rooms.board'))->assertSessionHasNoErrors();
        $this->assertSame($target->id, $booking->fresh()->room_id);
        $this->assertSame(1000, $booking->addonsTotal());
    }

    public function test_internal_form_rejects_disabled_category_and_floor(): void
    {
        $data = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 12, 'time_minute' => 0,
            'duration_minutes' => 60, 'guests_count' => 1, 'customer_first_name' => 'Cliente',
            'customer_last_name' => 'Prueba', 'customer_phone' => $this->customer->phone_e164,
            'customer_email' => 'test@example.test', 'document_type' => 'pasaporte', 'document_number' => 'TEST123',
        ];
        $this->room->category->update(['is_active' => false]);
        $this->post('/reservar', $data)->assertRedirect()->assertSessionHasErrors('booking');
        $this->assertSame(0, Booking::count());
        $this->room->category->update(['is_active' => true]);
        OperationalSetting::current()->update(['piso_1_enabled' => false]);
        $this->post('/reservar', $data)->assertRedirect()->assertSessionHasErrors('booking');
        $this->assertSame(0, Booking::count());
        OperationalSetting::current()->update(['piso_1_enabled' => true]);
        $this->post('/reservar', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());
    }

    public function test_reception_can_register_a_stay_that_started_up_to_12_hours_ago_but_the_catalog_cannot(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 15:00'));
        $staff = User::factory()->create(['role' => 'recepcion']);

        $late = $this->booking(['starts_at' => Carbon::parse('2026-10-05 13:00'), 'created_by' => $staff->id]);
        $this->assertSame('2026-10-05 13:00', $late->starts_at->format('Y-m-d H:i'));

        try {
            $this->booking(['starts_at' => Carbon::parse('2026-10-05 02:00'), 'created_by' => $staff->id]);
            $this->fail('Más de 12 horas atrás no debería registrarse.');
        } catch (RoomNotAvailableException $e) {
            $this->assertStringContainsString('menos de 12 horas', $e->getMessage());
        }

        try {
            $this->booking(['starts_at' => Carbon::parse('2026-10-05 17:00')->subHours(3)]);
            $this->fail('El catálogo no debería aceptar una hora pasada.');
        } catch (RoomNotAvailableException $e) {
            $this->assertStringContainsString('en el pasado', $e->getMessage());
        }
    }

    public function test_a_walk_in_can_use_a_room_still_in_aseo_or_marked_occupied_without_booking(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 11:00'));
        Staff::create(['name' => 'Dubraska', 'role' => 'Mucama', 'is_active' => true]);
        $this->room->update(['operational_status' => 'aseo', 'aseo_started_at' => now()->subHour()]);
        $this->assertStringContainsString('Estoy registrando a pasajeros que', $this->get('/reservar?modo=ingreso')->getContent());

        $data = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 10, 'time_minute' => 30,
            'duration_minutes' => 60, 'guests_count' => 2, 'customer_first_name' => 'Entro',
            'customer_last_name' => 'Antes', 'document_type' => 'rut', 'document_number' => '12.345.678-5', 'walk_in' => 1,
        ];
        // Sin decir quién hizo el aseo no se registra.
        $this->post('/reservar', $data)->assertSessionHasErrors('aseo_cleaned_by');
        $this->assertSame(0, Booking::count());

        $this->post('/reservar', $data + ['aseo_cleaned_by' => 'Dubraska'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());
        $this->assertSame('activa', $this->room->fresh()->operational_status);
        $log = AuditLog::where('action', 'habitacion.aseo_listo')->firstOrFail();
        $this->assertSame('Dubraska', $log->new_value['cleaned_by']);

        // Marcada "Ocupada (sin reserva)" para registrar después: se puede ingresar y vuelve a activa.
        Booking::query()->delete();
        $this->room->update(['operational_status' => 'ocupada', 'operational_note' => 'Registrar luego']);
        $this->assertStringContainsString('Marcada ocupada sin reserva', $this->get('/reservar?modo=ingreso')->getContent());
        $this->post('/reservar', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());
        $this->assertSame('activa', $this->room->fresh()->operational_status);
        $this->assertNull($this->room->fresh()->operational_note);

        // Una pieza en mantención no se puede elegir.
        Booking::query()->delete();
        $this->room->update(['operational_status' => 'mantencion']);
        $this->post('/reservar', $data)->assertSessionHasErrors();
        $this->assertSame(0, Booking::count());
    }

    public function test_registering_guests_who_already_left_keeps_the_room_in_aseo_and_checks_in_at_their_real_time(): void
    {
        (require database_path('migrations/2026_08_19_090003_add_consumption_offered_to_bookings_table.php'))->up();
        // 12:55 entraron, 15:55 salieron; a las 16:25 recepción los registra.
        $this->travelTo(Carbon::parse('2026-10-05 16:25'));
        $this->room->update(['operational_status' => 'aseo', 'aseo_started_at' => now()->subMinutes(20)]);
        $data = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 12, 'time_minute' => 55,
            'duration_minutes' => 60, 'guests_count' => 1, 'customer_first_name' => 'Ya', 'customer_last_name' => 'Salieron',
            'document_type' => 'rut', 'document_number' => '12.345.678-5', 'nationality' => 'Chilena', 'walk_in' => 1, 'aseo_mode' => 'ya_salieron',
        ];

        // Con la hora de ahora no tiene sentido: pide la hora real de entrada.
        $this->post('/reservar', ['time_hour' => 16, 'time_minute' => 30] + $data)->assertSessionHasErrors('aseo_mode');

        $this->post('/reservar', $data)->assertRedirect()->assertSessionHasNoErrors();
        $booking = Booking::firstOrFail();
        $this->assertTrue($booking->isLateRegistration());
        $this->assertSame('aseo', $this->room->fresh()->operational_status);
        $this->assertSame(0, AuditLog::where('action', 'habitacion.aseo_listo')->count());

        // El check-in no los da por atrasados ni bloquea por horario terminado: entraron a las 12:55.
        $this->payRoom($booking)->get('/reservas/'.$booking->code.'/checkin')->assertOk()->assertDontSee('min tarde');
        $this->post('/reservas/'.$booking->code.'/checkin')->assertRedirect(route('rooms.board'))->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame('12:55', $booking->checked_in_at->format('H:i'));
        $this->assertSame('13:55', $booking->ends_at->format('H:i'));
        // Ya salieron y está todo pagado: queda finalizada y el Playroom sigue en aseo.
        $this->assertSame('FINALIZADA', $booking->booking_status);
        $this->assertSame('16:25', $booking->checked_out_at->format('H:i'));
        $this->assertSame('aseo', $this->room->fresh()->operational_status);
    }

    public function test_reservation_and_walk_in_forms_render_with_optional_phone_and_email(): void
    {
        foreach (['/reservar', '/reservar?presencial=1'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('name="customer_phone"', $html);
            $this->assertDoesNotMatchRegularExpression('/name="customer_phone"[^>]*required/', $html);
            $this->assertDoesNotMatchRegularExpression('/name="customer_email"[^>]*required/', $html);
        }
    }

    public function test_without_phone_or_email_the_client_is_identified_by_document_in_walk_ins_and_reservations(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 11:00'));
        $data = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 12, 'time_minute' => 0,
            'duration_minutes' => 60, 'guests_count' => 1, 'customer_first_name' => 'Sin',
            'customer_last_name' => 'Telefono', 'customer_phone' => '', 'customer_email' => '',
            'document_type' => 'rut', 'document_number' => '12.345.678-5', 'walk_in' => 1,
        ];

        // Una reserva para más tarde tampoco los exige.
        $this->post('/reservar', ['walk_in' => 0, 'time_hour' => 16] + $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());
        Booking::query()->delete();

        $this->post('/reservar', $data)->assertRedirect()->assertSessionHasNoErrors();
        $customer = Booking::firstOrFail()->customer;
        $this->assertNull($customer->phone_e164);
        $this->assertNull($customer->email);
        $this->assertSame('12345678-5', $customer->rut);

        // Si vuelve sin teléfono, se reconoce por el RUT y no se duplica.
        Booking::query()->delete();
        $this->post('/reservar', ['time_hour' => 14] + $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($customer->id, Booking::firstOrFail()->customer_id);
    }

    public function test_a_planilla_sale_is_loaded_finished_and_paid_without_touching_the_room(): void
    {
        foreach (['2026_09_23_193653_create_guest_reviews_table.php', '2026_10_31_120000_add_review_rewards.php', '2026_11_18_120000_add_google_clicked_at_to_guest_reviews.php', '2026_08_19_150001_add_inventory_to_products_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->travelTo(Carbon::parse('2026-10-05 15:00', 'America/Santiago'));
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $water = Product::create(['name' => 'Agua con gas', 'category' => 'bebida', 'price' => 1500, 'track_inventory' => true, 'stock' => 5, 'low_stock_threshold' => 1, 'display_order' => 1, 'is_active' => true]);
        $this->room->update(['operational_status' => 'aseo']);
        $sale = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'start_time' => '10:45', 'end_time' => '13:30',
            'guests_count' => 2, 'customer_name' => 'Cliente Planilla', 'document_type' => 'rut', 'document_number' => '12.345.678-5',
            'amount' => 45000, 'payment_method' => 'debito', 'voucher_number' => '11',
        ];

        // Una estadía que todavía no termina no es una venta pasada.
        $this->post(route('admin.past_sales.store'), ['end_time' => '16:00'] + $sale)->assertSessionHasErrors('end_time');

        $this->post(route('admin.past_sales.store'), $sale)->assertRedirect()->assertSessionHasNoErrors();
        $booking = Booking::sole();
        $this->assertSame('FINALIZADA', $booking->booking_status);
        $this->assertSame('PAGADA', $booking->payment_status);
        $this->assertSame(165, $booking->duration_minutes);
        $this->assertNotNull($booking->review_requested_at);
        $payment = Payment::sole();
        $this->assertSame('11', $payment->voucher_number);
        $this->assertSame($debit->id, $payment->payment_method_id);
        $this->assertTrue($payment->created_at->eq(Carbon::parse('2026-10-05 10:45', 'America/Santiago')));
        $this->assertSame('aseo', $this->room->fresh()->operational_status);
        // Cargarla dos veces choca con la que ya está.
        $this->post(route('admin.past_sales.store'), $sale)->assertSessionHasErrors('room_id');
        $this->assertSame(1, Booking::count());

        // El consumo va con su propio pago y no descuenta stock (el conteo del turno ya lo refleja).
        $this->post(route('admin.past_sales.addon'), [
            'booking_code' => $booking->code, 'product_id' => $water->id, 'quantity' => 1, 'sold_at' => '11:20',
            'payment_method' => 'debito', 'voucher_number' => '12',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(46500, $booking->fresh()->paidAmount());
        $this->assertSame(5, $water->fresh()->stock);

        // Un cobro libre (ej. la diferencia de una hora adicional) va con descripción y monto, sin producto.
        $this->post(route('admin.past_sales.addon'), [
            'booking_code' => $booking->code, 'custom_description' => 'Diferencia hora adicional HOT', 'custom_amount' => 5000,
            'quantity' => 1, 'sold_at' => '12:40', 'payment_method' => 'debito', 'voucher_number' => '12', 'notes' => 'Ajuste de prueba',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(51500, $booking->fresh()->paidAmount());
        $this->assertSame('Diferencia hora adicional HOT', $booking->addons()->latest('id')->first()->description);
        $this->assertSame('Ajuste de prueba', Payment::latest('id')->first()->notes);
        // Sin producto ni monto no se carga nada.
        $this->post(route('admin.past_sales.addon'), ['booking_code' => $booking->code, 'quantity' => 1, 'sold_at' => '12:40', 'payment_method' => 'debito'])
            ->assertSessionHasErrors('product_id');

        // Recepción no puede cargar ventas pasadas.
        $this->actingAs(User::factory()->create(['role' => 'recepcion']))
            ->get(route('admin.past_sales.create'))->assertForbidden();
    }

    public function test_an_unused_coupon_can_be_deleted_and_a_used_one_is_kept_for_history(): void
    {
        (require database_path('migrations/2026_11_01_030000_add_is_public_to_coupons.php'))->up();
        $unused = Coupon::create(['code' => 'BORRAME', 'internal_name' => 'Sin uso', 'discount_type' => 'percentage', 'discount_value' => 10, 'is_active' => true]);
        $used = Coupon::create(['code' => 'USADO', 'internal_name' => 'Con uso', 'discount_type' => 'percentage', 'discount_value' => 10, 'is_active' => true]);
        $booking = $this->booking(['coupon_code' => 'USADO']);
        $this->assertSame($used->id, $booking->coupon_id);

        $this->delete(route('admin.coupons.destroy', $unused))->assertRedirect(route('admin.coupons.index'));
        $this->assertNull(Coupon::find($unused->id));

        $this->from(route('admin.coupons.index'))->delete(route('admin.coupons.destroy', $used))->assertSessionHasErrors('coupon');
        $this->assertNotNull(Coupon::find($used->id));
    }

    public function test_machine_charges_match_by_voucher_number_even_when_registered_late_or_shared_by_two_rooms(): void
    {
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-10-05 20:00'));
        $debit = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $second = Room::create(['name' => 'GO 102', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        $a = $this->booking(['starts_at' => Carbon::parse('2026-10-05 21:00')]);
        $b = $this->booking(['room' => $second, 'starts_at' => Carbon::parse('2026-10-05 21:00')]);
        // Un solo cobro de máquina por las dos piezas, anotado una hora después y con voucher "08".
        foreach ([$a, $b] as $booking) {
            Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $debit->id, 'amount' => 20000, 'status' => 'aprobado', 'voucher_number' => '8']);
        }
        $point = fn (int $i, string $at, int $amount) => ['id' => 900 + $i, 'status' => 'approved', 'transaction_amount' => $amount, 'date_approved' => $at,
            'payment_type_id' => 'debit_card', 'point_of_interaction' => ['type' => 'POINT'], 'external_reference' => 'Venta presencial'];
        $charges = [];
        for ($i = 1; $i <= 7; $i++) {
            $charges[] = $point($i, '2026-10-05T1'.$i.':00:00-03:00', 1000 + $i);
        }
        $charges[] = $point(8, '2026-10-05T18:50:00-03:00', 40000);
        $this->mock(MercadoPagoClient::class, fn ($m) => $m->shouldReceive('searchPayments')->andReturn($charges, []));

        $rows = app(MercadoPagoHistory::class)->month(\Illuminate\Support\Carbon::parse('2026-10-01', 'America/Santiago'))['rows'];
        $eight = $rows->firstWhere('correlative', '08');

        $this->assertTrue($eight['in_system']);
        $this->assertSame('GO 101 + GO 102', $eight['rooms']);
        $this->assertFalse($rows->firstWhere('correlative', '01')['in_system']);
    }

    public function test_walk_in_booking_goes_to_payment_then_check_in(): void
    {
        $method = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $data = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 12, 'time_minute' => 0,
            'duration_minutes' => 60, 'guests_count' => 1, 'customer_first_name' => 'Cliente',
            'customer_last_name' => 'Prueba', 'customer_phone' => $this->customer->phone_e164,
            'customer_email' => 'test@example.test', 'document_type' => 'pasaporte', 'document_number' => 'TEST123',
        ];

        // Reserva normal: sigue yendo al pago y de ahí al tablero.
        $this->post('/reservar', $data)->assertRedirect(route('payments.create', ['code' => Booking::first()->code, 'after' => 'board']));
        $this->assertSame('PENDIENTE_PAGO', Booking::first()->booking_status);

        // Ingreso presencial: pago y de ahí directo al check-in.
        $this->travelTo(Carbon::parse('2026-10-05 11:00'));
        Booking::query()->delete();
        $this->post('/reservar', $data + ['walk_in' => 1])
            ->assertRedirect(route('payments.create', ['code' => Booking::first()->code, 'after' => 'checkin']));
        $booking = Booking::first();
        // Un ingreso presencial no queda "pendiente de gestionar": nace confirmado.
        $this->assertSame('CONFIRMADA', $booking->booking_status);
        $this->assertSame('NO_PAGADA', $booking->payment_status);

        $this->post(route('payments.store', $booking->code), [
            'payment_method_id' => $method->id, 'amount' => $booking->balanceDue(), 'request_token' => (string) Str::uuid(),
            'receipt_number' => '4411', 'after' => 'checkin',
        ])->assertRedirect(route('bookings.checkin.show', ['code' => $booking->code, 'flujo' => 'ingreso']));
        $this->assertSame(0, $booking->fresh()->balanceDue());
    }

    public function test_reschedule_rejects_disabled_category_and_floor_without_changes(): void
    {
        $booking = $this->booking();
        $originalStart = $booking->starts_at->copy();
        $data = ['room' => $this->room, 'starts_at' => $originalStart->copy()->addHour(), 'duration_minutes' => 60, 'guests_count' => 2];
        foreach (['category', 'floor'] as $disabled) {
            $this->room->category->update(['is_active' => $disabled !== 'category']);
            OperationalSetting::current()->update(['piso_1_enabled' => $disabled !== 'floor']);
            try {
                app(BookingService::class)->reschedule($booking, $data);
                $this->fail('No debe aceptar un destino deshabilitado');
            } catch (RoomNotAvailableException $e) {
                $this->assertTrue($originalStart->eq($booking->fresh()->starts_at));
            }
        }
    }

    public function test_future_upgrade_allows_guest_today_but_checked_in_move_does_not(): void
    {
        $booking = $this->booking();
        $category = RoomCategory::create(['name' => 'PLUS', 'base_capacity' => 2, 'is_active' => true]);
        $target = Room::create(['name' => 'PLUS 102', 'room_category_id' => $category->id, 'operational_status' => 'activa']);
        $occupied = $booking->replicate();
        $occupied->fill([
            'code' => 'TODAY', 'pass_token' => Str::random(40), 'room_id' => $target->id,
            'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(),
            'checked_in_at' => now()->subHour(), 'booking_status' => 'CHECK_IN',
        ])->save();
        $offer = UpsellOffer::create([
            'name' => 'Upgrade', 'type' => 'category_upgrade', 'from_room_category_id' => $this->room->room_category_id,
            'to_room_category_id' => $category->id, 'price' => 1000, 'is_active' => true,
        ]);
        $booking->update(['checked_in_at' => now(), 'booking_status' => 'CHECK_IN']);
        $this->assertFalse(app(BookingAllocationService::class)->upgrade($booking, $offer, auth()->id()));
        $this->assertSame(0, $booking->addonsTotal());
        $booking->update(['checked_in_at' => null, 'booking_status' => 'CONFIRMADA']);
        $this->assertTrue(app(BookingAllocationService::class)->upgrade($booking, $offer, auth()->id()));
        $this->assertSame($target->id, $booking->fresh()->room_id);
        $this->assertSame(1000, $booking->addonsTotal());
    }

    public function test_saving_without_changes_does_not_reprice_an_upgraded_booking(): void
    {
        $booking = $this->booking(); // GO, 60 min, price_final = 20000
        $maxCategory = RoomCategory::create(['name' => 'MAX', 'base_capacity' => 2, 'is_active' => true]);
        $maxRoom = Room::create(['name' => 'MAX 301', 'room_category_id' => $maxCategory->id, 'operational_status' => 'activa']);
        // No hay tarifa MAX cargada a propósito: si reschedule() volviera a
        // cotizar por la categoría actual de la pieza (MAX) en vez de saltarse
        // el recálculo cuando no hay cambios reales, esto tiraría
        // PricingException en vez de silenciosamente subir el precio -- de
        // cualquier forma de las dos, guardar sin tocar nada no debe fallar
        // ni recotizar.
        $booking->update(['room_id' => $maxRoom->id]); // simula el traslado que hace un upgrade, sin tocar price_final
        $originalPriceFinal = $booking->price_final;

        $updated = app(BookingService::class)->reschedule($booking->fresh(), [
            'room' => $maxRoom, 'starts_at' => $booking->starts_at, 'duration_minutes' => $booking->duration_minutes, 'guests_count' => $booking->guests_count,
        ]);

        $this->assertSame($originalPriceFinal, $updated->price_final);
        $this->assertSame($maxRoom->id, $updated->room_id);
    }

    public function test_reschedule_with_real_changes_still_reprices(): void
    {
        $booking = $this->booking();
        $updated = app(BookingService::class)->reschedule($booking, [
            'room' => $this->room, 'starts_at' => $booking->starts_at->copy()->addHour(), 'duration_minutes' => 60, 'guests_count' => 2,
        ]);
        $this->assertTrue($booking->starts_at->copy()->addHour()->eq($updated->starts_at));
    }

    public function test_repeated_reference_from_a_different_form_is_rejected_not_a_500(): void
    {
        $bookingA = $this->booking();
        $bookingB = $this->booking(['starts_at' => Carbon::parse('2026-10-12 12:00')]); // otro lunes, misma ventana horaria
        $method = PaymentMethod::firstOrCreate(['code' => 'transferencia'], ['name' => 'Transferencia']);

        $this->post('/reservas/'.$bookingA->code.'/pago', [
            'payment_method_id' => $method->id, 'amount' => 5000, 'receipt_number' => '123',
            'external_id' => 'TRANSF-9999', 'request_token' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Formulario DISTINTO (otro request_token, como si fuera otra pestaña
        // u otra reserva) con la MISMA referencia -- antes chocaba contra el
        // índice único de external_id sin capturar y tiraba 500.
        $response = $this->post('/reservas/'.$bookingB->code.'/pago', [
            'payment_method_id' => $method->id, 'amount' => 5000, 'receipt_number' => '456',
            'external_id' => 'TRANSF-9999', 'request_token' => (string) Str::uuid(),
        ]);

        $response->assertSessionHasErrors('external_id');
        $this->assertSame(0, $bookingB->fresh()->paidAmount());
    }

    public function test_cancellation_rechecks_checkin_after_request_validation(): void
    {
        $booking = $this->booking();
        // Simula el check-in de otra petición mientras se valida el formulario.
        $request = new class($booking->id) extends Request
        {
            public function __construct(private int $bookingId)
            {
                parent::__construct();
            }

            public function validate(array $rules, ...$params): array
            {
                DB::table('bookings')->where('id', $this->bookingId)->update([
                    'checked_in_at' => now(), 'booking_status' => 'CHECK_IN',
                ]);

                return [];
            }
        };
        app(BookingCancelController::class)->store($request, $booking->code);
        $this->assertSame('CHECK_IN', $booking->fresh()->booking_status);
        $this->assertNotNull($booking->fresh()->checked_in_at);
        $this->assertFalse(AuditLog::where('action', 'reserva.cancelar')->exists());
    }

    public function test_early_checkin_rejects_an_intervening_booking_without_side_effects(): void
    {
        $earlier = $this->booking(['guests_count' => 1]);
        $later = $this->booking(['starts_at' => Carbon::parse('2026-10-05 14:00'), 'guests_count' => 1]);
        $this->travelTo(Carbon::parse('2026-10-05 11:00'));
        $this->payRoom($later)->post('/reservas/'.$later->code.'/checkin')->assertRedirect()->assertSessionHasErrors('booking');
        $this->assertNull($later->fresh()->checked_in_at);
        $this->assertSame('PENDIENTE_PAGO', $later->fresh()->booking_status);
        $this->assertSame(0, $later->guests()->count());
        $this->travelTo(Carbon::parse('2026-10-05 12:00'));
        $this->payRoom($earlier)->post('/reservas/'.$earlier->code.'/checkin')->assertRedirect(route('rooms.board'))->assertSessionHasNoErrors();
    }

    public function test_allowed_early_checkin_protects_the_actual_occupancy_interval(): void
    {
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 14:00'), 'guests_count' => 1]);
        $this->travelTo(Carbon::parse('2026-10-05 11:00'));
        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin')->assertRedirect(route('rooms.board'))->assertSessionHasNoErrors();
        $this->assertTrue($booking->fresh()->checked_in_at->eq(now()));
        $this->assertSame('14:00', $booking->fresh()->starts_at->format('H:i'));
        $this->assertSame(20000, $booking->fresh()->price_final);
        $this->expectException(RoomNotAvailableException::class);
        $this->booking(['starts_at' => Carbon::parse('2026-10-05 11:15')]);
    }

    public function test_early_checkin_respects_exact_cleaning_buffer(): void
    {
        $this->booking(['starts_at' => Carbon::parse('2026-10-05 10:00'), 'guests_count' => 1]);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 14:00'), 'guests_count' => 1]);
        $this->travelTo(Carbon::parse('2026-10-05 11:29'));
        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin')->assertSessionHasErrors('booking');
        $this->assertNull($booking->fresh()->checked_in_at);
        $this->travelTo(Carbon::parse('2026-10-05 11:30'));
        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin')->assertRedirect(route('rooms.board'))->assertSessionHasNoErrors();
    }

    public function test_early_checkin_upgrade_rejects_intervening_booking_in_destination(): void
    {
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 14:00'), 'guests_count' => 1]);
        $category = RoomCategory::create(['name' => 'PLUS', 'is_active' => true]);
        $target = Room::create(['name' => 'PLUS 102', 'room_category_id' => $category->id, 'operational_status' => 'activa']);
        $neighbor = $booking->replicate();
        $neighbor->fill(['code' => 'INTERMEDIATE', 'pass_token' => Str::random(40), 'room_id' => $target->id,
            'starts_at' => Carbon::parse('2026-10-05 12:00'), 'ends_at' => Carbon::parse('2026-10-05 13:00')])->save();
        $offer = UpsellOffer::create(['name' => 'Upgrade', 'type' => 'category_upgrade', 'is_active' => true,
            'from_room_category_id' => $this->room->room_category_id, 'to_room_category_id' => $category->id, 'price' => 1000]);
        $this->travelTo(Carbon::parse('2026-10-05 11:00'));
        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin', ['accepted_upsells' => [$offer->id]])
            ->assertRedirect(route('rooms.board'))->assertSessionHasNoErrors();
        $this->assertSame($this->room->id, $booking->fresh()->room_id);
        $this->assertSame(0, $booking->addonsTotal());
        $this->expectException(RoomNotAvailableException::class);
        app(BookingService::class)->reschedule($booking, [
            'room' => $target, 'starts_at' => $booking->starts_at, 'duration_minutes' => 60, 'guests_count' => 1,
        ]);
    }

    private function reserve(string $time = '12:00', array $extra = []): Booking
    {
        return app(BookingService::class)->create(array_merge(['room' => Room::first(), 'customer' => Customer::first(), 'starts_at' => Carbon::parse('2026-10-05 '.$time), 'duration_minutes' => 60, 'guests_count' => 1], $extra));
    }

    public function test_regression_early_departure_releases_actual_occupancy(): void
    {
        (require database_path('migrations/2026_08_19_090003_add_consumption_offered_to_bookings_table.php'))->up();
        $b = $this->reserve('14:00');
        $this->travelTo(Carbon::parse('2026-10-05 11:00'));
        $this->payRoom($b)->post('/reservas/'.$b->code.'/checkin')->assertRedirect()->assertSessionHasNoErrors();
        $this->travelTo(Carbon::parse('2026-10-05 12:00'));
        $this->post('/reservas/'.$b->code.'/finalizar', ['confirm_room_checked' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame('FINALIZADA', $b->booking_status);
        $this->assertSame('12:00', $b->ends_at->format('H:i'));
        $this->assertSame('11:00', $b->starts_at->format('H:i'));
        $this->assertTrue(app(AvailabilityChecker::class)->isAvailable($b->room, Carbon::parse('2026-10-05 12:30'), Carbon::parse('2026-10-05 13:30')));
    }

    public function test_regression_late_checkin_rejects_expired_stay_when_extension_conflicts(): void
    {
        $late = $this->reserve();
        $next = $this->reserve('14:00');
        $this->travelTo(Carbon::parse('2026-10-05 13:50'));
        $this->payRoom($late)->post('/reservas/'.$late->code.'/checkin')->assertRedirect()->assertSessionHasErrors('booking');
        $this->assertSame('PENDIENTE_PAGO', $late->fresh()->booking_status);
        $this->assertNull($late->fresh()->checked_in_at);
        $this->travelTo(Carbon::parse('2026-10-05 14:00'));
        $this->payRoom($next)->post('/reservas/'.$next->code.'/checkin')->assertRedirect(route('rooms.board'))->assertSessionHasNoErrors();
    }

    public function test_regression_upgrade_preserves_base_when_guest_count_changes(): void
    {
        $b = $this->reserve();
        $cat = RoomCategory::create(['name' => 'PLUS', 'base_capacity' => 2, 'is_active' => true]);
        $target = Room::create(['name' => 'PLUS 102', 'room_category_id' => $cat->id, 'operational_status' => 'activa']);
        RateRule::first()->prices()->create(['room_category_id' => $cat->id, 'duration_minutes' => 60, 'price' => 30000]);
        $offer = UpsellOffer::create(['name' => 'Upgrade', 'type' => 'category_upgrade', 'is_active' => true, 'from_room_category_id' => $b->room->room_category_id, 'to_room_category_id' => $cat->id, 'price' => 1000]);
        $this->assertTrue(app(BookingAllocationService::class)->upgrade($b, $offer, auth()->id()));
        $this->assertSame(21000, $b->price_final + $b->addonsTotal());
        $b = app(BookingService::class)->reschedule($b, ['room' => $target, 'starts_at' => $b->starts_at, 'duration_minutes' => 60, 'guests_count' => 2]);
        $this->assertSame(0, $b->extra_guests_fee);
        $this->assertSame(21000, $b->price_final + $b->addonsTotal());
        $b = app(BookingService::class)->reschedule($b, ['room' => $target, 'starts_at' => $b->starts_at, 'duration_minutes' => 60, 'guests_count' => 3]);
        $this->assertSame(10000, $b->extra_guests_fee);
        $this->assertSame(31000, $b->price_final + $b->addonsTotal());
        $b = app(BookingService::class)->reschedule($b, ['room' => $target, 'starts_at' => $b->starts_at, 'duration_minutes' => 60, 'guests_count' => 1]);
        $this->assertSame(21000, $b->price_final + $b->addonsTotal());
        $this->assertSame(1, $b->addons()->count());
    }

    public function test_regression_upgraded_booking_moved_within_destination_keeps_origin_price(): void
    {
        $b = $this->reserve();
        $cat = RoomCategory::create(['name' => 'PLUS', 'base_capacity' => 2, 'is_active' => true]);
        Room::create(['name' => 'PLUS 101', 'room_category_id' => $cat->id, 'operational_status' => 'activa']);
        $other = Room::create(['name' => 'PLUS 102', 'room_category_id' => $cat->id, 'operational_status' => 'activa']);
        RateRule::first()->prices()->create(['room_category_id' => $cat->id, 'duration_minutes' => 60, 'price' => 30000]);
        $offer = UpsellOffer::create(['name' => 'Sube a PLUS', 'type' => 'category_upgrade', 'is_active' => true, 'from_room_category_id' => $b->room->room_category_id, 'to_room_category_id' => $cat->id, 'price' => 1000]);
        $this->assertTrue(app(BookingAllocationService::class)->upgrade($b, $offer, auth()->id()));
        $b->refresh();
        $this->assertSame(21000, $b->price_final + $b->addonsTotal());

        // Recepción la mueve a otra PLUS con "Modificar": no se vuelve a cobrar la subida.
        $target = $b->room_id === $other->id ? Room::where('name', 'PLUS 101')->first() : $other;
        $b = app(BookingService::class)->reschedule($b, ['room' => $target, 'starts_at' => $b->starts_at, 'duration_minutes' => 60, 'guests_count' => 1]);
        $this->assertSame(20000, $b->price_final);
        $this->assertSame(21000, $b->price_final + $b->addonsTotal());

        // Y al correr el horario tampoco.
        $b = app(BookingService::class)->reschedule($b, ['room' => $target, 'starts_at' => $b->starts_at->copy()->addHour(), 'duration_minutes' => 60, 'guests_count' => 1]);
        $this->assertSame(21000, $b->price_final + $b->addonsTotal());

        // Si vuelve a la categoría de origen, se cotiza normal con su pieza real.
        $b = app(BookingService::class)->reschedule($b, ['room' => $this->room, 'starts_at' => $b->starts_at, 'duration_minutes' => 60, 'guests_count' => 1]);
        $this->assertSame(20000, $b->price_final);
    }

    public function test_regression_restock_reloads_stock_after_sale(): void
    {
        (require database_path('migrations/2026_08_19_150001_add_inventory_to_products_table.php'))->up();
        $b = $this->reserve();
        $product = Product::create(['name' => 'Bebida', 'price' => 1000, 'track_inventory' => true, 'stock' => 10, 'is_active' => true]);
        $b->update(['checked_in_at' => now(), 'booking_status' => 'CHECK_IN']);
        $request = new class($b, $product) extends Request
        {
            public function __construct(private Booking $booking, private Product $product)
            {
                parent::__construct();
            }

            public function validate(array $rules, ...$params): array
            {
                app(ConsumptionService::class)->addProduct($this->booking, $this->product, 1, auth()->id());

                return ['delta' => 5];
            }
        };
        app(ProductController::class)->restock($request, $product);
        $this->assertSame(14, $product->fresh()->stock);
        $this->assertSame(1, $b->addons()->count());
    }

    private function catalogQuoteRequest(array $overrides = []): TestResponse
    {
        return $this->getJson('/catalogo/reservar/disponibilidad?'.http_build_query(array_merge([
            'room_category_id' => $this->room->room_category_id, 'date' => '2026-10-05',
            'time_hour' => 12, 'time_minute' => 0, 'duration_minutes' => 60, 'guests_count' => 2,
        ], $overrides)));
    }

    public function test_catalog_quote_matches_the_booking_price_including_extra_people(): void
    {
        $this->room->category->update(['max_capacity' => 5]);
        $quote = $this->catalogQuoteRequest(['guests_count' => 3])->assertOk()
            ->assertJsonPath('available', true)->assertJsonPath('quote.stay_total', 30000)
            ->assertJsonPath('quote.currency', 'CLP')->json('quote');
        $this->assertSame(0, Booking::count());
        $booking = $this->booking(['guests_count' => 3]);
        $this->assertSame($booking->price_final, $quote['stay_total']);
    }

    public function test_catalog_quote_supports_the_twelve_guests_advertised_by_the_category(): void
    {
        $this->room->category->update(['max_capacity' => 12]);
        $quote = $this->catalogQuoteRequest(['guests_count' => 12])->assertOk()
            ->assertJsonPath('available', true)->json('quote');
        $this->post('/catalogo/reservar', [
            'room_category_id' => $this->room->room_category_id, 'date' => '2026-10-05',
            'time_hour' => 12, 'time_minute' => 0, 'duration_minutes' => 60, 'guests_count' => 12,
            'first_name' => 'Cliente', 'last_name' => 'Prueba', 'phone' => Customer::first()->phone_e164,
            'email' => 'cliente@ejemplo.cl', 'document_type' => 'rut', 'document_number' => '11.111.111-1', 'accept_privacy' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(12, Booking::firstOrFail()->guests_count);
        $this->assertSame(Booking::firstOrFail()->price_final, $quote['stay_total']);
        $this->catalogQuoteRequest(['guests_count' => 13])->assertUnprocessable()->assertJsonValidationErrors('guests_count');
    }

    public function test_catalog_quote_prefers_the_offer_over_a_non_stackable_code(): void
    {
        $this->offer(['discount_value' => 20]);
        Coupon::create(['code' => 'HALF', 'internal_name' => 'Mitad', 'is_active' => true, 'discount_type' => 'percentage', 'discount_value' => 50]);
        $quote = $this->catalogQuoteRequest(['coupon_code' => 'HALF'])->assertOk()
            ->assertJsonPath('quote.original', 20000)->assertJsonPath('quote.discount', 4000)
            ->assertJsonPath('quote.stay_total', 16000)->json('quote');
        $this->assertSame(0, CouponRedemption::count());
        $this->assertSame($this->booking(['coupon_code' => 'HALF'])->price_final, $quote['stay_total']);
    }

    public function test_catalog_quote_applies_a_valid_public_code_without_redeeming_it(): void
    {
        Coupon::create(['code' => 'QUARTER', 'internal_name' => 'Cuarto', 'is_active' => true, 'discount_type' => 'percentage', 'discount_value' => 25]);
        $quote = $this->catalogQuoteRequest(['coupon_code' => 'QUARTER'])->assertOk()
            ->assertJsonPath('quote.discount', 5000)->assertJsonPath('quote.conditional', false)->json('quote');
        $this->assertSame(0, CouponRedemption::count());
        $this->assertSame($this->booking(['coupon_code' => 'QUARTER'])->price_final, $quote['stay_total']);
    }

    public function test_catalog_quote_does_not_promise_age_discounts_or_invalid_codes(): void
    {
        Coupon::create(['code' => 'MAYORES', 'internal_name' => 'Mayores', 'is_active' => true, 'min_age' => 65, 'discount_type' => 'percentage', 'discount_value' => 50]);
        $this->catalogQuoteRequest(['coupon_code' => 'MAYORES'])->assertOk()
            ->assertJsonPath('quote.stay_total', 20000)->assertJsonPath('quote.conditional', true);
        $this->catalogQuoteRequest(['coupon_code' => 'NO-EXISTE'])->assertOk()
            ->assertJsonPath('quote.discount', 0)->assertJsonPath('quote.conditional', true);
        $this->assertSame(0, Booking::count());
    }

    public function test_catalog_quote_is_cleared_when_there_is_no_capacity_or_availability(): void
    {
        $this->room->category->update(['max_capacity' => 2]);
        $this->catalogQuoteRequest(['guests_count' => 3])->assertOk()
            ->assertJsonPath('available', false)->assertJsonPath('quote', null);
        $this->booking();
        $this->catalogQuoteRequest()->assertOk()->assertJsonPath('available', false)->assertJsonPath('quote', null);
    }

    public function test_catalog_quote_short_stay_keeps_extra_people_and_skips_coupons(): void
    {
        $rate = RateRule::first();
        $short = ['rate_rule' => $rate, 'full_price' => 20000, 'price' => 15000];
        $quote = app(CatalogPriceQuote::class)->forStay($this->room, Carbon::parse('2026-10-05 12:00'), 60, 3, $short, 'NO-EXISTE');
        $this->assertSame(30000, $quote['original']);
        $this->assertSame(5000, $quote['discount']);
        $this->assertSame(25000, $quote['stay_total']);
    }

    public function test_regression_public_availability_requires_price_for_duration(): void
    {
        $other = RateRule::create(['name' => 'OTRA', 'is_active' => false]);
        $other->prices()->create(['room_category_id' => Room::first()->room_category_id, 'duration_minutes' => 180, 'price' => 40000]);
        $data = ['room_category_id' => Room::first()->room_category_id, 'date' => '2026-10-05', 'time_hour' => 12, 'time_minute' => 0, 'duration_minutes' => 180];
        $this->getJson('/catalogo/reservar/disponibilidad?'.http_build_query($data))->assertOk()->assertJsonPath('available', false);
        $this->post('/catalogo/reservar', $data + ['guests_count' => 1, 'first_name' => 'Cliente', 'last_name' => 'Prueba', 'phone' => Customer::first()->phone_e164, 'email' => 'cliente@ejemplo.cl', 'document_type' => 'rut', 'document_number' => '11.111.111-1', 'accept_privacy' => 1])
            ->assertRedirect()->assertSessionHasErrors('duration_minutes');
        $this->assertSame(0, Booking::count());
        RateRule::where('is_active', true)->first()->prices()->create(['room_category_id' => Room::first()->room_category_id, 'duration_minutes' => 180, 'price' => 40000]);
        $this->getJson('/catalogo/reservar/disponibilidad?'.http_build_query($data))->assertOk()->assertJsonPath('available', true);
        $this->post('/catalogo/reservar', $data + ['guests_count' => 1, 'first_name' => 'Cliente', 'last_name' => 'Prueba', 'phone' => Customer::first()->phone_e164, 'email' => 'cliente@ejemplo.cl', 'document_type' => 'rut', 'document_number' => '11.111.111-1', 'accept_privacy' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());
    }

    public function test_late_arrival_extends_when_there_is_room_and_opening_time(): void
    {
        // Tolerancia amplia: 110 min de atraso quedan dentro, el contador parte de cero.
        LateArrivalSetting::current()->update(['tolerance_minutes' => 120]);
        $booking = $this->reserve();
        $this->travelTo(Carbon::parse('2026-10-05 13:50'));
        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin')->assertRedirect(route('rooms.board'))->assertSessionHasNoErrors();
        $this->assertSame('14:50', $booking->fresh()->ends_at->format('H:i'));
        $this->assertSame(20000, $booking->fresh()->price_final);
    }

    public function test_late_arrival_past_tolerance_cannot_check_in_after_its_time_ended(): void
    {
        // Regla por defecto (15 min, se descuenta el exceso): reserva de 1 h que
        // terminaba 13:00 sale 13:15; llegando 13:50 su horario ya terminó.
        $booking = $this->reserve();
        $this->travelTo(Carbon::parse('2026-10-05 13:50'));
        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin')->assertSessionHasErrors('booking');
        $this->assertNull($booking->fresh()->checked_in_at);
    }

    public function test_late_arrival_after_closing_is_rejected_before_registering_checkin(): void
    {
        $booking = $this->reserve();
        RateRule::first()->windows()->update(['start_time' => '10:00:00', 'end_time' => '13:00:00', 'wraps_midnight' => false]);
        $this->travelTo(Carbon::parse('2026-10-05 13:50'));
        $this->payRoom($booking)->post('/reservas/'.$booking->code.'/checkin')->assertSessionHasErrors('booking');
        $this->assertNull($booking->fresh()->checked_in_at);
        $this->assertSame(0, AuditLog::where('action', 'reserva.check_in')->count());
    }

    public function test_guest_only_edit_preserves_base_and_recalculates_existing_offer(): void
    {
        $offer = $this->offer(['max_uses_total' => 1]);
        $booking = $this->reserve();
        $this->assertSame(16000, $booking->price_final);
        // Simula cambio del tarifario después de reservar: editar personas
        // debe conservar la base guardada, no recotizarla a 30.000.
        RateRule::first()->prices()->update(['price' => 30000]);
        $booking = app(BookingService::class)->reschedule($booking, [
            'room' => $this->room, 'starts_at' => $booking->starts_at, 'duration_minutes' => 60, 'guests_count' => 3,
        ]);
        $this->assertSame(30000, $booking->price_original);
        $this->assertSame(10000, $booking->extra_guests_fee);
        $this->assertSame(24000, $booking->price_final);
        $this->assertSame(1, $offer->redemptions()->count());
        $this->assertSame(6000, $offer->redemptions()->first()->discount_amount);
    }

    public function test_an_early_check_out_keeps_the_booked_departure_and_shows_both_times(): void
    {
        $booking = $this->booking(['created_by' => auth()->id()]);
        $booking->update(['booking_status' => 'CHECK_IN', 'checked_in_at' => Carbon::parse('2026-10-05 12:05')]);
        // Como al finalizar: salieron 12:40 y ends_at se acorta para liberar el Playroom.
        $booking->update(['booking_status' => 'FINALIZADA', 'checked_out_at' => Carbon::parse('2026-10-05 12:40'), 'ends_at' => Carbon::parse('2026-10-05 12:40')]);

        $booking->refresh();
        $this->assertSame('13:00', $booking->bookedEndsAt()->format('H:i'));
        $this->assertSame('12:40', $booking->ends_at->format('H:i'));
        $this->assertSame(-20, $booking->checkOutDiffMinutes());

        $this->get(route('rooms.bookings', $this->room))->assertOk()
            ->assertSee('Entró 12:05')->assertSee('Salió 12:40 (contratada 13:00 · 20 min antes)');
    }

    public function test_room_closing_snapshot_records_the_state_at_three_and_when_each_room_was_enabled_next_day(): void
    {
        $aseoRoom = Room::create(['name' => 'GO 102', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        $closing = app(RoomClosingLog::class);

        $this->travelTo(Carbon::parse('2026-11-02 20:00'));
        $aseoRoom->update(['operational_status' => 'aseo']);
        AuditLog::record(auth()->id(), 'habitacion.enviar_aseo', 'Room', $aseoRoom->id, ['operational_status' => 'activa'], ['operational_status' => 'aseo']);
        $this->assertSame(0, $closing->takeDueSnapshot(), 'el 1/11 cerró hace horas: no se toma foto atrasada');

        // Pasado el corte de las 03:00: foto del día 2/11, una sola vez.
        $this->travelTo(Carbon::parse('2026-11-03 03:05'));
        $this->assertSame(2, $closing->takeDueSnapshot());
        $this->assertSame(0, $closing->takeDueSnapshot());

        // En la mañana se habilita el que quedó en aseo, y se apaga un piso.
        $this->travelTo(Carbon::parse('2026-11-03 11:15'));
        $aseoRoom->update(['operational_status' => 'activa']);
        AuditLog::record(auth()->id(), 'habitacion.aseo_listo', 'Room', $aseoRoom->id, ['operational_status' => 'aseo'], ['operational_status' => 'activa', 'cleaned_by' => 'Ana']);
        $this->post(route('admin.floors.toggle', 'piso_2_sur_enabled'))->assertRedirect();

        $this->travelTo(Carbon::parse('2026-11-04 09:00'));
        $page = $this->get(route('aseo.closing', '2026-11-02'))->assertOk()->assertSee('Cierre del Lunes 2/11')->assertSee('Piso 2 Sur');
        $report = $page->viewData('report');
        $this->assertSame('foto', $report['source']);
        $this->assertSame([1, 1, 1, '11:15'], [$report['summary']['ready'], $report['summary']['aseo'], $report['summary']['opened'], $report['summary']['first_opened']->format('H:i')]);
        $row = $report['rows']->firstWhere('room.id', $aseoRoom->id);
        $this->assertSame(['aseo', '11:15', 'Ana'], [$row['state']['status'], $row['opened_at']->format('H:i'), $row['cleaned_by']]);

        // El 1/11 no tiene foto: se reconstruye (a esa hora el GO 102 todavía estaba lista).
        $day = $closing->day(Carbon::parse('2026-11-01'));
        $this->assertSame(['registro', 2, 0], [$day['source'], $day['summary']['ready'], $day['summary']['aseo']]);

        // El 3/11 cerró a las 03:00 del 4/11 y ya pasaron más de 30 minutos: no hay foto en vivo.
        $this->assertSame(0, $closing->takeDueSnapshot());
        $this->assertSame(['2026-11-03', '2026-11-02'], $page->viewData('history')->map(fn ($h) => $h['date']->toDateString())->all());
    }

    public function test_closing_shows_how_many_rooms_were_ready_at_opening_and_which_ones_hold_it_up(): void
    {
        // El martes abre a las 10:30.
        RateRule::first()->windows()->create(['weekday' => 2, 'start_time' => '10:30:00', 'end_time' => '23:00:00', 'wraps_midnight' => false]);
        $late = Room::create(['name' => 'GO 102', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        $early = Room::create(['name' => 'GO 103', 'room_category_id' => $this->room->room_category_id, 'operational_status' => 'activa', 'buffer_minutes' => 30]);
        $closing = app(RoomClosingLog::class);

        $this->travelTo(Carbon::parse('2026-11-02 20:00'));
        foreach ([$late, $early] as $room) {
            $room->update(['operational_status' => 'aseo']);
            AuditLog::record(auth()->id(), 'habitacion.enviar_aseo', 'Room', $room->id, ['operational_status' => 'activa'], ['operational_status' => 'aseo']);
        }
        $this->travelTo(Carbon::parse('2026-11-03 03:05'));
        $closing->takeDueSnapshot();
        // 103 queda lista a las 09:40 (antes de abrir); 102 a las 11:15 (45 min tarde).
        $this->travelTo(Carbon::parse('2026-11-03 09:40'));
        $early->update(['operational_status' => 'activa']);
        AuditLog::record(auth()->id(), 'habitacion.aseo_listo', 'Room', $early->id, ['operational_status' => 'aseo'], ['operational_status' => 'activa']);
        $this->travelTo(Carbon::parse('2026-11-03 11:15'));
        $late->update(['operational_status' => 'activa']);
        AuditLog::record(auth()->id(), 'habitacion.aseo_listo', 'Room', $late->id, ['operational_status' => 'aseo'], ['operational_status' => 'activa']);

        $this->travelTo(Carbon::parse('2026-11-04 09:00'));
        $page = $this->get(route('aseo.closing', '2026-11-02'))->assertOk()->assertSee('Abrimos con')->assertSee('Dónde se traba la apertura');
        $report = $page->viewData('report');
        $this->assertSame('10:30', $report['motel_opens_at']->format('H:i'));
        $this->assertSame(2, $report['summary']['ready_at_opening']);
        $this->assertSame(1, $report['summary']['dirty_at_opening']);
        $this->assertSame(['GO 102'], $report['summary']['dirty_names']);

        $conflicts = $page->viewData('conflicts');
        $this->assertSame(1, $conflicts['rooms']->count());
        $this->assertSame(['GO 102', 1, 45], [$conflicts['rooms'][0]['room']->name, $conflicts['rooms'][0]['times'], $conflicts['rooms'][0]['avg_delay']]);
        $this->assertSame('GO', $conflicts['categories'][0]['name']);
    }

    public function test_weekday_average_divides_by_every_such_day_of_the_month_and_compares_with_previous_months(): void
    {
        $sale = fn (string $date, int $amount) => HistoricalSale::create(['source' => 'planilla-test', 'source_row' => random_int(1, 999999), 'sold_on' => $date, 'sale_type' => 'ALOJAMIENTO', 'amount_main' => $amount, 'amount_extras' => 0]);
        $sale('2026-09-01', 10000);
        $sale('2026-09-07', 40000);
        $sale('2026-09-14', 20000);
        $sale('2026-10-26', 100000);
        $sale('2026-10-31', 10000);
        $this->travelTo(Carbon::parse('2026-11-03 12:00'));

        $result = app(WeekdayAverages::class)->forMonth(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'));
        $monday = $result['rows'][1];
        // Octubre: 4 lunes, solo uno vendió. Septiembre: 4 lunes, $60.000.
        $this->assertSame([4, 100000, 25000, 15000, 15000, 4], [$monday['days'], $monday['sales'], $monday['average'], $monday['last_month'], $monday['historical'], $monday['historical_days']]);
        $this->assertEqualsWithDelta(0.6667, $monday['vs_historical'], 0.001);
        $this->assertSame('planilla', $result['source']);
        $this->assertSame(['2026-09'], $result['months']->map(fn ($m) => $m['month']->format('Y-m'))->all());

        $this->get(route('sales.monthly', '2026-10'))->assertOk()->assertSee('Promedio por día de la semana vs. meses anteriores')->assertSee('+66,7%');
    }

    public function test_customer_lookup_by_rut_for_the_id_scanner(): void
    {
        $this->createSegmentRulesTable();

        $this->get(route('customers.lookup', ['rut' => '11.111.111-1']))
            ->assertOk()
            ->assertJson(['found' => true, 'phone' => '+56911111111', 'first_name' => 'Cliente']);

        $this->get(route('customers.lookup', ['rut' => '22222222-2']))->assertOk()->assertJson(['found' => false]);
        $this->get(route('customers.lookup', ['rut' => '11111111-2']))->assertOk()->assertJson(['found' => false]);
        $this->get(route('customers.lookup', ['phone' => '+56911111111']))->assertOk()->assertJson(['found' => true]);

        // Sin ficha: el nombre sale de las planillas (solo el nombre) y la lectura se cuenta sin guardar el RUT.
        $saleId = DB::table('historical_sales')->insertGetId(['source' => 'resumen-junio', 'source_row' => 1, 'sold_on' => '2026-06-12', 'sale_type' => 'ALOJAMIENTO', 'amount_main' => 30000]);
        DB::table('historical_guests')->insert(['historical_sale_id' => $saleId, 'name' => 'ANA MARÍA SOTO', 'document' => '12345678-5', 'document_kind' => 'rut']);

        $this->get(route('customers.lookup', ['rut' => '12.345.678-5', 'scan' => 1]))
            ->assertOk()
            ->assertExactJson(['found' => false, 'first_name' => 'Ana', 'last_name' => 'María Soto']);
        $this->get(route('customers.lookup', ['rut' => '22222222-2', 'scan' => 1]))->assertExactJson(['found' => false]);

        $this->assertSame(['planilla', 'nuevo'], AuditLog::where('action', 'carnet.escaneo')->orderBy('id')->get()->map(fn ($log) => $log->new_value['source'])->all());
        $this->assertStringNotContainsString('12345678', AuditLog::where('action', 'carnet.escaneo')->get()->toJson());
    }

    public function test_name_suggestions_are_loose_words_seen_more_than_once(): void
    {
        $lists = app(NameSuggestions::class)->build(collect([
            'MARÍA GONZALEZ', 'María Soto', 'Juan Carlos González Rojas', 'Juan Soto Rojas', 'Ana De La Fuente', 'X', 'Pedro 123',
        ]));

        $this->assertSame(['María', 'Juan'], $lists['first']);
        $this->assertSame(['González', 'Soto', 'Rojas'], $lists['last']);

        $this->get(route('customers.names'))->assertOk()->assertJsonStructure(['first', 'last']);

        // La lista base va detrás de lo propio, sin repetir y con su tilde.
        $merged = app(NameSuggestions::class)->withBase(['Gonzalez', 'Fuentealba'], 'apellidos.txt');
        $this->assertSame(['González', 'Fuentealba'], array_slice($merged, 0, 2));
        $this->assertSame(1, count(array_keys($merged, 'González', true)));
        $this->assertContains('Huenchumilla', $merged);
        $this->assertContains('Quispe', $merged);
        $this->assertNotContains('Gonzalez', $merged);
    }

    private function createSegmentRulesTable(): void
    {
        Schema::create('customer_segment_rules', function ($t) {
            $t->id();
            $t->string('segment');
            $t->integer('minimum_stays')->default(0);
            $t->integer('stars')->default(0);
        });
    }

    public function test_reception_only_sees_companions_during_the_stay(): void
    {
        $this->createSegmentRulesTable();
        $booking = $this->booking();
        BookingGuest::create(['booking_id' => $booking->id, 'name' => 'Persona Reservada', 'id_document' => '22222222-2']);
        $host = User::factory()->create(['role' => 'recepcion']);
        $admin = User::factory()->create(['role' => 'administrador']);

        $this->actingAs($host)->get(route('reservations.show', $booking->code))->assertOk()->assertSee('Persona Reservada');

        $booking->update(['booking_status' => 'FINALIZADA', 'checked_out_at' => now()]);

        $this->actingAs($host)->get(route('reservations.show', $booking->code))->assertOk()
            ->assertDontSee('Persona Reservada')->assertDontSee('22222222-2');
        $this->actingAs($admin)->get(route('reservations.show', $booking->code))->assertOk()->assertSee('Persona Reservada');
    }

    public function test_support_can_look_as_host_without_changing_anything(): void
    {
        $this->createSegmentRulesTable();
        Schema::create('staff_shift_logs', function ($t) {
            $t->id();
            $t->foreignId('user_id');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->timestamps();
        });
        $support = User::factory()->create(['role' => 'soporte']);
        $booking = $this->booking();
        $booking->update(['booking_status' => 'FINALIZADA', 'checked_out_at' => now()]);
        BookingGuest::create(['booking_id' => $booking->id, 'name' => 'Persona Reservada']);

        $this->actingAs(User::factory()->create(['role' => 'recepcion']))->post(route('host_view.start'))->assertForbidden();

        $this->actingAs($support)->get(route('reservations.show', $booking->code))->assertSee('Persona Reservada');
        $this->post(route('host_view.start'))->assertRedirect(route('rooms.board'));

        // Cada petición real carga la cuenta de nuevo; acá hay que hacerlo a mano.
        $asHost = fn () => $this->actingAs($support->fresh())->withSession([ApplyHostView::SESSION_KEY => true]);

        $asHost()->get(route('reservations.show', $booking->code))->assertOk()->assertDontSee('Persona Reservada')->assertSee('Vista de anfitrión');
        $asHost()->get(route('admin.mercadopago.index'))->assertForbidden();

        // Solo mirar: no guarda, no abre turno y la cuenta sigue siendo soporte.
        $asHost()->from(route('reservations.show', $booking->code))
            ->post(route('bookings.real_times', $booking->code), [])
            ->assertRedirect(route('reservations.show', $booking->code))->assertSessionHas('host_view_blocked');
        $this->assertSame('soporte', $support->fresh()->role);
        $this->assertSame(0, DB::table('staff_shift_logs')->where('user_id', $support->id)->count());

        $asHost()->post(route('host_view.stop'))->assertRedirect(route('rooms.board'));
        $this->assertFalse(session()->has(ApplyHostView::SESSION_KEY));
    }

    public function test_rooms_are_rented_first_floor_then_north_then_south(): void
    {
        $order = collect([
            ['name' => 'PLUS 311', 'wing' => 'sur'], ['name' => 'PLUS 207', 'wing' => 'sur'],
            ['name' => 'PLUS 101', 'wing' => null], ['name' => 'PLUS 302', 'wing' => 'norte'], ['name' => 'PLUS 202', 'wing' => 'norte'],
        ])->map(fn ($r) => new Room($r))->sortBy(fn (Room $r) => $r->rentOrder())->pluck('name')->all();

        $this->assertSame(['PLUS 101', 'PLUS 202', 'PLUS 302', 'PLUS 207', 'PLUS 311'], $order);
    }

    public function test_a_stay_must_end_an_hour_before_the_next_reservation_of_the_room(): void
    {
        $this->booking(['starts_at' => Carbon::parse('2026-10-05 18:00')]);
        $checker = app(AvailabilityChecker::class);
        $day = fn (string $time) => Carbon::parse('2026-10-05 '.$time);

        $this->assertTrue($checker->isAvailable($this->room, $day('13:00'), $day('16:00')));
        $this->assertTrue($checker->isAvailable($this->room, $day('14:00'), $day('17:00')));
        $this->assertFalse($checker->isAvailable($this->room, $day('14:15'), $day('17:15')));
        $this->assertTrue($checker->hasReservationSoon($this->room, $day('16:00')));
        $this->assertFalse($checker->hasReservationSoon($this->room, $day('19:00')));
    }

    public function test_board_offers_a_south_room_before_a_front_room_with_a_reservation(): void
    {
        $room = function (int $id, string $name, ?string $wing) {
            $model = new Room(['room_category_id' => 1, 'name' => $name, 'wing' => $wing]);
            $model->id = $id;

            return $model;
        };
        $rooms = collect([$room(1, 'PLUS 201', 'norte'), $room(2, 'PLUS 207', 'sur'), $room(3, 'PLUS 307', 'sur')]);

        $this->assertSame([1], Room::offeredNow($rooms));
        $this->assertSame([2], Room::offeredNow($rooms, [1]));
        $this->assertSame([1], Room::offeredNow($rooms, [1, 2, 3])); // sin alternativa, se sigue ofreciendo
    }

    public function test_south_wing_only_enters_when_the_category_runs_out_of_first_floor_and_north(): void
    {
        $room = function (int $id, int $category, string $name, ?string $wing) {
            $model = new Room(['room_category_id' => $category, 'name' => $name, 'wing' => $wing]);
            $model->id = $id;

            return $model;
        };

        $offered = Room::offeredNow(collect([
            $room(1, 1, 'PLUS 101', null), $room(2, 1, 'PLUS 202', 'norte'), $room(3, 1, 'PLUS 207', 'sur'),
            $room(4, 2, 'MAX 310', 'sur'), $room(5, 2, 'MAX 210', 'sur'),
        ]));

        $this->assertEqualsCanonicalizing([1, 2, 5], $offered);
    }

    public function test_cash_payment_can_leave_the_receipt_for_later(): void
    {
        $booking = $this->booking();
        $cash = PaymentMethod::firstOrCreate(['code' => 'efectivo'], ['name' => 'Efectivo', 'is_active' => true]);

        $this->post(route('payments.store', $booking->code), ['payment_method_id' => $cash->id, 'amount' => 1000, 'request_token' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();

        $payment = $booking->payments()->first();
        $this->assertNull($payment->receipt_number);

        $this->put(route('payments.document', $payment), ['receipt_number' => '96302']);
        $this->assertSame('96302', $payment->fresh()->receipt_number);
    }

    public function test_ending_soon_lists_only_stays_about_to_leave_or_recently_late(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 11:00'));
        $soon = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $soon->update(['booking_status' => 'CHECK_IN', 'checked_in_at' => Carbon::parse('2026-10-05 12:00'), 'ends_at' => Carbon::parse('2026-10-05 15:08')]);
        $this->travelTo(Carbon::parse('2026-10-05 15:00'));

        $list = $this->actingAs(User::factory()->create(['role' => 'recepcion']))->getJson(route('rooms.ending_soon'))->assertOk()->json();
        $this->assertSame([$soon->code], array_column($list, 'code'));
        $this->assertSame(8, $list[0]['minutes']);

        // Atrasada: sigue en la lista con minutos negativos, y deja de salir después de 1 hora o al hacer check-out.
        $this->travelTo(Carbon::parse('2026-10-05 15:20'));
        $this->assertSame(-12, $this->getJson(route('rooms.ending_soon'))->json('0.minutes'));
        $this->travelTo(Carbon::parse('2026-10-05 16:30'));
        $this->assertSame([], $this->getJson(route('rooms.ending_soon'))->json());
    }

    public function test_temporary_notes_leave_after_24_hours_and_only_admins_pin_them(): void
    {
        (require database_path('migrations/2026_11_04_120000_create_shift_notes_tables.php'))->up();
        (require database_path('migrations/2026_11_05_100000_add_pinned_to_shift_notes.php'))->up();
        $next = User::factory()->create(['role' => 'recepcion']);
        $admin = User::factory()->create(['role' => 'administrador']);

        // Temporal: sale a las 24 horas pero queda en el libro. Fija (solo administración): sigue hasta quitarla.
        $this->actingAs($next)->post(route('shift_notes.store'), ['category' => 'Otro', 'body' => 'Fija pedida por anfitriona', 'pinned' => 1]);
        $this->assertFalse(ShiftNote::where('body', 'Fija pedida por anfitriona')->sole()->pinned);
        $this->actingAs($admin)->post(route('shift_notes.store'), ['category' => 'Otro', 'body' => 'Regla permanente', 'pinned' => 1]);
        $pinned = ShiftNote::where('body', 'Regla permanente')->sole();
        $this->assertTrue($pinned->pinned);
        $this->travel(25)->hours();
        $this->assertSame([$pinned->id], ShiftNote::today()->pluck('id')->all());
        $this->assertSame([$pinned->id], ShiftNote::alertFor($next)->pluck('id')->all());
        $this->assertSame(2, ShiftNote::count());
        $this->actingAs($next)->post(route('shift_notes.unpin', $pinned))->assertForbidden();
        $this->actingAs($admin)->post(route('shift_notes.unpin', $pinned))->assertRedirect();
        $this->assertTrue(ShiftNote::today()->isEmpty());
    }

    public function test_shift_notes_alert_the_next_host_until_read_and_keep_who_read_them(): void
    {
        (require database_path('migrations/2026_11_04_120000_create_shift_notes_tables.php'))->up();
        (require database_path('migrations/2026_11_05_100000_add_pinned_to_shift_notes.php'))->up();
        $author = User::factory()->create(['role' => 'recepcion']);
        $next = User::factory()->create(['role' => 'recepcion']);

        $this->actingAs($author)->post(route('shift_notes.store'), ['category' => 'Caja', 'body' => 'Faltan monedas', 'urgent' => 1, 'pending' => 1])->assertSessionHasNoErrors();
        $note = ShiftNote::firstOrFail();

        $this->assertTrue(ShiftNote::alertFor($author)->isEmpty()); // no se avisa a quien la escribió
        $this->assertSame([$note->id], ShiftNote::alertFor($next)->pluck('id')->all());

        $this->actingAs($next)->post(route('shift_notes.read'))->assertRedirect();
        $this->assertTrue(ShiftNote::alertFor($next)->isEmpty());
        $this->assertTrue($note->readers()->whereKey($next->id)->exists());

        // El libro completo también es para las anfitrionas.
        $this->createSegmentRulesTable();
        $this->actingAs($next)->get(route('shift_notes.index'))->assertOk()->assertSee('Faltan monedas')->assertSee('Registrar novedad');
        $this->get(route('shift_notes.index', ['q' => 'monedas', 'desde' => now()->toDateString()]))->assertOk()->assertSee('Faltan monedas');
        $this->assertCount(0, $this->get(route('shift_notes.index', ['q' => 'ampolleta']))->assertOk()->viewData('notes'));

        // En vista de anfitrión soporte sí puede escribir una novedad.
        $support = User::factory()->create(['role' => 'soporte']);
        $this->actingAs($support)->withSession([ApplyHostView::SESSION_KEY => true])
            ->post(route('shift_notes.store'), ['category' => 'Otro', 'body' => 'Prueba desde soporte'])->assertSessionHasNoErrors();
        $this->assertSame($support->id, ShiftNote::where('body', 'Prueba desde soporte')->value('user_id'));
        ShiftNote::where('body', 'Prueba desde soporte')->delete();

        $admin = User::factory()->create(['role' => 'administrador']);
        // Solo administración elimina novedades, y queda el texto en el registro de cambios.
        $removable = ShiftNote::create(['user_id' => $author->id, 'category' => 'Otro', 'body' => 'Escrita por error']);
        $this->actingAs($next)->delete(route('shift_notes.destroy', $removable))->assertForbidden();
        $this->get(route('shift_notes.index'))->assertDontSee('Eliminar');
        $this->assertDatabaseHas('shift_notes', ['id' => $removable->id]);
        $this->actingAs($admin)->get(route('shift_notes.index'))->assertSee('Eliminar');
        $this->delete(route('shift_notes.destroy', $removable))->assertRedirect();
        $this->assertDatabaseMissing('shift_notes', ['id' => $removable->id]);
        $this->assertStringContainsString('Escrita por error', (string) AuditLog::where('action', 'novedad.eliminada')->sole()->getRawOriginal('old_value'));

        // Soporte en vista de anfitrión ve lo mismo que ella, aunque haya escrito la novedad.
        $this->assertSame([$note->id], ShiftNote::previewAlert()->pluck('id')->all());

        // Las del día siguen a la vista aunque ya se leyeron; salen al cambiar el día operativo.
        $this->assertSame([$note->id], ShiftNote::today()->pluck('id')->all());
        $plain = ShiftNote::create(['user_id' => $author->id, 'category' => 'Otro', 'body' => 'Dato del día']);
        $this->assertTrue(ShiftNote::today()->pluck('id')->contains($plain->id));
        $this->travel(2)->days();
        $this->assertFalse(ShiftNote::today()->pluck('id')->contains($plain->id));
        $this->assertTrue(ShiftNote::today()->pluck('id')->contains($note->id)); // pendiente: sigue
        $this->travelBack();
        $plain->delete();

        // Una pendiente vieja se sigue avisando; una normal vieja, no.
        $third = User::factory()->create(['role' => 'recepcion']);
        ShiftNote::whereKey($note->id)->update(['created_at' => now()->subDays(10)]);
        $this->assertSame([$note->id], ShiftNote::alertFor($third)->pluck('id')->all());

        $this->post(route('shift_notes.resolve', $note), ['resolution' => 'Se cambió sencillo'])->assertSessionHasNoErrors();
        $this->assertFalse($note->fresh()->isOpen());
        $this->assertTrue(ShiftNote::alertFor($third)->isEmpty());

        $this->assertTrue(ShiftNote::alertFor(User::factory()->create(['role' => 'administrador']))->isEmpty());

        // Al entrar se avisan las reservas de las próximas 24 horas, no las de después.
        $this->travelTo(Carbon::parse('2026-10-05 10:00'));
        $booking = $this->booking();
        $this->assertTrue(ShiftNote::upcomingFor($next)->pluck('code')->contains($booking->code));
        $booking->update(['starts_at' => Carbon::parse('2026-10-08 12:00'), 'ends_at' => Carbon::parse('2026-10-08 13:00')]);
        $this->assertFalse(ShiftNote::upcomingFor($next)->pluck('code')->contains($booking->code));
    }

    public function test_reception_sends_transfer_details_and_moves_on(): void
    {
        (require database_path('migrations/2026_09_22_001051_add_payment_instructions_sent_at_to_bookings_table.php'))->up();
        config(['services.hh_payment.bank_titular' => 'Titular de prueba', 'services.hh_payment.bank_account_number' => '123']);
        $booking = $this->booking(['booking_status' => 'PENDIENTE_PAGO', 'expires_at' => now()->addMinutes(10)]);
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));

        $this->get(route('payments.create', ['code' => $booking->code, 'after' => 'board']))
            ->assertOk()->assertSee('Titular de prueba')->assertSee('Datos enviados, avanzar');

        $this->post(route('bookings.transfer_sent', $booking->code), ['after' => 'board'])->assertRedirect(route('rooms.board'));

        $fresh = $booking->fresh();
        $this->assertNull($fresh->expires_at);
        $this->assertNotNull($fresh->payment_instructions_sent_at);
        $this->assertSame('PENDIENTE_PAGO', $fresh->booking_status);
    }

    public function test_confirmed_transfer_can_be_registered_before_the_receipt(): void
    {
        $booking = $this->booking();
        $method = PaymentMethod::firstOrCreate(['code' => 'transferencia'], ['name' => 'Transferencia']);

        $this->post('/reservas/'.$booking->code.'/pago', [
            'payment_method_id' => $method->id, 'amount' => 5000, 'request_token' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(5000, $booking->fresh()->paidAmount());
        $this->assertNull($booking->payments()->sole()->receipt_number);
    }

    private function pedir(array $data = ['phone' => '+56 9 1111 2222', 'contact_id' => 'c1'])
    {
        $this->bienvenidaSchema();
        config(['services.ghl.inbound_secret' => 'token-ghl', 'services.ghl.private_token' => 'x', 'services.ghl.location_id' => 'loc']);

        return $this->postJson(route('webhooks.ghl.welcome_coupon', ['token' => 'token-ghl']), $data);
    }

    private function bienvenidaSchema(): void
    {
        if (! Schema::hasColumn('coupons', 'origin')) {
            foreach (['2026_09_23_193653_create_guest_reviews_table.php', '2026_10_31_120000_add_review_rewards.php', '2026_11_18_120000_add_google_clicked_at_to_guest_reviews.php'] as $file) {
                (require database_path('migrations/'.$file))->up();
            }
        }
        if (! Schema::hasColumn('coupons', 'is_public')) {
            (require database_path('migrations/2026_11_01_030000_add_is_public_to_coupons.php'))->up();
        }
        if (! Schema::hasColumn('coupons', 'lead_phone')) {
            (require database_path('migrations/2026_11_05_120000_add_lead_phone_to_coupons.php'))->up();
        }
    }

    public function test_bienvenida_requiere_token(): void
    {
        $this->bienvenidaSchema();
        config(['services.ghl.inbound_secret' => 'token-ghl']);
        $this->postJson(route('webhooks.ghl.welcome_coupon'), ['phone' => '+56911112222'])->assertStatus(401);
        $this->assertSame(0, Coupon::where('origin', 'bienvenida')->count());
    }

    public function test_bienvenida_persona_nueva_recibe_cupon_personal_de_15_por_ciento_y_15_dias(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $this->pedir()->assertOk()->assertJsonPath('result', 'cupon');

        $coupon = Coupon::where('lead_phone', '+56911112222')->firstOrFail();
        $this->assertSame('bienvenida', $coupon->origin);
        $this->assertEquals(15, $coupon->discount_value);
        $this->assertSame(1, $coupon->max_uses_total);
        $this->assertFalse((bool) $coupon->is_public);
        $this->assertNull($coupon->allowed_weekdays);
        $this->assertSame(now('America/Santiago')->addDays(15)->toDateString(), $coupon->ends_at->toDateString());

        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r['customFields'][0]['key'] === 'cupon_bienvenida_codigo' && $r['customFields'][0]['field_value'] === $coupon->code);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/contacts/c1/tags') && $r['tags'] === ['hh_cupon_bienvenida']);
    }

    public function test_bienvenida_cliente_del_sistema_no_recibe_cupon(): void
    {
        Http::fake();
        Customer::create(['name' => 'Cliente Prueba', 'phone_e164' => '+56911112222', 'document_type' => 'rut', 'rut' => '33333333-3', 'nationality' => 'Chilena']);

        $this->pedir()->assertOk()->assertJsonPath('result', 'cliente_existente');

        $this->assertSame(0, Coupon::where('origin', 'bienvenida')->count());
        Http::assertNothingSent();
    }

    public function test_bienvenida_un_solo_cupon_por_telefono(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $this->pedir()->assertJsonPath('result', 'cupon');
        $this->pedir()->assertJsonPath('result', 'ya_recibio');

        $this->assertSame(1, Coupon::where('origin', 'bienvenida')->count());
    }

    public function test_bienvenida_si_ghl_falla_no_queda_cupon_y_se_puede_reintentar(): void
    {
        Http::fake(['*' => Http::response(['error' => 'x'], 500)]);
        $this->pedir()->assertOk()->assertJsonPath('result', 'error');
        $this->assertSame(0, Coupon::where('origin', 'bienvenida')->count());
    }

    public function test_el_calendario_del_dia_muestra_las_proximas_reservas_en_la_tabla_sin_check_in_anticipado(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 10:00'));
        $hoy = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00')]);
        $futura = $this->booking(['starts_at' => Carbon::parse('2026-11-09 18:00')]);
        foreach ([$hoy, $futura] as $b) {
            $b->update(['booking_status' => 'CONFIRMADA']);
        }

        $page = $this->get(route('calendar.index', ['view' => 'day', 'date' => '2026-11-02']))->assertOk();

        $page->assertSee('data-filter="proximas"', false)->assertSee('data-future="1"', false);
        $html = $page->getContent();
        $this->assertStringContainsString(route('bookings.checkin.show', $hoy->code), $html);
        $this->assertStringNotContainsString(route('bookings.checkin.show', $futura->code), $html);
        $this->assertSame(1, substr_count($html, '<tr data-href="'.route('reservations.show', $hoy->code).'"'));
    }

    private function atencionSchema(): void
    {
        if (! Schema::hasTable('attention_requests')) {
            (require database_path('migrations/2026_11_05_130000_create_attention_requests_table.php'))->up();
        }
        config(['services.ghl.inbound_secret' => 'token-ghl']);
    }

    public function test_atencion_requiere_token(): void
    {
        $this->atencionSchema();
        $this->postJson(route('webhooks.ghl.attention'), ['phone' => '+56911112222'])->assertStatus(401);
        $this->assertSame(0, AttentionRequest::count());
    }

    public function test_atencion_avisa_una_vez_y_queda_hasta_marcarla_atendida(): void
    {
        $this->atencionSchema();
        $url = route('webhooks.ghl.attention', ['token' => 'token-ghl']);

        $this->postJson($url, ['phone' => '+56 9 1111 2222', 'full_name' => 'Ana', 'motivo' => 'Reclamo'])->assertOk()->assertJsonPath('result', 'avisado');
        $this->postJson($url, ['phone' => '911112222', 'motivo' => 'Reclamo por cobro'])->assertOk();
        $this->assertSame(1, AttentionRequest::count());

        $list = $this->getJson(route('attention.pending'))->assertOk()->assertJsonCount(1);
        $list->assertJsonPath('0.name', 'Ana')->assertJsonPath('0.reason', 'Reclamo por cobro')->assertJsonPath('0.whatsapp', 'https://web.whatsapp.com/send?phone=56911112222');

        $this->postJson($list->json('0.attend_url'))->assertOk();
        $this->getJson(route('attention.pending'))->assertJsonCount(0);

        // Si vuelve a pedir atención después, es un aviso nuevo.
        $this->postJson($url, ['phone' => '+56911112222'])->assertOk();
        $this->assertSame(2, AttentionRequest::count());
    }

    public function test_catalogo_whatsapp_pide_informacion_sin_datos_de_reserva(): void
    {
        $url = urldecode(CatalogController::whatsappUrl());

        $this->assertStringContainsString('Quiero más información', $url);
        $this->assertStringNotContainsString('Hora de llegada', $url);
        $this->assertStringNotContainsString('Motel', $url);
    }

    public function test_el_ultimo_paso_ofrece_transferencia_aunque_haya_pago_en_linea(): void
    {
        config(['services.hh_payment.bank_titular' => 'HH Prueba', 'services.hh_payment.bank_account_number' => '123456']);
        $this->mock(MercadoPagoClient::class, fn ($mock) => $mock->shouldReceive('enabled')->andReturnTrue());
        $booking = $this->booking(['starts_at' => Carbon::now()->addDay()->startOfWeek()->addWeek()->setTime(12, 0)]);
        $booking->update(['booking_status' => 'PENDIENTE_PAGO', 'expires_at' => now()->addMinutes(20)]);

        $this->get(route('catalog.booked', $booking->pass_token))->assertOk()
            ->assertSee('Prefiero pagar por transferencia')->assertSee('HH Prueba')->assertSee('123456');
    }

    public function test_admin_corrects_a_closed_sale_only_when_paid_equals_sold(): void
    {
        foreach (['2026_09_22_020000_add_blacklist_to_customers_and_segment_rules.php', '2026_09_22_030000_add_window_and_stars_to_customer_segment_rules.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $debito = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $efectivo = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo']);
        $students = Coupon::create(['code' => 'ESTUDIANTES +18', 'internal_name' => 'Estudiantes +18', 'is_active' => true, 'discount_type' => 'fixed', 'discount_value' => 5000]);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $card = Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $debito->id, 'amount' => 20000, 'status' => 'aprobado', 'voucher_number' => '33']);
        $url = route('bookings.sale_correction', $booking->code);
        $fix = ['price_final' => 15000, 'coupon_id' => $students->id, 'payments' => [$card->id => 15000], 'reason' => 'Descuento estudiante dado en recepción'];

        // Abierta: no se corrige.
        $this->post($url, $fix)->assertSessionHasErrors('price_final');
        $booking->update(['booking_status' => 'FINALIZADA', 'payment_status' => 'PAGADA', 'checked_in_at' => $booking->starts_at, 'checked_out_at' => $booking->ends_at]);

        // Recepción no tiene el botón.
        $admin = auth()->user();
        $this->actingAs(User::factory()->create(['role' => 'recepcion']))->post($url, $fix)->assertForbidden();
        $this->actingAs($admin);

        // Si lo pagado no calza con lo vendido, no guarda nada.
        $this->post($url, ['payments' => [$card->id => 16000]] + $fix)->assertSessionHasErrors('payments');
        $this->assertSame(20000, (int) $booking->fresh()->price_final);
        $this->assertSame(20000, (int) $card->fresh()->amount);

        // Calza: precio real, cupón, pago corregido y registro con motivo.
        $this->post($url, $fix)->assertRedirect(route('reservations.show', $booking->code));
        $booking->refresh();
        $this->assertSame([15000, 5000, 'ESTUDIANTES +18'], [(int) $booking->price_final, (int) $booking->discount_amount, $booking->coupon_code_snapshot]);
        $this->assertSame(15000, (int) $card->fresh()->amount);
        $this->assertSame(0, $booking->balanceDue());
        $this->assertSame(1, CouponRedemption::where('booking_id', $booking->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'reserva.corregir_venta')->count());

        $this->get(route('reservations.show', $booking->code))->assertOk()->assertSee('Corregir venta cerrada');

        // El efectivo no se toca aquí.
        $cash = Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $efectivo->id, 'amount' => 1000, 'status' => 'aprobado']);
        $this->post($url, ['price_final' => 15000, 'payments' => [$cash->id => 0], 'reason' => 'prueba efectivo'])->assertSessionHasErrors('payments');
        $this->assertSame(1000, (int) $cash->fresh()->amount);
    }

    public function test_admin_can_leave_a_balance_when_less_was_charged(): void
    {
        $debito = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $booking->update(['price_original' => 27000, 'price_final' => 27000, 'booking_status' => 'CHECK_IN', 'payment_status' => 'PAGADA', 'checked_in_at' => $booking->starts_at]);
        $card = Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $debito->id, 'amount' => 27000, 'status' => 'aprobado', 'voucher_number' => '124']);
        $url = route('bookings.sale_correction', $booking->code);
        $fix = ['price_final' => 27000, 'payments' => [$card->id => 20000], 'reason' => 'Se marcó 20.000 en la máquina'];

        // Sin marcar, no guarda y explica cómo dejar el saldo.
        $this->post($url, $fix)->assertSessionHasErrors('payments');
        $this->assertSame(27000, (int) $card->fresh()->amount);

        // Un sobrepago nunca se guarda, aunque se marque.
        $this->post($url, ['payments' => [$card->id => 30000], 'leave_balance' => 1] + $fix)->assertSessionHasErrors('payments');

        $this->post($url, $fix + ['leave_balance' => 1])->assertRedirect(route('reservations.show', $booking->code))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'saldo de $7.000'));
        $booking->refresh();
        $this->assertSame(20000, (int) $card->fresh()->amount);
        $this->assertSame(7000, $booking->balanceDue());
        $this->assertStringContainsString('saldo pendiente de $7.000', $booking->notes);
        $this->assertSame(7000, AuditLog::where('action', 'reserva.corregir_venta')->first()->new_value['saldo_pendiente'] ?? null);
    }

    public function test_occupied_card_opens_the_booking_and_shows_pending_balance(): void
    {
        $debito = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito']);
        $booking = $this->booking(['starts_at' => Carbon::parse('2026-10-05 12:00')]);
        $this->travelTo(Carbon::parse('2026-10-05 12:30'));
        $booking->update(['booking_status' => 'CHECK_IN', 'checked_in_at' => $booking->starts_at]);
        Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $debito->id, 'amount' => (int) $booking->price_final - 7000, 'status' => 'aprobado']);

        foreach (['2026_09_15_231000_create_room_inspections_table.php', '2026_09_15_234000_add_round_details_to_room_inspections.php', '2026_12_10_170000_add_resolution_to_room_inspections.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $html = view('rooms._card', ['entry' => ['room' => $this->room->fresh(), 'status' => [
            'occupancy' => 'ocupada', 'current_booking' => $booking->fresh(), 'next_booking' => null, 'eta_minutes' => 30, 'upcoming_count' => 0,
        ]]])->render();
        $this->assertStringContainsString('data-href="'.route('reservations.show', $booking->code).'"', $html);
        $this->assertStringContainsString('Saldo pendiente $7.000', $html);
        $this->assertStringContainsString('card-expand', $html);
    }

        public function test_a_partial_refund_from_the_machine_counts_only_what_stayed_charged(): void
    {
        config(['services.mercadopago.access_token' => 'tok']);
        $this->travelTo(Carbon::parse('2026-11-03 20:00'));
        Http::fake(['api.mercadopago.com/v1/payments/search*' => Http::response(['paging' => ['total' => 1], 'results' => [
            ['id' => 7, 'status' => 'approved', 'transaction_amount' => 50300, 'transaction_amount_refunded' => 8800, 'date_approved' => '2026-11-03T18:11:00-03:00',
                'payment_type_id' => 'debit_card', 'point_of_interaction' => ['type' => 'POINT'], 'fee_details' => [['amount' => 951]],
                'transaction_details' => ['net_received_amount' => 49349]],
        ]])]);

        $data = $this->get(route('admin.mercadopago.index', ['mes' => '2026-11']))->assertOk()->assertSee('devuelto $8.800 de $50.300')->viewData('data');
        $row = $data['rows']->first();
        $this->assertSame([41500, 8800, 40549], [$row['amount'], $row['refunded'], $row['net']]);
        $this->assertSame([41500, 41500], [$data['totals']['gross'], $data['totals']['point']]);
    }

    public function test_past_paid_sales_are_sent_to_meta_once_with_their_real_time(): void
    {
        config(['services.meta.pixel_id' => '123', 'services.meta.capi_token' => 'token-prueba']);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 2])]);
        $this->travelTo(Carbon::parse('2026-10-15 12:00'));
        $phone = $this->booking(['starts_at' => Carbon::parse('2026-11-02 12:00'), 'origin' => 'catalogo']);
        $noContact = Customer::create(['name' => 'Sin Datos', 'phone_e164' => null, 'document_type' => 'rut', 'rut' => '22222222-2']);
        $none = $this->booking(['starts_at' => Carbon::parse('2026-11-09 12:00'), 'customer' => $noContact]);
        $old = $this->booking(['starts_at' => Carbon::parse('2026-10-19 12:00')]);
        Booking::whereKey([$phone->id, $none->id, $old->id])->update(['payment_status' => 'PAGADA', 'booking_status' => 'FINALIZADA', 'meta_purchase_sent_at' => null]);
        $this->travelTo(Carbon::parse('2026-11-20 12:00'));

        $result = app(MetaConversions::class)->sendPastPurchases(Carbon::parse('2026-11-01'));

        $this->assertSame(['sent' => 1, 'skipped' => 1, 'error' => null], $result);
        Http::assertSent(function ($r) use ($phone) {
            $event = $r['data'][0] ?? [];

            return count($r['data']) === 1 && $event['event_id'] === 'purchase-'.$phone->code
                && $event['event_time'] === Carbon::parse('2026-11-02 12:00')->timestamp
                && $event['action_source'] === 'physical_store';
        });
        $this->assertNotNull($phone->fresh()->meta_purchase_sent_at);
        $this->assertNull($old->fresh()->meta_purchase_sent_at, 'Antes del 1-nov no se envía.');

        // Una segunda vez no repite nada.
        $this->assertSame(['sent' => 0, 'skipped' => 1, 'error' => null], app(MetaConversions::class)->sendPastPurchases(Carbon::parse('2026-11-01')));
    }

    private function plusRoom(int $price = 30000): Room
    {
        $cat = RoomCategory::create(['name' => 'PLUS', 'base_capacity' => 2, 'is_active' => true]);
        RateRule::first()->prices()->create(['room_category_id' => $cat->id, 'duration_minutes' => 60, 'price' => $price]);

        return Room::create(['name' => 'PLUS 102', 'room_category_id' => $cat->id, 'operational_status' => 'activa']);
    }

    public function test_room_change_with_difference_keeps_the_contracted_price_and_charges_the_difference_separately(): void
    {
        $b = $this->reserve();
        $target = $this->plusRoom(30000);

        $this->get('/reservas/'.$b->code.'/cambiar-pieza')->assertOk()->assertSee('PLUS 102')->assertSee('diferencia sugerida $10.000');

        $this->post('/reservas/'.$b->code.'/cambiar-pieza', ['room_id' => $target->id, 'reason' => 'Pidió una pieza más grande'])
            ->assertRedirect(route('payments.create', $b->code))->assertSessionHasNoErrors();

        $b->refresh();
        $this->assertSame($target->id, $b->room_id);
        $this->assertSame(20000, (int) $b->price_final);                 // lo contratado no se recalcula
        $addon = $b->addons()->firstOrFail();
        $this->assertSame(10000, (int) $addon->amount);                   // la diferencia es un cobro propio
        $this->assertStringContainsString('Diferencia por cambio de pieza', $addon->description);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reserva.cambiar_pieza']);
    }

    public function test_room_change_difference_can_only_be_edited_by_an_administrator(): void
    {
        $b = $this->reserve();
        $target = $this->plusRoom(30000);
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));

        // Recepción manda un monto distinto: se ignora y vale la diferencia calculada.
        $this->post('/reservas/'.$b->code.'/cambiar-pieza', ['room_id' => $target->id, 'amount' => 1, 'reason' => 'Cambio pedido por el cliente'])->assertSessionHasNoErrors();
        $this->assertSame(10000, (int) $b->addons()->firstOrFail()->amount);

        // Un administrador sí puede fijarla.
        $b2 = $this->reserve('15:00');
        $this->actingAs(User::factory()->create(['role' => 'administrador']))
            ->post('/reservas/'.$b2->code.'/cambiar-pieza', ['room_id' => $target->id, 'amount' => 7000, 'reason' => 'Descuento acordado'])->assertSessionHasNoErrors();
        $this->assertSame(7000, (int) $b2->addons()->firstOrFail()->amount);
    }

    public function test_room_change_requires_a_reason_and_rejects_closed_or_busy_destinations(): void
    {
        $b = $this->reserve();
        $target = $this->plusRoom(30000);

        $this->post('/reservas/'.$b->code.'/cambiar-pieza', ['room_id' => $target->id])->assertSessionHasErrors('reason');
        $this->assertSame(Room::first()->id, $b->fresh()->room_id);

        // Destino ocupado en ese horario.
        $this->reserve('12:00', ['room' => $target]);
        $this->post('/reservas/'.$b->code.'/cambiar-pieza', ['room_id' => $target->id, 'reason' => 'Prueba de ocupada'])->assertSessionHasErrors('room_id');
        $this->assertSame(Room::first()->id, $b->fresh()->room_id);

        // Reserva ya finalizada: no se mueve.
        $free = Room::create(['name' => 'PLUS 103', 'room_category_id' => $target->room_category_id, 'operational_status' => 'activa']);
        $b->update(['booking_status' => 'FINALIZADA']);
        $this->post('/reservas/'.$b->code.'/cambiar-pieza', ['room_id' => $free->id, 'reason' => 'Ya cerrada'])->assertSessionHasErrors('room_id');
        $this->assertSame(Room::first()->id, $b->fresh()->room_id);
    }

    public function test_board_flags_paid_bookings_nobody_checked_in_an_hour_after_arrival(): void
    {
        $b = $this->reserve('12:00');
        $b->update(['booking_status' => 'CONFIRMADA', 'payment_status' => 'PAGADA']);
        $flagged = function (): array {
            $method = new \ReflectionMethod(RoomBoardController::class, 'paidNoCheckin');

            return $method->invoke(app(RoomBoardController::class))->pluck('code')->all();
        };

        // Todavía no pasa una hora de la llegada: sin alerta.
        $this->travelTo(Carbon::parse('2026-10-05 12:30'));
        $this->assertSame([], $flagged());

        // Pasada la hora: aparece con su reserva.
        $this->travelTo(Carbon::parse('2026-10-05 13:15'));
        $this->assertSame([$b->code], $flagged());

        // Pasadas 24 horas ya es historia, no alerta del tablero.
        $this->travelTo(Carbon::parse('2026-10-06 13:15'));
        $this->assertSame([], $flagged());

        // Con check-in hecho, la alerta se va.
        $this->travelTo(Carbon::parse('2026-10-05 13:15'));
        $b->update(['checked_in_at' => Carbon::parse('2026-10-05 12:10'), 'booking_status' => 'CHECK_IN']);
        $this->assertSame([], $flagged());

        // Una reserva sin pagar no entra en esta alerta (tiene la suya).
        $b->update(['checked_in_at' => null, 'booking_status' => 'CONFIRMADA', 'payment_status' => 'NO_PAGADA']);
        $this->assertSame([], $flagged());
    }

    public function test_creating_a_second_booking_for_the_same_client_and_room_asks_for_confirmation(): void
    {
        $data = [
            'room_id' => $this->room->id, 'date' => '2026-10-05', 'time_hour' => 12, 'time_minute' => 0,
            'duration_minutes' => 60, 'guests_count' => 1, 'customer_first_name' => 'Cliente', 'customer_last_name' => 'Repetido',
            'document_type' => 'rut', 'document_number' => '11.111.111-1', 'nationality' => 'Chilena', 'customer_phone' => '+56911111111',
        ];
        $this->post('/reservar', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());

        // Misma persona, misma pieza, 3 horas después: avisa y no crea nada.
        $again = ['time_hour' => 15] + $data;
        $this->post('/reservar', $again)->assertSessionHasErrors('duplicate_ok')->assertSessionHas('reserva_duplicada');
        $this->assertSame(1, Booking::count());

        // Si confirma que es otra estadía, se crea.
        $this->post('/reservar', ['duplicate_ok' => 1] + $again)->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::count());

        // Otro cliente en esa misma pieza y hora no dispara el aviso (ese caso es de disponibilidad).
        $other = ['customer_phone' => '+56922222222', 'document_number' => '22.222.222-2', 'time_hour' => 18] + $data;
        $this->post('/reservar', $other)->assertSessionDoesntHaveErrors('duplicate_ok');
    }

    public function test_an_administrator_can_set_the_real_date_of_a_payment_when_registering_it(): void
    {
        $booking = $this->booking();
        $this->travelTo(Carbon::parse('2026-10-06 10:00'));

        $this->get('/reservas/'.$booking->code.'/pago')->assertOk()->assertSee('¿Cuándo se cobró de verdad?');
        $this->post('/reservas/'.$booking->code.'/pago', $this->paymentData(5000) + ['paid_at' => '2026-10-05T12:20'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $payment = $booking->payments()->firstOrFail();
        $this->assertSame('2026-10-05 12:20', $payment->created_at->timezone('America/Santiago')->format('Y-m-d H:i'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'pago.fecha', 'entity_id' => $payment->id]);

        // Una fecha futura no vale y no guarda nada.
        $this->post('/reservas/'.$booking->code.'/pago', $this->paymentData(1000) + ['paid_at' => '2026-10-07T12:20'])
            ->assertSessionHasErrors('paid_at');
        $this->assertSame(1, $booking->payments()->count());

        // Sin fecha, el cobro es de ahora.
        $this->post('/reservas/'.$booking->code.'/pago', $this->paymentData(1000))->assertSessionHasNoErrors();
        $this->assertSame('2026-10-06', $booking->payments()->latest('id')->first()->created_at->timezone('America/Santiago')->format('Y-m-d'));
    }

    public function test_reception_cannot_back_date_a_payment(): void
    {
        $booking = $this->booking();
        $this->travelTo(Carbon::parse('2026-10-06 10:00'));
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));

        $this->get('/reservas/'.$booking->code.'/pago')->assertOk()->assertDontSee('¿Cuándo se cobró de verdad?');
        $this->post('/reservas/'.$booking->code.'/pago', $this->paymentData(5000) + ['paid_at' => '2026-10-05T12:20'])->assertSessionHasNoErrors();
        $this->assertSame('2026-10-06', $booking->payments()->firstOrFail()->created_at->timezone('America/Santiago')->format('Y-m-d'));
    }
}
