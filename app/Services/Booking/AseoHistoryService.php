<?php

namespace App\Services\Booking;

use App\Http\Controllers\AseoPerformanceController;
use App\Models\Room;
use App\Models\RoomCleaning;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Control de aseo: une cada salida de un Playroom (check-out) con el aseo que
 * la mucama escaneó en el QR (RoomCleaning) y con quién de recepción lo dio por
 * listo. Así cada aseo queda trazable: quién lo hizo, cuándo, cuánto tardó,
 * cuánto esperó desde la salida y si se dio por listo sin registro de mucama.
 */
class AseoHistoryService
{
    /** Una mucama puede abrir el aseo un poco antes de que recepción registre la salida. */
    private const EARLY_START_MINUTES = 30;

    public function __construct(private AseoReportService $reports) {}

    /**
     * Filas del período (una por salida, más los aseos sin salida, p. ej. un repaso),
     * de la más nueva a la más antigua. Filtros opcionales por Playroom y mucama.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(Carbon $from, Carbon $to, ?int $roomId = null, ?int $staffId = null): Collection
    {
        $checkouts = $this->reports->rowsBetween($from, $to);
        if ($roomId) {
            $checkouts = $checkouts->filter(fn (array $r) => (int) $r['room']->id === $roomId)->values();
        }

        $cleanings = RoomCleaning::with(['room.category', 'staff', 'photos' => fn ($q) => $q->select('id', 'room_cleaning_id')])
            ->where('started_at', '>=', $from->copy()->subMinutes(self::EARLY_START_MINUTES))
            ->where('started_at', '<=', $to->copy()->addHours(12))
            ->when($roomId, fn ($q) => $q->where('room_id', $roomId))
            ->orderBy('started_at')->get();
        $byRoom = $cleanings->groupBy('room_id');
        $used = [];

        $users = User::whereIn('id', $checkouts->pluck('ready_by_user_id')->filter()->unique())->pluck('name', 'id');
        $averages = $this->categoryAverages();

        $rows = collect();
        foreach ($checkouts->groupBy(fn (array $r) => $r['room']->id) as $roomRows) {
            $ordered = $roomRows->sortBy('checkout_at')->values();
            foreach ($ordered as $i => $r) {
                $next = $ordered->get($i + 1)['checkout_at'] ?? null;
                $cleaning = ($byRoom->get($r['room']->id) ?? collect())->first(fn (RoomCleaning $c) => ! isset($used[$c->id])
                    && $c->started_at->gte($r['checkout_at']->copy()->subMinutes(self::EARLY_START_MINUTES))
                    && ($next === null || $c->started_at->lt($next)));
                if ($cleaning) {
                    $used[$cleaning->id] = true;
                }
                $rows->push($this->row($r['room'], $r, $cleaning, $users, $averages));
            }
        }
        // Aseos que no calzan con ninguna salida del período (repasos, o una salida anterior al rango).
        foreach ($cleanings as $cleaning) {
            if (! isset($used[$cleaning->id]) && $cleaning->started_at->between($from, $to)) {
                $rows->push($this->row($cleaning->room, null, $cleaning, $users, $averages));
            }
        }

        if ($staffId) {
            $rows = $rows->filter(fn (array $row) => (int) $row['cleaning']?->staff_id === $staffId);
        }

        return $rows->sortByDesc(fn (array $row) => $row['at']->timestamp)->values();
    }

    /** Resumen de un conjunto de filas: cifras de las tarjetas. */
    public function summary(Collection $rows): array
    {
        $exits = $rows->filter(fn (array $r) => $r['booking']);
        $timed = $rows->filter(fn (array $r) => $r['valid_minutes'] !== null);
        $waits = $rows->pluck('wait')->filter(fn ($w) => $w !== null && $w >= 0);

        return [
            'exits' => $exits->count(),
            'cleanings' => $rows->filter(fn (array $r) => $r['cleaning'])->count(),
            'no_record' => $rows->where('no_record', true)->count(),
            'pending' => $rows->where('pending', true)->count(),
            'record_rate' => $exits->count() ? (int) round($exits->filter(fn (array $r) => $r['cleaning'])->count() / $exits->count() * 100) : null,
            'avg' => $timed->isEmpty() ? null : (int) round($timed->avg('valid_minutes')),
            'avg_wait' => $waits->isEmpty() ? null : (int) round($waits->avg()),
            'slow' => $rows->where('slow', true)->count(),
        ];
    }

    /** Promedio del equipo por categoría (últimos 90 días, sin aseos olvidados abiertos). */
    public function categoryAverages(): Collection
    {
        return RoomCleaning::with('room:id,room_category_id')->whereNotNull('finished_at')
            ->where('started_at', '>=', now()->subDays(90))->get()
            ->filter(fn (RoomCleaning $c) => $c->minutes() !== null && $c->minutes() <= AseoPerformanceController::MAX_VALID_MINUTES)
            ->groupBy(fn (RoomCleaning $c) => $c->room?->room_category_id)
            ->map(fn (Collection $rows) => (int) round($rows->avg(fn (RoomCleaning $c) => $c->minutes())));
    }

    private function row(Room $room, ?array $checkout, ?RoomCleaning $cleaning, Collection $users, Collection $averages): array
    {
        $minutes = $cleaning?->minutes();
        $valid = $minutes !== null && $minutes <= AseoPerformanceController::MAX_VALID_MINUTES ? $minutes : null;
        $avg = $averages[$room->room_category_id] ?? null;
        $checkoutAt = $checkout['checkout_at'] ?? null;

        return [
            'at' => $checkoutAt ?? $cleaning->started_at,
            'room' => $room,
            'booking' => $checkout['booking'] ?? null,
            'checkout_at' => $checkoutAt,
            'cleaning' => $cleaning,
            // La mucama del QR; si no escaneó, el nombre que eligió recepción al marcar «listo».
            'staff_name' => $cleaning?->staff?->name ?? ($checkout['cleaned_by'] ?? null),
            'source' => $cleaning ? 'qr' : (($checkout['cleaned_by'] ?? null) ? 'recepcion' : null),
            'minutes' => $minutes,
            'valid_minutes' => $valid,
            'forgotten' => $minutes !== null && $valid === null,
            'open' => $cleaning && ! $cleaning->finished_at,
            'wait' => $checkoutAt && $cleaning ? (int) $checkoutAt->diffInMinutes($cleaning->started_at, false) : null,
            'ready_at' => $checkout['ready_at'] ?? null,
            'ready_by' => isset($checkout['ready_by_user_id']) ? ($users[$checkout['ready_by_user_id']] ?? null) : null,
            'pending' => (bool) ($checkout['pending'] ?? false),
            'regularized' => (bool) ($checkout['regularized'] ?? false),
            // Salida dada por lista sin que ninguna mucama escaneara el aseo.
            'no_record' => $checkout && ! $cleaning && ! ($checkout['pending'] ?? false),
            'category_avg' => $avg,
            'delta' => $valid !== null && $avg ? $valid - $avg : null,
            'slow' => $valid !== null && $avg && $valid > $avg * 1.3,
            'photos' => $cleaning ? $cleaning->photos->count() : 0,
            'notes' => $cleaning?->notes,
        ];
    }
}
