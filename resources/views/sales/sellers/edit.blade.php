@extends('layouts.app')

@section('title', 'Editar vendedor')

@section('content')
<x-page-header title="Editar vendedor" :subtitle="$seller->code.' · '.$seller->name" :back="route('sales.sellers.index')" backLabel="Vendedores" />

<div class="card">
    <form method="POST" action="{{ route('sales.sellers.update', $seller) }}">
        @csrf
        @method('PUT')
        @include('sales.sellers._form', ['seller' => $seller, 'codeReadonly' => true, 'customers' => $customers ?? collect()])
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('sales.sellers.index') }}">Cancelar</a>
            <button class="btn" type="submit">Actualizar</button>
        </div>
    </form>
    <form class="mt-4 text-right" method="POST" action="{{ route('sales.sellers.destroy', $seller) }}" onsubmit="return confirm('Si tiene ventas se desactivará. ¿Continuar?')">
        @csrf
        @method('DELETE')
        <button class="btn btn-danger-outline btn-sm" type="submit">Eliminar / desactivar</button>
    </form>
</div>
@endsection
