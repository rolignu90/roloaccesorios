@extends('layouts.app')

@section('title', 'Editar producto')

@section('content')
<x-page-header title="Editar producto" :subtitle="$product->code.' — '.$product->name" :back="route('inventory.products.index')" backLabel="Productos">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.products.show', $product) }}">Ver ficha</a>
        <a class="btn btn-secondary" href="{{ route('inventory.products.duplicate', $product) }}">Duplicar</a>
    </x-slot:actions>
</x-page-header>

@if ($product->family)
    @php $others = $product->family->products->where('id', '!=', $product->id); @endphp
    <x-alert tone="info">
        Este producto es la variante <strong>{{ $product->variant ?: $product->code }}</strong> de la familia
        <a href="{{ route('inventory.families.show', $product->family) }}">{{ $product->family->name }}</a>.
        @if ($product->family->sharedGroups() === [])
            Esta familia no comparte datos: lo que guardes aquí es solo de este producto.
        @else
            {{ collect($product->family->sharedGroups())->map(fn ($g) => \App\Models\ProductFamily::GROUP_LABELS[$g])->implode(', ') }}
            se aplican también a {{ $others->count() }} variante{{ $others->count() === 1 ? '' : 's' }}: {{ $others->map(fn ($p) => $p->variant ?: $p->code)->implode(', ') }}.
            Lo demás (nombre, código, estado y promociones) es solo de este producto.
        @endif
    </x-alert>
@endif

<div class="card">
    <form method="POST" action="{{ route('inventory.products.update', $product) }}">
        @csrf
        @method('PUT')
        @include('inventory.products._form', ['stockOnHand' => $stockOnHand ?? 0])
        <div class="actions">
            <button class="btn" type="submit">Actualizar</button>
            <a class="btn btn-ghost" href="{{ route('inventory.products.index') }}">Cancelar</a>
        </div>
    </form>

    <hr class="divider">
    <form method="POST" action="{{ route('inventory.products.destroy', $product) }}" class="between" onsubmit="return confirm('Si el producto tiene ventas, se desactivará en lugar de borrarse. ¿Continuar?')">
        @csrf
        @method('DELETE')
        <span class="muted small">Si el producto tiene ventas, se desactiva en lugar de borrarse.</span>
        <button class="btn btn-danger-outline" type="submit">Eliminar / desactivar</button>
    </form>
</div>
@endsection
