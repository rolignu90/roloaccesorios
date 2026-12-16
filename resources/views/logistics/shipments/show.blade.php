@extends('layouts.app')

@section('title', $shipment->number)

@section('content')
@php
    $user = auth()->user();
    $canCreate = $user->can('logistics.create');
    $canVoidPerm = $user->can('logistics.void');
    $sistrackActions = $canCreate && ($shipment->canResendToSistrack() || $shipment->canSyncSistrackStatus());
    $statusActions = ($canCreate && $shipment->canMarkDelivered()) || ($canVoidPerm && $shipment->canMarkReturned());
    $voidAction = $canVoidPerm && $shipment->canVoid();
    $courier = $shipment->isSistrackSent() ? $shipment->sentCourierName() : courier_name($shipment->shippingCarrier);
    $sistrackStatusLabels = [
        \App\Models\LogisticsShipment::SISTRACK_PENDING => 'Pendiente de envío',
        \App\Models\LogisticsShipment::SISTRACK_SENT => 'Enviado',
        \App\Models\LogisticsShipment::SISTRACK_FAILED => 'Falló',
    ];
    $sistrackStatusTone = match ($shipment->sistrack_status) {
        \App\Models\LogisticsShipment::SISTRACK_SENT => 'ok',
        \App\Models\LogisticsShipment::SISTRACK_FAILED => 'danger',
        default => 'info',
    };
@endphp

<x-page-header :title="$shipment->number" :subtitle="$shipment->client?->code.' — '.$shipment->client?->name" :back="route('logistics.shipments.index')" back-label="Envíos">
    <div class="mt-2"><span class="badge {{ $shipment->statusBadgeClass() }}">{{ $shipment->statusLabel() }}</span></div>
    <x-slot:actions>
        @if ($shipment->hasCourierLabel())
            @php $labelSize = request()->cookie('sistrack_label_size', \App\Services\SistrackClient::LABEL_DEFAULT_SIZE); @endphp
            <form class="cluster" method="GET" action="{{ route('logistics.shipments.sistrack-label', $shipment) }}" target="_blank">
                <select class="w-auto" name="size" data-no-search aria-label="Tamaño de etiqueta">
                    @foreach (\App\Services\SistrackClient::LABEL_SIZES as $value => $label)
                        <option value="{{ $value }}" @selected($labelSize === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn" type="submit">Etiqueta {{ $courier }}</button>
            </form>
        @endif
        @if ($canCreate && $shipment->canSendToSistrack())
            <form method="POST" action="{{ route('logistics.shipments.send-sistrack.one', $shipment) }}">
                @csrf
                <button class="btn" type="submit">Enviar a {{ $courier }}</button>
            </form>
        @endif
        @if ($canCreate)
            <a class="btn btn-secondary" href="{{ route('logistics.shipments.duplicate', $shipment) }}">Duplicar</a>
        @endif
        @if ($canCreate && $shipment->canEdit())
            <a class="btn btn-secondary" href="{{ route('logistics.shipments.edit', $shipment) }}">Editar</a>
        @endif

        @if ($sistrackActions || $statusActions || $voidAction)
            <details class="action-menu">
                <summary class="btn btn-secondary">Más acciones ▾</summary>
                <div class="action-menu-panel">
                    @if ($sistrackActions)
                        <div class="action-menu-label">{{ $courier }}</div>
                        @if ($shipment->canSyncSistrackStatus())
                            <form method="POST" action="{{ route('logistics.shipments.sync-sistrack-status.one', $shipment) }}">
                                @csrf
                                <button type="submit">Sincronizar estado</button>
                            </form>
                        @endif
                        @if ($shipment->canResendToSistrack())
                            <form method="POST" action="{{ route('logistics.shipments.resend-sistrack.one', $shipment) }}" onsubmit="return confirm(@js('¿Reenviar a '.courier_name($shipment->shippingCarrier).'?'."\n\n".'Se crea una orden NUEVA en '.courier_name($shipment->shippingCarrier).' (guía nueva).'))">
                                @csrf
                                <button type="submit">Reenviar (guía nueva)</button>
                            </form>
                        @endif
                    @endif

                    @if ($statusActions)
                        @if ($sistrackActions)<div class="action-menu-sep"></div>@endif
                        <div class="action-menu-label">Estado</div>
                        @if ($canCreate && $shipment->canMarkDelivered())
                            <form method="POST" action="{{ route('logistics.shipments.mark-delivered.one', $shipment) }}">
                                @csrf
                                <button type="submit">Marcar entregado</button>
                            </form>
                        @endif
                        @if ($canVoidPerm && $shipment->canMarkReturned())
                            <form method="POST" action="{{ route('logistics.shipments.mark-returned.one', $shipment) }}" onsubmit="return confirm('¿Marcar devolución?\n\nDevolución = el paquete salió y regresó sin entregarse: no se devuelve COD y el flete de retorno se cobra a la empresa en la liquidación.\n\nSi solo quieres cancelar el pedido, usa «Cancelar envío».')">
                                @csrf
                                <button type="submit" title="El paquete salió y regresó sin entregarse">Marcar devolución</button>
                            </form>
                        @endif
                    @endif

                    @if ($voidAction)
                        @php
                            $voidMsg = '¿Cancelar este envío?\n\nQueda anulado: no cuenta en liquidaciones ni se cobra flete.';
                            if ($shipment->hasSistrackLabel()) {
                                $voidMsg .= '\n\nOJO: ya está en '.$courier.'. Esto no cancela la guía allá; cancélala también en '.$courier.'.';
                            }
                        @endphp
                        @if ($sistrackActions || $statusActions)<div class="action-menu-sep"></div>@endif
                        <form method="POST" action="{{ route('logistics.shipments.void', $shipment) }}" onsubmit="return confirm('{{ $voidMsg }}')">
                            @csrf
                            <button class="danger" type="submit" title="El pedido no se envía (error o cancelado por la empresa)">Cancelar envío</button>
                        </form>
                    @endif
                </div>
            </details>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="kpis">
    <x-kpi label="COD a cobrar" :value="money($shipment->collect_amount)" hint="Lo cobra el courier al destinatario" />
    <x-kpi :label="'Comisión '.courier_name($shipment->shippingCarrier)" :value="money($shipment->carrier_commission_amount)" />
    <x-kpi label="Flete" :value="money($shipment->carrier_shipping_cost)" />
    <x-kpi label="Tu comisión" :value="money($shipment->service_commission)" />
    <x-kpi label="A devolver a la empresa" :value="money($shipment->payable_to_client)" hint="COD − comisión − flete − tu comisión" accent />
</div>

<div class="grid-2 mb-4">
    <section class="card" aria-labelledby="recipient-heading">
        <div class="card-header"><h2 id="recipient-heading">Destinatario</h2></div>
        <dl class="dl">
            <dt>Nombre</dt>
            <dd class="strong">{{ $shipment->recipient_name }}</dd>
            <dt>Teléfono</dt>
            <dd class="tabular">{{ $shipment->recipient_phone ?: '—' }}</dd>
            <dt>Dirección</dt>
            <dd>{{ $shipment->recipient_address }}</dd>
            <dt>Ubicación</dt>
            <dd>{{ $shipment->municipality }}, {{ $shipment->department }}</dd>
            <dt>Producto</dt>
            <dd>{{ $shipment->description }}</dd>
            @if ($shipment->notes)
                <dt>Notas</dt>
                <dd class="muted">{{ $shipment->notes }}</dd>
            @endif
        </dl>
    </section>

    <section class="card" aria-labelledby="courier-heading">
        <div class="card-header"><h2 id="courier-heading">{{ $courier }} / courier</h2></div>
        <dl class="dl">
            <dt>Courier</dt>
            <dd class="strong">{{ $shipment->shippingCarrier?->name }}</dd>
            <dt>Estado {{ $courier }}</dt>
            <dd>
                @if ($shipment->sistrack_status)
                    <x-badge :tone="$sistrackStatusTone" title="{{ $shipment->sistrack_status }}">{{ $sistrackStatusLabels[$shipment->sistrack_status] ?? $shipment->sistrack_status }}</x-badge>
                @else
                    <span class="muted">—</span>
                @endif
            </dd>
            <dt>Estado de entrega</dt>
            <dd>
                @if ($shipment->sistrack_shipping_status)
                    <span class="cell-sub mono" title="Estado reportado por el courier">{{ $shipment->sistrack_shipping_status }}</span>
                @else
                    <span class="muted">—</span>
                @endif
            </dd>
            <dt>Fecha</dt>
            <dd class="tabular">{{ optional($shipment->shipped_at)->format('d/m/Y H:i') ?: '—' }}</dd>
            @if ($shipment->status_changed_at)
                <dt>Estado desde</dt>
                <dd class="tabular">{{ $shipment->status_changed_at->format('d/m/Y H:i') }}</dd>
            @endif
            @if ($shipment->createdBy)
                <dt>Creado por</dt>
                <dd>{{ $shipment->createdBy->name }}</dd>
            @endif
            @if ($shipment->voidedBy)
                <dt>Anulado por</dt>
                <dd>{{ $shipment->voidedBy->name }}</dd>
            @endif
        </dl>
        <div class="mt-4">
            @include('partials.courier-tracking', [
                'code' => $shipment->customerTrackingCode(),
                'url' => $shipment->courier_provider === 'tnt' ? $shipment->courier_tracking_url : null,
                'courier' => $shipment->sentCourierName(),
            ])
        </div>
        @if ($shipment->courier_provider === 'tnt' && $shipment->sistrack_external_id)
            <p class="muted text-xs mt-2 mb-0">ID interno T&amp;T: <span class="mono">{{ $shipment->sistrack_external_id }}</span></p>
        @endif
        @if ($shipment->sistrack_last_error)
            <x-alert tone="danger" class="mt-3 mb-0">{{ $shipment->sistrack_last_error }}</x-alert>
        @endif
    </section>
</div>

@if ($shipment->settlementItems->isNotEmpty())
    <div class="card card-flush">
        <div class="card-header"><h2>Liquidaciones</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Liquidación</th>
                    <th>Tipo</th>
                    <th class="num" title="Lo que se pagó a la empresa por este envío; en devoluciones es el flete descontado">A pagar a la empresa</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($shipment->settlementItems as $item)
                    <tr>
                        <td>
                            @can('logistics.settlements')
                                <a class="strong" href="{{ route('logistics.settlements.show', $item->settlement) }}">{{ $item->settlement?->number }}</a>
                            @else
                                {{ $item->settlement?->number }}
                            @endcan
                        </td>
                        <td>
                            @if ($item->item_type === \App\Models\LogisticsSettlementItem::TYPE_RETURN)
                                <x-badge tone="danger">Devolución</x-badge>
                            @elseif ($item->item_type === \App\Models\LogisticsSettlementItem::TYPE_SHIPMENT)
                                <x-badge tone="ok">Entrega</x-badge>
                            @else
                                <span class="cell-sub">{{ $item->item_type }}</span>
                            @endif
                        </td>
                        <td class="num"><x-money :value="$item->payable_to_client" /></td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </div>
@endif
@endsection
