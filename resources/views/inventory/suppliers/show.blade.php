@extends('layouts.app')

@section('title', $supplier->name)

@section('content')
<x-page-header :title="$supplier->name" :back="route('inventory.suppliers.index')" backLabel="Proveedores">
    <p class="page-header-sub">Código <span class="mono">{{ $supplier->code }}</span></p>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.suppliers.edit', $supplier) }}">Editar</a>
        <a class="btn" href="{{ route('inventory.suppliers.index') }}">Lista</a>
    </x-slot:actions>
</x-page-header>

<div class="grid-main-side">
    <section class="card card-flush" aria-labelledby="supplier-products-title">
        <div class="card-header">
            <h2 id="supplier-products-title">Productos asociados</h2>
            <span class="muted">{{ $supplier->products->count() }} producto(s)</span>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num" title="Precio de compra por unidad con este proveedor">Precio de compra</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($supplier->products as $product)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $product) }}">{{ $product->code }}</a>
                            <span class="cell-sub">{{ $product->name }}</span>
                        </td>
                        <td class="num"><x-money :value="$product->pivot->purchase_price" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="2" title="Sin productos vinculados">Vincula este proveedor desde la ficha de un producto.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

    <aside class="card" aria-labelledby="supplier-data-title">
        <div class="card-header">
            <h2 id="supplier-data-title">Datos del proveedor</h2>
        </div>
        <dl class="dl">
            <dt>Contacto</dt><dd>{{ $supplier->contact_name ?: '—' }}</dd>
            <dt>Email</dt><dd>{{ $supplier->email ?: '—' }}</dd>
            <dt>Teléfono</dt><dd class="tabular">{{ $supplier->phone ?: '—' }}</dd>
            <dt>NIT / Tax ID</dt><dd>{{ $supplier->tax_id ?: '—' }}</dd>
            <dt>Dirección</dt><dd>{{ $supplier->address ?: '—' }}</dd>
            <dt>Notas</dt><dd>{{ $supplier->notes ?: '—' }}</dd>
        </dl>
    </aside>
</div>
@endsection
