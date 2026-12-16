@extends('layouts.app')

@section('title', 'Resultado y márgenes')

@section('content')
@php
    $expected = $summary['expected'] ?? [];
    $realized = $summary['realized'] ?? [];
    $pending = $summary['pending'] ?? [];
    $tipReal = 'Margen real = total cobrado (productos c/IVA + envío cobrado) − COGS − costo del courier y comisión COD.';
    $tipBrutoSin = 'Margen bruto s/IVA = productos s/IVA − COGS. Solo producto, sin envío.';
    $tipBrutoCon = 'Margen bruto c/IVA = productos c/IVA − COGS. Solo producto, sin envío.';
    $tipCogs = 'Costo de lo vendido (FIFO).';
@endphp
<x-page-header title="Contabilidad · Resultado y márgenes" subtitle="Desglose: ventas → COGS → envío → devoluciones → gastos → resultado esperado vs real.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('accounting.dashboard', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Resumen</a>
        <a class="btn btn-secondary" href="{{ route('costs.margins') }}">Márgenes detallados</a>
        <a class="btn btn-secondary" href="{{ route('costs.periods') }}">Por período</a>
        <a class="btn btn-secondary" href="{{ route('costs.sellers') }}">Por vendedor</a>
        <a class="btn btn-secondary" href="{{ route('costs.channels', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Por entrega</a>
        <a class="btn" href="{{ route('costs.expenses.create') }}">Nuevo gasto</a>
    </x-slot:actions>
</x-page-header>

<section class="card filter-card" aria-label="Período">
    @include('accounting._periods')
    <form method="GET" action="{{ route('costs.dashboard') }}" role="search" aria-label="Filtrar por fechas">
        <div class="filters">
            <x-field label="Desde" for="f-from"><input id="f-from" type="date" name="from" value="{{ $from->toDateString() }}"></x-field>
            <x-field label="Hasta" for="f-to"><input id="f-to" type="date" name="to" value="{{ $to->toDateString() }}"></x-field>
            <div class="filters-actions"><button class="btn" type="submit">Filtrar</button></div>
        </div>
    </form>
</section>

{{-- 1. Lo que importa: esperado vs real --}}
<h2 class="eyebrow">1 · Resultado del período</h2>
<p class="muted small mt-0 mb-3">
    <strong>Esperado</strong> = si todo lo confirmado/en ruta se entrega.
    <strong>Real</strong> = solo lo ya entregado (tiempo real).
    Ambos restan gastos y flete perdido en devoluciones.
</p>

<div class="grid-2 mb-3">
    <section class="card">
        <div class="card-header">
            <h2>Esperado</h2>
            <span class="muted">{{ (int) ($expected['sales_count'] ?? 0) }} ventas abiertas (confirmadas + en ruta + entregadas)</span>
        </div>
        <div class="kpis mb-0">
            <x-kpi label="Resultado c/IVA" accent :value="money($expected['net_result_with_vat'] ?? $summary['net_result_with_vat'])" hint="proyección" />
            <x-kpi label="Productos c/IVA" :value="money($expected['sales_total_with_vat'] ?? 0)" />
            <x-kpi label="Margen real" :value="money($expected['real_margin_with_vat'] ?? 0)" hint="prod + envío neto" :title="$tipReal" />
        </div>
    </section>
    <section class="card">
        <div class="card-header">
            <h2>Real (cerrado)</h2>
            <span class="muted">{{ (int) ($realized['sales_count'] ?? 0) }} entregadas</span>
        </div>
        <div class="kpis mb-0">
            <x-kpi label="Resultado c/IVA" accent :tone="($realized['net_result_with_vat'] ?? 0) < 0 ? 'danger' : 'ok'" :value="money($realized['net_result_with_vat'] ?? 0)" hint="solo entregadas" />
            <x-kpi label="Productos c/IVA" :value="money($realized['sales_total_with_vat'] ?? 0)" />
            <x-kpi label="Margen real" :value="money($realized['real_margin_with_vat'] ?? 0)" hint="prod + envío neto" :title="$tipReal" />
        </div>
    </section>
</div>

<div class="kpis mb-6">
    <x-kpi label="Aún en camino" tone="warn" :value="(int) ($pending['sales_count'] ?? 0)" hint="confirmadas / en ruta · no entran al real" />
    <x-kpi label="Margen real pendiente" :value="money($pending['real_margin_with_vat'] ?? 0)" hint="al entregarse, el real sube hacia el esperado" :title="$tipReal" />
</div>

{{-- 2. Desglose único (cómo se arma el esperado) --}}
<h2 class="eyebrow">2 · Desglose (base del esperado)</h2>
<p class="muted small mt-0 mb-3">
    Una sola vez: ventas → costo → envío → margen → restas (devoluciones + gastos) → resultado esperado.
</p>

<div class="kpis mb-3">
    <x-kpi label="Productos s/IVA" :value="money($summary['sales_total'])" />
    <x-kpi label="IVA" :value="money($summary['vat_total'])" />
    <x-kpi label="COGS FIFO" :value="money($summary['cogs_total'])" :title="$tipCogs" />
    <x-kpi label="Margen bruto c/IVA" :value="money($summary['gross_margin_with_vat'])" :hint="number_format($summary['gross_margin_percent_with_vat'], 1).'%'" :title="$tipBrutoCon" />
</div>
<div class="kpis mb-3">
    <x-kpi label="Envío cobrado" :value="money($summary['shipping_charged'])" />
    <x-kpi label="Costo courier + COD" :value="money($summary['carrier_cost_total'])" />
    <x-kpi label="Envío neto" :value="money($summary['shipping_net'])" hint="cobrado − courier" />
    <x-kpi label="= Margen real" :value="money($summary['real_margin_with_vat'])" :hint="number_format($summary['real_margin_percent_with_vat'], 1).'%'" :title="$tipReal" />
</div>
<div class="kpis mb-3">
    <x-kpi label="Devoluciones" :value="(int) ($summary['returns_count'] ?? 0)" :hint="number_format($summary['returns_rate'] ?? 0, 1).'% del intento'" />
    <x-kpi label="− Flete perdido (dev.)" tone="danger" :value="money($summary['returns_loss'] ?? 0)" hint="sin comisión COD" />
    <x-kpi label="− Gastos operativos" :value="money($summary['expenses_total'])" />
    <x-kpi label="= Resultado esperado" accent :value="money($summary['net_result_with_vat'])" />
</div>

<div class="kpis mb-6">
    <x-kpi label="Adeudado a proveedores" :value="money($summary['supplier_payables_balance'] ?? 0)">
        <x-slot:sub><a href="{{ route('inventory.payables.index') }}">Ver CxP</a> · saldo total, no del período</x-slot:sub>
    </x-kpi>
</div>

{{-- 2b. Por método de entrega --}}
<section class="card card-flush mb-6">
    <div class="card-header">
        <div>
            <h2>2b · Por método de entrega</h2>
            <span class="muted">Ventas confirmadas del período según cómo se entregaron: tienda, Express o mensajero (no es por vendedor).</span>
        </div>
        <a class="btn btn-sm btn-secondary" href="{{ route('costs.channels', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Ver detalle</a>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Entrega</th>
                <th class="num">#</th>
                <th class="num">Productos c/IVA</th>
                <th class="num" title="{{ $tipCogs }}">COGS</th>
                <th class="num" title="{{ $tipReal }}">Margen real</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($byOrigin as $row)
                <tr>
                    <td>
                        <a class="cell-title" href="{{ route('costs.channels', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'origin' => $row->origin_key]) }}">{{ $row->origin_label }}</a>
                    </td>
                    <td class="num">{{ $row->sales_count }}</td>
                    <td class="num"><x-money :value="$row->sales_total_with_vat" /></td>
                    <td class="num"><x-money :value="$row->cogs_total" /></td>
                    <td class="num strong"><x-money :value="$row->real_margin_with_vat" /></td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>Total</td>
                <td class="num">{{ (int) $byOrigin->sum('sales_count') }}</td>
                <td class="num"><x-money :value="$byOrigin->sum('sales_total_with_vat')" /></td>
                <td class="num"><x-money :value="$byOrigin->sum('cogs_total')" /></td>
                <td class="num"><x-money :value="$byOrigin->sum('real_margin_with_vat')" /></td>
            </tr>
        </tfoot>
    </x-table>
</section>

{{-- 3. Detalle --}}
<h2 class="eyebrow">3 · Detalle</h2>
<div class="grid-2 mb-4">
    <section class="card card-flush">
        <div class="card-header"><h2>Devoluciones del período</h2></div>
        <x-table>
            <thead>
                <tr>
                    <th>Venta</th>
                    <th>Cliente</th>
                    <th>Courier</th>
                    <th class="num" title="Costo del courier que se pierde en la devolución.">Flete (pérdida)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($returns as $sale)
                    <tr>
                        <td><a class="strong nowrap" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a></td>
                        <td>{{ $sale->customer?->name ?? '—' }}</td>
                        <td>{{ $sale->shippingCarrier?->name ?? '—' }}</td>
                        <td class="num strong"><x-money :value="$sale->carrier_shipping_cost" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="4" title="Sin devoluciones">No hubo devoluciones en el período.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>
    <section class="card card-flush">
        <div class="card-header"><h2>Últimas ventas del período</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th rowspan="2">Venta</th>
                    <th class="num" rowspan="2">Productos s/IVA</th>
                    <th class="num" rowspan="2" title="{{ $tipCogs }}">COGS</th>
                    <th class="group" colspan="2">Margen bruto</th>
                    <th class="num" rowspan="2" title="{{ $tipReal }}">Margen real</th>
                </tr>
                <tr>
                    <th class="num" title="{{ $tipBrutoSin }}">s/IVA</th>
                    <th class="num" title="{{ $tipBrutoCon }}">c/IVA</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($salesMargins as $sale)
                    <tr>
                        <td><a class="strong nowrap" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a></td>
                        <td class="num"><x-money :value="$sale->taxable_base" /></td>
                        <td class="num"><x-money :value="$sale->cogs_total" /></td>
                        <td class="num"><x-money :value="$sale->grossMarginWithoutVat()" /></td>
                        <td class="num"><x-money :value="$sale->grossMarginWithVat()" /></td>
                        <td class="num strong"><x-money :value="$sale->realMarginWithVat()" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="6" title="Sin ventas">No hay ventas en el período.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>
</div>

<section class="card card-flush">
    <div class="card-header">
        <h2>Margen por producto</h2>
        <a class="small" href="{{ route('costs.expenses.index') }}">Ver gastos operativos →</a>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="num">Cant.</th>
                <th class="num">Productos s/IVA</th>
                <th class="num" title="{{ $tipBrutoCon }}">Margen bruto c/IVA</th>
                <th class="num" title="Envío cobrado − costo del courier y comisión COD.">Envío neto</th>
                <th class="num" title="{{ $tipReal }}">Margen real</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($productMargins as $row)
                <tr>
                    <td><span class="cell-title">{{ $row->product?->name }}</span><span class="cell-sub">{{ $row->product?->code }}</span></td>
                    <td class="num">{{ (int) $row->qty_sold }}</td>
                    <td class="num"><x-money :value="$row->sales_total" /></td>
                    <td class="num"><x-money :value="$row->gross_margin_with_vat" /></td>
                    <td class="num"><x-money :value="$row->shipping_net" /></td>
                    <td class="num strong"><x-money :value="$row->real_margin_with_vat" /></td>
                </tr>
            @empty
                <x-empty :colspan="6" title="Sin datos">No hay ventas de productos en el período.</x-empty>
            @endforelse
        </tbody>
    </x-table>
</section>
@endsection
