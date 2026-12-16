@extends('layouts.app')

@section('title', 'Nuevo proveedor')

@section('content')
<x-page-header title="Nuevo proveedor" :back="route('inventory.suppliers.index')" backLabel="Proveedores">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.suppliers.index') }}">Volver</a>
    </x-slot:actions>
</x-page-header>

<div class="card">
    <form method="POST" action="{{ route('inventory.suppliers.store') }}">
        @csrf
        @include('inventory.suppliers._form')
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('inventory.suppliers.index') }}">Cancelar</a>
            <button class="btn" type="submit">Guardar</button>
        </div>
    </form>
</div>
@endsection
