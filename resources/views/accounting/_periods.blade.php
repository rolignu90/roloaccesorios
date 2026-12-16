@php
    $today = now();
    $presets = [
        'Mes actual' => [$today->copy()->startOfMonth(), $today->copy()],
        'Mes pasado' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
        'Últimos 3 meses' => [$today->copy()->subMonthsNoOverflow(2)->startOfMonth(), $today->copy()],
    ];
    $query = request()->except(['from', 'to', 'page']);
    $from = $from ?? null;
    $to = $to ?? null;
@endphp
<div class="cluster mb-3">
    <span class="eyebrow mb-0">Período</span>
    <nav class="pill-tabs mb-0" aria-label="Períodos rápidos">
        @foreach ($presets as $label => [$presetFrom, $presetTo])
            @php $active = $from && $to && $from->toDateString() === $presetFrom->toDateString() && $to->toDateString() === $presetTo->toDateString(); @endphp
            <a class="{{ $active ? 'active' : '' }}" @if ($active) aria-current="page" @endif
               title="{{ $presetFrom->format('d/m/Y') }} – {{ $presetTo->format('d/m/Y') }}"
               href="{{ url()->current().'?'.http_build_query(array_merge($query, ['from' => $presetFrom->toDateString(), 'to' => $presetTo->toDateString()])) }}">{{ $label }}</a>
        @endforeach
    </nav>
    @if ($from || $to)
        <span class="muted small tabular">{{ $from?->format('d/m/Y') ?? '…' }} – {{ $to?->format('d/m/Y') ?? 'hoy' }}</span>
    @endif
</div>
