<?php

namespace Tests\Feature;

use App\Models\CounterSale;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Efectivo diario de Caja: entra, sale y acumulado por día, con filtro de fechas. */
class CashDailyTest extends TestCase
{
    private User $admin;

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
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        CounterSale::forgetTableCheck();

        $this->admin = User::factory()->create(['role' => 'administrador']);
        PaymentMethod::create(['code' => 'efectivo', 'name' => 'Efectivo', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        CounterSale::forgetTableCheck();
        parent::tearDown();
    }

    public function test_daily_cash_lists_each_day_with_its_running_total(): void
    {
        $gin = Product::create(['name' => 'Gin', 'category' => 'bebida', 'price' => 4490, 'track_inventory' => true, 'stock' => 5, 'is_active' => true]);
        $this->post(route('cash.counter.store'), [
            'request_token' => (string) Str::uuid(),
            'quantities' => [$gin->id => 1],
            'payment_method_id' => PaymentMethod::where('code', 'efectivo')->value('id'),
        ])->assertRedirect();
        $this->post(route('cash.store'), ['type' => 'ingreso', 'amount' => 1000, 'description' => 'Apertura']);
        $this->post(route('cash.store'), ['type' => 'egreso', 'amount' => 2000, 'description' => 'Depósito']);

        $res = $this->get(route('cash.daily', ['desde' => '2026-11-27', 'hasta' => '2026-11-29']))->assertOk();
        $days = $res->viewData('days');
        $this->assertCount(3, $days);
        $this->assertSame([0, 0, 3490], array_map(fn ($d) => $d['accum'], $days));
        $this->assertSame(4490, $days[2]['sueltas']);
        $this->assertSame(2000, $res->viewData('totals')['egresos']);
        $res->assertSee('Efectivo diario');
    }

    public function test_bad_dates_fall_back_to_the_month_and_long_ranges_are_cut(): void
    {
        $res = $this->get(route('cash.daily', ['desde' => 'basura', 'hasta' => '2026-11-29']))->assertOk();
        $this->assertSame('2026-11-01', $res->viewData('from')->toDateString());

        $res = $this->get(route('cash.daily', ['desde' => '2025-01-01', 'hasta' => '2026-11-29']))->assertOk();
        $this->assertCount(92, $res->viewData('days'));
        $this->assertTrue($res->viewData('clamped'));
    }

    public function test_reception_can_open_it_like_the_rest_of_caja(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'recepcion']));
        $this->get(route('cash.daily'))->assertOk();
    }
}
