@extends('layouts.app')

@section('title', 'Vendedores')

@section('content')
<x-page-header title="Vendedores" subtitle="Internos (salario + comisión) y externos (margen)">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.seller-settlements.index') }}">Liquidaciones</a>
        <a class="btn" href="{{ route('sales.sellers.create') }}">Nuevo vendedor</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('sales.sellers.index') }}" role="search" aria-label="Buscar vendedores">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Código, nombre, teléfono o email">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Buscar</button>
            @if (request('q'))
                <a class="btn btn-ghost" href="{{ route('sales.sellers.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Vendedor</th>
                <th title="Prefijo del número de venta">Prefijo</th>
                <th>Tipo</th>
                <th>Comisión</th>
                <th>Cliente vinculado</th>
                <th class="num">Ventas</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($sellers as $seller)
                <tr @class(['row-muted' => ! $seller->is_active])>
                    <td>
                        <a class="cell-title" href="{{ route('sales.sellers.show', $seller) }}">{{ $seller->name }}</a>
                        <span class="cell-sub mono">{{ $seller->code }}</span>
                    </td>
                    <td><span class="code-tag">{{ $seller->sale_prefix ?: 'V-' }}</span></td>
                    <td>{{ $seller->typeLabel() }}</td>
                    <td>{{ $seller->commissionSummary() }}</td>
                    <td>
                        @if ($seller->customer)
                            <a href="{{ route('sales.customers.show', $seller->customer) }}">{{ $seller->customer->name }}</a>
                            <span class="cell-sub mono">{{ $seller->customer->code }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td class="num">{{ $seller->sales_count }}</td>
                    <td>
                        <x-badge :tone="$seller->is_active ? 'ok' : 'neutral'">{{ $seller->is_active ? 'Activo' : 'Inactivo' }}</x-badge>
                    </td>
                    <td class="actions-cell">
                        <a class="btn btn-sm btn-ghost" href="{{ route('sales.sellers.edit', $seller) }}">Editar</a>
                        <a class="btn btn-sm btn-secondary" href="{{ route('sales.seller-settlements.create', ['seller_id' => $seller->id]) }}">Liquidar</a>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="8" title="Aún no hay vendedores.">Crea uno para asignarlo en ventas.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    @if ($sellers->hasPages())
        <div class="card-footer m-0">{{ $sellers->links() }}</div>
    @endif
</div>
@endsection
