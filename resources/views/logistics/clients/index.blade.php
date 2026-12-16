@extends('layouts.app')

@section('title', 'Clientes logísticos')

@section('content')
<x-page-header title="Clientes logísticos" subtitle="Empresas que usan tu cuenta {{ courier_name() }} · comisión por envío">
    <x-slot:actions>
        @can('logistics.settlements')
            <a class="btn btn-secondary" href="{{ route('logistics.settlements.index') }}">Liquidaciones</a>
        @endcan
        @can('logistics.clients')
            <a class="btn" href="{{ route('logistics.clients.create') }}">Nueva empresa</a>
        @endcan
    </x-slot:actions>
</x-page-header>

<form class="card filter-card" method="GET" action="{{ route('logistics.clients.index') }}" role="search" aria-label="Buscar empresas">
    <div class="filters">
        <x-field label="Buscar" for="f-q" class="filter-wide">
            <input id="f-q" type="text" name="q" value="{{ request('q') }}" placeholder="Código, nombre, teléfono o email">
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Buscar</button>
            @if (filled(request('q')))
                <a class="btn btn-ghost" href="{{ route('logistics.clients.index') }}">Limpiar</a>
            @endif
        </div>
    </div>
</form>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Código</th>
                <th>Nombre</th>
                <th title="Tu comisión por envío; se descuenta del COD">Tu comisión</th>
                <th>Courier por defecto</th>
                <th class="num">Envíos</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($clients as $client)
                <tr @class(['row-muted' => ! $client->is_active])>
                    <td><span class="code-tag">{{ $client->code }}</span></td>
                    <td><a class="strong" href="{{ route('logistics.clients.show', $client) }}">{{ $client->name }}</a></td>
                    <td>{{ $client->commissionSummary() }}</td>
                    <td>{{ $client->defaultShippingCarrier?->name ?? '—' }}</td>
                    <td class="num">{{ $client->shipments_count }}</td>
                    <td>
                        <x-badge :tone="$client->is_active ? 'ok' : 'neutral'">{{ $client->is_active ? 'Activo' : 'Inactivo' }}</x-badge>
                    </td>
                    <td class="actions-cell">
                        @can('logistics.create')
                            <a class="btn btn-sm btn-ghost" href="{{ route('logistics.shipments.create', ['client_id' => $client->id]) }}">Nuevo envío</a>
                        @endcan
                        @can('logistics.clients')
                            <a class="btn btn-sm btn-ghost" href="{{ route('logistics.clients.edit', $client) }}">Editar</a>
                        @endcan
                    </td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Sin clientes logísticos aún">Crea una empresa para registrar sus envíos.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    <div class="card-footer">{{ $clients->links() }}</div>
</div>
@endsection
