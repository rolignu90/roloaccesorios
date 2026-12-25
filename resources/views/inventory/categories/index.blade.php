@extends('layouts.app')

@section('title', 'Categorías')

@section('content')
<x-page-header title="Categorías" subtitle="Organizan la tienda en línea: categoría principal (p. ej. Motos) y subcategorías (Espejos, Manubrios…). Las variantes de una familia siempre van juntas." />

<div class="grid-2">
    <div>
        <section class="card card-flush" aria-labelledby="cat-tree">
            <div class="card-header">
                <h2 id="cat-tree">Árbol</h2>
                <span class="muted">{{ $uncategorized }} producto(s) activos sin categoría</span>
            </div>
            <x-table class="table-compact">
                <thead>
                    <tr>
                        <th>Categoría</th>
                        <th class="num">Orden</th>
                        <th class="num">Productos</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tree as $root)
                        <tr @class(['is-selected' => $selected?->id === $root->id])>
                            <td><a class="cell-title" href="{{ route('inventory.categories.index', ['category' => $root->id]) }}"><strong>{{ $root->name }}</strong></a>
                                @unless ($root->is_active) <x-badge tone="neutral">Oculta en tienda</x-badge>@endunless
                            </td>
                            <td class="num">{{ $root->sort_order }}</td>
                            <td class="num">{{ $root->products_count + $root->children->sum('products_count') }}</td>
                        </tr>
                        @foreach ($root->children as $child)
                            <tr @class(['is-selected' => $selected?->id === $child->id])>
                                <td style="padding-left:2rem"><a class="cell-title" href="{{ route('inventory.categories.index', ['category' => $child->id]) }}">└ {{ $child->name }}</a>
                                    @if (! $child->is_active)
                                        <x-badge tone="neutral">Oculta en tienda</x-badge>
                                    @elseif (! $root->is_active)
                                        <x-badge tone="neutral" plain>Oculta por {{ $root->name }}</x-badge>
                                    @endif
                                </td>
                                <td class="num">{{ $child->sort_order }}</td>
                                <td class="num">{{ $child->products_count }}</td>
                            </tr>
                        @endforeach
                    @empty
                        <x-empty :colspan="3" title="Sin categorías">Crea la primera abajo, por ejemplo «Motos».</x-empty>
                    @endforelse
                </tbody>
            </x-table>
        </section>

        <form class="card" method="POST" action="{{ route('inventory.categories.store') }}" aria-labelledby="cat-new">
            @csrf
            <h2 id="cat-new">Nueva categoría</h2>
            <div class="grid-3">
                <x-field label="Nombre" for="new-name" required>
                    <input id="new-name" type="text" name="name" maxlength="80" required placeholder="Ej. Espejos">
                </x-field>
                <x-field label="Dentro de" for="new-parent" hint="Vacío = categoría principal.">
                    <select id="new-parent" name="parent_id">
                        <option value="">— Principal —</option>
                        @foreach ($tree as $root)
                            <option value="{{ $root->id }}" @selected(($selected?->parent_id ?? $selected?->id) === $root->id)>{{ $root->name }}</option>
                        @endforeach
                    </select>
                </x-field>
                <x-field label="Orden" for="new-order" hint="Menor sale primero.">
                    <input id="new-order" type="number" name="sort_order" min="0" max="999" value="0">
                </x-field>
            </div>
            <div class="form-actions"><button class="btn" type="submit">Crear</button></div>
        </form>
    </div>

    <div>
        @if (! $selected)
            <div class="card">
                <x-empty title="Elige una categoría">Selecciónala en el árbol para ver sus productos y agregar más.</x-empty>
            </div>
        @else
            <form class="card" method="POST" action="{{ route('inventory.categories.update', $selected) }}" aria-labelledby="cat-edit">
                @csrf
                @method('PUT')
                <h2 id="cat-edit">{{ $selected->fullName() }}</h2>
                <p class="muted">
                    @if ($selected->isVisible())
                        <x-badge tone="ok">Activa</x-badge> Sus productos se ven en la tienda en línea.
                    @elseif (! $selected->is_active)
                        <x-badge tone="neutral">Desactivada</x-badge> Sus productos{{ $selected->isRoot() ? ' y subcategorías' : '' }} no aparecen en la tienda; el inventario y las ventas siguen igual.
                    @else
                        <x-badge tone="neutral">Oculta</x-badge> Está activa, pero su principal «{{ $selected->parent->name }}» está desactivada.
                    @endif
                </p>
                <div class="grid-3">
                    <x-field label="Nombre" for="edit-name" required>
                        <input id="edit-name" type="text" name="name" maxlength="80" required value="{{ old('name', $selected->name) }}">
                    </x-field>
                    <x-field label="Dentro de" for="edit-parent">
                        <select id="edit-parent" name="parent_id">
                            <option value="">— Principal —</option>
                            @foreach ($tree as $root)
                                @continue($root->id === $selected->id)
                                <option value="{{ $root->id }}" @selected($selected->parent_id === $root->id)>{{ $root->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Orden" for="edit-order">
                        <input id="edit-order" type="number" name="sort_order" min="0" max="999" value="{{ old('sort_order', $selected->sort_order) }}">
                    </x-field>
                </div>
                <div class="form-actions">
                    <button class="btn" type="submit">Guardar</button>
                    @can('settings.stores')
                        <a class="btn btn-secondary" href="{{ route('settings.online-store.categories') }}">Activar o desactivar en tienda</a>
                    @endcan
                    <button class="btn btn-ghost text-danger" type="submit" form="cat-delete">Borrar categoría</button>
                </div>
            </form>
            <form id="cat-delete" method="POST" action="{{ route('inventory.categories.destroy', $selected) }}" onsubmit="return confirm('¿Borrar la categoría? Sus productos quedan sin categoría.')">
                @csrf
                @method('DELETE')
            </form>

            <section class="card card-flush" aria-labelledby="cat-products">
                <div class="card-header">
                    <h2 id="cat-products">En esta categoría ({{ $inCategory->count() }})</h2>
                </div>
                <x-table class="table-compact">
                    <tbody>
                        @forelse ($inCategory as $row)
                            <tr>
                                <td>
                                    <a class="cell-title" href="{{ route('inventory.products.show', $row['product']) }}">{{ $row['name'] }}</a>
                                    <span class="cell-sub">{{ $row['variants'] > 1 ? $row['variants'].' variantes · ' : '' }}{{ $row['codes'] }}</span>
                                </td>
                                <td class="actions-cell">
                                    <form method="POST" action="{{ route('inventory.categories.products.destroy', [$selected, $row['product']]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-ghost text-danger" type="submit">Quitar</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <x-empty :colspan="2" title="Vacía">Agrega productos abajo.</x-empty>
                        @endforelse
                    </tbody>
                </x-table>
            </section>

            <section class="card card-flush" aria-labelledby="cat-add">
                <div class="card-header">
                    <h2 id="cat-add">Agregar productos</h2>
                </div>
                <div class="card-body">
                    <form class="filters" method="GET" action="{{ route('inventory.categories.index') }}" role="search" aria-label="Buscar producto">
                        <input type="hidden" name="category" value="{{ $selected->id }}">
                        <x-field label="Buscar" for="f-q" class="filter-wide">
                            <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Código o nombre">
                        </x-field>
                        <label class="check"><input type="checkbox" name="all" value="1" @checked(request()->boolean('all'))> Incluir los que ya tienen otra categoría</label>
                        <div class="filters-actions"><button class="btn btn-secondary" type="submit">Buscar</button></div>
                    </form>
                </div>
                <form method="POST" action="{{ route('inventory.categories.products.store', $selected) }}">
                    @csrf
                    @error('product_ids')<p class="field-error card-body">{{ $message }}</p>@enderror
                    @if ($available->isEmpty())
                        <x-empty title="Nada que agregar">{{ request()->boolean('all') ? 'No hay productos con esa búsqueda.' : 'Todos los productos activos ya tienen categoría. Marca «Incluir los que ya tienen otra categoría» para moverlos.' }}</x-empty>
                    @else
                        {{-- One-off: cap the pick list height so the submit button stays in view. --}}
                        <div style="max-height:420px;overflow:auto">
                            <table class="table-compact">
                                <tbody>
                                    @foreach ($available as $row)
                                        <tr>
                                            <td><input id="cat-pick-{{ $row['product']->id }}" type="checkbox" name="product_ids[]" value="{{ $row['product']->id }}"></td>
                                            <td>
                                                <label for="cat-pick-{{ $row['product']->id }}" class="cell-title m-0">{{ $row['name'] }}</label>
                                                <span class="cell-sub">
                                                    {{ $row['variants'] > 1 ? $row['variants'].' variantes · ' : '' }}{{ $row['codes'] }}
                                                    @if ($row['product']->category) · ahora en {{ $row['product']->category->fullName() }}@endif
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="card-body form-actions mt-0">
                            <button class="btn" type="submit">Agregar a «{{ $selected->name }}»</button>
                        </div>
                    @endif
                </form>
            </section>
        @endif
    </div>
</div>
@endsection
