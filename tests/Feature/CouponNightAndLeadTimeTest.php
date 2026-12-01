<?php

namespace Tests\Feature;

use App\Exceptions\InvalidCouponException;
use App\Models\Coupon;
use App\Models\Room;
use App\Models\RoomCategory;
use App\Services\Pricing\CouponValidator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Convenio tipo HH_FAE_DIC: noche del sábado (20:00 a 06:00), solo PLUS/MAX, 24 h de anticipación. */
class CouponNightAndLeadTimeTest extends TestCase
{
    private Room $plus;

    private Room $lite;

    private Coupon $coupon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        foreach ([
            '2026_08_18_120002_create_room_categories_table.php',
            '2026_08_18_120003_create_rooms_table.php',
            '2026_08_18_120008_create_coupons_table.php',
            '2026_08_18_120009_create_coupon_rooms_table.php',
            '2026_09_10_130000_add_auto_apply_offers_to_coupons.php',
            '2026_09_11_090001_add_min_age_to_coupons_table.php',
            '2026_09_16_000000_add_included_extra_guests_to_coupons.php',
            '2026_12_01_150000_add_min_lead_hours_to_coupons.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        $plusCat = RoomCategory::create(['name' => 'PLUS', 'display_order' => 1]);
        $liteCat = RoomCategory::create(['name' => 'LITE', 'display_order' => 2]);
        $this->plus = Room::create(['room_category_id' => $plusCat->id, 'name' => 'PLUS 312', 'operational_status' => 'activa']);
        $this->lite = Room::create(['room_category_id' => $liteCat->id, 'name' => 'LITE 308', 'operational_status' => 'activa']);
        $this->coupon = Coupon::create([
            'code' => 'HH_FAE_DIC', 'auto_apply' => false, 'internal_name' => 'Convenio', 'discount_type' => 'percentage',
            'discount_value' => 20, 'is_active' => true, 'starts_at' => '2026-12-05', 'ends_at' => '2026-12-05',
            'allowed_weekdays' => [6], 'allowed_time_start' => '20:00:00', 'allowed_time_end' => '06:00:00', 'min_lead_hours' => 24,
        ]);
        $this->coupon->roomCategories()->sync([$plusCat->id]);
        Carbon::setTestNow(Carbon::parse('2026-12-03 10:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function check(Room $room, string $at): ?string
    {
        try {
            app(CouponValidator::class)->validate($this->coupon->fresh(), $room, Carbon::parse($at), 180, null, 50000);

            return null;
        } catch (InvalidCouponException $e) {
            return $e->getMessage();
        }
    }

    public function test_saturday_night_and_sunday_early_morning_apply(): void
    {
        $this->assertNull($this->check($this->plus, '2026-12-05 21:00'));
        $this->assertNull($this->check($this->plus, '2026-12-06 02:30'));
        $this->assertSame(10000, app(CouponValidator::class)->validate($this->coupon->fresh(), $this->plus, Carbon::parse('2026-12-05 23:00'), 180, null, 50000));
    }

    public function test_outside_the_night_does_not_apply(): void
    {
        $this->assertStringContainsString('horario', $this->check($this->plus, '2026-12-05 15:00'));
        $this->assertStringContainsString('horario', $this->check($this->plus, '2026-12-06 07:00'));
        // Madrugada del sábado pertenece a la noche del viernes.
        $this->assertNotNull($this->check($this->plus, '2026-12-05 02:00'));
        $this->assertNotNull($this->check($this->plus, '2026-12-06 21:00'));
    }

    public function test_only_selected_categories(): void
    {
        $this->assertStringContainsString('Playroom', $this->check($this->lite, '2026-12-05 21:00'));
    }

    public function test_requires_24_hours_in_advance(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00'));
        $this->assertStringContainsString('24 horas', $this->check($this->plus, '2026-12-05 21:00'));
        Carbon::setTestNow(Carbon::parse('2026-12-04 20:00'));
        $this->assertNull($this->check($this->plus, '2026-12-05 21:00'));
    }

    public function test_label_explains_the_night_window(): void
    {
        $this->assertSame('Sáb · 20:00 a 06:00 (del día siguiente) · reservando con 24 h de anticipación', $this->coupon->constraintsLabel());
    }
}
