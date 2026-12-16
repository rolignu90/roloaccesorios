@extends('layouts.app')

@section('title', 'Envío gratis')

@section('content')
<x-page-header title="Envío gratis" subtitle="Marca qué productos se envían sin costo de envío. Precios mostrados c/IVA con la promo vigente." />

<div class="grid-2">
    <section class="card card-flush" aria-labelledby="fs-current">
        <div class="card-header">
            <h2 id="fs-current">Con envío gratis ({{ $freeShippingProducts->count() }})</h2>
        </div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num" title="Precio de venta vigente, con IVA">Precio c/IVA</th>
                    <th><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($freeShippingProducts as $product)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $product) }}">{{ $product->name }}</a>
                            <span class="cell-sub">{{ $product->code }}</span>
                        </td>
                        <td class="num"><x-money :value="$product->effectiveSalePriceWithVat()" /></td>
                        <td class="actions-cell">
                            <form method="POST" action="{{ route('inventory.free-shipping.destroy', $product) }}" onsubmit="return confirm('¿Quitar envío gratis a este producto?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-ghost text-danger" type="submit">Quitar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <x-empty :colspan="3" title="Sin productos">Aún no hay productos con envío gratis.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

    <section class="card card-flush" aria-labelledby="fs-add">
        <div class="card-header">
            <h2 id="fs-add">Agregar productos</h2>
        </div>

        <div class="card-body">
            <form class="filters" method="GET" action="{{ route('inventory.free-shipping.index') }}" role="search" aria-label="Buscar producto activo">
                <x-field label="Buscar producto activo" for="f-q" class="filter-wide">
                    <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Código o nombre">
                </x-field>
                <div class="filters-actions">
                    <button class="btn btn-secondary" type="submit">Buscar</button>
                    @if (request()->filled('q'))
                        <a class="btn btn-ghost" href="{{ route('inventory.free-shipping.index') }}">Limpiar</a>
                    @endif
                </div>
            </form>
        </div>

        <form method="POST" action="{{ route('inventory.free-shipping.store') }}">
            @csrf
            @if ($availableProducts->isEmpty())
                <x-empty title="Sin productos disponibles">No hay productos activos disponibles para agregar.</x-empty>
            @else
                {{-- One-off: cap the pick list height so the submit button stays in view. --}}
                <div style="max-height:420px;overflow:auto">
                    <table class="table-compact">
                        <thead>
                            <tr>
                                <th><span class="sr-only">Elegir</span></th>
                                <th>Producto</th>
                                <th class="num">Precio c/IVA</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($availableProducts as $product)
                                <tr>
                                    <td><input id="fs-pick-{{ $product->id }}" type="checkbox" name="product_ids[]" value="{{ $product->id }}"></td>
                                    <td>
                                        <label for="fs-pick-{{ $product->id }}" class="cell-title m-0">{{ $product->name }}</label>
                                        <span class="cell-sub">{{ $product->code }}</span>
                                    </td>
                                    <td class="num"><x-money :value="$product->effectiveSalePriceWithVat()" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body form-actions mt-0">
                    <button class="btn" type="submit">Agregar a envío gratis</button>
                </div>
            @endif
        </form>
    </section>
</div>
@endsection
