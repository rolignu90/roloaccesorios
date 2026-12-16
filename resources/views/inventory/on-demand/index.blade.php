@extends('layouts.app')

@section('title', 'On demand — qué debo comprar')

@section('content')
@php
    $hasFilters = collect(request()->only(['q', 'product_id', 'source', 'status', 'from', 'to']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

<x-page-header title="On demand — qué debo comprar">
    <p class="page-header-sub">
        Unidades entregadas sin lote físico (ventas y consignaciones). Al registrar una entrada de stock,
        el sistema las cubre primero (COGS real) y dejan de aparecer aquí — aunque el cliente o consignatario ya haya pagado.
    </p>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.payables.index') }}">Cuentas por pagar</a>
        <a class="btn" href="{{ route('inventory.stock.create') }}">Recibir stock</a>
    </x-slot:actions>
</x-page-header>

@if ($totalQty > 0)
    <x-alert tone="info">
        Debes comprar / recibir <strong>{{ $totalQty }}</strong> unidad(es)
        ({{ $totalFromSales }} en ventas · {{ $totalFromConsignments }} en consignaciones).
        Usa <a href="{{ route('inventory.stock.create') }}">Recibir stock</a> por producto para cubrirlas.
    </x-alert>
@endif

<div class="kpis">
    <x-kpi label="Unidades a comprar" :value="$totalQty" :tone="$totalQty > 0 ? 'warn' : null" accent />
    <x-kpi label="De ventas" :value="$totalFromSales" hint="unidades" />
    <x-kpi label="De consignaciones" :value="$totalFromConsignments" hint="unidades" />
    <x-kpi label="COGS estimado" :value="money($totalCogs)" hint="Al costo de compra actual del proveedor" />
    <x-kpi label="Productos" :value="$summary->count()" hint="con unidades pendientes" />
</div>

<form class="card filter-card" method="GET" action="{{ route('inventory.on-demand.index') }}" role="search" aria-label="Filtrar on demand">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Producto, # venta o consignación">
        </x-field>
        <x-field label="Producto" for="f-product" class="filter-wide">
            <select id="f-product" name="product_id">
                <option value="">Todos los productos on demand</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected(request('product_id') == $product->id)>
                        {{ $product->code }} — {{ $product->name }}
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Origen" for="f-source">
            <select id="f-source" name="source" data-no-search>
                <option value="" @selected(($source ?? '') === '')>Ventas + consignaciones</option>
                <option value="sale" @selected(($source ?? '') === 'sale')>Solo ventas</option>
                <option value="consignment" @selected(($source ?? '') === 'consignment')>Solo consignaciones</option>
            </select>
        </x-field>
        <x-field label="Estado de la venta" for="f-status">
            <select id="f-status" name="status" data-no-search>
                <option value="">Todos</option>
                @foreach (\App\Models\Sale::ON_DEMAND_STATUSES as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>
                        {{ \App\Models\Sale::STATUS_LABELS[$status] }}
                    </option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Desde" for="f-from">
            <input id="f-from" type="date" name="from" value="{{ request('from') }}">
        </x-field>
        <x-field label="Hasta" for="f-to">
            <input id="f-to" type="date" name="to" value="{{ request('to') }}">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('inventory.on-demand.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<section class="card card-flush mb-4" aria-labelledby="od-summary-title">
    <div class="card-header">
        <div>
            <h2 id="od-summary-title">Resumen por producto</h2>
            <span class="muted">Esta es la lista de lo que debes: cuánto y de qué producto.</span>
        </div>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="num">Cant. a comprar</th>
                <th class="num" title="Unidades entregadas en ventas sin lote">Ventas</th>
                <th class="num" title="Unidades entregadas en consignación sin lote">Consignaciones</th>
                <th class="num" title="Costo estimado de las unidades pendientes (precio de compra del proveedor)">COGS estimado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($summary as $row)
                <tr>
                    <td>
                        <a class="cell-title" href="{{ route('inventory.products.show', $row->product_id) }}">{{ $row->code }}</a>
                        <span class="cell-sub">{{ $row->name }}</span>
                    </td>
                    <td class="num strong">{{ (int) $row->qty_pending }}</td>
                    <td class="num">{{ (int) $row->from_sales }}</td>
                    <td class="num">{{ (int) $row->from_consignments }}</td>
                    <td class="num"><x-money :value="$row->cogs_estimated" /></td>
                    <td class="actions-cell">
                        <a class="btn btn-sm btn-secondary" href="{{ route('inventory.stock.create', ['product_id' => $row->product_id]) }}">Recibir stock</a>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="6" title="Nada por comprar">No hay unidades on demand pendientes. Nada por comprar por este concepto.</x-empty>
            @endforelse
        </tbody>
        @if ($summary->isNotEmpty())
            <tfoot>
                <tr>
                    <td>Total ({{ $summary->count() }} producto(s))</td>
                    <td class="num">{{ $totalQty }}</td>
                    <td class="num">{{ $totalFromSales }}</td>
                    <td class="num">{{ $totalFromConsignments }}</td>
                    <td class="num"><x-money :value="$totalCogs" /></td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
</section>

<section class="card card-flush" aria-labelledby="od-detail-title">
    <div class="card-header">
        <h2 id="od-detail-title">Detalle (ventas y consignaciones)</h2>
        <span class="muted">{{ $lines->total() }} línea(s)</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Origen</th>
                <th>Documento</th>
                <th>Estado</th>
                <th>Cliente / consignatario</th>
                <th>Producto</th>
                <th class="num">Cant.</th>
                <th class="num" title="Precio de compra por unidad (estimado)">Costo unit. est.</th>
                <th class="num" title="Cantidad × costo unitario estimado">COGS est.</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lines as $line)
                <tr>
                    <td class="nowrap">
                        @if ($line['occurred_at'])
                            {{ $line['occurred_at']->format('d/m/Y') }}
                            <span class="cell-sub">{{ $line['occurred_at']->format('H:i') }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        @if ($line['source'] === 'consignment')
                            <x-badge tone="warn">Consignación</x-badge>
                        @else
                            <x-badge tone="info">Venta</x-badge>
                        @endif
                    </td>
                    <td class="nowrap">
                        @if ($line['document_url'])
                            <a class="strong" href="{{ $line['document_url'] }}">{{ $line['document_number'] }}</a>
                        @else
                            {{ $line['document_number'] ?? '—' }}
                        @endif
                    </td>
                    <td>
                        @if ($line['status_label'])
                            <span class="badge {{ $line['status_badge'] }}">{{ $line['status_label'] }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>{{ $line['party_name'] }}</td>
                    <td>
                        @if ($line['product_id'])
                            <a class="cell-title" href="{{ route('inventory.products.show', $line['product_id']) }}">{{ $line['product_code'] }}</a>
                            <span class="cell-sub">{{ $line['product_name'] }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td class="num">{{ (int) $line['quantity'] }}</td>
                    <td class="num"><x-money :value="$line['purchase_price']" /></td>
                    <td class="num strong"><x-money :value="$line['cogs_amount']" /></td>
                </tr>
            @empty
                <x-empty :colspan="9" title="Sin líneas on demand pendientes">Prueba con otros filtros.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    @if ($lines->hasPages())
        <div class="card-footer">{{ $lines->links() }}</div>
    @endif
</section>
@endsection
