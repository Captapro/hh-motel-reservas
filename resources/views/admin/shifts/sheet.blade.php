@extends('admin.layout')
@section('title', 'Planilla semanal')
@section('content')
    <style>
        .sheet-nav { display:flex; align-items:center; gap:12px; margin-bottom:14px; flex-wrap:wrap; }
        .sheet-nav a.navbtn { background:#fff; border:1px solid #d1d5db; color:#374151; text-decoration:none; padding:8px 14px; border-radius:7px; font-size:13px; }
        .sheet-nav a.navbtn:hover { border-color:#ff7918; color:#ff7918; }
        table.sheet { width:100%; border-collapse:collapse; font-size:13.5px; }
        table.sheet th { text-align:left; color:#6b7280; font-size:11px; text-transform:uppercase; padding:6px 6px; border-bottom:2px solid #e5e7eb; white-space:nowrap; }
        table.sheet td { padding:5px 6px; border-bottom:1px solid #eef0f2; vertical-align:middle; }
        table.sheet tr.role td { background:#f3f4f6; font-weight:700; color:#374151; font-size:12px; text-transform:uppercase; }
        table.sheet input.cell { width:100%; min-width:112px; margin:0; padding:7px 8px; border:1px solid #d1d5db; border-radius:6px; font-size:13px; font-family:ui-monospace,monospace; }
        table.sheet input.cell:focus { border-color:#ff7918; outline:none; }
        table.sheet input.cell.filled { background:#fff7ef; border-color:#ffcf9f; }
        table.sheet input.cell.bad { background:#fef2f2; border-color:#f87171; }
        .num { text-align:right; font-family:ui-monospace,monospace; white-space:nowrap; }
        .over { color:#b91c1c; font-weight:700; }
        .ok { color:#15803d; }
        .chips { display:flex; gap:6px; flex-wrap:wrap; margin:6px 0 0; }
        .chips button { margin:0; width:auto; padding:4px 10px; border-radius:20px; border:1px solid #d1d5db; background:#fff; color:#374151; font-size:12.5px; cursor:pointer; font-family:ui-monospace,monospace; }
        .chips button:hover { border-color:#ff7918; color:#ff7918; }
        .actions { display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-top:14px; }
        .actions .btn, .actions button.ghost { margin:0; width:auto; }
        button.ghost { background:#fff; border:1px solid #d1d5db; color:#374151; padding:9px 14px; border-radius:7px; cursor:pointer; font-size:13.5px; }
    </style>

    <h1>Planilla semanal</h1>
    <p class="sub">Escribe el horario de cada persona en su día, por ejemplo <strong>10:30-19:30</strong>; si trabaja dos tramos, sepáralos con coma (<strong>08:00-12:00, 18:00-22:00</strong>). Un horario que pasa de medianoche, como <strong>22:30-08:30</strong>, se entiende solo. Celda vacía = día libre. <a class="link" href="{{ route('admin.shifts.index', ['date' => $weekStart->toDateString()]) }}">← Ver calendario</a></p>

    @if (session('status'))<div class="card" style="border-left:4px solid #16a34a;">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="card" style="border-left:4px solid #dc2626;">{{ $errors->first() }}</div>@endif

    <div class="sheet-nav">
        <a class="navbtn" href="{{ route('admin.shifts.sheet', ['date' => $prevWeek]) }}">← Semana anterior</a>
        <strong>Semana del {{ $weekStart->locale('es')->isoFormat('D [de] MMMM') }} al {{ $weekEnd->locale('es')->isoFormat('D [de] MMMM') }}</strong>
        <a class="navbtn" href="{{ route('admin.shifts.sheet', ['date' => $nextWeek]) }}">Semana siguiente →</a>
    </div>

    <form method="POST" action="{{ route('admin.shifts.sheet.save') }}" id="sheet-form">
        @csrf
        <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
        <div class="card" style="overflow-x:auto;">
            <table class="sheet">
                <thead>
                    <tr>
                        <th>Persona</th>
                        @foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $i => $label)
                            <th>{{ $label }} {{ $weekStart->copy()->addDays($i)->format('j') }}</th>
                        @endforeach
                        <th class="num">Semana</th>
                        <th class="num">Legal sem.</th>
                        <th class="num">{{ $monthLabel }}</th>
                        <th class="num">Legal mes</th>
                    </tr>
                </thead>
                <tbody>
                @foreach ($staffByRole as $role => $people)
                    <tr class="role"><td colspan="12">{{ $role }}</td></tr>
                    @foreach ($people as $person)
                        <tr data-staff="{{ $person->id }}" data-outside="{{ $outsideWeek[$person->id] ?? 0 }}" data-legal-week="{{ $person->legal_hours_per_week }}" data-legal-month="{{ $person->legal_hours_per_week !== null ? round($person->legal_hours_per_week / 7 * $daysInMonth, 1) : '' }}">
                            <td style="white-space:nowrap; font-weight:600;">{{ $person->name }}</td>
                            @for ($i = 0; $i < 7; $i++)
                                <td><input class="cell" type="text" name="cells[{{ $person->id }}][{{ $i }}]" value="{{ old('cells.'.$person->id.'.'.$i, $cells[$person->id][$i] ?? '') }}" list="usual-hours" autocomplete="off" inputmode="text"></td>
                            @endfor
                            <td class="num week-hours">0</td>
                            <td class="num">{{ $person->legal_hours_per_week ?? '—' }}</td>
                            <td class="num month-hours">0</td>
                            <td class="num">{{ $person->legal_hours_per_week !== null ? round($person->legal_hours_per_week / 7 * $daysInMonth, 1) : '—' }}</td>
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
            <datalist id="usual-hours">@foreach ($suggestions as $range)<option value="{{ $range }}">@endforeach</datalist>

            @if ($suggestions->isNotEmpty())
                <div style="margin-top:12px; font-size:12.5px; color:#6b7280;">Horarios más usados (toca uno y luego una celda para pegarlo; o escribe):</div>
                <div class="chips" id="chips">@foreach ($suggestions as $range)<button type="button" data-range="{{ $range }}">{{ $range }}</button>@endforeach</div>
            @endif
            <p style="margin:12px 0 0; font-size:12.5px; color:#6b7280; line-height:1.5;">«Semana» y «{{ $monthLabel }}» son las horas planificadas (el mes cuenta todas sus semanas). En rojo, lo que pasa de las horas legales: es hora extra. Las horas legales de cada persona se cambian en Personal.</p>
        </div>

        <div class="actions">
            <button class="btn" type="submit">Guardar semana</button>
            <button class="ghost" type="button" id="copy-prev">Copiar la semana anterior</button>
            <button class="ghost" type="button" id="clear-all">Vaciar la planilla</button>
            <span style="color:#6b7280; font-size:12.5px;">Los cambios no se guardan hasta que aprietes «Guardar semana».</span>
        </div>
    </form>

    <script>
        (function () {
            const previous = @json($previous);
            const cells = Array.from(document.querySelectorAll('input.cell'));
            let picked = null;

            function hours(text) {
                if (!text.trim()) return { h: 0, ok: true };
                let total = 0;
                for (const part of text.split(/\s*[,;]\s*/).filter(Boolean)) {
                    const m = part.trim().match(/^(\d{1,2})(?::(\d{2}))?\s*(?:-|–|a)\s*(\d{1,2})(?::(\d{2}))?$/);
                    if (!m) return { h: 0, ok: false };
                    const s = (+m[1]) * 60 + (+(m[2] || 0)), e = (+m[3]) * 60 + (+(m[4] || 0));
                    if (+m[1] > 23 || +m[3] > 23 || (m[2] && +m[2] > 59) || (m[4] && +m[4] > 59) || s === e) return { h: 0, ok: false };
                    total += (e > s ? e - s : e + 1440 - s) / 60;
                }
                return { h: total, ok: true };
            }
            const fmt = (n) => (Math.round(n * 10) / 10).toString().replace('.', ',');

            function recalc() {
                document.querySelectorAll('tr[data-staff]').forEach((tr) => {
                    let week = 0;
                    tr.querySelectorAll('input.cell').forEach((input) => {
                        const r = hours(input.value);
                        week += r.h;
                        input.classList.toggle('bad', !r.ok);
                        input.classList.toggle('filled', r.ok && input.value.trim() !== '');
                    });
                    const month = week + parseFloat(tr.dataset.outside || 0);
                    const legalWeek = tr.dataset.legalWeek === '' ? null : parseFloat(tr.dataset.legalWeek);
                    const legalMonth = tr.dataset.legalMonth === '' ? null : parseFloat(tr.dataset.legalMonth);
                    const w = tr.querySelector('.week-hours'), m = tr.querySelector('.month-hours');
                    w.textContent = fmt(week) + ' h'; m.textContent = fmt(month) + ' h';
                    w.className = 'num week-hours ' + (legalWeek !== null && week > legalWeek ? 'over' : '');
                    m.className = 'num month-hours ' + (legalMonth !== null && month > legalMonth ? 'over' : (legalMonth !== null ? 'ok' : ''));
                });
            }

            cells.forEach((i) => i.addEventListener('input', recalc));
            document.querySelectorAll('#chips button').forEach((b) => b.addEventListener('click', () => {
                picked = b.dataset.range;
                document.querySelectorAll('#chips button').forEach((x) => x.style.borderColor = x === b ? '#ff7918' : '');
            }));
            cells.forEach((i) => i.addEventListener('focus', () => { if (picked && i.value.trim() === '') { i.value = picked; recalc(); } }));

            document.getElementById('copy-prev').addEventListener('click', () => {
                if (!confirm('¿Reemplazar lo que está escrito por la semana anterior? (No se guarda hasta que aprietes «Guardar semana».)')) return;
                cells.forEach((i) => {
                    const m = i.name.match(/cells\[(\d+)\]\[(\d)\]/);
                    i.value = (previous[m[1]] && previous[m[1]][m[2]]) || '';
                });
                recalc();
            });
            document.getElementById('clear-all').addEventListener('click', () => {
                if (!confirm('¿Vaciar toda la planilla? (No se guarda hasta que aprietes «Guardar semana».)')) return;
                cells.forEach((i) => { i.value = ''; });
                recalc();
            });
            recalc();
        })();
    </script>
@endsection
