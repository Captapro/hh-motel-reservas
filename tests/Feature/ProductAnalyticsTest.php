<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Combo;
use App\Models\CounterSale;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Services\Booking\ConsumptionService;
use App\Models\Payment;
use App\Models\RateRule;
use App\Models\RateRulePrice;
use App\Models\RateRuleWindow;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Analytics › Productos: ranking, aceptación, registro y movimientos de inventario. */
class ProductAnalyticsTest extends TestCase
{
    /** @var array<int, Room> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-05 22:00'));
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

    public function test_ranking_log_acceptance_and_stock_movements(): void
    {
        $beer = Product::create(['name' => 'Stella', 'price' => 3000, 'track_inventory' => true, 'stock' => 10, 'low_stock_threshold' => 2, 'is_active' => true]);
        $water = Product::create(['name' => 'Agua', 'price' => 1500, 'track_inventory' => true, 'stock' => 5, 'low_stock_threshold' => 2, 'is_active' => true]);
        $customer = Customer::create(['name' => 'Ana Soto']);
        $cash = PaymentMethod::firstOrCreate(['code' => 'efectivo'], ['name' => 'Efectivo']);
        $bookings = [];
        foreach ([0, 1] as $i) {
            $bookings[$i] = Booking::create([
                'code' => 'HH-T-'.$i, 'pass_token' => 'tok-'.$i, 'room_id' => $this->rooms[$i]->id, 'customer_id' => $customer->id,
                'starts_at' => now()->subHours(3), 'ends_at' => now(), 'duration_minutes' => 180,
                'booking_status' => 'FINALIZADA', 'payment_status' => 'PAGADA', 'price_original' => 20000, 'price_final' => 20000,
                'guests_count' => 2,
            ]);
        }
        app(ConsumptionService::class)->addProduct($bookings[0], $beer, 2, auth()->id());
        foreach ([[$bookings[0], 26000], [$bookings[1], 20000]] as [$booking, $amount]) {
            Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $cash->id, 'amount' => $amount, 'status' => 'aprobado', 'paid_at' => now()]);
        }
        $this->post(route('admin.products.restock', $water), ['delta' => 12, 'reason' => 'Compra semanal']);

        $page = $this->get(route('admin.analytics.products'))->assertOk();
        $page->assertViewHas('revenue', 6000)->assertViewHas('units', 2)->assertViewHas('acceptance', 50)->assertViewHas('perBuyer', 6000);
        $page->assertSee('Stella')->assertSee('HH-T-0')->assertSee('Compra semanal');
        $this->assertSame(['Agua'], $page->viewData('unsold')->pluck('name')->all());
        $this->assertSame(12, $page->viewData('movements')->first()['delta']);
        if (getenv('PR_DUMP')) {
            file_put_contents(getenv('PR_DUMP'), $page->getContent());
        }

        $csv = $this->get(route('admin.analytics.products', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Stella', $csv);
    }

    public function test_units_open_packs_and_hand_written_sales(): void
    {
        $beer = Product::create(['name' => 'Cerveza Stella 330 cc', 'price' => 3000, 'is_active' => true]);
        $cola = Product::create(['name' => 'Coca-Cola Zero 350 cc', 'price' => 2000, 'is_active' => true]);
        $service = Product::create(['name' => 'Servicio a la habitación', 'price' => 0, 'is_active' => true]);
        $pack = Combo::create(['name' => 'Pack Brindis (2 Stella)', 'price' => 5000, 'is_active' => true]);
        $pack->items()->create(['product_id' => $beer->id, 'quantity' => 2]);
        $booking = Booking::create([
            'code' => 'HH-T-9', 'pass_token' => 'tok-9', 'room_id' => $this->rooms[0]->id, 'customer_id' => Customer::create(['name' => 'Ana Soto'])->id,
            'starts_at' => now()->subHours(3), 'ends_at' => now(), 'duration_minutes' => 180,
            'booking_status' => 'FINALIZADA', 'payment_status' => 'PAGADA', 'price_original' => 20000, 'price_final' => 20000, 'guests_count' => 2,
        ]);
        $line = fn (array $data) => $booking->addons()->create($data + ['quantity' => 1, 'amount' => 1000]);
        $line(['combo_id' => $pack->id, 'description' => $pack->name, 'components' => [['product_id' => $beer->id, 'units' => 2]]]);
        $line(['description' => '3 Cerveza Stella 330 cc + vibrador multivelocidad']);
        $line(['description' => '2 Coca-Cola Zero 350 cc']);
        $line(['description' => 'Pack brindis (2 Stella)']);
        $line(['description' => 'Cerveza Stella + Goloso (copa rota)']);
        $line(['product_id' => $service->id, 'description' => $service->name, 'amount' => 0]);
        $method = PaymentMethod::firstOrCreate(['code' => 'efectivo'], ['name' => 'Efectivo']);
        Payment::create(['booking_id' => $booking->id, 'payment_method_id' => $method->id, 'amount' => 25000, 'status' => 'aprobado', 'paid_at' => now()]);

        $page = $this->get(route('admin.analytics.products'))->assertOk();
        // Pack 2 + (3 cervezas + 1 vibrador sin reconocer) + 2 colas + pack a mano 2 + 1 cerveza.
        $page->assertViewHas('units', 11)->assertViewHas('unidentified', 1);
        $favorites = $page->viewData('favorites')->pluck('units', 'name')->all();
        $this->assertSame([$beer->name => 8, $cola->name => 2], $favorites);
    }
}
