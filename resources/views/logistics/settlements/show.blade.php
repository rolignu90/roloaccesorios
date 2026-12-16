@extends('layouts.app')

@section('title', $settlement->number)

@section('content')
@php
    $pageSubtitle = $settlement->client?->code.' — '.$settlement->client?->name
        .' · '.$settlement->periodLabel()
        .' · '.$settlement->period_from->format('d/m/Y').' – '.$settlement->period_to->format('d/m/Y');
    $amountDue = (float) $settlement->amount_due;
@endphp

<x-page-header :title="$settlement->number" :subtitle="$pageSubtitle" :back="route('logistics.settlements.index')" back-label="Historial">
    @if ($settlement->createdBy || $settlement->voidedBy)
        <p class="page-header-sub">
            @if ($settlement->createdBy)Registrada por {{ $settlement->createdBy->name }}@endif
            @if ($settlement->createdBy && $settlement->voidedBy) · @endif
            @if ($settlement->voidedBy)Anulada por {{ $settlement->voidedBy->name }}@endif
        </p>
    @endif
    <x-slot:actions>
        @if (! $settlement->isVoided())
            <form method="POST" action="{{ route('logistics.settlements.void', $settlement) }}" onsubmit="return confirm('¿Anular liquidación? Los envíos podrán liquidarse de nuevo.')">
                @csrf
                <button class="btn btn-danger-outline" type="submit">Anular</button>
            </form>
        @endif
    </x-slot:actions>
</x-page-header>

<div class="kpis">
    <x-kpi label="Entregados" :value="$settlement->shipments_count" />
    <x-kpi label="Devoluciones" :value="$settlement->returns_count" />
    <x-kpi label="COD entregados" :value="money($settlement->collect_total)" />
    <x-kpi :label="'Comisión '.courier_name()" :value="money($settlement->carrier_commission_total)" />
    <x-kpi label="Flete" :value="money($settlement->carrier_shipping_total)" hint="Entregas y devoluciones" />
    <x-kpi label="Tu comisión" :value="money($settlement->service_commission_total)" />
    @if ($amountDue < 0)
        <x-kpi label="La empresa te debe" :value="money(abs($amountDue))" tone="danger" />
    @else
        <x-kpi label="Pagado a empresa" :value="money($settlement->amount_due)" accent />
    @endif
</div>

<section class="card mb-4" aria-label="Pago">
    <dl class="dl-stack">
        <div>
            <dt>Estado</dt>
            <dd><x-badge :tone="$settlement->isVoided() ? 'neutral' : 'ok'">{{ $settlement->isVoided() ? 'Anulada' : 'Pagada' }}</x-badge></dd>
        </div>
        @if ($settlement->paid_at)
            <div>
                <dt>Fecha de pago</dt>
                <dd class="tabular">{{ $settlement->paid_at->format('d/m/Y H:i') }}</dd>
            </div>
        @endif
        @if ($settlement->payment_method)
            <div>
                <dt>Método de pago</dt>
                <dd>{{ $settlement->payment_method }}</dd>
            </div>
        @endif
        @if ($settlement->notes)
            <div class="span-all">
                <dt>Notas</dt>
                <dd class="muted">{{ $settlement->notes }}</dd>
            </div>
        @endif
    </dl>
</section>

<div class="card card-flush">
    <div class="card-header"><h2>Envíos liquidados</h2></div>
    <x-table>
        <thead>
            <tr>
                <th>Tipo</th>
                <th>Envío</th>
                <th>Destinatario</th>
                <th class="num" title="Monto contra entrega del envío (en devoluciones no se paga)">COD</th>
                <th class="num">Comisión {{ courier_name() }}</th>
                <th class="num">Flete</th>
                <th class="num">Tu comisión</th>
                <th class="num" title="COD − comisión − flete − tu comisión; en devoluciones se descuenta el flete">A pagar a la empresa</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($settlement->items as $item)
                <tr>
                    <td>
                        @if ($item->item_type === 'return')
                            <x-badge tone="danger">Devolución</x-badge>
                        @else
                            <x-badge tone="ok">Entrega</x-badge>
                        @endif
                    </td>
                    <td>
                        <a class="strong nowrap" href="{{ route('logistics.shipments.show', $item->shipment) }}">
                            {{ $item->shipment?->number }}
                        </a>
                    </td>
                    <td>{{ $item->shipment?->recipient_name }}</td>
                    <td class="num"><x-money :value="$item->collect_amount" :muted="$item->item_type === 'return'" /></td>
                    <td class="num"><x-money :value="$item->carrier_commission_amount" /></td>
                    <td class="num"><x-money :value="$item->carrier_shipping_cost" /></td>
                    <td class="num"><x-money :value="$item->service_commission" /></td>
                    <td class="num strong"><x-money :value="$item->payable_to_client" /></td>
                </tr>
            @endforeach
        </tbody>
        @if ($settlement->items->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="7">{{ $amountDue < 0 ? 'La empresa te debe' : 'Total pagado a la empresa' }}</td>
                    <td class="num">
                        @if ($amountDue < 0)
                            <span class="text-danger">{{ money(abs($amountDue)) }}</span>
                        @else
                            <x-money :value="$settlement->amount_due" />
                        @endif
                    </td>
                </tr>
            </tfoot>
        @endif
    </x-table>
</div>
@endsection
