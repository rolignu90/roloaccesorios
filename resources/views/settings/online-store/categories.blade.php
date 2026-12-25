@extends('layouts.app')

@section('title', 'Categorías de la tienda')

@section('content')
<x-page-header title="Categorías de la tienda" subtitle="Enciende o apaga lo que ven los clientes en roloaccesorios.com. Al apagar una categoría sus productos salen de la tienda, pero el inventario y las ventas siguen igual. Apagar una principal oculta también sus subcategorías." />

<section class="card card-flush form-narrow" aria-labelledby="store-cat-tree">
    <div class="card-header">
        <h2 id="store-cat-tree">Árbol</h2>
        @can('inventory.manage')
            <a class="btn btn-sm btn-ghost" href="{{ route('inventory.categories.index') }}">Crear o editar categorías</a>
        @endcan
    </div>
    <x-table class="table-compact">
        <thead>
            <tr>
                <th>Categoría</th>
                <th class="num">Productos</th>
                <th>En tienda</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tree as $root)
                <tr @class(['is-hidden' => ! $root->is_active])>
                    <td><strong>{{ $root->name }}</strong></td>
                    <td class="num">{{ $root->products_count + $root->children->sum('products_count') }}</td>
                    <td>@include('settings.online-store._category-switch', ['category' => $root])</td>
                </tr>
                @foreach ($root->children as $child)
                    <tr @class(['is-hidden' => ! $child->is_active || ! $root->is_active])>
                        <td style="padding-left:2rem">└ {{ $child->name }}</td>
                        <td class="num">{{ $child->products_count }}</td>
                        <td>
                            @if ($root->is_active)
                                @include('settings.online-store._category-switch', ['category' => $child])
                            @else
                                <span class="muted">Oculta por {{ $root->name }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            @empty
                <x-empty :colspan="3" title="Sin categorías">Créalas en Inventario → Categorías.</x-empty>
            @endforelse
        </tbody>
    </x-table>
    <p class="card-body muted mt-0">{{ $uncategorized }} producto(s) activos sin categoría: siempre se muestran en la tienda.</p>
</section>
@endsection
