@extends('layouts.app')

@section('title', 'Promociones')

@section('content')
@php
    $filterQuery = array_filter([
        'q' => request('q'),
        'channel' => $channel !== 'any' ? $channel : null,
        'show_inactive' => request()->boolean('show_inactive') ? '1' : null,
    ]);
@endphp

<x-page-header title="Promociones por canal" subtitle="1) Selecciona productos · 2) Activa, desactiva o edita HUB / envíos / web en lote. Montos c/IVA." :back="route('inventory.products.index')" backLabel="Productos">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.products.bulk-prices') }}">Precios masivos</a>
    </x-slot:actions>
</x-page-header>

@if ($errors->any())
    <x-alert tone="danger">{{ $errors->first() }}</x-alert>
@endif

<form class="card filter-card filters" method="GET" action="{{ route('inventory.products.bulk-promos') }}" role="search" aria-label="Filtrar productos">
    <x-field label="Buscar" for="f-q" class="filter-wide">
        <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Código o nombre">
    </x-field>
    <x-field label="Mostrar" for="channel">
        <select id="channel" name="channel" data-no-search>
            <option value="any" @selected($channel === 'any')>Con alguna promo</option>
            @foreach ($channelLabels as $key => $label)
                <option value="{{ $key }}" @selected($channel === $key)>Solo {{ $label }}</option>
            @endforeach
            <option value="all" @selected($channel === 'all')>Todos los productos</option>
        </select>
    </x-field>
    <x-field label="Estado" for="f-show-inactive">
        <select id="f-show-inactive" name="show_inactive" data-no-search>
            <option value="0" @selected(! request()->boolean('show_inactive'))>Solo activos</option>
            <option value="1" @selected(request()->boolean('show_inactive'))>Incluir inactivos</option>
        </select>
    </x-field>
    <div class="filters-actions">
        <button class="btn" type="submit">Filtrar</button>
        @if (! empty($filterQuery))
            <a class="btn btn-ghost" href="{{ route('inventory.products.bulk-promos') }}">Limpiar</a>
        @endif
    </div>
</form>

@if ($products->isEmpty())
    <div class="card"><x-empty title="Sin productos">No hay productos con esos filtros.</x-empty></div>
@else
    <form method="POST" action="{{ route('inventory.products.bulk-promos.apply') }}" id="bulk-apply-form">
        @csrf
        @foreach ($filterQuery as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <div id="selected-ids"></div>

        <section class="card card-flush mb-4" id="bulk-panel" hidden aria-labelledby="bulk-panel-title">
            <div class="card-header">
                <div>
                    <h2 id="bulk-panel-title">Acción masiva · <span id="selected-count">0</span> seleccionado(s)</h2>
                    <span class="muted">Por canal: deja “No cambiar”, desactiva, o activa/edita con tipo y valor.</span>
                </div>
                <div class="actions">
                    <button class="btn" type="submit" id="apply-btn">Aplicar a seleccionados</button>
                </div>
            </div>

            <div class="card-body grid-3">
                @foreach ($channelLabels as $channelKey => $label)
                    <fieldset class="m-0" data-bulk-channel="{{ $channelKey }}">
                        <legend>{{ $label }}</legend>
                        <div class="field">
                            <label for="action-{{ $channelKey }}">Acción</label>
                            <select
                                id="action-{{ $channelKey }}"
                                name="channels[{{ $channelKey }}][action]"
                                data-bulk-action
                                data-no-search
                            >
                                <option value="keep" selected>No cambiar</option>
                                <option value="off">Desactivar</option>
                                <option value="on">Activar / editar</option>
                            </select>
                        </div>
                        <div class="grid-2">
                            <div class="field mb-0" data-bulk-fields>
                                <label for="type-{{ $channelKey }}">Tipo</label>
                                <select
                                    id="type-{{ $channelKey }}"
                                    name="channels[{{ $channelKey }}][type]"
                                    data-bulk-type
                                    data-no-search
                                    disabled
                                >
                                    <option value="amount">Monto c/IVA</option>
                                    <option value="percent">% descuento</option>
                                </select>
                            </div>
                            <div class="field mb-0" data-bulk-fields>
                                <label for="value-{{ $channelKey }}">Valor</label>
                                <input
                                    id="value-{{ $channelKey }}"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    name="channels[{{ $channelKey }}][value]"
                                    data-bulk-value
                                    placeholder="—"
                                    disabled
                                >
                            </div>
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </section>

        <section class="card card-flush" aria-labelledby="bulk-list-title">
            <div class="card-header">
                <div>
                    <h2 id="bulk-list-title">{{ $products->count() }} producto{{ $products->count() === 1 ? '' : 's' }}</h2>
                    <span class="muted">Marca los que quieras tocar. Cada canal muestra su promo actual y el precio final c/IVA.</span>
                </div>
                <label class="check small">
                    <input type="checkbox" id="select-all">
                    Seleccionar todos
                </label>
            </div>

            <x-table class="table-compact">
                <thead>
                    <tr>
                        <th><span class="sr-only">Seleccionar</span></th>
                        <th>Producto</th>
                        <th class="num" title="Precio de venta normal, con IVA">Venta c/IVA</th>
                        @foreach ($channelLabels as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr>
                            <td>
                                <input
                                    type="checkbox"
                                    class="row-pick"
                                    value="{{ $product->id }}"
                                    aria-label="Seleccionar {{ $product->code }}"
                                >
                            </td>
                            <td>
                                <span class="cell-title">{{ $product->code }}</span>
                                <a class="cell-sub" href="{{ route('inventory.products.edit', $product) }}">{{ $product->name }}</a>
                                @unless ($product->is_active)
                                    <x-badge tone="neutral">Inactivo</x-badge>
                                @endunless
                            </td>
                            <td class="num"><x-money :value="$product->salePriceWithVat()" /></td>
                            @foreach ($channelLabels as $channelKey => $label)
                                @php $promo = $product->promoFor($channelKey); @endphp
                                <td>
                                    @if ($promo)
                                        <x-badge tone="accent">{{ $product->promoBadgeLabel($channelKey) }}</x-badge>
                                        <span class="cell-sub tabular">{{ money($product->effectiveSalePriceWithVat($channelKey)) }}</span>
                                    @else
                                        <span class="faint">Sin promo</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
        </section>
    </form>
@endif

<script>
(() => {
    const form = document.getElementById('bulk-apply-form');
    if (!form) return;

    const panel = document.getElementById('bulk-panel');
    const countEl = document.getElementById('selected-count');
    const idsBox = document.getElementById('selected-ids');
    const selectAll = document.getElementById('select-all');
    const applyBtn = document.getElementById('apply-btn');

    const picks = () => [...form.querySelectorAll('.row-pick:checked')].map((el) => el.value);

    const refreshSelection = () => {
        const ids = picks();
        if (countEl) countEl.textContent = String(ids.length);
        if (panel) panel.hidden = ids.length === 0;
        if (idsBox) {
            idsBox.innerHTML = ids.map((id) => `<input type="hidden" name="product_ids[]" value="${id}">`).join('');
        }
        if (selectAll) {
            const all = [...form.querySelectorAll('.row-pick')];
            selectAll.checked = all.length > 0 && all.every((box) => box.checked);
            selectAll.indeterminate = ids.length > 0 && ids.length < all.length;
        }
    };

    const syncChannelRow = (row) => {
        const action = row.querySelector('[data-bulk-action]')?.value || 'keep';
        const on = action === 'on';
        row.querySelectorAll('[data-bulk-fields]').forEach((wrap) => {
            wrap.style.opacity = on ? '1' : '.45';
        });
        row.querySelectorAll('[data-bulk-type], [data-bulk-value]').forEach((el) => {
            el.disabled = !on;
            if (el.tomselect) {
                on ? el.tomselect.enable() : el.tomselect.disable();
            }
        });
    };

    form.querySelectorAll('[data-bulk-channel]').forEach((row) => {
        syncChannelRow(row);
        row.querySelector('[data-bulk-action]')?.addEventListener('change', () => syncChannelRow(row));
    });

    form.querySelectorAll('.row-pick').forEach((el) => el.addEventListener('change', refreshSelection));
    selectAll?.addEventListener('change', () => {
        form.querySelectorAll('.row-pick').forEach((el) => { el.checked = selectAll.checked; });
        refreshSelection();
    });
    refreshSelection();

    form.addEventListener('submit', (e) => {
        const ids = picks();
        if (ids.length === 0) {
            e.preventDefault();
            alert('Selecciona al menos un producto.');
            return;
        }

        const changes = [...form.querySelectorAll('[data-bulk-action]')]
            .map((el) => el.value)
            .filter((v) => v !== 'keep');
        if (changes.length === 0) {
            e.preventDefault();
            alert('Elige al menos un canal para desactivar o activar/editar.');
            return;
        }

        if (form.dataset.submitting === '1') {
            e.preventDefault();
            return;
        }

        const msg = `¿Aplicar cambios de promo a ${ids.length} producto(s)?`;
        if (!confirm(msg)) {
            e.preventDefault();
            return;
        }

        form.dataset.submitting = '1';
        form.querySelectorAll('[data-bulk-channel]').forEach((row) => {
            if (row.querySelector('[data-bulk-action]')?.value === 'on') {
                row.querySelector('[data-bulk-type]')?.removeAttribute('disabled');
                row.querySelector('[data-bulk-value]')?.removeAttribute('disabled');
            }
        });
        if (applyBtn) {
            applyBtn.disabled = true;
            applyBtn.textContent = 'Aplicando…';
        }
    });
})();
</script>
@endsection
