{{-- Page title row. Usage: <x-page-header title="Ventas" subtitle="…" :back="route('…')"><x-slot:actions>…</x-slot:actions></x-page-header> --}}
@props(['title', 'subtitle' => null, 'back' => null, 'backLabel' => 'Volver'])
<header {{ $attributes->class('page-header') }}>
    <div class="page-header-title">
        @if ($back)
            <a class="page-header-back" href="{{ $back }}">← {{ $backLabel }}</a>
        @endif
        <h1>{{ $title }}</h1>
        @if ($subtitle)
            <p class="page-header-sub">{{ $subtitle }}</p>
        @endif
        {{ $slot }}
    </div>
    @isset($actions)
        <div class="actions">{{ $actions }}</div>
    @endisset
</header>
