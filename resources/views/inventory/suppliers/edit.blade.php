@extends('layouts.app')

@section('title', 'Editar proveedor')

@section('content')
<x-page-header title="Editar proveedor" :subtitle="$supplier->code.' — '.$supplier->name" :back="route('inventory.suppliers.index')" backLabel="Proveedores">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.suppliers.index') }}">Volver</a>
    </x-slot:actions>
</x-page-header>

<div class="card">
    <form method="POST" action="{{ route('inventory.suppliers.update', $supplier) }}">
        @csrf
        @method('PUT')
        @include('inventory.suppliers._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('inventory.suppliers.show', $supplier) }}">Cancelar</a>
            <button class="btn" type="submit">Actualizar</button>
        </div>
    </form>

    <hr class="divider">
    <form method="POST" action="{{ route('inventory.suppliers.destroy', $supplier) }}" class="between" onsubmit="return confirm('¿Eliminar este proveedor?')">
        @csrf
        @method('DELETE')
        <span class="small muted">Eliminar el proveedor del catálogo.</span>
        <button class="btn btn-danger-outline" type="submit">Eliminar</button>
    </form>
</div>
@endsection
