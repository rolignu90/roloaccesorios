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

<div class="topbar">
    <div>
        <h1>Control de ventas</h1>
        <p class="muted">
            {{ $report['from']->format('d/m/Y') }}{{ $report['from']->isSameDay($report['to']) ? '' : ' – '.$report['to']->format('d/m/Y') }}
            @if ($filters['origin']) · {{ $originLabels[$filters['origin']] }} @endif
            · {{ $statuses[$filters['status']] }}
        </p>
    </div>
    <div class="actions">
        <a class="btn btn-secondary" href="{{ route('sales.control.export', request()->query()) }}">Exportar CSV</a>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-bottom:.75rem">
        @foreach ($presets as $key => $p)
            <a class="btn {{ $preset === $key ? '' : 'btn-secondary' }}" style="padding:.35rem .75rem"
               href="{{ route('sales.control.index', ['preset' => $key] + $keep) }}">{{ $p['label'] }}</a>
        @endforeach
    </div>
    <form class="search" method="GET" action="{{ route('sales.control.index') }}" style="flex-wrap:wrap;align-items:end">
        <input type="hidden" name="preset" value="">
        <div class="field" style="margin:0">
            <label for="from">Desde</label>
            <input id="from" type="date" name="from" value="{{ $report['from']->toDateString() }}">
        </div>
        <div class="field" style="margin:0">
            <label for="to">Hasta</label>
            <input id="to" type="date" name="to" value="{{ $report['to']->toDateString() }}">
        </div>
        <div class="field" style="margin:0">
            <label for="group">Agrupar</label>
            <select id="group" name="group" data-no-search>
                @foreach ($groups as $value => $label)
                    <option value="{{ $value }}" @selected($filters['group'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" style="margin:0">
            <label for="origin">Entrega</label>
            <select id="origin" name="origin" data-no-search>
                <option value="">Todas</option>
                @foreach ($originLabels as $value => $label)
                    <option value="{{ $value }}" @selected($filters['origin'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" style="margin:0">
            <label for="seller_id">Vendedor</label>
            <select id="seller_id" name="seller_id">
                <option value="">Todos</option>
                @foreach ($sellers as $seller)
                    <option value="{{ $seller->id }}" @selected((int) $filters['seller_id'] === $seller->id)>{{ $seller->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" style="margin:0">
            <label for="status">Estado</label>
            <select id="status" name="status" data-no-search>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn" type="submit">Ver</button>
    </form>
</div>

<div class="meta" style="margin-bottom:1rem;grid-template-columns:repeat(auto-fit,minmax(170px,1fr))">
    <div class="card">Ventas<strong>{{ number_format($totals['count']) }}</strong></div>
    <div class="card">Total vendido<strong>{{ money($totals['total']) }}</strong>
        <div class="muted" style="margin-top:.35rem;font-size:.8rem;font-weight:500">Incluye envío cobrado {{ money($totals['shipping']) }}</div>
    </div>
    @if ($canSeeProfit)
        <div class="card">Ganancia<strong @style(['color: var(--danger)' => $totals['profit'] < 0])>{{ money($totals['profit']) }}</strong>
            <div class="muted" style="margin-top:.35rem;font-size:.8rem;font-weight:500">{{ number_format($totals['margin_percent'], 1) }}% del total vendido</div>
        </div>
    @endif
    <div class="card">Ticket promedio<strong>{{ money($totals['average_ticket']) }}</strong></div>
</div>

<div class="grid-2" style="margin-bottom:1rem;align-items:start">
    <div class="card">
        <h2 style="margin-top:0;font-size:1.05rem">Por método de entrega</h2>
        <div style="overflow-x:auto">
            <table>
                <thead>
                    <tr>
                        <th>Entrega</th>
                        <th style="text-align:right">Ventas</th>
                        <th style="text-align:right">Total</th>
                        <th style="text-align:right">Se queda</th>
                        <th style="text-align:right">A liquidar</th>
                        @if ($canSeeProfit)<th style="text-align:right">Ganancia</th>@endif
                        <th style="text-align:right">%</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['by_origin'] as $row)
                        <tr @style(['background:#fff8f1' => $filters['origin'] === $row->key])>
                            <td>
                                <a href="{{ route('sales.control.index', ['origin' => $filters['origin'] === $row->key ? null : $row->key] + $rangeQuery + array_diff_key($keep, ['origin' => 1])) }}">{{ $row->label }}</a>
                            </td>
                            <td style="text-align:right">{{ $row->count }}</td>
                            <td style="text-align:right">{{ money($row->total) }}</td>
                            <td style="text-align:right">
                                @if ($row->settles && $row->count > 0)
                                    {{ money($row->messenger_fee) }}
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td style="text-align:right">
                                @if ($row->settles && $row->count > 0)
                                    <strong>{{ money($row->messenger_due) }}</strong>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            @if ($canSeeProfit)<td style="text-align:right">{{ money($row->profit) }}</td>@endif
                            <td style="text-align:right" class="muted">{{ number_format($row->share, 1) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td><strong>Total</strong></td>
                        <td style="text-align:right"><strong>{{ $report['by_origin']->sum('count') }}</strong></td>
                        <td style="text-align:right"><strong>{{ money($report['by_origin']->sum('total')) }}</strong></td>
                        <td style="text-align:right">{{ $settlesFee > 0 ? money($settlesFee) : '' }}</td>
                        <td style="text-align:right">{{ $settlesDue > 0 ? money($settlesDue) : '' }}</td>
                        @if ($canSeeProfit)<td style="text-align:right"><strong>{{ money($report['by_origin']->sum('profit')) }}</strong></td>@endif
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="muted" style="margin:.5rem 0 0;font-size:.8rem">Clic en una fila para ver solo esas ventas. Este cuadro siempre muestra todos los métodos del período. En mensajeros, <strong>a liquidar</strong> es lo que te deben entregar: total cobrado menos su envío y comisión.</p>
    </div>

    <div class="card">
        <h2 style="margin-top:0;font-size:1.05rem">{{ $groupTitle }}</h2>
        <div style="overflow-x:auto;max-height:26rem;overflow-y:auto">
            <table>
                <thead>
                    <tr>
                        <th>Período</th>
                        <th style="text-align:right">Ventas</th>
                        <th style="text-align:right">Total</th>
                        @if ($canSeeProfit)<th style="text-align:right">Ganancia</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['by_period'] as $row)
                        <tr @style(['opacity:.55' => $row->count === 0])>
                            <td>
                                @if ($row->count > 0 && $filters['group'] !== 'day')
                                    <a href="{{ route('sales.control.index', ['from' => $row->from->toDateString(), 'to' => $row->to->toDateString(), 'preset' => '', 'group' => 'day'] + $keep) }}">{{ $row->label }}</a>
                                @elseif ($row->count > 0 && ! $report['from']->isSameDay($report['to']))
                                    <a href="{{ route('sales.control.index', ['from' => $row->from->toDateString(), 'to' => $row->from->toDateString(), 'preset' => '', 'group' => 'day'] + $keep) }}">{{ $row->label }}</a>
                                @else
                                    {{ $row->label }}
                                @endif
                            </td>
                            <td style="text-align:right">{{ $row->count }}</td>
                            <td style="text-align:right">{{ money($row->total) }}</td>
                            @if ($canSeeProfit)<td style="text-align:right">{{ money($row->profit) }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td><strong>Total</strong></td>
                        <td style="text-align:right"><strong>{{ $totals['count'] }}</strong></td>
                        <td style="text-align:right"><strong>{{ money($totals['total']) }}</strong></td>
                        @if ($canSeeProfit)<td style="text-align:right"><strong>{{ money($totals['profit']) }}</strong></td>@endif
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="topbar" style="margin-bottom:.5rem">
        <h2 style="margin:0;font-size:1.05rem">Detalle de ventas</h2>
        <span class="muted">{{ number_format($totals['count']) }} ventas · {{ money($totals['total']) }}@if ($canSeeProfit) · ganancia {{ money($totals['profit']) }}@endif</span>
    </div>
    <div style="overflow-x:auto">
        <table>
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Venta</th>
                    <th>Cliente</th>
                    <th>Vendedor</th>
                    <th>Entrega</th>
                    <th>Pago</th>
                    <th>Estado</th>
                    <th style="text-align:right">Total</th>
                    <th style="text-align:right">A liquidar</th>
                    @if ($canSeeProfit)<th style="text-align:right">Ganancia</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse ($sales as $sale)
                    <tr>
                        <td style="white-space:nowrap">{{ $sale->sold_at->format('d/m/Y H:i') }}</td>
                        <td><a href="{{ route('sales.sales.show', $sale) }}">{{ $sale->number }}</a></td>
                        <td>{{ $sale->customer?->name ?? '—' }}</td>
                        <td>{{ $sale->seller?->name ?? '—' }}</td>
                        <td>{{ $sale->origin_label }}</td>
                        <td>{{ $payments[$sale->payment_method] ?? $sale->payment_method }}</td>
                        <td><span class="badge {{ $sale->statusBadgeClass() }}">{{ $sale->statusLabel() }}</span></td>
                        <td style="text-align:right"><strong>{{ money($sale->total) }}</strong></td>
                        <td style="text-align:right">
                            @if ($sale->settles)
                                {{ money($sale->messenger_due) }}
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        @if ($canSeeProfit)
                            <td style="text-align:right" @style(['color: var(--danger)' => $sale->profit < 0])>{{ money($sale->profit) }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $columns }}" class="muted">Sin ventas en este período.</td></tr>
                @endforelse
            </tbody>
            @if ($totals['count'] > 0)
                <tfoot>
                    <tr>
                        <td colspan="7"><strong>Total del período</strong> <span class="muted">({{ number_format($totals['count']) }} ventas{{ $sales->hasPages() ? ', todas las páginas' : '' }})</span></td>
                        <td style="text-align:right"><strong>{{ money($totals['total']) }}</strong></td>
                        <td style="text-align:right">{{ $totals['messenger_due'] > 0 ? money($totals['messenger_due']) : '' }}</td>
                        @if ($canSeeProfit)<td style="text-align:right"><strong>{{ money($totals['profit']) }}</strong></td>@endif
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    {{ $sales->links() }}
</div>
@endsection
