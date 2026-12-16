@extends('layouts.app')

@section('title', $settlement->number)

@section('content')
@php
    $paymentMethodLabel = $settlement->payment_method
        ? (config('sales.payment_methods', [])[$settlement->payment_method] ?? $settlement->payment_method)
        : null;
@endphp

<x-page-header
    :title="$settlement->number"
    :subtitle="($settlement->seller?->code).' — '.($settlement->seller?->name).' · '.$settlement->sellerTypeLabel().' · '.$settlement->periodLabel().' ('.$settlement->period_from->format('d/m/Y').' – '.$settlement->period_to->format('d/m/Y').')'"
    :back="route('sales.seller-settlements.index')"
    backLabel="Historial"
>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.seller-settlements.create', ['seller_id' => $settlement->seller_id]) }}">Nueva</a>
        @unless ($settlement->isVoided())
            <form method="POST" action="{{ route('sales.seller-settlements.void', $settlement) }}" onsubmit="return confirm('¿Anular esta liquidación? Las ventas volverán a estar disponibles.')">
                @csrf
                <button class="btn btn-danger" type="submit">Anular</button>
            </form>
        @endunless
    </x-slot:actions>
</x-page-header>

@if (session('success'))
    <x-alert tone="ok">{{ session('success') }}</x-alert>
@endif
@if ($errors->any())
    <x-alert tone="danger">{{ $errors->first() }}</x-alert>
@endif

<div class="kpis">
    <x-kpi label="Estado">
        <x-badge :tone="$settlement->isVoided() ? 'neutral' : 'ok'">{{ $settlement->isVoided() ? 'Anulada' : 'Pagada' }}</x-badge>
    </x-kpi>
    <x-kpi label="A pagar" :value="money($settlement->amount_due)" accent />
    <x-kpi label="A consignación" :value="money($settlement->applied_to_consignments)" hint="Aplicado a la deuda del cliente vinculado" />
    <x-kpi label="Efectivo" :value="money($settlement->cash_paid)" :hint="$paymentMethodLabel" />
    <x-kpi label="Pagado" :value="optional($settlement->paid_at)->format('d/m/Y H:i') ?: '—'" />
</div>

<section class="card mb-4" aria-labelledby="settlement-summary-title">
    <div class="card-header"><h2 id="settlement-summary-title">Resumen</h2></div>
    <div class="grid-2">
        <dl class="summary">
            <div><dt>Ventas entregadas</dt><dd>{{ $settlement->sales_count }}</dd></div>
            <div><dt title="Productos con IVA + envío cobrado">Total cobrado de ventas</dt><dd><x-money :value="$settlement->sales_total" /></dd></div>
            <div><dt title="Costo de los productos vendidos">COGS ventas</dt><dd><x-money :value="$settlement->sales_cogs" /></dd></div>
            <div><dt title="Total cobrado − COGS − costo del courier">Margen real c/IVA</dt><dd><x-money :value="$settlement->sales_real_margin_with_vat" /></dd></div>
            <div>
                <dt>Cliente vinculado</dt>
                <dd>
                    @if ($settlement->linkedCustomer)
                        {{ $settlement->linkedCustomer->code }} — {{ $settlement->linkedCustomer->name }}
                    @else
                        —
                    @endif
                </dd>
            </div>
        </dl>
        <dl class="summary">
            <div><dt>Devoluciones</dt><dd>{{ $settlement->returns_count }}</dd></div>
            <div><dt>Costo devoluciones</dt><dd><x-money :value="$settlement->returns_cost_total" /></dd></div>
            @if ($settlement->seller_type === 'internal')
                <div><dt>Salario</dt><dd><x-money :value="$settlement->salary_amount" /></dd></div>
            @endif
            @if ($settlement->hasCommission())
                <div><dt>Comisión ({{ $settlement->commissionLabel() }})</dt><dd class="strong"><x-money :value="$settlement->commission_amount" /></dd></div>
                @if ($settlement->expense)
                    <div><dt class="small">Registrada como gasto</dt><dd class="small muted">{{ $settlement->expense->reference }} · {{ $settlement->expense->expense_date?->format('d/m/Y') }}</dd></div>
                @endif
            @endif
            <div><dt>Método efectivo</dt><dd>{{ $paymentMethodLabel ?: '—' }}</dd></div>
        </dl>
    </div>
    @if ($settlement->notes)
        <p class="mt-4 mb-0"><strong>Notas:</strong> {{ $settlement->notes }}</p>
    @endif
</section>

@if ($settlement->consignmentPayments->isNotEmpty())
    <section class="card card-flush mb-4" aria-labelledby="settlement-consignments-title">
        <div class="card-header"><h2 id="settlement-consignments-title">Pagos aplicados a consignación</h2></div>
        <x-table>
            <thead>
                <tr>
                    <th>Consignación</th>
                    <th class="num">Monto</th>
                    <th>Fecha</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($settlement->consignmentPayments as $payment)
                    <tr>
                        <td>
                            @if ($payment->consignment)
                                <a class="strong" href="{{ route('consignments.show', $payment->consignment) }}">{{ $payment->consignment->number }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="num"><x-money :value="$payment->amount" /></td>
                        <td>
                            {{ optional($payment->paid_at)->format('d/m/Y') }}
                            <span class="cell-sub">{{ optional($payment->paid_at)->format('H:i') }}</span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </section>
@endif

<section class="card card-flush" aria-labelledby="settlement-items-title">
    <div class="card-header"><h2 id="settlement-items-title">Detalle</h2></div>
    <x-table>
        <thead>
            <tr>
                <th>Tipo</th>
                <th>Venta</th>
                <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                <th class="num" title="Costo de los productos">COGS</th>
                <th class="num" title="Venta: margen real c/IVA. Devolución: costo del courier.">Margen real / courier</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($settlement->items as $item)
                <tr>
                    <td>
                        @if ($item->item_type === 'return')
                            <x-badge tone="danger">Devolución</x-badge>
                        @else
                            <x-badge tone="ok">Venta</x-badge>
                        @endif
                    </td>
                    <td>
                        <a class="cell-title" href="{{ route('sales.sales.show', $item->sale) }}">{{ $item->sale?->number }}</a>
                        <span class="cell-sub">{{ $item->sale?->customer?->name }}</span>
                    </td>
                    <td class="num"><x-money :value="$item->sale_total" /></td>
                    <td class="num"><x-money :value="$item->cogs_total" /></td>
                    <td class="num">
                        @if ($item->item_type === 'return')
                            <span class="muted small">Courier</span> <x-money :value="$item->carrier_cost_total" />
                        @else
                            <x-money :value="$item->real_margin_with_vat" />
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty :colspan="5" title="Sin ventas ni devoluciones en esta liquidación." />
            @endforelse
        </tbody>
    </x-table>
</section>
@endsection
