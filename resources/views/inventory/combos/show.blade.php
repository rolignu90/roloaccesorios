@extends('layouts.app')

@section('title', $combo->name)

@section('content')
<x-page-header :title="$combo->name" :subtitle="'Código '.$combo->code" :back="route('inventory.combos.index')" backLabel="Combos">
    @if ($combo->free_shipping || ! $combo->is_active)
        <div class="cluster mt-2">
            @if ($combo->free_shipping)
                <x-badge tone="info">Envío gratis</x-badge>
            @endif
            @unless ($combo->is_active)
                <x-badge tone="neutral">Inactivo</x-badge>
            @endunless
        </div>
    @endif
    <x-slot:actions>
        <form method="POST" action="{{ route('inventory.combos.duplicate', $combo) }}" class="m-0">
            @csrf
            <button class="btn btn-secondary" type="submit">Duplicar</button>
        </form>
        <a class="btn" href="{{ route('inventory.combos.edit', $combo) }}">Editar</a>
    </x-slot:actions>
</x-page-header>

<div class="kpis">
    <x-kpi label="Precio c/IVA" :value="money($combo->salePriceWithVat())" accent />
    <x-kpi label="Combos disponibles" :value="(int) $combo->available_stock" hint="Hasta este número con el stock actual" />
    <x-kpi label="Productos" :value="$combo->items->count()" />
</div>

@if ($combo->description)
    <div class="card mb-4">
        <p class="m-0">{{ $combo->description }}</p>
    </div>
@endif

<section class="card card-flush" aria-labelledby="combo-items">
    <div class="card-header">
        <h2 id="combo-items">Componentes</h2>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="num">Cant. por combo</th>
                <th class="num">Stock actual</th>
                <th class="num" title="Precio c/IVA del producto vendido solo (con su promo vigente)">Precio individual c/IVA</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($combo->items as $item)
                <tr>
                    <td>
                        <a class="cell-title" href="{{ route('inventory.products.show', $item->product) }}">{{ $item->product?->name }}</a>
                        <span class="cell-sub">{{ $item->product?->code }}</span>
                    </td>
                    <td class="num">{{ (int) $item->quantity }}</td>
                    <td class="num">{{ (int) ($item->product?->stock_on_hand ?? 0) }}</td>
                    <td class="num">
                        @if ($item->product)
                            <x-money :value="$item->product->effectiveSalePriceWithVat()" />
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
</section>

@if ($combo->is_active)
    <form method="POST" action="{{ route('inventory.combos.destroy', $combo) }}" class="mt-4" onsubmit="return confirm('¿Desactivar este combo?')">
        @csrf
        @method('DELETE')
        <button class="btn btn-danger-outline" type="submit">Desactivar combo</button>
    </form>
@endif
@endsection
