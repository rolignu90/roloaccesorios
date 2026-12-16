@extends('layouts.app')

@section('title', 'Elegir tienda')

@section('content')
<x-page-header title="¿En qué tienda está este equipo?" subtitle="Se recuerda en este navegador. Puedes cambiarla cuando quieras desde el punto de venta.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('settings.stores.index') }}">Administrar tiendas</a>
    </x-slot:actions>
</x-page-header>

@if ($stores->isEmpty())
    <div class="card">
        <x-empty title="No hay tiendas activas">
            <a class="btn mt-3" href="{{ route('settings.stores.create') }}">Crear tienda</a>
        </x-empty>
    </div>
@else
    <div class="grid-auto">
        @foreach ($stores as $store)
            @php $isCurrent = $current?->id === $store->id; @endphp
            <form method="POST" action="{{ route('store.select.store') }}" @class(['card', 'm-0', 'stack-sm', 'kpi-accent' => $isCurrent])>
                @csrf
                <input type="hidden" name="store_id" value="{{ $store->id }}">
                <input type="hidden" name="redirect" value="{{ $redirect }}">
                <div class="between">
                    <h2 class="m-0">{{ $store->name }}</h2>
                    @if ($isCurrent)<x-badge tone="accent">Actual</x-badge>@endif
                </div>
                <p class="muted m-0">{{ $store->address ?: 'Sin dirección' }}</p>
                <p class="small muted m-0">Tickets <span class="mono">{{ $store->seller?->sale_prefix ?? '—' }}</span></p>
                <button class="btn w-full {{ $isCurrent ? 'btn-secondary' : '' }}" type="submit">
                    {{ $isCurrent ? 'Tienda actual' : 'Usar esta tienda' }}
                </button>
            </form>
        @endforeach
    </div>
@endif
@endsection
