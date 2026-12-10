<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\RoomInspection;
use App\Models\Staff;
use App\Models\StaffShiftLog;
use App\Services\Booking\AseoHistoryService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Operaciones → Control de aseo: registro de todos los aseos, historial de
 * cada Playroom y ficha de cada mucama. Todo sale de AseoHistoryService.
 */
class AseoControlController extends Controller
{
    private const TZ = 'America/Santiago';

    public const PERIODS = ['hoy' => 'Hoy', '7d' => '7 días', '30d' => '30 días', '90d' => '90 días'];

    public function __construct(private AseoHistoryService $history) {}

    /** Registro: todos los aseos y salidas del período, con filtros. */
    public function log(Request $request): View|StreamedResponse
    {
        [$from, $to, $period] = $this->period($request, '7d');
        $roomId = $request->integer('playroom') ?: null;
        $staffId = $request->integer('mucama') ?: null;
        $rows = $this->history->rows($from, $to, $roomId, $staffId);
        if ($request->query('solo') === 'sin_registro') {
            $rows = $rows->where('no_record', true)->values();
        } elseif ($request->query('solo') === 'lentos') {
            $rows = $rows->where('slow', true)->values();
        }

        if ($request->query('formato') === 'csv') {
            return $this->csv($rows, 'aseos-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv');
        }

        return view('aseo.control-log', [
            'rows' => $rows, 'summary' => $this->history->summary($rows),
            'from' => $from, 'to' => $to, 'period' => $period,
            'rooms' => $this->roomsList(), 'staff' => Staff::whereRaw('lower(trim(role)) = ?', ['mucama'])->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    /** Por Playroom: una fila por Playroom con sus cifras del período. */
    public function rooms(Request $request): View
    {
        [$from, $to, $period] = $this->period($request, '30d');
        $rows = $this->history->rows($from, $to)->groupBy(fn (array $r) => $r['room']->id);
        $rooms = $this->roomsList()->load('latestInspection');

        $entries = $rooms->map(function (Room $room) use ($rows) {
            $own = $rows->get($room->id) ?? collect();
            $top = $own->filter(fn (array $r) => $r['cleaning'])->countBy('staff_name')->sortDesc();

            return [
                'room' => $room,
                'summary' => $this->history->summary($own),
                'last' => $own->first(fn (array $r) => $r['staff_name']),
                'top_staff' => $top->keys()->first(),
                'top_count' => $top->first(),
                'maintenance' => (bool) $room->latestInspection?->hasPendingFailure(),
            ];
        });

        return view('aseo.control-rooms', ['entries' => $entries, 'from' => $from, 'to' => $to, 'period' => $period, 'averages' => $this->history->categoryAverages()]);
    }

    /** Historial de un Playroom: cada salida con su aseo, más las inspecciones y fallas. */
    public function room(Request $request, Room $room): View|StreamedResponse
    {
        [$from, $to, $period] = $this->period($request, '30d');
        $rows = $this->history->rows($from, $to, $room->id);
        if ($request->query('formato') === 'csv') {
            return $this->csv($rows, 'aseos-'.str($room->name)->slug().'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv');
        }

        $inspections = RoomInspection::where('room_id', $room->id)->whereBetween('created_at', [$from, $to])->latest()->get();
        // Línea de tiempo: aseos e inspecciones juntos, del más nuevo al más antiguo.
        $timeline = $rows->map(fn (array $r) => ['type' => 'aseo', 'at' => $r['at'], 'row' => $r])
            ->concat($inspections->map(fn (RoomInspection $i) => ['type' => 'inspeccion', 'at' => $i->created_at, 'inspection' => $i]))
            ->sortByDesc(fn (array $e) => $e['at']->timestamp)->values();

        $byStaff = $rows->filter(fn (array $r) => $r['cleaning'])->groupBy('staff_name')
            ->map(fn (Collection $g) => ['count' => $g->count(), 'avg' => ($t = $g->pluck('valid_minutes')->filter(fn ($m) => $m !== null))->isEmpty() ? null : (int) round($t->avg())])
            ->sortByDesc('count');

        return view('aseo.control-room', [
            'room' => $room->load('category', 'latestInspection'), 'timeline' => $timeline, 'summary' => $this->history->summary($rows),
            'byStaff' => $byStaff, 'categoryAvg' => $this->history->categoryAverages()[$room->room_category_id] ?? null,
            'from' => $from, 'to' => $to, 'period' => $period, 'rooms' => $this->roomsList(),
        ]);
    }

    /** Por mucama: una fila por integrante con sus cifras del período. */
    public function staff(Request $request): View
    {
        [$from, $to, $period] = $this->period($request, '30d');
        $rows = $this->history->rows($from, $to)->filter(fn (array $r) => $r['cleaning']);
        $shift = $this->shiftMinutes($from, $to);
        $entries = Staff::whereRaw('lower(trim(role)) = ?', ['mucama'])->orderByDesc('is_active')->orderBy('name')->get()
            ->map(fn (Staff $s) => ['staff' => $s] + $this->staffStats($rows->filter(fn (array $r) => (int) $r['cleaning']->staff_id === $s->id), (int) ($shift[$s->id] ?? 0)))
            ->filter(fn (array $e) => $e['staff']->is_active || $e['count'] > 0)->values();

        return view('aseo.control-staff', ['entries' => $entries, 'from' => $from, 'to' => $to, 'period' => $period]);
    }

    /** Ficha de una mucama: sus cifras, en qué Playrooms trabaja y cada aseo. */
    public function staffShow(Request $request, Staff $staff): View
    {
        [$from, $to, $period] = $this->period($request, '30d');
        $rows = $this->history->rows($from, $to, null, $staff->id);
        $stats = $this->staffStats($rows, (int) ($this->shiftMinutes($from, $to)[$staff->id] ?? 0));
        $byRoom = $rows->groupBy(fn (array $r) => $r['room']->name)
            ->map(fn (Collection $g) => [
                'room' => $g->first()['room'], 'count' => $g->count(),
                'avg' => ($t = $g->pluck('valid_minutes')->filter(fn ($m) => $m !== null))->isEmpty() ? null : (int) round($t->avg()),
                'category_avg' => $g->first()['category_avg'],
            ])->sortByDesc('count');
        $byWeekday = $rows->countBy(fn (array $r) => (int) $r['cleaning']->started_at->timezone(self::TZ)->isoWeekday());
        $byHour = $rows->countBy(fn (array $r) => (int) $r['cleaning']->started_at->timezone(self::TZ)->format('G'))->sortKeys();

        return view('aseo.control-staff-show', [
            'staff' => $staff, 'rows' => $rows, 'stats' => $stats, 'byRoom' => $byRoom, 'byWeekday' => $byWeekday, 'byHour' => $byHour,
            'from' => $from, 'to' => $to, 'period' => $period,
        ]);
    }

    /** Cifras de una mucama a partir de sus filas (todas con aseo escaneado). */
    private function staffStats(Collection $rows, int $shiftMinutes): array
    {
        $timed = $rows->filter(fn (array $r) => $r['valid_minutes'] !== null);
        $actual = $timed->sum('valid_minutes');
        $expected = $timed->sum(fn (array $r) => $r['category_avg'] ?? $r['valid_minutes']);
        $waits = $rows->pluck('wait')->filter(fn ($w) => $w !== null && $w >= 0);

        return [
            'count' => $rows->count(),
            'rooms' => $rows->pluck('room.id')->unique()->count(),
            'avg' => $timed->isEmpty() ? null : (int) round($timed->avg('valid_minutes')),
            // Más de 100 % = más rápida que el promedio del equipo en el mismo tipo de Playroom.
            'efficiency' => $timed->count() >= AseoPerformanceController::MIN_FOR_EFFICIENCY && $actual > 0 ? (int) round($expected / $actual * 100) : null,
            'slow' => $rows->where('slow', true)->count(),
            'forgotten' => $rows->where('forgotten', true)->count() + $rows->where('open', true)->count(),
            'with_photos' => $rows->filter(fn (array $r) => $r['photos'] > 0)->count(),
            'with_notes' => $rows->filter(fn (array $r) => filled($r['notes']))->count(),
            'avg_wait' => $waits->isEmpty() ? null : (int) round($waits->avg()),
            'shift_minutes' => $shiftMinutes,
            'cleaning_share' => $shiftMinutes > 0 ? min(100, (int) round($actual / $shiftMinutes * 100)) : null,
            'last' => data_get($rows->first(), 'cleaning.started_at'),
        ];
    }

    private function shiftMinutes(Carbon $from, Carbon $to): Collection
    {
        return StaffShiftLog::whereNotNull('staff_id')->whereBetween('started_at', [$from, $to])->get()
            ->groupBy('staff_id')->map(fn (Collection $logs) => $logs->sum(fn (StaffShiftLog $l) => $l->durationMinutes()));
    }

    private function roomsList(): Collection
    {
        return Room::with('category')->get()
            ->sortBy(fn (Room $r) => sprintf('%03d-%s', $r->category?->display_order ?? 999, $r->name), SORT_NATURAL)->values();
    }

    /** Período: atajo (?periodo=7d) o fechas (?desde=…&hasta=…), en hora de Chile. */
    private function period(Request $request, string $default): array
    {
        $today = now(self::TZ)->startOfDay();
        $desde = $request->query('desde');
        $hasta = $request->query('hasta');
        if ($this->isDate($desde) || $this->isDate($hasta)) {
            $from = $this->isDate($desde) ? Carbon::parse($desde, self::TZ)->startOfDay() : $today->copy()->subDays(6);
            $to = $this->isDate($hasta) ? Carbon::parse($hasta, self::TZ)->endOfDay() : now(self::TZ)->endOfDay();
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }

            return [$from, $to, 'rango'];
        }
        $period = array_key_exists((string) $request->query('periodo'), self::PERIODS) ? (string) $request->query('periodo') : $default;
        $from = match ($period) {
            'hoy' => $today->copy(),
            '7d' => $today->copy()->subDays(6),
            '30d' => $today->copy()->subDays(29),
            default => $today->copy()->subDays(89),
        };

        return [$from, now(self::TZ)->endOfDay(), $period];
    }

    private function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
    }

    private function csv(Collection $rows, string $name): StreamedResponse
    {
        $tz = self::TZ;
        $fmt = fn (?Carbon $d) => $d?->timezone($tz)->format('d/m/Y H:i') ?? '';
        // Neutraliza fórmulas en Excel (texto que empieza con = + - @).
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v;

        return response()->streamDownload(function () use ($rows, $fmt, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Playroom', 'Reserva', 'Salida', 'Mucama', 'Registro', 'Inicio aseo', 'Fin aseo', 'Minutos', 'Promedio categoría', 'Espera desde salida (min)', 'Listo por', 'Listo a las', 'Estado', 'Fotos', 'Notas'], ';');
            foreach ($rows as $r) {
                $estado = match (true) {
                    $r['open'] => 'Aseo abierto',
                    $r['pending'] => 'Pendiente de listo',
                    $r['no_record'] => 'Sin registro de mucama',
                    $r['forgotten'] => 'Aseo olvidado abierto',
                    $r['slow'] => 'Lento',
                    default => 'OK',
                };
                fputcsv($out, array_map($safe, [
                    $r['room']->name, $r['booking']?->code ?? 'Sin salida', $fmt($r['checkout_at']), $r['staff_name'] ?? '',
                    $r['source'] === 'qr' ? 'QR mucama' : ($r['source'] === 'recepcion' ? 'Recepción' : ''),
                    $fmt($r['cleaning']?->started_at), $fmt($r['cleaning']?->finished_at), $r['minutes'] ?? '', $r['category_avg'] ?? '',
                    $r['wait'] ?? '', $r['ready_by'] ?? '', $fmt($r['ready_at']), $estado, $r['photos'], (string) $r['notes'],
                ]), ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
