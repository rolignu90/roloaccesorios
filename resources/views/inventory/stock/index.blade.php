@extends('layouts.app')

@section('title', 'Entradas de stock')

@section('content')
@php
    $hasFilters = collect(request()->only(['q', 'product_id']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

<x-page-header title="Entradas de stock" subtitle="Historial de lotes FIFO · rectifica si hubo un error de captura">
    <x-slot:actions>
        <a class="btn" href="{{ route('inventory.stock.create') }}">Nueva entrada</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('inventory.stock.index') }}" role="search" aria-label="Filtrar entradas de stock">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Lote, factura o producto">
        </x-field>
        <x-field label="Producto" for="f-product" class="filter-wide">
            <select id="f-product" name="product_id">
                <option value="">Todos los productos</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected(request('product_id') == $product->id)>
                        {{ $product->code }} — {{ $product->name }}
                    </option>
                @endforeach
            </select>
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('inventory.stock.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <div class="card-header">
        <h2>Lotes recibidos</h2>
        <span class="muted">{{ $lots->total() }} lote(s)</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Lote</th>
                <th>Producto</th>
                <th>Proveedor</th>
                <th class="num" title="Unidades que entraron con el lote">Recibido</th>
                <th class="num" title="Unidades del lote que aún no salen (ventas, ajustes)">Restante</th>
                <th>Estado</th>
                <th class="num" title="Costo de compra por unidad">Costo unit.</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lots as $lot)
                @php
                    $unused = (int) $lot->quantity_remaining === (int) $lot->quantity_received && (int) $lot->quantity_remaining > 0;
                    $empty = (int) $lot->quantity_remaining === 0 && (int) $lot->quantity_received > 0;
                @endphp
                <tr>
                    <td class="nowrap">{{ $lot->received_at?->format('d/m/Y') }}</td>
                    <td class="mono nowrap">{{ $lot->lot_number }}</td>
                    <td>
                        <a class="cell-title" href="{{ route('inventory.products.show', $lot->product_id) }}">{{ $lot->product?->code }}</a>
                        <span class="cell-sub">{{ $lot->product?->name }}</span>
                    </td>
                    <td>{{ $lot->supplier?->name ?: '—' }}</td>
                    <td class="num">{{ $lot->quantity_received }}</td>
                    <td class="num strong">{{ $lot->quantity_remaining }}</td>
                    <td>
                        @if ($unused)
                            <x-badge tone="ok">Sin usar</x-badge>
                        @elseif ($empty)
                            <x-badge tone="danger">Agotado/anulado</x-badge>
                        @else
                            <x-badge tone="warn">Parcial</x-badge>
                        @endif
                    </td>
                    <td class="num"><x-money :value="$lot->purchase_price" /></td>
                    <td class="actions-cell">
                        @if ((int) $lot->quantity_remaining > 0)
                            <a class="btn btn-sm btn-secondary" href="{{ route('inventory.stock.edit', $lot) }}">Rectificar</a>
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty :colspan="9" title="Aún no hay entradas de stock">Registra la primera con “Nueva entrada”.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    @if ($lots->hasPages())
        <div class="card-footer">{{ $lots->links() }}</div>
    @endif
</div>
@endsection
