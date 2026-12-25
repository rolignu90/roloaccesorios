@php
    $product = $product ?? null;
    $existingSuppliers = old('suppliers', $product?->productSuppliers?->map(fn ($row) => [
        'supplier_id' => $row->supplier_id,
        'purchase_price' => $row->purchase_price,
        'is_preferred' => $row->is_preferred,
    ])->values()->all() ?? [['supplier_id' => '', 'purchase_price' => '', 'is_preferred' => true]]);
    if (empty($existingSuppliers)) {
        $existingSuppliers = [['supplier_id' => '', 'purchase_price' => '', 'is_preferred' => true]];
    }
    $currentCategory = (int) old('category_id', $product?->category_id);
@endphp

<section class="form-section" aria-labelledby="pf-basic">
    <h2 class="form-section-title" id="pf-basic">Producto</h2>
    <div class="grid-2">
        <x-field label="Código" for="code" required>
            <input id="code" type="text" name="code" value="{{ old('code', $product?->code) }}" required>
        </x-field>
        <x-field label="Nombre" for="name" required>
            <input id="name" type="text" name="name" value="{{ old('name', $product?->name) }}" required>
        </x-field>
    </div>
    <x-field label="Descripción" for="description">
        <textarea id="description" name="description">{{ old('description', $product?->description) }}</textarea>
    </x-field>
    <div class="grid-3">
        <x-field label="Unidad" for="unit" required>
            <input id="unit" type="text" name="unit" value="{{ old('unit', $product?->unit ?? 'unidad') }}" required>
        </x-field>
        <x-field label="Peso (kg)" for="weight" hint="Para etiquetas de envío.">
            <input id="weight" type="number" min="0" step="0.001" name="weight" value="{{ old('weight', $product?->weight) }}" placeholder="0.250">
        </x-field>
        <x-field label="Categoría (tienda)" for="category_id" :hint="$product?->product_family_id ? 'Se aplica a todas las variantes de la familia.' : null">
            <select id="category_id" name="category_id">
                <option value="">Sin categoría</option>
                @foreach ($categories ?? [] as $root)
                    <optgroup label="{{ $root->name }}{{ $root->is_active ? '' : ' (oculta en tienda)' }}">
                        <option value="{{ $root->id }}" @selected($currentCategory === $root->id)>{{ $root->name }} (general)</option>
                        @foreach ($root->children as $child)
                            <option value="{{ $child->id }}" @selected($currentCategory === $child->id)>{{ $child->name }}{{ $child->is_active ? '' : ' (oculta)' }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </x-field>
    </div>
    <div class="cluster">
        <input type="hidden" name="is_active" value="0">
        <label class="check">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product?->is_active ?? true))>
            Activo
        </label>
        <input type="hidden" name="free_shipping" value="0">
        <label class="check">
            <input type="checkbox" name="free_shipping" value="1" @checked(old('free_shipping', $product?->free_shipping ?? false))>
            Envío gratis
        </label>
        <input type="hidden" name="on_demand" value="0">
        <label class="check">
            <input type="checkbox" name="on_demand" value="1" @checked(old('on_demand', $product?->on_demand ?? false))>
            On demand (vender sin stock)
        </label>
        <input type="hidden" name="is_favorite" value="0">
        <label class="check">
            <input type="checkbox" name="is_favorite" value="1" @checked(old('is_favorite', $product?->is_favorite ?? false))>
            Favorito (acceso rápido en ventas)
        </label>
    </div>
    <p class="field-hint">Si hay stock, primero se agota FIFO; solo lo que falte queda como on demand (para comprar). Los favoritos aparecen como botones al crear una venta.</p>
</section>

<section class="form-section" aria-labelledby="pf-prices">
    <h2 class="form-section-title" id="pf-prices">Precio y stock</h2>
    <div class="grid-3">
        <div class="field">
            <label for="sale_price_with_vat" class="required">Precio de venta c/IVA (USD)</label>
            <input
                id="sale_price_with_vat"
                type="number"
                min="0"
                step="0.01"
                name="sale_price_with_vat"
                value="{{ old('sale_price_with_vat', $product ? number_format($product->salePriceWithVat(), 2, '.', '') : '0.00') }}"
                required
            >
            @error('sale_price_with_vat')<span class="field-error">{{ $message }}</span>@enderror
            <span class="field-hint">
                IVA {{ number_format(vat_rate() * 100, 0) }}% · se guarda la base sin IVA automáticamente
                @if ($product?->exists)
                    (base actual {{ money($product->sale_price_without_vat) }})
                @endif
            </span>
        </div>
        <div class="field">
            <label for="wholesale_price_with_vat">Precio reventa / mayoreo c/IVA (USD)</label>
            <input
                id="wholesale_price_with_vat"
                type="number"
                min="0"
                step="0.01"
                name="wholesale_price_with_vat"
                value="{{ old('wholesale_price_with_vat', $product && $product->wholesale_price_without_vat !== null ? number_format($product->wholesalePriceWithVat(), 2, '.', '') : '') }}"
                placeholder="Para consignación y mayoreo"
            >
            @error('wholesale_price_with_vat')<span class="field-error">{{ $message }}</span>@enderror
            <span class="field-hint">Usado al entregar en consignación a vendedores o clientes. Opcional.</span>
        </div>
        <x-field label="Stock mínimo (alertas)" for="min_stock" required hint="Si el stock llega a este nivel o menos, se marca en alerta. Usa 0 para no alertar. No aplica a productos on demand.">
            <input id="min_stock" type="number" min="0" name="min_stock" value="{{ old('min_stock', $product?->min_stock ?? 0) }}" required>
        </x-field>
    </div>
    <div class="grid-3">
        <div class="field">
            <label for="stock_on_hand">Stock actual</label>
            @php
                $currentStock = (int) ($stockOnHand ?? $product?->stock_on_hand ?? $product?->stockOnHand() ?? 0);
            @endphp
            <input id="stock_on_hand" type="number" value="{{ $currentStock }}" disabled>
            <span class="field-hint">
                Se actualiza con entradas de stock, ventas y consignaciones (FIFO).
                @if ($product?->exists)
                    <a href="{{ route('inventory.stock.create', ['product_id' => $product->id]) }}">Registrar entrada</a>
                @endif
            </span>
        </div>
    </div>
</section>

<section class="form-section" aria-labelledby="pf-promos">
    <h2 class="form-section-title" id="pf-promos">Promociones por canal</h2>
    <p class="field-hint mt-0 mb-3">Cada canal puede tener su propio precio o % de descuento. Si un canal no tiene promo, cobra el precio de venta.</p>
    <div class="grid-3">
    @foreach ([
        'store' => 'Tienda / HUB',
        'shipping' => 'Envíos',
        'web' => 'Tienda web',
    ] as $channel => $channelLabel)
        @php
            $flag = "promo_{$channel}";
            $typeKey = "promo_{$channel}_type";
            $valueKey = "promo_{$channel}_value";
            $on = filter_var(old($flag, $product?->{$flag} ?? false), FILTER_VALIDATE_BOOLEAN);
            $type = old($typeKey, $product?->{$typeKey} ?? 'amount');
            $value = old($valueKey, $product?->{$valueKey});
        @endphp
        <fieldset class="m-0" data-promo-row>
            <legend>
                <label class="check">
                    <input type="hidden" name="{{ $flag }}" value="0">
                    <input type="checkbox" name="{{ $flag }}" value="1" @checked($on) data-promo-row-toggle>
                    {{ $channelLabel }}
                </label>
            </legend>
            <div data-promo-row-fields>
                <div class="field">
                    <label for="{{ $typeKey }}">Tipo</label>
                    <select id="{{ $typeKey }}" name="{{ $typeKey }}" data-promo-row-type data-no-search>
                        <option value="amount" @selected($type === 'amount')>Monto (precio promo c/IVA)</option>
                        <option value="percent" @selected($type === 'percent')>Porcentaje de descuento</option>
                    </select>
                    @error($typeKey)
                        <span class="field-error">{{ $message }}</span>
                    @enderror
                </div>
                <div class="field mb-0">
                    <label for="{{ $valueKey }}" data-promo-row-value-label>
                        {{ $type === 'percent' ? 'Descuento (%)' : 'Precio promo c/IVA (USD)' }}
                    </label>
                    <input
                        id="{{ $valueKey }}"
                        type="number"
                        min="0"
                        step="0.01"
                        name="{{ $valueKey }}"
                        value="{{ $value }}"
                        data-promo-row-value
                    >
                    @error($valueKey)
                        <span class="field-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>
        </fieldset>
    @endforeach
    </div>
    @if ($product?->exists && $product->family)
        <label class="check mt-3">
            <input type="checkbox" name="promo_family" value="1" @checked(old('promo_family'))>
            Aplicar estas promociones a todas las variantes de «{{ $product->family->name }}»
        </label>
    @endif
</section>

<section class="form-section" aria-labelledby="pf-suppliers">
    <div class="between mb-3">
        <div>
            <h2 class="form-section-title mb-1" id="pf-suppliers">Proveedores y precios de compra</h2>
            <p class="field-hint mt-0">Un producto puede tener varios proveedores, cada uno con su precio de compra. El precio de venta es único.</p>
        </div>
        <button type="button" class="btn btn-sm btn-secondary" id="add-supplier-row">Agregar proveedor</button>
    </div>

    <div id="supplier-rows">
        @foreach ($existingSuppliers as $index => $row)
            <div class="supplier-row grid-3" data-row>
                <div class="field">
                    <label>Proveedor</label>
                    <select name="suppliers[{{ $index }}][supplier_id]">
                        <option value="">— Selecciona —</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(($row['supplier_id'] ?? null) == $supplier->id)>
                                {{ $supplier->code }} — {{ $supplier->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label>Precio compra (USD)</label>
                    <input type="number" min="0" step="0.01" name="suppliers[{{ $index }}][purchase_price]" value="{{ $row['purchase_price'] ?? '' }}">
                </div>
                <div class="field cluster" style="align-self:end">
                    <label class="check">
                        <input type="radio" name="preferred_supplier_index" value="{{ $index }}" @checked(!empty($row['is_preferred']) || $index === 0)>
                        Preferido
                    </label>
                    <button type="button" class="btn btn-sm btn-ghost text-danger remove-supplier-row">Quitar</button>
                </div>
                <input type="hidden" name="suppliers[{{ $index }}][is_preferred]" value="{{ !empty($row['is_preferred']) || $index === 0 ? 1 : 0 }}" data-preferred-flag>
            </div>
        @endforeach
    </div>
    <p class="field-hint">Todos los precios están en dólares estadounidenses (USD).</p>
</section>

<template id="supplier-row-template">
    <div class="supplier-row grid-3" data-row>
        <div class="field">
            <label>Proveedor</label>
            <select name="suppliers[__INDEX__][supplier_id]">
                <option value="">— Selecciona —</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}">{{ $supplier->code }} — {{ $supplier->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label>Precio compra (USD)</label>
            <input type="number" min="0" step="0.01" name="suppliers[__INDEX__][purchase_price]" value="">
        </div>
        <div class="field cluster" style="align-self:end">
            <label class="check">
                <input type="radio" name="preferred_supplier_index" value="__INDEX__">
                Preferido
            </label>
            <button type="button" class="btn btn-sm btn-ghost text-danger remove-supplier-row">Quitar</button>
        </div>
        <input type="hidden" name="suppliers[__INDEX__][is_preferred]" value="0" data-preferred-flag>
    </div>
</template>

<script>
(() => {
    const rows = document.getElementById('supplier-rows');
    const template = document.getElementById('supplier-row-template');
    const addBtn = document.getElementById('add-supplier-row');

    const syncPreferredFlags = () => {
        const radios = rows.querySelectorAll('input[type="radio"][name="preferred_supplier_index"]');
        radios.forEach((radio) => {
            const flag = radio.closest('[data-row]')?.querySelector('[data-preferred-flag]');
            if (flag) {
                flag.value = radio.checked ? '1' : '0';
            }
        });
    };

    const reindex = () => {
        [...rows.querySelectorAll('[data-row]')].forEach((row, index) => {
            row.querySelectorAll('select, input').forEach((el) => {
                if (el.name) {
                    el.name = el.name.replace(/suppliers\[\d+]/, `suppliers[${index}]`);
                }
                if (el.name === 'preferred_supplier_index' || el.getAttribute('name') === 'preferred_supplier_index') {
                    el.value = String(index);
                }
                if (el.type === 'radio') {
                    el.value = String(index);
                }
            });
        });
        syncPreferredFlags();
    };

    addBtn?.addEventListener('click', () => {
        const index = rows.querySelectorAll('[data-row]').length;
        const html = template.innerHTML.replaceAll('__INDEX__', String(index));
        rows.insertAdjacentHTML('beforeend', html);
        const newRow = rows.querySelector('[data-row]:last-child');
        window.initSearchableSelects?.(newRow);
        reindex();
    });

    rows?.addEventListener('click', (event) => {
        if (event.target.closest('.remove-supplier-row')) {
            const row = event.target.closest('[data-row]');
            if (rows.querySelectorAll('[data-row]').length > 1) {
                row.querySelectorAll('select').forEach((el) => window.destroySearchableSelect?.(el));
                row.remove();
                reindex();
            }
        }
    });

    rows?.addEventListener('change', (event) => {
        if (event.target.matches('input[type="radio"][name="preferred_supplier_index"]')) {
            syncPreferredFlags();
        }
    });

    document.querySelector('form')?.addEventListener('submit', syncPreferredFlags);
    syncPreferredFlags();
})();

(() => {
    document.querySelectorAll('[data-promo-row]').forEach((row) => {
        const toggle = row.querySelector('[data-promo-row-toggle]');
        const fields = row.querySelector('[data-promo-row-fields]');
        const typeSelect = row.querySelector('[data-promo-row-type]');
        const valueLabel = row.querySelector('[data-promo-row-value-label]');
        const valueInput = row.querySelector('[data-promo-row-value]');

        const sync = () => {
            const on = !!toggle?.checked;
            fields?.querySelectorAll('select, input').forEach((el) => {
                el.disabled = !on;
                if (el.tomselect) {
                    on ? el.tomselect.enable() : el.tomselect.disable();
                }
            });
            if (fields) fields.style.opacity = on ? '1' : '.55';
            const isPercent = typeSelect?.value === 'percent';
            if (valueLabel) {
                valueLabel.textContent = isPercent ? 'Descuento (%)' : 'Precio promo c/IVA (USD)';
            }
            if (valueInput) {
                valueInput.max = isPercent ? '100' : '';
            }
        };

        toggle?.addEventListener('change', sync);
        typeSelect?.addEventListener('change', sync);
        sync();
    });
})();
</script>
