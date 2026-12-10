{{-- Atajos de período + rango de fechas. Recibe $routeName, $routeParams (opcional), $period, $from, $to. --}}
@php $keep = request()->except(['periodo', 'desde', 'hasta', 'formato']); $params = $routeParams ?? []; @endphp
<div class="period-tabs">
    @foreach (\App\Http\Controllers\AseoControlController::PERIODS as $key => $label)
        <a href="{{ route($routeName, $params + $keep + ['periodo' => $key]) }}" class="{{ $period === $key ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
</div>
<form class="filters" method="GET" action="{{ route($routeName, $params) }}">
    @foreach ($keep as $k => $v)
        @if (is_scalar($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
    @endforeach
    <input type="date" name="desde" value="{{ $from->format('Y-m-d') }}">
    <span class="muted">a</span>
    <input type="date" name="hasta" value="{{ $to->format('Y-m-d') }}">
    <button type="submit">Ver</button>
</form>
