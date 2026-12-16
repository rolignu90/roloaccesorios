@extends('layouts.app')

@section('title', 'Tiendas')

@section('content')
<x-page-header title="Tiendas" subtitle="Datos del ticket, vendedor por defecto y prefijo de cada tienda física. El inventario es compartido.">
    <x-slot:actions>
        <a class="btn" href="{{ route('settings.stores.create') }}">Nueva tienda</a>
    </x-slot:actions>
</x-page-header>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Tienda</th>
                <th>Dirección / teléfono</th>
                <th>Vendedor (prefijo)</th>
                <th class="num" title="Ventas registradas en el punto de venta de esta tienda">Ventas</th>
                <th>Caja</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($stores as $store)
                <tr @class(['row-muted' => ! $store->is_active])>
                    <td>
                        <span class="cell-title">{{ $store->name }}</span>
                        @if ($store->tax_id)<span class="cell-sub">NIT/NRC {{ $store->tax_id }}</span>@endif
                    </td>
                    <td>
                        {{ $store->address ?: '—' }}
                        <span class="cell-sub">{{ $store->phone }}</span>
                    </td>
                    <td>
                        {{ $store->seller?->name ?? '—' }}
                        @if ($store->seller)<span class="cell-sub mono">{{ $store->seller->sale_prefix }}</span>@endif
                    </td>
                    <td class="num">{{ $store->store_sales_count }}</td>
                    <td>
                        @if (in_array($store->id, $openStoreIds, true))
                            <x-badge tone="ok">Abierta</x-badge>
                        @else
                            <x-badge tone="neutral">Cerrada</x-badge>
                        @endif
                    </td>
                    <td>
                        @if ($store->is_active)
                            <x-badge tone="ok">Activa</x-badge>
                        @else
                            <x-badge tone="neutral">Inactiva</x-badge>
                        @endif
                    </td>
                    <td class="actions-cell"><a class="btn btn-sm btn-secondary" href="{{ route('settings.stores.edit', $store) }}">Editar</a></td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Aún no hay tiendas">Crea la primera para vender en el punto de venta.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</div>
@endsection
