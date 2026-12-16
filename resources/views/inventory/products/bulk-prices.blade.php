@extends('layouts.app')

@section('title', 'Precios masivos')

@section('content')
<x-page-header title="Edición masiva de precios" :back="route('inventory.products.index')" backLabel="Productos">
    <p class="page-header-sub">Venta y mayoreo · montos c/IVA · IVA {{ number_format($vatRate * 100, 0) }}%. La promo de esta pantalla se replica en HUB, envíos y web; para un canal solo usa <a href="{{ route('inventory.products.bulk-promos') }}">Promociones</a>.</p>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('inventory.products.bulk-promos') }}">Promociones</a>
    </x-slot:actions>
</x-page-header>

<form class="card filter-card filters" method="GET" action="{{ route('inventory.products.bulk-prices') }}" role="search" aria-label="Filtrar productos">
    <x-field label="Buscar" for="f-q" class="filter-wide">
        <input id="f-q" type="search" name="q" value="{{ request('q') }}" placeholder="Código o nombre">
    </x-field>
    <div class="filters-actions">
        <label class="check"><input type="checkbox" name="show_inactive" value="1" @checked(request()->boolean('show_inactive'))> Ver inactivos</label>
        <button class="btn" type="submit">Filtrar</button>
        @if (request()->filled('q') || request()->boolean('show_inactive'))
            <a class="btn btn-ghost" href="{{ route('inventory.products.bulk-prices') }}">Limpiar</a>
        @endif
    </div>
</form>

@if ($products->isEmpty())
    <div class="card"><x-empty title="Sin productos">No hay productos para mostrar.</x-empty></div>
@else
    <form method="POST" action="{{ route('inventory.products.bulk-prices.update', array_filter(['q' => request('q'), 'show_inactive' => request('show_inactive') ?: null])) }}" id="bulk-prices-form">
        @csrf
        @method('PUT')
        <div class="card card-flush">
            <div class="card-header">
                <div>
                    <h2>{{ $products->count() }} producto{{ $products->count() === 1 ? '' : 's' }}</h2>
                    <span class="muted">Edita las celdas y guarda todo de una vez. Para un precio distinto por canal, abre el producto. Solo se actualizan precios (no proveedores ni stock).</span>
                </div>
                <div class="actions">
                    <button class="btn btn-sm" type="submit">Guardar precios</button>
                </div>
            </div>

            <x-table class="table-compact">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th class="num" style="min-width:7.5rem" title="Precio de venta al público, con IVA (USD)">Venta c/IVA *</th>
                        <th class="num" style="min-width:7.5rem" title="Precio de reventa / consignación, con IVA (USD)">Mayoreo c/IVA</th>
                        <th>Promo</th>
                        <th style="min-width:8rem">Tipo</th>
                        <th class="num" style="min-width:7.5rem" title="Precio promo c/IVA o % de descuento según el tipo">Valor promo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $index => $product)
                        @php
                            $old = old('products.'.$index);
                            $saleVat = $old['sale_price_with_vat'] ?? number_format($product->salePriceWithVat(), 2, '.', '');
                            $wholesaleVat = array_key_exists('wholesale_price_with_vat', $old ?? [])
                                ? ($old['wholesale_price_with_vat'] ?? '')
                                : ($product->wholesale_price_without_vat !== null
                                    ? number_format($product->wholesalePriceWithVat(), 2, '.', '')
                                    : '');
                            $promoActive = array_key_exists('promo_active', $old ?? [])
                                ? filter_var($old['promo_active'] ?? false, FILTER_VALIDATE_BOOLEAN)
                                : (bool) $product->promo_active;
                            $promoType = $old['promo_type'] ?? ($product->promo_type ?: 'amount');
                            $promoValue = $old['promo_value'] ?? ($product->promo_value !== null
                                ? number_format((float) $product->promo_value, 2, '.', '')
                                : '');
                        @endphp
                        <tr data-bulk-row>
                            <td>
                                <input type="hidden" name="products[{{ $index }}][id]" value="{{ $product->id }}">
                                <span class="cell-title">{{ $product->code }}</span>
                                <span class="cell-sub">{{ $product->name }}</span>
                                @unless ($product->is_active)
                                    <x-badge tone="neutral">Inactivo</x-badge>
                                @endunless
                                @if ($product->hasActivePromo())
                                    <span class="cell-sub text-accent">{{ $product->promoBadgeLabel() }}</span>
                                @endif
                            </td>
                            <td class="num">
                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    name="products[{{ $index }}][sale_price_with_vat]"
                                    value="{{ $saleVat }}"
                                    required
                                >
                            </td>
                            <td class="num">
                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    name="products[{{ $index }}][wholesale_price_with_vat]"
                                    value="{{ $wholesaleVat }}"
                                    placeholder="—"
                                >
                            </td>
                            <td>
                                <input type="hidden" name="products[{{ $index }}][promo_active]" value="0">
                                <label class="check">
                                    <input
                                        type="checkbox"
                                        name="products[{{ $index }}][promo_active]"
                                        value="1"
                                        @checked($promoActive)
                                        data-promo-toggle
                                    >
                                    Activa
                                </label>
                            </td>
                            <td>
                                <select name="products[{{ $index }}][promo_type]" data-promo-type data-no-search @disabled(! $promoActive)>
                                    <option value="amount" @selected($promoType === 'amount')>Monto c/IVA</option>
                                    <option value="percent" @selected($promoType === 'percent')>% desc.</option>
                                </select>
                            </td>
                            <td class="num">
                                <input
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    name="products[{{ $index }}][promo_value]"
                                    value="{{ $promoValue }}"
                                    data-promo-value
                                    placeholder="—"
                                    @disabled(! $promoActive)
                                >
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>

            <div class="card-body form-actions mt-0">
                <a class="btn btn-ghost" href="{{ route('inventory.products.index') }}">Cancelar</a>
                <button class="btn" type="submit">Guardar precios</button>
            </div>
        </div>
    </form>
@endif

<script>
(() => {
    const syncRow = (row) => {
        const toggle = row.querySelector('[data-promo-toggle]');
        const type = row.querySelector('[data-promo-type]');
        const value = row.querySelector('[data-promo-value]');
        const on = !!toggle?.checked;
        if (type) {
            type.disabled = !on;
            if (type.tomselect) {
                on ? type.tomselect.enable() : type.tomselect.disable();
            }
        }
        if (value) value.disabled = !on;
    };

    document.querySelectorAll('[data-bulk-row]').forEach((row) => {
        syncRow(row);
        row.querySelector('[data-promo-toggle]')?.addEventListener('change', () => syncRow(row));
    });

    document.getElementById('bulk-prices-form')?.addEventListener('submit', (e) => {
        const form = e.target;
        if (form.dataset.submitting === '1') {
            e.preventDefault();
            return;
        }
        form.dataset.submitting = '1';
        form.querySelectorAll('[type=submit]').forEach((btn) => {
            btn.disabled = true;
            btn.textContent = 'Guardando…';
        });
        // Re-enable disabled promo fields so values submit when active toggles changed mid-edit
        form.querySelectorAll('[data-bulk-row]').forEach((row) => {
            const on = row.querySelector('[data-promo-toggle]')?.checked;
            if (on) {
                row.querySelector('[data-promo-type]')?.removeAttribute('disabled');
                row.querySelector('[data-promo-value]')?.removeAttribute('disabled');
            }
        });
    });
})();
</script>
@endsection
