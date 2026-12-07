<?php

namespace App\Http\Controllers;

use App\Models\RoomCleaning;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Rendimiento del aseo: cuántas habitaciones se limpiaron y cuánto tardaron,
 * por categoría, por mucama y por día. Sale de los aseos que las mucamas
 * empiezan y terminan en su panel (RoomCleaning).
 */
class AseoPerformanceController extends Controller
{
    public function index(Request $request): View
    {
        $tz = 'America/Santiago';
        $today = now($tz)->startOfDay();
        $period = in_array($request->query('periodo'), ['hoy', 'semana', 'mes', 'todo'], true) ? $request->query('periodo') : 'semana';

        $from = match ($period) {
            'hoy' => $today->copy(),
            'semana' => $today->copy()->startOfWeek(),
            'mes' => $today->copy()->startOfMonth(),
            default => Carbon::create(2020, 1, 1, 0, 0, 0, $tz),
        };
        $to = now($tz)->endOfDay();

        $all = RoomCleaning::with(['room.category', 'staff'])
            ->where('started_at', '>=', $from)->where('started_at', '<=', $to)
            ->get();

        $done = $all->filter(fn (RoomCleaning $c) => $c->finished_at)->values();
        $mins = fn (Collection $rows) => $rows->map(fn (RoomCleaning $c) => $c->minutes())->filter(fn ($m) => $m !== null);
        $avg = fn (Collection $m) => $m->isEmpty() ? null : (int) round($m->avg());

        $summarize = function (Collection $rows) use ($mins, $avg) {
            $m = $mins($rows);

            return ['count' => $rows->count(), 'avg' => $avg($m), 'min' => $m->min(), 'max' => $m->max(), 'total' => (int) $m->sum()];
        };

        $byCategory = $done->groupBy(fn (RoomCleaning $c) => $c->room?->category?->name ?? 'Sin categoría')
            ->map($summarize)->sortKeys();
        $byStaff = $done->groupBy(fn (RoomCleaning $c) => $c->staff?->name ?? 'Sin mucama')
            ->map($summarize)->sortByDesc('count');
        $byDay = $done->groupBy(fn (RoomCleaning $c) => $c->started_at->timezone($tz)->format('Y-m-d'))
            ->map($summarize)->sortKeysDesc();
        $byHour = $done->groupBy(fn (RoomCleaning $c) => (int) $c->started_at->timezone($tz)->format('G'))
            ->map(fn (Collection $rows) => $rows->count())->sortKeys();
        $slowest = $done->sortByDesc(fn (RoomCleaning $c) => $c->minutes())->take(8)->values();

        return view('aseo.performance', [
            'period' => $period,
            'from' => $from,
            'total' => $summarize($done),
            'open' => $all->count() - $done->count(),
            'byCategory' => $byCategory,
            'byStaff' => $byStaff,
            'byDay' => $byDay->take(31),
            'byHour' => $byHour,
            'slowest' => $slowest,
        ]);
    }
}
