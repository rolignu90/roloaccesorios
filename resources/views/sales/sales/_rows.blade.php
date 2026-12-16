@php
    $canSeeProfit = auth()->user()->can('inventory.costs');
    $tableColumns = $canSeeProfit ? 10 : 9;
@endphp
@forelse ($sales as $sale)
    @php
        $sistrackExportable = $sale->canSendToSistrack();
        $tntExported = $sale->isTntExported();
        $sistrackBadge = match (true) {
            $sale->sistrack_status === 'sent', $tntExported => 'badge-ok',
            $sale->sistrack_status === 'failed' => 'badge-off',
            default => $sale->shippingCarrier?->sistrack_enabled ? 'badge-warn' : 'badge-off',
        };
        $sentToTnt = $sale->isSistrackSent() && $sale->courier_provider === 'tnt';
        $disabledReason = $sale->isSistrackSent()
            ? 'Ya enviada a '.($sentToTnt ? 'T&T' : 'Sistrack')
            : (! $sale->has_shipping
                ? 'Solo confirmadas con envío'
                : (! $sale->shippingCarrier?->sistrack_enabled
                    ? 'Sin Sistrack (empresa de envío sin integración)'
                    : 'No disponible para Sistrack'));
        $tntLabel = $sale->hasSistrackLabel() && $sentToTnt;
        // Solo seleccionables: pendientes de envío, o atascadas en la vista de atascadas (acciones masivas).
        $stuckSelectable = $sale->isStuckInTransit() && request()->boolean('stuck_in_transit');
        $selectable = $sistrackExportable || $stuckSelectable || ($sale->isStuckInTransit() && ! $sentToTnt);
        $items = $sale->items ?? collect();
        $itemCount = $items->count();
        $qtyTotal = (int) $items->sum('quantity');
        $accordionId = 'sale-items-'.$sale->id;
    @endphp
    <tr data-sale-row="{{ $sale->id }}">
        <td>
            @if ($selectable)
                <input
                    type="checkbox"
                    name="sale_ids[]"
                    value="{{ $sale->id }}"
                    @if ($sistrackExportable) data-export-sale data-sistrack-sale @endif
                    @if ($tntExported) data-tnt-exported title="Exportada a T&T ({{ $sale->tnt_export_batch }})" @endif
                    @if ($sale->isStuckInTransit()) data-stuck-sale @endif
                    data-sale-number="{{ $sale->number }}"
                    @if ($sistrackExportable) data-send-url="{{ route('sales.sales.send-sistrack.one', $sale) }}" @endif
                >
            @elseif ($sentToTnt)
                <input type="checkbox" disabled title="{{ $disabledReason }}" aria-label="{{ $disabledReason }}">
            @else
                <span class="muted" title="{{ $disabledReason }}">—</span>
            @endif
        </td>
        <td>
            <div class="cluster">
                <a class="strong nowrap" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a>
                @if ($sale->channel && $sale->channel !== \App\Models\Sale::CHANNEL_CRM)
                    <span class="badge badge-plain {{ $sale->isStoreSale() ? 'badge-dark' : 'badge-accent' }}">{{ $sale->channelLabel() }}</span>
                @endif
                @if ($itemCount > 0)
                    <button
                        type="button"
                        class="toggle-chip"
                        data-sale-items-toggle
                        data-target="{{ $accordionId }}"
                        aria-expanded="false"
                        aria-controls="{{ $accordionId }}"
                        title="Ver productos"
                    >
                        <span data-toggle-label>▸</span>
                        {{ $itemCount }} ítem{{ $itemCount === 1 ? '' : 's' }}
                        @if ($qtyTotal !== $itemCount)
                            · {{ $qtyTotal }} u
                        @endif
                    </button>
                @endif
            </div>
            @if ($itemCount > 0)
                <div class="cell-sub truncate" style="max-width:16rem" title="{{ $items->map(fn ($i) => ($i->product?->code ?? '?').' ×'.$i->quantity)->implode(', ') }}">
                    {{ $items->take(2)->map(fn ($i) => ($i->product?->code ?? '—').'×'.$i->quantity)->implode(' · ') }}{{ $itemCount > 2 ? '…' : '' }}
                </div>
            @endif
        </td>
        <td class="nowrap">{{ $sale->sold_at->format('d/m/Y') }}<span class="cell-sub">{{ $sale->sold_at->format('H:i') }}</span></td>
        <td>
            <span class="cell-title">{{ $sale->customer?->name ?: '—' }}</span>
            @if ($sale->customer?->phone)
                <span class="cell-sub tabular">{{ $sale->customer->phone }}</span>
            @endif
        </td>
        <td>{{ $sale->seller?->name ?? '—' }}</td>
        <td>
            @if (! $sale->has_shipping)
                <span class="muted">Retiro</span>
            @else
                <span class="cell-title nowrap">{{ $sale->shippingCarrier?->name ?? 'Envío' }}</span>
                <span class="cell-sub">
                    @if ((float) $sale->shipping_amount > 0)
                        Cobrado <span class="tabular">{{ money($sale->shipping_amount) }}</span>
                    @else
                        Gratis (absorbido)
                    @endif
                    @if ($sale->tnt_delivery_type)
                        · {{ \App\Support\TntAgencies::TYPE_LABELS[$sale->tnt_delivery_type] ?? $sale->tnt_delivery_type }}
                    @endif
                </span>
            @endif
        </td>
        <td class="num strong"><x-money :value="$sale->total" /></td>
        @if ($canSeeProfit)
            <td class="num"><x-money :value="$sale->realMarginWithVat()" /></td>
        @endif
        <td data-status-cell>
            <span class="badge {{ $sale->statusBadgeClass() }}">
                {{ $sale->statusLabel() }}
            </span>
            @if ($sale->isStuckInTransit())
                <span class="cell-sub text-danger">Atascada ≥ 7 días</span>
            @endif
        </td>
        <td>
            @if ($sale->has_shipping)
                <span class="badge {{ $sistrackBadge }}" title="{{ $sale->sistrack_last_error }}">
                    {{ $sale->sistrackStatusLabel() }}
                </span>
                @if ($sale->courier_provider === 'tnt' && $sale->courier_tracking_code)
                    <span class="cell-sub strong tabular" title="Guía para el cliente">{{ $sale->courier_tracking_code }}</span>
                @endif
                @if ($tntLabel && auth()->user()->can('sales.export'))
                    <span class="cell-sub"><a href="{{ route('sales.sales.courier-label.one', $sale) }}" target="_blank" rel="noopener">Etiqueta</a></span>
                @endif
                @if ($sale->sistrack_shipping_status)
                    <span class="cell-sub">{{ $sale->sistrack_shipping_status }}</span>
                @endif
                @if ($sale->sistrack_status_synced_at)
                    <span class="cell-sub">Sync {{ $sale->sistrack_status_synced_at->format('d/m/Y H:i') }}</span>
                @elseif ($sale->sistrack_last_attempt_at)
                    <span class="cell-sub">Intento {{ $sale->sistrack_last_attempt_at->format('d/m/Y H:i') }}</span>
                @endif
            @else
                <span class="muted">—</span>
            @endif
        </td>
    </tr>
    @if ($itemCount > 0)
        <tr id="{{ $accordionId }}" class="row-detail" data-sale-items-panel="{{ $sale->id }}" hidden>
            <td colspan="{{ $tableColumns }}">
                <div class="detail-grid">
                    <div class="detail-box">
                        <span class="eyebrow">Entrega · datos actuales del cliente</span>
                        <div class="strong">{{ $sale->customer?->name ?: '—' }}</div>
                        <div class="muted mt-1 tabular">Tel. {{ $sale->customer?->phone ?: '—' }}</div>
                        <div class="mt-2">{{ $sale->customer?->address ?: '—' }}</div>
                        <div class="muted small mt-1">
                            {{ collect([$sale->customer?->municipality, $sale->customer?->department])->filter()->implode(' · ') ?: 'Sin municipio ni departamento' }}
                        </div>
                    </div>
                    <div class="detail-box p-0">
                        <table class="table-compact">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th>Combo</th>
                                    <th class="num">Cant.</th>
                                    <th class="num">P. unit. c/IVA</th>
                                    <th class="num">Total línea</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($items as $item)
                                    <tr>
                                        <td>
                                            <span class="cell-title">{{ $item->product?->code ?? '—' }}</span>
                                            <span class="cell-sub">{{ $item->product?->name ?? 'Producto eliminado' }}</span>
                                        </td>
                                        <td>
                                            @if ($item->combo)
                                                {{ $item->combo->code }} — {{ $item->combo->name }}
                                            @else
                                                <span class="muted">—</span>
                                            @endif
                                        </td>
                                        <td class="num">{{ (int) $item->quantity }}</td>
                                        <td class="num">{{ money(price_with_vat((float) $item->unit_price_without_vat)) }}</td>
                                        <td class="num strong">{{ money($item->line_total) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </td>
        </tr>
    @endif
@empty
    @unless ($omitEmpty ?? false)
        <tr data-empty-row><td colspan="{{ $tableColumns }}" class="empty"><strong>Sin ventas</strong>Prueba con otros filtros o crea una venta nueva.</td></tr>
    @endunless
@endforelse
