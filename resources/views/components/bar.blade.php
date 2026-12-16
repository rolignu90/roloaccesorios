{{-- Progress bar. tone: ok|warn|danger|accent|null --}}
@props(['value' => 0, 'max' => 100, 'tone' => null, 'label' => null])
@php $pct = $max > 0 ? max(0, min(100, ((float) $value / (float) $max) * 100)) : 0; @endphp
<div {{ $attributes->class(['bar', $tone ? 'bar-'.$tone : null]) }} role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($pct) }}" @if ($label) aria-label="{{ $label }}" @endif>
    <span style="width: {{ number_format($pct, 1, '.', '') }}%"></span>
</div>
