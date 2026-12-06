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
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        // HOT: el domingo atiende desde las 10:30 hasta las 22:30.
        $this->hot = RateRule::create(['name' => 'HOT', 'is_active' => true]);
        RateRuleWindow::create(['rate_rule_id' => $this->hot->id, 'weekday' => 0, 'start_time' => '10:30:00', 'end_time' => '22:30:00', 'wraps_midnight' => false]);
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
}
