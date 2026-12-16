@extends('layouts.app')

@section('title', $consignment->number)

@section('content')
<x-page-header :title="$consignment->number"
               :subtitle="$consignment->delivered_at?->format('d/m/Y H:i').' · '.$consignment->partyLabel()"
               :back="route('consignments.index')" backLabel="Lista">
    <x-slot:actions>
        @if ($consignment->canVoid())
            <form method="POST" action="{{ route('consignments.void', $consignment) }}" onsubmit="return confirm('¿Anular consignación y restaurar stock pendiente?')">
                @csrf
                <button class="btn btn-danger-outline" type="submit">Anular</button>
            </form>
        @endif
    </x-slot:actions>
</x-page-header>

@if ($errors->has('consignment') || $errors->has('payment') || $errors->has('return'))
    <x-alert tone="danger">
        {{ $errors->first('consignment') ?: ($errors->first('payment') ?: $errors->first('return')) }}
    </x-alert>
@endif

<div class="kpis">
    <x-kpi label="Estado">@include('consignments._status')</x-kpi>
    <x-kpi label="Entregado c/IVA" :value="money($consignment->total_with_vat)" />
    <x-kpi label="Devuelto c/IVA" :value="money($consignment->returned_with_vat)" />
    <x-kpi label="Pagado c/IVA" :value="money($consignment->paid_with_vat)" tone="ok" />
    <x-kpi label="Saldo adeudado" :value="money($consignment->balance_with_vat)" tone="danger" hint="Entregado − devuelto − pagado" accent />
</div>

@if ($consignment->notes)
    <div class="card mb-4">
        <span class="eyebrow">Notas</span>
        {{ $consignment->notes }}
    </div>
@endif

<div class="card card-flush mb-4">
    <div class="card-header"><h2>Productos</h2></div>
    <x-table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="num">Entregado</th>
                <th class="num">Devuelto</th>
                <th class="num" title="Entregado − devuelto">Pendiente</th>
                <th class="num">Precio c/IVA</th>
                <th class="num" title="Cantidad entregada × precio, con IVA">Total línea c/IVA</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($consignment->items as $item)
                <tr>
                    <td>
                        <span class="cell-title">{{ $item->product?->name }}</span>
                        <span class="cell-sub">{{ $item->product?->code }}</span>
                    </td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">{{ $item->quantity_returned }}</td>
                    <td class="num strong">{{ $item->quantityOutstanding() }}</td>
                    <td class="num"><x-money :value="$item->unit_price_with_vat" /></td>
                    <td class="num"><x-money :value="$item->line_total_with_vat" /></td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
</div>

<div class="grid-2">
    <section class="card" aria-labelledby="payments-heading">
        <h2 id="payments-heading">Pagos</h2>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th class="num">Monto c/IVA</th>
                    <th>Método</th>
                    <th>Notas</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($consignment->payments as $payment)
                    <tr>
                        <td class="nowrap">
                            {{ $payment->paid_at?->format('d/m/Y') }}
                            <span class="cell-sub">{{ $payment->paid_at?->format('H:i') }}</span>
                        </td>
                        <td class="num"><x-money :value="$payment->amount" /></td>
                        <td>{{ $paymentMethods[$payment->method] ?? $payment->method }}</td>
                        <td>{{ $payment->notes ?: '—' }}</td>
                    </tr>
                @empty
                    <x-empty :colspan="4" title="Sin pagos" />
                @endforelse
            </tbody>
        </x-table>

        @if ($consignment->canReceivePayment())
            <hr class="divider">
            <form method="POST" action="{{ route('consignments.payments.store', $consignment) }}">
                @csrf
                <h3 class="form-section-title">Registrar pago</h3>
                <div class="grid-2">
                    <x-field label="Fecha" for="paid_at" required>
                        <input id="paid_at" type="datetime-local" name="paid_at" value="{{ old('paid_at', now()->format('Y-m-d\\TH:i')) }}" required>
                    </x-field>
                    <x-field label="Monto c/IVA" for="amount" required>
                        <input id="amount" type="number" min="0.01" step="0.01" name="amount" value="{{ old('amount', number_format($consignment->balance_with_vat, 2, '.', '')) }}" required>
                    </x-field>
                </div>
                <div class="grid-2">
                    <x-field label="Método" for="method" required>
                        <select id="method" name="method" required data-no-search>
                            @foreach ($paymentMethods as $key => $label)
                                <option value="{{ $key }}" @selected(old('method', 'cash') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Notas" for="payment_notes">
                        <input id="payment_notes" type="text" name="notes" value="{{ old('notes') }}">
                    </x-field>
                </div>
                <button class="btn" type="submit">Guardar pago</button>
            </form>
        @endif
    </section>

    <section class="card" aria-labelledby="returns-heading">
        <h2 id="returns-heading">Devoluciones</h2>
        @forelse ($consignment->returns as $return)
            <div class="detail-box mb-3">
                <div class="between">
                    <strong>{{ $return->returned_at?->format('d/m/Y H:i') }}</strong>
                    <x-money :value="$return->total_with_vat" class="strong" />
                </div>
                @if ($return->notes)
                    <span class="cell-sub">{{ $return->notes }}</span>
                @endif
                <ul class="mt-2 mb-0 small">
                    @foreach ($return->items as $rItem)
                        <li>
                            {{ $rItem->consignmentItem?->product?->code }}:
                            {{ $rItem->quantity }} × {{ money($rItem->unit_price_with_vat) }}
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <x-empty title="Sin devoluciones" />
        @endforelse

        @if ($consignment->canReturn())
            <hr class="divider">
            <form method="POST" action="{{ route('consignments.returns.store', $consignment) }}">
                @csrf
                <h3 class="form-section-title">Registrar devolución</h3>
                <x-field label="Fecha" for="returned_at" required>
                    <input id="returned_at" type="datetime-local" name="returned_at" value="{{ old('returned_at', now()->format('Y-m-d\\TH:i')) }}" required>
                </x-field>
                <div class="grid-2">
                    @foreach ($consignment->items as $index => $item)
                        @if ($item->quantityOutstanding() > 0)
                            <x-field :label="$item->product?->code.' — pendiente '.$item->quantityOutstanding()" :for="'return-qty-'.$index" :hint="'Máx. '.$item->quantityOutstanding()">
                                <input type="hidden" name="items[{{ $index }}][consignment_item_id]" value="{{ $item->id }}">
                                <input id="return-qty-{{ $index }}" type="number" min="0" max="{{ $item->quantityOutstanding() }}" name="items[{{ $index }}][quantity]" value="{{ old('items.'.$index.'.quantity', 0) }}">
                            </x-field>
                        @endif
                    @endforeach
                </div>
                <x-field label="Motivo / notas" for="return_notes">
                    <input id="return_notes" type="text" name="notes" value="{{ old('notes') }}">
                </x-field>
                <button class="btn btn-secondary" type="submit">Guardar devolución</button>
            </form>
        @endif
    </section>
</div>
@endsection
