<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\MachineChargeRelease;
use App\Models\OperationalSetting;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Models\ShiftHandover;
use App\Models\User;
use App\Services\Payments\MachineChargeGuard;
use App\Support\AccessSections;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Un cobro de la máquina que nadie anota bloquea a recepción pasado el margen,
 * y al entregar el turno lo que no cuadra (productos, efectivo, máquina) hay
 * que arreglarlo o explicarlo para poder cerrar.
 */
class ShiftCloseChecksTest extends TestCase
{
    private User $host;

    private Product $beer;

    private Booking $booking;

    private PaymentMethod $debito;

    private PaymentMethod $efectivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->travelTo(Carbon::parse('2026-12-10 21:00', 'UTC'));
        Cache::flush();
        AccessSections::forget();
        MachineChargeGuard::forgetSchema();
        config(['services.mercadopago.access_token' => 'TEST-token']);
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_08_18_120001_add_role_to_users_table.php',
            '2026_10_23_210000_allow_soporte_role_on_users.php',
            '2026_10_27_120000_add_ai_access_to_users_table.php',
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
            '2026_08_18_120017_create_refunds_table.php',
            '2026_08_18_120018_create_audit_logs_table.php',
            '2026_08_19_090001_create_products_table.php',
            '2026_08_19_150001_add_inventory_to_products_table.php',
            '2026_08_19_090002_add_product_id_to_booking_addons_table.php',
            '2026_08_19_090003_add_consumption_offered_to_bookings_table.php',
            '2026_08_19_180001_add_checkin_checkout_to_bookings_table.php',
            '2026_11_03_100000_add_room_closing_log_and_booked_ends.php',
            '2026_08_26_120001_add_aseo_override_to_rooms_table.php',
            '2026_08_26_140001_add_aseo_started_to_rooms_table.php',
            '2026_09_15_233000_add_voucher_receipt_to_payments.php',
            '2026_09_29_100000_add_request_token_to_payments.php',
            '2026_11_11_170000_add_checkout_regularized_to_bookings.php',
            '2026_09_11_100000_create_cash_movements_table.php',
            '2026_09_16_010000_create_staff_and_shifts_tables.php',
            '2026_09_16_020000_add_legal_hours_to_staff.php',
            '2026_09_22_010022_add_pin_to_staff_table.php',
            '2026_09_22_010843_add_last_qr_scan_to_staff_table.php',
            '2026_09_22_012410_create_staff_shift_logs_table.php',
            '2026_09_25_231158_add_user_id_to_staff_shift_logs_table.php',
            '2026_10_23_200000_create_access_permissions_table.php',
            '2026_10_29_120000_create_shift_handovers_tables.php',
            '2026_09_16_040100_create_operational_settings_table.php',
            '2026_11_16_150000_create_login_events_table.php',
            '2026_12_10_100000_add_machine_block_and_shift_close_checks.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('review_requested_at')->nullable();
        });
        // Lo cobrado antes de activar el bloqueo no cuenta: aquí se activó hace 3 horas.
        OperationalSetting::current()->update(['machine_block_since' => now()->subHours(3)]);

        $this->host = User::factory()->create(['role' => 'recepcion', 'password' => bcrypt('secreto123')]);
        $this->beer = Product::create(['name' => 'Cerveza', 'category' => 'bebida', 'price' => 3000, 'track_inventory' => true, 'stock' => 10, 'low_stock_threshold' => 2, 'display_order' => 1, 'is_active' => true]);
        $this->debito = PaymentMethod::create(['code' => 'debito', 'name' => 'Débito', 'is_active' => true]);
        $this->efectivo = PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo', 'is_active' => true]);

        $room = Room::create(['room_category_id' => RoomCategory::create(['name' => 'PLUS', 'display_order' => 1])->id, 'name' => 'PLUS 307', 'operational_status' => 'activa']);
        $this->booking = Booking::create([
            'code' => 'HH-TEST-0001', 'pass_token' => (string) Str::uuid(),
            'customer_id' => Customer::create(['name' => 'Cliente Prueba', 'phone_e164' => '+56911111111'])->id,
            'room_id' => $room->id, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(2), 'duration_minutes' => 180,
            'guests_count' => 2, 'booking_status' => 'CHECK_IN', 'payment_status' => 'NO_PAGADA',
            'price_original' => 40000, 'price_final' => 40000, 'checked_in_at' => now()->subHour(),
        ]);
        // Una sola respuesta falsa que lee los cobros del momento (un segundo fake no reemplaza al primero).
        Http::fake(['api.mercadopago.com/*' => fn () => Http::response(['results' => $this->charges])]);
    }

    protected function tearDown(): void
    {
        AccessSections::forget();
        MachineChargeGuard::forgetSchema();
        parent::tearDown();
    }

    private function charge(int $id, int $amount, int $minutesAgo): array
    {
        return [
            'id' => $id, 'status' => 'approved', 'date_approved' => now()->subMinutes($minutesAgo)->toIso8601String(),
            'transaction_amount' => $amount, 'payment_type_id' => 'debit_card',
            'point_of_interaction' => ['type' => 'POINT'], 'external_reference' => 'Venta presencial',
        ];
    }

    /** @var array<int, array> lo que tiene la máquina ahora */
    private array $charges = [];

    private function machine(array ...$charges): void
    {
        Cache::flush();
        $this->charges = $charges;
    }

    private function loginAndReceive(int $cash = 50000): void
    {
        $this->post('/login', ['email' => $this->host->email, 'password' => 'secreto123']);
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10], 'cash' => $cash])->assertSessionHasNoErrors();
    }

    /** El check-in es una de las pantallas que se bloquean. */
    private function checkin(): string
    {
        return '/reservas/'.$this->booking->code.'/checkin';
    }

    /** Sin bloqueo, el check-in de una estadía ya ingresada responde (lo que sea) pero no manda a los cobros. */
    private function free(): int
    {
        $status = $this->get($this->checkin())->getStatusCode();
        $this->assertNotSame(route('machine.pending'), $this->get($this->checkin())->headers->get('Location'));

        return $status;
    }

    private function pay(PaymentMethod $method, int $amount, ?string $voucher = null): void
    {
        Payment::create(['booking_id' => $this->booking->id, 'payment_method_id' => $method->id, 'amount' => $amount,
            'status' => 'aprobado', 'voucher_number' => $voucher, 'external_id' => 'TEST-'.Str::random(6)]);
    }

    public function test_an_unregistered_charge_blocks_reception_after_the_margin(): void
    {
        $this->loginAndReceive();

        // Recién cobrado: solo aviso.
        $this->machine($this->charge(1, 23750, 4));
        $this->get($this->checkin())->assertStatus($this->free());
        $this->get('/caja')->assertOk()->assertSee('todavía no está anotado');

        // Pasado el margen de 10 minutos: no se puede reservar.
        $this->machine($this->charge(1, 23750, 15));
        $this->get($this->checkin())->assertRedirect(route('machine.pending'));
        $this->get('/cobros-maquina')->assertOk()->assertSee('$23.750')->assertSee('PLUS 307')->assertDontSee('Liberar sin registrar');

        // Anotado en su reserva con el voucher: se libera al tiro.
        $this->pay($this->debito, 23750, '1');
        $this->get($this->checkin())->assertStatus($this->free());
    }

    public function test_charges_from_before_the_activation_do_not_block(): void
    {
        $this->loginAndReceive();
        $this->machine($this->charge(1, 45740, 60 * 5));

        $this->get($this->checkin())->assertStatus($this->free());
    }

    public function test_an_admin_can_release_a_charge_with_a_reason(): void
    {
        $this->loginAndReceive();
        $this->machine($this->charge(7, 4000, 30));
        $this->get($this->checkin())->assertRedirect(route('machine.pending'));

        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->post(route('machine.release', '7'), ['reason' => 'Prueba de la máquina, se devolvió'])
            ->assertRedirect(route('machine.pending'));
        $this->assertSame('Prueba de la máquina, se devolvió', MachineChargeRelease::sole()->reason);

        $this->actingAs($this->host)->get($this->checkin())->assertStatus($this->free());
    }

    public function test_the_deposit_on_delivery_is_recorded_once_and_not_asked_again(): void
    {
        $this->loginAndReceive(50000);
        $this->travel(30)->minutes();
        $this->get('/turno/entregar')->assertOk()->assertSee('name="deposit"', false);

        // Si la suma no calza, pide explicación y no anota ningún egreso.
        $this->from('/turno/entregar')->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 10000, 'deposit' => 30000])
            ->assertSessionHasErrors('explain.efectivo');
        $this->assertSame(0, \App\Models\CashMovement::count());

        // Deposita 40.000 y deja 10.000: cuadra sin explicación.
        $this->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 10000, 'deposit' => 40000])
            ->assertRedirect(route('login'));
        $handover = ShiftHandover::where('kind', 'entregar')->sole();
        $this->assertFalse($handover->has_differences);
        $this->assertSame(0, $handover->cashDifference());
        $this->assertSame(40000, $handover->depositedCash());
        $this->assertSame(40000, (int) \App\Models\CashMovement::where('type', 'egreso')->sole()->amount);

        // El siguiente turno parte de lo que quedó: el depósito no se descuenta dos veces.
        $this->travel(1)->hours();
        $this->loginAndReceive(10000);
        $this->assertFalse(ShiftHandover::latest('id')->first()->has_differences);
    }

    public function test_reception_counts_blind_recounts_once_and_the_first_try_is_kept(): void
    {
        $this->loginAndReceive(50000);
        $this->travel(30)->minutes();

        // El aviso dice qué revisar, sin revelar lo que espera el sistema.
        $this->from('/turno/entregar')->post('/turno/entregar', ['counts' => [$this->beer->id => 7], 'cash' => 41000])
            ->assertSessionHasErrors(['explain.productos', 'explain.efectivo']);
        $messages = implode(' ', session('errors')->all());
        $this->assertStringContainsString('Cerveza', $messages);
        $this->assertStringNotContainsString('50.000', $messages);
        $this->assertStringNotContainsString('el sistema tiene', $messages);
        $this->get('/turno/entregar')->assertSee('único recuento');

        // Recuento: sigue sin cuadrar y queda fijo.
        $this->from('/turno/entregar')->post('/turno/entregar', ['counts' => [$this->beer->id => 9], 'cash' => 45000]);
        $this->get('/turno/entregar')->assertSee('quedaron fijas')->assertSee('value="9"', false)->assertSee('value="45000"', false);

        // Ya no puede «acertar» cambiando las cifras: se guardan las del recuento.
        $this->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 50000,
            'explain' => ['productos' => 'Falta una cerveza', 'efectivo' => 'Faltan cinco mil']])->assertRedirect(route('login'));
        $handover = ShiftHandover::where('kind', 'entregar')->sole();
        $this->assertSame(45000, (int) $handover->counted_cash);
        $this->assertSame(9, (int) $handover->items()->sole()->counted_stock);
        $this->assertSame([['nombre' => 'Cerveza', 'primero' => 7, 'final' => 9]], $handover->details['recuento']['productos']);
        $this->assertSame(41000, $handover->details['recuento']['efectivo']['primero']);

        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->get('/caja-turnos')->assertOk()->assertSee('Cambió al recontar')->assertSee('Cerveza 7 → 9');
    }

    public function test_a_correct_recount_saves_and_still_shows_what_changed(): void
    {
        $this->loginAndReceive(50000);
        $this->travel(30)->minutes();
        $this->from('/turno/entregar')->post('/turno/entregar', ['counts' => [$this->beer->id => 7], 'cash' => 50000]);
        $this->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 50000])->assertRedirect(route('login'));

        $handover = ShiftHandover::where('kind', 'entregar')->sole();
        $this->assertFalse($handover->has_differences);
        $this->assertSame(7, $handover->details['recuento']['productos'][0]['primero']);
    }

    public function test_a_postponed_entry_count_is_shown_to_the_administrator(): void
    {
        $this->post('/login', ['email' => $this->host->email, 'password' => 'secreto123']);
        $this->post('/turno/recibir/despues');
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10], 'cash' => 50000])->assertSessionHasNoErrors();
        $this->assertNotNull(ShiftHandover::sole()->details['postergado']);

        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->get('/caja-turnos')->assertOk()->assertSee('Dejó el conteo de entrada para después');
    }

    public function test_the_host_cannot_leave_without_delivering_the_shift(): void
    {
        $this->loginAndReceive();
        $this->post('/logout')->assertRedirect(route('shift.deliver'));
        $this->assertAuthenticatedAs($this->host);
        $this->get('/turno/entregar')->assertDontSee('Salir sin entregar');

        $this->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 50000])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_each_delivery_separates_its_own_shortage_from_the_inherited_one(): void
    {
        // Recibe con una cerveza menos (heredada) y entrega con tres menos: en su turno faltaron dos.
        $this->post('/login', ['email' => $this->host->email, 'password' => 'secreto123']);
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 9], 'cash' => 50000, 'explain' => ['productos' => 'Venía una menos']]);
        $this->travel(30)->minutes();
        $this->post('/turno/entregar', ['counts' => [$this->beer->id => 7], 'cash' => 50000, 'explain' => ['productos' => 'No sé qué pasó']])
            ->assertRedirect(route('login'));

        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->get('/caja-turnos')->assertOk()
            ->assertSee('faltan 2 Cerveza')->assertSee('Ya venía así al recibir: faltan 1 Cerveza');
    }

    public function test_the_shift_cannot_be_delivered_with_machine_differences_unless_explained(): void
    {
        $this->loginAndReceive();
        $this->travel(30)->minutes();
        // Durante el turno: un cobro de la máquina sin anotar y un débito anotado que la máquina no tiene.
        $this->machine($this->charge(1, 23750, 20));
        $this->pay($this->debito, 53800);
        $this->travel(5)->minutes();

        $this->from('/turno/entregar')->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 50000])
            ->assertRedirect('/turno/entregar')->assertSessionHasErrors('explain.maquina');
        $this->assertStringContainsString('$23.750', session('errors')->first('explain.maquina'));
        $this->assertStringContainsString('$53.800', session('errors')->first('explain.maquina'));
        $this->assertAuthenticated();

        $this->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 50000, 'explain' => ['maquina' => 'El de 23.750 era de la 309, lo anota el próximo turno']])
            ->assertRedirect(route('login'));

        $handover = ShiftHandover::where('kind', 'entregar')->sole();
        $this->assertTrue($handover->has_differences);
        $this->assertSame(23750, $handover->details['maquina']['sin_registrar'][0]['monto']);
        $this->assertSame(53800, $handover->details['maquina']['sin_cobro'][0]['monto']);
        $this->assertSame('El de 23.750 era de la 309, lo anota el próximo turno', $handover->details['explicaciones']['maquina']);
    }

    public function test_the_cash_count_must_match_what_was_charged_in_cash(): void
    {
        // Al recibir no hay conteo anterior: lo contado es el punto de partida.
        $this->loginAndReceive(50000);
        $this->travel(10)->minutes();
        $this->pay($this->efectivo, 10000);

        $this->from('/turno/entregar')->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 55000])
            ->assertSessionHasErrors('explain.efectivo');
        // A recepción no se le dice cuánto falta.
        $this->assertStringNotContainsString('5.000', session('errors')->first('explain.efectivo'));

        $this->post('/turno/entregar', ['counts' => [$this->beer->id => 10], 'cash' => 60000])->assertRedirect(route('login'));
        $handover = ShiftHandover::where('kind', 'entregar')->sole();
        $this->assertFalse($handover->has_differences);
        $this->assertSame(60000, $handover->expected_cash);
        $this->assertTrue($handover->cash_counted);
    }

    public function test_the_cash_is_counted_blind_and_required(): void
    {
        $this->post('/login', ['email' => $this->host->email, 'password' => 'secreto123']);
        $this->get('/turno/recibir')->assertOk()->assertSee('Efectivo en caja')->assertSee('name="cash" min="0" step="1" inputmode="numeric" value=""', false);

        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10]])->assertSessionHasErrors('cash');
    }
}
