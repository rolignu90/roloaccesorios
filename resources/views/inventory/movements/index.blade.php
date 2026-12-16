@extends('layouts.app')

@section('title', 'Historial de movimientos')

@section('content')
@php
    $hasFilters = collect(request()->only(['q', 'type', 'product_id', 'from', 'to']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

<x-page-header title="Historial de movimientos" subtitle="Entradas, ventas, anulaciones y ajustes de inventario">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.stock.index') }}">Ver entradas</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('inventory.movements.index') }}" role="search" aria-label="Filtrar movimientos">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Producto, lote o nota">
        </x-field>
        <x-field label="Tipo" for="f-type">
            <select id="f-type" name="type" @if (count($types) <= 5) data-no-search @endif>
                <option value="">Todos los tipos</option>
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>
                @endforeach
            </select>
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
        <x-field label="Desde" for="f-from">
            <input id="f-from" type="date" name="from" value="{{ request('from') }}">
        </x-field>
        <x-field label="Hasta" for="f-to">
            <input id="f-to" type="date" name="to" value="{{ request('to') }}">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Filtrar</button>
            @if ($hasFilters)
                <a class="btn btn-ghost" href="{{ route('inventory.movements.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <div class="card-header">
        <h2>Movimientos</h2>
        <span class="muted">{{ $movements->total() }} registro(s)</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Tipo</th>
                <th>Producto</th>
                <th>Lote</th>
                <th class="num" title="Positivo = entra al inventario; negativo = sale">Cantidad</th>
                <th class="num" title="Costo de compra por unidad del lote">Costo unit.</th>
                <th>Notas</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($movements as $movement)
                <tr>
                    <td class="nowrap">
                        {{ $movement->occurred_at?->format('d/m/Y') }}
                        <span class="cell-sub">{{ $movement->occurred_at?->format('H:i') }}</span>
                    </td>
                    <td>
                        <x-badge :tone="$movement->isInbound() ? 'ok' : 'warn'">{{ $movement->typeLabel() }}</x-badge>
                    </td>
                    <td>
                        <a class="cell-title" href="{{ route('inventory.products.show', $movement->product_id) }}">{{ $movement->product?->code }}</a>
                        <span class="cell-sub">{{ $movement->product?->name }}</span>
                    </td>
                    <td class="mono nowrap">{{ $movement->inventoryLot?->lot_number ?: '—' }}</td>
                    <td class="num strong {{ $movement->quantity >= 0 ? 'text-ok' : 'text-danger' }}">
                        {{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}
                    </td>
                    <td class="num">
                        @if ($movement->unit_cost !== null)
                            <x-money :value="$movement->unit_cost" />
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td class="muted">{{ $movement->notes ?: '—' }}</td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Sin movimientos registrados">Prueba con otros filtros.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    @if ($movements->hasPages())
        <div class="card-footer">{{ $movements->links() }}</div>
    @endif
</div>
@endsection
