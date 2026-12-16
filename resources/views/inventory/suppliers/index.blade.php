@extends('layouts.app')

@section('title', 'Proveedores')

@section('content')
<x-page-header title="Proveedores" subtitle="Catálogo de proveedores del inventario">
    <x-slot:actions>
        <a class="btn" href="{{ route('inventory.suppliers.create') }}">Nuevo proveedor</a>
    </x-slot:actions>
</x-page-header>

<div class="card card-flush">
    <div class="card-header">
        <h2>Listado</h2>
        <span class="muted">{{ $suppliers->total() }} proveedor(es)</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Código</th>
                <th>Nombre</th>
                <th>Contacto</th>
                <th>Teléfono</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($suppliers as $supplier)
                <tr @class(['row-muted' => ! $supplier->is_active])>
                    <td class="mono nowrap">{{ $supplier->code }}</td>
                    <td><a class="cell-title" href="{{ route('inventory.suppliers.show', $supplier) }}">{{ $supplier->name }}</a></td>
                    <td>{{ $supplier->contact_name ?: '—' }}</td>
                    <td class="tabular nowrap">{{ $supplier->phone ?: '—' }}</td>
                    <td>
                        <x-badge :tone="$supplier->is_active ? 'ok' : 'neutral'">{{ $supplier->is_active ? 'Activo' : 'Inactivo' }}</x-badge>
                    </td>
                    <td class="actions-cell">
                        <a class="btn btn-sm btn-secondary" href="{{ route('inventory.suppliers.edit', $supplier) }}">Editar</a>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="6" title="Aún no hay proveedores">Crea el primero con “Nuevo proveedor”.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    @if ($suppliers->hasPages())
        <div class="card-footer">{{ $suppliers->links() }}</div>
    @endif
</div>
@endsection
