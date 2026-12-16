@extends('layouts.app')

@section('title', 'Nueva consignación')

@section('content')
@php
    $oldItems = old('items', [['product_id' => '', 'quantity' => 1, 'unit_price_with_vat' => '']]);
    $partyType = old('party_type', 'seller');
@endphp

<x-page-header title="Nueva consignación"
               subtitle="Número tentativo: {{ $nextNumber }} · Descuenta stock FIFO · on demand si no hay inventario"
               :back="route('consignments.index')" />

<div class="card">
    <form method="POST" action="{{ route('consignments.store') }}" id="consignment-form">
        @csrf

        <section class="form-section" aria-labelledby="party-heading">
            <h2 class="form-section-title" id="party-heading">Consignatario</h2>
            <div class="field" role="radiogroup" aria-labelledby="party-heading">
                <div class="cluster">
                    <label class="check">
                        <input type="radio" name="party_type" value="seller" @checked($partyType === 'seller') data-party-type>
                        Vendedor
                    </label>
                    <label class="check">
                        <input type="radio" name="party_type" value="customer" @checked($partyType === 'customer') data-party-type>
                        Cliente
                    </label>
                </div>
            </div>

            <div class="grid-2">
                <div class="field" id="seller-panel" @style(['display:none' => $partyType !== 'seller'])>
                    <label for="seller_id" class="required">Vendedor</label>
                    <select id="seller_id" name="seller_id">
                        <option value="">— Selecciona —</option>
                        @foreach ($sellers as $seller)
                            <option value="{{ $seller->id }}" @selected(old('seller_id') == $seller->id)>
                                {{ $seller->sale_prefix ?: '' }}{{ $seller->code }} — {{ $seller->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field" id="customer-panel" @style(['display:none' => $partyType !== 'customer'])>
                    <label for="customer_id" class="required">Cliente</label>
                    <select id="customer_id" name="customer_id">
                        <option value="">— Selecciona —</option>
                        @forelse ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(old('customer_id') == $customer->id)>
                                {{ $customer->code }} — {{ $customer->name }}
                            </option>
                        @empty
                            <option value="" disabled>No hay clientes activos</option>
                        @endforelse
                    </select>
                </div>
                <x-field label="Fecha de entrega" for="delivered_at" required class="mb-0">
                    <input id="delivered_at" type="datetime-local" name="delivered_at" value="{{ old('delivered_at', now()->format('Y-m-d\\TH:i')) }}" required>
                </x-field>
            </div>
        </section>

        <section class="form-section" aria-labelledby="items-heading">
            <div class="between mb-3">
                <h2 class="form-section-title m-0" id="items-heading">Productos</h2>
                <button type="button" class="btn btn-sm btn-secondary" id="add-item-row">Agregar línea</button>
            </div>
            <div id="item-rows" class="stack-sm">
                @foreach ($oldItems as $index => $item)
                    <div class="grid-3 item-row" data-row>
                        <div class="field">
                            <label>Producto</label>
                            <select name="items[{{ $index }}][product_id]" data-product required>
                                <option value="">— Selecciona —</option>
                                @foreach ($products as $product)
                                    <option
                                        value="{{ $product->id }}"
                                        data-price="{{ $product->wholesalePriceWithVat() !== null ? number_format($product->wholesalePriceWithVat(), 2, '.', '') : '' }}"
                                        data-sale-price="{{ number_format($product->salePriceWithVat(), 2, '.', '') }}"
                                        data-stock="{{ (int) ($product->stock_on_hand ?? 0) }}"
                                        data-on-demand="{{ $product->on_demand ? '1' : '0' }}"
                                        @selected(($item['product_id'] ?? '') == $product->id)
                                    >
                                        {{ $product->code }} — {{ $product->name }}
                                        @if ($product->wholesalePriceWithVat() !== null)
                                            (reventa {{ money($product->wholesalePriceWithVat()) }})
                                        @endif
                                        @if ($product->on_demand)
                                            · on demand
                                            (stock {{ (int) ($product->stock_on_hand ?? 0) }} · se puede sin stock)
                                        @else
                                            (stock {{ (int) ($product->stock_on_hand ?? 0) }})
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label>Cantidad</label>
                            <input type="number" min="1" name="items[{{ $index }}][quantity]" value="{{ $item['quantity'] ?? 1 }}" data-qty required>
                        </div>
                        <div class="field">
                            <label>Precio c/IVA</label>
                            <input type="number" min="0" step="0.01" name="items[{{ $index }}][unit_price_with_vat]" value="{{ $item['unit_price_with_vat'] ?? '' }}" data-price-input required>
                            <input type="hidden" name="items[{{ $index }}][price_manual]" value="{{ !empty($item['price_manual']) ? '1' : '0' }}" data-price-manual>
                            <span class="field-hint" data-price-hint></span>
                        </div>
                        <div class="field">
                            <button type="button" class="btn btn-sm btn-danger-outline remove-item-row">Quitar</button>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <x-field label="Notas" for="notes">
            <input id="notes" type="text" name="notes" value="{{ old('notes') }}">
        </x-field>

        <div class="form-actions">
            <a class="btn btn-ghost" href="{{ route('consignments.index') }}">Cancelar</a>
            <button class="btn" type="submit">Registrar consignación</button>
        </div>
    </form>
</div>

<template id="item-row-template">
    <div class="grid-3 item-row" data-row>
        <div class="field">
            <label>Producto</label>
            <select name="items[__INDEX__][product_id]" data-product required>
                <option value="">— Selecciona —</option>
                @foreach ($products as $product)
                    <option
                        value="{{ $product->id }}"
                        data-price="{{ $product->wholesalePriceWithVat() !== null ? number_format($product->wholesalePriceWithVat(), 2, '.', '') : '' }}"
                        data-sale-price="{{ number_format($product->salePriceWithVat(), 2, '.', '') }}"
                        data-stock="{{ (int) ($product->stock_on_hand ?? 0) }}"
                        data-on-demand="{{ $product->on_demand ? '1' : '0' }}"
                    >
                        {{ $product->code }} — {{ $product->name }}
                        @if ($product->wholesalePriceWithVat() !== null)
                            (reventa {{ money($product->wholesalePriceWithVat()) }})
                        @endif
                        @if ($product->on_demand)
                            · on demand
                            (stock {{ (int) ($product->stock_on_hand ?? 0) }} · se puede sin stock)
                        @else
                            (stock {{ (int) ($product->stock_on_hand ?? 0) }})
                        @endif
                    </option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label>Cantidad</label>
            <input type="number" min="1" name="items[__INDEX__][quantity]" value="1" data-qty required>
        </div>
        <div class="field">
            <label>Precio c/IVA</label>
            <input type="number" min="0" step="0.01" name="items[__INDEX__][unit_price_with_vat]" value="" data-price-input required>
            <input type="hidden" name="items[__INDEX__][price_manual]" value="0" data-price-manual>
            <span class="field-hint" data-price-hint></span>
        </div>
        <div class="field">
            <button type="button" class="btn btn-sm btn-danger-outline remove-item-row">Quitar</button>
        </div>
    </div>
</template>

<script>
(() => {
    const customerPriceTiers = @json($customerPriceTiers ?? []);
    const productPriceDefaults = @json($productPriceDefaults ?? []);
    const rows = document.getElementById('item-rows');
    const template = document.getElementById('item-row-template');
    const sellerPanel = document.getElementById('seller-panel');
    const customerPanel = document.getElementById('customer-panel');
    const sellerSelect = document.getElementById('seller_id');
    const customerSelect = document.getElementById('customer_id');

    const setManualFlag = (row, manual) => {
        const flag = row?.querySelector('[data-price-manual]');
        const priceInput = row?.querySelector('[data-price-input]');
        if (flag) flag.value = manual ? '1' : '0';
        if (priceInput) priceInput.dataset.manual = manual ? '1' : '';
    };

    const currentCustomerId = () => {
        const type = document.querySelector('[data-party-type]:checked')?.value || 'seller';
        if (type !== 'customer') return null;
        const id = customerSelect?.value || customerSelect?.tomselect?.getValue?.();
        return id ? String(id) : null;
    };

    const resolvePrice = (productId, qty) => {
        const pid = String(productId || '');
        const quantity = Math.max(1, Number(qty) || 1);
        const customerId = currentCustomerId();
        const tiers = customerId ? (customerPriceTiers[customerId]?.[pid] || []) : [];
        if (tiers.length) {
            let best = null;
            tiers.forEach((tier) => {
                if (Number(tier.min) <= quantity && (!best || Number(tier.min) > Number(best.min))) {
                    best = tier;
                }
            });
            if (best) {
                return { price: Number(best.price), source: 'cliente (≥' + best.min + ')' };
            }
        }
        const defaults = productPriceDefaults[pid] || {};
        if (defaults.wholesale !== null && defaults.wholesale !== undefined && defaults.wholesale !== '') {
            return { price: Number(defaults.wholesale), source: 'mayoreo' };
        }
        return { price: Number(defaults.sale || 0), source: 'venta' };
    };

    const applyRowPrice = (row, force = false) => {
        if (!row) return;
        const productSelect = row.querySelector('[data-product]');
        const qtyInput = row.querySelector('[data-qty]');
        const priceInput = row.querySelector('[data-price-input]');
        const hint = row.querySelector('[data-price-hint]');
        const productId = productSelect?.value;
        if (!priceInput || !productId) return;
        if (!force && priceInput.dataset.manual === '1') {
            if (hint) hint.textContent = 'Precio manual';
            return;
        }
        const resolved = resolvePrice(productId, qtyInput?.value || 1);
        priceInput.value = Number(resolved.price || 0).toFixed(2);
        setManualFlag(row, false);
        if (hint) hint.textContent = 'Auto: ' + resolved.source;
    };

    const applyAllRowPrices = (force = false) => {
        rows?.querySelectorAll('[data-row]').forEach((row) => applyRowPrice(row, force));
    };

    const setSelectActive = (el, active) => {
        if (!el) return;
        el.required = active;
        el.disabled = !active;
        if (!active) el.value = '';
        if (el.tomselect) {
            if (active) el.tomselect.enable();
            else {
                el.tomselect.clear(true);
                el.tomselect.disable();
            }
        }
    };

    const syncParty = () => {
        const type = document.querySelector('[data-party-type]:checked')?.value || 'seller';
        const isSeller = type === 'seller';
        if (sellerPanel) sellerPanel.style.display = isSeller ? '' : 'none';
        if (customerPanel) customerPanel.style.display = isSeller ? 'none' : '';
        setSelectActive(sellerSelect, isSeller);
        setSelectActive(customerSelect, !isSeller);
        const visible = isSeller ? sellerSelect : customerSelect;
        if (visible?.tomselect) visible.tomselect.refreshOptions(false);
        else if (visible) window.initSearchableSelects?.(visible);
        applyAllRowPrices(true);
    };

    document.querySelectorAll('[data-party-type]').forEach((el) => {
        el.addEventListener('change', syncParty);
    });
    const onCustomerChanged = () => applyAllRowPrices(true);
    customerSelect?.addEventListener('change', onCustomerChanged);
    customerSelect?.addEventListener('searchable:change', onCustomerChanged);

    const bootParty = () => syncParty();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(bootParty, 0));
    } else {
        setTimeout(bootParty, 0);
    }

    const reindex = () => {
        [...rows.querySelectorAll('[data-row]')].forEach((row, index) => {
            row.querySelectorAll('select, input').forEach((el) => {
                if (el.name) el.name = el.name.replace(/items\[\d+]/, `items[${index}]`);
            });
        });
    };

    document.getElementById('add-item-row')?.addEventListener('click', () => {
        const index = rows.querySelectorAll('[data-row]').length;
        rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(index)));
        window.initSearchableSelects?.(rows.querySelector('[data-row]:last-child'));
        reindex();
    });

    rows?.addEventListener('click', (e) => {
        if (e.target.closest('.remove-item-row')) {
            const row = e.target.closest('[data-row]');
            if (rows.querySelectorAll('[data-row]').length > 1) {
                row.querySelectorAll('select').forEach((el) => window.destroySearchableSelect?.(el));
                row.remove();
                reindex();
            }
        }
    });

    rows?.addEventListener('searchable:change', (e) => {
        if (e.target.matches?.('[data-product]')) {
            applyRowPrice(e.target.closest('[data-row]'), true);
        }
    });
    rows?.addEventListener('change', (e) => {
        if (e.target.matches('[data-product]')) {
            applyRowPrice(e.target.closest('[data-row]'), true);
        }
        if (e.target.matches('[data-qty]')) {
            applyRowPrice(e.target.closest('[data-row]'), false);
        }
    });

    rows?.addEventListener('input', (e) => {
        if (e.target.matches('[data-price-input]')) {
            setManualFlag(e.target.closest('[data-row]'), true);
            const hint = e.target.closest('[data-row]')?.querySelector('[data-price-hint]');
            if (hint) hint.textContent = 'Precio manual';
        }
        if (e.target.matches('[data-qty]')) {
            applyRowPrice(e.target.closest('[data-row]'), false);
        }
    });
})();
</script>
@endsection
