<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\ClosingExtension;
use App\Models\RateRule;
use App\Services\Pricing\RateRuleResolver;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClosingExtensionController extends Controller
{
    public function index(RateRuleResolver $rates): View
    {
        $rules = RateRule::where('is_active', true)->orderByDesc('priority')->get();

        return view('admin.closing-extensions.index', [
            'rules' => $rules,
            'upcoming' => ClosingExtension::with(['rateRule', 'creator'])
                ->where('until_at', '>', now())
                ->orderBy('from_at')
                ->get(),
            'recent' => ClosingExtension::with('rateRule')
                ->where('until_at', '<=', now())
                ->orderByDesc('from_at')
                ->limit(10)
                ->get(),
        ]);
    }

    public function store(Request $request, RateRuleResolver $rates): RedirectResponse
    {
        if ($request->input('modo') === 'tarifa') {
            return $this->storeRate($request);
        }

        if ($request->input('modo') === 'adelanto') {
            return $this->storeEarlyClosing($request);
        }

        $data = $request->validate([
            'rate_rule_id' => ['required', 'exists:rate_rules,id'],
            'date' => ['required', 'date'],
            'until_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        $tz = config('app.timezone');
        $rule = RateRule::with('windows')->findOrFail($data['rate_rule_id']);
        $day = Carbon::parse($data['date'], $tz)->startOfDay();
        $until = Carbon::parse($data['until_at'], $tz);

        $from = $rates->regularClosingOn($rule, $day);
        if (! $from) {
            return back()->withInput()->withErrors(['date' => "La tarifa {$rule->name} no atiende ese día, no hay un cierre que extender."]);
        }
        if ($until->lte($from)) {
            return back()->withInput()->withErrors(['until_at' => 'El nuevo cierre ('.$until->format('H:i').') tiene que ser después del cierre normal ('.$from->format('d-m H:i').').']);
        }
        if ($until->gt($from->copy()->addHours(12))) {
            return back()->withInput()->withErrors(['until_at' => 'Se puede extender hasta 12 horas después del cierre normal.']);
        }
        if ($until->lte(now())) {
            return back()->withInput()->withErrors(['until_at' => 'Ese horario ya pasó.']);
        }

        $overlap = ClosingExtension::where('rate_rule_id', $rule->id)
            ->where('from_at', '<', $until)->where('until_at', '>', $from)->exists();
        if ($overlap) {
            return back()->withInput()->withErrors(['date' => 'Ya hay una extensión para ese cierre. Elimínala primero si quieres cambiarla.']);
        }

        $extension = ClosingExtension::create([
            'rate_rule_id' => $rule->id,
            'from_at' => $from,
            'until_at' => $until,
            'reason' => $data['reason'] ?? null,
            'created_by' => auth()->id(),
        ]);
        AuditLog::record(auth()->id(), 'cierre.extender', 'ClosingExtension', $extension->id, null, $extension->toArray());

        return redirect()->route('admin.closing_extensions.index')
            ->with('status', "Cierre extendido: {$rule->name} atiende hasta ".$until->format('d-m H:i').' (cierre normal '.$from->format('H:i').').');
    }

    /** Cerrar antes de la hora por una vez (ej.: Nochebuena hasta las 20:00). Vale para todas las tarifas. */
    private function storeEarlyClosing(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_at' => ['required', 'date'],
            'until_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        $tz = config('app.timezone');
        $from = Carbon::parse($data['from_at'], $tz);
        $until = Carbon::parse($data['until_at'], $tz);

        if ($until->lte($from) || $until->gt($from->copy()->addHours(72)) || $until->lte(now())) {
            return back()->withInput()->withErrors(['until_at' => 'Revisa las horas: la reapertura va después del cierre, en el futuro y hasta 72 horas después.']);
        }
        $ruleId = RateRule::where('is_active', true)->orderByDesc('priority')->value('id');

        $closing = ClosingExtension::create([
            'rate_rule_id' => $ruleId,
            'from_at' => $from,
            'until_at' => $until,
            'reason' => $data['reason'] ?? null,
            'kind' => 'adelanto',
            'created_by' => auth()->id(),
        ]);
        AuditLog::record(auth()->id(), 'cierre.adelantar', 'ClosingExtension', $closing->id, null, $closing->toArray());

        // Lo ya reservado no se toca: se avisa para llamar al cliente.
        $affected = Booking::whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA', 'NO_SHOW', 'FINALIZADA'])
            ->where('starts_at', '<', $until)->where('ends_at', '>', $from)->orderBy('starts_at')->pluck('code');

        return redirect()->route('admin.closing_extensions.index')
            ->with('status', 'Cierre adelantado: no se atiende desde '.$from->format('d-m H:i').' hasta '.$until->format('d-m H:i').'.'
                .($affected->isEmpty() ? ' No hay reservas en ese horario.' : ' Ojo, hay reservas en ese horario: '.$affected->implode(', ').'.'));
    }

    /** Cobrar una tarifa en un horario elegido (ej.: tarifa HOT un lunes), sin tocar sus horarios fijos. */
    private function storeRate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rate_rule_id' => ['required', 'exists:rate_rules,id'],
            'from_at' => ['required', 'date'],
            'until_at' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        $tz = config('app.timezone');
        $rule = RateRule::findOrFail($data['rate_rule_id']);
        $from = Carbon::parse($data['from_at'], $tz);
        $until = Carbon::parse($data['until_at'], $tz);

        if ($until->lte($from)) {
            return back()->withInput()->withErrors(['until_at' => 'El término tiene que ser después del inicio.']);
        }
        if ($until->gt($from->copy()->addHours(72))) {
            return back()->withInput()->withErrors(['until_at' => 'Se puede aplicar hasta 72 horas seguidas.']);
        }
        if ($until->lte(now())) {
            return back()->withInput()->withErrors(['until_at' => 'Ese horario ya pasó.']);
        }
        if (ClosingExtension::where('rate_rule_id', $rule->id)->where('from_at', '<', $until)->where('until_at', '>', $from)->exists()) {
            return back()->withInput()->withErrors(['from_at' => 'Ya hay una extensión de esa tarifa que se cruza con ese horario. Quítala primero.']);
        }

        $extension = ClosingExtension::create([
            'rate_rule_id' => $rule->id,
            'from_at' => $from,
            'until_at' => $until,
            'reason' => $data['reason'] ?? null,
            'kind' => 'tarifa',
            'created_by' => auth()->id(),
        ]);
        AuditLog::record(auth()->id(), 'cierre.tarifa_especial', 'ClosingExtension', $extension->id, null, $extension->toArray());

        return redirect()->route('admin.closing_extensions.index')
            ->with('status', "Se cobra la tarifa {$rule->name} desde ".$from->format('d-m H:i').' hasta '.$until->format('d-m H:i').'.');
    }

    public function destroy(ClosingExtension $closingExtension): RedirectResponse
    {
        $old = $closingExtension->toArray();
        $closingExtension->delete();
        AuditLog::record(auth()->id(), 'cierre.quitar_extension', 'ClosingExtension', $old['id'], $old, null);

        return redirect()->route('admin.closing_extensions.index')->with('status', 'Extensión quitada: vuelve el cierre normal.');
    }
}
