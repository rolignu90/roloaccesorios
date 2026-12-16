{{-- KPI tile. tone: ok|warn|danger|null. Put tiles inside <div class="kpis">. --}}
@props(['label', 'value' => null, 'hint' => null, 'tone' => null, 'href' => null, 'accent' => false])
@php
    $classes = ['kpi', $tone ? 'kpi-'.$tone : null, $accent ? 'kpi-accent' : null];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class($classes) }}>
    <span class="kpi-label">{{ $label }}</span>
    <strong class="kpi-value" @if (is_scalar($value)) title="{{ $value }}" @endif>{{ $value ?? $slot }}</strong>
    @if ($hint)
        <span class="kpi-hint">{{ $hint }}</span>
    @elseif (isset($sub))
        <span class="kpi-hint">{{ $sub }}</span>
    @endif
</{{ $tag }}>
