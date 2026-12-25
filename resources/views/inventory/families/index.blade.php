@extends('layouts.app')

@section('title', 'Familias de productos')

@section('content')
<x-page-header title="Familias de productos" subtitle="Variantes del mismo producto (colores, tallas). Comparten lo que elijas (precio, envío gratis, proveedores…); cada una lleva su propio código y stock." />

@can('inventory.manage')
    @if ($suggestions->isNotEmpty())
        <section class="card card-flush" aria-labelledby="fam-suggestions">
            <div class="card-header">
                <h2 id="fam-suggestions">Sugerencias</h2>
                <span class="muted">Productos con el mismo código salvo el final. Revisa y confirma.</span>
            </div>
            <x-table>
                <thead><tr><th>Familia sugerida</th><th>Productos</th><th><span class="sr-only">Acciones</span></th></tr></thead>
                <tbody>
                    @foreach ($suggestions as $suggestion)
                        <tr>
                            <td>
                                <strong>{{ $suggestion['name'] }}</strong>
                                <span class="cell-sub mono">{{ $suggestion['key'] }}-*</span>
                            </td>
                            <td>
                                @foreach ($suggestion['products'] as $product)
                                    <span class="cell-sub"><span class="mono">{{ $product->code }}</span> — {{ $product->name }} · stock {{ (int) $product->stock_on_hand }}</span>
                                @endforeach
                            </td>
                            <td class="actions-cell">
                                <a class="btn btn-sm" href="{{ route('inventory.families.create', ['products' => $suggestion['products']->pluck('id')->all(), 'name' => $suggestion['name']]) }}">Revisar y crear</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
        </section>
    @endif
@endcan

@can('inventory.manage')
    <form class="card" method="GET" action="{{ route('inventory.families.create') }}" aria-labelledby="fam-manual">
        <h2 id="fam-manual">Crear familia a mano</h2>
        <div class="filters">
            <x-field label="Productos" for="fam-products" class="filter-wide" hint="Elige dos o más. Ej. los espejos diamante.">
                <select id="fam-products" name="products[]" multiple data-placeholder="Buscar productos…">
                    @foreach ($available as $option)
                        <option value="{{ $option->id }}">{{ $option->code }} — {{ $option->name }}</option>
                    @endforeach
                </select>
            </x-field>
            <div class="filters-actions"><button class="btn btn-secondary" type="submit">Continuar</button></div>
        </div>
    </form>
@endcan

<form class="card filter-card" method="GET" action="{{ route('inventory.families.index') }}" role="search" aria-label="Buscar familias">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Familia, código o nombre">
        </x-field>
        <div class="filters-actions"><button class="btn" type="submit">Buscar</button></div>
    </div>
</form>

<section class="card card-flush">
    <x-table>
        <thead><tr><th>Familia</th><th>Variantes</th><th class="num">Stock total</th><th>Venta</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
            @forelse ($families as $family)
                @php $first = $family->products->first(); @endphp
                <tr>
                    <td><a href="{{ route('inventory.families.show', $family) }}"><strong>{{ $family->name }}</strong></a></td>
                    <td>
                        <div class="cluster">
                            @foreach ($family->products as $product)
                                <a href="{{ route('inventory.products.show', $product) }}" title="{{ $product->code }}">
                                    <x-badge :tone="$product->is_active ? ((int) $product->stock_on_hand > 0 ? 'ok' : 'warn') : 'neutral'">{{ $product->variant ?: $product->code }} · {{ (int) $product->stock_on_hand }}</x-badge>
                                </a>
                            @endforeach
                        </div>
                    </td>
                    <td class="num">{{ (int) $family->products->sum('stock_on_hand') }}</td>
                    <td>{{ $first ? money($first->salePriceWithVat()).' c/IVA' : '—' }}</td>
                    <td class="actions-cell"><a class="btn btn-sm btn-secondary" href="{{ route('inventory.families.show', $family) }}">Ver</a></td>
                </tr>
            @empty
                <x-empty :colspan="5" title="Aún no hay familias">
                    @can('inventory.manage') Usa una sugerencia de arriba para crear la primera. @endcan
                </x-empty>
            @endforelse
        </tbody>
    </x-table>
</section>
@endsection
