@extends('layouts.app')

@section('title', 'Editar producto')

@section('content')
<x-page-header title="Editar producto" :subtitle="$product->code.' — '.$product->name" :back="route('inventory.products.index')" backLabel="Productos">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.products.show', $product) }}">Ver ficha</a>
        <a class="btn btn-secondary" href="{{ route('inventory.products.duplicate', $product) }}">Duplicar</a>
    </x-slot:actions>
</x-page-header>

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
