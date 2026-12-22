<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CounterSale;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Models\User;
use App\Services\Payments\MachineVoucher;
use App\Services\Payments\MercadoPagoHistory;
use App\Services\Payments\VoucherNumber;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * El correlativo del voucher lo pone el sistema leyendo la máquina: recepción
 * cobra, registra el pago sin número y el aviso le dice qué escribir en el
 * papel. Si no se puede saber cuál es, el cobro se guarda igual.
 */
class MachineVoucherTest extends TestCase
{
    private Booking $booking;

    private PaymentMethod $debito;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->travelTo(Carbon::parse('2026-11-21 18:00', 'UTC'));
        Cache::flush();
        CounterSale::forgetTableCheck();
        config(['services.mercadopago.access_token' => 'TEST-token']);
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_08_18_120001_add_role_to_users_table.php',
            '2026_08_18_120002_create_room_categories_table.php',
            '2026_08_18_120003_create_rooms_table.php',
            '2026_08_18_120004_create_rate_rules_table.php',
            '2026_08_18_120008_create_coupons_table.php',
            '2026_08_18_120010_create_customers_table.php',
            '2026_09_11_090000_add_identity_fields_to_customers_table.php',
            '2026_11_01_020000_make_customer_phone_optional.php',
            '2026_08_18_120011_create_bookings_table.php',
            '2026_10_26_030000_add_origin_to_bookings_table.php',
            '2026_10_26_200000_add_short_stay_to_bookings_table.php',
            '2026_08_18_120013_create_booking_guests_table.php',
            '2026_09_28_120000_add_pass_token_to_bookings_table.php',
            '2026_08_18_120014_create_booking_addons_table.php',
            '2026_11_10_150000_add_stock_deducted_at_to_booking_addons.php',
            '2026_08_18_120015_create_payment_methods_table.php',
            '2026_08_18_120016_create_payments_table.php',
            '2026_12_10_150000_create_store_credits.php',
            '2026_08_18_120018_create_audit_logs_table.php',
            '2026_08_19_090001_create_products_table.php',
            '2026_08_19_090002_add_product_id_to_booking_addons_table.php',
            '2026_08_19_090003_add_consumption_offered_to_bookings_table.php',
            '2026_08_19_180001_add_checkin_checkout_to_bookings_table.php',
            '2026_11_03_100000_add_room_closing_log_and_booked_ends.php',
            '2026_08_26_120001_add_aseo_override_to_rooms_table.php',
            '2026_08_26_140001_add_aseo_started_to_rooms_table.php',
            '2026_09_15_233000_add_voucher_receipt_to_payments.php',
            '2026_09_29_100000_add_request_token_to_payments.php',
            '2026_11_11_170000_add_checkout_regularized_to_bookings.php',
            '2026_11_30_120000_create_counter_sales_tables.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('review_requested_at')->nullable();
        });

        $this->actingAs(User::factory()->create(['role' => 'administrador']));

        $category = RoomCategory::create(['name' => 'PLUS', 'display_order' => 1]);
        $room = Room::create(['room_category_id' => $category->id, 'name' => 'PLUS 307', 'operational_status' => 'activa']);
        $customer = Customer::create(['name' => 'Cliente Prueba', 'phone_e164' => '+56911111111']);
        $this->debito = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito', 'is_active' => true]);
        $this->booking = Booking::create([
            'code' => 'HH-TEST-0001',
            'pass_token' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'room_id' => $room->id,
            'starts_at' => now(),
            'ends_at' => now()->addHours(3),
            'duration_minutes' => 180,
            'guests_count' => 2,
            'booking_status' => 'CHECK_IN',
            'payment_status' => 'NO_PAGADA',
            'price_original' => 40000,
            'price_final' => 40000,
            'checked_in_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        // La prueba siguiente puede no crear la tabla de ventas sueltas.
        CounterSale::forgetTableCheck();
        parent::tearDown();
    }

    /** Cobro de la máquina hecho hace $minutes minutos. */
    private function charge(int $id, int $amount, int $minutes = 2): array
    {
        return [
            'id' => $id, 'status' => 'approved', 'date_approved' => now()->subMinutes($minutes)->toIso8601String(),
            'transaction_amount' => $amount, 'payment_type_id' => 'debit_card',
            'point_of_interaction' => ['type' => 'POINT'], 'external_reference' => 'Venta presencial',
        ];
    }

    private function machine(array ...$charges): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response(['results' => $charges])]);
    }

    private function pay(int $amount, array $extra = []): TestResponse
    {
        return $this->post("/reservas/{$this->booking->code}/pago", [
            'payment_method_id' => $this->debito->id,
            'amount' => $amount,
            'request_token' => (string) Str::uuid(),
            ...$extra,
        ])->assertSessionHasNoErrors();
    }

    private function vouchers(): array
    {
        return Payment::orderBy('id')->pluck('voucher_number')->all();
    }

    public function test_the_correlative_of_the_machine_is_assigned_and_shown(): void
    {
        // Dos cobros anteriores del mes: el de este pago es el tercero.
        $this->machine($this->charge(1, 15000, 300), $this->charge(2, 22000, 200), $this->charge(3, 40000));

        $this->pay(40000);

        $this->assertSame(['3'], $this->vouchers());
        $this->assertTrue(session('voucher_aviso')['ok']);
        $this->assertStringContainsString('Escribe V03 en el voucher de $40.000', session('voucher_aviso')['text']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pago.voucher_automatico']);
    }

    public function test_one_charge_registered_in_two_parts_gets_the_same_number(): void
    {
        $this->machine($this->charge(1, 40000));

        $this->pay(32000);
        $this->assertSame([null], $this->vouchers());
        $this->assertFalse(session('voucher_aviso')['ok']);

        $this->pay(8000);

        $this->assertSame(['1', '1'], $this->vouchers());
        $this->assertTrue(session('voucher_aviso')['ok']);
    }

    public function test_with_two_equal_charges_it_does_not_guess(): void
    {
        $this->machine($this->charge(1, 40000, 9), $this->charge(2, 40000, 3));

        $this->pay(40000);

        $this->assertSame([null], $this->vouchers());
        $this->assertStringContainsString('V01', session('voucher_aviso')['text']);
        $this->assertStringContainsString(' o V02', session('voucher_aviso')['text']);
    }

    public function test_the_payment_is_saved_when_the_amount_is_not_on_the_machine(): void
    {
        $this->machine($this->charge(1, 39990));

        $this->pay(40000);

        $this->assertSame([null], $this->vouchers());
        $this->assertStringContainsString('SIN voucher', session('voucher_aviso')['text']);
    }

    public function test_the_payment_is_saved_when_mercado_pago_does_not_answer(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response([], 500)]);

        $this->pay(40000);

        $this->assertSame([null], $this->vouchers());
        $this->assertStringContainsString('SIN voucher', session('voucher_aviso')['text']);
    }

    public function test_a_voucher_typed_with_a_v_is_stored_as_a_number_and_counts_as_registered(): void
    {
        $this->machine($this->charge(1, 40000));

        $this->pay(40000, ['voucher_number' => 'v 01']);

        $this->assertSame(['01'], $this->vouchers());
        $this->assertSame([33, 33, 33, null], array_map(VoucherNumber::number(...), ['33', 'v33', 'N° 33', '192042271265-x']));
    }

    public function test_without_mercado_pago_the_voucher_is_still_required(): void
    {
        config(['services.mercadopago.access_token' => null]);

        $this->post("/reservas/{$this->booking->code}/pago", [
            'payment_method_id' => $this->debito->id, 'amount' => 40000, 'request_token' => (string) Str::uuid(),
        ])->assertSessionHasErrors('voucher_number');

        $this->assertSame([], $this->vouchers());
    }

    public function test_the_form_leaves_the_voucher_empty_and_no_notice_is_shown_on_screen(): void
    {
        $this->withSession(['voucher_aviso' => ['ok' => true, 'text' => 'Escribe V36 en el voucher de $40.000 (cobrado a las 17:46).']])
            ->get("/reservas/{$this->booking->code}/pago")
            ->assertOk()->assertDontSee('Escribe V36 en el voucher')->assertSee('se completa solo');
    }

    public function test_a_second_counter_sale_is_matched_with_its_own_charge(): void
    {
        $this->machine($this->charge(1, 3000, 60), $this->charge(2, 4490));
        $this->counterSale(3000, '1', 60);
        $sale = $this->counterSale(4490, null, 2);

        $notice = app(MachineVoucher::class)->forCounterSale($sale->load('paymentMethod'), null);

        $this->assertTrue($notice['ok'], $notice['text']);
        $this->assertSame('2', $sale->fresh()->voucher_number);
        $rows = app(MercadoPagoHistory::class)->machineCharges(now()->subDay(), now());
        $this->assertSame([true, true], $rows->pluck('in_system')->all());
        $this->assertEqualsCanonicalizing([['vs1'], ['vs2']], $rows->pluck('payment_ids')->all());
    }

    private function counterSale(int $amount, ?string $voucher, int $minutes): CounterSale
    {
        return CounterSale::create([
            'request_token' => (string) Str::uuid(), 'status' => CounterSale::VIGENTE,
            'total' => $amount, 'amount' => $amount, 'payment_method_id' => $this->debito->id,
            'voucher_number' => $voucher, 'paid_at' => now()->subMinutes($minutes),
        ]);
    }
}
