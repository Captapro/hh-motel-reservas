<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\Product;
use App\Models\ShiftHandover;
use App\Models\User;
use App\Support\AccessSections;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShiftHandoverTest extends TestCase
{
    private User $host;

    private Product $beer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        AccessSections::forget();
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_08_18_120001_add_role_to_users_table.php',
            '2026_10_23_210000_allow_soporte_role_on_users.php',
            '2026_10_27_120000_add_ai_access_to_users_table.php',
            '2026_08_18_120011_create_bookings_table.php',
            '2026_08_18_120015_create_payment_methods_table.php',
            '2026_08_18_120016_create_payments_table.php',
            '2026_12_10_150000_create_store_credits.php',
            '2026_09_15_233000_add_voucher_receipt_to_payments.php',
            '2026_09_29_100000_add_request_token_to_payments.php',
            '2026_08_18_120018_create_audit_logs_table.php',
            '2026_08_19_090001_create_products_table.php',
            '2026_08_19_150001_add_inventory_to_products_table.php',
            '2026_09_11_100000_create_cash_movements_table.php',
            '2026_09_16_010000_create_staff_and_shifts_tables.php',
            '2026_09_16_020000_add_legal_hours_to_staff.php',
            '2026_09_22_010022_add_pin_to_staff_table.php',
            '2026_09_22_010843_add_last_qr_scan_to_staff_table.php',
            '2026_09_22_012410_create_staff_shift_logs_table.php',
            '2026_09_25_231158_add_user_id_to_staff_shift_logs_table.php',
            '2026_10_23_200000_create_access_permissions_table.php',
            '2026_10_29_120000_create_shift_handovers_tables.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        $this->host = User::factory()->create(['role' => 'recepcion', 'password' => bcrypt('secreto123')]);
        $this->beer = Product::create(['name' => 'Cerveza', 'category' => 'bebida', 'price' => 3000, 'track_inventory' => true, 'stock' => 10, 'low_stock_threshold' => 2, 'display_order' => 1, 'is_active' => true]);
        CashMovement::create(['type' => 'ingreso', 'amount' => 50000, 'description' => 'Fondo inicial']);
    }

    protected function tearDown(): void
    {
        AccessSections::forget();
        parent::tearDown();
    }

    private function login(): void
    {
        $this->post('/login', ['email' => $this->host->email, 'password' => 'secreto123']);
    }

    public function test_the_host_cannot_work_until_receiving_the_shift(): void
    {
        $this->login();

        $this->get('/caja')->assertRedirect(route('shift.receive'));
        // El conteo viene en blanco (no muestra lo del sistema) y no se pide efectivo: va directo a la caja.
        $this->get('/turno/recibir')->assertOk()->assertSee('Cerveza')
            ->assertDontSee('Caja chica')->assertSee('inputmode="numeric" value=""', false)->assertDontSee('value="10"', false);
        // Sin contar no se puede aceptar el turno.
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => '']])->assertSessionHasErrors('counts.'.$this->beer->id);

        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10]])
            ->assertRedirect(route('rooms.board'));

        $handover = ShiftHandover::sole();
        $this->assertFalse($handover->has_differences);
        $this->assertSame(1, CashMovement::count());
        $this->get('/caja')->assertOk();
    }

    public function test_the_host_can_attend_first_but_is_warned_and_must_count_before_leaving(): void
    {
        $this->login();
        $this->get('/turno/recibir')->assertSee('atender primero')->assertSee('tú eres responsable');

        $this->post('/turno/recibir/despues')->assertRedirect(route('rooms.board'));
        $this->get('/caja')->assertOk()->assertSee('Te falta recibir el turno')->assertSee('tu responsabilidad');

        // Ni salir ni entregar sin haber contado la entrada.
        $this->post('/logout')->assertRedirect(route('shift.receive'));
        $this->assertAuthenticated();
        $this->get('/turno/entregar')->assertRedirect(route('shift.receive'));

        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10]])->assertRedirect();
        $this->get('/caja')->assertOk()->assertDontSee('Te falta recibir el turno');
        $this->assertDatabaseHas('audit_logs', ['action' => 'turno.conteo_postergado']);
        $this->post('/logout')->assertRedirect(route('shift.deliver'));
    }

    public function test_a_difference_needs_a_note_and_reception_only_reports_it(): void
    {
        $this->login();

        $this->from('/turno/recibir')
            ->post('/turno/recibir', ['counts' => [$this->beer->id => 8]])
            ->assertRedirect('/turno/recibir')->assertSessionHasErrors('explain.productos');
        $this->assertSame(0, ShiftHandover::count());

        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 8], 'explain' => ['productos' => 'Faltan 2 cervezas']])
            ->assertRedirect();

        $handover = ShiftHandover::sole();
        $this->assertTrue($handover->has_differences);
        // Recepción solo informa la diferencia: el stock lo corrigen administración y soporte.
        $this->assertSame(10, $this->beer->fresh()->stock);
        $this->assertSame(50000, CashMovement::balance()['saldo']); // el turno ya no mueve la caja

        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->get('/caja-turnos')->assertOk()->assertSee('Faltan 2 cervezas')->assertSee('Turnos con diferencias (1)');
        $this->post(route('cash.shifts.review', $handover))->assertRedirect();
        $this->assertNotNull($handover->fresh()->reviewed_at);
    }

    public function test_an_administrator_count_does_fix_the_stock(): void
    {
        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->post('/turno/recibir', ['counts' => [$this->beer->id => 8], 'explain' => ['productos' => 'Inventario de administración']])
            ->assertRedirect();

        $this->assertSame(8, $this->beer->fresh()->stock);
    }

    public function test_delivering_the_shift_logs_the_host_out(): void
    {
        $this->login();
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10]]);

        // Al cerrar, los productos vienen con el stock del sistema para revisar más rápido.
        $this->get('/turno/entregar')->assertOk()->assertSee('name="counts['.$this->beer->id.']" min="0" step="1" inputmode="numeric" value=""', false);

        $this->post('/turno/entregar', ['counts' => [$this->beer->id => 10]])
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(['recibir', 'entregar'], ShiftHandover::orderBy('id')->pluck('kind')->all());
        $this->assertNotNull($this->host->shiftLogs()->first()->ended_at);
    }

    public function test_the_host_cannot_see_the_shift_history(): void
    {
        $this->login();
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10]]);

        $this->get('/caja-turnos')->assertForbidden();
    }

    public function test_a_shift_closed_without_delivering_logs_the_host_out(): void
    {
        $this->login();
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10], 'cash' => 0]);
        $this->get('/caja')->assertOk();

        // Llega la hora de cierre y el turno se cierra solo, sin que lo entregue.
        $this->host->shiftLogs()->first()->update(['ended_at' => now()]);

        $this->get('/caja')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertStringContainsString('sin entregarlo', session('status'));

        $admin = User::factory()->create(['role' => 'administrador']);
        $this->actingAs($admin)->get('/caja-turnos')->assertOk()->assertSee('Turnos cerrados sin entregar (1');
    }

    public function test_the_deliver_screen_tells_the_system_the_host_is_counting(): void
    {
        $this->login();
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10], 'cash' => 0]);
        $log = $this->host->shiftLogs()->first();
        $this->assertFalse(\App\Services\Booking\ShiftAutoCloser::isDelivering($log));

        $this->get(route('shift.deliver'))->assertOk()->assertSee('turno\\/entregando', false);
        $this->assertTrue(\App\Services\Booking\ShiftAutoCloser::isDelivering($log));

        $this->travel(5)->minutes();
        $this->assertFalse(\App\Services\Booking\ShiftAutoCloser::isDelivering($log));
        $this->postJson(route('shift.delivering'))->assertOk();
        $this->assertTrue(\App\Services\Booking\ShiftAutoCloser::isDelivering($log));
    }

    public function test_in_operations_the_host_only_sees_mucamas_round_and_maintenance(): void
    {
        $this->login();
        $this->post('/turno/recibir', ['counts' => [$this->beer->id => 10], 'cash' => 0]);

        // Entrar a Operaciones lo lleva a Mucamas en turno; el resto de Operaciones queda cerrado.
        $this->get(route('aseo.daily'))->assertRedirect(route('mucamas.activity'));
        foreach (['aseo.closing', 'aseo.control.log', 'aseo.control.rooms', 'aseo.control.staff', 'aseo.performance', 'aseo.week'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
        $this->assertFalse(\App\Support\AccessSections::operationsRestricted('recepcion', 'mucamas.activity'));
        $this->assertFalse(\App\Support\AccessSections::operationsRestricted('recepcion', 'rooms.inspections.panel'));
        $this->assertFalse(\App\Support\AccessSections::operationsRestricted('recepcion', 'shift_round.index'));
        $this->assertFalse(\App\Support\AccessSections::operationsRestricted('administrador', 'aseo.closing'));
    }

    public function test_a_new_login_after_the_close_starts_a_new_shift(): void
    {
        $this->host->shiftLogs()->create(['started_at' => now()->subHours(9), 'ended_at' => now()->subHour()]);
        $this->login();

        $this->get('/caja')->assertRedirect(route('shift.receive'));
        $this->assertAuthenticated();
        $this->assertSame(2, $this->host->shiftLogs()->count());
    }
}
