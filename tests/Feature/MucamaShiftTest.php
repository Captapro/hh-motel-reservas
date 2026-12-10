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

    public function test_a_mucama_cleaning_without_a_started_shift_still_shows_up_with_her_rooms(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        Schema::create('cleaning_photos', function ($t) {
            $t->id();
            $t->foreignId('room_cleaning_id');
            $t->string('mime', 30);
            $t->longText('data');
            $t->unsignedInteger('size');
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('room_cleanings', fn ($t) => $t->text('notes')->nullable());
        $fathy = Staff::create(['name' => 'Fathy', 'role' => 'Mucama', 'is_active' => true]);
        $cat = \App\Models\RoomCategory::create(['name' => 'T', 'slug' => 't', 'description' => '', 'capacity' => 2]);
        $room = Room::create(['room_category_id' => $cat->id, 'name' => 'MAX 303']);
        RoomCleaning::create(['room_id' => $room->id, 'staff_id' => $fathy->id, 'started_at' => now()->subHours(1)->subMinutes(30), 'finished_at' => now()->subHour()]);

        $this->getJson(route('mucamas.activity.status'))->assertOk()->assertJsonFragment(['name' => 'Fathy']);
        $this->get(route('mucamas.activity'))->assertOk()->assertSee('Trabajando sin turno iniciado')->assertSee('Qué hizo cada una hoy')->assertSee('MAX 303')
            ->assertSee('1 aseo entregado · promedio 30 min')->assertSee('✓ Entregado');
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

    public function test_finishing_waits_for_the_button_so_there_is_time_for_notes_and_photos(): void
    {
        $mucama = Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        $cat = \App\Models\RoomCategory::create(['name' => 'T', 'slug' => 't', 'description' => '', 'capacity' => 2]);
        $room = Room::create(['room_category_id' => $cat->id, 'name' => '301']);
        $this->withSession(['mucama_staff_id' => $mucama->id]);

        $this->get(route('mucamas.work.scan', [$room, 'terminar']))->assertOk()
            ->assertSee('Nota para recepción')->assertSee('Listo, escanear QR para terminar');
        $this->get(route('mucamas.work.scan', [$room, 'empezar']))->assertOk()
            ->assertDontSee('Listo, escanear QR para terminar');
    }

    public function test_start_and_finish_cleaning_require_scanning_the_door_qr(): void
    {
        $mucama = Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        $cat = \App\Models\RoomCategory::create(['name' => 'T', 'slug' => 't', 'description' => '', 'capacity' => 2]);
        $room = Room::create(['room_category_id' => $cat->id, 'name' => '301']);
        $room->forceFill(['operational_status' => 'aseo'])->save();
        $this->withSession(['mucama_staff_id' => $mucama->id]);

        // Sin escanear no empieza, y la manda a la cámara.
        $this->post(route('mucamas.work.start', $room))->assertRedirect(route('mucamas.work.scan', [$room, 'empezar']));
        $this->assertSame(0, RoomCleaning::count());

        $this->post(route('mucamas.work.scan.confirm', $room))->assertOk();
        // El escaneo desde el panel también la deja ubicada en ese Playroom (tarjeta de recepción).
        $this->assertSame($room->id, $mucama->fresh()->last_qr_room_id);
        $this->assertNotNull($mucama->fresh()->last_qr_seen_at);
        $this->post(route('mucamas.work.start', $room))->assertRedirect(route('rooms.qr.mucama_panel'));
        $this->assertSame(1, RoomCleaning::whereNull('finished_at')->count());

        // El escaneo se gasta: para terminar hay que volver a escanear.
        $this->post(route('mucamas.work.finish', $room))->assertRedirect(route('mucamas.work.scan', [$room, 'terminar']));
        $this->assertSame(1, RoomCleaning::whereNull('finished_at')->count());

        $this->post(route('mucamas.work.scan.confirm', $room))->assertOk();
        $this->post(route('mucamas.work.finish', $room));
        $this->assertSame(0, RoomCleaning::whereNull('finished_at')->count());

        $this->get(route('mucamas.work.scan', [$room, 'empezar']))->assertOk()->assertSee('301');
    }

    public function test_finishing_a_cleaning_saves_the_note_and_photos_and_tells_reception(): void
    {
        Schema::table('room_cleanings', fn ($t) => $t->text('notes')->nullable());
        Schema::create('cleaning_photos', function ($t) {
            $t->id();
            $t->foreignId('room_cleaning_id');
            $t->string('mime', 30);
            $t->longText('data');
            $t->unsignedInteger('size');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('shift_notes', function ($t) {
            $t->id();
            $t->foreignId('user_id')->nullable();
            $t->foreignId('staff_id')->nullable();
            $t->string('category');
            $t->text('body');
            $t->foreignId('room_id')->nullable();
            $t->boolean('urgent')->default(false);
            $t->boolean('pending')->default(false);
            $t->boolean('pinned')->default(false);
            $t->timestamp('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable();
            $t->text('resolution')->nullable();
            $t->timestamps();
        });
        $mucama = Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        $cat = \App\Models\RoomCategory::create(['name' => 'T', 'slug' => 't', 'description' => '', 'capacity' => 2]);
        $room = Room::create(['room_category_id' => $cat->id, 'name' => '301']);
        $room->forceFill(['operational_status' => 'aseo'])->save();
        $this->withSession(['mucama_staff_id' => $mucama->id]);
        $this->post(route('mucamas.work.scan.confirm', $room));
        $this->post(route('mucamas.work.start', $room));
        $this->post(route('mucamas.work.scan.confirm', $room));

        $photo = \Illuminate\Http\UploadedFile::fake()->image('foto.jpg', 300, 200);
        $this->post(route('mucamas.work.finish', $room), ['notes' => 'Falta una toalla', 'photos' => [$photo]])->assertSessionHasNoErrors();

        $this->get(route('mucamas.work.scan', [$room, 'terminar']))->assertOk()->assertSee('Nota para recepción');
        $this->get(route('mucamas.work.scan', [$room, 'empezar']))->assertOk()->assertDontSee('Nota para recepción');

        $cleaning = RoomCleaning::first();
        $this->assertSame('Falta una toalla', $cleaning->notes);
        $this->assertSame(1, $cleaning->photos()->count());
        $this->assertSame(1, \App\Models\ShiftNote::where('room_id', $room->id)->where('body', 'like', '%Falta una toalla%')->count());
    }

    public function test_shift_starts_and_ends_only_by_scanning_the_general_qr(): void
    {
        $mucama = Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        $this->withSession(['mucama_staff_id' => $mucama->id]);

        $this->get(route('mucamas.shift.scan', 'iniciar'))->assertOk()->assertSee('Iniciar turno');
        $this->post(route('mucamas.shift.start'))->assertRedirect(route('mucamas.shift.scan', 'iniciar'));
        $this->assertNull($mucama->openShiftLog());

        $this->post(route('mucamas.shift.scan.confirm'))->assertOk();
        $this->post(route('mucamas.shift.start'))->assertRedirect(route('rooms.qr.mucama_panel'));
        $this->assertNotNull($mucama->fresh()->openShiftLog());

        // Con turno abierto no se puede salir sin terminarlo con el QR.
        $this->post(route('mucamas.logout'))->assertRedirect(route('rooms.qr.mucama_panel'));
        $this->assertNotNull($mucama->fresh()->openShiftLog());

        $this->post(route('mucamas.shift.end'))->assertRedirect(route('mucamas.shift.scan', 'terminar'));
        $this->post(route('mucamas.shift.scan.confirm'))->assertOk();
        $this->post(route('mucamas.shift.end'))->assertRedirect(route('rooms.qr.mucama_panel'));
        $this->assertNull($mucama->fresh()->openShiftLog());
    }

    public function test_shift_log_has_its_own_section_and_the_activity_page_no_longer_lists_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $mucama = Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true]);
        StaffShiftLog::create(['staff_id' => $mucama->id, 'started_at' => now()->subHour()]);

        $this->get(route('admin.shift_logs.index'))->assertOk()->assertSee('Registro de turnos')->assertSee('Ana')->assertSee('En turno');
        $this->get(route('mucamas.activity'))->assertOk()->assertDontSee('Registro de turnos de hoy');
    }

    public function test_team_analytics_compares_each_mucama_with_the_team(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $cat = \App\Models\RoomCategory::create(['name' => 'T', 'slug' => 't', 'description' => '', 'capacity' => 2]);
        $room = Room::create(['room_category_id' => $cat->id, 'name' => '301']);
        $fast = Staff::create(['name' => 'Rapida', 'role' => 'Mucama', 'is_active' => true]);
        $slow = Staff::create(['name' => 'Lenta', 'role' => 'Mucama', 'is_active' => true]);
        foreach ([[$fast, 20], [$slow, 40]] as [$staff, $min]) {
            for ($i = 1; $i <= 3; $i++) {
                RoomCleaning::create(['room_id' => $room->id, 'staff_id' => $staff->id, 'started_at' => now()->subHours($i * 2), 'finished_at' => now()->subHours($i * 2)->addMinutes($min)]);
            }
        }
        // Uno olvidado (5 h abierto) no ensucia los promedios.
        RoomCleaning::create(['room_id' => $room->id, 'staff_id' => $slow->id, 'started_at' => now()->subHours(9), 'finished_at' => now()->subHours(4)]);

        $response = $this->get(route('aseo.performance', ['periodo' => 'hoy']))->assertOk();
        $team = $response->viewData('team');

        $this->assertSame('Rapida', $team->first()['name']);
        $this->assertSame(150, $team->firstWhere('name', 'Rapida')['efficiency']);
        $this->assertSame(75, $team->firstWhere('name', 'Lenta')['efficiency']);
        $this->assertSame(3, $team->firstWhere('name', 'Lenta')['count']);
        $response->assertSee('Tiempo promedio por Playroom y por mucama');
    }

    public function test_open_shifts_close_themselves_at_the_hour_set_in_the_panel(): void
    {
        Schema::create('shift_close_times', function ($t) {
            $t->id();
            $t->unsignedTinyInteger('weekday');
            $t->string('close_time', 5);
            $t->timestamps();
        });
        Schema::create('operational_settings', function ($t) {
            $t->id();
            $t->boolean('shifts_auto_close')->default(true);
            $t->timestamps();
        });
        // Ahora es viernes 2026-10-23 15:00 (setUp). Cierres: viernes 14:00 y 19:30, sábado 03:00.
        \App\Models\ShiftCloseTime::create(['weekday' => 5, 'close_time' => '14:00']);
        \App\Models\ShiftCloseTime::create(['weekday' => 5, 'close_time' => '19:30']);
        \App\Models\ShiftCloseTime::create(['weekday' => 6, 'close_time' => '03:00']);

        $morning = Staff::create(['name' => 'Manana', 'role' => 'Mucama', 'is_active' => true]);
        $evening = Staff::create(['name' => 'Tarde', 'role' => 'Mucama', 'is_active' => true]);
        $night = Staff::create(['name' => 'Noche', 'role' => 'Mucama', 'is_active' => true]);
        $a = StaffShiftLog::create(['staff_id' => $morning->id, 'started_at' => Carbon::parse('2026-10-23 10:30', 'America/Santiago')]);
        $b = StaffShiftLog::create(['staff_id' => $evening->id, 'started_at' => Carbon::parse('2026-10-23 14:30', 'America/Santiago')]);
        $c = StaffShiftLog::create(['staff_id' => $night->id, 'started_at' => Carbon::parse('2026-10-23 14:45', 'America/Santiago')]);

        // Ahora (15:00): solo venció el de las 14:00.
        $this->assertSame(1, \App\Services\Booking\ShiftAutoCloser::run());
        $this->assertSame('14:00', $a->fresh()->ended_at->timezone('America/Santiago')->format('H:i'));
        $this->assertNull($b->fresh()->ended_at);

        // Pasadas las 19:30 se cierran los otros dos, con la hora exacta del cierre.
        $this->travelTo(Carbon::parse('2026-10-23 20:10', 'America/Santiago'));
        $this->assertSame(2, \App\Services\Booking\ShiftAutoCloser::run());
        $this->assertSame('19:30', $b->fresh()->ended_at->timezone('America/Santiago')->format('H:i'));

        // Apagado: no cierra nada.
        DB::table('operational_settings')->insert(['id' => 1, 'shifts_auto_close' => false]);
        $d = StaffShiftLog::create(['staff_id' => $morning->id, 'started_at' => Carbon::parse('2026-10-23 20:00', 'America/Santiago')]);
        $this->travelTo(Carbon::parse('2026-10-24 04:00', 'America/Santiago'));
        $this->assertSame(0, \App\Services\Booking\ShiftAutoCloser::run());
        $this->assertNull($d->fresh()->ended_at);
    }

    public function test_reception_gets_30_minutes_to_deliver_and_is_not_closed_while_counting(): void
    {
        Schema::create('shift_close_times', function ($t) {
            $t->id();
            $t->unsignedTinyInteger('weekday');
            $t->string('close_time', 5);
            $t->timestamps();
        });
        Schema::create('operational_settings', function ($t) {
            $t->id();
            $t->boolean('shifts_auto_close')->default(true);
            $t->timestamps();
        });
        \App\Models\ShiftCloseTime::create(['weekday' => 5, 'close_time' => '14:00']); // viernes 23/10
        $host = \App\Models\User::factory()->create(['role' => 'recepcion']);
        $log = StaffShiftLog::create(['user_id' => $host->id, 'started_at' => Carbon::parse('2026-10-23 08:00', 'America/Santiago')]);
        $at = fn (string $hm) => $this->travelTo(Carbon::parse('2026-10-23 '.$hm, 'America/Santiago'));
        $closer = \App\Services\Booking\ShiftAutoCloser::class;

        // Aviso desde 15 min antes; después de la hora, en rojo con el plazo.
        $at('13:30');
        $this->assertNull($closer::closingNotice($log));
        $at('13:50');
        $this->assertFalse($closer::closingNotice($log)['passed']);
        $at('14:20');
        $notice = $closer::closingNotice($log);
        $this->assertTrue($notice['passed']);
        $this->assertSame('14:30', $notice['deadline']->timezone('America/Santiago')->format('H:i'));

        // Dentro de los 30 minutos no se cierra.
        $this->assertSame(0, $closer::run());
        $this->assertNull($log->fresh()->ended_at);

        // Pasado el margen, pero está en la pantalla de entrega cuadrando: tampoco.
        $at('14:33');
        $closer::markDelivering($log);
        $at('14:35');
        $this->assertSame(0, $closer::run());
        $this->assertNull($log->fresh()->ended_at);

        // Dejó la pantalla (sin señal hace más de 3 min): se cierra, con la hora de cierre.
        $at('14:40');
        $this->assertSame(1, $closer::run());
        $this->assertSame('14:00', $log->fresh()->ended_at->timezone('America/Santiago')->format('H:i'));
    }

    public function test_shift_close_panel_saves_hours_and_rejects_bad_ones(): void
    {
        Schema::create('shift_close_times', function ($t) {
            $t->id();
            $t->unsignedTinyInteger('weekday');
            $t->string('close_time', 5);
            $t->timestamps();
        });
        Schema::create('operational_settings', function ($t) {
            $t->id();
            $t->boolean('shifts_auto_close')->default(true);
            $t->timestamps();
        });
        $this->actingAs(User::factory()->create(['role' => 'administrador']));

        $this->get(route('admin.shift_close.edit'))->assertOk()->assertSee('Cierre de turnos');

        $this->put(route('admin.shift_close.update'), ['shifts_auto_close' => 1, 'times' => [1 => '19:30, 3:00', 2 => 'tarde']])->assertSessionHasErrors('times');
        $this->assertSame(0, \App\Models\ShiftCloseTime::count());

        $this->put(route('admin.shift_close.update'), ['shifts_auto_close' => 1, 'times' => [1 => '19:30, 3:00', 2 => '08:30']])->assertSessionHasNoErrors();
        $this->assertSame(['03:00', '19:30'], \App\Models\ShiftCloseTime::where('weekday', 1)->orderBy('close_time')->pluck('close_time')->all());
        $this->assertSame(3, \App\Models\ShiftCloseTime::count());
    }

    public function test_weekly_sheet_fills_a_whole_week_at_once(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $ana = Staff::create(['name' => 'Ana', 'role' => 'Mucama', 'is_active' => true, 'legal_hours_per_week' => 40]);
        $week = '2026-10-19'; // lunes de la semana de setUp

        $this->get(route('admin.shifts.sheet', ['date' => $week]))->assertOk()->assertSee('Planilla semanal')->assertSee('Ana');

        $this->post(route('admin.shifts.sheet.save'), ['week' => $week, 'cells' => [$ana->id => [0 => '10:30-19:30', 1 => '22:30 a 08:30', 2 => '8-12, 18-22']]])->assertSessionHasNoErrors();
        $shifts = \App\Models\Shift::where('staff_id', $ana->id)->orderBy('date')->orderBy('start_time')->get();
        $this->assertCount(4, $shifts);
        $this->assertSame('2026-10-19', $shifts[0]->date->toDateString());
        $this->assertSame(9.0, $shifts[0]->durationHours());
        $this->assertSame(10.0, $shifts[1]->durationHours()); // cruza medianoche
        $this->assertSame('22:30', $shifts[1]->startLabel());

        // Lo que no cambia se conserva (con sus notas); lo que se borra de la celda se quita.
        $shifts[0]->update(['notes' => 'cubre a Juan']);
        $this->post(route('admin.shifts.sheet.save'), ['week' => $week, 'cells' => [$ana->id => [0 => '10:30-19:30', 1 => '', 2 => '8-12']]]);
        $this->assertSame('cubre a Juan', \App\Models\Shift::find($shifts[0]->id)->notes);
        $this->assertSame(2, \App\Models\Shift::where('staff_id', $ana->id)->count());

        // Un horario mal escrito no toca nada.
        $this->post(route('admin.shifts.sheet.save'), ['week' => $week, 'cells' => [$ana->id => [0 => 'tarde']]])->assertSessionHasErrors('cells');
        $this->assertSame(2, \App\Models\Shift::where('staff_id', $ana->id)->count());
    }
}
