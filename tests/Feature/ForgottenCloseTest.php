<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\OperationalSetting;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Models\ShiftHandover;
use App\Models\StaffShiftLog;
use App\Models\User;
use App\Services\Booking\ForgottenCloseGuard;
use App\Support\AccessSections;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Bloqueo por cierres olvidados: una estadía vencida (hora de salida +
 * tolerancia) sin cerrar impide reservar, hacer check-in y vender sueltas.
 */
class ForgottenCloseTest extends TestCase
{
    private Room $room;

    private Customer $customer;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        AccessSections::forget();
        ForgottenCloseGuard::forget();

        Schema::create('operational_settings', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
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
            '2026_08_18_120011_create_bookings_table.php',
            '2026_10_26_030000_add_origin_to_bookings_table.php',
            '2026_10_26_200000_add_short_stay_to_bookings_table.php',
            '2026_09_28_120000_add_pass_token_to_bookings_table.php',
            '2026_08_18_120014_create_booking_addons_table.php',
            '2026_11_10_150000_add_stock_deducted_at_to_booking_addons.php',
            '2026_08_18_120015_create_payment_methods_table.php',
            '2026_08_18_120016_create_payments_table.php',
            '2026_12_10_150000_create_store_credits.php',
            '2026_09_15_233000_add_voucher_receipt_to_payments.php',
            '2026_08_19_090001_create_products_table.php',
            '2026_08_19_090002_add_product_id_to_booking_addons_table.php',
            '2026_08_18_120018_create_audit_logs_table.php',
            '2026_08_19_180001_add_checkin_checkout_to_bookings_table.php',
            '2026_11_03_100000_add_room_closing_log_and_booked_ends.php',
            '2026_09_16_010000_create_staff_and_shifts_tables.php',
            '2026_09_16_020000_add_legal_hours_to_staff.php',
            '2026_09_22_010022_add_pin_to_staff_table.php',
            '2026_09_22_010843_add_last_qr_scan_to_staff_table.php',
            '2026_09_22_012410_create_staff_shift_logs_table.php',
            '2026_09_25_231158_add_user_id_to_staff_shift_logs_table.php',
            '2026_10_23_200000_create_access_permissions_table.php',
            '2026_10_29_120000_create_shift_handovers_tables.php',
            '2026_12_09_180000_add_forgotten_close_block.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        OperationalSetting::current();

        $category = RoomCategory::create(['name' => 'GO', 'display_order' => 1]);
        $this->room = Room::create(['room_category_id' => $category->id, 'name' => 'GO 101', 'operational_status' => 'activa']);
        $this->customer = Customer::create(['name' => 'Cliente Prueba', 'phone_e164' => '+56911111111']);
        $this->host = User::factory()->create(['role' => 'recepcion']);

        // El anfitrión ya recibió su turno: así solo se prueba este bloqueo.
        $log = StaffShiftLog::create(['user_id' => $this->host->id, 'started_at' => now()]);
        ShiftHandover::create(['user_id' => $this->host->id, 'staff_shift_log_id' => $log->id, 'kind' => 'recibir', 'expected_cash' => 0, 'counted_cash' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        AccessSections::forget();
        ForgottenCloseGuard::forget();
        parent::tearDown();
    }

    private function assertNotBlocked(User $user, string $url): void
    {
        $this->assertNotSame(route('stays.pending'), $this->actingAs($user)->get($url)->headers->get('Location'));
    }

    private function stay(string $code, Carbon $endsAt, array $extra = []): Booking
    {
        return Booking::create(array_merge([
            'code' => $code,
            'pass_token' => 'tok-'.$code,
            'customer_id' => $this->customer->id,
            'room_id' => $this->room->id,
            'starts_at' => $endsAt->copy()->subHours(3),
            'ends_at' => $endsAt,
            'duration_minutes' => 180,
            'guests_count' => 2,
            'booking_status' => 'CHECK_IN',
            'payment_status' => 'PAGADA',
            'price_original' => 20000,
            'price_final' => 20000,
            'checked_in_at' => $endsAt->copy()->subHours(3),
        ], $extra));
    }

    public function test_overdue_stay_blocks_reception_from_new_reservations_and_sales(): void
    {
        $this->stay('HH-OLD-1', now()->subMinutes(40));

        foreach (['/reservar', '/venta-suelta'] as $url) {
            $this->actingAs($this->host)->get($url)->assertRedirect(route('stays.pending'));
        }
        $this->actingAs($this->host)->post('/reservar', [])->assertRedirect(route('stays.pending'));
        $this->actingAs($this->host)->getJson('/reservar')->assertStatus(409);
    }

    public function test_within_tolerance_only_warns(): void
    {
        $this->stay('HH-SOON-1', now()->subMinutes(5));

        $this->assertCount(0, ForgottenCloseGuard::overdue());
        $this->assertCount(1, ForgottenCloseGuard::soon());
        $this->actingAs($this->host)->get('/cierres-pendientes')->assertOk()->assertSee('Por vencer');
    }

    public function test_pending_page_is_reachable_and_lists_the_stay(): void
    {
        $this->stay('HH-OLD-2', now()->subHour());

        $this->actingAs($this->host)->get('/cierres-pendientes')
            ->assertOk()->assertSee('GO 101')->assertSee('Cobrar saldo y cerrar')->assertDontSee('Liberar sin cerrar');
    }

    public function test_finalized_or_checked_out_stays_do_not_block(): void
    {
        $this->stay('HH-FIN-1', now()->subHour(), ['booking_status' => 'FINALIZADA', 'checked_out_at' => now()->subMinutes(50)]);
        $this->stay('HH-NOIN-1', now()->subHour(), ['checked_in_at' => null, 'booking_status' => 'PAGADA']);

        $this->assertCount(0, ForgottenCloseGuard::overdue());
    }

    public function test_admin_is_never_blocked(): void
    {
        $this->stay('HH-OLD-3', now()->subHour());
        $admin = User::factory()->create(['role' => 'administrador']);

        $this->assertCount(1, ForgottenCloseGuard::overdue());
        $this->actingAs($admin)->get('/cierres-pendientes')->assertOk()->assertSee('Liberar sin cerrar');
        $this->assertNotBlocked($admin, '/venta-suelta');
    }

    public function test_only_admin_can_release_and_it_needs_a_reason_and_is_audited(): void
    {
        $stay = $this->stay('HH-OLD-4', now()->subHour());

        $this->actingAs($this->host)->post("/cierres-pendientes/{$stay->code}/liberar", ['reason' => 'prueba larga'])->assertForbidden();
        $this->assertNull($stay->fresh()->close_released_at);

        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->post("/cierres-pendientes/{$stay->code}/liberar", ['reason' => ''])->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post("/cierres-pendientes/{$stay->code}/liberar", ['reason' => 'El huésped sigue adentro con extensión'])->assertRedirect(route('stays.pending'));
        $this->assertNotNull($stay->fresh()->close_released_at);
        $this->assertSame($admin->id, (int) $stay->fresh()->close_released_by);
        $this->assertTrue(AuditLog::where('action', 'cierre_pendiente.liberar')->exists());

        // Ya liberada: recepción vuelve a poder operar.
        $this->assertCount(0, ForgottenCloseGuard::overdue());
        $this->assertNotBlocked($this->host, '/venta-suelta');
    }

    public function test_switch_off_and_custom_tolerance(): void
    {
        $this->stay('HH-OLD-5', now()->subMinutes(40));
        $setting = OperationalSetting::current();

        $setting->update(['close_block_tolerance_minutes' => 60]);
        $this->assertCount(0, ForgottenCloseGuard::overdue());

        $setting->update(['close_block_tolerance_minutes' => 15, 'close_block_enabled' => false]);
        $this->assertCount(0, ForgottenCloseGuard::overdue());
        $this->assertNotBlocked($this->host, '/venta-suelta');
    }

    public function test_admin_can_save_the_rule(): void
    {
        $admin = User::factory()->create(['role' => 'administrador']);

        $this->actingAs($admin)->put('/admin/cierres-olvidados', ['close_block_tolerance_minutes' => 30])->assertRedirect();
        $s = OperationalSetting::current()->fresh();
        $this->assertSame(30, $s->close_block_tolerance_minutes);
        $this->assertFalse($s->close_block_enabled);

        $this->actingAs($admin)->put('/admin/cierres-olvidados', ['close_block_tolerance_minutes' => 20, 'close_block_enabled' => '1'])->assertRedirect();
        $this->assertTrue(OperationalSetting::current()->fresh()->close_block_enabled);
        $this->actingAs($admin)->get('/admin/cierres-olvidados')->assertOk();
    }
}
