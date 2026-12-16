@extends('layouts.app')

@section('title', 'Márgenes')

@section('content')
@php
    $tipReal = 'Margen real c/IVA = total cobrado (productos c/IVA + envío cobrado) − COGS − costo del courier y comisión COD.';
    $tipRealSin = 'Margen real s/IVA = margen bruto s/IVA + envío cobrado − costo del courier y comisión COD.';
    $tipBrutoSin = 'Margen bruto s/IVA = productos s/IVA − COGS. Solo producto, sin envío.';
    $tipBrutoCon = 'Margen bruto c/IVA = productos c/IVA − COGS. Solo producto, sin envío.';
    $tipCogs = 'Costo de lo vendido (FIFO).';
@endphp
<x-page-header title="Contabilidad · Márgenes detallados" subtitle="Por venta y por producto. El margen real descuenta costo de courier y comisión COD (p. ej. envío gratis).">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('accounting.dashboard') }}">Resumen</a>
        <a class="btn btn-secondary" href="{{ route('costs.dashboard') }}">Resultado</a>
        <a class="btn btn-secondary" href="{{ route('costs.channels') }}">Por entrega</a>
    </x-slot:actions>
</x-page-header>

<section class="card filter-card" aria-label="Período">
    @include('accounting._periods')
    <form method="GET" action="{{ route('costs.margins') }}" role="search" aria-label="Filtrar por fechas">
        <div class="filters">
            <x-field label="Desde" for="f-from"><input id="f-from" type="date" name="from" value="{{ $from->toDateString() }}"></x-field>
            <x-field label="Hasta" for="f-to"><input id="f-to" type="date" name="to" value="{{ $to->toDateString() }}"></x-field>
            <div class="filters-actions"><button class="btn" type="submit">Filtrar</button></div>
        </div>
    </form>
</section>

<section class="card card-flush mb-4">
    <div class="card-header"><h2>Por venta</h2></div>
    <x-table class="table-compact">
        <thead>
            <tr>
                <th rowspan="2">Número</th>
                <th rowspan="2">Fecha</th>
                <th rowspan="2">Cliente</th>
                <th class="group" colspan="2">Productos</th>
                <th class="num" rowspan="2" title="{{ $tipCogs }}">COGS</th>
                <th class="group" colspan="2">Margen bruto</th>
                <th class="group" colspan="2">Margen real</th>
            </tr>
            <tr>
                <th class="num" title="Base gravada (productos sin IVA).">s/IVA</th>
                <th class="num">c/IVA</th>
                <th class="num" title="{{ $tipBrutoSin }}">s/IVA</th>
                <th class="num" title="{{ $tipBrutoCon }}">c/IVA</th>
                <th class="num" title="{{ $tipRealSin }}">s/IVA</th>
                <th class="num" title="{{ $tipReal }}">c/IVA</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($salesMargins as $sale)
                <tr>
                    <td><a class="strong nowrap" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a></td>
                    <td class="nowrap">{{ $sale->sold_at->format('d/m/Y') }}</td>
                    <td>{{ $sale->customer?->name }}</td>
                    <td class="num"><x-money :value="$sale->taxable_base" /></td>
                    <td class="num"><x-money :value="$sale->productsTotalWithVat()" /></td>
                    <td class="num"><x-money :value="$sale->cogs_total" /></td>
                    <td class="num"><x-money :value="$sale->grossMarginWithoutVat()" /></td>
                    <td class="num"><x-money :value="$sale->grossMarginWithVat()" /></td>
                    <td class="num"><x-money :value="$sale->realMarginWithoutVat()" /></td>
                    <td class="num strong"><x-money :value="$sale->realMarginWithVat()" /></td>
                </tr>
            @empty
                <x-empty :colspan="10" title="Sin ventas">No hay ventas en el período.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</section>

<section class="card card-flush">
    <div class="card-header"><h2>Por producto</h2></div>
    <x-table class="table-compact">
        <thead>
            <tr>
                <th rowspan="2">Producto</th>
                <th class="num" rowspan="2">Cant. vendida</th>
                <th class="group" colspan="2">Productos</th>
                <th class="num" rowspan="2" title="{{ $tipCogs }}">COGS</th>
                <th class="group" colspan="2">Margen bruto</th>
                <th class="num" rowspan="2" title="Envío cobrado − costo del courier y comisión COD.">Envío neto</th>
                <th class="group" colspan="2">Margen real</th>
            </tr>
            <tr>
                <th class="num">s/IVA</th>
                <th class="num">c/IVA</th>
                <th class="num" title="{{ $tipBrutoSin }}">s/IVA</th>
                <th class="num" title="{{ $tipBrutoCon }}">c/IVA</th>
                <th class="num" title="{{ $tipRealSin }}">s/IVA</th>
                <th class="num" title="{{ $tipReal }}">c/IVA</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($productMargins as $row)
                <tr>
                    <td><span class="cell-title">{{ $row->product?->name }}</span><span class="cell-sub">{{ $row->product?->code }}</span></td>
                    <td class="num">{{ (int) $row->qty_sold }}</td>
                    <td class="num"><x-money :value="$row->sales_total" /></td>
                    <td class="num"><x-money :value="$row->sales_total_with_vat" /></td>
                    <td class="num"><x-money :value="$row->cogs_total" /></td>
                    <td class="num"><x-money :value="$row->gross_margin" /></td>
                    <td class="num"><x-money :value="$row->gross_margin_with_vat" /></td>
                    <td class="num"><x-money :value="$row->shipping_net" /></td>
                    <td class="num"><x-money :value="$row->real_margin" /></td>
                    <td class="num strong"><x-money :value="$row->real_margin_with_vat" /></td>
                </tr>
            @empty
                <x-empty :colspan="10" title="Sin datos">No hay ventas de productos en el período.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</section>
@endsection
