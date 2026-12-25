@extends('layouts.app')

@section('title', $family->name)

@section('content')
@php $canManage = auth()->user()?->can('inventory.manage'); @endphp
<x-page-header :title="$family->name" :subtitle="$family->products->count().' variantes · stock total '.(int) $family->products->sum('stock_on_hand')" :back="route('inventory.families.index')" backLabel="Familias">
    @if ($reference && $canManage)
        <x-slot:actions>
            <a class="btn" href="{{ route('inventory.products.edit', $reference) }}">Editar lo compartido</a>
        </x-slot:actions>
    @endif
</x-page-header>

@if ($differences !== [])
    <x-alert tone="warn">
        Hay datos compartidos que no coinciden entre variantes ({{ collect(array_keys($differences))->map(fn ($f) => \App\Services\ProductFamilyService::FIELD_LABELS[$f] ?? $f)->implode(', ') }}).
        Al guardar cualquier variante se igualan todas con lo que guardes.
    </x-alert>
@endif

@if ($reference)
    <section class="card" aria-labelledby="fam-shared">
        <h2 id="fam-shared">Lo que comparten</h2>
        @if ($family->sharedGroups() === [])
            <p class="mt-0">Nada: cada variante se edita por separado. La familia solo las agrupa.</p>
        @else
            <dl class="dl-stack">
                @if ($family->shares('price'))
                    <div><dt>Venta</dt><dd>{{ money($reference->salePriceWithVat()) }} c/IVA</dd></div>
                    <div><dt>Mayoreo</dt><dd>{{ $reference->wholesale_price_without_vat === null ? '—' : money($reference->wholesalePriceWithVat()).' c/IVA' }}</dd></div>
                @endif
                @if ($family->shares('shipping'))
                    <div><dt>Envío gratis</dt><dd>{{ $reference->free_shipping ? 'Sí' : 'No' }}</dd></div>
                @endif
                @if ($family->shares('stock'))
                    <div><dt>Stock mínimo</dt><dd>{{ $reference->min_stock }}</dd></div>
                    <div><dt>On demand</dt><dd>{{ $reference->on_demand ? 'Sí' : 'No' }}</dd></div>
                @endif
                @if ($family->shares('suppliers'))
                    <div><dt>Proveedores</dt><dd>
                        @forelse ($reference->productSuppliers->sortByDesc('is_preferred') as $row)
                            <span class="cell-sub">{{ $row->supplier?->name }} · {{ money((float) $row->purchase_price) }}@if ($row->is_preferred) · preferido @endif</span>
                        @empty
                            —
                        @endforelse
                    </dd></div>
                @endif
            </dl>
            <p class="field-hint mb-0">Se editan desde cualquier variante: al guardar, se aplican a todas. Lo demás (y las promociones) es de cada variante.</p>
        @endif
        @if ($canManage)
            <details class="mt-3">
                <summary>Cambiar qué comparten</summary>
                <div class="mt-2">
                    @include('inventory.families._shared', ['shared' => $family->sharedGroups(), 'form' => 'fam-update'])
                    <p class="field-hint">Si activas algo que hoy es distinto entre variantes, se iguala la próxima vez que guardes una de ellas.</p>
                    <button form="fam-update" class="btn btn-secondary" type="submit">Guardar</button>
                </div>
            </details>
        @endif
    </section>
@endif

<section class="card card-flush" aria-labelledby="fam-variants">
    <div class="card-header"><h2 id="fam-variants">Variantes</h2></div>
    <form method="POST" action="{{ route('inventory.families.update', $family) }}" id="fam-update">
        @csrf
        @method('PUT')
    </form>
    <x-table>
        <thead><tr><th>Variante</th><th>Código</th><th>Nombre</th><th class="num">Venta</th><th class="num">Stock</th><th>Promo</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
        <tbody>
            @foreach ($family->products as $product)
                <tr @class(['row-muted' => ! $product->is_active])>
                    <td>
                        @if ($canManage)
                            <input form="fam-update" type="text" name="variants[{{ $product->id }}]" value="{{ $product->variant }}" maxlength="60" style="max-width:10rem" aria-label="Variante de {{ $product->code }}">
                        @else
                            {{ $product->variant ?: '—' }}
                        @endif
                    </td>
                    <td class="mono"><a href="{{ route('inventory.products.show', $product) }}">{{ $product->code }}</a></td>
                    <td>{{ $product->name }}</td>
                    <td class="num">{{ money($product->salePriceWithVat()) }}</td>
                    <td class="num">{{ (int) $product->stock_on_hand }}</td>
                    <td>@if ($product->hasActivePromo()) <x-badge tone="accent">{{ $product->promoBadgeLabel() }}</x-badge> @else — @endif</td>
                    <td><x-badge :tone="$product->is_active ? 'ok' : 'neutral'">{{ $product->is_active ? 'Activo' : 'Inactivo' }}</x-badge></td>
                    <td class="actions-cell">
                        <div class="cluster cluster-end">
                            <a class="btn btn-sm btn-ghost" href="{{ route('inventory.stock.create', ['product_id' => $product->id]) }}">Stock</a>
                            @if ($canManage)
                                <a class="btn btn-sm btn-secondary" href="{{ route('inventory.products.edit', $product) }}">Editar</a>
                                <form method="POST" action="{{ route('inventory.families.detach', [$family, $product]) }}" class="m-0"
                                      onsubmit="return confirm(@js('¿Sacar '.$product->code.' de la familia? Conserva sus datos y se edita por separado.'))">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-danger-outline" type="submit">Quitar</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
    @if ($canManage)
        <div class="card-body">
            <div class="cluster">
                <x-field label="Nombre de la familia" for="fam-name" class="mb-0">
                    <input form="fam-update" id="fam-name" type="text" name="name" value="{{ $family->name }}" maxlength="255" required>
                </x-field>
                <button form="fam-update" class="btn btn-secondary" type="submit" style="align-self:flex-end">Guardar nombres</button>
            </div>
        </div>
    @endif
</section>

@if ($canManage)
    <div class="grid-2">
        <section class="card" aria-labelledby="fam-add">
            <h2 id="fam-add">Agregar color o variante</h2>
            <p class="field-hint mt-0">Se crea copiando precio, envío, proveedores y promos de {{ $reference?->variant ?: 'la primera variante' }}. Solo pon la variante y el código; luego ajusta lo que no compartan.</p>
            <form method="POST" action="{{ route('inventory.families.variants.store', $family) }}">
                @csrf
                <x-field label="Variante" for="v-variant" required>
                    <input id="v-variant" type="text" name="variant" value="{{ old('variant') }}" maxlength="60" placeholder="Ej. VERDE" required>
                </x-field>
                <x-field label="Código" for="v-code" required>
                    <input id="v-code" type="text" name="code" value="{{ old('code') }}" maxlength="50" placeholder="Ej. ACELE-RA-ACERBIS-V" class="mono" required>
                </x-field>
                <x-field label="Nombre (opcional)" for="v-name" hint="Si lo dejas vacío: nombre de la familia + variante.">
                    <input id="v-name" type="text" name="name" value="{{ old('name') }}" maxlength="255">
                </x-field>
                <button class="btn" type="submit">Crear variante</button>
            </form>
        </section>

        <section class="card" aria-labelledby="fam-attach">
            <h2 id="fam-attach">Agregar un producto que ya existe</h2>
            <p class="field-hint mt-0">Para un color que ya creaste por separado. Conserva su código y stock.</p>
            <form method="GET" action="{{ route('inventory.families.merge', $family) }}">
                <x-field label="Producto" for="m-product">
                    <select id="m-product" name="product" required data-placeholder="Buscar producto…">
                        <option value="">— Selecciona —</option>
                        @foreach ($available as $option)
                            <option value="{{ $option->id }}">{{ $option->code }} — {{ $option->name }}</option>
                        @endforeach
                    </select>
                </x-field>
                <button class="btn btn-secondary" type="submit">Revisar y agregar</button>
            </form>
        </section>
    </div>

    <section class="card" aria-labelledby="fam-delete">
        <h2 id="fam-delete">Deshacer familia</h2>
        <p class="mt-0">Los productos se quedan como están (precio, stock, todo). Solo dejan de compartir datos.</p>
        <form method="POST" action="{{ route('inventory.families.destroy', $family) }}" onsubmit="return confirm(@js('¿Deshacer la familia '.$family->name.'?'))">
            @csrf
            @method('DELETE')
            <button class="btn btn-danger-outline" type="submit">Deshacer familia</button>
        </form>
    </section>
@endif
@endsection
