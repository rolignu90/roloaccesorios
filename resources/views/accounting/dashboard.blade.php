@extends('layouts.app')

@section('title', 'Contabilidad')

@section('content')
@php
    $methodTones = ['cash' => 'ok', 'card' => null, 'transfer' => 'warn'];
@endphp
<x-page-header title="Contabilidad · Resumen" subtitle="Balances por estado de venta y resultado esperado vs real. Montos con IVA. El detalle de márgenes y gastos está en las otras pantallas del módulo.">
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('accounting.statements', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Estados de cuenta</a>
        <a class="btn btn-secondary" href="{{ route('costs.dashboard', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Resultado y márgenes</a>
        <a class="btn btn-secondary" href="{{ route('costs.channels', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Por entrega</a>
        <a class="btn" href="{{ route('costs.expenses.create') }}">Nuevo gasto</a>
    </x-slot:actions>
</x-page-header>

<section class="card filter-card" aria-label="Período">
    @include('accounting._periods')
    <form method="GET" action="{{ route('accounting.dashboard') }}" role="search" aria-label="Filtrar por fechas">
        <div class="filters">
            <x-field label="Desde" for="f-from"><input id="f-from" type="date" name="from" value="{{ $from->toDateString() }}"></x-field>
            <x-field label="Hasta" for="f-to"><input id="f-to" type="date" name="to" value="{{ $to->toDateString() }}"></x-field>
            <div class="filters-actions"><button class="btn" type="submit">Filtrar</button></div>
        </div>
    </form>
</section>

<h2 class="eyebrow">Balances del período</h2>
<div class="kpis mb-3">
    <x-kpi label="Actividad" :value="(int) $balances['activity_count']" :hint="money($balances['activity_total_with_vat']).' · sin anuladas'" />
    <x-kpi label="En proceso" tone="warn" :value="(int) $balances['open']['count']" :hint="money($balances['open']['total_with_vat']).' · confirmadas + en ruta'" />
    <x-kpi label="Entregado" tone="ok" :value="(int) $balances['delivered']['count']" :hint="money($balances['delivered']['total_with_vat']).' · cerrado'" />
    <x-kpi label="Devoluciones" :tone="(int) $balances['returned']['count'] > 0 ? 'danger' : null" :value="(int) $balances['returned']['count']" :hint="money($balances['returned']['total_with_vat']).' · pérdida flete '.money($balances['returns_loss'])" />
</div>

<div class="kpis mb-6">
    <x-kpi label="Resultado esperado" accent :value="money($balances['expected_net_with_vat'])">
        <x-slot:sub>si todo llega · <a href="{{ route('costs.dashboard', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">desglose</a></x-slot:sub>
    </x-kpi>
    <x-kpi label="Resultado real" :tone="$balances['realized_net_with_vat'] < 0 ? 'danger' : null" :value="money($balances['realized_net_with_vat'])" hint="solo entregadas − gastos − flete" />
    <x-kpi label="Margen real pendiente" :value="money($balances['pending_margin_with_vat'])" hint="aún en camino" title="Margen real (total cobrado − COGS − courier y COD) de las ventas confirmadas o en ruta." />
    <x-kpi label="Gastos del período" :value="money($balances['expenses_total'])" />
</div>

<div class="card card-flush mb-6">
    <div class="card-header"><h2>Detalle por estado</h2></div>
    <x-table>
        <thead>
            <tr>
                <th>Estado</th>
                <th class="num">#</th>
                <th class="num" title="Productos con IVA + envío cobrado.">Total cobrado</th>
                <th class="num">Productos c/IVA</th>
                <th class="num">Envío cobrado</th>
                <th class="num" title="Costo de lo vendido (FIFO).">COGS</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($balances['by_status'] as $row)
                <tr>
                    <td><span class="cell-title">{{ $row['label'] }}</span></td>
                    <td class="num">{{ $row['count'] }}</td>
                    <td class="num"><x-money :value="$row['total_with_vat']" /></td>
                    <td class="num"><x-money :value="$row['products_with_vat']" /></td>
                    <td class="num"><x-money :value="$row['shipping_charged']" /></td>
                    <td class="num"><x-money :value="$row['cogs_total']" /></td>
                </tr>
            @endforeach
        </tbody>
    </x-table>
</div>

<div class="grid-2 mb-6">
    <section class="card">
        <div class="card-header">
            <h2>Tiendas · ¿cómo pagan tus clientes?</h2>
        </div>
        <p class="muted small mt-0">
            Ventas en tienda (POS) del período, sin anuladas ni devoluciones.
            @if ($storePayments['overall']['count'] > 0)
                <br><strong>{{ $storePayments['overall']['count'] }} ventas</strong> · {{ money($storePayments['overall']['amount']) }} · ticket promedio {{ money($storePayments['overall']['average_ticket']) }}
            @endif
        </p>
        @forelse ($storePayments['stores'] as $storeRow)
            @if (count($storePayments['stores']) > 1)
                <h3 class="mt-4">{{ $storeRow['store'] }}
                    <span class="muted small">· {{ $storeRow['count'] }} ventas · {{ money($storeRow['amount']) }}</span>
                </h3>
            @endif
            <div class="stack-sm mb-3">
                @foreach ($storeRow['methods'] as $m)
                    <div>
                        <div class="between small mb-1">
                            <span><strong>{{ $m->label }}</strong> <span class="muted">· {{ $m->count }} {{ $m->count === 1 ? 'venta' : 'ventas' }} ({{ number_format($m->count_percent, 1) }}%)</span></span>
                            <span class="tabular">{{ money($m->amount) }} <span class="muted">({{ number_format($m->amount_percent, 1) }}% del dinero) · ticket prom. {{ money($m->average_ticket) }}</span></span>
                        </div>
                        <x-bar :value="$m->count_percent" :tone="array_key_exists($m->method, $methodTones) ? $methodTones[$m->method] : 'accent'" :label="$m->label.' '.number_format($m->count_percent, 1).'% de las ventas'" />
                    </div>
                @endforeach
            </div>
        @empty
            <x-empty title="Sin ventas en tienda">No hubo ventas en tienda en este período.</x-empty>
        @endforelse
    </section>

    <section class="card card-flush">
        <div class="card-header">
            <h2>Por método de entrega</h2>
            <a class="small" href="{{ route('costs.channels', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Ver márgenes por método de entrega</a>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Entrega</th>
                    <th class="num">#</th>
                    <th class="num" title="Total cobrado de ventas confirmadas o en ruta.">Abierto</th>
                    <th class="num" title="Total cobrado de ventas entregadas.">Entregado</th>
                    <th class="num" title="Total cobrado de todas las ventas del período, sin anuladas.">Actividad</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($byOrigin as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('costs.channels', ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'origin' => $row->origin_key]) }}">{{ $row->origin_label }}</a>
                            @if ($row->open_count > 0)
                                <span class="cell-sub">{{ $row->open_count }} en proceso</span>
                            @endif
                        </td>
                        <td class="num">{{ $row->sales_count }}</td>
                        <td class="num"><x-money :value="$row->open_total" /></td>
                        <td class="num"><x-money :value="$row->delivered_total" /></td>
                        <td class="num strong"><x-money :value="$row->activity_total" /></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="num">{{ (int) $byOrigin->sum('sales_count') }}</td>
                    <td class="num"><x-money :value="$byOrigin->sum('open_total')" /></td>
                    <td class="num"><x-money :value="$byOrigin->sum('delivered_total')" /></td>
                    <td class="num"><x-money :value="$byOrigin->sum('activity_total')" /></td>
                </tr>
            </tfoot>
        </x-table>
    </section>
</div>

<div class="grid-2">
    <section class="card card-flush">
        <div class="card-header">
            <h2>Por cliente (top)</h2>
            <span class="muted">Abierto = confirmada / en ruta. Clic para estado de cuenta.</span>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Cliente</th>
                    <th class="num" title="Total cobrado de ventas confirmadas o en ruta.">Abierto</th>
                    <th class="num" title="Total cobrado de ventas entregadas.">Entregado</th>
                    <th class="num" title="Total cobrado de todas las ventas del período, sin anuladas.">Actividad</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($byCustomer as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('accounting.statements.customer', ['customer' => $row->party_id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">{{ $row->name }}</a>
                            <span class="cell-sub">{{ $row->code }}@if ($row->open_count > 0) · {{ $row->open_count }} en proceso @endif</span>
                        </td>
                        <td class="num"><x-money :value="$row->open_total" /></td>
                        <td class="num"><x-money :value="$row->delivered_total" /></td>
                        <td class="num strong"><x-money :value="$row->activity_total" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="4" title="Sin ventas">No hay ventas en el período.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>

    <section class="card card-flush">
        <div class="card-header">
            <h2>Por vendedor</h2>
            <span class="muted">Misma lectura: abierto vs entregado.</span>
        </div>
        <x-table>
            <thead>
                <tr>
                    <th>Vendedor</th>
                    <th class="num" title="Total cobrado de ventas confirmadas o en ruta.">Abierto</th>
                    <th class="num" title="Total cobrado de ventas entregadas.">Entregado</th>
                    <th class="num" title="Total cobrado de todas las ventas del período, sin anuladas.">Actividad</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bySeller as $row)
                    <tr>
                        <td>
                            <a class="cell-title" href="{{ route('accounting.statements.seller', ['seller' => $row->party_id, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">{{ $row->name }}</a>
                            <span class="cell-sub">{{ $row->code }}</span>
                        </td>
                        <td class="num"><x-money :value="$row->open_total" /></td>
                        <td class="num"><x-money :value="$row->delivered_total" /></td>
                        <td class="num strong"><x-money :value="$row->activity_total" /></td>
                    </tr>
                @empty
                    <x-empty :colspan="4" title="Sin ventas">No hay ventas en el período.</x-empty>
                @endforelse
            </tbody>
        </x-table>
    </section>
</div>
@endsection
