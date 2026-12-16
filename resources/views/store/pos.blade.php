@extends('layouts.app')

@section('title', 'Punto de venta')

@push('head')
<style>
    /* Page-scoped POS layout: touch-first, 44px+ targets. Generic pieces come from crm.css. */
    .pos { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(340px, 1fr); gap: var(--s-4); align-items: start; }
    .pos-search { display: flex; flex-wrap: wrap; gap: var(--s-2); margin-bottom: var(--s-3); }
    .pos-search input { flex: 1; min-height: 3.25rem; font-size: 1.1rem; padding: .8rem 1rem; }
    .pos-scan-status { flex-basis: 100%; padding: .5rem .75rem; border-radius: var(--radius); background: var(--danger-soft); color: var(--danger); border: 1px solid var(--danger-line); font-weight: 600; font-size: .9rem; }
    .pos-kind { display: grid; grid-template-columns: 1fr 1fr; gap: var(--s-2); margin-bottom: var(--s-3); }
    .pos-kind .btn { min-height: 2.9rem; }
    .pos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: var(--s-2); max-height: 62vh; overflow: auto; padding: 2px; }
    .pos-tile {
        min-height: 5.5rem; text-align: left; border: 1px solid var(--line); background: var(--surface); border-radius: var(--radius);
        padding: .7rem .75rem; cursor: pointer; font: inherit; color: var(--ink); display: flex; flex-direction: column; gap: .3rem;
        transition: border-color var(--duration-fast) var(--ease), background var(--duration-fast) var(--ease);
    }
    .pos-tile:hover { border-color: var(--signal); background: var(--surface-2); }
    .pos-tile:active { background: var(--signal-soft); }
    .pos-tile[disabled] { opacity: .45; cursor: not-allowed; background: var(--surface-2); }
    .pos-tile-name { font-weight: 600; font-size: .92rem; line-height: 1.2; }
    .pos-tile-meta { display: flex; justify-content: space-between; gap: var(--s-2); font-size: .78rem; color: var(--muted); }
    .pos-tile-price { margin-top: auto; font-weight: 700; font-size: 1.02rem; font-variant-numeric: tabular-nums; display: flex; flex-wrap: wrap; align-items: baseline; gap: .2rem .4rem; }
    .pos-price-old { text-decoration: line-through; color: var(--muted); font-weight: 500; font-size: .82rem; }
    .pos-price-now { color: var(--signal-ink); }
    .pos-tile-promo { align-self: flex-start; }
    .pos-promo-row { color: var(--signal-ink); font-weight: 600; }
    .pos-cart { position: sticky; top: var(--s-4); }
    .pos-lines { max-height: 34vh; overflow: auto; margin: 0 0 var(--s-3); }
    .pos-line { display: grid; grid-template-columns: 1fr auto; gap: .4rem .75rem; padding: .65rem 0; border-bottom: 1px dashed var(--line); }
    .pos-line-name { font-weight: 600; font-size: .92rem; }
    .pos-line-controls { display: flex; align-items: center; gap: .35rem; }
    .pos-line-controls button { width: 2.75rem; height: 2.75rem; border-radius: var(--radius); border: 1px solid var(--line-strong); background: var(--surface); cursor: pointer; font: inherit; font-weight: 700; font-size: 1.1rem; }
    .pos-line-controls button:hover { border-color: var(--ink); background: var(--surface-3); }
    .pos-line-controls input { width: 3.4rem; min-height: 2.75rem; text-align: center; padding: .3rem; }
    .pos-line-controls .pos-line-price { width: 5.75rem; text-align: right; }
    .pos-line-total { font-weight: 700; text-align: right; font-variant-numeric: tabular-nums; }
    .pos-remove { min-height: 2.75rem; padding: 0 .4rem; background: none; border: 0; color: var(--danger); cursor: pointer; font: inherit; font-size: .82rem; font-weight: 600; }
    .pos-totals { display: grid; gap: .3rem; margin: var(--s-3) 0 var(--s-4); font-variant-numeric: tabular-nums; }
    .pos-totals > div { display: flex; justify-content: space-between; align-items: baseline; }
    .pos-totals .pos-grand { border-top: 1px solid var(--line-strong); padding-top: var(--s-2); margin-top: var(--s-1); font-weight: 600; }
    .pos-total { font-size: 1.75rem; font-weight: 600; font-family: var(--font-display); letter-spacing: .02em; }
    .pos-methods { display: grid; grid-template-columns: repeat(3, 1fr); gap: var(--s-2); margin-bottom: var(--s-3); }
    .pos-methods button { min-height: 3rem; padding: .5rem; border: 1px solid var(--line-strong); background: var(--surface); border-radius: var(--radius); cursor: pointer; font: inherit; font-weight: 600; transition: background var(--duration-fast) var(--ease), border-color var(--duration-fast) var(--ease); }
    .pos-methods button:hover { border-color: var(--ink); }
    .pos-methods button.active { background: var(--ink); color: #fff; border-color: var(--ink); }
    .pos-received { min-height: 3rem; font-size: 1.15rem; }
    .pos-quick { display: flex; flex-wrap: wrap; gap: var(--s-2); margin: var(--s-2) 0 var(--s-3); }
    .pos-quick button { min-height: 2.75rem; padding: .4rem .8rem; border: 1px solid var(--line-strong); background: var(--surface); border-radius: var(--radius); cursor: pointer; font: inherit; font-weight: 600; font-variant-numeric: tabular-nums; }
    .pos-quick button:hover { border-color: var(--ink); background: var(--surface-3); }
    .pos-change-row { display: flex; justify-content: space-between; align-items: baseline; margin: 0 0 var(--s-3); }
    .pos-change { font-size: 1.3rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .pos-checkout { width: 100%; min-height: 3.5rem; font-size: 1.15rem; }
    .pos-empty { padding: 2rem 0; text-align: center; color: var(--muted); grid-column: 1 / -1; }
    .pos-session { display: flex; gap: .35rem 1rem; flex-wrap: wrap; align-items: center; }
    .pos-switch { border: 1px solid var(--line); border-radius: var(--radius-lg); padding: var(--s-5); max-width: 340px; width: 100%; box-shadow: var(--shadow-pop); }
    .pos-switch::backdrop { background: rgba(17, 17, 17, .45); }
    .pos-pin { min-height: 3.5rem; font-size: 1.6rem; letter-spacing: .4em; text-align: center; }
    @media (max-width: 1100px) { .pos { grid-template-columns: 1fr; } .pos-cart { position: static; } }
</style>
@endpush

@section('content')
<x-page-header :title="'Punto de venta · '.$currentStore->name">
    @if ($session)
        <p class="page-header-sub pos-session">
            <span><x-badge tone="ok">Caja abierta</x-badge> <span class="mono">{{ $session->number }}</span></span>
            <span>Atiende: <strong>{{ auth()->user()->name }}</strong></span>
            <span>Responsable de caja: {{ $session->cashier?->name ?? 'sin asignar' }}</span>
            <span>Desde {{ $session->opened_at->format('d/m/Y H:i') }}</span>
            <span title="Total cobrado en todas las formas de pago">{{ $summary['sales_count'] }} ventas · {{ money($summary['sales_total']) }}</span>
            <span title="Fondo inicial + ventas en efectivo + entradas − salidas">Efectivo esperado: <strong>{{ money($summary['expected_cash']) }}</strong></span>
        </p>
    @else
        <p class="page-header-sub">Abre la caja para empezar a cobrar.</p>
    @endif
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('store.drawer') }}" id="pos-drawer-open">Abrir gaveta (F9)</a>
        @if ($canSwitchUser)
            <button class="btn btn-secondary" type="button" id="pos-switch-open">Cambiar cajero (F8)</button>
        @endif
        <details class="action-menu">
            <summary class="btn btn-secondary" aria-label="Más opciones">Más ▾</summary>
            <div class="action-menu-panel">
                @if ($session)
                    <a href="{{ route('store.cash.show', $session) }}">Caja / corte</a>
                @endif
                @if ($hasManyStores)
                    <a href="{{ route('store.select') }}">Cambiar tienda</a>
                @endif
                <a href="{{ route('sales.sales.index', ['channel' => 'store']) }}">Ventas de tienda</a>
                <a href="{{ route('store.print-help') }}" title="Imprimir tickets sin diálogo en Windows + Edge">Impresión directa</a>
            </div>
        </details>
    </x-slot:actions>
</x-page-header>
<script>
    document.addEventListener('keydown', (e) => {
        if (e.key === 'F9') { e.preventDefault(); window.location.href = document.getElementById('pos-drawer-open').href; }
    });
</script>

@if ($canSwitchUser)
    <dialog id="pos-switch" class="pos-switch" aria-labelledby="pos-switch-title">
        <form method="POST" action="{{ route('store.switch') }}">
            @csrf
            <h2 id="pos-switch-title">Cambiar cajero</h2>
            <p class="muted">Ahora: {{ auth()->user()->name }}. Ingresa tu PIN de caja.</p>
            <label for="pos-switch-pin" class="sr-only">PIN de caja</label>
            <input id="pos-switch-pin" class="pos-pin" type="password" name="pin" inputmode="numeric" pattern="[0-9]{4,6}" maxlength="6" autocomplete="off" required>
            <div class="form-actions">
                <button class="btn btn-secondary" type="button" onclick="this.closest('dialog').close()">Cancelar</button>
                <button class="btn" type="submit">Entrar</button>
            </div>
        </form>
    </dialog>
    <script>
    (() => {
        const dialog = document.getElementById('pos-switch');
        const open = () => { dialog.showModal(); dialog.querySelector('input[name=pin]').focus(); };
        document.getElementById('pos-switch-open')?.addEventListener('click', open);
        document.addEventListener('keydown', (e) => { if (e.key === 'F8') { e.preventDefault(); open(); } });
    })();
    </script>
@endif

@if (! $session)
    <section class="card" style="max-width:520px" aria-labelledby="pos-open-title">
        <div class="card-header"><h2 id="pos-open-title">Abrir caja de {{ $currentStore->name }}</h2></div>
        <form method="POST" action="{{ route('store.cash.open') }}">
            @csrf
            <input type="hidden" name="store_id" value="{{ $currentStore->id }}">
            <input type="hidden" name="redirect_to_pos" value="1">
            <x-field label="Fondo inicial en efectivo" for="opening_amount" required>
                <input id="opening_amount" class="pos-received" type="number" step="0.01" min="0" name="opening_amount" value="{{ old('opening_amount', '0.00') }}" required autofocus>
            </x-field>
            <x-field label="Cajero (vendedor)" for="cashier_id" hint="Las ventas de esta caja saldrán a nombre del cajero por defecto.">
                <select id="cashier_id" name="cashier_id">
                    <option value="">— Sin cajero —</option>
                    @foreach ($sellers as $seller)
                        <option value="{{ $seller->id }}" @selected((string) old('cashier_id', auth()->user()->seller_id) === (string) $seller->id)>{{ $seller->name }}</option>
                    @endforeach
                </select>
            </x-field>
            <button class="btn pos-checkout" type="submit">Abrir caja</button>
        </form>
    </section>
@else
    <form method="POST" action="{{ route('store.pos.checkout') }}" id="pos-form">
        @csrf
        <div class="pos">
            <section class="card" aria-label="Catálogo">
                <div class="pos-search">
                    <label for="pos-search" class="sr-only">Buscar producto o escanear código</label>
                    <input type="search" id="pos-search" placeholder="Escanea o escribe código / nombre y presiona Enter" autocomplete="off" autofocus>
                    <div id="pos-scan-status" class="pos-scan-status" role="alert" hidden></div>
                </div>
                <div class="pos-kind" role="group" aria-label="Tipo de artículo">
                    <button type="button" class="btn" data-kind="products">Productos</button>
                    <button type="button" class="btn btn-secondary" data-kind="combos">Combos</button>
                </div>
                <div class="pos-grid" id="pos-grid"></div>
            </section>

            <section class="card pos-cart" aria-labelledby="pos-cart-title">
                <div class="card-header">
                    <h2 id="pos-cart-title">Carrito</h2>
                    <button type="button" class="btn btn-sm btn-ghost" id="pos-clear">Vaciar</button>
                </div>
                <div class="pos-lines" id="pos-lines" aria-live="polite"></div>

                <div class="grid-2">
                    <x-field label="Descuento extra" for="discount_amount" class="mb-0">
                        <input id="discount_amount" type="number" step="0.01" min="0" name="discount_amount" value="{{ old('discount_amount', '0') }}" @unless ($canDiscount) readonly title="Sin permiso para descuentos" @endunless>
                    </x-field>
                    <x-field label="Vendedor" for="seller_id" class="mb-0">
                        <select id="seller_id" name="seller_id" data-no-search>
                            @foreach ($sellers as $seller)
                                <option value="{{ $seller->id }}" @selected((int) old('seller_id', $defaultSellerId) === (int) $seller->id)>{{ $seller->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                </div>

                <x-field label="Cliente (opcional)" for="customer_id" class="mt-3 mb-0">
                    <select id="customer_id" name="customer_id" data-placeholder="Consumidor final">
                        <option value="">Consumidor final</option>
                        @foreach ($customers as $customer)
                            @continue($customer->id === $walkInCustomerId)
                            <option value="{{ $customer->id }}" @selected((string) old('customer_id') === (string) $customer->id)>
                                {{ $customer->name }}{{ $customer->phone ? ' · '.$customer->phone : '' }}
                            </option>
                        @endforeach
                    </select>
                </x-field>

                <div class="pos-totals">
                    <div id="pos-list-row" hidden><span class="muted">Precio de lista</span><span id="pos-list">$0.00</span></div>
                    <div id="pos-promo-row" class="pos-promo-row" hidden><span id="pos-promo-label">Promo HUB</span><span id="pos-promo-save">−$0.00</span></div>
                    <div><span class="muted">Subtotal</span><span id="pos-subtotal">$0.00</span></div>
                    <div><span class="muted">Descuento extra</span><span id="pos-discount">−$0.00</span></div>
                    <div class="pos-grand"><span title="Productos con IVA menos promo y descuento">Total cobrado (IVA incluido)</span><span class="pos-total" id="pos-total">$0.00</span></div>
                </div>

                <input type="hidden" name="payment_method" id="payment_method" value="{{ old('payment_method', 'cash') }}">
                <div class="pos-methods" role="group" aria-label="Forma de pago">
                    @foreach ($paymentMethods as $key => $label)
                        <button type="button" data-method="{{ $key }}">{{ $label }}</button>
                    @endforeach
                </div>

                <div id="cash-box">
                    <x-field label="Efectivo recibido" for="amount_received" class="mb-0">
                        <input id="amount_received" class="pos-received" type="number" step="0.01" min="0" name="amount_received" value="{{ old('amount_received') }}">
                    </x-field>
                    <div class="pos-quick" id="pos-quick"></div>
                    <p class="pos-change-row"><span>Cambio</span><span class="pos-change" id="pos-change">$0.00</span></p>
                </div>

                <x-field label="Nota" for="notes">
                    <input id="notes" type="text" name="notes" value="{{ old('notes') }}" maxlength="1000" autocomplete="off">
                </x-field>

                <div id="pos-hidden"></div>
                <button class="btn pos-checkout" type="submit" id="pos-submit" disabled>Cobrar (F4)</button>
            </section>
        </div>
    </form>

    <script type="application/json" id="pos-products">@json($products)</script>
    <script type="application/json" id="pos-combos">@json($combos)</script>
    <script>
    (() => {
        const products = JSON.parse(document.getElementById('pos-products').textContent || '[]');
        const combos = JSON.parse(document.getElementById('pos-combos').textContent || '[]');
        const storageKey = 'rolo-pos-cart-{{ $currentStore->id }}';
        const canOverridePrice = @json($canOverridePrice);
        const fmt = (n) => window.crmMoney(Math.round((Number(n) || 0) * 100) / 100);
        const fmtPct = (n) => {
            const value = Math.round((Number(n) || 0) * 10) / 10;
            return (Number.isInteger(value) ? String(value) : value.toFixed(1)) + '%';
        };
        const promoPercentOf = (item) => {
            const regular = Number(item.regular_price || 0);
            const price = Number(item.price || 0);
            if (regular <= 0 || regular <= price + 0.009) return 0;
            const derived = ((regular - price) / regular) * 100;
            const stored = Number(item.promo_percent);
            if (stored > 0 && Math.abs(derived - stored) <= 0.55) return stored;
            return derived;
        };
        const hasVisiblePromo = (item) => Math.round(promoPercentOf(item) * 10) / 10 >= 0.1;
        const promoBadgeText = (item) => `Promo HUB −${fmtPct(promoPercentOf(item))}`;
        const norm = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/'/g, '-');

        const grid = document.getElementById('pos-grid');
        const search = document.getElementById('pos-search');
        const linesEl = document.getElementById('pos-lines');
        const hidden = document.getElementById('pos-hidden');
        const submit = document.getElementById('pos-submit');
        const discountInput = document.getElementById('discount_amount');
        const receivedInput = document.getElementById('amount_received');
        const methodInput = document.getElementById('payment_method');
        const cashBox = document.getElementById('cash-box');

        let kind = 'products';
        let cart = [];
        try { cart = JSON.parse(sessionStorage.getItem(storageKey) || '[]'); } catch { cart = []; }

        const catalog = () => (kind === 'products' ? products : combos);
        const canSell = (item) => item.on_demand || item.stock > 0;
        const hydratePromo = (line) => {
            if (line.type !== 'products') return line;
            const product = products.find((item) => item.id === line.id);
            if (!product) return line;
            return {
                ...line,
                regular_price: Number(product.regular_price || 0),
                promo: !!product.promo,
                promo_label: product.promo_label || 'Promo',
                promo_percent: Number(product.promo_percent || 0),
            };
        };
        cart = cart.map(hydratePromo);
        const lineHasPromo = (line) => hasVisiblePromo(line);
        const linePromoSave = (line) => lineHasPromo(line)
            ? Math.round((Number(line.regular_price) - Number(line.price)) * line.qty * 100) / 100
            : 0;
        const listTotal = () => cart.reduce((sum, line) => {
            const regular = lineHasPromo(line) ? Number(line.regular_price) : Number(line.price);
            return sum + line.qty * regular;
        }, 0);
        const promoSave = () => cart.reduce((sum, line) => sum + linePromoSave(line), 0);

        const renderGrid = () => {
            const q = norm(search.value.trim());
            const list = catalog()
                .filter((item) => !q || norm(item.code).includes(q) || norm(item.name).includes(q))
                .slice(0, 120);
            if (!list.length) {
                grid.innerHTML = '<div class="pos-empty">Sin resultados</div>';
                return;
            }
            grid.innerHTML = '';
            list.forEach((item) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'pos-tile';
                btn.disabled = !canSell(item);
                const promo = hasVisiblePromo(item);
                btn.innerHTML = `
                    <span class="pos-tile-name"></span>
                    <span class="pos-tile-meta"><span class="code"></span><span class="stock"></span></span>
                    <span class="pos-tile-price">
                        ${promo ? `<span class="pos-price-old">${fmt(item.regular_price)}</span>` : ''}
                        <span class="${promo ? 'pos-price-now' : ''}">${fmt(item.price)}</span>
                    </span>
                    ${promo ? `<span class="badge badge-accent pos-tile-promo">${promoBadgeText(item)}</span>` : ''}`;
                btn.querySelector('.pos-tile-name').textContent = (item.favorite ? '★ ' : '') + item.name;
                btn.querySelector('.code').textContent = item.code;
                btn.querySelector('.stock').textContent = item.on_demand ? 'On demand' : `Stock ${item.stock}`;
                btn.addEventListener('click', () => addToCart(kind, item));
                grid.appendChild(btn);
            });
        };

        const addToCart = (type, item) => {
            if (!canSell(item)) return;
            const existing = cart.find((line) => line.type === type && line.id === item.id);
            if (existing) {
                if (!item.on_demand && existing.qty >= item.stock) {
                    alert(`Solo hay ${item.stock} en stock de ${item.name}.`);
                    return;
                }
                existing.qty += 1;
            } else {
                cart.push({
                    type,
                    id: item.id,
                    name: item.name,
                    code: item.code,
                    price: Number(item.price),
                    regular_price: Number(item.regular_price || item.price),
                    promo: !!item.promo,
                    promo_label: item.promo_label || 'Promo',
                    promo_percent: Number(item.promo_percent || 0),
                    qty: 1,
                    stock: item.stock,
                    on_demand: !!item.on_demand,
                });
            }
            render();
        };

        const subtotal = () => cart.reduce((sum, line) => sum + line.qty * line.price, 0);
        const discount = () => Math.min(subtotal(), Math.max(0, parseFloat(discountInput.value || '0') || 0));
        const total = () => Math.max(0, Math.round((subtotal() - discount()) * 100) / 100);

        const renderLines = () => {
            if (!cart.length) {
                linesEl.innerHTML = '<div class="pos-empty">Agrega productos para cobrar</div>';
                return;
            }
            linesEl.innerHTML = '';
            cart.forEach((line, index) => {
                const row = document.createElement('div');
                row.className = 'pos-line';
                row.innerHTML = `
                    <div>
                        <div class="pos-line-name"></div>
                        <div class="muted text-xs"></div>
                    </div>
                    <div class="pos-line-total"></div>
                    <div class="pos-line-controls">
                        <button type="button" data-act="dec" aria-label="Quitar uno">−</button>
                        <input type="number" min="1" data-act="qty" aria-label="Cantidad">
                        <button type="button" data-act="inc" aria-label="Agregar uno">+</button>
                        ${line.type === 'products' && canOverridePrice ? '<input type="number" step="0.01" min="0" class="pos-line-price" data-act="price" title="Precio c/IVA" aria-label="Precio c/IVA">' : ''}
                    </div>
                    <div class="text-right"><button type="button" class="pos-remove" data-act="remove">Quitar</button></div>`;
                row.querySelector('.pos-line-name').textContent = (line.type === 'combos' ? 'Combo · ' : '') + line.name;
                row.querySelector('.muted').innerHTML = lineHasPromo(line)
                    ? `${line.code} · <span class="pos-price-old">${fmt(line.regular_price)}</span> <span class="pos-price-now">${fmt(line.price)}</span> c/u · ${promoBadgeText(line)}`
                    : `${line.code} · ${fmt(line.price)} c/u`;
                row.querySelector('.pos-line-total').textContent = fmt(line.qty * line.price);
                row.querySelector('[data-act="qty"]').value = line.qty;
                const priceInput = row.querySelector('[data-act="price"]');
                if (priceInput) priceInput.value = line.price.toFixed(2);

                row.addEventListener('click', (e) => {
                    const act = e.target.dataset.act;
                    if (act === 'inc') {
                        if (!line.on_demand && line.qty >= line.stock) { alert(`Solo hay ${line.stock} en stock.`); return; }
                        line.qty += 1; render();
                    }
                    if (act === 'dec') { line.qty = Math.max(1, line.qty - 1); render(); }
                    if (act === 'remove') { cart.splice(index, 1); render(); }
                });
                row.addEventListener('change', (e) => {
                    const act = e.target.dataset.act;
                    if (act === 'qty') {
                        let qty = Math.max(1, parseInt(e.target.value || '1', 10) || 1);
                        if (!line.on_demand && qty > line.stock) { alert(`Solo hay ${line.stock} en stock.`); qty = line.stock; }
                        line.qty = qty; render();
                    }
                    if (act === 'price') { line.price = Math.max(0, parseFloat(e.target.value || '0') || 0); render(); }
                });
                linesEl.appendChild(row);
            });
        };

        const renderQuick = () => {
            const quick = document.getElementById('pos-quick');
            const t = total();
            const options = [t, ...[1, 5, 10, 20, 50, 100].filter((v) => v > t).slice(0, 4)];
            const rounded = Math.ceil(t);
            if (rounded > t && !options.includes(rounded)) options.splice(1, 0, rounded);
            quick.innerHTML = '';
            [...new Set(options.map((v) => Math.round(v * 100) / 100))].forEach((value) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = value === t ? `Exacto ${fmt(value)}` : fmt(value);
                b.addEventListener('click', () => { receivedInput.value = value.toFixed(2); renderTotals(); });
                quick.appendChild(b);
            });
        };

        const renderTotals = () => {
            const save = promoSave();
            const listRow = document.getElementById('pos-list-row');
            const promoRow = document.getElementById('pos-promo-row');
            if (save > 0.009) {
                listRow.hidden = false;
                promoRow.hidden = false;
                const percents = [...new Set(cart.filter(lineHasPromo).map((line) => fmtPct(promoPercentOf(line))))];
                document.getElementById('pos-promo-label').textContent = percents.length === 1
                    ? `Promo HUB −${percents[0]}`
                    : 'Promo HUB (varios %)';
                document.getElementById('pos-list').textContent = fmt(listTotal());
                document.getElementById('pos-promo-save').textContent = '−' + fmt(save);
            } else {
                listRow.hidden = true;
                promoRow.hidden = true;
            }
            document.getElementById('pos-subtotal').textContent = fmt(subtotal());
            document.getElementById('pos-discount').textContent = '−' + fmt(discount());
            document.getElementById('pos-total').textContent = fmt(total());

            const isCash = methodInput.value === 'cash';
            cashBox.style.display = isCash ? '' : 'none';
            const received = parseFloat(receivedInput.value || '0') || 0;
            const change = received - total();
            document.getElementById('pos-change').textContent = received > 0 ? fmt(Math.max(0, change)) : '$0.00';

            const cashOk = !isCash || !receivedInput.value || received + 0.009 >= total();
            submit.disabled = !cart.length || !cashOk;
            submit.textContent = cart.length ? `Cobrar ${fmt(total())} (F4)` : 'Cobrar (F4)';
        };

        const syncHidden = () => {
            hidden.innerHTML = '';
            let i = 0, c = 0;
            cart.forEach((line) => {
                if (line.type === 'products') {
                    hidden.insertAdjacentHTML('beforeend',
                        `<input type="hidden" name="items[${i}][product_id]" value="${line.id}">` +
                        `<input type="hidden" name="items[${i}][quantity]" value="${line.qty}">` +
                        `<input type="hidden" name="items[${i}][unit_price_with_vat]" value="${line.price.toFixed(2)}">`);
                    i++;
                } else {
                    hidden.insertAdjacentHTML('beforeend',
                        `<input type="hidden" name="combos[${c}][combo_id]" value="${line.id}">` +
                        `<input type="hidden" name="combos[${c}][quantity]" value="${line.qty}">`);
                    c++;
                }
            });
        };

        const render = () => {
            sessionStorage.setItem(storageKey, JSON.stringify(cart));
            renderLines();
            renderQuick();
            renderTotals();
        };

        const setMethod = (method) => {
            methodInput.value = method;
            document.querySelectorAll('[data-method]').forEach((b) => b.classList.toggle('active', b.dataset.method === method));
            renderTotals();
        };

        document.querySelectorAll('[data-method]').forEach((b) => b.addEventListener('click', () => setMethod(b.dataset.method)));
        document.querySelectorAll('[data-kind]').forEach((b) => b.addEventListener('click', () => {
            kind = b.dataset.kind;
            document.querySelectorAll('[data-kind]').forEach((x) => x.classList.toggle('btn-secondary', x.dataset.kind !== kind));
            renderGrid();
            search.focus();
        }));

        const scanStatus = document.getElementById('pos-scan-status');
        let audio;
        const beep = () => {
            try {
                audio = audio || new (window.AudioContext || window.webkitAudioContext)();
                const osc = audio.createOscillator();
                const gain = audio.createGain();
                osc.type = 'square';
                osc.frequency.value = 220;
                gain.gain.value = 0.08;
                osc.connect(gain).connect(audio.destination);
                osc.start();
                osc.stop(audio.currentTime + 0.25);
            } catch (_) {}
        };
        const flashStatus = (text) => {
            scanStatus.textContent = text;
            scanStatus.hidden = !text;
            clearTimeout(flashStatus.t);
            if (text) flashStatus.t = setTimeout(() => { scanStatus.hidden = true; }, 4000);
        };

        const findByCode = (raw) => {
            const q = norm(raw.trim());
            return products.find((p) => norm(p.code) === q)
                || products.find((p) => (p.barcodes || []).some((b) => norm(b) === q))
                || combos.find((p) => norm(p.code) === q);
        };
        const addExact = (item) => addToCart(products.includes(item) ? 'products' : 'combos', item);

        search.addEventListener('input', renderGrid);
        search.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const q = norm(search.value.trim());
            if (!q) return;
            const exact = findByCode(search.value);
            if (exact) {
                addExact(exact);
            } else {
                const matches = catalog().filter((item) => canSell(item) && (norm(item.code).includes(q) || norm(item.name).includes(q)));
                if (matches.length === 1) {
                    addToCart(kind, matches[0]);
                } else {
                    if (!matches.length) { beep(); flashStatus(`No se encontró «${search.value.trim()}»`); }
                    return;
                }
            }
            flashStatus('');
            search.value = '';
            renderGrid();
        });

        // Barcode scanners type like a very fast keyboard ending in Enter. Catch scans
        // even when the focus is outside the search box (a button, the cash received field…).
        const scan = { buffer: '', last: 0, fast: true, field: null, fieldValue: '' };
        const isEditable = (el) => el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
        document.addEventListener('keydown', (e) => {
            const target = e.target;
            if (target === search || e.ctrlKey || e.metaKey || e.altKey) return;
            if (document.querySelector('dialog[open]')) return;

            const now = performance.now();
            if (e.key.length === 1) {
                if (now - scan.last > 80) {
                    scan.buffer = '';
                    scan.fast = true;
                    scan.field = isEditable(target) ? target : null;
                    scan.fieldValue = scan.field ? scan.field.value : '';
                } else if (scan.buffer && now - scan.last > 50) {
                    scan.fast = false;
                }
                scan.buffer += e.key;
                scan.last = now;
                return;
            }

            if (e.key !== 'Enter') return;
            const code = scan.buffer;
            const wasScan = code.length >= 3 && scan.fast && now - scan.last < 80;
            scan.buffer = '';
            if (!wasScan) return;

            e.preventDefault();
            if (scan.field && 'value' in scan.field) {
                scan.field.value = scan.fieldValue;
                scan.field.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const item = findByCode(code);
            if (item) {
                addExact(item);
                flashStatus('');
            } else {
                beep();
                flashStatus(`No se encontró «${code.trim()}»`);
            }
            search.focus();
        }, true);

        discountInput.addEventListener('input', () => { renderQuick(); renderTotals(); });
        receivedInput.addEventListener('input', renderTotals);
        document.getElementById('pos-clear').addEventListener('click', () => {
            if (cart.length && !confirm('¿Vaciar el carrito?')) return;
            cart = []; render(); search.focus();
        });

        document.getElementById('pos-form').addEventListener('submit', (e) => {
            if (!cart.length) { e.preventDefault(); return; }
            syncHidden();
            submit.disabled = true;
            submit.textContent = 'Procesando…';
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'F4') { e.preventDefault(); if (!submit.disabled) document.getElementById('pos-form').requestSubmit(); }
            if (e.key === 'F2') { e.preventDefault(); search.focus(); }
        });

        setMethod(methodInput.value || 'cash');
        renderGrid();
        render();
    })();
    </script>
@endif
@endsection
