@extends('layouts.app')

@section('title', $customer->name)

@section('content')
@php
    $documentText = $customer->document_type
        .($customer->document_type !== 'N/A' && $customer->document_number ? ' '.$customer->document_number : '');
    $secondaryPhones = \App\Support\PhoneNumbers::secondary($customer->phone);
@endphp

<x-page-header :title="$customer->name" :subtitle="$customer->code.' · '.$documentText" :back="route('sales.customers.index')" backLabel="Clientes">
    <x-slot:actions>
        @if ($customer->returnedSales->isNotEmpty())
            <x-badge tone="danger">{{ $customer->returnedSales->count() }} devolución(es)</x-badge>
        @endif
        <a class="btn btn-secondary" href="{{ route('sales.customers.edit', $customer) }}">Editar datos</a>
        <a class="btn" href="{{ route('sales.sales.create', ['customer_id' => $customer->id, 'customer_mode' => 'existing']) }}">Nueva venta</a>
    </x-slot:actions>
</x-page-header>

@if ($customer->returnedSales->isNotEmpty())
    <x-alert tone="danger">Este cliente tiene historial de devoluciones. Revisa el riesgo antes de enviar contra entrega.</x-alert>
@endif

<div class="grid-2">
    <section class="card" aria-labelledby="customer-data-title">
        <div class="card-header"><h2 id="customer-data-title">Datos del cliente</h2></div>
        <dl class="dl">
            <dt>Email</dt>
            <dd>{{ $customer->email ?: '—' }}</dd>
            <dt>Teléfono</dt>
            <dd>{{ \App\Support\PhoneNumbers::primary($customer->phone) ?: ($customer->phone ?: '—') }}</dd>
            @if ($secondaryPhones !== [])
                <dt>Otro teléfono</dt>
                <dd>{{ implode(' / ', $secondaryPhones) }}</dd>
            @endif
            <dt>Dirección</dt>
            <dd>{{ $customer->address ?: '—' }}</dd>
            <dt>Municipio</dt>
            <dd>{{ $customer->municipality ?: '—' }}</dd>
            <dt>Departamento</dt>
            <dd>{{ $customer->department ?: '—' }}</dd>
            <dt>País</dt>
            <dd>{{ $customer->country ?: '—' }}</dd>
            <dt>Código postal</dt>
            <dd>{{ $customer->postal_code ?: '—' }}</dd>
            <dt>Notas</dt>
            <dd>{{ $customer->notes ?: '—' }}</dd>
        </dl>
    </section>

    <section class="card card-flush" aria-labelledby="customer-sales-title">
        <div class="card-header"><h2 id="customer-sales-title">Últimas ventas</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Venta</th>
                    <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customer->sales as $sale)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a>
                            <span class="cell-sub">{{ $sale->sold_at->format('d/m/Y') }}</span>
                        </td>
                        <td class="num"><x-money :value="$sale->total" /></td>
                        <td><span class="badge {{ $sale->statusBadgeClass() }}">{{ $sale->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <x-empty :colspan="3" title="Sin ventas." />
                @endforelse
            </tbody>
        </x-table>
    </section>
</div>

@if ($customer->returnedSales->isNotEmpty())
    <section class="card card-flush mt-4" aria-labelledby="customer-returns-title">
        <div class="card-header"><h2 id="customer-returns-title">Devoluciones</h2></div>
        <x-table>
            <thead>
                <tr>
                    <th>Venta</th>
                    <th>Fecha</th>
                    <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                    <th class="num" title="Costo del courier por el envío devuelto">Flete</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($customer->returnedSales as $sale)
                    <tr>
                        <td><a class="strong" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a></td>
                        <td>
                            {{ $sale->sold_at?->format('d/m/Y') }}
                            <span class="cell-sub">{{ $sale->sold_at?->format('H:i') }}</span>
                        </td>
                        <td class="num"><x-money :value="$sale->total" /></td>
                        <td class="num"><x-money :value="$sale->carrier_shipping_cost" /></td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </section>
@endif

@include('sales.customers._prices', [
    'customer' => $customer,
    'priceGroups' => $priceGroups,
    'products' => $products,
])
@endsection
