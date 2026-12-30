<?php

namespace App\Http\Controllers;

use App\Models\ShiftHandover;
use App\Services\Payments\MachineChargeGuard;
use App\Services\Shifts\ShiftHandoverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Entrega de turno del anfitrión. Al entrar no puede trabajar hasta recibir
 * el turno (EnsureShiftReceived); al salir, "Salir" lo trae a entregarlo.
 * Se cuentan en blanco los productos y el efectivo; al entregar, además, se
 * revisan los cobros de la máquina del turno. Lo que no cuadre hay que
 * arreglarlo o explicarlo para poder cerrar, y queda para el administrador.
 */
class ShiftHandoverController extends Controller
{
    public function __construct(private ShiftHandoverService $handovers, private MachineChargeGuard $machine) {}

    public function receive(): View
    {
        return $this->form('recibir');
    }

    public function deliver(Request $request): View|RedirectResponse
    {
        $log = $request->user()->openShiftLog();
        if ($log && $request->user()->isRecepcion() && $this->handovers->owesEntryCount($log->id)) {
            return redirect()->route('shift.receive')->with('status', 'Dejaste pendiente el conteo de entrada: hazlo ahora y después entrega el turno.');
        }
        $this->markDelivering($request);

        return $this->form('entregar');
    }

    /** La pantalla de entrega sigue abierta (cada minuto): mientras cuadra, el turno no se cierra solo. */
    public function delivering(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->markDelivering($request);

        return response()->json(['ok' => true]);
    }

    private function markDelivering(Request $request): void
    {
        if ($log = $request->user()?->openShiftLog()) {
            \App\Services\Booking\ShiftAutoCloser::markDelivering($log);
        }
    }

    private function form(string $kind): View
    {
        // Al recibir: en qué estado quedan los Playrooms y lo que dejó el turno anterior.
        $round = $kind === 'recibir' ? $this->roundData() : [];

        return view('shifts.handover', [
            'kind' => $kind,
            'products' => $this->handovers->countableProducts(),
            'countCash' => ShiftHandoverService::cashReady(),
            'locked' => $this->handovers->lockedCount(request()->user(), $kind),
            'recounting' => ! request()->user()->isAdministrador() && $this->handovers->attempts(request()->user(), $kind)->count() === 1,
            'deposited' => $kind === 'entregar' ? $this->depositedThisShift() : 0,
        ] + $round);
    }

    /** Egresos ya anotados en Caja durante este turno, para no anotar dos veces el mismo depósito. */
    private function depositedThisShift(): int
    {
        $log = request()->user()?->openShiftLog();

        return $log ? (int) \App\Models\CashMovement::where('type', 'egreso')->where('created_at', '>=', $log->started_at)->sum('amount') : 0;
    }

    /** @return array{roomStates: ?array, previous: ?array, openNotes: \Illuminate\Support\Collection} */
    private function roundData(): array
    {
        $service = app(\App\Services\Shifts\ShiftRoundService::class);
        try {
            return ['roomStates' => $service->roomStates(), 'previous' => $service->previousShift(auth()->user()), 'openNotes' => $service->openNotes()];
        } catch (\Illuminate\Database\QueryException) {
            return ['roomStates' => null, 'previous' => null, 'openNotes' => collect()];
        }
    }

    /**
     * Hay gente en la entrada: atiende primero y cuenta después (queda el aviso arriba).
     * Queda anotado, y ese turno no se puede cerrar sin hacer antes el conteo.
     */
    public function later(Request $request): RedirectResponse
    {
        $log = $request->user()->openShiftLog();
        abort_unless($log, 404);
        $request->session()->put('shift_receive_later', $log->id);
        if (! $this->handovers->postponedAt($log->id)) {
            \App\Models\AuditLog::record($request->user()->id, ShiftHandoverService::POSTPONED, 'StaffShiftLog', $log->id, null, ['aviso' => 'descuadres de cierre bajo su responsabilidad']);
        }

        return redirect()->route($request->user()->homeRoute())
            ->with('status', 'Atiende y vuelve a contar apenas puedas ("Recibir turno ahora", arriba). Mientras no cuentes, los descuadres del cierre son tu responsabilidad.');
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, ['recibir', 'entregar'], true), 404);

        $countCash = ShiftHandoverService::cashReady();
        $validated = $request->validate([
            'counts' => ['array'],
            'counts.*' => ['required', 'integer', 'min:0'],
            'cash' => [$countCash ? 'required' : 'nullable', 'integer', 'min:0'],
            'deposit' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'explain' => ['array'],
            'explain.*' => ['nullable', 'string', 'max:500'],
        ], [
            'counts.*.required' => 'Falta contar un producto (si no hay, pon 0).',
            'cash.required' => 'Falta contar el efectivo de la caja (si no hay, pon 0).',
        ]);

        // Al entregar se revisan los cobros de la máquina de todo el turno.
        $machine = null;
        if ($kind === 'entregar') {
            $this->markDelivering($request);
            $log = $request->user()->openShiftLog();
            $from = $log?->started_at ?? ShiftHandover::where('user_id', $request->user()->id)->where('kind', 'recibir')->latest('id')->first()?->created_at ?? now()->subHours(12);
            $from = $from->max(MachineChargeGuard::since());
            $machine = $this->machine->check($from, now());
        }

        $handover = $this->handovers->record(
            $request->user(),
            $kind,
            array_map('intval', $validated['counts'] ?? []),
            $validated['notes'] ?? null,
            $countCash ? (int) $validated['cash'] : null,
            $validated['explain'] ?? [],
            $machine,
            (int) ($validated['deposit'] ?? 0),
        );

        // Queda guardado con qué Playrooms recibió el turno, y al entregar cuánto de la ronda hizo.
        $this->recordRound($request, $kind, $handover);

        if ($kind === 'recibir') {
            $request->session()->forget('shift_receive_later');
            if (ShiftHandoverService::cashReady() && ($log = $handover->staff_shift_log_id) && ($at = $this->handovers->postponedAt($log))) {
                $handover->update(['details' => array_merge((array) $handover->details, ['postergado' => $at->toIso8601String()])]);
            }
        }

        $summary = $handover->has_differences
            ? 'Quedó registrado con diferencias y tu explicación; se avisó al administrador.'
            : 'Todo cuadró.';
        if ($machine['error'] ?? false) {
            $summary .= ' No se pudo revisar la máquina (Mercado Pago no respondió).';
        }

        if ($kind === 'entregar') {
            $request->user()->openShiftLog()?->update(['ended_at' => now()]);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Turno entregado. '.$summary);
        }

        return redirect()->route($request->user()->homeRoute())->with('status', 'Turno recibido. '.$summary);
    }

    private function recordRound(Request $request, string $kind, ShiftHandover $handover): void
    {
        try {
            $service = app(\App\Services\Shifts\ShiftRoundService::class);
            $extra = [];
            if ($kind === 'recibir') {
                $states = $service->roomStates();
                $extra['playrooms'] = collect($states)->map(fn ($rooms) => $rooms->pluck('name')->values()->all())->all();
                $extra['playrooms_confirmados'] = $request->boolean('rooms_confirmed');
            } elseif ($log = $request->user()->openShiftLog()) {
                $free = $service->roomStates();
                $listas = $free['ready']->merge($free['failure']);
                $extra['ronda'] = [
                    'revisadas' => \App\Models\RoomInspection::where('created_at', '>=', $log->started_at)->distinct()->count('room_id'),
                    'listas' => $listas->count(),
                ];
            }
            if ($extra) {
                $handover->update(['details' => array_merge((array) $handover->details, $extra)]);
            }
        } catch (\Illuminate\Database\QueryException) {
        }
    }

    /** Desde aquí se marcan los turnos cerrados sin entregar (antes no se cerraba la sesión). */
    private const UNDELIVERED_SINCE = '2026-12-09 21:00:00 America/Santiago';

    public function index(): View
    {
        // Turnos de recepción que se cerraron solos (o los cerró un administrador)
        // sin que el anfitrión los entregara: nadie contó al salir.
        $delivered = ShiftHandover::where('kind', 'entregar')->whereNotNull('staff_shift_log_id')->select('staff_shift_log_id');
        $undelivered = \App\Models\StaffShiftLog::with('user')->whereNotNull('user_id')->whereNotNull('ended_at')
            ->where('ended_at', '>=', max(now()->subDays(30), \Illuminate\Support\Carbon::parse(self::UNDELIVERED_SINCE)))->whereNotIn('id', $delivered)
            ->latest('ended_at')->limit(30)->get();

        $handovers = ShiftHandover::with(['user', 'items'])->latest()->limit(80)->get();

        return view('cash.shifts', [
            'handovers' => $handovers,
            'ownShift' => $this->handovers->ownShiftDifferences($handovers),
            'undelivered' => $undelivered,
        ]);
    }

    public function review(Request $request, ShiftHandover $handover): RedirectResponse
    {
        $handover->update(['reviewed_at' => now(), 'reviewed_by' => $request->user()->id]);

        return back()->with('status', 'Marcada como revisada.');
    }
}
