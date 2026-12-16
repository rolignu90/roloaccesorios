{{-- Money cell value. Negatives get "-" and the danger color. Use inside <td class="num">. --}}
@props(['value', 'muted' => false])
@php $amount = (float) $value; @endphp
<span {{ $attributes->class(['money', 'neg' => $amount < -0.004, 'money-muted' => $muted]) }}>{{ money($amount) }}</span>
