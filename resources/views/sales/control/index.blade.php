@extends('layouts.app')

@section('title', 'Control de ventas')

@section('content')
@php
    $totals = $report['totals'];
    $payments = config('sales.payment_methods', []);
    $keep = array_filter([
        'origin' => $filters['origin'],
        'seller_id' => $filters['seller_id'],
        'status' => $filters['status'] !== 'active' ? $filters['status'] : null,
    ]);
    $rangeQuery = ['from' => $report['from']->toDateString(), 'to' => $report['to']->toDateString(), 'preset' => '', 'group' => $filters['group']];
    $groupTitle = ['day' => 'Por día', 'week' => 'Por semana', 'month' => 'Por mes'][$filters['group']];
    $columns = $canSeeProfit ? 10 : 9;
    $settlesDue = $report['by_origin']->where('settles', true)->sum('messenger_due');
    $settlesFee = $report['by_origin']->where('settles', true)->sum('messenger_fee');
@endphp

<x-page-header title="Control de ventas">
    <p class="page-header-sub">
        {{ $report['from']->format('d/m/Y') }}{{ $report['from']->isSameDay($report['to']) ? '' : ' – '.$report['to']->format('d/m/Y') }}
        @if ($filters['origin']) · {{ $originLabels[$filters['origin']] }} @endif
        · {{ $statuses[$filters['status']] }}
    </p>
    <x-slot:actions>
        <a class="btn btn-secondary" href="{{ route('sales.control.export', request()->query()) }}">Exportar CSV</a>
    </x-slot:actions>
</x-page-header>

<nav class="pill-tabs" aria-label="Período">
    @foreach ($presets as $key => $p)
        <a class="{{ $preset === $key ? 'active' : '' }}" @if ($preset === $key) aria-current="page" @endif
           href="{{ route('sales.control.index', ['preset' => $key] + $keep) }}">{{ $p['label'] }}</a>
    @endforeach
</nav>

<form class="card filter-card" method="GET" action="{{ route('sales.control.index') }}" role="search" aria-label="Filtrar control de ventas">
    <input type="hidden" name="preset" value="">
    <div class="filters">
        <x-field label="Desde" for="from">
            <input id="from" type="date" name="from" value="{{ $report['from']->toDateString() }}">
        </x-field>
        <x-field label="Hasta" for="to">
            <input id="to" type="date" name="to" value="{{ $report['to']->toDateString() }}">
        </x-field>
        <x-field label="Agrupar" for="group">
            <select id="group" name="group" data-no-search>
                @foreach ($groups as $value => $label)
                    <option value="{{ $value }}" @selected($filters['group'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Entrega" for="origin">
            <select id="origin" name="origin" data-no-search>
                <option value="">Todas</option>
                @foreach ($originLabels as $value => $label)
                    <option value="{{ $value }}" @selected($filters['origin'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Vendedor" for="seller_id">
            <select id="seller_id" name="seller_id">
                <option value="">Todos</option>
                @foreach ($sellers as $seller)
                    <option value="{{ $seller->id }}" @selected((int) $filters['seller_id'] === $seller->id)>{{ $seller->name }}</option>
                @endforeach
            </select>
        </x-field>
        <x-field label="Estado" for="status">
            <select id="status" name="status" data-no-search>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-field>
        <div class="filters-actions">
            <button class="btn" type="submit">Ver</button>
        </div>
    </div>
</form>

<div class="kpis">
    <x-kpi label="Ventas" :value="number_format($totals['count'])" />
    <x-kpi label="Total cobrado" :value="money($totals['total'])" :hint="'Incluye envío cobrado '.money($totals['shipping'])" title="Productos con IVA + envío cobrado" accent />
    @if ($canSeeProfit)
        <x-kpi label="Margen real" :value="money($totals['profit'])" :hint="number_format($totals['margin_percent'], 1).'% del total cobrado'" :tone="$totals['profit'] < 0 ? 'danger' : null" title="Total cobrado − costo de productos (COGS) − costo del courier" />
    @endif
    <x-kpi label="Ticket promedio" :value="money($totals['average_ticket'])" title="Total cobrado ÷ número de ventas" />
</div>

<div class="grid-2 mb-4">
    <section class="card card-flush" aria-labelledby="control-origin-title">
        <div class="card-header"><h2 id="control-origin-title">Por método de entrega</h2></div>
        <x-table class="table-compact">
            <thead>
                <tr>
                    <th>Entrega</th>
                    <th class="num">Ventas</th>
                    <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                    <th class="num" title="Envío y comisión que se queda el mensajero">Se queda</th>
                    <th class="num" title="Total cobrado − envío y comisión del mensajero">A liquidar</th>
                    @if ($canSeeProfit)<th class="num" title="Total cobrado − COGS − costo del courier">Margen real</th>@endif
                    <th class="num" title="Participación en el total cobrado del período">%</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['by_origin'] as $row)
                    <tr @class(['row-strong' => $filters['origin'] === $row->key])>
                        <td>
                            <a href="{{ route('sales.control.index', ['origin' => $filters['origin'] === $row->key ? null : $row->key] + $rangeQuery + array_diff_key($keep, ['origin' => 1])) }}">{{ $row->label }}</a>
                        </td>
                        <td class="num">{{ $row->count }}</td>
                        <td class="num"><x-money :value="$row->total" /></td>
                        <td class="num">
                            @if ($row->settles && $row->count > 0)
                                <x-money :value="$row->messenger_fee" />
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td class="num">
                            @if ($row->settles && $row->count > 0)
                                <strong><x-money :value="$row->messenger_due" /></strong>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        @if ($canSeeProfit)<td class="num"><x-money :value="$row->profit" /></td>@endif
                        <td class="num muted">{{ number_format($row->share, 1) }}%</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="num">{{ $report['by_origin']->sum('count') }}</td>
                    <td class="num"><x-money :value="$report['by_origin']->sum('total')" /></td>
                    <td class="num">@if ($settlesFee > 0)<x-money :value="$settlesFee" />@endif</td>
                    <td class="num">@if ($settlesDue > 0)<x-money :value="$settlesDue" />@endif</td>
                    @if ($canSeeProfit)<td class="num"><x-money :value="$report['by_origin']->sum('profit')" /></td>@endif
                    <td></td>
                </tr>
            </tfoot>
        </x-table>
        <p class="filter-note card-body mt-0">Clic en una fila para ver solo esas ventas. Este cuadro siempre muestra todos los métodos del período. En mensajeros, <strong>a liquidar</strong> es lo que te deben entregar: total cobrado menos su envío y comisión.</p>
    </section>

    <section class="card card-flush" aria-labelledby="control-period-title">
        <div class="card-header"><h2 id="control-period-title">{{ $groupTitle }}</h2></div>
        <div style="max-height:26rem;overflow-y:auto">
            <x-table class="table-compact">
                <thead>
                    <tr>
                        <th>Período</th>
                        <th class="num">Ventas</th>
                        <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                        @if ($canSeeProfit)<th class="num" title="Total cobrado − COGS − costo del courier">Margen real</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['by_period'] as $row)
                        <tr @class(['row-muted' => $row->count === 0])>
                            <td>
                                @if ($row->count > 0 && $filters['group'] !== 'day')
                                    <a href="{{ route('sales.control.index', ['from' => $row->from->toDateString(), 'to' => $row->to->toDateString(), 'preset' => '', 'group' => 'day'] + $keep) }}">{{ $row->label }}</a>
                                @elseif ($row->count > 0 && ! $report['from']->isSameDay($report['to']))
                                    <a href="{{ route('sales.control.index', ['from' => $row->from->toDateString(), 'to' => $row->from->toDateString(), 'preset' => '', 'group' => 'day'] + $keep) }}">{{ $row->label }}</a>
                                @else
                                    {{ $row->label }}
                                @endif
                            </td>
                            <td class="num">{{ $row->count }}</td>
                            <td class="num"><x-money :value="$row->total" /></td>
                            @if ($canSeeProfit)<td class="num"><x-money :value="$row->profit" /></td>@endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>Total</td>
                        <td class="num">{{ $totals['count'] }}</td>
                        <td class="num"><x-money :value="$totals['total']" /></td>
                        @if ($canSeeProfit)<td class="num"><x-money :value="$totals['profit']" /></td>@endif
                    </tr>
                </tfoot>
            </x-table>
        </div>
    </section>
</div>

<section class="card card-flush" aria-labelledby="control-detail-title">
    <div class="card-header">
        <h2 id="control-detail-title">Detalle de ventas</h2>
        <span class="muted">{{ number_format($totals['count']) }} ventas · {{ money($totals['total']) }} cobrado @if ($canSeeProfit) · margen real {{ money($totals['profit']) }} @endif</span>
    </div>
    <x-table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Venta</th>
                <th>Cliente</th>
                <th>Vendedor</th>
                <th>Entrega</th>
                <th>Pago</th>
                <th>Estado</th>
                <th class="num" title="Productos con IVA + envío cobrado">Total cobrado</th>
                <th class="num" title="Total cobrado − envío y comisión del mensajero">A liquidar</th>
                @if ($canSeeProfit)<th class="num" title="Total cobrado − COGS − costo del courier">Margen real</th>@endif
            </tr>
        </thead>
        <tbody>
            @forelse ($sales as $sale)
                <tr>
                    <td class="nowrap">{{ $sale->sold_at->format('d/m/Y') }}<span class="cell-sub">{{ $sale->sold_at->format('H:i') }}</span></td>
                    <td><a class="strong nowrap" href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a></td>
                    <td>{{ $sale->customer?->name ?? '—' }}</td>
                    <td>{{ $sale->seller?->name ?? '—' }}</td>
                    <td>{{ $sale->origin_label }}</td>
                    <td>{{ $payments[$sale->payment_method] ?? $sale->payment_method }}</td>
                    <td><span class="badge {{ $sale->statusBadgeClass() }}">{{ $sale->statusLabel() }}</span></td>
                    <td class="num strong"><x-money :value="$sale->total" /></td>
                    <td class="num">
                        @if ($sale->settles)
                            <x-money :value="$sale->messenger_due" />
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    @if ($canSeeProfit)
                        <td class="num"><x-money :value="$sale->profit" /></td>
                    @endif
                </tr>
            @empty
                <x-empty :colspan="$columns" title="Sin ventas en este período">Prueba con otro rango de fechas o filtros.</x-empty>
            @endforelse
        </tbody>
        @if ($totals['count'] > 0)
            <tfoot>
                <tr>
                    <td colspan="7">Total del período <span class="muted">({{ number_format($totals['count']) }} ventas{{ $sales->hasPages() ? ', todas las páginas' : '' }})</span></td>
                    <td class="num"><x-money :value="$totals['total']" /></td>
                    <td class="num">@if ($totals['messenger_due'] > 0)<x-money :value="$totals['messenger_due']" />@endif</td>
                    @if ($canSeeProfit)<td class="num"><x-money :value="$totals['profit']" /></td>@endif
                </tr>
            </tfoot>
        @endif
    </x-table>
    @if ($sales->hasPages())
        <div class="card-footer m-0">{{ $sales->links() }}</div>
    @endif
</section>
@endsection
