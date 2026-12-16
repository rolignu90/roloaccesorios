{{-- Empty state. With :colspan it renders a table row. --}}
@props(['title' => 'Sin resultados', 'colspan' => null])
@if ($colspan)
    <tr><td class="empty" colspan="{{ $colspan }}"><strong>{{ $title }}</strong>{{ $slot }}</td></tr>
@else
    <div {{ $attributes->class('empty') }}><strong>{{ $title }}</strong>{{ $slot }}</div>
@endif
