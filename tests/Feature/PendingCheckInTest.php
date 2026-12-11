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
use App\Services\Booking\PendingCheckInGuard;
use App\Support\AccessSections;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Bloqueo por check-in pendiente: un ingreso presencial creado que pasa el
 * margen sin check-in impide a recepción crear otra reserva o vender.
 */
class PendingCheckInTest extends TestCase
{
    private Room $room;

    private Customer $customer;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        AccessSections::forget();
        PendingCheckInGuard::forget();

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
            '2026_12_11_120000_add_checkin_block.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        // La fila nace sin fecha de activación: se deja activo desde ayer para probar.
        OperationalSetting::current()->update(['checkin_block_since' => now()->subDay()]);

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
        PendingCheckInGuard::forget();
        parent::tearDown();
    }

    private function walkIn(string $code, Carbon $createdAt, array $extra = []): Booking
    {
        $booking = Booking::create(array_merge([
            'code' => $code,
            'pass_token' => 'tok-'.$code,
            'customer_id' => $this->customer->id,
            'room_id' => $this->room->id,
            'origin' => 'presencial',
            'starts_at' => $createdAt,
            'ends_at' => $createdAt->copy()->addHours(3),
            'duration_minutes' => 180,
            'guests_count' => 2,
            'booking_status' => 'CONFIRMADA',
            'payment_status' => 'PAGADA',
            'price_original' => 20000,
            'price_final' => 20000,
        ], $extra));
        $booking->forceFill(['created_at' => $createdAt])->save();

        return $booking;
    }

    private function assertNotBlocked(User $user, string $url): void
    {
        $this->assertNotSame(route('checkin.pending'), $this->actingAs($user)->get($url)->headers->get('Location'));
    }

    public function test_walk_in_without_checkin_blocks_new_reservations_and_sales_after_five_minutes(): void
    {
        $this->walkIn('HH-W-1', now()->subMinutes(6));

        foreach (['/reservar', '/venta-suelta'] as $url) {
            $this->actingAs($this->host)->get($url)->assertRedirect(route('checkin.pending'));
        }
        $this->actingAs($this->host)->post('/reservar', [])->assertRedirect(route('checkin.pending'));
        $this->actingAs($this->host)->getJson('/reservar')->assertStatus(409);
    }

    public function test_within_the_margin_it_only_warns(): void
    {
        $this->walkIn('HH-W-2', now()->subMinutes(3));

        $this->assertCount(0, PendingCheckInGuard::overdue());
        $this->assertCount(1, PendingCheckInGuard::soon());
        $this->assertNotBlocked($this->host, '/venta-suelta');
        $this->actingAs($this->host)->get('/ingresos-sin-checkin')->assertOk()->assertSee('Por bloquear');
    }

    public function test_the_checkin_and_the_booking_itself_are_never_blocked(): void
    {
        $b = $this->walkIn('HH-W-3', now()->subMinutes(30));

        $this->assertNotBlocked($this->host, "/reservas/{$b->code}/checkin");
        $this->assertNotBlocked($this->host, "/reservas/{$b->code}");
        $this->actingAs($this->host)->get('/ingresos-sin-checkin')->assertOk()->assertSee('GO 101')->assertSee('Cobrar y entrar')->assertDontSee('Liberar sin check-in');
    }

    public function test_it_ignores_what_is_not_a_pending_walk_in(): void
    {
        $this->walkIn('HH-W-4', now()->subMinutes(30), ['checked_in_at' => now()->subMinutes(25), 'booking_status' => 'CHECK_IN']);
        $this->walkIn('HH-W-5', now()->subMinutes(30), ['origin' => 'catalogo']);
        $this->walkIn('HH-W-6', now()->subMinutes(30), ['booking_status' => 'CANCELADA']);
        $this->walkIn('HH-W-7', now()->subMinutes(30), ['starts_at' => now()->addHours(3), 'ends_at' => now()->addHours(6)]);
        // Creada antes de activar el bloqueo: no cuenta.
        OperationalSetting::current()->update(['checkin_block_since' => now()->subMinutes(10)]);
        $this->walkIn('HH-W-8', now()->subMinutes(20));

        $this->assertCount(0, PendingCheckInGuard::overdue());
        $this->assertNotBlocked($this->host, '/venta-suelta');
    }

    public function test_admin_is_never_blocked(): void
    {
        $this->walkIn('HH-W-9', now()->subMinutes(30));
        $admin = User::factory()->create(['role' => 'administrador']);

        $this->assertCount(1, PendingCheckInGuard::overdue());
        $this->actingAs($admin)->get('/ingresos-sin-checkin')->assertOk()->assertSee('Liberar sin check-in');
        $this->assertNotBlocked($admin, '/venta-suelta');
    }

    public function test_only_admin_can_release_with_a_reason_and_it_is_audited(): void
    {
        $b = $this->walkIn('HH-W-10', now()->subMinutes(30));

        $this->actingAs($this->host)->post("/ingresos-sin-checkin/{$b->code}/liberar", ['reason' => 'prueba larga'])->assertForbidden();
        $this->assertNull($b->fresh()->checkin_released_at);

        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->post("/ingresos-sin-checkin/{$b->code}/liberar", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post("/ingresos-sin-checkin/{$b->code}/liberar", ['reason' => 'El cliente se arrepintió y se devolvió'])->assertRedirect(route('checkin.pending'));

        $this->assertSame($admin->id, (int) $b->fresh()->checkin_released_by);
        $this->assertTrue(AuditLog::where('action', 'checkin_pendiente.liberar')->exists());
        $this->assertCount(0, PendingCheckInGuard::overdue());
        $this->assertNotBlocked($this->host, '/venta-suelta');
    }

    public function test_switch_off_and_custom_margin(): void
    {
        $this->walkIn('HH-W-11', now()->subMinutes(8));
        $setting = OperationalSetting::current();

        $setting->update(['checkin_block_minutes' => 15]);
        $this->assertCount(0, PendingCheckInGuard::overdue());

        $setting->update(['checkin_block_minutes' => 5, 'checkin_block_enabled' => false]);
        $this->assertCount(0, PendingCheckInGuard::overdue());
        $this->assertNotBlocked($this->host, '/venta-suelta');
    }

    public function test_admin_can_save_the_rule(): void
    {
        $admin = User::factory()->create(['role' => 'administrador']);

        $this->actingAs($admin)->put('/admin/cierres-olvidados', ['close_block_tolerance_minutes' => 15, 'checkin_block_minutes' => 8])->assertRedirect();
        $s = OperationalSetting::current()->fresh();
        $this->assertSame(8, $s->checkin_block_minutes);
        $this->assertFalse($s->checkin_block_enabled);

        $this->actingAs($admin)->put('/admin/cierres-olvidados', ['close_block_tolerance_minutes' => 15, 'checkin_block_minutes' => 5, 'checkin_block_enabled' => '1'])->assertRedirect();
        $this->assertTrue(OperationalSetting::current()->fresh()->checkin_block_enabled);
        $this->actingAs($admin)->get('/admin/cierres-olvidados')->assertOk()->assertSee('Ingresos presenciales sin check-in');
    }
}
