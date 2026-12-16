{{-- Status pill. tone: ok|warn|danger|info|neutral|accent|dark. The text carries the meaning; color only reinforces it. --}}
@props(['tone' => 'neutral', 'plain' => false])
@php $tone = $tone === 'off' ? 'danger' : ($tone ?: 'neutral'); @endphp
<span {{ $attributes->class(['badge', 'badge-'.$tone, 'badge-plain' => $plain]) }}>{{ $slot }}</span>
