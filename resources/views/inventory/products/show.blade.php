@extends('layouts.app')

@section('title', $product->name)

@section('content')
@php
    $belowMin = $product->isBelowMinStock($stockOnHand);
    $lotCols = auth()->user()?->can('inventory.costs') ? 7 : 6;
@endphp

<x-page-header :title="$product->name" :subtitle="'Código '.$product->code" :back="route('inventory.products.index')" backLabel="Productos">
    @if ($product->family)
        <div class="cluster mt-2">
            <span class="muted">Familia</span>
            <a href="{{ route('inventory.families.show', $product->family) }}"><x-badge tone="dark">{{ $product->family->name }}</x-badge></a>
            @foreach ($product->family->products as $sibling)
                @if ($sibling->id === $product->id)
                    <x-badge tone="accent">{{ $sibling->variant ?: $sibling->code }}</x-badge>
                @else
                    <a href="{{ route('inventory.products.show', $sibling) }}"><x-badge tone="neutral">{{ $sibling->variant ?: $sibling->code }}</x-badge></a>
                @endif
            @endforeach
        </div>
    @endif
    @if ($product->free_shipping || $product->on_demand)
        <div class="cluster mt-2">
            @if ($product->free_shipping)
                <x-badge tone="info">Envío gratis</x-badge>
            @endif
            @if ($product->on_demand)
                <x-badge tone="warn">On demand</x-badge>
            @endif
        </div>
    @endif
    <x-slot:actions>
        <form method="GET" action="{{ route('inventory.products.labels') }}" target="_blank" class="cluster m-0">
            <input type="hidden" name="ids[]" value="{{ $product->id }}">
            <input type="number" name="copies" min="1" max="500" value="1" style="width:4.5rem" title="Copias" aria-label="Copias">
            <button class="btn btn-secondary" type="submit">Imprimir etiquetas</button>
        </form>
        <a class="btn btn-secondary" href="{{ route('inventory.stock.create', ['product_id' => $product->id]) }}">Entrada de stock</a>
        <a class="btn btn-secondary" href="{{ route('inventory.products.duplicate', $product) }}">Duplicar</a>
        <a class="btn" href="{{ route('inventory.products.edit', $product) }}">Editar</a>
    </x-slot:actions>
</x-page-header>

@if ($belowMin)
    <x-alert tone="danger">
        <strong>Alerta de stock:</strong>
        hay {{ $stockOnHand }} {{ $product->unit }} y el mínimo es {{ $product->min_stock }}.
        <x-slot:actions><a class="btn btn-sm btn-secondary" href="{{ route('inventory.stock.create', ['product_id' => $product->id]) }}">Registrar entrada de stock</a></x-slot:actions>
    </x-alert>
@endif

<div class="kpis">
    <x-kpi label="Stock actual" :value="$stockOnHand.' '.$product->unit" :tone="$belowMin ? 'danger' : null" :hint="$belowMin ? 'Alerta: en o bajo el mínimo' : null" />
    <x-kpi label="Stock mínimo" :value="$product->min_stock.' '.$product->unit" hint="Umbral de alerta" />
    <x-kpi label="Precio venta c/IVA" :value="money($product->salePriceWithVat())" accent>
        <x-slot:sub>
            Base s/IVA {{ money($product->sale_price_without_vat) }}
            @if ($product->hasActivePromo())
                <span class="cluster mt-1"><x-badge tone="accent">{{ $product->promoBadgeLabel() }}</x-badge></span>
                <span class="cell-sub mt-1">
                    HUB {{ money($product->effectiveSalePriceWithVat(\App\Models\Product::PROMO_CHANNEL_STORE)) }}
                    · Envíos {{ money($product->effectiveSalePriceWithVat(\App\Models\Product::PROMO_CHANNEL_SHIPPING)) }}
                    · Web {{ money($product->effectiveSalePriceWithVat(\App\Models\Product::PROMO_CHANNEL_WEB)) }}
                </span>
            @endif
        </x-slot:sub>
    </x-kpi>
    <x-kpi label="Reventa / mayoreo c/IVA" :value="$product->wholesalePriceWithVat() !== null ? money($product->wholesalePriceWithVat()) : '—'" hint="Para consignación" />
    <x-kpi
        :label="$product->hasVaryingPurchasePrices() ? 'Prom. compra' : 'Precio compra'"
        :value="$product->averagePurchasePrice() !== null ? money($product->averagePurchasePrice()) : '—'"
        :hint="$product->hasVaryingPurchasePrices() ? 'Promedio entre proveedores' : null"
    />
</div>

<div class="grid-2 mb-4">
    <section class="card" aria-labelledby="product-sheet">
        <h2 id="product-sheet" class="mt-0">Ficha</h2>
        <dl class="dl">
            <dt>Unidad</dt><dd>{{ $product->unit }}</dd>
            <dt>Estado</dt><dd><x-badge :tone="$product->is_active ? 'ok' : 'neutral'">{{ $product->is_active ? 'Activo' : 'Inactivo' }}</x-badge></dd>
            <dt>Envío</dt><dd>{{ $product->free_shipping ? 'Gratis' : 'Normal' }}</dd>
            <dt>On demand</dt><dd>{{ $product->on_demand ? 'Sí — se puede facturar sin stock' : 'No' }}</dd>
            <dt>Descripción</dt><dd>{{ $product->description ?: '—' }}</dd>
        </dl>
        <p class="filter-note">Un solo precio de venta. Los precios de compra dependen del proveedor y del lote FIFO.</p>
    </section>

    <section class="card card-flush" aria-labelledby="product-suppliers">
        <div class="card-header">
            <h2 id="product-suppliers">Proveedores</h2>
            @if ($product->productSuppliers->isNotEmpty())
                @php
                    $avgPurchase = $product->averagePurchasePrice();
                    $hasVaryingPrices = $product->hasVaryingPurchasePrices();
                @endphp
                <div class="actions">
                    @if ($hasVaryingPrices)
                        <x-badge tone="warn">Precios distintos · prom. {{ money($avgPurchase) }}</x-badge>
                    @else
                        <x-badge plain>Compra {{ money($avgPurchase) }}</x-badge>
                    @endif
                </div>
            @endif
        </div>
        @if ($product->productSuppliers->isNotEmpty())
            <details class="tree-accordion" open>
                <summary class="tree-accordion-toggle">
                    <div class="tree-accordion-summary">
                        <strong>Ver proveedores ({{ $product->productSuppliers->count() }})</strong>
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
                                            {{ $row->supplier?->name ?: '—' }}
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
            <x-empty title="Sin proveedores asociados">Agrégalos desde Editar.</x-empty>
        @endif
    </section>
</div>

<section class="card card-flush mb-4" aria-labelledby="product-photos">
    <div class="card-header">
        <div>
            <h2 id="product-photos">Fotos para la tienda</h2>
            <span class="muted">La primera es la principal en roloaccesorios.com. Hasta {{ \App\Services\ProductImageService::MAX_PER_PRODUCT }} fotos; se achican solas.</span>
        </div>
    </div>
    @if ($product->images->isNotEmpty())
        <div class="card-body photo-grid">
            @foreach ($product->images as $image)
                <figure class="photo-tile">
                    <a href="{{ $image->url() }}" target="_blank" rel="noopener"><img src="{{ $image->url() }}" alt="{{ $product->name }} — foto {{ $loop->iteration }}" loading="lazy"></a>
                    <figcaption>
                        @if ($loop->first)
                            <x-badge tone="ok">Principal</x-badge>
                        @else
                            @can('inventory.manage')
                                <form method="POST" action="{{ route('inventory.products.images.primary', [$product, $image]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-ghost" type="submit">Hacer principal</button>
                                </form>
                            @endcan
                        @endif
                        @can('inventory.manage')
                            <form method="POST" action="{{ route('inventory.products.images.destroy', [$product, $image]) }}" onsubmit="return confirm('¿Quitar esta foto de la tienda?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-ghost text-danger" type="submit">Quitar</button>
                            </form>
                        @endcan
                    </figcaption>
                </figure>
            @endforeach
        </div>
    @else
        <x-empty title="Sin fotos">En la tienda se verá un espacio vacío hasta que subas una.</x-empty>
    @endif
    @can('inventory.manage')
        @if ($product->images->count() < \App\Services\ProductImageService::MAX_PER_PRODUCT)
            <hr class="divider m-0">
            <div class="card-body">
                <form method="POST" action="{{ route('inventory.products.images.store', $product) }}" enctype="multipart/form-data" class="filters">
                    @csrf
                    <x-field label="Agregar fotos" for="new_photos" class="filter-wide" :error="$errors->first('photos') ?: $errors->first('photos.*')">
                        <input id="new_photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required>
                    </x-field>
                    <div class="filters-actions">
                        <button class="btn" type="submit">Subir</button>
                    </div>
                </form>
            </div>
        @endif
    @endcan
</section>

<section class="card card-flush mb-4" aria-labelledby="product-barcodes">
    <div class="card-header">
        <div>
            <h2 id="product-barcodes">Códigos de barras</h2>
            <span class="muted">El POS reconoce el código interno <strong>{{ $product->code }}</strong> (etiquetas ROLO) y estos códigos de proveedor. También se agregan solos al escanear un código nuevo en la entrada de stock.</span>
        </div>
    </div>
    @if ($product->barcodes->isNotEmpty())
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Proveedor</th>
                    <th>Agregado</th>
                    @can('inventory.manage')<th><span class="sr-only">Acciones</span></th>@endcan
                </tr>
            </thead>
            <tbody>
                @foreach ($product->barcodes as $barcode)
                    <tr>
                        <td><code class="mono">{{ $barcode->code }}</code></td>
                        <td>{{ $barcode->supplier?->name ?: '—' }}</td>
                        <td>{{ $barcode->created_at?->format('d/m/Y') }}</td>
                        @can('inventory.manage')
                            <td class="actions-cell">
                                <form method="POST" action="{{ route('inventory.products.barcodes.destroy', [$product, $barcode]) }}" onsubmit="return confirm('¿Quitar este código? El POS dejará de reconocerlo.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-ghost text-danger" type="submit">Quitar</button>
                                </form>
                            </td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    @else
        <x-empty title="Sin códigos de proveedor">Solo se reconoce el código interno.</x-empty>
    @endif
    @can('inventory.manage')
        <hr class="divider m-0">
        <div class="card-body">
            <form method="POST" action="{{ route('inventory.products.barcodes.store', $product) }}" class="filters">
                @csrf
                <x-field label="Agregar código" for="new_barcode" class="filter-wide">
                    <input id="new_barcode" type="text" name="code" value="{{ old('code') }}" placeholder="Escanea o escribe" autocomplete="off" required>
                </x-field>
                <x-field label="Proveedor" for="new_barcode_supplier">
                    <select id="new_barcode_supplier" name="supplier_id" data-no-search>
                        <option value="">—</option>
                        @foreach ($product->productSuppliers as $row)
                            <option value="{{ $row->supplier_id }}" @selected($row->is_preferred)>{{ $row->supplier?->name }}</option>
                        @endforeach
                    </select>
                </x-field>
                <div class="filters-actions">
                    <button class="btn" type="submit">Agregar</button>
                </div>
            </form>
        </div>
    @endcan
</section>

<section class="card card-flush" aria-labelledby="product-lots">
    <div class="card-header">
        <h2 id="product-lots">Lotes FIFO</h2>
        <span class="muted">El más antiguo con saldo se vende primero.</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Lote</th>
                <th>Fecha</th>
                <th>Proveedor</th>
                @can('inventory.costs')<th class="num" title="Precio de compra por unidad del lote">P. compra</th>@endcan
                <th class="num">Cant. recibida</th>
                <th class="num">Restante</th>
                <th>Factura</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($product->inventoryLots as $lot)
                <tr @class(['row-muted' => $lot->quantity_remaining <= 0])>
                    <td><span class="cell-title">{{ $lot->lot_number }}</span></td>
                    <td class="nowrap">{{ $lot->received_at->format('d/m/Y') }}</td>
                    <td>{{ $lot->supplier?->name ?: '—' }}</td>
                    @can('inventory.costs')<td class="num"><x-money :value="$lot->purchase_price" /></td>@endcan
                    <td class="num">{{ $lot->quantity_received }}</td>
                    <td class="num">
                        <x-badge :tone="$lot->quantity_remaining > 0 ? 'ok' : 'neutral'">{{ $lot->quantity_remaining }}</x-badge>
                    </td>
                    <td>{{ $lot->invoice_reference ?: '—' }}</td>
                </tr>
            @empty
                <x-empty :colspan="$lotCols" title="Sin lotes">Registra una entrada de stock para este producto.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</section>
@endsection
