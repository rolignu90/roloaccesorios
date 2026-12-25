@extends('layouts.app')

@section('title', 'Productos')

@section('content')
@php
    $lowStockProducts = $products->getCollection()->filter(
        fn ($product) => $product->is_active && $product->isBelowMinStock((int) ($product->stock_on_hand ?? 0))
    );
@endphp

<x-page-header title="Productos" subtitle="Árbol con proveedores. Precios de venta con IVA; alerta cuando el stock baja del mínimo.">
    <x-slot:actions>
        <form id="labels-form" method="GET" action="{{ route('inventory.products.labels') }}" target="_blank" class="m-0">
            <button class="btn btn-secondary" type="submit" id="labels-btn" disabled>Imprimir etiquetas (<span id="labels-count">0</span>)</button>
        </form>
        <details class="action-menu">
            <summary class="btn btn-secondary">Precios y promos ▾</summary>
            <div class="action-menu-panel">
                <a href="{{ route('inventory.products.export', request()->only(['q', 'show_inactive'])) }}">Exportar precios</a>
                <a href="{{ route('inventory.products.bulk-prices') }}">Precios masivos</a>
                <a href="{{ route('inventory.products.bulk-promos') }}">Promociones</a>
            </div>
        </details>
        <a class="btn btn-secondary" href="{{ route('inventory.stock.create') }}">Entrada de stock</a>
        <a class="btn" href="{{ route('inventory.products.create') }}">Nuevo producto</a>
    </x-slot:actions>
</x-page-header>

@if ($lowStockProducts->isNotEmpty())
    <x-alert tone="danger">
        <strong>Alerta de stock mínimo ({{ $lowStockProducts->count() }})</strong>
        <ul class="mt-1 mb-0">
            @foreach ($lowStockProducts as $low)
                <li>
                    <a href="{{ route('inventory.products.show', $low) }}">{{ $low->code }} — {{ $low->name }}</a>
                    <span class="muted">· stock {{ (int) ($low->stock_on_hand ?? 0) }} / mín. {{ $low->min_stock }} {{ $low->unit }}</span>
                </li>
            @endforeach
        </ul>
    </x-alert>
@endif

<div class="card filter-card">
    <form class="filters" method="GET" action="{{ route('inventory.products.index') }}" role="search" aria-label="Buscar productos">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Código o nombre">
        </x-field>
        <div class="filters-actions">
            <label class="check"><input type="checkbox" name="show_inactive" value="1" @checked(request()->boolean('show_inactive'))> Ver inactivos</label>
            <button class="btn" type="submit">Buscar</button>
            @if (request()->filled('q') || request()->boolean('show_inactive'))
                <a class="btn btn-ghost" href="{{ route('inventory.products.index') }}">Limpiar</a>
            @endif
        </div>
    </form>
    @if ($products->isNotEmpty())
        <div class="cluster filter-note">
            <label class="check small"><input type="checkbox" id="labels-page-all"> Seleccionar esta página para etiquetas</label>
            <a href="#" id="labels-clear" class="muted" hidden>Limpiar selección</a>
        </div>
    @endif
</div>

<div class="tree">
    @forelse ($products as $product)
        @php
            $stock = (int) ($product->stock_on_hand ?? 0);
            $supplierCount = $product->productSuppliers->count();
            $avgPurchase = $product->averagePurchasePrice();
            $hasVaryingPrices = $product->hasVaryingPurchasePrices();
            $lowStock = $product->isBelowMinStock($stock);
        @endphp
        <article class="tree-node">
            <div class="tree-product">
                <div class="tree-product-main">
                    <label class="check tree-product-code">
                        <input type="checkbox" class="label-pick" value="{{ $product->id }}" aria-label="Seleccionar {{ $product->code }} para etiquetas">
                        {{ $product->code }}
                    </label>
                    <a class="tree-product-name" href="{{ route('inventory.products.show', $product) }}">
                        {{ $product->name }}
                    </a>
                    <div class="tree-product-meta">
                        @if ($product->family)
                            <a href="{{ route('inventory.families.show', $product->family) }}" title="Familia {{ $product->family->name }}"><x-badge tone="dark">Familia · {{ $product->family->products_count }} variantes</x-badge></a>
                        @endif
                        <x-badge tone="dark" plain>Venta {{ money($product->salePriceWithVat()) }} c/IVA</x-badge>
                        @if ($product->hasActivePromo())
                            <x-badge tone="accent">{{ $product->promoBadgeLabel() }}</x-badge>
                        @endif
                        @if ($product->free_shipping)
                            <x-badge tone="info">Envío gratis</x-badge>
                        @endif
                        @if ($product->on_demand)
                            <x-badge tone="warn">On demand</x-badge>
                        @endif
                        @if ($avgPurchase !== null)
                            <x-badge :tone="$hasVaryingPrices ? 'warn' : 'neutral'" plain title="{{ $hasVaryingPrices ? 'Promedio de los precios de compra de sus proveedores' : 'Precio de compra' }}">
                                {{ $hasVaryingPrices ? 'Prom. compra' : 'Compra' }} {{ money($avgPurchase) }}
                            </x-badge>
                        @endif
                        <x-badge :tone="$product->on_demand ? 'neutral' : ($lowStock ? 'warn' : 'ok')">
                            @if ($product->on_demand)
                                Stock opcional {{ $stock }}
                            @else
                                Stock {{ $stock }} {{ $product->unit }}
                            @endif
                        </x-badge>
                        <x-badge plain title="Stock mínimo antes de alertar">Mín. {{ $product->min_stock }}</x-badge>
                        @if ($lowStock)
                            <x-badge tone="danger">Alerta stock</x-badge>
                        @endif
                        <x-badge :tone="$product->is_active ? 'ok' : 'neutral'">{{ $product->is_active ? 'Activo' : 'Inactivo' }}</x-badge>
                    </div>
                </div>
                <div class="tree-product-actions">
                    <a class="btn btn-sm btn-ghost" href="{{ route('inventory.stock.create', ['product_id' => $product->id]) }}">Stock</a>
                    <a class="btn btn-sm btn-ghost" href="{{ route('inventory.products.duplicate', $product) }}">Duplicar</a>
                    <a class="btn btn-sm btn-secondary" href="{{ route('inventory.products.edit', $product) }}">Editar</a>
                </div>
            </div>

            @if ($supplierCount > 0)
                <details class="tree-accordion">
                    <summary class="tree-accordion-toggle">
                        <div class="tree-accordion-summary">
                            <strong>Proveedores ({{ $supplierCount }})</strong>
                            @if ($hasVaryingPrices)
                                <x-badge tone="warn">Precios distintos · prom. {{ money($avgPurchase) }}</x-badge>
                            @elseif ($avgPurchase !== null)
                                <x-badge plain>Compra {{ money($avgPurchase) }}</x-badge>
                            @endif
                        </div>
                        <span class="tree-accordion-chevron" aria-hidden="true"></span>
                    </summary>
                    <div class="tree-accordion-panel">
                        <ul class="tree-children">
                            @foreach ($product->productSuppliers as $row)
                                <li class="tree-child">
                                    <div class="tree-child-card">
                                        <div>
                                            <div class="tree-child-title">
                                                {{ $row->supplier?->name ?: 'Proveedor' }}
                                                @if ($row->is_preferred)
                                                    <x-badge tone="ok">Preferido</x-badge>
                                                @endif
                                            </div>
                                            <span class="cell-sub">{{ $row->supplier?->code }}</span>
                                        </div>
                                        @can('inventory.costs')
                                            <div class="text-right">
                                                <span class="cell-sub">Compra</span>
                                                <strong class="tabular">{{ money($row->purchase_price) }}</strong>
                                            </div>
                                        @endcan
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </details>
            @else
                <div class="tree-empty">Sin proveedores asociados</div>
            @endif
        </article>
    @empty
        <x-empty class="card" title="Sin productos">Aún no hay productos. Crea el primero para empezar el inventario.</x-empty>
    @endforelse
</div>

{{ $products->links() }}

<script>
(() => {
    const key = 'rolo-label-picks';
    const form = document.getElementById('labels-form');
    const btn = document.getElementById('labels-btn');
    const count = document.getElementById('labels-count');
    const pageAll = document.getElementById('labels-page-all');
    const clear = document.getElementById('labels-clear');
    const boxes = [...document.querySelectorAll('.label-pick')];
    const load = () => { try { return new Set(JSON.parse(sessionStorage.getItem(key) || '[]')); } catch { return new Set(); } };
    let picks = load();

    const render = () => {
        sessionStorage.setItem(key, JSON.stringify([...picks]));
        boxes.forEach((box) => { box.checked = picks.has(box.value); });
        count.textContent = picks.size;
        btn.disabled = picks.size === 0;
        if (clear) clear.hidden = picks.size === 0;
        if (pageAll) pageAll.checked = boxes.length > 0 && boxes.every((box) => box.checked);
    };

    boxes.forEach((box) => box.addEventListener('change', () => {
        box.checked ? picks.add(box.value) : picks.delete(box.value);
        render();
    }));
    pageAll?.addEventListener('change', () => {
        boxes.forEach((box) => pageAll.checked ? picks.add(box.value) : picks.delete(box.value));
        render();
    });
    clear?.addEventListener('click', (e) => { e.preventDefault(); picks.clear(); render(); });
    form.addEventListener('submit', () => {
        form.querySelectorAll('input[name="ids[]"]').forEach((el) => el.remove());
        picks.forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = id;
            form.appendChild(input);
        });
    });
    render();
})();
</script>
@endsection
