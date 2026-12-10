<?php

namespace App\Http\Controllers;

use App\Services\Booking\AseoReportService;
use Carbon\Carbon;
use Illuminate\View\View;

class DailyAseoController extends Controller
{
    /** Cuántos días hacia atrás se buscan aseos que quedaron sin hacer. */
    public const CARRY_DAYS = 7;

    public function show(AseoReportService $reports, ?string $date = null): View
    {
        $day = $date ? Carbon::parse($date, 'America/Santiago')->startOfDay() : now('America/Santiago')->startOfDay();

        // Se mira una semana hacia atrás para sumar los aseos que quedaron sin hacer de días
        // anteriores: los que seguían sucios al empezar este día (se limpiaron hoy o siguen
        // pendientes). Uno que el Playroom volvió a usarse antes de este día ya no se arrastra.
        $all = $reports->rowsBetween($day->copy()->subDays(self::CARRY_DAYS), $day->copy()->endOfDay());
        $todayRows = $all->filter(fn (array $row) => $row['checkout_at']->gte($day))->values();
        $carried = $all->filter(fn (array $row) => $row['checkout_at']->lt($day) && (
            ($row['ready_at'] && $row['ready_at']->gte($day))
            || ($row['pending'] && (! $row['next_checkout_at'] || $row['next_checkout_at']->gte($day)))
        ))->map(fn (array $row) => $row + ['carried' => true])->values();
        $rows = $carried->concat($todayRows)->values();

        // Carga de ropa de cama — solo categorías con cama (GO son cápsulas
        // sin cama, no generan sábanas que lavar). Un checkout = un juego de
        // ropa de cama a reponer. Se agrupa por habitación puntual (no solo
        // por categoría) para que la carga siempre quede trazable a una
        // habitación concreta — si dos PLUS salieron hoy, hay que saber
        // cuáles, no solo que fueron "2 PLUS".
        $linenRows = $reports->linenRows($todayRows);
        $linenByRoom = $linenRows->groupBy(fn (array $row) => $row['room']->id)
            ->map(fn ($group) => [
                'room' => $group->first()['room'],
                'count' => $group->count(),
            ])
            ->sortBy(fn ($entry) => $entry['room']->name)
            ->values();

        return view('aseo.daily', [
            'day' => $day,
            'rows' => $rows,
            'todayRows' => $todayRows,
            'carried' => $carried,
            'linenTotal' => $linenRows->count(),
            'linenByRoom' => $linenByRoom,
            'pieces' => $reports->piecesByRoom($todayRows),
        ]);
    }
}
