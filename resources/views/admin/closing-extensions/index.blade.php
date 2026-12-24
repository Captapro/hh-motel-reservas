@extends('admin.layout')
@section('title', 'Horario especial')
@section('content')
    <style>
        .hint { color:#888; font-size:12px; margin-top:4px; line-height:1.4; }
        .ce-table { width:100%; border-collapse:collapse; font-size:13.5px; margin-top:10px; }
        .ce-table th, .ce-table td { padding:8px 12px; border-bottom:1px solid #333; text-align:left; }
        .ce-table th { color:#999; font-weight:500; font-size:11px; text-transform:uppercase; }
    </style>

    <h1>Horario especial</h1>
    <p class="sub">Extiende el cierre de una tarifa por una sola vez (un domingo, un feriado, un fin de semana largo). Mientras dura, recepción y el sitio de reservas aceptan estadías hasta la nueva hora; al pasar, vuelve solo el horario normal. Las estadías cortas por cierre también se corren.</p>

    <div class="card" style="margin-bottom:18px;">
        <strong>Cerrar antes (por una vez)</strong>
        <p class="hint" style="margin:6px 0 0;">Por ejemplo, Nochebuena hasta las 20:00. Recepción y el sitio no aceptan estadías en ese tramo; lo ya reservado no se cancela solo.</p>
        <form method="POST" action="{{ route('admin.closing_extensions.store') }}" style="margin-top:12px;">
            @csrf
            <input type="hidden" name="modo" value="adelanto">
            <div class="row2">
                <div>
                    <label>Cerrar desde</label>
                    <input type="datetime-local" name="from_at" value="{{ old('from_at', now()->setTime(20, 0)->format('Y-m-d\TH:i')) }}" required>
                </div>
                <div>
                    <label>Volver a abrir</label>
                    <input type="datetime-local" name="until_at" value="{{ old('until_at', now()->addDay()->setTime(10, 30)->format('Y-m-d\TH:i')) }}" required>
                </div>
            </div>
            <div style="margin-top:12px;">
                <label>Motivo (opcional)</label>
                <input type="text" name="reason" maxlength="160" placeholder="Ej.: Nochebuena">
            </div>
            <div class="actions" style="margin-top:16px;">
                <button class="btn" type="submit">Cerrar antes</button>
            </div>
        </form>
    </div>

    <div class="card" style="margin-bottom:18px;">
        <strong>Extender un cierre</strong>
        <form method="POST" action="{{ route('admin.closing_extensions.store') }}" style="margin-top:12px;">
            @csrf
            <div class="row2">
                <div>
                    <label>Tarifa</label>
                    <select name="rate_rule_id" required>
                        @foreach ($rules as $rule)
                            <option value="{{ $rule->id }}" @selected((int) old('rate_rule_id') === $rule->id)>{{ $rule->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Día del cierre normal</label>
                    <input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" required>
                    <div class="hint">El día en que la tarifa cierra normalmente (un domingo por la noche: ese domingo).</div>
                </div>
            </div>
            <div class="row2" style="margin-top:12px;">
                <div>
                    <label>Atender hasta</label>
                    <input type="datetime-local" name="until_at" value="{{ old('until_at', now()->addDay()->startOfDay()->format('Y-m-d\TH:i')) }}" required>
                    <div class="hint">Medianoche = día siguiente a las 00:00. Hasta 12 horas después del cierre normal.</div>
                </div>
                <div>
                    <label>Motivo (opcional)</label>
                    <input type="text" name="reason" maxlength="160" value="{{ old('reason') }}" placeholder="Ej.: atender hasta medianoche">
                </div>
            </div>
            @if ($errors->any())
                <p style="color:#ff8a8a; margin-top:10px;">{{ $errors->first() }}</p>
            @endif
            <div class="actions" style="margin-top:16px;">
                <button class="btn" type="submit">Extender cierre</button>
            </div>
        </form>
    </div>

    <div class="card" style="margin-bottom:18px;">
        <strong>Cobrar otra tarifa por un horario</strong>
        <p class="hint" style="margin:6px 0 0;">Por ejemplo, cobrar HOT un lunes. Las estadías que arranquen dentro de ese horario se cobran con los precios de esa tarifa. Lo ya reservado no cambia.</p>
        <form method="POST" action="{{ route('admin.closing_extensions.store') }}" style="margin-top:12px;">
            @csrf
            <input type="hidden" name="modo" value="tarifa">
            <div class="row2">
                <div>
                    <label>Tarifa a cobrar</label>
                    <select name="rate_rule_id" required>
                        @foreach ($rules as $rule)
                            <option value="{{ $rule->id }}" @selected((int) old('rate_rule_id', $rule->name === 'HOT' ? $rule->id : 0) === $rule->id)>{{ $rule->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Motivo (opcional)</label>
                    <input type="text" name="reason" maxlength="160" value="{{ old('reason') }}" placeholder="Ej.: puente festivo">
                </div>
            </div>
            <div class="row2" style="margin-top:12px;">
                <div>
                    <label>Desde</label>
                    <input type="datetime-local" name="from_at" value="{{ old('from_at', now()->setTime(10, 30)->format('Y-m-d\TH:i')) }}" required>
                </div>
                <div>
                    <label>Hasta</label>
                    <input type="datetime-local" name="until_at" value="{{ old('until_at', now()->addDays(2)->setTime(3, 0)->format('Y-m-d\TH:i')) }}" required>
                    <div class="hint">Hasta 72 horas seguidas (sirve para feriados).</div>
                </div>
            </div>
            <div class="actions" style="margin-top:16px;">
                <button class="btn" type="submit">Cobrar esta tarifa</button>
            </div>
        </form>
    </div>

    <div class="card" style="margin-bottom:18px;">
        <strong>Extensiones vigentes y próximas</strong>
        @if ($upcoming->isEmpty())
            <p class="sub" style="margin-top:10px;">No hay ninguna: rige el horario normal.</p>
        @else
            <table class="ce-table">
                <thead><tr><th>Tarifa</th><th>Qué hace</th><th>Desde</th><th>Hasta</th><th>Motivo</th><th></th></tr></thead>
                <tbody>
                    @foreach ($upcoming as $ext)
                        <tr>
                            <td>{{ $ext->kind === 'adelanto' ? 'Todas' : $ext->rateRule?->name }}</td>
                            <td>{{ ['tarifa' => 'Cobra esta tarifa', 'adelanto' => 'Cierra antes'][$ext->kind] ?? 'Extiende el cierre' }}</td>
                            <td>{{ $ext->from_at->format('d-m H:i') }}</td>
                            <td><strong>{{ $ext->until_at->format('d-m H:i') }}</strong></td>
                            <td>{{ $ext->reason }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.closing_extensions.destroy', $ext) }}" onsubmit="return confirm('¿Quitar esta extensión? Vuelve el cierre normal.')">
                                    @csrf @method('DELETE')
                                    <button class="btn" type="submit">Quitar</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($recent->isNotEmpty())
        <div class="card">
            <strong>Últimas ya cumplidas</strong>
            <table class="ce-table">
                <tbody>
                    @foreach ($recent as $ext)
                        <tr><td>{{ $ext->rateRule?->name }}</td><td>{{ $ext->from_at->format('d-m H:i') }} → {{ $ext->until_at->format('d-m H:i') }}</td><td>{{ $ext->reason }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
