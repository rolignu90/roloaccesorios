@extends('layouts.app')

@section('title', 'Dashboard inventario')

@push('head')
<style>
    /* Page-scoped: purchases-by-month column chart. */
    .month-chart { display: grid; gap: var(--s-3); align-items: end; min-height: 160px; margin: var(--s-4) 0 var(--s-2); }
    .month-chart-col { display: flex; flex-direction: column; align-items: center; gap: .4rem; min-width: 0; }
    .month-chart-value { font-size: var(--text-xs); font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .month-chart-bar { width: 100%; max-width: 56px; background: linear-gradient(180deg, var(--signal), var(--brand)); border-radius: var(--radius-sm) var(--radius-sm) 0 0; }
    .month-chart-label { font-size: var(--text-xs); color: var(--muted); text-align: center; text-transform: capitalize; }
    .capitalize { text-transform: capitalize; }
</style>
@endpush

@section('content')
@php
    $purchaseMax = max(1, (float) $purchase_months->max('amount'));
    $potentialMargin = $retail_value - $inventory_value;
@endphp

<x-page-header title="Dashboard de inventario" subtitle="Valor en stock, alertas de stock mínimo y compras.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.stock.index') }}">Entradas</a>
        <a class="btn" href="{{ route('inventory.stock.create') }}">Recibir stock</a>
    </x-slot:actions>
</x-page-header>

@if ($low_stock_count > 0)
    <x-alert tone="danger">
        <strong>{{ $low_stock_count }} producto(s) en o bajo stock mínimo</strong> — revisa la lista de alertas abajo o recibe stock.
    </x-alert>
@endif

<div class="kpis">
@can('inventory.costs')
    <x-kpi label="Valor inventario (costo)" :value="money($inventory_value)" hint="FIFO · lotes actuales" accent />
    <x-kpi label="Valor venta c/IVA" :value="money($retail_value)" :hint="'Margen potencial c/IVA '.money($potentialMargin)" title="Valor a precio de venta con IVA − valor a costo" />
@endcan
    <x-kpi label="Unidades en stock" :value="number_format($units_on_hand)" :hint="$active_products.' productos activos'" />
    <x-kpi label="Alertas stock mín." :value="$low_stock_count" :hint="$out_of_stock.' sin stock'" :tone="$low_stock_count > 0 ? 'danger' : null" />
    <x-kpi label="Compras este mes" :value="money($purchases_this_month['amount'])">
        <x-slot:sub>
            {{ number_format($purchases_this_month['units']) }} uds · {{ $purchases_this_month['receipts'] }} entradas
            @if ($purchases_change_percent !== null)
                ·
                <span class="{{ $purchases_change_percent >= 0 ? 'text-ok' : 'text-danger' }}">
                    {{ $purchases_change_percent >= 0 ? '+' : '' }}{{ $purchases_change_percent }}% vs mes ant.
                </span>
            @endif
        </x-slot:sub>
    </x-kpi>
    <x-kpi label="Compras mes anterior" :value="money($purchases_last_month['amount'])" :hint="number_format($purchases_last_month['units']).' uds · '.$purchases_last_month['receipts'].' entradas'" />
</div>

@can('inventory.costs')
<section class="card mb-4" aria-labelledby="purchases-month-title">
    <div class="card-header">
        <div>
            <h2 id="purchases-month-title">Compras por mes</h2>
            <span class="muted">Últimos 6 meses · costo de entradas de stock</span>
        </div>
    </div>
    <div class="month-chart" style="grid-template-columns:repeat({{ max(1, $purchase_months->count()) }},minmax(0,1fr))">
        @foreach ($purchase_months as $month)
            @php $height = max(4, round(($month->amount / $purchaseMax) * 120)); @endphp
            <div class="month-chart-col">
                <span class="month-chart-value">{{ money($month->amount) }}</span>
                <div class="month-chart-bar" style="height:{{ $height }}px" title="{{ $month->units }} uds"></div>
                <span class="month-chart-label">{{ $month->label }}</span>
            </div>
        @endforeach
    </div>
    <x-table class="table-compact">
        <thead>
            <tr>
                <th>Mes</th>
                <th class="num" title="Costo de las entradas de stock del mes">Costo comprado</th>
                <th class="num">Unidades</th>
                <th class="num">Entradas</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($purchase_months->reverse() as $month)
                <tr>
                    <td class="capitalize">{{ $month->label }}</td>
                    <td class="num"><x-money :value="$month->amount" /></td>
                    <td class="num">{{ number_format($month->units) }}</td>
                    <td class="num">{{ $month->receipts }}</td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
</section>
@endcan

<div class="grid-2 mb-4">
    <section class="card card-flush" aria-labelledby="low-stock-title">
        <div class="card-header">
            <h2 id="low-stock-title">Alertas de stock mínimo</h2>
            <a class="btn-link small" href="{{ route('inventory.products.index') }}">Ver productos</a>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num">Stock</th>
                    <th class="num">Mín.</th>
                    <th>Proveedor</th>
                    <th><span class="sr-only">Acción</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($low_stock_products as $product)
                    @php
                        $preferred = $product->productSuppliers->firstWhere('is_preferred', true)
                            ?? $product->productSuppliers->first();
                    @endphp
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $product) }}">{{ $product->code }}</a>
                            <span class="cell-sub">{{ $product->name }}</span>
                        </td>
                        <td class="num">
                            <x-badge tone="danger">{{ (int) $product->stock_on_hand }}</x-badge>
                        </td>
                        <td class="num">{{ (int) $product->min_stock }}</td>
                        <td class="muted">{{ $preferred?->supplier?->name ?? '—' }}</td>
                        <td class="actions-cell"><a class="btn btn-sm btn-secondary" href="{{ route('inventory.stock.create', ['product_id' => $product->id]) }}">Recibir</a></td>
                    </tr>
                @empty
                    <x-empty :colspan="5" title="Sin alertas">Ningún producto activo está en o bajo su mínimo.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

@can('inventory.costs')
    <section class="card card-flush" aria-labelledby="top-value-title">
        <div class="card-header">
            <h2 id="top-value-title">Top por valor en stock</h2>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Producto</th>
                    <th class="num">Cant.</th>
                    <th class="num" title="Cantidad × costo FIFO de los lotes actuales">Valor costo</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($top_by_value as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.products.show', $row->id) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num">{{ number_format((int) $row->qty) }} <span class="muted">{{ $row->unit }}</span></td>
                        <td class="num"><x-money :value="$row->inventory_value" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="3" title="Sin stock">No hay stock disponible.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>
@endcan
</div>

<div class="grid-2">
@can('inventory.costs')
    <section class="card card-flush" aria-labelledby="supplier-purchases-title">
        <div class="card-header">
            <h2 id="supplier-purchases-title">Compras por proveedor · este mes</h2>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Proveedor</th>
                    <th class="num" title="Costo de las entradas de stock del mes">Costo comprado</th>
                    <th class="num">Uds.</th>
                    <th class="num">Entradas</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($purchases_by_supplier as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('inventory.suppliers.show', $row->id) }}">{{ $row->code }}</a>
                            <span class="cell-sub">{{ $row->name }}</span>
                        </td>
                        <td class="num"><x-money :value="$row->amount" /></td>
                        <td class="num">{{ number_format((int) $row->units) }}</td>
                        <td class="num">{{ (int) $row->receipts }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="4" title="Sin compras">No hay compras este mes.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>
@endcan

    <section class="card card-flush" aria-labelledby="recent-movements-title">
        <div class="card-header">
            <h2 id="recent-movements-title">Movimientos recientes</h2>
            <a class="btn-link small" href="{{ route('inventory.movements.index') }}">Ver historial</a>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Tipo</th>
                    <th>Producto</th>
                    <th class="num">Cant.</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recent_movements as $movement)
                    <tr>
                        <td class="nowrap">{{ $movement->occurred_at?->format('d/m/Y') }}<span class="cell-sub">{{ $movement->occurred_at?->format('H:i') }}</span></td>
                        <td>{{ $movement->typeLabel() }}</td>
                        <td>
                            @if ($movement->product)
                                <a class="strong" href="{{ route('inventory.products.show', $movement->product) }}">{{ $movement->product->code }}</a>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="num strong {{ $movement->quantity >= 0 ? 'text-ok' : 'text-danger' }}">
                            {{ $movement->quantity >= 0 ? '+' : '' }}{{ $movement->quantity }}
                        </td>
                    </tr>
                @empty
                    <x-empty :colspan="4" title="Sin movimientos">Aún no hay movimientos registrados.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>
</div>
@endsection
