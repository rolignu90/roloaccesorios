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

<div class="topbar">
    <div>
        <h1>Promociones por canal</h1>
        <p class="muted">1) Selecciona productos · 2) Activa, desactiva o edita HUB / envíos / web en lote · montos c/IVA</p>
    </div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('inventory.products.bulk-prices') }}">Precios masivos</a>
        <a class="btn btn-secondary" href="{{ route('inventory.products.index') }}">Productos</a>
    </div>
</div>

@if ($errors->any())
    <div class="flash" style="background:#fef2f2;color:#991b1b;border-color:#fecaca;margin-bottom:1rem">
        {{ $errors->first() }}
    </div>
@endif

<div class="card" style="margin-bottom:1rem">
    <form class="search" method="GET" action="{{ route('inventory.products.bulk-promos') }}" style="align-items:center;flex-wrap:wrap">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Buscar por código o nombre" style="flex:1;min-width:12rem">
        <select id="channel" name="channel" data-no-search style="width:auto;min-width:11rem;flex:0 0 auto">
            <option value="any" @selected($channel === 'any')>Con alguna promo</option>
            @foreach ($channelLabels as $key => $label)
                <option value="{{ $key }}" @selected($channel === $key)>Solo {{ $label }}</option>
            @endforeach
            <option value="all" @selected($channel === 'all')>Todos los productos</option>
        </select>
        <select name="show_inactive" data-no-search style="width:auto;min-width:9rem;flex:0 0 auto">
            <option value="0" @selected(! request()->boolean('show_inactive'))>Solo activos</option>
            <option value="1" @selected(request()->boolean('show_inactive'))>Incluir inactivos</option>
        </select>
        <button class="btn" type="submit">Filtrar</button>
    </form>
</div>

@if ($products->isEmpty())
    <div class="card"><p class="muted" style="margin:0">No hay productos con esos filtros.</p></div>
@else
    <form method="POST" action="{{ route('inventory.products.bulk-promos.apply') }}" id="bulk-apply-form">
        @csrf
        @foreach ($filterQuery as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <div id="selected-ids"></div>

        <div class="card" id="bulk-panel" hidden style="margin-bottom:1rem;border-color:var(--signal,#e85d04)">
            <div class="topbar" style="margin-bottom:.85rem">
                <div>
                    <strong>Acción masiva · <span id="selected-count">0</span> seleccionado(s)</strong>
                    <p class="muted" style="margin:.25rem 0 0">Por canal: deja “No cambiar”, desactiva, o activa/edita con tipo y valor.</p>
                </div>
                <div class="actions">
                    <button class="btn" type="submit" id="apply-btn">Aplicar a seleccionados</button>
                </div>
            </div>

            <div style="display:grid;gap:.75rem">
                @foreach ($channelLabels as $channelKey => $label)
                    <div class="card" style="margin:0;padding:.85rem;background:#f9fafb" data-bulk-channel="{{ $channelKey }}">
                        <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:end">
                            <div style="min-width:8rem;flex:0 0 auto">
                                <strong>{{ $label }}</strong>
                            </div>
                            <div class="field" style="margin:0;min-width:10rem;flex:1 1 10rem">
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
                            <div class="field" style="margin:0;min-width:9rem;flex:1 1 9rem" data-bulk-fields>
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
                            <div class="field" style="margin:0;min-width:8rem;flex:1 1 8rem" data-bulk-fields>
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
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card">
            <div class="topbar" style="margin-bottom:.75rem">
                <div>
                    <strong>{{ $products->count() }} producto{{ $products->count() === 1 ? '' : 's' }}</strong>
                    <p class="muted" style="margin:.25rem 0 0">Marca los que quieras tocar. El resumen muestra la promo actual por canal.</p>
                </div>
                <label style="display:flex;align-items:center;gap:.4rem;margin:0;white-space:nowrap;font-weight:500">
                    <input type="checkbox" id="select-all" style="width:auto;min-width:0">
                    Seleccionar todos
                </label>
            </div>

            <div style="overflow:auto">
                <table>
                    <thead>
                        <tr>
                            <th style="width:2.5rem"></th>
                            <th>Producto</th>
                            <th>Venta c/IVA</th>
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
                                        style="width:auto;min-width:0"
                                    >
                                </td>
                                <td>
                                    <strong>{{ $product->code }}</strong>
                                    <div>
                                        <a href="{{ route('inventory.products.edit', $product) }}">{{ $product->name }}</a>
                                    </div>
                                    @unless ($product->is_active)
                                        <span class="badge badge-off">Inactivo</span>
                                    @endunless
                                </td>
                                <td>{{ money($product->salePriceWithVat()) }}</td>
                                @foreach ($channelLabels as $channelKey => $label)
                                    @php $promo = $product->promoFor($channelKey); @endphp
                                    <td>
                                        @if ($promo)
                                            <span class="badge badge-warn">{{ $product->promoBadgeLabel($channelKey) }}</span>
                                            <div class="muted" style="font-size:.8rem;margin-top:.2rem">
                                                {{ money($product->effectiveSalePriceWithVat($channelKey)) }}
                                            </div>
                                        @else
                                            <span class="muted">Sin promo</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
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
