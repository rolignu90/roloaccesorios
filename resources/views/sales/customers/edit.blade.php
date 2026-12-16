@extends('layouts.app')

@section('title', 'Editar cliente')

@section('content')
<x-page-header title="Editar cliente" :subtitle="$customer->code.' · '.$customer->name" :back="route('sales.customers.index')" backLabel="Clientes">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.customers.show', $customer) }}">Ver ficha</a>
    </x-slot:actions>
</x-page-header>

<div class="card">
    <form method="POST" action="{{ route('sales.customers.update', $customer) }}">
        @csrf
        @method('PUT')
        @include('sales.customers._form', ['customer' => $customer, 'codeReadonly' => true])
        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('sales.customers.show', $customer) }}">Cancelar</a>
            <button class="btn" type="submit">Actualizar datos</button>
        </div>
    </form>
    <form class="mt-4 text-right" method="POST" action="{{ route('sales.customers.destroy', $customer) }}" onsubmit="return confirm('¿Eliminar cliente?')">
        @csrf
        @method('DELETE')
        <button class="btn btn-danger-outline btn-sm" type="submit">Eliminar</button>
    </form>
</div>

@include('sales.customers._prices', [
    'customer' => $customer,
    'priceGroups' => $priceGroups,
    'products' => $products,
])

@include('partials.sv-geo-script')
@endsection
