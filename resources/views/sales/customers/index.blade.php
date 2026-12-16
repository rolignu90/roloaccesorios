@extends('layouts.app')

@section('title', 'Clientes')

@section('content')
<x-page-header title="Clientes" subtitle="Clientes para el módulo de ventas">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.customers.index', ['returns' => 1]) }}">
            Con devoluciones ({{ (int) $returnsCustomersCount }})
        </a>
        <a class="btn" href="{{ route('sales.customers.create') }}">Nuevo cliente</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('sales.customers.index') }}" role="search" aria-label="Filtrar clientes">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Código, nombre, documento o teléfono">
        </x-field>
        <x-field label="Devoluciones" for="f-returns">
            <select id="f-returns" name="returns" data-no-search>
                <option value="">Todos</option>
                <option value="1" @selected($onlyReturns)>Solo con devoluciones</option>
            </select>
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Buscar</button>
            @if ($onlyReturns || request('q'))
                <a class="btn btn-ghost" href="{{ route('sales.customers.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

@if ($onlyReturns)
    <x-alert tone="danger">Mostrando clientes con al menos una venta en devolución.</x-alert>
@endif

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Cliente</th>
                <th>Documento</th>
                <th>Teléfono</th>
                <th class="num" title="Ventas del cliente que terminaron en devolución">Devoluciones</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($customers as $customer)
                <tr @class(['row-muted' => ! $customer->is_active])>
                    <td>
                        <a class="cell-title" href="{{ route('sales.customers.show', $customer) }}">{{ $customer->name }}</a>
                        <span class="cell-sub mono">{{ $customer->code }}</span>
                    </td>
                    <td class="nowrap">
                        {{ $customer->document_type }}
                        @if ($customer->document_type !== 'N/A' && $customer->document_number)
                            {{ $customer->document_number }}
                        @endif
                    </td>
                    <td class="nowrap">{{ $customer->phone ?: '—' }}</td>
                    <td class="num">
                        @if ((int) $customer->returns_count > 0)
                            <x-badge tone="danger">{{ (int) $customer->returns_count }}</x-badge>
                            @if ($customer->last_return_at)
                                <span class="cell-sub">Última {{ \Illuminate\Support\Carbon::parse($customer->last_return_at)->format('d/m/Y') }}</span>
                            @endif
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>
                        <x-badge :tone="$customer->is_active ? 'ok' : 'neutral'">{{ $customer->is_active ? 'Activo' : 'Inactivo' }}</x-badge>
                    </td>
                    <td class="actions-cell">
                        <a class="btn btn-sm btn-ghost" href="{{ route('sales.customers.show', $customer) }}">Ver</a>
                        <a class="btn btn-sm btn-secondary" href="{{ route('sales.customers.edit', $customer) }}">Editar</a>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="6" :title="$onlyReturns ? 'No hay clientes con devoluciones.' : 'Aún no hay clientes.'">
                    @unless ($onlyReturns)
                        Crea uno con «Nuevo cliente».
                    @endunless
                </x-empty>
            @endforelse
        </tbody>
    </x-table>
    @if ($customers->hasPages())
        <div class="card-footer m-0">{{ $customers->links() }}</div>
    @endif
</div>
@endsection
