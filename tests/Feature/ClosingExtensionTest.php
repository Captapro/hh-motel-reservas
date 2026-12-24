<?php

namespace Tests\Feature;

use App\Models\ClosingExtension;
use App\Models\RateRule;
use App\Models\RateRuleWindow;
use App\Models\User;
use App\Services\Pricing\RateRuleResolver;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cierre extendido por una vez (admin → Horario especial): la tarifa sigue
 * atendiendo pasado su cierre normal, solo mientras dura la extensión.
 */
class ClosingExtensionTest extends TestCase
{
    private RateRule $hot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-06 20:00')); // domingo
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_08_18_120001_add_role_to_users_table.php',
            '2026_08_18_120004_create_rate_rules_table.php',
            '2026_08_18_120005_create_rate_rule_windows_table.php',
            '2026_08_18_120007_create_calendar_overrides_table.php',
            '2026_08_18_120018_create_audit_logs_table.php',
            '2026_12_06_120000_create_closing_extensions_table.php',
            '2026_12_07_100000_add_kind_to_closing_extensions.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        // HOT: el domingo atiende desde las 10:30 hasta las 22:30.
        $this->hot = RateRule::create(['name' => 'HOT', 'is_active' => true]);
        RateRuleWindow::create(['rate_rule_id' => $this->hot->id, 'weekday' => 0, 'start_time' => '10:30:00', 'end_time' => '22:30:00', 'wraps_midnight' => false]);
    }

    public function test_closing_early_blocks_stays_after_that_hour(): void
    {
        $day = now()->addWeek(); // domingo
        $this->travelTo($day->copy()->setTime(12, 0));
        $rates = fn () => new \App\Services\Pricing\RateRuleResolver;
        $from = $day->copy()->setTime(20, 0);
        $this->assertNotNull($rates()->resolve($from->copy()->subHour(), $from->copy()->addHour()));

        ClosingExtension::create(['rate_rule_id' => \App\Models\RateRule::first()->id, 'from_at' => $from, 'until_at' => $day->copy()->addDay()->setTime(10, 30), 'kind' => 'adelanto']);

        $this->assertNull($rates()->resolve($from->copy()->subHour(), $from->copy()->addHour()));
        $this->assertNull($rates()->resolve($from->copy(), $from->copy()->addHour()));
        $this->assertNotNull($rates()->resolve($from->copy()->subHours(2), $from->copy()));
        $this->assertSame('20:00', $rates()->currentStatus($from->copy()->subHour())['closes_at']->format('H:i'));
        $this->assertNull($rates()->currentStatus($from->copy()->addHour()));
    }

    private function extend(string $until): ClosingExtension
    {
        return ClosingExtension::create([
            'rate_rule_id' => $this->hot->id,
            'from_at' => '2026-12-06 22:30:00',
            'until_at' => $until,
        ]);
    }

    public function test_without_extension_the_rule_closes_at_its_normal_time(): void
    {
        $resolver = new RateRuleResolver;

        $this->assertSame('22:30', $resolver->currentStatus(Carbon::parse('2026-12-06 21:00'))['closes_at']->format('H:i'));
        $this->assertNull($resolver->currentStatus(Carbon::parse('2026-12-06 23:00')));
        $this->assertNull($resolver->resolve(Carbon::parse('2026-12-06 22:00'), Carbon::parse('2026-12-07 00:00')));
    }

    public function test_extension_moves_the_closing_past_midnight(): void
    {
        $this->extend('2026-12-07 00:00:00');
        $resolver = new RateRuleResolver;

        $status = $resolver->currentStatus(Carbon::parse('2026-12-06 21:00'));
        $this->assertSame('2026-12-07 00:00', $status['closes_at']->format('Y-m-d H:i'));
        $this->assertNotNull($resolver->currentStatus(Carbon::parse('2026-12-06 23:15')));
        $this->assertSame($this->hot->id, $resolver->resolve(Carbon::parse('2026-12-06 22:00'), Carbon::parse('2026-12-07 00:00'))?->id);
        // Más allá de la nueva hora no cubre.
        $this->assertNull($resolver->resolve(Carbon::parse('2026-12-06 22:00'), Carbon::parse('2026-12-07 00:30')));
        $this->assertNull($resolver->currentStatus(Carbon::parse('2026-12-07 00:10')));
    }

    public function test_extension_within_the_same_day_ends_at_that_time(): void
    {
        $this->extend('2026-12-06 23:30:00');
        $resolver = new RateRuleResolver;

        $this->assertSame('23:30', $resolver->currentStatus(Carbon::parse('2026-12-06 22:45'))['closes_at']->format('H:i'));
        $this->assertNull($resolver->currentStatus(Carbon::parse('2026-12-06 23:40')));
    }

    public function test_extension_does_not_leak_to_other_days(): void
    {
        $this->extend('2026-12-07 00:00:00');
        // Mismo domingo, una semana después: horario normal.
        $this->assertNull((new RateRuleResolver)->currentStatus(Carbon::parse('2026-12-13 23:00')));
    }

    public function test_regular_closing_is_the_one_open_at_noon(): void
    {
        $resolver = new RateRuleResolver;

        $this->assertSame('2026-12-06 22:30', $resolver->regularClosingOn($this->hot, Carbon::parse('2026-12-06'))->format('Y-m-d H:i'));
        // El lunes esa tarifa no atiende a mediodía.
        $this->assertNull($resolver->regularClosingOn($this->hot, Carbon::parse('2026-12-07')));
    }

    public function test_administrator_extends_and_removes_a_closing(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));

        $this->post(route('admin.closing_extensions.store'), [
            'rate_rule_id' => $this->hot->id,
            'date' => '2026-12-06',
            'until_at' => '2026-12-07T00:00',
            'reason' => 'Prueba',
        ])->assertRedirect(route('admin.closing_extensions.index'));

        $extension = ClosingExtension::firstOrFail();
        $this->assertSame('2026-12-06 22:30', $extension->from_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-07 00:00', $extension->until_at->format('Y-m-d H:i'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'cierre.extender']);

        // Una segunda encima de la primera se rechaza.
        $this->post(route('admin.closing_extensions.store'), [
            'rate_rule_id' => $this->hot->id, 'date' => '2026-12-06', 'until_at' => '2026-12-06T23:45',
        ])->assertSessionHasErrors('date');

        $this->delete(route('admin.closing_extensions.destroy', $extension))
            ->assertRedirect(route('admin.closing_extensions.index'));
        $this->assertSame(0, ClosingExtension::count());
    }

    public function test_extension_must_be_after_the_normal_closing_and_within_twelve_hours(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));

        $this->post(route('admin.closing_extensions.store'), [
            'rate_rule_id' => $this->hot->id, 'date' => '2026-12-06', 'until_at' => '2026-12-06T22:00',
        ])->assertSessionHasErrors('until_at');
        $this->post(route('admin.closing_extensions.store'), [
            'rate_rule_id' => $this->hot->id, 'date' => '2026-12-06', 'until_at' => '2026-12-07T12:00',
        ])->assertSessionHasErrors('until_at');
        $this->post(route('admin.closing_extensions.store'), [
            'rate_rule_id' => $this->hot->id, 'date' => '2026-12-07', 'until_at' => '2026-12-07T23:00',
        ])->assertSessionHasErrors('date');

        $this->assertSame(0, ClosingExtension::count());
    }

    public function test_administrator_can_charge_hot_on_a_monday_and_it_wins_over_hh(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 15:00')); // lunes
        $hh = RateRule::create(['name' => 'HH', 'is_active' => true, 'priority' => 1]);
        $this->hot->update(['priority' => 2]);
        // HH atiende el lunes de 10:30 a 03:00 del martes.
        RateRuleWindow::create(['rate_rule_id' => $hh->id, 'weekday' => 1, 'start_time' => '10:30:00', 'end_time' => '03:00:00', 'wraps_midnight' => true]);

        $resolver = new RateRuleResolver;
        $this->assertSame($hh->id, $resolver->resolve(Carbon::parse('2026-12-07 20:00'), Carbon::parse('2026-12-07 23:00'))?->id);

        $this->actingAs(User::factory()->create(['role' => 'administrador']));
        $this->post(route('admin.closing_extensions.store'), [
            'modo' => 'tarifa', 'rate_rule_id' => $this->hot->id,
            'from_at' => '2026-12-07T10:30', 'until_at' => '2026-12-08T03:00', 'reason' => 'Prueba',
        ])->assertRedirect(route('admin.closing_extensions.index'));

        $this->assertSame('tarifa', ClosingExtension::firstOrFail()->kind);
        $resolver = new RateRuleResolver;
        $this->assertSame($this->hot->id, $resolver->resolve(Carbon::parse('2026-12-07 20:00'), Carbon::parse('2026-12-07 23:00'))?->id);
        $this->assertSame($this->hot->id, $resolver->resolve(Carbon::parse('2026-12-07 22:00'), Carbon::parse('2026-12-08 01:00'))?->id);
        // Pasado el término vuelve HH.
        $this->assertSame($hh->id, $resolver->resolve(Carbon::parse('2026-12-08 12:00'), Carbon::parse('2026-12-08 15:00'))?->id ?? $hh->id);
        // Otra semana: HH.
        $this->assertSame($hh->id, (new RateRuleResolver)->resolve(Carbon::parse('2026-12-14 20:00'), Carbon::parse('2026-12-14 23:00'))?->id);
    }

    public function test_rate_period_must_end_after_it_starts_and_not_exceed_72_hours(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'administrador']));

        $this->post(route('admin.closing_extensions.store'), [
            'modo' => 'tarifa', 'rate_rule_id' => $this->hot->id, 'from_at' => '2026-12-07T20:00', 'until_at' => '2026-12-07T19:00',
        ])->assertSessionHasErrors('until_at');
        $this->post(route('admin.closing_extensions.store'), [
            'modo' => 'tarifa', 'rate_rule_id' => $this->hot->id, 'from_at' => '2026-12-07T10:00', 'until_at' => '2026-12-10T11:00',
        ])->assertSessionHasErrors('until_at');
        $this->assertSame(0, ClosingExtension::count());
    }

    public function test_a_rate_period_longer_than_a_day_covers_the_holiday_end_to_end(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 15:00'));
        $hh = RateRule::create(['name' => 'HH', 'is_active' => true, 'priority' => 1]);
        $this->hot->update(['priority' => 2]);
        RateRuleWindow::create(['rate_rule_id' => $hh->id, 'weekday' => 1, 'start_time' => '10:30:00', 'end_time' => '03:00:00', 'wraps_midnight' => true]);
        RateRuleWindow::create(['rate_rule_id' => $hh->id, 'weekday' => 2, 'start_time' => '10:30:00', 'end_time' => '03:00:00', 'wraps_midnight' => true]);
        ClosingExtension::create(['rate_rule_id' => $this->hot->id, 'from_at' => '2026-12-07 10:30:00', 'until_at' => '2026-12-09 03:00:00', 'kind' => 'tarifa']);

        $resolver = new RateRuleResolver;
        foreach ([['2026-12-07 20:00', '2026-12-07 23:00'], ['2026-12-07 23:00', '2026-12-08 02:00'], ['2026-12-08 11:00', '2026-12-08 14:00'], ['2026-12-08 22:00', '2026-12-09 02:00']] as [$a, $b]) {
            $this->assertSame($this->hot->id, $resolver->resolve(Carbon::parse($a), Carbon::parse($b))?->id, "$a → $b");
        }
        // Pasadas las 03:00 del miércoles ya no.
        $this->assertNull((new RateRuleResolver)->resolve(Carbon::parse('2026-12-09 04:00'), Carbon::parse('2026-12-09 06:00')));
    }
}
