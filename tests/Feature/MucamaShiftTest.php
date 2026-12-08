<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomCleaning;
use App\Models\Staff;
use App\Models\StaffShiftLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MucamaShiftTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-23 15:00', 'America/Santiago'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_08_18_120001_add_role_to_users_table.php',
            '2026_08_18_120018_create_audit_logs_table.php',
            '2026_08_18_120002_create_room_categories_table.php',
            '2026_08_18_120003_create_rooms_table.php',
            '2026_09_16_010000_create_staff_and_shifts_tables.php',
            '2026_09_16_020000_add_legal_hours_to_staff.php',
            '2026_09_22_010022_add_pin_to_staff_table.php',
            '2026_09_22_010843_add_last_qr_scan_to_staff_table.php',
            '2026_09_22_012410_create_staff_shift_logs_table.php',
            '2026_09_25_231158_add_user_id_to_staff_shift_logs_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('room_cleanings', function ($t) {
            $t->id();
            $t->foreignId('room_id');
            $t->foreignId('staff_id');
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });
    }

    public function test_forgotten_shifts_close_themselves_after_the_cap(): void
    {
        $admin = User::factory()->create(['role' => 'administrador']);
        $old = StaffShiftLog::create(['user_id' => $admin->id, 'started_at' => now()->subDays(24)]);
        $recent = StaffShiftLog::create(['user_id' => $admin->id, 'started_at' => now()->subHours(3)]);

        $open = $admin->openShiftLog();

        $this->assertSame($recent->id, $open->id);
        $this->assertNotNull($old->fresh()->ended_at);
        $this->assertSame(StaffShiftLog::MAX_SHIFT_HOURS, (int) $old->fresh()->started_at->diffInHours($old->fresh()->ended_at));
        $this->assertNull($recent->fresh()->ended_at);
    }

    public function test_only_mucamas_in_a_real_shift_are_listed(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $working = Staff::create(['name' => 'Trabajando', 'role' => 'Mucama', 'is_active' => true]);
        $off = Staff::create(['name' => 'Fuera de turno', 'role' => 'Mucama', 'is_active' => true]);
        $forgot = Staff::create(['name' => 'Olvidó salir', 'role' => 'Mucama', 'is_active' => true]);
        StaffShiftLog::create(['staff_id' => $working->id, 'started_at' => now()->subHour()]);
        StaffShiftLog::create(['staff_id' => $forgot->id, 'started_at' => now()->subDays(3)]);

        $this->getJson(route('mucamas.activity.status'))->assertOk()
            ->assertJsonCount(1)->assertJsonFragment(['name' => 'Trabajando'])
            ->assertJsonMissing(['name' => 'Fuera de turno'])->assertJsonMissing(['name' => 'Olvidó salir']);
    }

    public function test_status_reports_the_open_cleaning_so_the_screen_can_react(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $mucama = Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        StaffShiftLog::create(['staff_id' => $mucama->id, 'started_at' => now()->subHour()]);

        $this->getJson(route('mucamas.activity.status'))->assertJsonFragment(['cleaning' => null, 'cleaning_key' => '0-0']);
    }

    public function test_a_wrong_cleaning_record_can_be_deleted_and_frees_the_mucama(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $mucama = Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        $cat = \App\Models\RoomCategory::create(['name' => 'T', 'slug' => 't', 'description' => '', 'capacity' => 2]);
        $room = Room::create(['room_category_id' => $cat->id, 'name' => '301']);
        $cleaning = RoomCleaning::create(['room_id' => $room->id, 'staff_id' => $mucama->id, 'started_at' => now()]);

        $this->delete(route('mucamas.cleanings.destroy', $cleaning))->assertRedirect(route('mucamas.activity'));

        $this->assertNull(RoomCleaning::find($cleaning->id));
        $this->assertNotNull(Room::find($room->id));
    }
}
