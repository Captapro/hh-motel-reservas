<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Combo;
use App\Models\ComboItem;
use App\Models\CounterSale;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Models\User;
use App\Support\AccessSections;
use App\Services\Booking\ConsumptionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Venta suelta / mostrador: productos y packs vendidos sin reserva (caso real:
 * un gin a las 2 AM que se cargó a la cuenta de un huésped porque no había
 * otra forma). Descuenta inventario, se anula con motivo y suma en caja,
 * ventas, contador y el cruce de Mercado Pago.
 */
class CounterSaleTest extends TestCase
{
    private User $admin;

    private User $recepcion;

    private Product $gin;

    private Product $sangria;

    private Combo $pack;

    private ComboItem $choice;

    /** @var array<string, PaymentMethod> */
    private array $methods = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->travelTo(Carbon::parse('2026-11-29 12:00', 'America/Santiago'));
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
            '2026_10_28_140000_create_historical_sales_tables.php',
            '2026_10_28_150000_create_core_extras_table.php',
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
            '2026_08_19_150001_add_inventory_to_products_table.php',
            '2026_08_19_180001_add_checkin_checkout_to_bookings_table.php',
            '2026_08_20_110001_create_combos_table.php',
            '2026_08_20_110002_add_combo_id_to_booking_addons_table.php',
            '2026_10_27_130000_add_choice_items_to_combos.php',
            '2026_09_10_140000_create_upsell_offers_table.php',
            '2026_10_27_140000_add_show_in_catalog_to_combos.php',
            '2026_11_16_120000_add_upsell_offer_id_to_booking_addons.php',
            '2026_11_30_150000_create_upsell_impressions_table.php',
            '2026_09_15_233000_add_voucher_receipt_to_payments.php',
            '2026_09_28_120000_add_pass_token_to_bookings_table.php',
            '2026_09_29_100000_add_request_token_to_payments.php',
            '2026_11_03_100000_add_room_closing_log_and_booked_ends.php',
            '2026_11_11_170000_add_checkout_regularized_to_bookings.php',
            '2026_09_11_100000_create_cash_movements_table.php',
            '2026_11_30_120000_create_counter_sales_tables.php',
            '2026_10_23_200000_create_access_permissions_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        CounterSale::forgetTableCheck();

        $this->admin = User::factory()->create(['role' => 'administrador']);
        $this->recepcion = User::factory()->create(['role' => 'recepcion']);
        foreach (['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'debito' => 'Débito', 'credito' => 'Crédito'] as $code => $name) {
            $this->methods[$code] = PaymentMethod::create(['code' => $code, 'name' => $name, 'is_active' => true]);
        }
        $this->gin = Product::create(['name' => 'Gin & Berries', 'category' => 'bebida', 'price' => 4490, 'track_inventory' => true, 'stock' => 5, 'is_active' => true]);
        $this->sangria = Product::create(['name' => 'Brunna Sangría', 'category' => 'bebida', 'price' => 3990, 'track_inventory' => true, 'stock' => 4, 'is_active' => true]);
        $this->pack = Combo::create(['name' => 'Pack 2 Gin', 'price' => 8000, 'is_active' => true, 'show_in_catalog' => false]);
        $this->choice = ComboItem::create(['combo_id' => $this->pack->id, 'quantity' => 2, 'choice_product_ids' => [$this->gin->id, $this->sangria->id]]);
    }

    protected function tearDown(): void
    {
        CounterSale::forgetTableCheck();
        parent::tearDown();
    }

    private function sell(User $user, array $overrides = [])
    {
        return $this->actingAs($user)->post(route('cash.counter.store'), array_merge([
            'request_token' => (string) Str::uuid(),
            'quantities' => [$this->gin->id => 1],
            'payment_method_id' => $this->methods['efectivo']->id,
        ], $overrides));
    }

    public function test_reception_sells_a_product_and_a_pack_without_a_booking_and_stock_goes_down(): void
    {
        $this->sell($this->recepcion, [
            'quantities' => [$this->gin->id => 1],
            'combo_quantities' => [$this->pack->id => 1],
            'combo_choices' => [$this->pack->id => [$this->choice->id => [$this->gin->id => 1, $this->sangria->id => 1]]],
            'buyer_name' => 'Cliente mostrador',
        ])->assertSessionHasNoErrors()->assertRedirect(route('cash.counter.index', ['dia' => '2026-11-29']));

        $sale = CounterSale::with('items')->sole();
        $this->assertSame([12490, 12490, 'vigente', 'Cliente mostrador'], [$sale->total, $sale->amount, $sale->status, $sale->buyer_name]);
        $this->assertSame('VS-0001', $sale->code);
        $this->assertCount(2, $sale->items);
        $this->assertSame(3, $this->gin->fresh()->stock);
        $this->assertSame(3, $this->sangria->fresh()->stock);
        $this->assertSame(0, Booking::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'venta_suelta.crear', 'entity_id' => (string) $sale->id, 'user_id' => $this->recepcion->id]);

        $this->get(route('cash.counter.index'))->assertOk()->assertSee('VS-0001')->assertSee('Pack 2 Gin (1 Gin &amp; Berries, 1 Brunna Sangría)', false)->assertSee('$12.490');
        // Mismo envío dos veces (doble clic): una sola venta.
        $this->sell($this->recepcion, ['request_token' => $sale->request_token])->assertSessionHasNoErrors();
        $this->assertSame(1, CounterSale::count());
    }

    public function test_card_needs_voucher_and_a_repeated_voucher_is_warned_before_saving(): void
    {
        $this->sell($this->recepcion, ['payment_method_id' => $this->methods['debito']->id])->assertSessionHasErrors('voucher_number');

        // Voucher ya usado este mes en el pago de una reserva.
        $category = RoomCategory::create(['name' => 'PLUS', 'display_order' => 1]);
        $room = Room::create(['room_category_id' => $category->id, 'name' => 'PLUS 307', 'operational_status' => 'activa']);
        $customer = Customer::create(['name' => 'Juan Felipe', 'phone_e164' => '+56911111111']);
        $booking = Booking::create([
            'code' => 'HH-20261129-00002', 'pass_token' => (string) Str::uuid(), 'customer_id' => $customer->id, 'room_id' => $room->id,
            'starts_at' => now()->subHours(3), 'ends_at' => now()->subHour(), 'duration_minutes' => 120, 'guests_count' => 2,
            'booking_status' => 'FINALIZADA', 'payment_status' => 'PAGADA', 'price_original' => 20000, 'price_final' => 20000,
        ]);
        Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $this->methods['debito']->id, 'amount' => 20000, 'status' => 'aprobado', 'voucher_number' => '316', 'external_id' => 'REC-1']);

        $this->sell($this->recepcion, ['payment_method_id' => $this->methods['debito']->id, 'voucher_number' => '316'])
            ->assertSessionHasErrors(['voucher_number' => 'El voucher 316 ya está anotado en HH-20261129-00002 (PLUS 307) por $20.000 (29/11 12:00). Mira el número en el voucher de la máquina: si te equivocaste, corrígelo.']);
        $this->assertSame(0, CounterSale::count());
        $this->assertSame(5, $this->gin->fresh()->stock);

        $this->sell($this->recepcion, ['payment_method_id' => $this->methods['debito']->id, 'voucher_number' => '317'])->assertSessionHasNoErrors();
        // Y el pago de una reserva también avisa si el voucher es de una venta suelta.
        $this->actingAs($this->recepcion)->post(route('payments.store', $booking->code), [
            'payment_method_id' => $this->methods['debito']->id, 'amount' => 1000, 'request_token' => (string) Str::uuid(), 'voucher_number' => '317',
        ])->assertSessionHasErrors(['voucher_number' => 'El voucher 317 ya está anotado en la venta suelta VS-0001 por $4.490 (29/11 12:00). Mira el número en el voucher del POS: si te equivocaste, corrígelo.']);
    }

    public function test_no_stock_means_nothing_is_saved_and_units_reserved_for_bookings_are_respected(): void
    {
        $this->sell($this->recepcion, ['quantities' => [$this->gin->id => 1, $this->sangria->id => 5]])
            ->assertSessionHasErrors(['items' => 'Brunna Sangría: solo quedan 4 unidades, se necesitan 5.']);
        $this->assertSame(0, CounterSale::count());
        $this->assertSame(5, $this->gin->fresh()->stock);

        // 4 gin ya vendidos a una reserva que todavía no llega: en bodega hay 5, libre 1.
        $category = RoomCategory::create(['name' => 'GO', 'display_order' => 1]);
        $room = Room::create(['room_category_id' => $category->id, 'name' => 'GO 101', 'operational_status' => 'activa']);
        $booking = Booking::create([
            'code' => 'HH-TEST-FUTURA', 'pass_token' => (string) Str::uuid(), 'customer_id' => Customer::create(['name' => 'X', 'phone_e164' => '+56922222222'])->id, 'room_id' => $room->id,
            'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2), 'duration_minutes' => 120, 'guests_count' => 2,
            'booking_status' => 'CONFIRMADA', 'payment_status' => 'PAGADA', 'price_original' => 20000, 'price_final' => 20000,
        ]);
        app(ConsumptionService::class)->addProduct($booking, $this->gin, 4, null);

        $this->sell($this->recepcion, ['quantities' => [$this->gin->id => 2]])->assertSessionHasErrors(['items' => 'Gin & Berries: solo queda 1 unidad, se necesitan 2.']);
        $this->sell($this->recepcion, ['quantities' => [$this->gin->id => 1]])->assertSessionHasNoErrors();
        $this->assertSame(4, $this->gin->fresh()->stock);
    }

    public function test_charging_less_than_the_list_price_needs_a_note_and_more_is_not_allowed(): void
    {
        $this->sell($this->recepcion, ['amount' => 4000])->assertSessionHasErrors('amount');
        $this->sell($this->recepcion, ['amount' => 5000])->assertSessionHasErrors('amount');
        $this->assertSame(0, CounterSale::count());
        $this->assertSame(5, $this->gin->fresh()->stock);

        $this->sell($this->recepcion, ['amount' => 4000, 'notes' => 'Descuento autorizado por Néstor'])->assertSessionHasNoErrors();
        $this->assertSame([4490, 4000], [CounterSale::sole()->total, CounterSale::sole()->amount]);
    }

    public function test_real_charge_time_counts_for_that_day_with_limits(): void
    {
        $this->sell($this->recepcion, ['paid_at' => '2026-11-30T02:34'])->assertSessionHasErrors('paid_at');
        $this->sell($this->recepcion, ['paid_at' => '2026-11-26T02:34'])->assertSessionHasErrors('paid_at');
        $this->sell($this->admin, ['paid_at' => '2026-11-26T02:34'])->assertSessionHasNoErrors();
        $this->sell($this->recepcion, ['paid_at' => '2026-11-29T02:34'])->assertSessionHasNoErrors();

        $this->assertSame(['2026-11-26 02:34', '2026-11-29 02:34'], CounterSale::orderBy('id')->get()->map(fn ($s) => $s->paid_at->timezone('America/Santiago')->format('Y-m-d H:i'))->all());
    }

    public function test_only_an_administrator_voids_with_a_reason_and_stock_comes_back(): void
    {
        $this->sell($this->recepcion, ['quantities' => [$this->gin->id => 2]])->assertSessionHasNoErrors();
        $sale = CounterSale::sole();
        $this->assertSame(3, $this->gin->fresh()->stock);

        // Pasadas 48 horas, el anfitrión ya no puede anular.
        $this->travel(49)->hours();
        $this->actingAs($this->recepcion)->post(route('cash.counter.void', $sale), ['reason' => 'Me equivoqué'])->assertSessionHasErrors('void');
        $this->travel(-49)->hours();
        $this->actingAs($this->admin)->post(route('cash.counter.void', $sale), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post(route('cash.counter.void', $sale), ['reason' => 'Cargada dos veces'])->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertSame(['anulada', 'Cargada dos veces', $this->admin->id], [$sale->status, $sale->void_reason, $sale->voided_by]);
        $this->assertSame(5, $this->gin->fresh()->stock);
        $this->assertDatabaseHas('audit_logs', ['action' => 'venta_suelta.anular', 'entity_id' => (string) $sale->id]);

        // Anular dos veces no devuelve dos veces.
        $this->actingAs($this->admin)->post(route('cash.counter.void', $sale), ['reason' => 'Otra vez'])->assertSessionHasErrors('void');
        $this->assertSame(5, $this->gin->fresh()->stock);
        // Ya no suma en la caja.
        $this->assertSame(0, $this->get(route('cash.show', '2026-11-29'))->assertOk()->viewData('collectedTotal'));
    }

    public function test_it_adds_up_in_cash_daily_and_monthly_sales_as_extras(): void
    {
        $this->sell($this->recepcion, ['paid_at' => '2026-11-29T02:34'])->assertSessionHasNoErrors();
        $this->sell($this->recepcion, ['quantities' => [$this->sangria->id => 1], 'payment_method_id' => $this->methods['credito']->id, 'voucher_number' => '318'])->assertSessionHasNoErrors();

        $cash = $this->actingAs($this->admin)->get(route('cash.show', '2026-11-29'))->assertOk()->assertSee('Venta suelta en efectivo')->assertSee('VS-0001');
        $this->assertSame(4490, $cash->viewData('monthCashSales'));
        $this->assertSame(4490, $cash->viewData('dayCashCounter'));
        $this->assertSame(8480, $cash->viewData('collectedTotal'));
        $this->assertSame(8480, $cash->viewData('collectedCounter'));
        $this->assertSame(3990, $cash->viewData('collectedByGroup')['Tarjeta (máquina)']);

        $daily = $this->get(route('sales.daily', '2026-11-29'))->assertOk()->assertSee('VS-0002')->assertSee('VENTA SUELTA');
        $this->assertSame(8480, $daily->viewData('revenue'));
        $this->assertSame(8480, $daily->viewData('cashTotal'));

        $detail = $this->get(route('cash.detail', ['date' => '2026-11-29']))->assertOk()->assertSee('VS-0001');
        $this->assertSame(8480, $detail->viewData('collectedTotal'));
        $this->assertSame(0, $detail->viewData('stays'));
        $csv = $this->get(route('cash.detail', ['date' => '2026-11-29', 'export' => 'csv']))->streamedContent();
        $this->assertStringContainsString('Venta suelta (sin reserva)', $csv);

        // Filtros del detalle: por medio de pago y por tipo.
        $card = $this->get(route('cash.detail', ['date' => '2026-11-29', 'medio' => 'credito']))->assertOk()->assertSee('Detalle por medio de pago');
        $this->assertSame([3990, ['VS-0002']], [$card->viewData('collectedTotal'), $card->viewData('rows')->pluck('code')->all()]);
        $products = $this->get(route('cash.detail', ['date' => '2026-11-29', 'tipo' => 'productos']))->assertOk()->assertSee('Resumen por producto');
        $this->assertSame(8480, (int) $products->viewData('lines')->sum('amount'));
        $this->assertSame(['efectivo', 'credito'], $products->viewData('byMethod')->keys()->sortByDesc(fn ($c) => $c === 'efectivo')->values()->all());
        $filtered = $this->get(route('cash.detail', ['date' => '2026-11-29', 'tipo' => 'productos', 'medio' => 'efectivo', 'export' => 'csv']))->streamedContent();
        $this->assertStringContainsString('VS-0001', $filtered);
        $this->assertStringNotContainsString('VS-0002', $filtered);
        $this->assertCount(0, $this->get(route('cash.detail', ['date' => '2026-11-29', 'tipo' => 'playrooms']))->viewData('rows'));
        // Lo último vendido va arriba en pantalla (VS-0001 se anotó a las 02:34, VS-0002 a las 12:00).
        $this->assertSame(['VS-0002', 'VS-0001'], $detail->viewData('rows')->pluck('code')->all());
        $daily->assertSeeInOrder(['data-fila', 'VS-0002', 'VS-0001'], false);

        $monthly = $this->get(route('sales.monthly', '2026-11'))->assertOk()->assertSee('VS-0002');
        $totals = $monthly->viewData('totals');
        $this->assertSame([8480, 8480, 8480, 0], [$totals['extras'], $totals['total'], $totals['cash_total'], $totals['rooms']]);
        $this->assertSame(4490, $totals['cash']['Efectivo']);
        $this->assertSame(3990, $totals['cash']['Tarjeta']);
        $this->assertSame(8480, $monthly->viewData('history')->firstWhere('source', 'sistema')['extras']);
    }

    public function test_reception_only_sees_the_register_of_the_day_in_sales(): void
    {
        DB::table('access_permissions')->updateOrInsert(['role' => 'recepcion', 'section' => 'ventas'], ['allowed' => true]);
        AccessSections::forget();
        $this->sell($this->recepcion)->assertSessionHasNoErrors();

        $this->actingAs($this->recepcion)->get(route('sales.daily', '2026-11-29'))->assertOk()
            ->assertSee('Registro del día')->assertSee('VS-0001')
            ->assertDontSee('<div class="cards"', false)->assertDontSee('Historial de ventas')->assertDontSee('ver el mes completo');
        $this->get(route('sales.monthly', '2026-11'))->assertRedirect(route('sales.daily'));
        $this->get(route('sales.monthly', ['month' => '2026-11', 'export' => 'csv']))->assertRedirect(route('sales.daily'));

        // Administración sigue viendo todo.
        $this->actingAs($this->admin)->get(route('sales.daily', '2026-11-29'))->assertOk()->assertSee('<div class="cards"', false)->assertSee('Historial de ventas');
        $this->get(route('sales.monthly', '2026-11'))->assertOk();
        AccessSections::forget();
    }

    public function test_the_accountant_sees_counter_sales_in_summary_and_books(): void
    {
        $this->sell($this->recepcion, ['payment_method_id' => $this->methods['debito']->id, 'voucher_number' => '317', 'buyer_name' => 'Néstor'])->assertSessionHasNoErrors();
        $contador = User::factory()->create(['role' => 'contador']);

        $index = $this->actingAs($contador)->get('/contador?mes=2026-11')->assertOk()->assertSee('venta(s) suelta(s)');
        $this->assertSame([4490, 4490, 4490], [$index->viewData('extras'), $index->viewData('sold'), $index->viewData('collected')]);
        $this->actingAs($contador)->get('/contador/ventas?mes=2026-11')->assertOk()->assertSee('VS-0001')->assertSee('Néstor · Gin &amp; Berries', false);
        $this->actingAs($contador)->get('/contador/cobros?mes=2026-11')->assertOk()->assertSee('VS-0001')->assertSee('317');
        $csv = $this->actingAs($contador)->get('/contador/cobros?mes=2026-11&export=csv')->streamedContent();
        $this->assertStringContainsString('"Venta suelta";VS-0001', $csv);
        // El contador no entra a la pantalla de recepción.
        $this->actingAs($contador)->get(route('cash.counter.index'))->assertRedirect();
    }

    public function test_a_machine_charge_of_a_counter_sale_is_registered_in_the_mercado_pago_cross_check(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-token']);
        Cache::flush();
        $this->sell($this->recepcion, ['payment_method_id' => $this->methods['debito']->id, 'voucher_number' => '1', 'paid_at' => '2026-11-29T02:34'])->assertSessionHasNoErrors();
        Http::fake(['api.mercadopago.com/*' => Http::response(['results' => [[
            'id' => 555, 'status' => 'approved', 'date_approved' => '2026-11-29T02:34:00.000-03:00',
            'transaction_amount' => 4490, 'payment_type_id' => 'debit_card',
            'point_of_interaction' => ['type' => 'POINT'], 'external_reference' => 'Venta presencial',
            'fee_details' => [['amount' => 85]], 'transaction_details' => ['net_received_amount' => 4405],
        ]]])]);

        $data = $this->actingAs($this->admin)->get(route('admin.mercadopago.index', ['mes' => '2026-11', 'dia' => '2026-11-29']))
            ->assertOk()->assertSee('Venta suelta VS-0001')->assertSee('✓ Registrado')->viewData('data');
        $row = $data['rows']->firstWhere('id', '555');
        $this->assertTrue($row['in_system']);
        $this->assertSame('VS-0001', $row['counter_sale']->code);
        $day = $data['days']->first(fn ($d) => $d['day']->toDateString() === '2026-11-29');
        $this->assertSame([4490, 4490], [$day['machine'], $day['system']]);
    }

    public function test_reception_fixes_a_wrong_entry_with_a_reason(): void
    {
        // Solo queda 1 sangría y ya se entregaron 2: sin marcarlo no deja, marcándolo sí.
        $this->sangria->update(['stock' => 1]);
        $order = ['quantities' => [$this->sangria->id => 2]];
        $this->sell($this->recepcion, $order)->assertSessionHasErrors('items');
        $this->sell($this->recepcion, $order + ['delivered' => 1])->assertSessionHasErrors('items');
        $this->sell($this->recepcion, $order + ['delivered' => 1, 'notes' => 'Se entregaron dos'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->sangria->fresh()->stock);

        // Al anular vuelve solo lo que de verdad se había descontado.
        $sale = CounterSale::sole();
        $this->actingAs($this->recepcion)->post(route('cash.counter.void', $sale), ['reason' => 'No era eso'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->sangria->fresh()->stock);
        $this->assertDatabaseHas('audit_logs', ['action' => 'venta_suelta.sin_stock']);
    }
}
