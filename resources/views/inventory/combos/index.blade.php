@extends('layouts.app')

@section('title', 'Combos')

@section('content')
<x-page-header title="Combos" subtitle="Varios productos a un solo precio c/IVA. Al vender se descuenta el stock de cada producto.">
    <x-slot:actions>
        <a class="btn" href="{{ route('inventory.combos.create') }}">Nuevo combo</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card filters" method="GET" action="{{ route('inventory.combos.index') }}" role="search" aria-label="Buscar combos">
    <x-field label="Buscar" for="f-q" class="filter-wide">
        <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Código o nombre">
    </x-field>
    <div class="filters-actions">
        <label class="check"><input type="checkbox" name="show_inactive" value="1" @checked(request()->boolean('show_inactive'))> Ver inactivos</label>
        <button class="btn" type="submit">Buscar</button>
        @if (request()->filled('q') || request()->boolean('show_inactive'))
            <a class="btn btn-ghost" href="{{ route('inventory.combos.index') }}">Limpiar</a>
        @endif
    </div>
</form>

<div class="card card-flush">
    <x-table>
        <thead>
            <tr>
                <th>Combo</th>
                <th>Productos</th>
                <th class="num" title="Precio de venta del combo, con IVA">Precio c/IVA</th>
                <th>Envío</th>
                <th class="num" title="Cuántos combos completos alcanzan con el stock actual de sus productos">Stock combos</th>
                <th>Estado</th>
                <th><span class="sr-only">Acciones</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($combos as $combo)
                <tr @class(['row-muted' => ! $combo->is_active])>
                    <td>
                        <a class="cell-title" href="{{ route('inventory.combos.show', $combo) }}">{{ $combo->name }}</a>
                        <span class="cell-sub">{{ $combo->code }}</span>
                    </td>
                    <td>
                        @foreach ($combo->items as $item)
                            <span class="cell-sub">
                                {{ (int) $item->quantity }}× {{ $item->product?->code }} — {{ $item->product?->name }}
                            </span>
                        @endforeach
                    </td>
                    <td class="num"><x-money :value="$combo->salePriceWithVat()" /></td>
                    <td>
                        @if ($combo->free_shipping)
                            <x-badge tone="info">Envío gratis</x-badge>
                        @else
                            <span class="faint">—</span>
                        @endif
                    </td>
                    <td class="num">{{ (int) $combo->available_stock }}</td>
                    <td>
                        <x-badge :tone="$combo->is_active ? 'ok' : 'neutral'">{{ $combo->is_active ? 'Activo' : 'Inactivo' }}</x-badge>
                    </td>
                    <td class="actions-cell">
                        <div class="actions">
                            <a class="btn btn-sm btn-secondary" href="{{ route('inventory.combos.edit', $combo) }}">Editar</a>
                            <form method="POST" action="{{ route('inventory.combos.duplicate', $combo) }}" class="m-0">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-ghost">Duplicar</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <x-empty :colspan="7" title="Sin combos aún">Crea uno con «Nuevo combo».</x-empty>
            @endforelse
        </tbody>
    </x-table>
</div>
{{ $combos->links() }}
@endsection
