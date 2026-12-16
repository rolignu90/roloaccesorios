@extends('layouts.app')

@section('title', 'Ventas por vendedor')

@section('content')
@php
    $tipReal = 'Margen real = total cobrado (productos c/IVA + envío cobrado) − COGS − costo del courier y comisión COD.';
    $tipBrutoCon = 'Margen bruto c/IVA = productos c/IVA − COGS. Solo producto, sin envío.';
    $tipCogs = 'Costo de lo vendido (FIFO).';
    $tipTotal = 'Total cobrado = productos c/IVA + envío cobrado.';
@endphp
<x-page-header title="Contabilidad · Por vendedor" subtitle="Solo ventas confirmadas. Incluye productos, envío y margen real (courier + COD).">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('accounting.dashboard') }}">Resumen</a>
        <a class="btn btn-secondary" href="{{ route('costs.dashboard') }}">Resultado</a>
        <a class="btn btn-secondary" href="{{ route('costs.channels', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Por entrega</a>
        <a class="btn btn-secondary" href="{{ route('costs.margins') }}">Márgenes</a>
    </x-slot:actions>
</x-page-header>

<section class="card filter-card" aria-label="Período">
    @include('accounting._periods')
    <form method="GET" action="{{ route('costs.sellers') }}" role="search" aria-label="Filtrar ventas por vendedor">
        <div class="filters">
            <x-field label="Desde" for="from"><input id="from" type="date" name="from" value="{{ $from->toDateString() }}"></x-field>
            <x-field label="Hasta" for="to"><input id="to" type="date" name="to" value="{{ $to->toDateString() }}"></x-field>
            <x-field label="Vendedor" for="f-seller" class="filter-wide">
                <select id="f-seller" name="seller_id">
                    <option value="">Todos los vendedores</option>
                    @foreach ($sellers as $seller)
                        <option value="{{ $seller->id }}" @selected((string) $sellerId === (string) $seller->id)>
                            {{ $seller->code }} — {{ $seller->name }}
                        </option>
                    @endforeach
                </select>
            </x-field>
            <div class="filters-actions"><button class="btn" type="submit">Filtrar</button></div>
        </div>
    </form>
</section>

<div class="kpis">
    <x-kpi label="# Ventas" :value="$totals->sales_count" />
    <x-kpi label="Productos s/IVA" :value="money($totals->sales_total)" />
    <x-kpi label="Productos c/IVA" :value="money($totals->sales_total_with_vat)" />
    <x-kpi label="Envío cobrado" :value="money($totals->shipping_charged)" />
    <x-kpi label="Costo courier + COD" :value="money($totals->carrier_cost_total)" />
    <x-kpi label="Envío neto" :value="money($totals->shipping_net)" hint="cobrado − courier" />
    <x-kpi label="COGS" :value="money($totals->cogs_total)" :title="$tipCogs" />
    <x-kpi label="Margen bruto c/IVA" :value="money($totals->gross_margin_with_vat)" :title="$tipBrutoCon" />
    <x-kpi label="Margen real" accent :value="money($totals->real_margin_with_vat)" :title="$tipReal" />
</div>

<section class="card card-flush mb-4">
    <div class="card-header"><h2>Resumen por vendedor</h2></div>
    <x-table class="table-compact">
        <thead>
            <tr>
                <th rowspan="2">Vendedor</th>
                <th class="num" rowspan="2"># Ventas</th>
                <th class="group" colspan="2">Productos</th>
                <th class="group" colspan="3">Envío</th>
                <th class="num" rowspan="2" title="{{ $tipCogs }}">COGS</th>
                <th class="group" colspan="3">Margen</th>
            </tr>
            <tr>
                <th class="num">s/IVA</th>
                <th class="num">c/IVA</th>
                <th class="num">Cobrado</th>
                <th class="num">Courier + COD</th>
                <th class="num" title="Envío cobrado − costo del courier y comisión COD.">Neto</th>
                <th class="num" title="{{ $tipBrutoCon }}">Bruto c/IVA</th>
                <th class="num" title="{{ $tipReal }}">Real</th>
                <th class="num" title="Margen real ÷ total cobrado (productos c/IVA + envío cobrado).">% Real</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($bySeller as $row)
                <tr>
                    <td>
                        <a class="cell-title" href="{{ route('costs.sellers', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'seller_id' => $row->seller_id]) }}">{{ $row->seller_name }}</a>
                        <span class="cell-sub">{{ $row->seller_code }}</span>
                    </td>
                    <td class="num">{{ $row->sales_count }}</td>
                    <td class="num"><x-money :value="$row->sales_total" /></td>
                    <td class="num"><x-money :value="$row->sales_total_with_vat" /></td>
                    <td class="num"><x-money :value="$row->shipping_charged" /></td>
                    <td class="num"><x-money :value="$row->carrier_cost_total" /></td>
                    <td class="num"><x-money :value="$row->shipping_net" /></td>
                    <td class="num"><x-money :value="$row->cogs_total" /></td>
                    <td class="num"><x-money :value="$row->gross_margin_with_vat" /></td>
                    <td class="num strong"><x-money :value="$row->real_margin_with_vat" /></td>
                    <td class="num">{{ number_format($row->real_margin_percent_with_vat, 1) }}%</td>
                </tr>
            @empty
                <x-empty :colspan="11" title="Sin ventas">No hay ventas confirmadas en el período.</x-empty>
            @endforelse
        </tbody>
        @if ($bySeller->isNotEmpty())
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="num">{{ $totals->sales_count }}</td>
                    <td class="num"><x-money :value="$totals->sales_total" /></td>
                    <td class="num"><x-money :value="$totals->sales_total_with_vat" /></td>
                    <td class="num"><x-money :value="$totals->shipping_charged" /></td>
                    <td class="num"><x-money :value="$totals->carrier_cost_total" /></td>
                    <td class="num"><x-money :value="$totals->shipping_net" /></td>
                    <td class="num"><x-money :value="$totals->cogs_total" /></td>
                    <td class="num"><x-money :value="$totals->gross_margin_with_vat" /></td>
                    <td class="num"><x-money :value="$totals->real_margin_with_vat" /></td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </x-table>
</section>

<section class="card card-flush">
    <div class="card-header">
        <h2>
            Detalle de ventas
            @if ($sellerId)
                @php $selected = $sellers->firstWhere('id', $sellerId); @endphp
                @if ($selected)
                    · {{ $selected->code }} — {{ $selected->name }}
                @endif
            @endif
        </h2>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Número</th>
                <th>Fecha</th>
                <th>Vendedor</th>
                <th>Cliente</th>
                <th class="num">Productos c/IVA</th>
                <th class="num">Envío cobrado</th>
                <th class="num" title="{{ $tipTotal }}">Total cobrado</th>
                <th class="num" title="{{ $tipCogs }}">COGS</th>
                <th class="num" title="{{ $tipReal }}">Margen real</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($sales as $sale)
                <tr>
                    <td><a class="strong nowrap" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a></td>
                    <td class="nowrap">{{ $sale->sold_at->format('d/m/Y') }}<span class="cell-sub">{{ $sale->sold_at->format('H:i') }}</span></td>
                    <td>{{ $sale->seller?->name ?? '—' }}<span class="cell-sub">{{ $sale->seller?->code }}</span></td>
                    <td>{{ $sale->customer?->name }}</td>
                    <td class="num"><x-money :value="$sale->productsTotalWithVat()" /></td>
                    <td class="num"><x-money :value="$sale->shipping_amount" /></td>
                    <td class="num strong"><x-money :value="$sale->total" /></td>
                    <td class="num"><x-money :value="$sale->cogs_total" /></td>
                    <td class="num"><x-money :value="$sale->realMarginWithVat()" /></td>
                </tr>
            @empty
                <x-empty :colspan="9" title="Sin ventas">No hay ventas en el período.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</section>
@endsection
