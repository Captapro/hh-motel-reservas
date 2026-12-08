<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffShiftLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Registro de turnos reales (entrada y salida) del personal, aparte de Operaciones. */
class ShiftLogController extends Controller
{
    public function index(Request $request): View
    {
        StaffShiftLog::closeStale();

        $tz = 'America/Santiago';
        $to = $request->filled('hasta') ? Carbon::parse($request->input('hasta'), $tz)->endOfDay() : now($tz)->endOfDay();
        $from = $request->filled('desde') ? Carbon::parse($request->input('desde'), $tz)->startOfDay() : $to->copy()->subDays(6)->startOfDay();

        $logs = StaffShiftLog::with(['staff', 'user'])
            ->where(fn ($q) => $q->whereBetween('started_at', [$from, $to])->orWhereNull('ended_at'))
            ->orderByDesc('started_at')
            ->get();

        return view('admin.shift-logs.index', ['logs' => $logs, 'from' => $from, 'to' => $to]);
    }
}
