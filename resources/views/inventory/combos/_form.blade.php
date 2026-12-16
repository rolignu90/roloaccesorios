@php
    $combo = $combo ?? null;
    $existingItems = old('items', $combo?->items?->map(fn ($row) => [
        'product_id' => $row->product_id,
        'quantity' => $row->quantity,
    ])->values()->all() ?? [
        ['product_id' => '', 'quantity' => 1],
        ['product_id' => '', 'quantity' => 1],
    ]);
    if (count($existingItems) < 2) {
        $existingItems[] = ['product_id' => '', 'quantity' => 1];
    }
@endphp

<section class="form-section" aria-labelledby="cf-basic">
    <h2 class="form-section-title" id="cf-basic">Combo</h2>
    <div class="grid-2">
        <x-field label="Código" for="code" required>
            <input id="code" type="text" name="code" value="{{ old('code', $combo?->code) }}" required>
        </x-field>
        <x-field label="Nombre" for="name" required>
            <input id="name" type="text" name="name" value="{{ old('name', $combo?->name) }}" required>
        </x-field>
    </div>

    <x-field label="Descripción" for="description">
        <textarea id="description" name="description">{{ old('description', $combo?->description) }}</textarea>
    </x-field>

    <div class="grid-2">
        <div class="field">
            <label for="sale_price_with_vat" class="required">Precio del combo c/IVA (USD)</label>
            <input
                id="sale_price_with_vat"
                type="number"
                min="0"
                step="0.01"
                name="sale_price_with_vat"
                value="{{ old('sale_price_with_vat', $combo ? number_format($combo->salePriceWithVat(), 2, '.', '') : '') }}"
                placeholder="14.99"
                required
            >
            @error('sale_price_with_vat')<span class="field-error">{{ $message }}</span>@enderror
            <span class="field-hint">Ej. 14.99 — al vender se reparte entre los productos del combo.</span>
        </div>
        <div class="field">
            <span class="eyebrow">Opciones</span>
            <div class="cluster">
                <input type="hidden" name="is_active" value="0">
                <label class="check">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $combo?->is_active ?? true))>
                    Activo
                </label>
                <input type="hidden" name="free_shipping" value="0">
                <label class="check">
                    <input type="checkbox" name="free_shipping" value="1" @checked(old('free_shipping', $combo?->free_shipping ?? false))>
                    Envío gratis
                </label>
            </div>
        </div>
    </div>
</section>

<section class="form-section" aria-labelledby="cf-items">
    <div class="between mb-3">
        <div>
            <h2 class="form-section-title required mb-1" id="cf-items">Productos del combo</h2>
            <p class="field-hint mt-0">Mínimo 2. Al vender el combo se descuenta el stock de cada producto.</p>
        </div>
        <button type="button" class="btn btn-sm btn-secondary" id="add-combo-item">Agregar producto</button>
    </div>
    <div id="combo-item-rows">
        @foreach ($existingItems as $index => $item)
            <div class="grid-3" data-combo-row>
                <div class="field span-2">
                    <label>Producto</label>
                    <select name="items[{{ $index }}][product_id]" required>
                        <option value="">— Selecciona —</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected(($item['product_id'] ?? null) == $product->id)>
                                {{ $product->code }} — {{ $product->name }}
                                (stock {{ (int) ($product->stock_on_hand ?? 0) }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <div class="between">
                        <label>Cantidad</label>
                        <button type="button" class="btn btn-sm btn-link text-danger remove-combo-item">Quitar</button>
                    </div>
                    <input type="number" min="1" name="items[{{ $index }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" required>
                </div>
            </div>
        @endforeach
    </div>
</section>

<template id="combo-item-template">
    <div class="grid-3" data-combo-row>
        <div class="field span-2">
            <label>Producto</label>
            <select name="items[__INDEX__][product_id]" required>
                <option value="">— Selecciona —</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}">
                        {{ $product->code }} — {{ $product->name }}
                        (stock {{ (int) ($product->stock_on_hand ?? 0) }})
                    </option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <div class="between">
                <label>Cantidad</label>
                <button type="button" class="btn btn-sm btn-link text-danger remove-combo-item">Quitar</button>
            </div>
            <input type="number" min="1" name="items[__INDEX__][quantity]" value="1" required>
        </div>
    </div>
</template>

<script>
(() => {
    const rows = document.getElementById('combo-item-rows');
    const template = document.getElementById('combo-item-template');
    if (!rows || !template) return;

    const reindex = () => {
        [...rows.querySelectorAll('[data-combo-row]')].forEach((row, index) => {
            row.querySelectorAll('select, input').forEach((el) => {
                if (!el.name) return;
                el.name = el.name.replace(/items\[\d+]/, `items[${index}]`);
            });
        });
        window.initSearchableSelects?.(rows);
    };

    document.getElementById('add-combo-item')?.addEventListener('click', () => {
        const html = template.innerHTML.replaceAll('__INDEX__', String(rows.querySelectorAll('[data-combo-row]').length));
        rows.insertAdjacentHTML('beforeend', html);
        reindex();
    });

    rows.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-combo-item');
        if (!btn) return;
        const row = btn.closest('[data-combo-row]');
        if (!row) return;
        if (rows.querySelectorAll('[data-combo-row]').length <= 2) {
            alert('Un combo necesita al menos 2 productos.');
            return;
        }
        row.remove();
        reindex();
    });

    reindex();
})();
</script>
