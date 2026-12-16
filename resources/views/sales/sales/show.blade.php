@extends('layouts.app')

@section('title', $sale->number)

@section('content')
@php
    $customer = $sale->customer;
    $departments = \App\Support\ElSalvadorGeo::departmentNames();
    $selectedDepartment = old('department', $customer?->department);
    $municipalities = filled($selectedDepartment)
        ? \App\Support\ElSalvadorGeo::municipalityNames($selectedDepartment)
        : [];
    $canEdit = $sale->isConfirmed() && auth()->user()->can('sales.edit');
    $canSeeCosts = auth()->user()->can('inventory.costs');
    $canEditPerm = auth()->user()->can('sales.edit');
    $canVoidPerm = auth()->user()->can('sales.void');
    $canUpdateSistrack = $canEdit && $sale->hasSistrackLabel();
    $courierName = $sale->shippingCarrier?->courierName() ?? 'Sistrack';
    $canPrintCourierLabel = $sale->hasSistrackLabel() && $sale->courier_provider === 'tnt' && auth()->user()->can('sales.export');
    $sistrackActions = $canEditPerm && ($canUpdateSistrack || $sale->canSyncSistrackStatus() || $sale->canResendToSistrack());
    $statusActions = $canEditPerm && ($sale->canMarkDelivered() || $sale->canMarkReturned());
    $voidAction = $canVoidPerm && ! $sale->isVoided()
        && ($sale->isConfirmed() || $sale->isInTransit() || $sale->isDelivered() || $sale->isReturned());
    $productsTotal = (float) $sale->total - (float) $sale->shipping_amount;
    $realMargin = $sale->realMarginWithVat();
@endphp

<x-page-header :title="$sale->number" :back="route('sales.sales.index')" back-label="Ventas">
    <p class="page-header-sub">
        {{ $sale->sold_at->format('d/m/Y H:i') }} ·
        @if ($customer)
            <a href="{{ route('sales.customers.show', $customer) }}">{{ $customer->name }}</a> ·
        @endif
        Vendedor: {{ $sale->seller?->name ?? '—' }} ·
        {{ config('sales.payment_methods')[$sale->payment_method] ?? $sale->payment_method }} ·
        {{ $sale->channelLabel() }}
        @if ($sale->cashSession)
            (<a href="{{ route('store.cash.show', $sale->cashSession) }}">{{ $sale->cashSession->number }}</a>)
        @endif
        @if ($sale->isPaidBeforeShipping())
            · {{ $courierName }} cobrará {{ money($sale->sistrackCollectAmount()) }} (ya pagado)
        @endif
    </p>
    <x-slot:actions>
        @if ($canEditPerm && $sale->canSendToSistrack())
            <form method="POST" action="{{ route('sales.sales.send-sistrack.one', $sale) }}" id="sistrack-one-form">
                @csrf
                <button class="btn" type="submit" id="sistrack-one-btn" @if ($sale->isPaidBeforeShipping()) title="{{ $courierName }} cobrará $0.00 porque ya pagó por transferencia" @endif>Enviar a {{ $courierName }}</button>
            </form>
        @endif
        @if ($canPrintCourierLabel)
            <button class="btn btn-secondary" type="button" data-label-modal-open>Imprimir etiqueta T&amp;T</button>
        @endif
        @if ($sale->isStoreSale())
            <a class="btn btn-secondary" href="{{ route('store.sales.ticket', $sale) }}" target="_blank">Imprimir ticket</a>
        @endif

        @if ($sistrackActions || $statusActions || $voidAction)
            <details class="action-menu">
                <summary class="btn btn-secondary">Más acciones ▾</summary>
                <div class="action-menu-panel">
                    @if ($sistrackActions)
                        <div class="action-menu-label">{{ $courierName }}</div>
                        @if ($canUpdateSistrack)
                            <form method="POST" action="{{ route('sales.sales.update-sistrack.one', $sale) }}" onsubmit="return confirm(@js('¿Actualizar la orden en '.$courierName.' con los datos actuales?'."\n\n".($courierName === 'T&T' ? 'T&T solo permite cambiar destinatario y monto a cobrar; la descripción queda igual.' : 'Misma guía: cliente, dirección, descripción y monto a cobrar.')))">
                                @csrf
                                <button type="submit" title="Envía los datos actuales sin crear guía nueva">Actualizar {{ $courierName }} ahora</button>
                            </form>
                        @endif
                        @if ($sale->canSyncSistrackStatus())
                            <form method="POST" action="{{ route('sales.sales.sync-sistrack-status.one', $sale) }}">
                                @csrf
                                <button type="submit">Sincronizar estado</button>
                            </form>
                        @endif
                        @if ($sale->canResendToSistrack())
                            <form method="POST" action="{{ route('sales.sales.resend-sistrack.one', $sale) }}" id="sistrack-one-form">
                                @csrf
                                <button type="submit" id="sistrack-one-btn">Reenviar (guía nueva)</button>
                            </form>
                        @endif
                    @endif

                    @if ($statusActions)
                        @if ($sistrackActions)<div class="action-menu-sep"></div>@endif
                        <div class="action-menu-label">Estado</div>
                        @if ($sale->canMarkDelivered())
                            <form method="POST" action="{{ route('sales.sales.mark-delivered.one', $sale) }}" onsubmit="return confirm('¿Marcar esta venta como entregada?')">
                                @csrf
                                <button type="submit">Marcar entregada</button>
                            </form>
                        @endif
                        @if ($sale->canMarkReturned())
                            <form method="POST" action="{{ route('sales.sales.mark-returned.one', $sale) }}" onsubmit="return confirm('¿Marcar esta venta como devolución?\n\nEl producto vuelve: se reingresa stock.\nEn costos sigue contando la pérdida de flete.')">
                                @csrf
                                <button type="submit">Marcar devolución</button>
                            </form>
                        @endif
                    @endif

                    @if ($voidAction)
                        @php
                            $voidConfirm = match (true) {
                                $sale->isConfirmed() => "¿Anular esta venta?\n\nEl pedido no cumplió el ciclo (error o cancelación). Se restaura stock.",
                                $sale->isReturned() => "¿Anular esta venta?\n\nYa es devolución: el stock ya se reingresó; solo se anula el registro.",
                                default => "¿Anular esta venta?\n\nSe restaura stock.",
                            };
                            if ($sale->hasSistrackLabel()) {
                                $voidConfirm .= "\n\nOJO: ya está en {$courierName}. Esto no cancela la guía allá; cancélala también en {$courierName}.";
                            }
                        @endphp
                        @if ($sistrackActions || $statusActions)<div class="action-menu-sep"></div>@endif
                        <form method="POST" action="{{ route('sales.sales.void', $sale) }}" onsubmit="return confirm(@js($voidConfirm))">
                            @csrf
                            <button class="danger" type="submit">Anular venta</button>
                        </form>
                    @endif
                </div>
            </details>
        @endif
    </x-slot:actions>
</x-page-header>

@if ($canUpdateSistrack)
    <label class="alert alert-warn" data-sistrack-toggle>
        <input type="checkbox" id="update-sistrack-toggle" class="mt-1">
        <span>
            <strong>Actualizar también en {{ $courierName }} al guardar cambios</strong>
            <span class="cell-sub">
                Esta venta ya tiene guía en {{ $courierName }} ({{ $sale->customerTrackingCode() ?? 'ID '.$sale->sistrack_external_id }}). Si lo marcas, cada cambio que guardes abajo (cliente, envío, productos, descuentos) actualiza la misma orden allá: cliente, dirección, descripción y monto a cobrar.
                Si no, solo cambia aquí. También puedes usar «Más acciones → Actualizar {{ $courierName }} ahora» al terminar.
            </span>
        </span>
    </label>
    <script>
    (() => {
        const toggle = document.getElementById('update-sistrack-toggle');
        const key = 'sale-update-sistrack-{{ $sale->id }}';
        toggle.checked = sessionStorage.getItem(key) === '1';
        toggle.addEventListener('change', () => sessionStorage.setItem(key, toggle.checked ? '1' : '0'));
        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (!toggle.checked || !form.matches('form[data-sale-edit]')) return;
            if (form.querySelector('input[name="update_sistrack"]')) return;
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'update_sistrack';
            input.value = '1';
            form.appendChild(input);
        }, true);
    })();
    </script>
@endif

@if ($errors->has('sistrack') || $errors->has('status'))
    <x-alert tone="danger">{{ $errors->first('sistrack') ?: $errors->first('status') }}</x-alert>
@endif

<div class="kpis">
    <x-kpi label="Estado">
        <span class="badge {{ $sale->statusBadgeClass() }}">{{ $sale->statusLabel() }}</span>
        <x-slot:sub>
            @if ($sale->isStuckInTransit())
                <span class="text-danger">En ruta ≥ 7 días</span>
            @endif
            @if ($sale->sistrack_shipping_status)
                <span class="cell-sub">{{ $courierName }}: {{ $sale->sistrack_shipping_status }}</span>
            @endif
        </x-slot:sub>
    </x-kpi>
    <x-kpi :label="$courierName">
        @if ($sale->has_shipping)
            <span class="badge {{ $sale->isSistrackSent() ? 'badge-ok' : ($sale->sistrack_status === 'failed' ? 'badge-off' : 'badge-warn') }}">{{ $sale->sistrackStatusLabel() }}</span>
        @else
            —
        @endif
        <x-slot:sub>
            @if ($sale->has_shipping)
                @if ($sale->sistrack_status_synced_at)
                    Última sync {{ $sale->sistrack_status_synced_at->format('d/m/Y H:i') }}
                @elseif ($sale->sistrack_last_attempt_at)
                    Último intento {{ $sale->sistrack_last_attempt_at->format('d/m/Y H:i') }}
                @endif
            @else
                Sin envío
            @endif
        </x-slot:sub>
    </x-kpi>
    <x-kpi label="Total cobrado" :value="money($sale->total)" hint="Productos con IVA + envío cobrado" accent title="Productos con IVA + envío cobrado al cliente" />
    @if ($canSeeCosts)
        <x-kpi label="Margen real" :value="money($realMargin)" :tone="$realMargin < 0 ? 'danger' : 'ok'" title="Total cobrado − costo de productos (COGS) − costo del courier">
            <x-slot:sub>
                {{ money($sale->total) }} cobrado − {{ money($sale->cogs_total) }} costo{{ $sale->carrierCostTotal() > 0 ? ' − '.money($sale->carrierCostTotal()).' courier' : '' }}
            </x-slot:sub>
        </x-kpi>
    @endif
</div>

<div class="grid-main-side">
    {{-- ===== Main column: items, totals tool, FIFO ===== --}}
    <div class="stack">
        <section class="card card-flush" aria-labelledby="sale-items-title">
            <div class="card-header">
                <div>
                    <h2 id="sale-items-title">Ítems</h2>
                    @if ($canEdit)
                        <span class="muted">Puedes corregir cantidad, precio y descuentos de línea (todo con IVA incluido). El stock FIFO y la comisión COD se recalculan.</span>
                    @endif
                </div>
            </div>

            @if (! $canEdit && ((float) $sale->discount_percent > 0 || (float) $sale->discount_amount > 0))
                <div class="card-body">
                    <p class="muted m-0">
                        Descuento global:
                        @if ((float) $sale->discount_percent > 0) {{ number_format((float) $sale->discount_percent, 2) }}% @endif
                        @if ((float) $sale->discount_amount > 0) {{ money($sale->discount_amount) }} @endif
                    </p>
                </div>
            @endif

            <x-table>
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th class="num">Cant.</th>
                        <th class="num" title="Precio unitario con IVA">Precio unit. c/IVA</th>
                        <th class="num">Desc. % / $</th>
                        <th class="num" title="Cantidad × precio con IVA − descuentos de línea">Total línea c/IVA</th>
                        @if ($canSeeCosts)<th class="num" title="Costo de los productos vendidos (FIFO)">Costo (COGS)</th>@endif
                        @if ($canEdit)
                            <th><span class="sr-only">Acciones</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sale->items as $item)
                        @php
                            $itemUnitWithVat = price_with_vat((float) $item->unit_price_without_vat);
                        @endphp
                        <tr>
                            <td>
                                <span class="cell-title">{{ $item->product?->code }} — {{ $item->product?->name }}</span>
                                @if ($item->combo)
                                    <span class="cell-sub">Combo {{ $item->combo->code }} — {{ $item->combo->name }}</span>
                                @endif
                            </td>
                            @if ($canEdit)
                                <td colspan="3">
                                    <form method="POST" action="{{ route('sales.sales.items.update', [$sale, $item]) }}" data-sale-edit style="display:grid;grid-template-columns:4.5rem 5.5rem 4.25rem 4.25rem auto;gap:.35rem;align-items:center">
                                        @csrf
                                        @method('PATCH')
                                        <input type="number" min="0" step="1" name="quantity" value="{{ old('quantity', $item->quantity) }}" required title="Cantidad" aria-label="Cantidad">
                                        <input type="number" min="0" step="0.01" name="unit_price_with_vat" value="{{ old('unit_price_with_vat', number_format($itemUnitWithVat, 2, '.', '')) }}" required title="Precio unitario c/IVA" aria-label="Precio unitario c/IVA">
                                        <input type="number" min="0" max="100" step="0.01" name="discount_percent" value="{{ old('discount_percent', number_format((float) $item->discount_percent, 2, '.', '')) }}" title="Desc. %" aria-label="Descuento %">
                                        <input type="number" min="0" step="0.01" name="discount_amount" value="{{ old('discount_amount', number_format((float) $item->discount_amount, 2, '.', '')) }}" title="Desc. monto" aria-label="Descuento monto">
                                        <button class="btn btn-sm btn-secondary" type="submit">OK</button>
                                    </form>
                                    <span class="cell-sub text-xs">cant · precio c/IVA · desc% · desc$</span>
                                </td>
                            @else
                                <td class="num">{{ $item->quantity }}</td>
                                <td class="num"><x-money :value="$itemUnitWithVat" /></td>
                                <td class="num">
                                    @if ($item->discount_percent > 0) {{ number_format($item->discount_percent, 2) }}% @endif
                                    @if ($item->discount_amount > 0) {{ money($item->discount_amount) }} @endif
                                    @if ($item->discount_percent == 0 && $item->discount_amount == 0) <span class="muted">—</span> @endif
                                </td>
                            @endif
                            <td class="num strong"><x-money :value="$item->line_total" /></td>
                            @if ($canSeeCosts)<td class="num"><x-money :value="$item->cogs_total" muted /></td>@endif
                            @if ($canEdit)
                                <td class="actions-cell">
                                    <form method="POST" action="{{ route('sales.sales.items.destroy', [$sale, $item]) }}" data-sale-edit onsubmit="return confirm('¿Quitar este producto de la venta?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-danger-outline" type="submit">Quitar</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </x-table>

            @if ($canEdit)
                <div class="card-body">
                    <h3 class="form-section-title">Agregar producto</h3>
                    <form method="POST" action="{{ route('sales.sales.items.store', $sale) }}" data-sale-edit>
                        @csrf
                        <div class="grid-3">
                            <x-field label="Producto" for="add_product_id" required>
                                <select id="add_product_id" name="product_id" required data-searchable data-add-product>
                                    <option value="">— Selecciona —</option>
                                    @foreach ($products as $product)
                                        <option
                                            value="{{ $product->id }}"
                                            data-price="{{ number_format((float) $product->effectiveSalePriceWithVat(\App\Models\Product::PROMO_CHANNEL_SHIPPING), 2, '.', '') }}"
                                            @selected((string) old('product_id') === (string) $product->id)
                                        >
                                            {{ $product->code }} — {{ $product->name }}
                                            · stock {{ (int) ($product->stock_on_hand ?? 0) }}
                                            @if ($product->free_shipping) · envío gratis @endif
                                        </option>
                                    @endforeach
                                </select>
                            </x-field>
                            <x-field label="Cantidad" for="add_quantity" required>
                                <input id="add_quantity" type="number" min="1" step="1" name="quantity" value="{{ old('quantity', 1) }}" required>
                            </x-field>
                            <x-field label="Precio unit. c/IVA" for="add_unit_price_with_vat" required>
                                <input
                                    id="add_unit_price_with_vat"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    name="unit_price_with_vat"
                                    value="{{ old('unit_price_with_vat') }}"
                                    required
                                    data-add-price
                                >
                            </x-field>
                        </div>
                        <div class="grid-3">
                            <x-field label="Desc. %" for="add_discount_percent">
                                <input id="add_discount_percent" type="number" min="0" max="100" step="0.01" name="discount_percent" value="{{ old('discount_percent', 0) }}">
                            </x-field>
                            <x-field label="Desc. monto" for="add_discount_amount">
                                <input id="add_discount_amount" type="number" min="0" step="0.01" name="discount_amount" value="{{ old('discount_amount', 0) }}">
                            </x-field>
                            <div class="field cluster mt-4">
                                <button class="btn" type="submit">Agregar a la venta</button>
                            </div>
                        </div>
                    </form>
                </div>
            @endif
        </section>

        @if ($canEdit)
            @php
                // Item rows and "Agregar producto" also post discount_percent / discount_amount;
                // only this form posts target_products_total_with_vat, so use it to attribute errors.
                $discountsFormFailed = $errors->any() && array_key_exists('target_products_total_with_vat', session()->getOldInput());
            @endphp
            <details class="card disclosure" @if ($discountsFormFailed) open @endif>
                <summary>
                    <span>Rectificar total de productos <span class="muted">· descuento global</span></span>
                </summary>
                <div class="disclosure-body">
                    <form method="POST" action="{{ route('sales.sales.discounts.update', $sale) }}" data-sale-edit>
                        @csrf
                        @method('PATCH')
                        <p class="muted">
                            Escribe el <strong>total de productos</strong> que quieres cobrar (sin envío). Se ajusta el descuento global automáticamente.
                            Productos c/IVA actual: {{ money($productsTotal) }} · total cobrado con envío: {{ money($sale->total) }}
                        </p>
                        <div class="grid-3">
                            <x-field label="Total productos deseado (c/IVA)" for="target_products_total_with_vat" class="mb-0">
                                <input
                                    id="target_products_total_with_vat"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    name="target_products_total_with_vat"
                                    value="{{ old('target_products_total_with_vat') }}"
                                    placeholder="{{ number_format($productsTotal, 2, '.', '') }}"
                                >
                            </x-field>
                            <div class="field mb-0">
                                <label for="discount_percent">Desc. global %</label>
                                <input id="discount_percent" type="number" min="0" max="100" step="0.01" name="discount_percent" value="{{ old('discount_percent', number_format((float) $sale->discount_percent, 2, '.', '')) }}">
                                @if ($discountsFormFailed && $errors->has('discount_percent'))
                                    <span class="field-error">{{ $errors->first('discount_percent') }}</span>
                                @endif
                            </div>
                            <div class="field mb-0">
                                <label for="discount_amount">Desc. global monto</label>
                                <input id="discount_amount" type="number" min="0" step="0.01" name="discount_amount" value="{{ old('discount_amount', number_format((float) $sale->discount_amount, 2, '.', '')) }}">
                                @if ($discountsFormFailed && $errors->has('discount_amount'))
                                    <span class="field-error">{{ $errors->first('discount_amount') }}</span>
                                @endif
                            </div>
                        </div>
                        <p class="field-hint">
                            Si llenas el total deseado, se ignora el % y se calcula el monto de descuento. Para subir el total por encima del bruto, edita el precio unitario de la línea.
                        </p>
                        <div class="form-actions">
                            <button class="btn" type="submit">Aplicar total / descuentos</button>
                        </div>
                    </form>
                </div>
            </details>
        @endif

        @if ($canSeeCosts)
            <section class="card card-flush" aria-labelledby="sale-fifo-title">
                <div class="card-header">
                    <h2 id="sale-fifo-title">Desglose FIFO / COGS</h2>
                </div>
                <x-table class="table-compact">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Lote</th>
                            <th class="num">Cant.</th>
                            <th class="num" title="Precio de compra unitario del lote">P. compra</th>
                            <th class="num" title="Costo de los productos vendidos">COGS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sale->items as $item)
                            @forelse ($item->lotAllocations as $allocation)
                                <tr>
                                    <td>{{ $item->product?->code }}</td>
                                    <td>{{ $allocation->inventoryLot?->lot_number ?? 'On demand (sin lote)' }}</td>
                                    <td class="num">{{ $allocation->quantity }}</td>
                                    <td class="num"><x-money :value="$allocation->purchase_price" /></td>
                                    <td class="num"><x-money :value="$allocation->cogs_amount" /></td>
                                </tr>
                            @empty
                                <tr class="row-muted">
                                    <td colspan="5">Sin asignaciones para {{ $item->product?->code }}</td>
                                </tr>
                            @endforelse
                        @endforeach
                    </tbody>
                </x-table>
            </section>
        @endif
    </div>

    {{-- ===== Side column: summary, customer, shipping, seller ===== --}}
    <aside class="stack">
        <section class="card" aria-labelledby="sale-summary-title">
            <div class="card-header"><h2 id="sale-summary-title">Resumen de cobro</h2></div>
            <dl class="summary">
                <div>
                    <dt title="Productos con IVA, después de descuentos">Productos c/IVA</dt>
                    <dd>{{ money($productsTotal) }}</dd>
                </div>
                <div>
                    <dt class="small">IVA incluido</dt>
                    <dd class="small muted">{{ money($sale->vat_amount) }}</dd>
                </div>
                <div>
                    <dt>Envío cobrado</dt>
                    <dd>
                        @if (! $sale->has_shipping)
                            <x-badge tone="neutral">Sin envío</x-badge>
                        @elseif ((float) $sale->shipping_amount > 0)
                            {{ money($sale->shipping_amount) }}
                            <span class="cell-sub">Lo que paga el cliente</span>
                        @else
                            {{ money(0) }}
                            <span class="cell-sub">Gratis para el cliente</span>
                        @endif
                    </dd>
                </div>
                <div class="summary-total">
                    <dt title="Productos con IVA + envío cobrado">Total cobrado</dt>
                    <dd>{{ money($sale->total) }}</dd>
                </div>
                @if ($canSeeCosts)
                    <div>
                        <dt>Costo productos (COGS)</dt>
                        <dd>−{{ money($sale->cogs_total) }}</dd>
                    </div>
                    @if ($sale->carrierCostTotal() > 0)
                        <div>
                            <dt>Costo courier</dt>
                            <dd>−{{ money($sale->carrierCostTotal()) }}</dd>
                        </div>
                    @endif
                    <div class="summary-total">
                        <dt title="Total cobrado − COGS − costo del courier">Margen real</dt>
                        <dd><x-money :value="$realMargin" /></dd>
                    </div>
                @endif
            </dl>
        </section>

        <section class="card" aria-labelledby="sale-customer-title">
            <div class="card-header">
                <div>
                    <h2 id="sale-customer-title">Cliente / entrega</h2>
                    <span class="muted">
                        Contra entrega: puedes corregir nombre y dirección antes de despachar.
                        @if ($customer)
                            · {{ $customer->code }}
                        @endif
                    </span>
                </div>
            </div>

            @if ($canEdit && $customer)
                <form method="POST" action="{{ route('sales.sales.customer.update', $sale) }}" data-sale-edit data-geo-root>
                    @csrf
                    @method('PATCH')
                    <x-field label="Nombre" for="customer_name" required :error="$errors->first('name')">
                        <input id="customer_name" type="text" name="name" value="{{ old('name', $customer->name) }}" required autocomplete="off">
                    </x-field>
                    <x-field label="Teléfono" for="customer_phone" required :error="$errors->first('phone')">
                        <input id="customer_phone" type="text" name="phone" value="{{ old('phone', $customer->phone) }}" autocomplete="off" inputmode="tel" required>
                    </x-field>
                    <x-field label="Email" for="customer_email" :error="$errors->first('email')">
                        <input id="customer_email" type="email" name="email" value="{{ old('email', $customer->email) }}" autocomplete="off">
                    </x-field>
                    <x-field label="Dirección" for="customer_address" :error="$errors->first('address')">
                        <input id="customer_address" type="text" name="address" value="{{ old('address', $customer->address) }}" autocomplete="off">
                    </x-field>
                    <x-field label="Departamento" for="customer_department">
                        <select id="customer_department" name="department" data-geo-department data-searchable>
                            <option value="">— Selecciona —</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department }}" @selected(old('department', $customer->department) === $department)>{{ $department }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Municipio" for="customer_municipality">
                        <select
                            id="customer_municipality"
                            name="municipality"
                            data-geo-municipality
                            data-searchable
                            data-selected="{{ old('municipality', $customer->municipality) }}"
                            @disabled(! filled(old('department', $customer->department)))
                        >
                            <option value="">— Selecciona —</option>
                            @foreach ($municipalities as $municipality)
                                <option value="{{ $municipality }}" @selected(old('municipality', $customer->municipality) === $municipality)>{{ $municipality }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid-2">
                        <x-field label="País" for="customer_country">
                            <input id="customer_country" type="text" name="country" value="{{ old('country', $customer->country ?: 'El Salvador') }}">
                        </x-field>
                        <x-field label="Código postal" for="customer_postal_code">
                            <input id="customer_postal_code" type="text" name="postal_code" value="{{ old('postal_code', $customer->postal_code) }}" data-geo-postal>
                        </x-field>
                    </div>
                    <div class="form-actions">
                        <button class="btn" type="submit">Guardar datos de entrega</button>
                    </div>
                </form>
            @elseif ($customer)
                <dl class="dl">
                    <dt>Nombre</dt><dd><strong>{{ $customer->name }}</strong></dd>
                    <dt>Teléfono</dt><dd class="tabular">{{ $customer->phone ?: '—' }}</dd>
                    <dt>Dirección</dt><dd>{{ $customer->address ?: '—' }}</dd>
                    <dt>Departamento</dt><dd>{{ $customer->department ?: '—' }}</dd>
                    <dt>Municipio</dt><dd>{{ $customer->municipality ?: '—' }}</dd>
                    <dt>País / CP</dt><dd>{{ $customer->country ?: '—' }} · {{ $customer->postal_code ?: '—' }}</dd>
                </dl>
            @else
                <p class="muted m-0">Sin cliente asociado.</p>
            @endif
        </section>

        @if ($sale->has_shipping || $canEdit)
            <section class="card" aria-labelledby="sale-shipping-title">
                <div class="card-header">
                    <div>
                        <h2 id="sale-shipping-title">Envío: cliente vs empresa</h2>
                        <span class="muted">El monto al cliente y el costo del courier son independientes; juntos dan el margen real.</span>
                    </div>
                </div>

                @if ($sale->has_shipping)
                    @if ($sale->customerTrackingCode() || $sale->sistrack_last_error)
                        <div class="stack-sm mb-4">
                            @if ($sale->customerTrackingCode())
                                @include('partials.courier-tracking', [
                                    'code' => $sale->customerTrackingCode(),
                                    'url' => $sale->courier_provider === 'tnt' ? $sale->courier_tracking_url : null,
                                    'courier' => $sale->courier_provider === 'tnt' ? 'T&T' : 'Sistrack',
                                ])
                            @endif
                            @if ($sale->sistrack_last_error)
                                <p class="small text-danger m-0">{{ $sale->sistrack_last_error }}</p>
                            @endif
                        </div>
                    @endif
                    <dl class="dl mb-4">
                        <dt>Empresa</dt><dd>{{ $sale->shippingCarrier?->name ?? '—' }}</dd>
                        <dt>Tipo T&amp;T</dt><dd>{{ \App\Support\TntAgencies::TYPE_LABELS[$sale->tntDeliveryType()] ?? 'Puerta a puerta' }}</dd>
                        @if ($sale->isAgencyToAgency())
                            <dt>Agencia destino</dt><dd>{{ \App\Support\TntAgencies::name((int) $sale->tnt_destination_agency_id) ?? '—' }}</dd>
                        @endif
                    </dl>
                    <dl class="summary mb-4">
                        <div><dt>Cobrado al cliente</dt><dd>{{ money($sale->shipping_amount) }}</dd></div>
                        @if ($canSeeCosts)
                            <div><dt>Costo envío (empresa)</dt><dd>{{ money($sale->carrier_shipping_cost) }}</dd></div>
                            <div><dt>Comisión COD</dt><dd>{{ money($sale->carrier_commission_amount) }}</dd></div>
                            <div><dt>Costo total empresa</dt><dd>{{ money($sale->carrierCostTotal()) }}</dd></div>
                            <div class="summary-total"><dt title="Envío cobrado al cliente − costo de envío de la empresa (sin comisión COD)">Dif. envío (cliente − empresa)</dt><dd><x-money :value="$sale->shippingSpread()" /></dd></div>
                        @endif
                    </dl>
                @endif

                @if ($canEdit)
                    <form method="POST" action="{{ route('sales.sales.shipping.update', $sale) }}" data-sale-edit>
                        @csrf
                        @method('PATCH')
                        <x-field label="Envío cobrado al cliente" for="shipping_amount" :hint="$sale->has_shipping ? 'Si hay producto con envío gratis, queda en $0 al recalcular.' : 'Esta venta está marcada sin envío.'">
                            <input
                                id="shipping_amount"
                                type="number"
                                min="0"
                                step="0.01"
                                name="shipping_amount"
                                value="{{ old('shipping_amount', number_format((float) $sale->shipping_amount, 2, '.', '')) }}"
                                @disabled(! $sale->has_shipping)
                            >
                        </x-field>
                        @php
                            $selectedType = old('tnt_delivery_type', $sale->tntDeliveryType());
                        @endphp
                        <x-field label="Tipo de envío T&T" for="tnt_delivery_type">
                            <select id="tnt_delivery_type" name="tnt_delivery_type" data-tnt-delivery-type data-no-search @disabled(! $sale->has_shipping)>
                                @foreach ($tntDeliveryTypes ?? [] as $type => $label)
                                    <option value="{{ $type }}" @selected($selectedType === $type)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <div class="field" data-tnt-agency-fields style="{{ $selectedType === \App\Support\TntAgencies::TYPE_AGENCY ? '' : 'display:none' }}">
                            <label for="tnt_destination_agency_id">Agencia de destino</label>
                            <input type="hidden" name="tnt_origin_agency_id" value="{{ old('tnt_origin_agency_id', $sale->tnt_origin_agency_id ?: ($tntDefaultOriginAgencyId ?? 606)) }}">
                            <select id="tnt_destination_agency_id" name="tnt_destination_agency_id">
                                <option value="">— Selecciona agencia —</option>
                                @foreach ($tntAgencies ?? [] as $agency)
                                    <option value="{{ $agency['id'] }}" @selected((string) old('tnt_destination_agency_id', $sale->tnt_destination_agency_id) === (string) $agency['id'])>
                                        {{ $agency['name'] }} ({{ $agency['municipality'] }})
                                    </option>
                                @endforeach
                            </select>
                            <span class="field-hint">Origen por defecto: Hub Ilopango. T&amp;T no deja cambiar puerta a puerta en una guía ya creada; hay que reenviar.</span>
                        </div>
                        <x-field label="Notas" for="sale_notes">
                            <textarea id="sale_notes" name="notes" rows="3">{{ old('notes', $sale->notes) }}</textarea>
                        </x-field>
                        <div class="form-actions">
                            <button class="btn" type="submit">Guardar envío / notas</button>
                        </div>
                    </form>
                @elseif ($sale->notes)
                    <p class="m-0"><strong>Notas:</strong> {{ $sale->notes }}</p>
                @endif
            </section>
        @elseif ($sale->notes)
            <section class="card"><strong>Notas:</strong> {{ $sale->notes }}</section>
        @endif

        <section class="card" aria-labelledby="sale-seller-title">
            <div class="card-header">
                <div>
                    <h2 id="sale-seller-title">Vendedor</h2>
                    <span class="muted">Puedes reasignar el vendedor. El número de venta ({{ $sale->number }}) no cambia.</span>
                </div>
            </div>

            @if (! $sale->isVoided() && ($sellers ?? collect())->isNotEmpty())
                <form method="POST" action="{{ route('sales.sales.seller.update', $sale) }}">
                    @csrf
                    @method('PATCH')
                    <x-field label="Vendedor" for="seller_id" required>
                        <select id="seller_id" name="seller_id" required data-placeholder="Buscar vendedor…">
                            @foreach ($sellers as $seller)
                                <option value="{{ $seller->id }}" @selected((int) old('seller_id', $sale->seller_id) === (int) $seller->id)>
                                    {{ $seller->sale_prefix ?: 'V-' }} {{ $seller->code }} — {{ $seller->name }}
                                </option>
                            @endforeach
                        </select>
                    </x-field>
                    <button class="btn btn-secondary w-full" type="submit">Actualizar vendedor</button>
                </form>
            @else
                <p class="m-0"><strong>{{ $sale->seller?->name ?? '—' }}</strong>
                    @if ($sale->seller)
                        <span class="muted">· {{ $sale->seller->code }}</span>
                    @endif
                </p>
            @endif
        </section>
    </aside>
</div>

@if ($canEdit)
    @include('partials.sv-geo-script')
    <script>
    (() => {
        const productSelect = document.querySelector('[data-add-product]');
        const priceInput = document.querySelector('[data-add-price]');
        const syncPrice = () => {
            if (!productSelect || !priceInput) return;
            const opt = productSelect.selectedOptions?.[0];
            if (!opt?.value) return;
            if (priceInput.dataset.manual === '1') return;
            priceInput.value = opt.dataset.price || '';
        };
        productSelect?.addEventListener('change', () => {
            if (priceInput) priceInput.dataset.manual = '';
            syncPrice();
        });
        priceInput?.addEventListener('input', () => {
            priceInput.dataset.manual = '1';
        });
        const bindTom = () => {
            const ts = productSelect?.tomselect;
            if (ts && !ts._roloPriceBound) {
                ts.on('change', () => {
                    if (priceInput) priceInput.dataset.manual = '';
                    syncPrice();
                });
                ts._roloPriceBound = true;
            }
        };
        bindTom();
        setTimeout(bindTom, 0);
        syncPrice();
    })();
    </script>
@endif

@if ($canPrintCourierLabel)
@php
    $labelSize = request()->cookie('sistrack_label_size', \App\Services\SistrackClient::LABEL_DEFAULT_SIZE);
    $labelHints = [
        'EES4X4' => 'Etiqueta cuadrada para impresora térmica.',
        'EESSLOGOOBNEW' => 'Tamaño estándar de guía en impresora térmica.',
        'EES3X4' => 'Etiqueta pequeña para impresora térmica.',
        'EESL' => 'Hoja carta normal, dos etiquetas por página.',
    ];
@endphp
<div id="label-modal" class="modal" hidden aria-hidden="true">
    <div class="modal-backdrop" data-label-modal-close></div>
    <form class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="label-modal-title"
          method="GET" action="{{ route('sales.sales.courier-label.one', $sale) }}" target="_blank" id="label-modal-form">
        <h2 id="label-modal-title">Imprimir etiqueta T&amp;T</h2>
        <p class="muted">{{ $sale->number }} · {{ $customer?->name }}</p>
        <fieldset class="stack-sm">
            <legend>Tamaño de la etiqueta</legend>
            @foreach (\App\Services\SistrackClient::LABEL_SIZES as $value => $label)
                <label class="check">
                    <input type="radio" name="size" value="{{ $value }}" @checked($labelSize === $value)>
                    <span>
                        <strong>{{ $label }}</strong>
                        <span class="cell-sub">{{ $labelHints[$value] ?? '' }}</span>
                    </span>
                </label>
            @endforeach
        </fieldset>
        <div class="form-actions">
            <button type="button" class="btn btn-secondary" data-label-modal-close>Cancelar</button>
            <button type="submit" class="btn">Imprimir</button>
        </div>
    </form>
</div>
<script>
(() => {
    const modal = document.getElementById('label-modal');
    const form = document.getElementById('label-modal-form');
    if (!modal || !form) return;
    const open = () => {
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        (form.querySelector('input[name="size"]:checked') || form.querySelector('input[name="size"]'))?.focus();
    };
    const close = () => {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
    };
    document.querySelectorAll('[data-label-modal-open]').forEach((el) => el.addEventListener('click', open));
    modal.querySelectorAll('[data-label-modal-close]').forEach((el) => el.addEventListener('click', close));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.hidden) close(); });
    form.addEventListener('submit', () => setTimeout(close, 50));
})();
</script>
@endif

@if ($sale->canSendToSistrack() || $sale->canResendToSistrack())
<div id="sistrack-modal" class="modal" hidden aria-hidden="true">
    <div class="modal-backdrop"></div>
    <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="sistrack-modal-title">
        <h2 id="sistrack-modal-title">{{ $sale->canResendToSistrack() ? 'Reenviando a '.$courierName : 'Enviando a '.$courierName }}</h2>
        <p class="muted" id="sistrack-modal-current">Preparando…</p>
        <div class="bar bar-accent"><span id="sistrack-modal-bar" style="width:0%"></span></div>
        <p class="strong mt-3" id="sistrack-modal-count">0 / 1 ventas</p>
        <div class="form-actions">
            <button type="button" class="btn btn-secondary" id="sistrack-modal-close" hidden>Cerrar</button>
        </div>
    </div>
</div>
<script>
(() => {
    const form = document.getElementById('sistrack-one-form');
    const btn = document.getElementById('sistrack-one-btn');
    const modal = document.getElementById('sistrack-modal');
    const modalCurrent = document.getElementById('sistrack-modal-current');
    const modalCount = document.getElementById('sistrack-modal-count');
    const modalBar = document.getElementById('sistrack-modal-bar');
    const modalClose = document.getElementById('sistrack-modal-close');
    const number = @json($sale->number);
    const isResend = @json($sale->canResendToSistrack());
    const courier = @json($courierName);
    const csrf = form?.querySelector('input[name="_token"]')?.value || '';

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const ok = isResend
            ? confirm(`¿Reenviar a ${courier}?\n\nSe crea una guía nueva. Úsalo si borraste la anterior o si se envió al Sistrack viejo.`)
            : confirm(`¿Enviar esta venta a ${courier} / Express El Salvador?`);
        if (!ok) return;
        if (btn) btn.disabled = true;
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        if (modalCurrent) modalCurrent.textContent = isResend ? `Reenviando venta ${number}` : `Enviando venta ${number}`;
        if (modalCount) modalCount.textContent = '1 / 1 ventas';
        if (modalBar) modalBar.style.width = '50%';
        if (modalClose) modalClose.hidden = true;

        try {
            const res = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({}),
            });
            const data = await res.json().catch(() => ({}));
            if (modalBar) modalBar.style.width = '100%';
            if (!res.ok || data.ok === false) {
                if (modalCurrent) modalCurrent.textContent = data.message || `Falló el envío a ${courier}.`;
            } else {
                if (modalCurrent) modalCurrent.textContent = data.message || `Venta ${number} enviada correctamente.`;
            }
        } catch (err) {
            if (modalCurrent) modalCurrent.textContent = err.message || 'Error de red.';
        } finally {
            if (modalClose) modalClose.hidden = false;
            if (btn) btn.disabled = false;
        }
    });

    modalClose?.addEventListener('click', () => window.location.reload());
})();
</script>
@endif
<script>
(() => {
    const type = document.querySelector('[data-tnt-delivery-type]');
    const fields = document.querySelector('[data-tnt-agency-fields]');
    if (!type || !fields) return;
    const sync = () => { fields.style.display = type.value === 'AGENCY_TO_AGENCY' ? '' : 'none'; };
    type.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
